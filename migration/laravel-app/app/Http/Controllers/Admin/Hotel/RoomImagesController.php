<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\RoomType;
use App\Models\RoomTypeImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * /api/admin/hotel/zimmerbilder - Zimmerfotos (app/api/admin/hotel/zimmerbilder/route.ts).
 * Die Bilder liegen wie in der Quelle in der Datenbank; ausgeliefert ueber
 * /hotel/zimmerbild/{id}. Geprueft wird der Inhalt, nicht der gemeldete Typ.
 */
class RoomImagesController extends Controller
{
    public const MAX_IMAGE_BYTES = 6 * 1024 * 1024;

    public const MAX_IMAGES_PER_ROOM_TYPE = 20;

    public const ALLOWED_LABEL = 'JPEG, PNG oder WebP';

    private const COLUMNS = ['id', 'roomTypeId', 'url', 'alt', 'sortOrder', 'isPrimary', 'fileName', 'contentType', 'sizeBytes', 'uploadedAt'];

    /** detectImageType aus lib/hotel/images.ts */
    public static function detectImageType(string $bytes): ?string
    {
        if (strlen($bytes) < 12) {
            return null;
        }

        $b = array_values(unpack('C12', $bytes));

        return match (true) {
            $b[0] === 0xFF && $b[1] === 0xD8 && $b[2] === 0xFF => 'image/jpeg',
            $b[0] === 0x89 && $b[1] === 0x50 && $b[2] === 0x4E && $b[3] === 0x47 && $b[4] === 0x0D && $b[5] === 0x0A && $b[6] === 0x1A && $b[7] === 0x0A => 'image/png',
            $b[0] === 0x52 && $b[1] === 0x49 && $b[2] === 0x46 && $b[3] === 0x46 && $b[8] === 0x57 && $b[9] === 0x45 && $b[10] === 0x42 && $b[11] === 0x50 => 'image/webp',
            default => null,
        };
    }

