<?php

namespace App\Services\Payment;

use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\StripeClient;

/**
 * Stripe-Anbindung ueber das Stripe-PHP-SDK - Verhalten nach
 * lib/hotel/payment/stripe.ts der Quelle.
 *
 * Die Karte wird als Zahlungsmethode HINTERLEGT (SetupIntent, usage
 * off_session) - KEINE Zahlung, KEINE Vorautorisierung. Eine Belastung
 * entsteht ausschliesslich ueber chargeStoredCard, ausgeloest durch einen
 * ausdruecklichen Schritt in der Verwaltung.
 */
class StripeProvider implements PaymentProvider
{
    /** Zeitfenster der Idempotenzschluessel: gleichzeitige Anfragen -> derselbe Vorgang. */
    private const FENSTER_SECONDS = 15;

    private StripeClient $client;

    public function __construct(
        private readonly string $secretKey,
        private readonly string $publishableKey,
        private readonly string $webhookSecret,
        ?StripeClient $client = null,
    ) {
        $this->client = $client ?? new StripeClient(['api_key' => $secretKey]);
    }

    public function name(): string
    {
        return 'stripe';
    }

    private static function fingerprint(string $value): string
    {
        return substr(hash('sha256', mb_strtolower(trim($value))), 0, 32);
    }

    private static function window(): int
    {
        return intdiv((int) floor(microtime(true) * 1000), self::FENSTER_SECONDS * 1000);
    }

    private static function fail(string $path, \Throwable $e): PaymentError
    {
        $message = $e instanceof ApiErrorException ? (string) ($e->getError()?->message ?? $e->getMessage()) : $e->getMessage();

        return new PaymentError('Stripe ('.$path.'): '.mb_substr($message !== '' ? $message : 'unbekannt', 0, 200));
    }

    public function startCardSetup(string $email, string $name, string $reference): array
    {
        // Die Referenz des Aufrufers traegt einen Zeitstempel und waere bei
        // jedem Aufruf anders - sie geht bewusst nicht an Stripe.
        unset($reference);

        $customer = $this->findOrCreateCustomer($email, $name);
        $setup = $this->findOrCreateSetupIntent((string) $customer['id']);

        return ['clientSecret' => (string) $setup['client_secret'], 'publishableKey' => $this->publishableKey, 'customerRef' => (string) $customer['id']];
    }

    private function searchCustomer(string $email, int $tries = 1): ?array
    {
        for ($i = 0; $i < $tries; $i++) {
            if ($i > 0) {
                usleep(300_000);
            }

            try {
                $result = $this->client->customers->all(['email' => $email, 'limit' => 100]);
            } catch (\Throwable $e) {
                throw self::fail('/customers', $e);
            }

            $hits = array_values(array_filter(array_map(fn ($c) => $c->toArray(), $result->data), fn ($c) => ($c['deleted'] ?? false) !== true));
            usort($hits, fn ($a, $b) => ($a['created'] ?? 0) <=> ($b['created'] ?? 0));

            if ($hits !== []) {
                return $hits[0];
            }
        }

        return null;
    }

    private function findOrCreateCustomer(string $email, string $name): array
    {
        $existing = $this->searchCustomer($email);
        if ($existing) {
            return $existing;
        }

        try {
            return $this->client->customers->create(
                ['email' => $email, 'name' => $name],
                ['idempotency_key' => 'kunde-'.self::fingerprint("{$email}|{$name}").'-'.self::window()],
            )->toArray();
        } catch (\Throwable $e) {
            // Eine gleichzeitige Anfrage war schneller: kurz warten, erneut suchen.
            $found = $this->searchCustomer($email, 3);
            if ($found) {
                return $found;
            }

            throw self::fail('/customers', $e);
        }
    }

    private function openSetupIntent(string $customerId, bool $requireOffSession): ?array
    {
        try {
            $list = $this->client->setupIntents->all(['customer' => $customerId, 'limit' => 100]);
        } catch (\Throwable $e) {
            throw self::fail('/setup_intents', $e);
        }

        foreach ($list->data as $s) {
            $s = $s->toArray();
            if (($s['status'] ?? null) === 'requires_payment_method' && is_string($s['client_secret'] ?? null)
                && (! $requireOffSession || ($s['usage'] ?? null) === 'off_session')) {
                return $s;
            }
        }

        return null;
    }

    private function findOrCreateSetupIntent(string $customerId): array
    {
        // Ein abgeschlossener (succeeded) wird nie wiederverwendet.
        $open = $this->openSetupIntent($customerId, true);
        if ($open) {
            return $open;
        }

        $key = 'setup-'.self::fingerprint($customerId).'-'.self::window();

        try {
            return $this->client->setupIntents->create([
                'customer' => $customerId,
                'usage' => 'off_session',
                'automatic_payment_methods' => ['enabled' => 'true', 'allow_redirects' => 'never'],
                'metadata' => ['reference' => $key],
            ], ['idempotency_key' => $key])->toArray();
        } catch (\Throwable $e) {
            for ($i = 0; $i < 3; $i++) {
                usleep(300_000);
                $hit = $this->openSetupIntent($customerId, false);
                if ($hit) {
                    return $hit;
                }
            }

            throw self::fail('/setup_intents', $e);
        }
    }

