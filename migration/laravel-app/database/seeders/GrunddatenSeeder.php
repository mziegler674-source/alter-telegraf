<?php

namespace Database\Seeders;

use App\Models\Amenity;
use App\Models\CancellationPolicy;
use App\Models\CancellationRule;
use App\Models\Hotel;
use App\Models\Promotion;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\Restaurant;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\RoomTypeAmenity;
use App\Models\ServiceItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Belegte Grunddaten fuer die persoenliche Datenbank (alter_telegraf_local).
 *
 *   php artisan db:seed --class=GrunddatenSeeder
 *
 * Regeln (docs/DATENHALTUNG.md, docs/WEBSITE_AUDIT.md):
 * - Nur Werte mit Beleg in der Quelle A @ acb5aae. Quelle steht je Bereich.
 * - Rein additiv: Ein Bereich wird nur befuellt, wenn er fuer das Hotel noch
 *   LEER ist. Vorhandene Datensaetze werden nie geaendert, ergaenzt oder
 *   geloescht - auch nicht teilweise (keine Vermischung mit eigenen Eingaben).
 * - Keine Konten, keine Gaeste, keine Buchungen, keine Bilder, keine Texte
 *   ohne Beleg (Zimmerbeschreibungen, Groessen, Fotos: Benutzereingabe).
 * - Mehrfach ausfuehrbar; der zweite Lauf aendert nichts.
 *
 * Unterschied zu HotelSeeder (Testdatenbank, Paritaet mit A's Seed): Die
 * Stornostaffel entspricht dem Stand der Originaldatenbank seit 29.10.2026
 * (docs/freigaben.md Abschnitt 2), nicht dem veralteten Seed-Wert 3 Tage/100 %.
 */
class GrunddatenSeeder extends Seeder
{
    /** docs/freigaben.md Abschnitt 2, ausgefuehrt am 29.10.2026. */
    public const CANCELLATION_DESCRIPTION = 'Kostenlose Stornierung bis 89 Tage vor Anreise. Danach gilt die Staffelung der AGBH 2006.';

    /** [Tage vor Anreise, Gebuehr in %] */
    public const CANCELLATION_RULES = [[7, '90.00'], [28, '70.00'], [89, '40.00']];

    /** @var list<string> */
    public array $report = [];

    public function run(): void
    {
        DB::transaction(function () {
            // Restaurant: lib/site.ts / app/admin (Name "Alter Telegraf", Slug wie die Quelle).
            $restaurant = Restaurant::query()->where('slug', 'alter-telegraf')->first();
            $restaurant ?? Restaurant::query()->create(['slug' => 'alter-telegraf', 'name' => 'Alter Telegraf']);
            $this->note('Restaurant', $restaurant ? 'vorhanden, unveraendert' : 'angelegt');

            // Hotel-Stammdaten: lib/hotel/constants.ts ALTER_TELEGRAF_DEFAULTS.
            $hotel = Hotel::query()->where('slug', 'alter-telegraf')->first();
            if ($hotel) {
                $this->note('Hotel-Stammdaten', 'vorhanden, unveraendert');
            } else {
                $hotel = Hotel::query()->create([
                    'slug' => 'alter-telegraf', 'name' => 'Hotel Alter Telegraf',
                    'street' => 'Grabenstraße 12', 'postal_code' => '8010', 'city' => 'Graz', 'country_code' => 'AT',
                    'phone' => '+43 316 686558', 'email' => 'hotel@altertelegraf.at',
                    'timezone' => 'Europe/Vienna', 'currency' => 'EUR',
                    'check_in_from' => '16:00', 'check_out_until' => '12:00',
                    'reception_from' => '08:00', 'reception_until' => '22:00',
                ]);
                $this->note('Hotel-Stammdaten', 'angelegt');
            }

            // Zimmerarten und Zimmer: scripts/seed-hotel.mjs, Korrektur des Betreibers vom 03.10.2026.
            if (RoomType::query()->where('hotel_id', $hotel->id)->exists()) {
                $this->note('Zimmerarten', 'vorhanden, unveraendert');
            } else {
                foreach (HotelSeeder::ROOM_TYPES as $t) {
                    RoomType::query()->create([...$t, 'hotel_id' => $hotel->id, 'breakfast_included' => false, 'pricing_mode' => 'PER_ROOM', 'active' => true]);
                }
                $this->note('Zimmerarten', count(HotelSeeder::ROOM_TYPES).' angelegt');
            }
            $types = RoomType::query()->where('hotel_id', $hotel->id)->get()->keyBy('code');
            $haveAllTypes = collect(['EZ', 'DZ', 'DZS'])->every(fn ($c) => $types->has($c));

            if (Room::query()->where('hotel_id', $hotel->id)->exists()) {
                $this->note('Zimmer', 'vorhanden, unveraendert');
            } elseif (! $haveAllTypes) {
                $this->note('Zimmer', 'uebersprungen: eigene Zimmerarten ohne EZ/DZ/DZS');
            } else {
                foreach (HotelSeeder::ROOMS as $number => [$type, $bed, $max, $config, $notes]) {
                    Room::query()->create(['hotel_id' => $hotel->id, 'number' => (string) $number, 'room_type_id' => $types[$type]->id,
                        'bed_type' => $bed, 'max_occupancy' => $max, 'bed_configuration' => $config, 'notes' => $notes]);
                }
                $this->note('Zimmer', count(HotelSeeder::ROOMS).' angelegt');
            }

            // Stornobedingungen: Stand der Originaldatenbank seit 29.10.2026.
            $policy = CancellationPolicy::query()->where('hotel_id', $hotel->id)->orderBy('id')->first();
            if ($policy) {
                $this->note('Stornobedingungen', 'vorhanden, unveraendert');
            } else {
                $policy = CancellationPolicy::query()->create(['hotel_id' => $hotel->id, 'code' => 'STANDARD',
                    'name' => 'Standard-Stornierungsbedingungen', 'description' => self::CANCELLATION_DESCRIPTION,
                    'no_show_fee_percent' => '100.00', 'active' => true]);
                foreach (self::CANCELLATION_RULES as [$days, $percent]) {
                    CancellationRule::query()->create(['policy_id' => $policy->id, 'applies_from_days_before' => $days,
                        'basis' => 'PERCENT_OF_TOTAL', 'fee_percent' => $percent, 'fee_amount' => null]);
                }
                $this->note('Stornobedingungen', 'angelegt (89/40 %, 28/70 %, 7/90 %, Nichtanreise 100 %)');
            }

            // Tarife: scripts/seed-hotel.mjs (Namen unveraendert wie in der Originaldatenbank, docs/freigaben.md Abschnitt 7).
            if (RatePlan::query()->where('hotel_id', $hotel->id)->exists()) {
                $this->note('Tarife', 'vorhanden, unveraendert');
            } else {
                foreach ([['STANDARD_OHNE_FRUEHSTUECK', 'Standard ohne Fruehstueck', 'Uebernachtung ohne Verpflegung.', 'ROOM_ONLY', 10],
                    ['STANDARD_MIT_FRUEHSTUECK', 'Standard mit Fruehstueck', 'Uebernachtung inklusive Fruehstueck.', 'BREAKFAST', 20]] as [$code, $name, $desc, $meal, $sort]) {
                    RatePlan::query()->create(['hotel_id' => $hotel->id, 'code' => $code, 'name' => $name, 'description' => $desc,
                        'meal_plan' => $meal, 'sort_order' => $sort, 'active' => true, 'card_guarantee_required' => false,
                        'cancellation_policy_id' => $policy->id]);
                }
                $this->note('Tarife', '2 angelegt');
            }

            // Grundpreise: scripts/seed-hotel.mjs, "Vom Betreiber am 03.10.2026 final bestaetigt".
            $standard = RatePlan::query()->where('hotel_id', $hotel->id)->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->first();
            $hasPrices = RatePrice::query()->whereIn('rate_plan_id', RatePlan::query()->where('hotel_id', $hotel->id)->select('id'))->exists();
            if ($hasPrices) {
                $this->note('Preise', 'vorhanden, unveraendert');
            } elseif (! $standard || ! $haveAllTypes) {
                $this->note('Preise', 'uebersprungen: Tarif STANDARD_OHNE_FRUEHSTUECK oder Zimmerarten fehlen');
            } else {
                foreach (HotelSeeder::BASE_PRICES as [$type, $occupancy, $amount]) {
                    RatePrice::query()->create(['rate_plan_id' => $standard->id, 'room_type_id' => $types[$type]->id,
                        'occupancy' => $occupancy, 'date' => null, 'amount' => $amount]);
                }
                $this->note('Preise', count(HotelSeeder::BASE_PRICES).' Grundpreise angelegt');
            }

            // Fruehstueck 15,00 EUR p. P./Nacht: scripts/seed-hotel.mjs.
            if (ServiceItem::query()->where('hotel_id', $hotel->id)->exists()) {
                $this->note('Zusatzleistungen', 'vorhanden, unveraendert');
            } else {
                ServiceItem::query()->create(['hotel_id' => $hotel->id, 'code' => 'BREAKFAST', 'name' => 'Frühstück',
                    'description' => 'Pro Person und Nacht.', 'price' => '15.00', 'unit' => 'PER_PERSON_NIGHT', 'active' => true, 'sort_order' => 10]);
                $this->note('Zusatzleistungen', 'Frühstück angelegt');
            }

            // Ausstattung: scripts/seed-hotel.mjs (Quelle altertelegraf.at/zimmer). Zimmersafe ohne Zuordnung.
            if (Amenity::query()->where('hotel_id', $hotel->id)->exists()) {
                $this->note('Ausstattung', 'vorhanden, unveraendert');
            } else {
                foreach ([['WLAN', 'WLAN', 'wlan', 10, true], ['SAT_TV', 'SAT-TV', 'tv', 20, true], ['KLIMA', 'Klimaanlage', 'klima', 30, true],
                    ['BAD_WC', 'Bad/WC', 'bad', 40, true], ['FOEHN', 'Föhn', 'foehn', 50, true], ['SAFE', 'Zimmersafe', 'safe', 60, false]] as [$code, $name, $icon, $sort, $all]) {
                    $amenity = Amenity::query()->create(['hotel_id' => $hotel->id, 'code' => $code, 'name' => $name, 'icon' => $icon, 'sort_order' => $sort]);
                    if ($all && $haveAllTypes) {
                        foreach (['EZ', 'DZ', 'DZS'] as $c) {
                            RoomTypeAmenity::query()->create(['room_type_id' => $types[$c]->id, 'amenity_id' => $amenity->id]);
                        }
                    }
                }
                $this->note('Ausstattung', '6 angelegt, 5 allen Zimmerarten zugeordnet');
            }

            // Langzeitrabatte: scripts/seed-hotel.mjs ("Eigene Rabattstaffel des Hauses").
            if (Promotion::query()->where('hotel_id', $hotel->id)->exists()) {
                $this->note('Aktionen', 'vorhanden, unveraendert');
            } else {
                foreach (HotelSeeder::LONG_STAY_TIERS as [$minNights, $percent]) {
                    Promotion::query()->create(['hotel_id' => $hotel->id, 'code' => "LONGSTAY_{$minNights}",
                        'name' => "Langzeitrabatt ab {$minNights} Nächten",
                        'description' => 'Automatischer Rabatt ab einer Mindestanzahl an Nächten.',
                        'type' => 'BASIC', 'channel' => 'PUBLIC', 'discount_percent' => $percent,
                        'min_stay_nights' => $minNights, 'active' => true]);
                }
                $this->note('Aktionen', '3 Langzeitrabatte angelegt');
            }
        });

        foreach ($this->report as $line) {
            $this->command?->line('  '.$line);
        }
    }

    private function note(string $area, string $result): void
    {
        $this->report[] = str_pad($area, 20).$result;
    }
}
