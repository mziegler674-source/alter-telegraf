<?php

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\CancellationPolicy;
use App\Models\CancellationRule;
use App\Models\Hotel;
use App\Models\Promotion;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\RoomTypeAmenity;
use App\Models\ServiceItem;
use Illuminate\Database\Seeder;

/**
 * Hotel-Grunddaten fuer die TESTDATENBANK - uebertragen aus
 * scripts/seed-hotel.mjs und ALTER_TELEGRAF_DEFAULTS (lib/hotel/constants.ts)
 * der Quelle. Werte unveraendert (Stand der Quelle, Betreiberangaben vom
 * 03./04.10.2026). Keine Personendaten, keine Buchungen.
 *
 * Idempotent: sucht ueber den fachlichen Schluessel, legt nur Fehlendes an.
 * Laeuft nur gegen alter_telegraf_test_mysql (App\Support\DatabaseGuard).
 */
class HotelSeeder extends Seeder
{
    public const ROOM_TYPES = [
        ['code' => 'EZ', 'name' => 'Einzelzimmer', 'slug' => 'einzelzimmer', 'standard_occupancy' => 1, 'max_occupancy' => 1, 'max_adults' => 1, 'sort_order' => 10],
        ['code' => 'DZ', 'name' => 'Doppelzimmer', 'slug' => 'doppelzimmer', 'standard_occupancy' => 2, 'max_occupancy' => 2, 'max_adults' => 2, 'sort_order' => 20],
        ['code' => 'DZS', 'name' => 'Doppelzimmer mit Schlafsofa', 'slug' => 'doppelzimmer-mit-schlafsofa', 'standard_occupancy' => 2, 'max_occupancy' => 4, 'max_adults' => 4, 'sort_order' => 30],
    ];

    /** number => [type, bedType, maxOccupancy, bedConfiguration, notes] */
    public const ROOMS = [
        '11' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '12' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '14' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '15' => ['DZ', 'DOPPELBETT', 2, '1 Doppelbett', null],
        '16' => ['DZ', 'DOPPELBETT', 2, '1 Doppelbett', null],
        '17' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '18' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '19' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '20' => ['EZ', 'EINZELBETT', 1, '1 Einzelbett', null],
        '21' => ['DZS', 'DOPPELBETT_PLUS_ZWEI', 4, '1 Doppelbett + 2 weitere Betten', null],
        '22' => ['DZS', 'DOPPELBETT_PLUS_ZWEI', 4, '1 Doppelbett + 2 weitere Betten', null],
        '23' => ['DZ', 'DOPPELBETT', 2, '1 Doppelbett', null],
        '24' => ['DZS', 'DOPPELBETT_PLUS_ZWEI', 4, '1 Doppelbett + 2 weitere Betten', null],
        '25' => ['DZ', 'DOPPELBETT', 2, '1 Doppelbett', null],
        '26' => ['DZS', 'DREI_BETTEN', 3, '3 Betten', 'Belegung bis 3 Personen.'],
        '27' => ['DZ', 'ZWEI_EINZELBETTEN', 2, '2 Betten', null],
        '28' => ['DZ', 'ZWEI_EINZELBETTEN', 2, '2 Betten', null],
    ];

    public const BASE_PRICES = [
        ['EZ', 1, '92.00'],
        ['DZ', 2, '139.00'],
        ['DZS', 3, '159.00'],
        ['DZS', 4, '189.00'],
    ];

    public const LONG_STAY_TIERS = [[3, '10.00'], [5, '15.00'], [7, '20.00']];

