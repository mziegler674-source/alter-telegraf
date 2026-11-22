<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\RateCalendar;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\RoomType;
use App\Services\Hotel\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/preiskalender - nach app/api/admin/hotel/preiskalender/route.ts.
 * PREIS wird hier gepflegt; VERFUEGBARKEIT nur angezeigt (InventoryService).
 * Ein Preis sperrt oder oeffnet nie ein Zimmer.
 */
class RateCalendarController extends Controller
{
    private const MAX_TAGE = 62;

    private static function ratePlan(int $hotelId): RatePlan
    {
        return RatePlan::query()->where('hotel_id', $hotelId)->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->first()
            ?? RatePlan::query()->where('hotel_id', $hotelId)->where('meal_plan', 'ROOM_ONLY')->orderBy('sort_order')->orderBy('id')->first()
            ?? throw new HttpError(409, 'Es ist kein Rate Plan vorhanden.');
    }

    /** Grundpreise plus Tagespreise im Zeitraum. */
    private static function rows(int $ratePlanId, string $from, string $to): array
    {
        $map = fn ($r) => ['roomTypeId' => (int) $r->room_type_id, 'occupancy' => (int) $r->occupancy, 'date' => $r->date?->format('Y-m-d'), 'amount' => (string) $r->getRawOriginal('amount')];
        $base = RatePrice::query()->where('rate_plan_id', $ratePlanId)->whereNull('date')->orderBy('id')->get()->map($map)->all();
        $dated = RatePrice::query()->where('rate_plan_id', $ratePlanId)->where('date', '>=', $from)->where('date', '<=', $to)->orderBy('id')->get()->map($map)->all();

        return [...$base, ...$dated];
    }

    private static function readDate(array $body, string $key, string $label): string
    {
        $value = Js::trim(Js::toJsString($body[$key] ?? ''));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new HttpError(400, "{$label} muss im Format JJJJ-MM-TT angegeben werden.");
        }

