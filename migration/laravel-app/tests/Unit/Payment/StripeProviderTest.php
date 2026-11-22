<?php

namespace Tests\Unit\Payment;

use App\Services\Payment\PaymentError;
use App\Services\Payment\StripeProvider;
use App\Services\Payment\StripeWebhook;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\StripeClient;

/**
 * StripeProvider gegen einen simulierten HTTP-Client des Stripe-SDKs:
 * kein Netzwerk, keine echten Schluessel, keine Belastung. Geprueft wird,
 * welche Anfragen hinausgingen und wie die Antworten gelesen werden
 * (Verhalten wie lib/hotel/payment/stripe.ts der Quelle).
 */
class StripeProviderTest extends TestCase
{
    private object $http;

    protected function setUp(): void
    {
        parent::setUp();
        $this->http = new class implements ClientInterface
        {
            /** @var list<array{0: string, 1: string, 2: array, 3: array}> */
            public array $calls = [];

            /** @var list<array{0: int, 1: array}> Antworten in Reihenfolge */
            public array $responses = [];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->calls[] = [strtoupper($method), $absUrl, $headers, $params];
                [$code, $body] = array_shift($this->responses) ?? [500, ['error' => ['message' => 'keine Antwort vorbereitet']]];

                return [json_encode($body), $code, ['request-id' => 'req_test']];
            }
        };
        ApiRequestor::setHttpClient($this->http);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function provider(): StripeProvider
    {
        return new StripeProvider('sk_test_nur_platzhalter', 'pk_test_nur_platzhalter', 'whsec_test', new StripeClient(['api_key' => 'sk_test_nur_platzhalter', 'max_network_retries' => 0]));
    }

    private function reply(int $code, array $body): void
    {
        $this->http->responses[] = [$code, $body];
    }

    private function headersOf(int $i): array
    {
        $out = [];
        foreach ($this->http->calls[$i][2] as $h) {
            [$k, $v] = explode(':', $h, 2) + [1 => ''];
            $out[strtolower(trim($k))] = trim($v);
        }

        return $out;
    }

    #[Test]
    public function setup_verwendet_vorhandenen_kunden_und_offenen_vorgang(): void
    {
        $this->reply(200, ['object' => 'list', 'data' => [
            ['id' => 'cus_neu', 'object' => 'customer', 'created' => 200],
            ['id' => 'cus_alt', 'object' => 'customer', 'created' => 100],
        ]]);
        $this->reply(200, ['object' => 'list', 'data' => [
            ['id' => 'seti_fertig', 'object' => 'setup_intent', 'status' => 'succeeded', 'usage' => 'off_session', 'client_secret' => 'x'],
            ['id' => 'seti_offen', 'object' => 'setup_intent', 'status' => 'requires_payment_method', 'usage' => 'off_session', 'client_secret' => 'seti_offen_secret'],
        ]]);

        $session = $this->provider()->startCardSetup('gast@example.invalid', 'Anna Gast', 'setup-123');

        $this->assertSame(['clientSecret' => 'seti_offen_secret', 'publishableKey' => 'pk_test_nur_platzhalter', 'customerRef' => 'cus_alt'], $session, 'aeltester Kunde, offener Vorgang');
        $this->assertCount(2, $this->http->calls, 'nichts neu angelegt');
        $this->assertSame('GET', $this->http->calls[0][0]);
        $this->assertStringContainsString('/v1/customers', $this->http->calls[0][1]);
        $this->assertSame(['email' => 'gast@example.invalid', 'limit' => 100], $this->http->calls[0][3]);
    }

    #[Test]
    public function setup_legt_kunden_und_vorgang_mit_idempotenzschluessel_an(): void
    {
        $this->reply(200, ['object' => 'list', 'data' => []]);
        $this->reply(200, ['id' => 'cus_1', 'object' => 'customer']);
        $this->reply(200, ['object' => 'list', 'data' => []]);
        $this->reply(200, ['id' => 'seti_1', 'object' => 'setup_intent', 'client_secret' => 'seti_1_secret', 'status' => 'requires_payment_method']);

        $session = $this->provider()->startCardSetup('gast@example.invalid', 'Anna Gast', 'setup-123');

        $this->assertSame('seti_1_secret', $session['clientSecret']);
        $this->assertSame(['email' => 'gast@example.invalid', 'name' => 'Anna Gast'], $this->http->calls[1][3]);
        $this->assertMatchesRegularExpression('/^kunde-[0-9a-f]{32}-\d+$/', $this->headersOf(1)['idempotency-key']);

        $params = $this->http->calls[3][3];
        $this->assertSame(['customer' => 'cus_1', 'usage' => 'off_session', 'automatic_payment_methods' => ['enabled' => 'true', 'allow_redirects' => 'never']],
            array_intersect_key($params, array_flip(['customer', 'usage', 'automatic_payment_methods'])));
        $this->assertSame($this->headersOf(3)['idempotency-key'], $params['metadata']['reference']);
        $this->assertStringNotContainsString('setup-123', json_encode($this->http->calls), 'Aufruferreferenz geht nicht an Stripe');
    }