    public function run(): void
    {
        $hotel = Hotel::query()->firstOrCreate(['slug' => 'alter-telegraf'], [
            'name' => 'Hotel Alter Telegraf',
            'street' => 'Grabenstraße 12',
            'postal_code' => '8010',
            'city' => 'Graz',
            'country_code' => 'AT',
            'phone' => '+43 316 686558',
            'email' => 'hotel@altertelegraf.at',
            'timezone' => 'Europe/Vienna',
            'currency' => 'EUR',
            'check_in_from' => '16:00',
            'check_out_until' => '12:00',
            'reception_from' => '08:00',
            'reception_until' => '22:00',
        ]);

        $types = [];
        foreach (self::ROOM_TYPES as $t) {
            $types[$t['code']] = RoomType::query()->firstOrCreate(
                ['hotel_id' => $hotel->id, 'code' => $t['code']],
                [...$t, 'breakfast_included' => false, 'pricing_mode' => 'PER_ROOM', 'active' => true],
            );
        }

        foreach (self::ROOMS as $number => [$type, $bed, $max, $config, $notes]) {
            Room::query()->firstOrCreate(['hotel_id' => $hotel->id, 'number' => (string) $number], [
                'room_type_id' => $types[$type]->id, 'bed_type' => $bed, 'max_occupancy' => $max,
                'bed_configuration' => $config, 'notes' => $notes,
            ]);
        }

        $policy = CancellationPolicy::query()->firstOrCreate(['hotel_id' => $hotel->id, 'code' => 'STANDARD'], [
            'name' => 'Standard-Stornierungsbedingungen',
            'description' => 'Kostenlose Stornierung bis 3 Tage vor Anreise.',
            'no_show_fee_percent' => '100.00',
            'active' => true,
        ]);
        CancellationRule::query()->firstOrCreate(['policy_id' => $policy->id, 'applies_from_days_before' => 3], [
            'basis' => 'PERCENT_OF_TOTAL', 'fee_percent' => '100.00', 'fee_amount' => null,
        ]);

        foreach ([['STANDARD_OHNE_FRUEHSTUECK', 'Standard ohne Fruehstueck', 'Uebernachtung ohne Verpflegung.', 'ROOM_ONLY', 10],
            ['STANDARD_MIT_FRUEHSTUECK', 'Standard mit Fruehstueck', 'Uebernachtung inklusive Fruehstueck.', 'BREAKFAST', 20]] as [$code, $name, $desc, $meal, $sort]) {
            RatePlan::query()->firstOrCreate(['hotel_id' => $hotel->id, 'code' => $code], [
                'name' => $name, 'description' => $desc, 'meal_plan' => $meal, 'sort_order' => $sort,
                'active' => true, 'card_guarantee_required' => false, 'cancellation_policy_id' => $policy->id,
            ]);
        }

        $standard = RatePlan::query()->where('hotel_id', $hotel->id)->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->sole();

        foreach (self::BASE_PRICES as [$type, $occupancy, $amount]) {
            RatePrice::query()->firstOrCreate(
                ['rate_plan_id' => $standard->id, 'room_type_id' => $types[$type]->id, 'occupancy' => $occupancy, 'date' => null],
                ['amount' => $amount],
            );
        }

        ServiceItem::query()->firstOrCreate(['hotel_id' => $hotel->id, 'code' => 'BREAKFAST'], [
            'name' => 'Frühstück', 'description' => 'Pro Person und Nacht.', 'price' => '15.00',
            'unit' => 'PER_PERSON_NIGHT', 'active' => true, 'sort_order' => 10,
        ]);

        foreach ([['WLAN', 'WLAN', 'wlan', 10, true], ['SAT_TV', 'SAT-TV', 'tv', 20, true], ['KLIMA', 'Klimaanlage', 'klima', 30, true],
            ['BAD_WC', 'Bad/WC', 'bad', 40, true], ['FOEHN', 'Föhn', 'foehn', 50, true], ['SAFE', 'Zimmersafe', 'safe', 60, false]] as [$code, $name, $icon, $sort, $all]) {
            $amenity = Amenity::query()->firstOrCreate(['hotel_id' => $hotel->id, 'code' => $code], ['name' => $name, 'icon' => $icon, 'sort_order' => $sort]);

            if ($all) {
                foreach ($types as $type) {
                    RoomTypeAmenity::query()->firstOrCreate(['room_type_id' => $type->id, 'amenity_id' => $amenity->id]);
                }
            }
        }

        foreach (self::LONG_STAY_TIERS as [$minNights, $percent]) {
            Promotion::query()->firstOrCreate(['hotel_id' => $hotel->id, 'code' => "LONGSTAY_{$minNights}"], [
                'name' => "Langzeitrabatt ab {$minNights} Nächten",
                'description' => 'Automatischer Rabatt ab einer Mindestanzahl an Nächten.',
                'type' => 'BASIC', 'channel' => 'PUBLIC', 'discount_percent' => $percent,
                'min_stay_nights' => $minNights, 'active' => true,
            ]);
        }
    }
}
