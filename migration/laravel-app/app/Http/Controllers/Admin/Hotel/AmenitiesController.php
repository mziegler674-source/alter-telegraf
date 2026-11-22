<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Amenity;
use App\Models\RoomType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/ausstattung und /ausstattung/zuordnung - nach
 * app/api/admin/hotel/ausstattung/route.ts bzw. zuordnung/route.ts.
 */
class AmenitiesController extends Controller
{
    /** CONFIRMED_AMENITIES aus lib/hotel/constants.ts (allRooms steuert nur den Seed). */
    public const CONFIRMED = [
        ['code' => 'WLAN', 'name' => 'WLAN', 'icon' => 'wlan', 'sortOrder' => 10],
        ['code' => 'SAT_TV', 'name' => 'SAT-TV', 'icon' => 'tv', 'sortOrder' => 20],
        ['code' => 'KLIMA', 'name' => 'Klimaanlage', 'icon' => 'klima', 'sortOrder' => 30],
        ['code' => 'BAD_WC', 'name' => 'Bad/WC', 'icon' => 'bad', 'sortOrder' => 40],
        ['code' => 'FOEHN', 'name' => 'Föhn', 'icon' => 'foehn', 'sortOrder' => 50],
        ['code' => 'SAFE', 'name' => 'Zimmersafe', 'icon' => 'safe', 'sortOrder' => 60],
    ];

    private static function parse(array $body): array
    {
        return [
            'code' => In::code($body, 'code', 'Code'),
            'name' => In::requiredText($body, 'name', 'Name', 80),
            'icon' => In::text($body, 'icon', 'Icon', false, 40),
            'sort_order' => In::int($body, 'sortOrder', 'Sortierung', false, -9999, 9999) ?? 0,
        ];
    }

    private static function assertCodeFree(int $hotelId, string $code, ?int $exceptId = null): void
    {
        $existing = Amenity::query()->where('hotel_id', $hotelId)->where('code', $code)->first(['id']);

        if ($existing && $existing->id !== $exceptId) {
            throw new HttpError(409, "Der Code „{$code}“ wird bereits verwendet.");
        }
    }

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::hotel();

        if (! $hotel) {
            return RoomTypesController::json(['hotelReady' => false, 'amenities' => [], 'roomTypes' => []]);
        }

        $amenities = Amenity::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $types = RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get();
        $links = DB::table('room_type_amenities')->whereIn('room_type_id', $types->pluck('id'))->orderBy('id')->get()->groupBy('room_type_id');

        return RoomTypesController::json([
            'hotelReady' => true,
            'amenities' => ApiRow::list($amenities),
            'roomTypes' => $types->map(fn ($t) => ApiRow::of($t, ['id', 'code', 'name', 'active']) + [
                'amenityIds' => ($links[$t->id] ?? collect())->map(fn ($l) => (int) $l->amenity_id)->values()->all(),
            ])->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);

        if (($body['action'] ?? null) === 'createExamples') {
            $existing = Amenity::query()->where('hotel_id', $hotel->id)->pluck('code')->all();
            $missing = array_values(array_filter(self::CONFIRMED, fn ($a) => ! in_array($a['code'], $existing, true)));

            DB::transaction(function () use ($missing, $hotel) {
                foreach ($missing as $a) {
                    Amenity::query()->create(['code' => $a['code'], 'name' => $a['name'], 'icon' => $a['icon'], 'sort_order' => $a['sortOrder'], 'hotel_id' => $hotel->id]);
                }
            });

            return RoomTypesController::json(['created' => count($missing)], 201);
        }

        $data = self::parse($body);
        self::assertCodeFree($hotel->id, $data['code']);

        $amenity = Amenity::query()->create($data + ['hotel_id' => $hotel->id]);

        return RoomTypesController::json(['amenity' => ApiRow::of($amenity->fresh())], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $id = In::id($body);

        if (! Amenity::query()->where('id', $id)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Ausstattung nicht gefunden.');
        }

        $data = self::parse($body);
        self::assertCodeFree($hotel->id, $data['code'], $id);
        Amenity::query()->where('id', $id)->where('hotel_id', $hotel->id)->toBase()->update($data);

        return RoomTypesController::json(['amenity' => ApiRow::of(Amenity::query()->where('id', $id)->where('hotel_id', $hotel->id)->first())]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $id = In::id(In::body($request));

        if (! Amenity::query()->where('id', $id)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Ausstattung nicht gefunden.');
        }

        $used = DB::table('room_type_amenities')->where('amenity_id', $id)->count();

        if ($used > 0) {
            throw new HttpError(409, "Die Ausstattung ist noch {$used} Zimmerart(en) zugeordnet. Bitte zuerst die Zuordnungen entfernen.");
        }

        Amenity::query()->where('id', $id)->where('hotel_id', $hotel->id)->toBase()->delete();

        return RoomTypesController::json(['success' => true]);
    }

    /** PUT /api/admin/hotel/ausstattung/zuordnung */
    public function assign(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $roomTypeId = In::id($body, 'roomTypeId');

        if (! is_array($body['amenityIds'] ?? null) || ! array_is_list($body['amenityIds'])) {
            throw new HttpError(400, 'Ungültige Ausstattungsauswahl.');
        }

        // [...new Set(ids.map(Number))]; jede ungueltige Zahl -> 400.
        $ids = [];
        foreach ($body['amenityIds'] as $raw) {
            $n = Js::toNumber($raw);
            if (! Js::isInteger($n) || $n <= 0) {
                throw new HttpError(400, 'Ungültige Ausstattungsauswahl.');
            }
            $ids[] = (int) $n;
        }
        $ids = array_values(array_unique($ids));

        if (! RoomType::query()->where('id', $roomTypeId)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Zimmerart nicht gefunden.');
        }

        if ($ids !== [] && Amenity::query()->where('hotel_id', $hotel->id)->whereIn('id', $ids)->count() !== count($ids)) {
            throw new HttpError(400, 'Mindestens eine Ausstattung gehört nicht zu diesem Hotel.');
        }

        DB::transaction(function () use ($roomTypeId, $ids) {
            DB::table('room_type_amenities')->where('room_type_id', $roomTypeId)->delete();
            foreach ($ids as $amenityId) {
                DB::table('room_type_amenities')->insert(['room_type_id' => $roomTypeId, 'amenity_id' => $amenityId]);
            }
        });

        return RoomTypesController::json(['roomTypeId' => $roomTypeId, 'amenityIds' => $ids]);
    }
}