        return $value;
    }

    private static function readWeekdays(array $body): array
    {
        $raw = $body['weekdays'] ?? null;

        if ($raw === null) {
            return [];
        }

        if (! is_array($raw) || ! array_is_list($raw)) {
            throw new HttpError(400, 'Die Wochentage müssen als Liste angegeben werden.');
        }

        $days = [];
        foreach ($raw as $entry) {
            $n = Js::toNumber($entry);
            if (! Js::isInteger($n) || $n < 0 || $n > 6) {
                throw new HttpError(400, 'Ein Wochentag ist ungültig.');
            }
            $days[] = (int) $n;
        }

        return array_values(array_unique($days));
    }

    private static function readChange(int $hotelId, array $body): array
    {
        $mode = In::enum($body, 'mode', 'Art der Änderung', RateCalendar::MODES);
        $from = self::readDate($body, 'from', 'Beginn');
        $to = self::readDate($body, 'to', 'Ende');

        if (strcmp($to, $from) < 0) {
            throw new HttpError(400, 'Das Ende des Zeitraums liegt vor dem Beginn.');
        }

        // Temporal.PlainDate.from wirft bei ungueltigem Kalenderdatum.
        if (! CalendarDate::isValid($from) || ! CalendarDate::isValid($to)) {
            throw new \RuntimeException('Ungültiges Datum.');
        }

        if (CalendarDate::daysBetween($from, $to) + 1 > 366) {
            throw new HttpError(400, 'Bitte höchstens ein Jahr auf einmal bearbeiten.');
        }

        $roomTypeId = In::id($body, 'roomTypeId');
        $roomType = RoomType::query()->where('id', $roomTypeId)->where('hotel_id', $hotelId)->first(['id', 'name']);

        if (! $roomType) {
            throw new HttpError(400, 'Unbekannte Zimmerart.');
        }

        $occupancy = In::requiredInt($body, 'occupancy', 'Belegung', 1, 20);

        $value = $mode === 'RESET' ? 0 : Js::toNumber(preg_replace('/,/', '.', Js::toJsString($body['value'] ?? ''), 1));

        if ($mode !== 'RESET' && ! is_finite((float) $value)) {
            throw new HttpError(400, 'Bitte einen Wert für die Änderung angeben.');
        }
        if ($mode === 'SET' && ($value < 0 || $value > 100000)) {
            throw new HttpError(400, 'Der Preis muss zwischen 0 und 100.000 liegen.');
        }
        if ($mode === 'PERCENT' && ($value < -100 || $value > 500)) {
            throw new HttpError(400, 'Der Prozentsatz muss zwischen −100 und 500 liegen.');
        }
        if ($mode === 'DELTA' && ($value < -100000 || $value > 100000)) {
            throw new HttpError(400, 'Der Betrag ist unplausibel.');
        }

        $plan = self::ratePlan($hotelId);

        return [
            'mode' => $mode, 'value' => $value, 'from' => $from, 'to' => $to, 'weekdays' => self::readWeekdays($body),
            'roomTypeId' => $roomTypeId, 'roomTypeName' => $roomType->name, 'occupancy' => $occupancy,
            'ratePlanId' => $plan->id, 'rows' => self::rows($plan->id, $from, $to),
        ];
    }

    public function show(Request $request, InventoryService $inventory): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $today = self::today($hotel);
        $raw = $request->query('from');
        $raw = is_string($raw) ? $raw : $today;
        // Wie die Quelle nur das Format pruefen; ein ungueltiges Kalenderdatum
        // laesst Temporal werfen -> 500.
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? $raw : $today;
        if (! CalendarDate::isValid($from)) {
            throw new \RuntimeException('Ungültiges Datum.');
        }

        $wanted = Js::toNumber($request->query('days'));
        $days = Js::isInteger($wanted) && $wanted >= 1 ? (int) min($wanted, self::MAX_TAGE) : 31;
        $last = CalendarDate::addDays($from, $days - 1);

        $plan = self::ratePlan($hotel->id);
        $types = RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $rows = self::rows($plan->id, $from, $last);
        $stock = $inventory->forRange($hotel->id, $from, $days);
        $dates = InventoryService::listDates($from, $days);

        $result = [];
        foreach ($types as $type) {
            $index = RateCalendar::index($rows, $type->id);
            $occupancies = array_values(array_unique(array_column(array_filter($rows, fn ($r) => $r['roomTypeId'] === $type->id), 'occupancy')));
            sort($occupancies);
            $inv = collect($stock['rows'])->firstWhere('roomTypeId', $type->id);

            $result[] = [
                'roomTypeId' => $type->id,
                'name' => $type->name,
                'code' => $type->code,
                'active' => (bool) $type->active,
                'maxOccupancy' => (int) $type->max_occupancy,
                'standardOccupancy' => (int) $type->standard_occupancy,
                'occupancies' => array_map(fn ($o) => [
                    'occupancy' => $o,
                    'basePrice' => RateCalendar::base($index, $o),
                    'days' => array_map(function ($date) use ($index, $o) {
                        $dated = RateCalendar::dated($index, $o, $date);
                        $base = RateCalendar::base($index, $o);

                        return ['date' => $date, 'price' => $dated ?? $base, 'source' => $dated !== null ? 'DATE' : ($base !== null ? 'BASE' : null)];
                    }, $dates),
                ], $occupancies),
                'availability' => array_map(function ($date) use ($inv) {
                    $day = $inv ? collect($inv['days'])->firstWhere('date', $date) : null;

                    return [
                        'date' => $date,
                        'free' => $day['free'] ?? 0,
                        'totalRooms' => $inv['totalRooms'] ?? 0,
                        'blocked' => $day['blocked'] ?? 0,
                        'soldOut' => ($day['free'] ?? 0) === 0,
                    ];
                }, $dates),
            ];
        }

        return RoomTypesController::json([
            'range' => ['from' => $from, 'to' => $last, 'days' => $days, 'dates' => $dates],
            'today' => $today,
            'ratePlan' => ['id' => $plan->id, 'code' => $plan->code, 'name' => $plan->name],
            'rows' => $result,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $action = Js::toJsString($body['action'] ?? '');

        if ($action !== 'preview' && $action !== 'apply') {
            throw new HttpError(400, 'Unbekannte Aktion.');
        }

        $input = self::readChange($hotel->id, $body);
        $plan = RateCalendar::planPriceChange($input);
        $summary = RateCalendar::summarisePlan($plan);

        if ($action === 'preview') {
            return RoomTypesController::json(['plan' => $plan, 'summary' => $summary, 'roomTypeName' => $input['roomTypeName'], 'occupancy' => $input['occupancy']]);
        }

        $apply = array_values(array_filter($plan, fn ($z) => $z['changes'] && ! $z['problem']));

        if ($apply === []) {
            return RoomTypesController::json(['success' => true, 'applied' => 0, 'summary' => $summary, 'note' => 'Es gab nichts zu ändern.']);
        }

        DB::transaction(function () use ($hotel, $apply, $input) {
            // Zeilensperre auf der Hotelzeile wie in der Quelle (dort ueber
            // updatedAt): zwei gleichzeitige Preisaenderungen ueberholen sich nicht.
            Hotel::query()->whereKey($hotel->id)->lockForUpdate()->first(['id']);

            foreach ($apply as $z) {
                $existing = RatePrice::query()
                    ->where('rate_plan_id', $input['ratePlanId'])->where('room_type_id', $input['roomTypeId'])
                    ->where('occupancy', $input['occupancy'])->where('date', $z['date'])->first(['id']);

                if ($z['after'] === null) {
                    $existing?->delete();

                    continue;
                }

                if ($existing) {
                    RatePrice::query()->whereKey($existing->id)->update(['amount' => $z['after']]);
                } else {
                    RatePrice::query()->create([
                        'rate_plan_id' => $input['ratePlanId'], 'room_type_id' => $input['roomTypeId'],
                        'occupancy' => $input['occupancy'], 'date' => $z['date'], 'amount' => $z['after'],
                    ]);
                }
            }
        });

        return RoomTypesController::json(['success' => true, 'applied' => count($apply), 'summary' => $summary, 'note' => null]);
    }

    /** todayInHotelTimezone: ungueltige Zeitzone -> Europe/Vienna. */
    public static function today(Hotel $hotel): string
    {
        try {
            return CalendarDate::today((string) $hotel->timezone);
        } catch (\Throwable) {
            return CalendarDate::today('Europe/Vienna');
        }
    }
}
