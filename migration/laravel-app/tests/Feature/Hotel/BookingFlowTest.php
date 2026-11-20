<?php

namespace Tests\Feature\Hotel;

use App\Events\Hotel\BookingPlaced;
use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\BookingRoom;
use App\Models\BookingRoomNight;
use App\Models\CancellationRule;
use App\Models\Guest;
use App\Models\RatePlan;
use App\Models\RatePrice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class BookingFlowTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function book(array $payload)
    {
        return $this->postJson('/api/hotel/buchung', $payload);
    }

    #[Test]
    public function suche_liefert_angebote_ohne_zimmernummern(): void
    {
        $res = $this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => self::day(30), 'checkOut' => self::day(32), 'adults' => 2])
            ->assertOk()
            ->assertJsonPath('nights', 2)
            ->assertJsonPath('guarantee.required', false);

        // Zwei Personen: nur das Doppelzimmer. Einzelzimmer tragen keine zwei
        // Personen, und fuer das Zimmer mit Schlafsofa gibt es nur Preise fuer
        // 3 und 4 Personen - ohne Preis fuer genau diese Belegung kein Angebot.
        $codes = array_column($res->json('offers'), 'code');
        $this->assertSame(['DZ'], $codes);

        $dz = $res->json('offers.0');
        $this->assertSame('278.00', $dz['totals']['roomsTotal']);
        $this->assertSame('10.00', $dz['totals']['cityTaxTotal']);
        $this->assertSame('288.00', $dz['totals']['total']);
        $this->assertSame(6, $dz['roomsAvailable']);
        $this->assertStringNotContainsString('"number"', $res->getContent());
    }

    #[Test]
    public function suche_beachtet_kategorie_tagespreis_und_vergangenheit(): void
    {
        $dz = $this->type('DZ');
        $plan = RatePlan::query()->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->sole();
        RatePrice::create(['rate_plan_id' => $plan->id, 'room_type_id' => $dz->id, 'occupancy' => 2, 'date' => self::day(31), 'amount' => '199.00']);

        $offer = $this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => self::day(30), 'checkOut' => self::day(32), 'adults' => 2])->json('offers.0');
        $this->assertSame('338.00', $offer['totals']['roomsTotal'], '139 Grundpreis + 199 Tagespreis');
        $this->assertTrue($offer['priceVaries']);
        $this->assertSame(['BASE', 'DATE'], array_column($offer['nightPrices'], 'source'));

        $this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => self::day(-1), 'checkOut' => self::day(1), 'adults' => 1])
            ->assertStatus(400)->assertJson(['error' => 'Die Anreise kann nicht in der Vergangenheit liegen.']);
    }

    #[Test]
    public function erfolgreiche_buchung_speichert_alle_positionen(): void
    {
        Event::fake([BookingPlaced::class]);

        // Zeitraum ohne Satzwechsel der Kurtaxe (Jahreswechsel testet ein eigener Fall).
        [$in, $out] = self::sameYearRange(10, 3);

        $payload = $this->bookingPayload('DZ', $in, $out, [
            'adults' => 2, 'children' => 1, 'breakfast' => true, 'bedType' => 'DOPPELBETT',
        ]);
        // 3 Personen passen nicht ins Doppelzimmer
        $this->book($payload)->assertStatus(409);

        $payload = $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'breakfast' => true]);
        $res = $this->book($payload)->assertCreated();

        $b = $res->json('booking');
        $this->assertMatchesRegularExpression('/^AT-\d{4}-\d{6}$/', $b['bookingNumber']);
        $this->assertFalse($b['duplicate']);
        $this->assertSame('CONFIRMED', $b['status']);
        // 3 x 139 = 417, Langzeitrabatt 10 % = 41.70, Fruehstueck 2x3x15 = 90, Kurtaxe 2x3x2.50 = 15
        $this->assertSame('417.00', $b['totals']['roomsTotal']);
        $this->assertSame('41.70', $b['totals']['discountTotal']);
        $this->assertSame('90.00', $b['totals']['breakfastTotal']);
        $this->assertSame('15.00', $b['totals']['cityTaxTotal']);
        $this->assertSame('480.30', $b['totals']['total']);

        $booking = Booking::query()->sole();
        $this->assertSame('480.30', $booking->total_amount);
        $this->assertSame('105.00', $booking->extras_total, 'Fruehstueck + Kurtaxe');
        $this->assertSame('PAY_AT_HOTEL', $booking->payment_method->value);
        $this->assertNull($booking->updated_at);

        $room = BookingRoom::query()->sole();
        $this->assertNull($room->room_id, 'Zuteilung erst im PMS');
        $this->assertSame(3, BookingRoomNight::count());
        $this->assertSame(['FRUEHSTUECK' => 1, 'KURTAXE' => 1], [
            'FRUEHSTUECK' => BookingExtra::query()->whereHas('serviceItem', fn ($q) => $q->where('code', 'BREAKFAST'))->count(),
            'KURTAXE' => BookingExtra::query()->whereHas('serviceItem', fn ($q) => $q->where('code', 'CITY_TAX'))->count(),
        ]);

        $snapshot = $booking->cancellation_policy_snapshot;
        $this->assertSame('STANDARD', $snapshot['code']);
        $this->assertTrue($snapshot['consent']['terms']);
        $this->assertFalse($snapshot['consent']['cancellation']['displayConfirmed'], 'ohne mitgeschickten Hash: nicht bestaetigt');

        Event::assertDispatched(BookingPlaced::class, fn ($e) => $e->bookingId === $booking->id && ! $e->duplicate);
    }

    #[Test]
    public function kurtaxe_ueber_den_jahreswechsel_je_satz_eine_zeile(): void
    {
        // Feste Daten ueber den Satzwechsel 31.12.2026 / 01.01.2027 - nur sinnvoll, solange sie in der Zukunft liegen.
        if (strcmp(self::day(0), '2026-12-29') > 0) {
            $this->markTestSkipped('Jahreswechsel 2026/27 liegt in der Vergangenheit.');
        }

        $res = $this->book($this->bookingPayload('EZ', '2026-12-30', '2027-01-02'))->assertCreated();
        $this->assertSame('7.80', $res->json('booking.totals.cityTaxTotal'), '2 x 2.50 + 1 x 2.80');

        $extras = BookingExtra::query()->whereHas('serviceItem', fn ($q) => $q->where('code', 'CITY_TAX'))->orderBy('id')->get();
        $this->assertSame([['2.50', 2, '5.00'], ['2.80', 1, '2.80']], $extras->map(fn ($e) => [$e->unit_price, $e->quantity, $e->total_amount])->all());
    }

    #[Test]
    public function wiederholte_anfrage_legt_keine_zweite_buchung_an(): void
    {
        $payload = $this->bookingPayload('DZ', self::day(50), self::day(52), ['adults' => 2]);

        $first = $this->book($payload)->assertCreated()->json('booking');
        $second = $this->book($payload)->assertCreated()->json('booking');

        $this->assertTrue($second['duplicate']);
        $this->assertSame($first['bookingNumber'], $second['bookingNumber']);
        $this->assertSame(1, Booking::count());
    }

    #[Test]
    public function geaenderter_preis_fuehrt_nicht_zur_buchung(): void
    {
        $res = $this->book($this->bookingPayload('EZ', self::day(20), self::day(21), ['expectedTotal' => '90.00']))
            ->assertStatus(409)
            ->assertJsonPath('details.priceChanged', true)
            ->assertJsonPath('details.actualTotal', '94.50');

        $this->assertStringContainsString('Preis hat sich', $res->json('error'));
        $this->assertSame(0, Booking::count());

        $this->book($this->bookingPayload('EZ', self::day(20), self::day(21), ['expectedTotal' => '94.50']))->assertCreated();
    }

    #[Test]
    public function geaenderte_stornobedingungen_fuehren_nicht_zur_buchung(): void
    {
        $search = $this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => self::day(20), 'checkOut' => self::day(21), 'adults' => 1]);
        $hash = $search->json('cancellation.hash');

        // Der Betrieb aendert die Frist zwischen Anzeige und Absenden.
        CancellationRule::query()->update(['applies_from_days_before' => 7]);

        $this->book($this->bookingPayload('EZ', self::day(20), self::day(21), ['acceptedPolicyHash' => $hash]))
            ->assertStatus(409)->assertJsonPath('details.policyChanged', true);
        $this->assertSame(0, Booking::count());

        $newHash = $this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => self::day(20), 'checkOut' => self::day(21), 'adults' => 1])->json('cancellation.hash');
        $this->book($this->bookingPayload('EZ', self::day(20), self::day(21), ['acceptedPolicyHash' => $newHash]))->assertCreated();
        $this->assertTrue(Booking::query()->sole()->cancellation_policy_snapshot['consent']['cancellation']['displayConfirmed']);
    }

    #[Test]
    public function ungueltige_daten_werden_abgewiesen(): void
    {
        $base = fn (array $o) => $this->bookingPayload('EZ', self::day(20), self::day(21), $o);

        $this->book($base(['acceptedTerms' => false]))->assertStatus(400)->assertJsonFragment(['error' => 'Bitte bestätigen Sie die Buchungsbedingungen und die Datenschutzerklärung.']);
        $this->book($base(['bedType' => 'HAENGEMATTE']))->assertStatus(400)->assertJsonFragment(['error' => 'Bitte eine gültige Bettart wählen.']);
        $this->book($base(['roomTypeId' => 0]))->assertStatus(400);
        $this->book($base(['guest' => self::guest('kein-at-zeichen')]))->assertStatus(400)->assertJsonPath('details.field', 'email');
        $this->book($base(['guest' => self::guest('a@test.invalid', ['firstName' => 'Anna2'])]))->assertStatus(400)->assertJsonPath('details.field', 'firstName');
        $this->book($base(['checkOut' => self::day(20)]))->assertStatus(400);
        $this->book($base(['checkIn' => '2027-02-30', 'checkOut' => '2027-03-02']))->assertStatus(400)->assertJson(['error' => 'Die Datumsangaben sind ungültig.']);
        $this->call('POST', '/api/hotel/buchung', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '[1,2]')->assertStatus(400);

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, Guest::count());
    }

    #[Test]
    public function nicht_verfuegbares_zimmer_wird_abgewiesen(): void
    {
        $this->leaveRooms('EZ', 0, self::day(20), self::day(25));

        $this->book($this->bookingPayload('EZ', self::day(21), self::day(22)))
            ->assertStatus(409)->assertJson(['error' => 'Diese Zimmerart ist für den gewählten Zeitraum nicht mehr verfügbar.']);
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function verlangte_kartengarantie_ohne_anbieter_erzeugt_keine_buchung(): void
    {
        RatePlan::query()->update(['card_guarantee_required' => true]);

        $this->book($this->bookingPayload('EZ', self::day(20), self::day(21)))
            ->assertStatus(503)->assertJson(['error' => 'Die Kartenhinterlegung ist derzeit nicht verfügbar.']);
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function fehler_waehrend_der_buchung_rollt_alles_zurueck(): void
    {
        BookingRoomNight::creating(function () {
            throw new RuntimeException('Testfehler nach dem Anlegen von Buchung und Gast');
        });

        try {
            $this->withoutExceptionHandling();
            $this->book($this->bookingPayload('EZ', self::day(20), self::day(22)));
            $this->fail('Der Fehler wurde nicht weitergereicht');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Testfehler', $e->getMessage());
        } finally {
            BookingRoomNight::flushEventListeners();
        }

        $this->assertSame(0, Booking::count(), 'Buchung zurueckgerollt');
        $this->assertSame(0, BookingRoom::count(), 'Buchungszimmer zurueckgerollt');
        $this->assertSame(0, Guest::count(), 'Neuer Gast zurueckgerollt');
    }

    #[Test]
    public function missbrauchsgrenze_je_adresse(): void
    {
        RateLimiter::clear('buchung-adresse:'.sha1('limit@test.invalid'));

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.9.0.{$i}"])
                ->book($this->bookingPayload('EZ', self::day(60 + 2 * $i), self::day(61 + 2 * $i), ['guest' => self::guest('limit@test.invalid')]))
                ->assertCreated();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.0.99'])
            ->book($this->bookingPayload('EZ', self::day(90), self::day(91), ['guest' => self::guest('limit@test.invalid')]))
            ->assertStatus(429)->assertHeader('Retry-After');
    }
}
