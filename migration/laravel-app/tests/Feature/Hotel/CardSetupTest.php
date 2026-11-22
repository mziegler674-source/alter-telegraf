<?php

namespace Tests\Feature\Hotel;

use App\Models\Booking;
use App\Models\PaymentEvent;
use App\Models\RatePlan;
use App\Services\Payment\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FakePaymentProvider;
use Tests\TestCase;

/**
 * Kartengarantie Ende zu Ende mit dem Testanbieter (kein Netzwerk, keine
 * echte Karte, keine Belastung):
 *   POST /api/hotel/zahlung/setup, Buchung mit hinterlegter Karte,
 *   POST /api/zahlung/webhook.
 */
class CardSetupTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private FakePaymentProvider $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake = new FakePaymentProvider;
        RateLimiter::clear('zahlung-setup-aufrufer:'.sha1('127.0.0.1'));
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function useFake(): void
    {
        app(PaymentGateway::class)->fake($this->fake);
    }

    #[Test]
    public function ohne_zahlungsanbieter_503_mit_der_meldung_der_quelle(): void
    {
        config(['services.stripe.secret' => null, 'services.stripe.publishable' => null]);

        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'gast@example.invalid', 'name' => 'Test Gast'])
            ->assertStatus(503)
            ->assertExactJson(['error' => 'Die Kartenhinterlegung ist derzeit nicht verfügbar.']);
    }

    #[Test]
    public function live_schluessel_wird_abgewiesen(): void
    {
        config(['services.stripe' => ['secret' => 'sk_live_nur_platzhalter', 'publishable' => 'pk_live_x', 'webhook_secret' => 'whsec_x', 'allow_live' => false]]);

        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'gast@example.invalid', 'name' => 'Test Gast'])->assertStatus(500);
        $this->assertSame([], $this->fake->started);
    }

    #[Test]
    public function setup_liefert_nur_geheimnis_und_oeffentlichen_schluessel(): void
    {
        $this->useFake();

        $res = $this->postJson('/api/hotel/zahlung/setup', ['email' => ' gast@example.invalid ', 'name' => ' Anna Gast '])->assertOk();

        $this->assertSame(['clientSecret', 'publishableKey'], array_keys($res->json()));
        $this->assertStringNotContainsString('sk_', $res->getContent());
        $this->assertSame('gast@example.invalid', $this->fake->started[0]['email']);
        $this->assertSame('Anna Gast', $this->fake->started[0]['name']);
        $this->assertMatchesRegularExpression('/^setup-\d+$/', $this->fake->started[0]['reference']);
    }

    #[Test]
    public function setup_pruefungen_und_grenzen(): void
    {
        $this->useFake();

        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'kein-at', 'name' => 'Anna'])->assertStatus(400)->assertExactJson(['error' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'a@example.invalid', 'name' => 'A'])->assertStatus(400)->assertExactJson(['error' => 'Bitte Vor- und Nachnamen angeben.']);
        $this->postJson('/api/hotel/zahlung/setup', [])->assertStatus(400);

        // je Adresse 5 in 10 Minuten
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/hotel/zahlung/setup', ['email' => 'viel@example.invalid', 'name' => 'Anna Gast'])->assertOk();
        }
        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'viel@example.invalid', 'name' => 'Anna Gast'])
            ->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('error', 'Für diese E-Mail-Adresse wurde die Kartenerfassung zu oft gestartet. Bitte versuchen Sie es später erneut oder rufen Sie das Hotel an: +43 316 686558.');

        // je Aufrufer 10 in 10 Minuten (bisher 9 Aufrufe)
        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'x@example.invalid', 'name' => 'Anna Gast'])->assertOk();
        $this->postJson('/api/hotel/zahlung/setup', ['email' => 'y@example.invalid', 'name' => 'Anna Gast'])->assertStatus(429);
        $this->assertCount(6, $this->fake->started, 'abgewiesene Aufrufe erreichen den Anbieter nicht');
    }

    #[Test]
    public function buchung_mit_gepruefter_karte(): void
    {
        $this->useFake();
        $this->seedHotel();
        RatePlan::query()->update(['card_guarantee_required' => true]);
        [$in, $out] = self::sameYearRange(20, 2);

        $payload = $this->bookingPayload('DZ', $in, $out, ['adults' => 2]);
        $email = $payload['guest']['email'];

        // ohne Referenz
        $this->postJson('/api/hotel/buchung', $payload)->assertStatus(400)->assertJson(['error' => 'Bitte hinterlegen Sie eine Kreditkarte.']);
        // nicht bestaetigt
        $this->postJson('/api/hotel/buchung', $payload + ['cardSetupRef' => 'seti_unbekannt'])->assertStatus(400)
            ->assertJson(['error' => 'Die Karte wurde nicht bestätigt. Bitte wiederholen Sie die Eingabe oder verwenden Sie eine andere Karte.']);
        // fremde E-Mail beim Anbieter
        $this->fake->setups['seti_fremd'] = FakePaymentProvider::card('jemand@example.invalid');
        $this->postJson('/api/hotel/buchung', $payload + ['cardSetupRef' => 'seti_fremd'])->assertStatus(409);
        // ohne E-Mail beim Anbieter
        $this->fake->setups['seti_ohne'] = ['customerEmail' => null] + FakePaymentProvider::card('');
        $this->postJson('/api/hotel/buchung', $payload + ['cardSetupRef' => 'seti_ohne'])->assertStatus(409)
            ->assertJson(['error' => 'Die hinterlegte Karte lässt sich dieser Buchung nicht zuordnen. Bitte hinterlegen Sie die Karte erneut.']);
        // Anbieter gestoert
        $this->fake->failConfirm = true;
        $this->postJson('/api/hotel/buchung', $payload + ['cardSetupRef' => 'seti_x'])->assertStatus(502);
        $this->fake->failConfirm = false;
        $this->assertSame(0, Booking::query()->count(), 'kein Fehlschlag erzeugt eine Buchung');

        // Die Grenze je Adresse (5 Versuche) ist erreicht - wie in der Quelle. Fuer den Erfolgsfall zuruecksetzen.
        RateLimiter::clear('buchung-adresse:'.sha1($email));
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
        $this->fake->setups['seti_ok'] = FakePaymentProvider::card(strtoupper($email));
        $res =$this->postJson('/api/hotel/buchung', $payload + ['cardSetupRef' => 'seti_ok'])->assertCreated();

        $b = Booking::query()->sole();
        $this->assertSame(['CARD_GUARANTEE', 'VERIFIED', 'stripe', 'cus_fake', 'pm_fake_1', 'visa', '4242'],
            [$b->payment_method->value, $b->payment_status->value, $b->payment_provider, $b->payment_customer_ref, $b->payment_method_ref, $b->card_brand, $b->card_last4]);
        $this->assertNull($b->payment_charged_at, 'Hinterlegung ist keine Zahlung');
        $this->assertSame([], $this->fake->charges);
        $this->assertSame($b->booking_number, $res->json('booking.bookingNumber'));

        // Dieselbe Karte an einer zweiten Buchung: abgewiesen
        [$in2, $out2] = self::sameYearRange(60, 2);
        $second = $this->bookingPayload('DZ', $in2, $out2, ['adults' => 2, 'guest' => self::guest('zweit@test.invalid')]);
        $this->fake->setups['seti_wieder'] = FakePaymentProvider::card('zweit@test.invalid');
        $this->postJson('/api/hotel/buchung', $second + ['cardSetupRef' => 'seti_wieder'])->assertStatus(409)
            ->assertJson(['error' => 'Diese Karte ist bereits für eine andere Buchung hinterlegt. Bitte verwenden Sie eine andere Karte.']);
    }

    #[Test]
    public function webhook_prueft_signatur_und_verarbeitet_jedes_ereignis_einmal(): void
    {
        $this->useFake();
        $this->seedHotel();
        $booking = $this->makeBookingWithCard();

        $event = fn (string $id, string $type, array $object) => json_encode(['id' => $id, 'type' => $type, 'data' => ['object' => $object]]);
        $post = fn (string $body, ?string $sig) => $this->call('POST', '/api/zahlung/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $sig], $body);

        $body = $event('evt_1', 'payment_intent.payment_failed', ['payment_method' => 'pm_fake_1', 'status' => 'requires_action']);
        $post($body, 't=1,v1=falsch')->assertStatus(400)->assertExactJson(['error' => 'Ungültige Signatur.']);
        $post($body, $this->fake->sign($body, time() - 1000))->assertStatus(400);
        $post($body, null)->assertStatus(400);
        $this->assertSame(0, PaymentEvent::query()->count());

        $post($body, $this->fake->sign($body))->assertOk()->assertExactJson(['received' => true]);
        $this->assertSame('PENDING', $booking->fresh()->payment_status->value, 'bestaetigungspflichtig ist keine Ablehnung');
        $this->assertSame("Buchung {$booking->id} → PENDING", PaymentEvent::query()->sole()->result);

        $post($body, $this->fake->sign($body))->assertOk()->assertExactJson(['received' => true, 'duplicate' => true]);
        $this->assertSame(1, PaymentEvent::query()->count());

        $paid = $event('evt_2', 'payment_intent.succeeded', ['payment_method' => 'pm_fake_1']);
        $post($paid, $this->fake->sign($paid))->assertOk();
        $this->assertSame('CHARGED', $booking->fresh()->payment_status->value);
        $this->assertNotNull($booking->fresh()->payment_charged_at);

        $other = $event('evt_3', 'charge.refunded', ['payment_method' => 'pm_unbekannt']);
        $post($other, $this->fake->sign($other))->assertOk();
        $this->assertSame('ohne Zuordnung', PaymentEvent::query()->where('event_id', 'evt_3')->value('result'));

        app(PaymentGateway::class)->fake(null);
        $post($paid, $this->fake->sign($paid))->assertStatus(503);
    }

    /** Buchung mit hinterlegter Testkarte. */
    private function makeBookingWithCard(): Booking
    {
        RatePlan::query()->update(['card_guarantee_required' => true]);
        [$in, $out] = self::sameYearRange(20, 2);
        $payload = $this->bookingPayload('DZ', $in, $out, ['adults' => 2]);
        $this->fake->setups['seti_ok'] = FakePaymentProvider::card($payload['guest']['email']);
        $this->postJson('/api/hotel/buchung', $payload + ['cardSetupRef' => 'seti_ok'])->assertCreated();

        return Booking::query()->sole();
    }
}