    private static function load(array $roomTypeIds): array
    {
        if ($roomTypeIds === []) {
            return [];
        }

        $rows = RoomTypeImage::query()->whereIn('room_type_id', $roomTypeIds)
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'room_type_id', 'url', 'alt', 'sort_order', 'is_primary', 'file_name', 'content_type', 'size_bytes', 'uploaded_at']);

        return $rows->map(function ($row) {
            $out = ApiRow::of($row, self::COLUMNS);

            return $out + ['hasFile' => $out['sizeBytes'] !== null];
        })->all();
    }

    private static function requireOwn(int $hotelId, int $id): RoomTypeImage
    {
        $image = RoomTypeImage::query()->whereKey($id)->first(['id', 'room_type_id', 'is_primary']);

        if (! $image || RoomType::query()->whereKey($image->room_type_id)->value('hotel_id') !== $hotelId) {
            throw new HttpError(404, 'Bild nicht gefunden.');
        }

        return $image;
    }

    /** Genau ein Hauptbild je Kategorie; fehlt es, wird das erste dazu. */
    private static function normalisePrimary(int $roomTypeId, ?int $preferredId = null): void
    {
        $images = RoomTypeImage::query()->where('room_type_id', $roomTypeId)->orderBy('sort_order')->orderBy('id')->get(['id', 'is_primary']);

        if ($images->isEmpty()) {
            return;
        }

        $target = $images->firstWhere('id', $preferredId) ?? $images->first(fn ($i) => (bool) $i->is_primary) ?? $images->first();

        foreach ($images as $image) {
            $should = $image->id === $target->id;
            if ((bool) $image->is_primary !== $should) {
                RoomTypeImage::query()->whereKey($image->id)->toBase()->update(['is_primary' => $should]);
            }
        }
    }

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::hotel();

        if (! $hotel) {
            return RoomTypesController::json(['hotelReady' => false, 'roomTypes' => [], 'images' => []]);
        }

        $types = RoomType::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id', 'code', 'name', 'active']);

        return RoomTypesController::json([
            'hotelReady' => true,
            'roomTypes' => ApiRow::list($types, ['id', 'code', 'name', 'active']),
            'images' => self::load($types->pluck('id')->all()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $roomTypeId = Js::toNumber($request->input('roomTypeId'));
        $file = $request->file('file');
        $alt = Js::trim(Js::toJsString($request->input('alt') ?? ''));

        if (! Js::isInteger($roomTypeId) || $roomTypeId < 1) {
            throw new HttpError(400, 'Bitte eine Zimmerart wählen.');
        }
        $roomTypeId = (int) $roomTypeId;

        if (! RoomType::query()->where('id', $roomTypeId)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Zimmerart nicht gefunden.');
        }

        $maxMb = self::MAX_IMAGE_BYTES / 1024 / 1024;
        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new HttpError(400, "Das Bild ist zu groß (maximal {$maxMb} MB).");
        }
        if (! $file instanceof UploadedFile || ! $file->isValid() || $file->getSize() === 0) {
            throw new HttpError(400, 'Bitte eine Bilddatei auswählen.');
        }
        if ($file->getSize() > self::MAX_IMAGE_BYTES) {
            throw new HttpError(400, "Das Bild ist zu groß (maximal {$maxMb} MB).");
        }

        $count = RoomTypeImage::query()->where('room_type_id', $roomTypeId)->count();
        if ($count >= self::MAX_IMAGES_PER_ROOM_TYPE) {
            throw new HttpError(409, 'Es sind höchstens '.self::MAX_IMAGES_PER_ROOM_TYPE.' Bilder je Zimmerart möglich.');
        }

        $bytes = (string) file_get_contents($file->getRealPath());
        $contentType = self::detectImageType($bytes);
        if ($contentType === null) {
            throw new HttpError(400, 'Die Datei ist kein Bild im Format '.self::ALLOWED_LABEL.'.');
        }

        $last = RoomTypeImage::query()->where('room_type_id', $roomTypeId)->orderByDesc('sort_order')->value('sort_order');

        $image = RoomTypeImage::query()->create([
            'room_type_id' => $roomTypeId,
            'url' => null,
            'alt' => $alt !== '' ? Js::slice($alt, 200) : null,
            'sort_order' => ($last ?? 0) + 10,
            'is_primary' => $count === 0,
            'file_name' => Js::slice($file->getClientOriginalName(), 200),
            'content_type' => $contentType,
            'size_bytes' => strlen($bytes),
            'data' => $bytes,
            'uploaded_at' => HotelAdmin::now(),
        ]);

        self::normalisePrimary($roomTypeId);

        return RoomTypesController::json(['id' => $image->id, 'contentType' => $contentType], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $body = In::body($request);
        $id = In::id($body);
        $image = self::requireOwn($hotel->id, $id);
        $action = $body['action'] ?? null;

        if ($action === 'makePrimary') {
            self::normalisePrimary($image->room_type_id, $id);

            return RoomTypesController::json(['success' => true]);
        }

        if ($action === 'move') {
            $up = ($body['direction'] ?? null) === 'up';
            $siblings = RoomTypeImage::query()->where('room_type_id', $image->room_type_id)->orderBy('sort_order')->orderBy('id')->get(['id', 'sort_order'])->values();
            $index = $siblings->search(fn ($row) => $row->id === $id);
            $target = $siblings->get($up ? $index - 1 : $index + 1);

            if (! $target) {
                return RoomTypesController::json(['success' => true, 'moved' => false]);
            }

            $own = $siblings[$index];
            RoomTypeImage::query()->whereKey($own->id)->toBase()->update(['sort_order' => $target->sort_order]);
            RoomTypeImage::query()->whereKey($target->id)->toBase()->update(['sort_order' => $own->sort_order]);

            return RoomTypesController::json(['success' => true, 'moved' => true]);
        }

        $alt = In::text($body, 'alt', 'Bildbeschreibung', false, 200);
        RoomTypeImage::query()->whereKey($id)->toBase()->update(['alt' => $alt]);

        return RoomTypesController::json(['success' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $id = In::id(In::body($request));
        $image = self::requireOwn($hotel->id, $id);

        RoomTypeImage::query()->whereKey($id)->toBase()->delete();
        // War es das Hauptbild, uebernimmt das naechste diese Rolle.
        self::normalisePrimary($image->room_type_id);

        return RoomTypesController::json(['success' => true]);
    }
}