    #[Test]
    public function bestaetigung_nur_fuer_abgeschlossene_karte(): void
    {
        $p = $this->provider();
        $this->assertNull($p->confirmCardSetup('pi_kein_setup'), 'fremde Kennung nie im Pfad');
        $this->assertSame([], $this->http->calls);

        $this->reply(200, ['id' => 'seti_1', 'object' => 'setup_intent', 'status' => 'succeeded', 'metadata' => ['reference' => 'setup-abc'],
            'customer' => ['id' => 'cus_1', 'object' => 'customer', 'email' => 'Gast@Example.invalid'],
            'payment_method' => ['id' => 'pm_1', 'object' => 'payment_method', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']]]);
        $this->assertSame(['customerRef' => 'cus_1', 'methodRef' => 'pm_1', 'customerEmail' => 'Gast@Example.invalid', 'reference' => 'setup-abc', 'cardBrand' => 'visa', 'cardLast4' => '4242'],
            $p->confirmCardSetup('seti_1'));
        $this->assertSame(['customer', 'payment_method'], $this->http->calls[0][3]['expand']);

        $this->reply(200, ['id' => 'seti_2', 'object' => 'setup_intent', 'status' => 'requires_payment_method', 'customer' => 'cus_1', 'payment_method' => null]);
        $this->assertNull($p->confirmCardSetup('seti_2'));

        $this->reply(200, ['id' => 'seti_3', 'object' => 'setup_intent', 'status' => 'succeeded', 'customer' => ['id' => 'cus_1', 'object' => 'customer'],
            'payment_method' => ['id' => 'pm_2', 'object' => 'payment_method', 'type' => 'sepa_debit']]);
        $this->assertNull($p->confirmCardSetup('seti_3'), 'nur Karten taugen als Garantie');

        $this->reply(404, ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such setupintent']]);
        $this->assertNull($p->confirmCardSetup('seti_fehlt'), 'unbekannt ist kein Stoerfall');

        $this->reply(500, ['error' => ['type' => 'api_error', 'message' => 'kaputt']]);
        $this->expectException(PaymentError::class);
        $p->confirmCardSetup('seti_4');
    }

    #[Test]
    public function belastung_drei_ausgaenge_und_idempotenz(): void
    {
        $input = ['card' => ['customerRef' => 'cus_1', 'methodRef' => 'pm_1'], 'amountInCents' => 13900, 'currency' => 'EUR', 'description' => 'Stornogebühr Buchung AT-1', 'idempotencyKey' => 'cancel-AT-1-0'];

        $this->reply(200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded']);
        $ok = $this->provider()->chargeStoredCard($input);
        $this->assertSame(['chargeRef' => 'pi_1', 'succeeded' => true, 'status' => 'succeeded', 'outcome' => 'SUCCEEDED', 'code' => null], $ok);
        $this->assertSame('cancel-AT-1-0', $this->headersOf(0)['idempotency-key']);
        $this->assertSame(['amount' => 13900, 'currency' => 'eur', 'customer' => 'cus_1', 'payment_method' => 'pm_1', 'off_session' => 'true', 'confirm' => 'true', 'description' => 'Stornogebühr Buchung AT-1'], $this->http->calls[0][3]);

        $this->reply(402, ['error' => ['type' => 'card_error', 'code' => 'authentication_required', 'message' => '3DS', 'payment_intent' => ['id' => 'pi_2', 'object' => 'payment_intent', 'status' => 'requires_payment_method']]]);
        $this->assertSame(['chargeRef' => 'pi_2', 'succeeded' => false, 'status' => 'requires_payment_method', 'outcome' => 'REQUIRES_ACTION', 'code' => 'authentication_required'], $this->provider()->chargeStoredCard($input));

        $this->reply(402, ['error' => ['type' => 'card_error', 'code' => 'card_declined', 'message' => 'declined', 'payment_intent' => ['id' => 'pi_3', 'object' => 'payment_intent', 'status' => 'requires_payment_method']]]);
        $this->assertSame('DECLINED', $this->provider()->chargeStoredCard($input)['outcome']);

        $this->reply(400, ['error' => ['type' => 'invalid_request_error', 'message' => 'No such customer']]);
        $this->expectException(PaymentError::class);
        $this->provider()->chargeStoredCard($input);
    }

    #[Test]
    public function freigabe_loest_die_methode(): void
    {
        $this->reply(200, ['id' => 'pm_1', 'object' => 'payment_method']);
        $this->provider()->releaseStoredCard(['customerRef' => 'cus_1', 'methodRef' => 'pm_1']);
        $this->assertStringEndsWith('/v1/payment_methods/pm_1/detach', $this->http->calls[0][1]);
    }

    #[Test]
    public function webhook_signatur(): void
    {
        $body = '{"id":"evt_1","type":"setup_intent.succeeded","data":{"object":{"customer":"cus_1","payment_method":"pm_1","status":"succeeded","metadata":{"reference":"r"}}}}';
        $t = 1_800_000_000;
        $sig = hash_hmac('sha256', "{$t}.{$body}", 'whsec_test');

        $this->assertTrue(StripeWebhook::verifySignature($body, "t={$t},v1={$sig}", 'whsec_test', 300, $t + 299));
        $this->assertFalse(StripeWebhook::verifySignature($body, "t={$t},v1={$sig}", 'whsec_test', 300, $t + 301), 'zu alt');
        $this->assertFalse(StripeWebhook::verifySignature($body.' ', "t={$t},v1={$sig}", 'whsec_test', 300, $t), 'veraendert');
        $this->assertFalse(StripeWebhook::verifySignature($body, "t={$t},v1={$sig}", 'anderes', 300, $t));
        $this->assertFalse(StripeWebhook::verifySignature($body, "v1={$sig}", 'whsec_test', 300, $t));
        $this->assertFalse(StripeWebhook::verifySignature($body, null, 'whsec_test'));
        $this->assertFalse(StripeWebhook::verifySignature($body, "t={$t},v1={$sig}", ''));

        $this->assertSame(['id' => 'evt_1', 'type' => 'setup_intent.succeeded', 'reference' => 'r', 'data' => ['customerRef' => 'cus_1', 'methodRef' => 'pm_1', 'status' => 'succeeded']],
            StripeWebhook::readEvent(json_decode($body, true)));
        $this->assertNull(StripeWebhook::readEvent(['type' => 'x']));
    }
}
