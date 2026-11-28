<?php

namespace Tests\Feature\Hotel;

use App\Models\Booking;
use App\Models\User;
use App\Services\Hotel\BookingStatusService;
use Database\Seeders\GrunddatenSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Durchgehender Funktionstest Gast -> Verwaltung auf den belegten Grunddaten
 * (GrunddatenSeeder: Preise vom 03.10.2026, Stornostaffel vom 29.10.2026).
 * Nur Testdatenbank, nur kuenstliche Daten (.invalid), kein Versand.
 */
class GrunddatenSzenarioTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GrunddatenSeeder::class);
        $this->admin = User::factory()->create();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function dzAvailable(string $in, string $out): int
    {
        $offers = collect($this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => $in, 'checkOut' => $out, 'adults' => 2])->assertOk()->json('offers'));

        return (int) ($offers->firstWhere('code', 'DZ')['roomsAvailable'] ?? 0);
    }

    #[Test]
    public function gast_bucht_verwaltung_sieht_storniert_und_zimmer_wird_frei(): void
    {
        [$in, $out] = self::sameYearRange(120, 2);
        $this->assertSame(6, $this->dzAvailable($in, $out), '6 Doppelzimmer laut Betreiberkorrektur');

        // Ungueltige Eingaben werden abgewiesen, ohne Buchung.
        $payload = $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest('szenario@test.invalid')]);
        $this->postJson('/api/hotel/buchung', [...$payload, 'acceptedTerms' => false])->assertStatus(400);
        $this->postJson('/api/hotel/buchung', [...$payload, 'guest' => self::guest('keine-adresse')])->assertStatus(400);
        $this->postJson('/api/hotel/buchung', [...$payload, 'adults' => 3])->assertStatus(409);
        $this->assertSame(0, Booking::query()->count());

        // Gueltige Buchung: 2 x 139,00 + Kurtaxe.
        $b = $this->postJson('/api/hotel/buchung', $payload)->assertCreated()->json('booking');
        $this->assertSame('278.00', $b['totals']['roomsTotal']);
        $this->assertSame(5, $this->dzAvailable($in, $out));

        // Verwaltung sieht die Buchung, mehr als 89 Tage vorher kostenfrei.
        $row = collect($this->actingAs($this->admin)->getJson('/api/admin/hotel/buchungen')->assertOk()->json('bookings'))
            ->firstWhere('bookingNumber', $b['bookingNumber']);
        $this->assertNotNull($row);
        $this->assertTrue($row['cancellationToday']['free']);

        // Gebuehr laut eingefrorener Staffel 89/40, 28/70, 7/90, Nichtanreise 100.
        $booking = Booking::query()->sole();
        $total = $booking->total_amount;
        $status = app(BookingStatusService::class);
        $at = fn (int $daysBefore) => $status->chargeDecision($booking, on: self::day(120 - $daysBefore))['amount'];
        $pct = fn (string $p) => number_format(round((float) $total * (float) $p / 100, 2), 2, '.', '');
        $this->assertSame('0.00', $at(90));
        $this->assertSame($pct('40'), $at(50));
        $this->assertSame($pct('70'), $at(20));
        $this->assertSame($pct('90'), $at(3));
        $this->assertSame($total, $status->chargeDecision($booking, noShow: true)['amount']);

        // Storno durch die Verwaltung gibt das Zimmer frei; doppelt geht nicht.
        $this->actingAs($this->admin)->patchJson('/api/admin/hotel/buchungen', ['id' => $booking->id, 'action' => 'cancel'])->assertOk();
        $this->assertSame('CANCELLED', $booking->fresh()->status->value);
        $this->actingAs($this->admin)->patchJson('/api/admin/hotel/buchungen', ['id' => $booking->id, 'action' => 'cancel'])->assertStatus(409);
        $this->assertSame(6, $this->dzAvailable($in, $out));
    }

    #[Test]
    public function langzeitrabatt_staffel_und_fruehstueck(): void
    {
        [$in, $out] = self::sameYearRange(60, 5);
        $b = $this->postJson('/api/hotel/buchung', $this->bookingPayload('EZ', $in, $out, ['breakfast' => true, 'guest' => self::guest('lang@test.invalid')]))
            ->assertCreated()->json('booking');

        // 5 x 92,00 = 460,00; ab 5 Naechten 15 % = 69,00; Fruehstueck 5 x 15,00.
        $this->assertSame('460.00', $b['totals']['roomsTotal']);
        $this->assertSame('69.00', $b['totals']['discountTotal']);
        $this->assertSame('75.00', $b['totals']['breakfastTotal']);
    }

    #[Test]
    public function schlafsofa_zimmer_nur_mit_belegten_preisen_fuer_3_und_4_personen(): void
    {
        [$in, $out] = self::sameYearRange(40, 1);
        foreach ([3 => '159.00', 4 => '189.00'] as $adults => $price) {
            $offer = collect($this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => $in, 'checkOut' => $out, 'adults' => $adults])->assertOk()->json('offers'))
                ->firstWhere('code', 'DZS');
            $this->assertSame($price, $offer['totals']['roomsTotal']);
        }
        // Fuer 4 Personen nur die drei Zimmer mit 4 Betten (26 hat 3 Betten).
        $four = collect($this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => $in, 'checkOut' => $out, 'adults' => 4])->json('offers'))->firstWhere('code', 'DZS');
        $this->assertSame(3, $four['roomsAvailable']);
    }
}
