<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\RoomType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** /api/admin/hotel/zimmerarten - nach app/api/admin/hotel/zimmerarten/route.ts. */
class RoomTypesController extends Controller
{
    public const PRICING_MODES = ['PER_ROOM', 'PER_PERSON'];

    private static function parse(array $body): array
    {
        $standard = In::requiredInt($body, 'standardOccupancy', 'Standardbelegung', 1, 20);
        $max = In::requiredInt($body, 'maxOccupancy', 'Maximalbelegung', 1, 20);

        if ($max < $standard) {
            throw new HttpError(400, 'Maximalbelegung darf nicht kleiner als die Standardbelegung sein.');
        }

        $maxAdults = In::int($body, 'maxAdults', 'Maximale Erwachsene', false, 1, $max);
        $maxChildren = In::int($body, 'maxChildren', 'Maximale Kinder', false, 0, $max);

        return [
            'code' => In::code($body, 'code', 'Code'),
            'name' => In::requiredText($body, 'name', 'Name', 120),
            'slug' => In::slug($body, 'slug', 'Slug'),
            'short_description' => In::text($body, 'shortDescription', 'Kurzbeschreibung', false, 300),
            'description' => In::text($body, 'description', 'Beschreibung', false, 5000),
            'standard_occupancy' => $standard,
            'max_occupancy' => $max,
            'max_adults' => $maxAdults,
            'max_children' => $maxChildren,
            'bed_configuration' => In::text($body, 'bedConfiguration', 'Bettenkonfiguration', false, 160),
            'size_sqm' => In::int($body, 'sizeSqm', 'Größe', false, 1, 1000),
            'pricing_mode' => In::enum($body, 'pricingMode', 'Preisart', self::PRICING_MODES),
            'breakfast_included' => In::bool($body, 'breakfastIncluded'),
            'channel_code' => In::text($body, 'channelCode', 'Channel-Code', false, 60),
            'sort_order' => In::int($body, 'sortOrder', 'Sortierung', false, -9999, 9999) ?? 0,
            'active' => In::bool($body, 'active'),
        ];
    }

    private static function find(int $hotelId, int $id): RoomType
    {
        return RoomType::query()->where('id', $id)->where('hotel_id', $hotelId)->first()
            ?? throw new HttpError(404, 'Zimmerart nicht gefunden.');
    }

    private static function assertUnique(int $hotelId, string $code, string $slug, ?int $exceptId = null): void
    {
        $sameCode = RoomType::query()->where('hotel_id', $hotelId)->where('code', $code)->first(['id']);
        if ($sameCode && $sameCode->id !== $exceptId) {
            throw new HttpError(409, "Der Code „{$code}“ wird bereits verwendet.");
        }

        $sameSlug = RoomType::query()->where('hotel_id', $hotelId)->where('slug', $slug)->first(['id']);
        if ($sameSlug && $sameSlug->id !== $exceptId) {
            throw new HttpError(409, "Der Slug „{$slug}“ wird bereits verwendet.");
        }
    }

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::hotel();

        if (! $hotel) {
            return self::json(['hotelReady' => false, 'roomTypes' => []]);
        }

        $types = RoomType::query()->where('hotel_id', $hotel->id)
            ->withCount('rooms')
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->get();

        return self::json(['hotelReady' => true, 'roomTypes' => $types->map(fn ($t) => ApiRow::of($t) + ['rooms' => (int) $t->rooms_count])->all()]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $data = self::parse(In::body($request));
        self::assertUnique($hotel->id, $data['code'], $data['slug']);

        $type = RoomType::query()->create($data + ['hotel_id' => $hotel->id]);

        return self::json(['roomType' => ApiRow::of($type->fresh())], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $body = In::body($request);
        $type = self::find($hotel->id, In::id($body));
        $scope = RoomType::query()->where('id', $type->id)->where('hotel_id', $hotel->id)->toBase();

        if (($body['action'] ?? null) === 'setActive') {
            $scope->update(['active' => In::bool($body, 'active')]);
        } else {
            $data = self::parse($body);
            self::assertUnique($hotel->id, $data['code'], $data['slug'], $type->id);
            $scope->update($data);
        }

        return self::json(['roomType' => ApiRow::of(self::find($hotel->id, $type->id))]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $id = In::id(In::body($request));
        $type = RoomType::query()->where('id', $id)->where('hotel_id', $hotel->id)->first(['id']);

        if (! $type) {
            throw new HttpError(404, 'Zimmerart nicht gefunden.');
        }

        $count = fn (string $table, string $column = 'room_type_id') => DB::table($table)->where($column, $id)->count();
        $blockers = [];
        foreach ([[$count('rooms'), 'Zimmer'], [$count('booking_rooms'), 'Buchungspositionen'], [$count('inventories'), 'Kontingent-Einträge'],
            [$count('rate_prices'), 'Preise'], [$count('room_type_images'), 'Bilder']] as [$n, $label]) {
            if ($n > 0) {
                $blockers[] = "{$n} {$label}";
            }
        }

        if ($blockers !== []) {
            throw new HttpError(409, 'Die Zimmerart kann nicht gelöscht werden, da noch abhängige Daten existieren: '.implode(', ', $blockers).'. Setzen Sie sie stattdessen auf inaktiv.');
        }

        RoomType::query()->where('id', $id)->where('hotel_id', $hotel->id)->toBase()->delete();

        return self::json(['success' => true]);
    }

    public static function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_UNICODE);
    }
}
