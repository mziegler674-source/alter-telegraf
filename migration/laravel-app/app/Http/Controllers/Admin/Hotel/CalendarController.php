<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Allocation;
use App\Domain\Hotel\Availability;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\RoomBlock;
use App\Services\Hotel\HotelData;
use App\Services\Hotel\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/kalender - Belegungskalender und Zimmersperren
 * (app/api/admin/hotel/kalender/route.ts). Eine Sperre wirkt wie eine
 * Belegung in der Verfuegbarkeitsrechnung.
 */
class CalendarController extends Controller
{
    private const MAX_TAGE = 62;

    public const BLOCK_REASONS = [
        ['code' => 'MAINTENANCE', 'label' => 'Wartung'],
        ['code' => 'RENOVATION', 'label' => 'Renovierung'],
        ['code' => 'CLEANING', 'label' => 'Grundreinigung'],
        ['code' => 'OWNER', 'label' => 'Eigenbelegung'],
        ['code' => 'OTHER', 'label' => 'Sonstiges'],
    ];

    public function __construct(private readonly HotelData $data, private readonly InventoryService $inventory) {}

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $today = RateCalendarController::today($hotel);

        $raw = $request->query('from');
        $raw = is_string($raw) ? $raw : $today;
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? $raw : $today;
        if (! CalendarDate::isValid($from)) {
            throw new \RuntimeException('Ungültiges Datum.');
        }

        $wanted = Js::toNumber($request->query('days'));
        $days = Js::isInteger($wanted) && $wanted >= 1 ? (int) min($wanted, self::MAX_TAGE) : 14;
        $dates = InventoryService::listDates($from, $days);
        $to = CalendarDate::addDays($from, $days);

        $rooms = DB::table('rooms')->where('hotel_id', $hotel->id)->get(['id', 'number', 'floor', 'room_type_id', 'bed_type', 'max_occupancy', 'status', 'active', 'notes']);
        $types = DB::table('room_types')->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id', 'code', 'name', 'max_occupancy', 'active']);
        $demands = $this->data->demands($from, $to);

        $positions = DB::table('booking_rooms')
            ->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
            ->leftJoin('guests', 'guests.id', '=', 'bookings.guest_id')
            ->whereIn('booking_rooms.id', array_map(fn ($d) => (int) $d['key'], $demands))
            ->get(['booking_rooms.id', 'booking_rooms.guest_name', 'booking_rooms.meal_plan_snapshot', 'bookings.id as booking_id', 'bookings.booking_number',
                'bookings.status', 'bookings.adults', 'bookings.children', 'bookings.total_amount', 'bookings.currency', 'bookings.payment_method',
                'guests.first_name', 'guests.last_name'])
            ->keyBy('id');

        $bookings = array_map(function ($d) use ($positions, $hotel) {
            $p = $positions[(int) $d['key']] ?? null;

            return [
                'bookingRoomId' => (int) $d['key'],
                'bookingId' => $p ? (int) $p->booking_id : null,
                'bookingNumber' => $p->booking_number ?? null,
                'status' => $p->status ?? null,
                'guestName' => $p?->guest_name ?? ($p && $p->first_name !== null ? "{$p->first_name} {$p->last_name}" : null),
                'roomId' => $d['roomId'],
                'roomTypeId' => $d['roomTypeId'],
                'checkIn' => $d['checkIn'],
                'checkOut' => $d['checkOut'],
                'persons' => $d['persons'],
                'adults' => $p ? (int) $p->adults : null,
                'children' => $p ? (int) $p->children : null,
                'bedType' => $d['bedType'],
                'bedTypeLabel' => $d['bedType'] ? (Availability::BED_TYPE_LABELS[$d['bedType']] ?? null) : null,
                'breakfast' => ($p->meal_plan_snapshot ?? null) === 'BREAKFAST',
                'totalAmount' => $p ? (string) $p->total_amount : null,
                'currency' => $p->currency ?? $hotel->currency,
                'paymentMethod' => $p->payment_method ?? null,
            ];
        }, $demands);

        $snapshot = $this->inventory->forRange($hotel->id, $from, $days);
        $typeName = $types->pluck('name', 'id');

        $roomList = $rooms->map(fn ($r) => [
            'id' => (int) $r->id, 'number' => $r->number, 'floor' => $r->floor === null ? null : (int) $r->floor, 'roomTypeId' => (int) $r->room_type_id,
            'roomTypeName' => $typeName[$r->room_type_id] ?? '–', 'bedType' => $r->bed_type, 'bedTypeLabel' => Availability::BED_TYPE_LABELS[$r->bed_type] ?? null,
            'maxOccupancy' => (int) $r->max_occupancy, 'status' => $r->status, 'active' => (bool) $r->active, 'notes' => $r->notes,
        ])->all();

