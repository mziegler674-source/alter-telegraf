<?php

namespace Tests\Feature\Hotel;

use App\Models\CancellationRule;
use App\Models\Hotel;
use App\Models\RatePrice;
use App\Models\Restaurant;
use App\Models\Room;
use App\Models\RoomType;
use Database\Seeders\GrunddatenSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Belegte Grunddaten: vollstaendig, idempotent und streng additiv. */
class GrunddatenSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, int> */
    private function counts(): array
    {
        $out = [];
        foreach (['restaurants', 'hotels', 'room_types', 'rooms', 'cancellation_policies', 'cancellation_rules', 'rate_plans',
            'rate_prices', 'service_items', 'amenities', 'room_type_amenities', 'promotions', 'guests', 'bookings', 'users'] as $t) {
            $out[$t] = DB::table($t)->count();
        }

        return $out;
    }

    #[Test]
    public function leere_datenbank_erhaelt_alle_belegten_grunddaten(): void
    {
        $this->seed(GrunddatenSeeder::class);

        $this->assertSame(['restaurants' => 1, 'hotels' => 1, 'room_types' => 3, 'rooms' => 17, 'cancellation_policies' => 1,
            'cancellation_rules' => 3, 'rate_plans' => 2, 'rate_prices' => 4, 'service_items' => 1, 'amenities' => 6,
            'room_type_amenities' => 15, 'promotions' => 3, 'guests' => 0, 'bookings' => 0, 'users' => 0], $this->counts());

        $rules = CancellationRule::query()->orderBy('applies_from_days_before')->get()
            ->map(fn ($r) => [$r->applies_from_days_before, (string) $r->fee_percent])->all();
        $this->assertSame([[7, '90.00'], [28, '70.00'], [89, '40.00']], $rules);

        $prices = RatePrice::query()->join('room_types', 'room_types.id', '=', 'rate_prices.room_type_id')
            ->orderBy('rate_prices.amount')->get(['room_types.code', 'rate_prices.occupancy', 'rate_prices.amount'])
            ->map(fn ($p) => [$p->code, $p->occupancy, (string) $p->amount])->all();
        $this->assertSame([['EZ', 1, '92.00'], ['DZ', 2, '139.00'], ['DZS', 3, '159.00'], ['DZS', 4, '189.00']], $prices);

        // 7 EZ, 6 DZ, 4 DZS laut Betreiberkorrektur vom 03.10.2026.
        $perType = Room::query()->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->selectRaw('room_types.code c, count(*) n')->groupBy('room_types.code')->pluck('n', 'c')->map(fn ($n) => (int) $n)->sortKeys()->all();
        $this->assertSame(['DZ' => 6, 'DZS' => 4, 'EZ' => 7], $perType);
    }

    #[Test]
    public function zweiter_lauf_aendert_nichts(): void
    {
        $this->seed(GrunddatenSeeder::class);
        $before = $this->counts();
        $snapshot = DB::table('hotels')->get()->toJson().DB::table('rate_prices')->get()->toJson();

        $this->seed(GrunddatenSeeder::class);

        $this->assertSame($before, $this->counts());
        $this->assertSame($snapshot, DB::table('hotels')->get()->toJson().DB::table('rate_prices')->get()->toJson());
    }

    #[Test]
    public function vorhandene_eigene_eingaben_bleiben_unberuehrt_und_werden_nicht_vermischt(): void
    {
        Restaurant::query()->create(['slug' => 'alter-telegraf', 'name' => 'Eigener Name']);
        $hotel = Hotel::query()->create(['slug' => 'alter-telegraf', 'name' => 'Eigenes Hotel', 'timezone' => 'Europe/Vienna',
            'currency' => 'EUR', 'country_code' => 'AT', 'street' => 'Teststraße 1', 'postal_code' => '8010', 'city' => 'Graz',
            'phone' => '+43 1 0', 'email' => 'hotel@example.invalid', 'reception_from' => '08:00', 'reception_until' => '20:00', 'check_in_from' => '15:00', 'check_out_until' => '11:00']);
        RoomType::query()->create(['hotel_id' => $hotel->id, 'code' => 'SUITE', 'name' => 'Suite', 'slug' => 'suite',
            'standard_occupancy' => 2, 'max_occupancy' => 2, 'max_adults' => 2, 'sort_order' => 1,
            'breakfast_included' => false, 'pricing_mode' => 'PER_ROOM', 'active' => true]);

        $this->seed(GrunddatenSeeder::class);

        $hotel->refresh();
        $this->assertSame('Eigenes Hotel', $hotel->name);
        $this->assertSame('15:00', substr((string) $hotel->check_in_from, 0, 5));
        $this->assertSame('Eigener Name', Restaurant::query()->sole()->name);
        // Eigene Zimmerarten: keine fremden Zimmerarten, Zimmer oder Preise dazugemischt.
        $this->assertSame(['SUITE'], RoomType::query()->pluck('code')->all());
        $this->assertSame(0, Room::query()->count());
        $this->assertSame(0, RatePrice::query()->count());
    }
}
