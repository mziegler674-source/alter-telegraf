<?php

namespace Tests\Support;

use App\Services\Payment\PaymentError;
use App\Services\Payment\PaymentProvider;
use App\Services\Payment\StripeWebhook;

/**
 * Testanbieter: verhaelt sich wie die Schnittstelle verlangt, ohne Netzwerk.
 * Kein echter Anbieter, keine echten Karten, keine Belastung.
 */
class FakePaymentProvider implements PaymentProvider
{
    /** setupRef => StoredCard (oder null = nicht bestaetigt) */
    public array $setups = [];

    /** Naechster Ausgang einer Belastung: SUCCEEDED | REQUIRES_ACTION | DECLINED | ERROR */
    public string $nextCharge = 'SUCCEEDED';

    public array $charges = [];

    public array $released = [];

    public array $started = [];

    public bool $failConfirm = false;

    public function __construct(public string $webhookSecret = 'whsec_test_nur_platzhalter') {}

    public function name(): string
    {
        return 'stripe';
    }

    public function startCardSetup(string $email, string $name, string $reference): array
    {
        $this->started[] = compact('email', 'name', 'reference');

        return ['clientSecret' => 'seti_fake_secret_'.count($this->started), 'publishableKey' => 'pk_test_nur_platzhalter', 'customerRef' => 'cus_fake'];
    }

    public function confirmCardSetup(string $setupRef): ?array
    {
        if ($this->failConfirm) {
            throw new PaymentError('Stripe (/setup_intents): Testausfall');
        }

        return $this->setups[$setupRef] ?? null;
    }

    public function chargeStoredCard(array $input): array
    {
        if ($this->nextCharge === 'ERROR') {
            throw new PaymentError('Stripe (/payment_intents): Testausfall');
        }

        $this->charges[] = $input;
        $status = ['SUCCEEDED' => 'succeeded', 'REQUIRES_ACTION' => 'requires_action', 'DECLINED' => 'requires_payment_method'][$this->nextCharge];

        return [
            'chargeRef' => 'pi_fake_'.count($this->charges),
            'succeeded' => $this->nextCharge === 'SUCCEEDED',
            'status' => $status,
            'outcome' => $this->nextCharge,
            'code' => $this->nextCharge === 'DECLINED' ? 'card_declined' : ($this->nextCharge === 'REQUIRES_ACTION' ? 'authentication_required' : null),
        ];
    }

    public function releaseStoredCard(array $card): void
    {
        $this->released[] = $card;
    }

    public function verifyWebhook(string $rawBody, ?string $signatureHeader): ?array
    {
        if (! StripeWebhook::verifySignature($rawBody, $signatureHeader, $this->webhookSecret)) {
            return null;
        }

        $event = json_decode($rawBody, true);

        return is_array($event) ? StripeWebhook::readEvent($event) : null;
    }

    public static function card(string $email, string $method = 'pm_fake_1'): array
    {
        return ['customerRef' => 'cus_fake', 'methodRef' => $method, 'customerEmail' => $email, 'reference' => null, 'cardBrand' => 'visa', 'cardLast4' => '4242'];
    }

    public function sign(string $body, ?int $time = null): string
    {
        $t = $time ?? time();

        return "t={$t},v1=".hash_hmac('sha256', "{$t}.{$body}", $this->webhookSecret);
    }
}