        return RoomTypesController::json([
            'range' => ['from' => $from, 'to' => $to, 'days' => $days, 'dates' => $dates],
            'today' => $today,
            'rooms' => RoomsController::sortByNumber($roomList),
            'roomTypes' => $types->map(fn ($t) => ['id' => (int) $t->id, 'code' => $t->code, 'name' => $t->name, 'maxOccupancy' => (int) $t->max_occupancy, 'active' => (bool) $t->active])->all(),
            'bookings' => $bookings,
            'blocks' => DB::table('room_blocks')->where('start_date', '<', $to)->where('end_date', '>', $from)->orderBy('id')
                ->get(['id', 'room_id', 'start_date', 'end_date', 'reason', 'note'])
                ->map(fn ($b) => ['id' => (int) $b->id, 'roomId' => (int) $b->room_id, 'startDate' => $b->start_date, 'endDate' => $b->end_date, 'reason' => $b->reason, 'note' => $b->note])->all(),
            'categoryDays' => array_map(fn ($row) => ['roomTypeId' => $row['roomTypeId'], 'rooms' => $row['totalRooms'], 'days' => $row['days']], $snapshot['rows']),
            'blockReasons' => self::BLOCK_REASONS,
        ]);
    }

    private static function span(array $body): array
    {
        $start = Js::toJsString($body['startDate'] ?? '');
        $end = Js::toJsString($body['endDate'] ?? '');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            throw new HttpError(400, 'Bitte Beginn und Ende der Sperre angeben.');
        }
        if (strcmp($end, $start) <= 0) {
            throw new HttpError(400, 'Das Ende der Sperre muss nach dem Beginn liegen.');
        }
        if (! CalendarDate::isValid($start) || ! CalendarDate::isValid($end)) {
            throw new \RuntimeException('Ungültiges Datum.');
        }
        if (CalendarDate::daysBetween($start, $end) > 365) {
            throw new HttpError(400, 'Eine Sperre darf höchstens 365 Tage umfassen.');
        }

        return [$start, $end];
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $roomId = In::id($body, 'roomId');

        $room = DB::table('rooms')->where('id', $roomId)->where('hotel_id', $hotel->id)->first() ?? throw new HttpError(404, 'Zimmer nicht gefunden.');
        [$start, $end] = self::span($body);
        $reason = In::enum($body, 'reason', 'Grund', array_column(self::BLOCK_REASONS, 'code'));
        $note = In::text($body, 'note', 'Notiz', false, 300);

        foreach ($this->data->demands($start, $end) as $d) {
            if ($d['roomId'] === (int) $room->id && Allocation::overlaps($d['checkIn'], $d['checkOut'], $start, $end)) {
                $number = DB::table('booking_rooms')->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')->where('booking_rooms.id', (int) $d['key'])->value('bookings.booking_number');
                throw new HttpError(409, "Zimmer {$room->number} ist in diesem Zeitraum durch Buchung ".($number ?? '?').' belegt.');
            }
        }

        foreach (DB::table('room_blocks')->where('room_id', $room->id)->get(['start_date', 'end_date']) as $b) {
            if (Allocation::overlaps($b->start_date, $b->end_date, $start, $end)) {
                throw new HttpError(409, "Für Zimmer {$room->number} besteht in diesem Zeitraum schon eine Sperre.");
            }
        }

        $block = RoomBlock::query()->create(['room_id' => $room->id, 'start_date' => $start, 'end_date' => $end, 'reason' => $reason, 'note' => $note]);

        return RoomTypesController::json(['success' => true, 'id' => $block->id], 201);
    }

    private static function ownBlock(int $hotelId, int $id): object
    {
        $block = DB::table('room_blocks')->join('rooms', 'rooms.id', '=', 'room_blocks.room_id')->where('room_blocks.id', $id)->first(['room_blocks.id', 'rooms.hotel_id']);

        if (! $block || (int) $block->hotel_id !== $hotelId) {
            throw new HttpError(404, 'Sperre nicht gefunden.');
        }

        return $block;
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $id = In::id($body);
        self::ownBlock($hotel->id, $id);

        $note = In::text($body, 'note', 'Notiz', false, 300);
        DB::table('room_blocks')->where('id', $id)->update([
            'reason' => In::enum($body, 'reason', 'Grund', array_column(self::BLOCK_REASONS, 'code')),
            'note' => $note,
            'updated_at' => HotelAdmin::now(),
        ]);

        return RoomTypesController::json(['success' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $id = In::id(In::body($request));
        self::ownBlock($hotel->id, $id);
        DB::table('room_blocks')->where('id', $id)->delete();

        return RoomTypesController::json(['success' => true]);
    }
}
