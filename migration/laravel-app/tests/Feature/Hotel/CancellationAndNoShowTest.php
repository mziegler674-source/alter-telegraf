<?php

namespace Tests\Feature\Hotel;

use App\Events\Hotel\BookingStatusChanged;
use App\Exceptions\HttpError;
use App\Models\Booking;
use App\Models\CancellationRule;
use App\Services\Hotel\BookingService;
use App\Services\Hotel\BookingStatusService;
use App\Services\Hotel\HotelData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Storno, Nichtanreise und Stornogebuehr aus dem eingefrorenen Schnappschuss.
 * Belastet wird hier NICHTS - das ist Etappe 5 und ein eigener Schritt.
 */
class CancellationAndNoShowTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private BookingStatusService $status;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        $this->status = app(BookingStatusService::class);
    }

    private function makeBooking(int $inDays, int $nights = 2): Booking
    {
        $payload = $this->bookingPayload('DZ', self::day($inDays), self::day($inDays + $nights), ['adults' => 2]);

        $number = app(BookingService::class)->create([
            'stay' => \App\Domain\Hotel\Stay::parseQuery($payload),
            'roomTypeId' => $payload['roomTypeId'],
            'bedType' => 'DOPPELBETT',
            'guest' => self::guest("gast{$inDays}@test.invalid"),
            'acceptedTerms' => true,
            'acceptedPrivacy' => true,
        ])['bookingNumber'];

        return Booking::query()->where('booking_number', $number)->sole();
    }

    #[Test]
    public function storno_setzt_status_und_zeitpunkt_und_gibt_das_zimmer_frei(): void
    {
        Event::fake([BookingStatusChanged::class]);
        $this->leaveRooms('DZ', 1, self::day(10), self::day(20));
        $booking = $this->makeBooking(12);

        $this->assertSame([], app(HotelData::class)->demands(self::day(0), self::day(0)));
        $this->assertCount(1, app(HotelData::class)->demands(self::day(12), self::day(14)));

        $this->status->cancel($booking);
        $booking->refresh();

        $this->assertSame('CANCELLED', $booking->status->value);
        $this->assertNotNull($booking->cancelled_at);
        $this->assertNull($booking->cancellation_fee, 'Beim Stornieren wird keine Gebuehr gespeichert');
        $this->assertCount(0, app(HotelData::class)->demands(self::day(12), self::day(14)), 'Storniert belegt nichts');
        Event::assertDispatched(BookingStatusChanged::class, fn ($e) => $e->to === 'CANCELLED');

        $this->expectException(HttpError::class);
        $this->status->cancel($booking);
    }

    #[Test]
    public function nichtanreise_nur_aus_offen_oder_bestaetigt(): void
    {
        $booking = $this->makeBooking(20);

        $this->status->markNoShow($booking);
        $this->assertSame('NO_SHOW', $booking->fresh()->status->value);

        try {
            $this->status->markNoShow($booking->fresh());
            $this->fail('Doppelt vermerkt');
        } catch (HttpError $e) {
            $this->assertSame(409, $e->status);
        }

        $cancelled = $this->makeBooking(30);
        $this->status->cancel($cancelled);
        try {
            $this->status->markNoShow($cancelled->fresh());
            $this->fail('Storniert -> Nichtanreise darf nicht gehen');
        } catch (HttpError $e) {
            $this->assertSame('Nur offene oder bestätigte Buchungen können als Nichtanreise vermerkt werden.', $e->getMessage());
        }
    }

    #[Test]
    public function stornogebuehr_nach_frist_aus_dem_schnappschuss(): void
    {
        $booking = $this->makeBooking(10); // Gesamt 2 x 139 + Kurtaxe 10 = 288.00

        // Frist 3 Tage: 10 Tage vorher kostenlos, 2 Tage vorher 100 %.
        $free = $this->status->chargeDecision($booking, on: self::day(0));
        $this->assertFalse($free['allowed']);
        $this->assertSame('0.00', $free['amount']);

        $late = $this->status->chargeDecision($booking, on: self::day(8));
        $this->assertTrue($late['allowed']);
        $this->assertSame('288.00', $late['amount']);
        $this->assertSame('Weniger als 3 Tage vor Anreise: 100 % des Gesamtbetrags.', $late['reason']);

        $noShow = $this->status->chargeDecision($booking, noShow: true);
        $this->assertSame('288.00', $noShow['amount']);
        $this->assertSame('Nichtanreise: 100 % des Gesamtbetrags.', $noShow['reason']);
    }

    #[Test]
    public function spaetere_aenderung_der_richtlinie_beruehrt_bestehende_buchung_nicht(): void
    {
        $booking = $this->makeBooking(10);

        // Betrieb verschaerft die Regel nach der Buchung auf 30 Tage.
        CancellationRule::query()->update(['applies_from_days_before' => 30]);

        $decision = $this->status->chargeDecision($booking, on: self::day(0));
        $this->assertFalse($decision['allowed'], 'Es gilt der eingefrorene Stand (3 Tage), nicht der neue (30 Tage)');
    }

    #[Test]
    public function erste_nacht_kommt_aus_den_eingefrorenen_nachtpreisen(): void
    {
        $booking = $this->makeBooking(10, 3);
        $this->assertSame('139.00', $this->status->firstNightAmountOf($booking->id));

        $snapshot = $booking->cancellation_policy_snapshot;
        $snapshot['rules'] = [['appliesFromDaysBefore' => 30, 'basis' => 'FIRST_NIGHT', 'feePercent' => null, 'feeAmount' => null]];
        $booking->update(['cancellation_policy_snapshot' => $snapshot]);

        $decision = $this->status->chargeDecision($booking->fresh(), on: self::day(0));
        $this->assertSame('139.00', $decision['amount'], 'Preis der ersten Nacht, nicht der Gesamtbetrag');
    }

    #[Test]
    public function vertragsgrundlage_fehlt_ohne_karte(): void
    {
        $basis = BookingStatusService::chargeBasis($this->makeBooking(10));

        $this->assertFalse($basis['ok']);
        $this->assertSame('Für diese Buchung ist keine Karte hinterlegt.', $basis['grund']);
    }
}