    public function confirmCardSetup(string $setupRef): ?array
    {
        // Nur Kennungen von Stripe annehmen.
        if (! preg_match('/^seti_[A-Za-z0-9_]+$/', $setupRef)) {
            return null;
        }

        try {
            $setup = $this->client->setupIntents->retrieve($setupRef, ['expand' => ['customer', 'payment_method']])->toArray();
        } catch (ApiErrorException $e) {
            if ($e->getHttpStatus() === 404 || $e->getStripeCode() === 'resource_missing') {
                return null;
            }

            throw self::fail('/setup_intents/'.$setupRef, $e);
        } catch (\Throwable $e) {
            throw self::fail('/setup_intents/'.$setupRef, $e);
        }

        if (($setup['status'] ?? null) !== 'succeeded' || empty($setup['customer']) || empty($setup['payment_method'])) {
            return null;
        }

        $customer = $setup['customer'];
        $method = $setup['payment_method'];

        // Es muss eine KARTE sein - eine Garantie, die sich nicht belasten laesst, waere keine.
        $type = is_array($method) ? (string) ($method['type'] ?? '') : null;
        if ($type !== null && $type !== 'card') {
            return null;
        }

        $card = is_array($method) && is_array($method['card'] ?? null) ? $method['card'] : null;
        $metadata = is_array($setup['metadata'] ?? null) ? $setup['metadata'] : [];

        return [
            'customerRef' => is_array($customer) ? (string) $customer['id'] : (string) $customer,
            'methodRef' => is_array($method) ? (string) $method['id'] : (string) $method,
            'customerEmail' => is_array($customer) && is_string($customer['email'] ?? null) ? $customer['email'] : null,
            'reference' => is_string($metadata['reference'] ?? null) ? $metadata['reference'] : null,
            'cardBrand' => is_string($card['brand'] ?? null) ? $card['brand'] : null,
            'cardLast4' => is_string($card['last4'] ?? null) ? $card['last4'] : null,
        ];
    }

    public function chargeStoredCard(array $input): array
    {
        try {
            $intent = $this->client->paymentIntents->create([
                'amount' => $input['amountInCents'],
                'currency' => strtolower($input['currency']),
                'customer' => $input['card']['customerRef'],
                'payment_method' => $input['card']['methodRef'],
                'off_session' => 'true',
                'confirm' => 'true',
                'description' => $input['description'],
            ], ['idempotency_key' => $input['idempotencyKey']])->toArray();

            $status = (string) ($intent['status'] ?? '');

            return [
                'chargeRef' => (string) $intent['id'],
                'succeeded' => $status === 'succeeded',
                'status' => $status,
                'outcome' => $status === 'succeeded' ? 'SUCCEEDED' : (in_array($status, ['requires_action', 'requires_confirmation'], true) ? 'REQUIRES_ACTION' : 'DECLINED'),
                'code' => null,
            ];
        } catch (ApiErrorException $e) {
            // Abgelehnt oder bestaetigungspflichtig ist ein fachliches Ergebnis,
            // kein Stoerfall - solange Stripe eine Kennung der Belastung liefert.
            $error = $e->getError();
            $intent = $error?->payment_intent;
            $intentId = is_object($intent) ? ($intent->id ?? null) : (is_array($intent) ? ($intent['id'] ?? null) : null);

            if (! $intentId) {
                throw self::fail('/payment_intents', $e);
            }

            $code = $e instanceof CardException || $e->getStripeCode() ? $e->getStripeCode() : null;
            $status = is_object($intent) ? ($intent->status ?? 'unbekannt') : ($intent['status'] ?? 'unbekannt');

            return [
                'chargeRef' => (string) $intentId,
                'succeeded' => false,
                'status' => (string) $status,
                'outcome' => $code === 'authentication_required' ? 'REQUIRES_ACTION' : 'DECLINED',
                'code' => is_string($code) ? $code : null,
            ];
        } catch (\Throwable $e) {
            throw self::fail('/payment_intents', $e);
        }
    }

    public function releaseStoredCard(array $card): void
    {
        try {
            $this->client->paymentMethods->detach($card['methodRef']);
        } catch (\Throwable $e) {
            throw self::fail('/payment_methods/'.$card['methodRef'].'/detach', $e);
        }
    }

    public function verifyWebhook(string $rawBody, ?string $signatureHeader): ?array
    {
        if (! StripeWebhook::verifySignature($rawBody, $signatureHeader, $this->webhookSecret)) {
            return null;
        }

        $event = json_decode($rawBody, true);

        return is_array($event) ? StripeWebhook::readEvent($event) : null;
    }
}
