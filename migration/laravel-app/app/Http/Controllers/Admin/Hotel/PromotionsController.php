<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Pricing;
use App\Domain\Hotel\Promotions;
use App\Domain\Hotel\RateCalendar;
use App\Domain\Hotel\Stay;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Promotion;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Models\ServiceItem;
use App\Services\Hotel\HotelData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/promotions - Rabattaktionen (app/api/admin/hotel/promotions/route.ts).
 * Die Rabattlogik steht in App\Domain\Hotel\Promotions und gilt fuer
 * Buchung und Vorschau gleichermassen. Langzeitstaffeln (LONGSTAY_*) werden
 * unter "Preise" gepflegt und lassen sich hier nur (de)aktivieren.
 */
class PromotionsController extends Controller
{
    private static function blank(mixed $raw): bool
    {
        return $raw === null || Js::trim(Js::toJsString($raw)) === '';
    }

    private static function readDate(array $body, string $key, string $label): ?string
    {
        $raw = $body[$key] ?? null;
        if (self::blank($raw)) {
            return null;
        }

        $value = Js::trim(Js::toJsString($raw));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new HttpError(400, "{$label} muss im Format JJJJ-MM-TT angegeben werden.");
        }
        if (! CalendarDate::isValid($value)) {
            throw new HttpError(400, "{$label} ist kein gültiges Datum.");
        }

