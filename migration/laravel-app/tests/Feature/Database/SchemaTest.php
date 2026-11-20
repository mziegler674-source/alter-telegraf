<?php

namespace Tests\Feature\Database;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\Restaurant;
use App\Models\RoomType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Prueft, dass das MySQL-Schema die Regeln der PostgreSQL-Quelle
 * (Contract 81680afa) gleichwertig durchsetzt.
 */
class SchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Alle 34 fachlichen Tabellen der Quelle (public + hotel). */
    private const TABLES = [
        'restaurants', 'users', 'daily_menus', 'menu_templates', 'menu_items', 'menu_cards',
        'reservations', 'email_logs',
        'hotels', 'hotel_users', 'room_types', 'rooms', 'amenities', 'room_type_amenities',
        'room_type_images', 'cancellation_policies', 'cancellation_rules', 'rate_plans',
        'rate_prices', 'inventories', 'promotions', 'promotion_room_types', 'promotion_rate_plans',
        'service_items', 'channel_mappings', 'room_blocks', 'guests', 'bookings', 'booking_rooms',
        'booking_room_nights', 'booking_room_guests', 'booking_extras', 'payment_events', 'sync_jobs',
    ];

    private function hotel(): Hotel
    {
        return Hotel::create([
            'name' => 'Testhotel', 'slug' => 'testhotel',
            'street' => 'Teststrasse 1', 'postal_code' => '8010', 'city' => 'Graz',
        ]);
    }

    private function roomType(Hotel $hotel, string $code = 'DZ'): RoomType
    {
        return RoomType::create([
            'hotel_id' => $hotel->id, 'code' => $code, 'name' => 'Doppelzimmer',
            'slug' => strtolower($code), 'standard_occupancy' => 2, 'max_occupancy' => 2,
        ]);
    }

    private function assertRejected(callable $fn, string $why): void
    {
        try {
            DB::transaction(fn () => $fn());
            $this->fail("Nicht abgewiesen: {$why}");
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    #[Test]
    public function alle_tabellen_der_quelle_existieren(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabelle fehlt: {$table}");
        }
        $this->assertCount(34, self::TABLES);
    }

    #[Test]
    public function alle_17_check_constraints_sind_vorhanden(): void
    {
        $count = DB::selectOne('SELECT COUNT(*) AS n FROM information_schema.check_constraints WHERE constraint_schema = DATABASE()')->n;

        $this->assertSame(17, (int) $count);
    }

    #[Test]
    public function geldbetraege_sind_decimal_und_nie_float(): void
    {
        $floats = DB::select("SELECT table_name, column_name FROM information_schema.columns
            WHERE table_schema = DATABASE() AND data_type IN ('float', 'double', 'real')");

        $this->assertSame([], $floats);

        $col = DB::selectOne("SELECT numeric_precision p, numeric_scale s FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'bookings' AND column_name = 'total_amount'");
        $this->assertSame([10, 2], [(int) $col->p, (int) $col->s]);
    }

    #[Test]
    public function betraege_bleiben_exakt(): void
    {
        $hotel = $this->hotel();
        $type = $this->roomType($hotel);
        $plan = RatePlan::create(['hotel_id' => $hotel->id, 'code' => 'STD', 'name' => 'Standard']);

        RatePrice::create(['rate_plan_id' => $plan->id, 'room_type_id' => $type->id, 'occupancy' => 2, 'amount' => '0.10']);
        RatePrice::create(['rate_plan_id' => $plan->id, 'room_type_id' => $type->id, 'occupancy' => 1, 'amount' => '0.20']);

        $sum = DB::selectOne('SELECT SUM(amount) AS s FROM rate_prices')->s;
        $this->assertSame('0.30', $sum);
        $this->assertSame('0.10', RatePrice::where('occupancy', 2)->first()->amount);
    }

    #[Test]
    public function nur_ein_grundpreis_je_belegung_trotz_null_datum(): void
    {
        $hotel = $this->hotel();
        $type = $this->roomType($hotel);
        $plan = RatePlan::create(['hotel_id' => $hotel->id, 'code' => 'STD', 'name' => 'Standard']);
        $base = ['rate_plan_id' => $plan->id, 'room_type_id' => $type->id, 'occupancy' => 2];

        RatePrice::create([...$base, 'amount' => '100.00']);

        // Zweiter Grundpreis (date NULL) fuer dieselbe Belegung: abgewiesen.
        $this->assertRejected(fn () => RatePrice::create([...$base, 'amount' => '110.00']), 'zweiter Grundpreis');

        // Tagespreise sind erlaubt, aber je Tag nur einer.
        RatePrice::create([...$base, 'date' => '2026-12-24', 'amount' => '150.00']);
        $this->assertRejected(fn () => RatePrice::create([...$base, 'date' => '2026-12-24', 'amount' => '160.00']), 'doppelter Tagespreis');
        RatePrice::create([...$base, 'date' => '2026-12-25', 'amount' => '150.00']);

        $this->assertSame(3, RatePrice::count());
    }

    #[Test]
    public function check_constraints_werden_durchgesetzt(): void
    {
        $hotel = $this->hotel();
        $type = $this->roomType($hotel);
        $guest = Guest::create(['first_name' => 'Test', 'last_name' => 'Gast']);

        $booking = fn (array $o = []) => Booking::create([
            'hotel_id' => $hotel->id, 'booking_number' => 'AT-TEST-'.uniqid(), 'guest_id' => $guest->id,
            'check_in' => '2026-12-07', 'check_out' => '2026-12-09',
            'rooms_total' => '200.00', 'extras_total' => '0.00', 'discount_total' => '0.00', 'total_amount' => '200.00',
            ...$o,
        ]);

        $this->assertRejected(fn () => $booking(['check_out' => '2026-12-07']), 'Abreise = Anreise');
        $this->assertRejected(fn () => $booking(['check_out' => '2026-12-06']), 'Abreise vor Anreise');
        $booking();

        $this->assertRejected(fn () => RoomType::create([
            'hotel_id' => $hotel->id, 'code' => 'X', 'name' => 'X', 'slug' => 'x',
            'standard_occupancy' => 3, 'max_occupancy' => 2,
        ]), 'max_occupancy < standard_occupancy');

        $this->assertRejected(fn () => DB::table('promotions')->insert([
            'hotel_id' => $hotel->id, 'code' => 'BEIDE', 'name' => 'x', 'type' => 'BASIC',
            'discount_percent' => 10, 'discount_amount' => 5,
        ]), 'Prozent UND Betrag');

        $this->assertRejected(fn () => DB::table('promotions')->insert([
            'hotel_id' => $hotel->id, 'code' => 'KEINE', 'name' => 'x', 'type' => 'BASIC',
            'discount_percent' => 0, 'discount_amount' => null,
        ]), 'weder Prozent noch Betrag');

        $this->assertRejected(fn () => DB::table('inventories')->insert([
            'room_type_id' => $type->id, 'date' => '2026-12-07', 'allotment' => 1, 'booked' => 2,
        ]), 'booked > allotment');
    }

    #[Test]
    public function eindeutigkeit_ist_gross_klein_sensitiv_wie_postgresql(): void
    {
        Restaurant::create(['name' => 'A', 'slug' => 'alter-telegraf']);
        // PostgreSQL-text unterscheidet Gross/Klein - MySQL mit _as_cs ebenso.
        Restaurant::create(['name' => 'B', 'slug' => 'Alter-Telegraf']);

        $this->assertRejected(fn () => Restaurant::create(['name' => 'C', 'slug' => 'alter-telegraf']), 'exaktes Duplikat');
        $this->assertSame(1, Restaurant::where('slug', 'alter-telegraf')->count());
    }

    #[Test]
    public function fremdschluessel_regeln_wie_in_der_quelle(): void
    {
        $hotel = $this->hotel();
        $guest = Guest::create(['first_name' => 'Test', 'last_name' => 'Gast']);
        Booking::create([
            'hotel_id' => $hotel->id, 'booking_number' => 'AT-FK-1', 'guest_id' => $guest->id,
            'check_in' => '2026-12-07', 'check_out' => '2026-12-08',
            'rooms_total' => '1.00', 'extras_total' => '0.00', 'discount_total' => '0.00', 'total_amount' => '1.00',
        ]);

        // guest <- booking: RESTRICT (NoAction). Ein Gast mit Buchung bleibt.
        $this->assertRejected(fn () => $guest->delete(), 'Gast mit Buchung geloescht');
        // hotel <- booking: RESTRICT
        $this->assertRejected(fn () => $hotel->delete(), 'Hotel mit Buchung geloescht');
    }

    #[Test]
    public function updated_at_bleibt_null_bis_zur_ersten_aenderung(): void
    {
        $hotel = $this->hotel();
        $this->assertNotNull($hotel->created_at);
        $this->assertNull($hotel->fresh()->updated_at);

        $hotel->update(['city' => 'Graz-Lend']);
        $this->assertNotNull($hotel->fresh()->updated_at);
    }

    #[Test]
    public function zeitstempel_werden_in_utc_gespeichert(): void
    {
        $tz = DB::selectOne('SELECT @@session.time_zone AS tz')->tz;
        $this->assertSame('+00:00', $tz);
        $this->assertSame('UTC', config('app.timezone'));
    }
}
