<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Availability;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/zimmer - nach app/api/admin/hotel/zimmer/route.ts.
 * Bettart und maximale Belegung sind feste Beschaffenheit: nur beim Anlegen.
 */
class RoomsController extends Controller
{
    private static function parse(int $hotelId, array $body): array
    {
        $roomTypeId = In::id($body, 'roomTypeId');

        if (! RoomType::query()->where('id', $roomTypeId)->where('hotel_id', $hotelId)->exists()) {
            throw new HttpError(400, 'Bitte eine gültige Zimmerart wählen.');
        }

        return [
            'number' => In::requiredText($body, 'number', 'Zimmernummer', 20),
            'room_type_id' => $roomTypeId,
            'floor' => In::int($body, 'floor', 'Etage', false, -10, 200),
            'status' => In::enum($body, 'status', 'Status', HotelAdmin::ROOM_STATUSES),
            'notes' => In::text($body, 'notes', 'Notizen', false, 1000),
            'active' => In::bool($body, 'active'),
        ];
    }

    private static function parseFixed(array $body): array
    {
        $bedType = In::enum($body, 'bedType', 'Bettart', array_keys(Availability::BED_TYPE_LABELS));

        return [
            'bed_type' => $bedType,
            'max_occupancy' => In::requiredInt($body, 'maxOccupancy', 'Maximale Belegung', 1, 10),
            'bed_configuration' => Availability::BED_TYPE_LABELS[$bedType],
        ];
    }

    private static function find(int $hotelId, int $id): Room
    {
        return Room::query()->where('id', $id)->where('hotel_id', $hotelId)->first()
            ?? throw new HttpError(404, 'Zimmer nicht gefunden.');
    }

    private static function assertNumberFree(int $hotelId, string $number, ?int $exceptId = null): void
    {
        $existing = Room::query()->where('hotel_id', $hotelId)->where('number', $number)->first(['id']);

        if ($existing && $existing->id !== $exceptId) {
            throw new HttpError(409, "Die Zimmernummer „{$number}“ ist in diesem Hotel bereits vergeben.");
        }
    }

    /** localeCompare(b, "de", { numeric: true }) */
    public static function sortByNumber(array $rooms): array
    {
        $collator = new \Collator('de');
        $collator->setAttribute(\Collator::NUMERIC_COLLATION, \Collator::ON);
        usort($rooms, fn ($a, $b) => $collator->compare($a['number'], $b['number']));

        return $rooms;
    }

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::hotel();

        if (! $hotel) {
            return RoomTypesController::json(['hotelReady' => false, 'rooms' => [], 'roomTypes' => []]);
        }

        $rooms = self::sortByNumber(ApiRow::list(Room::query()->where('hotel_id', $hotel->id)->orderBy('id')->get()));
        $types = RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();

        return RoomTypesController::json(['hotelReady' => true, 'rooms' => $rooms, 'roomTypes' => ApiRow::list($types, ['id', 'code', 'name', 'active'])]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $body = In::body($request);
        $data = self::parse($hotel->id, $body);
        $fixed = self::parseFixed($body);
        self::assertNumberFree($hotel->id, $data['number']);

        $room = Room::query()->create($data + $fixed + ['hotel_id' => $hotel->id]);

        return RoomTypesController::json(['room' => ApiRow::of($room->fresh())], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $body = In::body($request);
        $room = self::find($hotel->id, In::id($body));
        $scope = Room::query()->where('id', $room->id)->where('hotel_id', $hotel->id)->toBase();
        $action = $body['action'] ?? null;

        if ($action === 'setStatus') {
            $scope->update(['status' => In::enum($body, 'status', 'Status', HotelAdmin::ROOM_STATUSES)]);
        } elseif ($action === 'setActive') {
            $scope->update(['active' => In::bool($body, 'active')]);
        } else {
            $data = self::parse($hotel->id, $body);
            self::assertNumberFree($hotel->id, $data['number'], $room->id);
            $scope->update($data);
        }

        return RoomTypesController::json(['room' => ApiRow::of(self::find($hotel->id, $room->id))]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $id = In::id(In::body($request));

        if (! Room::query()->where('id', $id)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Zimmer nicht gefunden.');
        }

        $used = DB::table('booking_rooms')->where('room_id', $id)->count();

        if ($used > 0) {
            throw new HttpError(409, "Das Zimmer ist {$used} Buchungsposition(en) zugeordnet und kann nicht gelöscht werden. Setzen Sie es stattdessen auf inaktiv.");
        }

        Room::query()->where('id', $id)->where('hotel_id', $hotel->id)->toBase()->delete();

        return RoomTypesController::json(['success' => true]);
    }
}