        return $value;
    }

    private static function readNumber(array $body, string $key, string $label, int $max): int|float|null
    {
        $raw = $body[$key] ?? null;
        if (self::blank($raw)) {
            return null;
        }

        $value = Js::toNumber(preg_replace('/,/', '.', Js::toJsString($raw), 1));
        if (! is_finite((float) $value) || $value < 0 || $value > $max) {
            $maxText = Js::toJsString($max);
            throw new HttpError(400, "{$label} muss zwischen 0 und {$maxText} liegen.");
        }

        return $value;
    }

    private static function readIds(array $body, string $key, string $label): array
    {
        $raw = $body[$key] ?? null;
        if ($raw === null) {
            return [];
        }
        if (! is_array($raw) || ! array_is_list($raw)) {
            throw new HttpError(400, "{$label} muss eine Liste sein.");
        }

        $ids = [];
        foreach ($raw as $entry) {
            $n = Js::toNumber($entry);
            if (! Js::isInteger($n) || $n < 1) {
                throw new HttpError(400, "{$label} enthält eine ungültige ID.");
            }
            $ids[] = (int) $n;
        }

        return array_values(array_unique($ids));
    }

    private static function readInput(array $body): array
    {
        $type = In::enum($body, 'type', 'Art', Promotions::TYPES);
        $channel = In::enum($body, 'channel', 'Kanal', Promotions::CHANNELS);
        $percent = self::readNumber($body, 'discountPercent', 'Prozentsatz', 100) ?? 0;
        $amount = self::readNumber($body, 'discountAmount', 'Festbetrag', 100000);

        $f = [
            'name' => In::requiredText($body, 'name', 'Name', 120),
            'description' => In::text($body, 'description', 'Beschreibung', false, 1000),
            'type' => $type,
            'channel' => $channel,
            'active' => In::bool($body, 'active'),
            'requiresCode' => In::bool($body, 'requiresCode'),
            'discountPercent' => $percent,
            'discountAmount' => $amount,
            'bookingFrom' => self::readDate($body, 'bookingFrom', 'Buchbar ab'),
            'bookingTo' => self::readDate($body, 'bookingTo', 'Buchbar bis'),
            'stayFrom' => self::readDate($body, 'stayFrom', 'Anreise ab'),
            'arrivalTo' => self::readDate($body, 'arrivalTo', 'Anreise bis'),
            'departureFrom' => self::readDate($body, 'departureFrom', 'Abreise ab'),
            'stayTo' => self::readDate($body, 'stayTo', 'Abreise bis'),
            'minStayNights' => In::int($body, 'minStayNights', 'Mindestaufenthalt', false, 1, 365),
            'maxStayNights' => In::int($body, 'maxStayNights', 'Maximalaufenthalt', false, 1, 365),
            'earlyBookerDays' => In::int($body, 'earlyBookerDays', 'Frühbucher-Vorlauf', false, 1, 730),
            'lastMinuteDays' => In::int($body, 'lastMinuteDays', 'Last-Minute-Fenster', false, 1, 365),
            'roomTypeIds' => self::readIds($body, 'roomTypeIds', 'Zimmerarten'),
            'ratePlanIds' => self::readIds($body, 'ratePlanIds', 'Rate Plans'),
        ];

        $problems = Promotions::validate(array_intersect_key($f, array_flip([
            'type', 'discountPercent', 'discountAmount', 'bookingFrom', 'bookingTo', 'stayFrom', 'arrivalTo', 'departureFrom', 'stayTo',
            'minStayNights', 'maxStayNights', 'earlyBookerDays', 'lastMinuteDays',
        ])));

        if ($problems !== []) {
            throw new HttpError(400, implode(' ', $problems));
        }

        return $f;
    }

    private static function columns(array $in): array
    {
        return [
            'name' => $in['name'], 'description' => $in['description'], 'type' => $in['type'], 'channel' => $in['channel'],
            'active' => $in['active'], 'requires_code' => $in['requiresCode'],
            'discount_percent' => Money::toFixed2((float) $in['discountPercent']),
            'discount_amount' => $in['discountAmount'] === null ? null : Money::toFixed2((float) $in['discountAmount']),
            'booking_from' => $in['bookingFrom'], 'booking_to' => $in['bookingTo'], 'stay_from' => $in['stayFrom'],
            'arrival_to' => $in['arrivalTo'], 'departure_from' => $in['departureFrom'], 'stay_to' => $in['stayTo'],
            'min_stay_nights' => $in['minStayNights'], 'max_stay_nights' => $in['maxStayNights'],
            'early_booker_days' => $in['earlyBookerDays'], 'last_minute_days' => $in['lastMinuteDays'],
        ];
    }

    private static function setLinks(int $promotionId, int $hotelId, array $in): void
    {
        $types = RoomType::query()->where('hotel_id', $hotelId)->pluck('id')->all();
        $plans = RatePlan::query()->where('hotel_id', $hotelId)->pluck('id')->all();

        foreach ($in['roomTypeIds'] as $id) {
            if (! in_array($id, $types, true)) {
                throw new HttpError(400, 'Unbekannte Zimmerart.');
            }
        }
        foreach ($in['ratePlanIds'] as $id) {
            if (! in_array($id, $plans, true)) {
                throw new HttpError(400, 'Unbekannter Rate Plan.');
            }
        }

        DB::table('promotion_room_types')->where('promotion_id', $promotionId)->delete();
        DB::table('promotion_rate_plans')->where('promotion_id', $promotionId)->delete();
        foreach ($in['roomTypeIds'] as $id) {
            DB::table('promotion_room_types')->insert(['promotion_id' => $promotionId, 'room_type_id' => $id]);
        }
        foreach ($in['ratePlanIds'] as $id) {
            DB::table('promotion_rate_plans')->insert(['promotion_id' => $promotionId, 'rate_plan_id' => $id]);
        }
    }

    public function index(Request $request, HotelData $data): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $rows = Promotion::query()->where('hotel_id', $hotel->id)->orderBy('name')->orderBy('id')->get();
        $all = collect($data->promotions($hotel->id))->keyBy('id');

        $promotions = $rows->map(function (Promotion $row) use ($all) {
            $like = $all[$row->id];
            $like['discountPercent'] = (string) $row->getRawOriginal('discount_percent');
            $like['discountAmount'] = $row->getRawOriginal('discount_amount');

            return $like + [
                'description' => $row->description,
                'createdAt' => \App\Http\Admin\ApiRow::instant($row->getRawOriginal('created_at')),
                'managedUnderPricing' => Promotions::isLongStay($row->code),
                'conditions' => Promotions::describe($like),
            ];
        })->values()->all();

        $types = RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->get();
        $plans = RatePlan::query()->where('hotel_id', $hotel->id)->orderBy('id')->get();

        return RoomTypesController::json([
            'promotions' => $promotions,
            'roomTypes' => \App\Http\Admin\ApiRow::list($types, ['id', 'code', 'name', 'active']),
            'ratePlans' => \App\Http\Admin\ApiRow::list($plans, ['id', 'code', 'name']),
            'today' => RateCalendarController::today($hotel),
        ]);
    }

    public function store(Request $request, HotelData $data): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);

        if (($body['action'] ?? null) === 'preview') {
            return RoomTypesController::json($this->preview($hotel, $body, $data));
        }

        $code = In::code($body, 'code', 'Code');

        if (Promotions::isLongStay($code)) {
            throw new HttpError(400, 'Codes mit LONGSTAY_ sind für die Staffel unter „Preise“ reserviert.');
        }
        if (Promotion::query()->where('hotel_id', $hotel->id)->where('code', $code)->exists()) {
            throw new HttpError(409, "Der Code „{$code}“ wird bereits verwendet.");
        }

        $in = self::readInput($body);
        $promotion = Promotion::query()->create(['hotel_id' => $hotel->id, 'code' => $code] + self::columns($in));
        self::setLinks($promotion->id, $hotel->id, $in);

        return RoomTypesController::json(['success' => true, 'id' => $promotion->id], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $id = In::id($body);

        $promotion = Promotion::query()->where('id', $id)->where('hotel_id', $hotel->id)->first();
        if (! $promotion) {
            throw new HttpError(404, 'Aktion nicht gefunden.');
        }

        if (($body['action'] ?? null) === 'toggle') {
            Promotion::query()->whereKey($id)->toBase()->update(['active' => In::bool($body, 'active'), 'updated_at' => HotelAdmin::now()]);

            return RoomTypesController::json(['success' => true]);
        }

        if (Promotions::isLongStay($promotion->code)) {
            throw new HttpError(409, 'Langzeitstaffeln werden unter „Preise“ gepflegt. Hier lassen sie sich nur aktivieren oder deaktivieren.');
        }

        $in = self::readInput($body);
        Promotion::query()->whereKey($id)->toBase()->update(self::columns($in) + ['updated_at' => HotelAdmin::now()]);
        self::setLinks($id, $hotel->id, $in);

        return RoomTypesController::json(['success' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $id = In::id(In::body($request));

        $promotion = Promotion::query()->where('id', $id)->where('hotel_id', $hotel->id)->first();
        if (! $promotion) {
            throw new HttpError(404, 'Aktion nicht gefunden.');
        }
        if (Promotions::isLongStay($promotion->code)) {
            throw new HttpError(409, 'Langzeitstaffeln werden unter „Preise“ entfernt.');
        }

        Promotion::query()->whereKey($id)->toBase()->delete();

        return RoomTypesController::json(['success' => true]);
    }

    /** Vorschau fuer einen Beispielaufenthalt - gerechnet mit Stay::quote wie die Buchung. */
    private function preview($hotel, array $body, HotelData $data): array
    {
        $checkIn = Js::toJsString($body['checkIn'] ?? '');
        $checkOut = Js::toJsString($body['checkOut'] ?? '');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkOut)) {
            throw new HttpError(400, 'Bitte Anreise und Abreise angeben.');
        }
        if (! CalendarDate::isValid($checkIn) || ! CalendarDate::isValid($checkOut)) {
            throw new HttpError(400, 'Die Datumsangaben sind ungültig.');
        }

        $nights = CalendarDate::nightsBetween($checkIn, $checkOut);
        if ($nights < 1) {
            throw new HttpError(400, 'Die Abreise muss nach der Anreise liegen.');
        }
        if ($nights > 365) {
            throw new HttpError(400, 'Bitte höchstens 365 Nächte.');
        }

        $adults = In::int($body, 'adults', 'Erwachsene', false, 1, 10) ?? 2;
        $children = In::int($body, 'children', 'Kinder', false, 0, 10) ?? 0;
        $persons = $adults + $children;
        $breakfast = ($body['breakfast'] ?? null) === true;

        $bookedOnRaw = Js::toJsString($body['bookedOn'] ?? '');
        $bookedOn = preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookedOnRaw) ? $bookedOnRaw : RateCalendarController::today($hotel);
        $probeCode = is_string($body['promotionCode'] ?? null) ? $body['promotionCode'] : null;

        $plan = RatePlan::query()->where('hotel_id', $hotel->id)->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->first()
            ?? RatePlan::query()->where('hotel_id', $hotel->id)->where('meal_plan', 'ROOM_ONLY')->orderBy('id')->first();
        if (! $plan) {
            throw new HttpError(409, 'Es ist kein Rate Plan hinterlegt.');
        }

        $rows = $data->ratePriceRows($plan->id, $checkIn, $checkOut);
        $breakfastItem = ServiceItem::query()->where('hotel_id', $hotel->id)->where('code', Pricing::BREAKFAST_SERVICE_CODE)->first();
        $breakfastPrice = $breakfastItem ? (string) $breakfastItem->getRawOriginal('price') : null;
        $promotions = $data->promotions($hotel->id);
        $types = RoomType::query()->where('hotel_id', $hotel->id)->where('active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name']);
        $stayNights = CalendarDate::stayNights($checkIn, $checkOut);

        $result = [];
        foreach ($types as $type) {
            $nightPrices = RateCalendar::resolveNightPrices($stayNights, $rows, $type->id, $persons);
            if ($nightPrices === null) {
                continue;
            }

            $offer = Stay::quote([
                'nights' => $nights, 'nightPrices' => $nightPrices, 'persons' => $persons, 'adults' => $persons, 'children' => 0,
                'breakfast' => $breakfast, 'breakfastPrice' => $breakfastPrice, 'promotions' => $promotions,
                'roomTypeId' => $type->id, 'ratePlanId' => $plan->id, 'checkIn' => $checkIn, 'checkOut' => $checkOut,
                'bookedOn' => $bookedOn, 'promotionCode' => $probeCode,
            ]);

            $result[] = [
                'roomTypeId' => $type->id,
                'roomTypeName' => $type->name,
                'pricePerNight' => $nightPrices[0]['amount'],
                'nightPrices' => $nightPrices,
                'totals' => $offer['totals'],
                'promotion' => $offer['discount'],
                'promotionCode' => $offer['code'],
                'evaluations' => Promotions::evaluate($promotions, [
                    'checkIn' => $checkIn, 'checkOut' => $checkOut, 'nights' => $nights, 'bookedOn' => $bookedOn,
                    'roomTypeId' => $type->id, 'ratePlanId' => $plan->id, 'channel' => 'PUBLIC',
                ], $offer['roomsTotalCents'], $probeCode),
            ];
        }

        return [
            'stay' => ['checkIn' => $checkIn, 'checkOut' => $checkOut, 'nights' => $nights, 'adults' => $adults, 'children' => $children,
                'persons' => $persons, 'breakfast' => $breakfast, 'bookedOn' => $bookedOn, 'promotionCode' => $probeCode],
            'ratePlan' => ['id' => $plan->id, 'name' => $plan->name],
            'rows' => $result,
            'note' => $result === [] ? "Für {$persons} Person(en) ist kein Preis hinterlegt. Preise werden unter „Preise“ gepflegt." : null,
        ];
    }
}
