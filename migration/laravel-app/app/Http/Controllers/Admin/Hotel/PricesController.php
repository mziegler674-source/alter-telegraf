<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Pricing;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\RoomType;
use App\Models\ServiceItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/preise - Grundpreise je Belegung, Fruehstueck,
 * Langzeitrabatte (app/api/admin/hotel/preise/route.ts). Datierte
 * Tagespreise bleiben unberuehrt (Preiskalender).
 */
class PricesController extends Controller
{
    public static function parseAmount(mixed $raw, string $label): string
    {
        $value = (string) preg_replace('/,/', '.', Js::trim(Js::toJsString($raw ?? '')), 1);

        if (! preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value)) {
            throw new HttpError(400, "{$label}: Bitte einen gültigen Betrag eingeben, z. B. 139,00.");
        }

        return $value;
    }

    public static function parseInteger(mixed $raw, string $label, int|float $min, int|float $max): int
    {
        $value = Js::toNumber($raw);

        if (! Js::isInteger($value) || $value < $min || $value > $max) {
            $minText = Js::toJsString($min);
            $maxText = Js::toJsString($max);
            throw new HttpError(400, "{$label} muss zwischen {$minText} und {$maxText} liegen.");
        }

        return (int) $value;
    }

    /** Standard-Rate-Plan: Code STANDARD_OHNE_FRUEHSTUECK, sonst erster ROOM_ONLY. */
    public static function standardRatePlan(int $hotelId): RatePlan
    {
        return RatePlan::query()->where('hotel_id', $hotelId)->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->first()
            ?? RatePlan::query()->where('hotel_id', $hotelId)->where('meal_plan', 'ROOM_ONLY')->orderBy('sort_order')->orderBy('id')->first()
            ?? throw new HttpError(409, 'Es ist kein Rate Plan vorhanden. Bitte zuerst die Hotel-Grunddaten einrichten.');
    }

    public function show(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $plan = self::standardRatePlan($hotel->id);

        $types = RoomType::query()->where('hotel_id', $hotel->id)->where('active', true)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $prices = RatePrice::query()->where('rate_plan_id', $plan->id)->whereNull('date')->orderBy('id')->get();
        $breakfast = ServiceItem::query()->where('hotel_id', $hotel->id)->where('code', Pricing::BREAKFAST_SERVICE_CODE)->first();
        $tiers = Promotion::query()->where('hotel_id', $hotel->id)->where('type', 'BASIC')->orderBy('id')->get();

        $longStay = $tiers
            ->filter(fn ($t) => str_starts_with($t->code, Pricing::LONG_STAY_CODE_PREFIX) && $t->min_stay_nights)
            ->map(fn ($t) => [
                'minNights' => (int) $t->min_stay_nights,
                'percent' => Js::decimalToNumber($t->getRawOriginal('discount_percent')),
                'active' => (bool) $t->active,
            ])
            ->sortBy('minNights')->values()->all();

        return RoomTypesController::json([
            'roomTypes' => ApiRow::list($types, ['id', 'code', 'name', 'standardOccupancy', 'maxOccupancy']),
            'prices' => $prices->map(fn ($p) => ['roomTypeId' => (int) $p->room_type_id, 'occupancy' => (int) $p->occupancy, 'amount' => (string) $p->getRawOriginal('amount')])->all(),
            'breakfastPrice' => $breakfast ? (string) $breakfast->getRawOriginal('price') : Pricing::DEFAULT_BREAKFAST_PRICE,
            'discountTiers' => $longStay,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $plan = self::standardRatePlan($hotel->id);
        $body = In::body($request);

        if (! is_array($body['prices'] ?? null) || ! array_is_list($body['prices'])) {
            throw new HttpError(400, 'Ungültige Preisangaben.');
        }

        $byId = RoomType::query()->where('hotel_id', $hotel->id)->get(['id', 'name', 'max_occupancy'])->keyBy('id');

        $prices = [];
        foreach ($body['prices'] as $entry) {
            $row = is_array($entry) ? $entry : [];
            $roomTypeId = self::parseInteger($row['roomTypeId'] ?? null, 'Zimmerart', 1, 9007199254740991);
            $type = $byId[$roomTypeId] ?? throw new HttpError(400, 'Unbekannte Zimmerart.');
            $prices[] = [
                'roomTypeId' => $roomTypeId,
                'occupancy' => self::parseInteger($row['occupancy'] ?? null, "{$type->name}: Belegung", 1, (int) $type->max_occupancy),
                'amount' => self::parseAmount($row['amount'] ?? null, "{$type->name}: Preis"),
            ];
        }

        $seen = [];
        foreach ($prices as $p) {
            $key = "{$p['roomTypeId']}-{$p['occupancy']}";
            if (isset($seen[$key])) {
                throw new HttpError(400, 'Für dieselbe Belegung wurden zwei Preise angegeben.');
            }
            $seen[$key] = true;
        }

        $breakfastPrice = self::parseAmount($body['breakfastPrice'] ?? null, 'Frühstück');

        if (! is_array($body['discountTiers'] ?? null) || ! array_is_list($body['discountTiers'])) {
            throw new HttpError(400, 'Ungültige Rabattangaben.');
        }

        $tiers = [];
        foreach ($body['discountTiers'] as $entry) {
            $row = is_array($entry) ? $entry : [];
            $tiers[] = [
                'minNights' => self::parseInteger($row['minNights'] ?? null, 'Rabatt: Nächte', 1, 365),
                'percent' => self::parseAmount($row['percent'] ?? null, 'Rabatt: Prozent'),
            ];
        }

        foreach ($tiers as $t) {
            if ((float) $t['percent'] > 100) {
                throw new HttpError(400, 'Ein Rabatt darf nicht über 100 % liegen.');
            }
        }

        if (count(array_unique(array_column($tiers, 'minNights'))) !== count($tiers)) {
            throw new HttpError(400, 'Für dieselbe Nächtezahl wurden zwei Rabatte angegeben.');
        }

        DB::transaction(function () use ($plan, $prices, $hotel, $breakfastPrice, $tiers) {
            // Grundpreise ersetzen; datierte Saisonpreise bleiben.
            $existing = RatePrice::query()->where('rate_plan_id', $plan->id)->whereNull('date')->get(['id', 'room_type_id', 'occupancy']);
            $wanted = array_flip(array_map(fn ($p) => "{$p['roomTypeId']}-{$p['occupancy']}", $prices));

            $existingByKey = [];
            foreach ($existing as $row) {
                $key = "{$row->room_type_id}-{$row->occupancy}";
                if (! isset($wanted[$key])) {
                    RatePrice::query()->whereKey($row->id)->delete();
                } else {
                    $existingByKey[$key] = $row->id;
                }
            }

            foreach ($prices as $p) {
                $id = $existingByKey["{$p['roomTypeId']}-{$p['occupancy']}"] ?? null;
                if ($id) {
                    RatePrice::query()->whereKey($id)->update(['amount' => $p['amount']]);
                } else {
                    RatePrice::query()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $p['roomTypeId'], 'occupancy' => $p['occupancy'], 'amount' => $p['amount']]);
                }
            }

            // Fruehstueck als Zusatzleistung pro Person und Nacht.
            $breakfast = ServiceItem::query()->where('hotel_id', $hotel->id)->where('code', Pricing::BREAKFAST_SERVICE_CODE)->first(['id']);
            if ($breakfast) {
                ServiceItem::query()->whereKey($breakfast->id)->update(['price' => $breakfastPrice]);
            } else {
                ServiceItem::query()->create([
                    'hotel_id' => $hotel->id, 'code' => Pricing::BREAKFAST_SERVICE_CODE, 'name' => 'Frühstück',
                    'description' => 'Pro Person und Nacht.', 'price' => $breakfastPrice, 'unit' => 'PER_PERSON_NIGHT',
                    'active' => true, 'sort_order' => 10,
                ]);
            }

            // Langzeitrabatte ersetzen.
            $current = Promotion::query()->where('hotel_id', $hotel->id)->where('type', 'BASIC')->get(['id', 'code']);
            $wantedCodes = array_flip(array_map(fn ($t) => Pricing::LONG_STAY_CODE_PREFIX.$t['minNights'], $tiers));
            $currentByCode = [];
            foreach ($current as $promo) {
                $currentByCode[$promo->code] = $promo->id;
                if (str_starts_with($promo->code, Pricing::LONG_STAY_CODE_PREFIX) && ! isset($wantedCodes[$promo->code])) {
                    Promotion::query()->whereKey($promo->id)->toBase()->delete();
                }
            }

            foreach ($tiers as $t) {
                $code = Pricing::LONG_STAY_CODE_PREFIX.$t['minNights'];
                $data = [
                    'name' => "Langzeitrabatt ab {$t['minNights']} Nächten",
                    'discount_percent' => $t['percent'],
                    'min_stay_nights' => $t['minNights'],
                    'active' => true,
                ];
                $id = $currentByCode[$code] ?? null;
                if ($id) {
                    Promotion::query()->whereKey($id)->toBase()->update($data + ['updated_at' => HotelAdmin::now()]);
                } else {
                    Promotion::query()->create($data + [
                        'hotel_id' => $hotel->id, 'code' => $code, 'type' => 'BASIC', 'channel' => 'PUBLIC',
                        'description' => 'Automatischer Rabatt ab einer Mindestanzahl an Nächten.',
                    ]);
                }
            }
        });

        return RoomTypesController::json(['success' => true]);
    }
}
