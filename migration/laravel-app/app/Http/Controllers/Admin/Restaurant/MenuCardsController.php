<?php

namespace App\Http\Controllers\Admin\Restaurant;

use App\Domain\Content\MenuCards;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\ApiRow;
use App\Http\Controllers\Controller;
use App\Models\MenuCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * /api/admin/karten - PDF-Speisekarten (app/api/admin/karten/route.ts).
 * Die Karten sind fest; fehlende Zeilen werden beim Aufruf angelegt.
 * Die Datei liegt in der Datenbank (Spalte data) wie in der Quelle.
 */
class MenuCardsController extends Controller
{
    private static function ensureCards(int $restaurantId): void
    {
        $known = MenuCard::query()->where('restaurant_id', $restaurantId)->pluck('slug')->all();

        foreach (MenuCards::LIST as $index => $card) {
            if (in_array($card['slug'], $known, true)) {
                continue;
            }

            MenuCard::query()->create([
                'restaurant_id' => $restaurantId,
                'slug' => $card['slug'],
                'title' => $card['title'],
                'sort_order' => ($index + 1) * 10,
            ]);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);
        self::ensureCards($user->restaurant_id);

        // Ohne die Spalte data: Dateien gehoeren nicht ins JSON.
        $cards = MenuCard::query()
            ->where('restaurant_id', $user->restaurant_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'slug', 'title', 'sort_order', 'file_name', 'size_bytes', 'uploaded_at']);

        return ReservationsController::json(['cards' => ApiRow::list($cards, ['id', 'slug', 'title', 'sortOrder', 'fileName', 'sizeBytes', 'uploadedAt'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);

        $slug = Js::toJsString($request->input('slug') ?? '');
        $file = $request->file('file');

        if (! in_array($slug, MenuCards::slugs(), true)) {
            throw new HttpError(400, 'Unbekannte Karte.');
        }

        $maxMb = MenuCards::MAX_PDF_BYTES / 1024 / 1024;

        // Vom Webserver/PHP abgewiesen (upload_max_filesize): ebenfalls "zu gross".
        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new HttpError(400, "Die Datei ist zu groß (maximal {$maxMb} MB).");
        }

        if (! $file instanceof UploadedFile || ! $file->isValid() || $file->getSize() === 0) {
            throw new HttpError(400, 'Bitte eine PDF-Datei auswählen.');
        }

        if ($file->getSize() > MenuCards::MAX_PDF_BYTES) {
            throw new HttpError(400, "Die Datei ist zu groß (maximal {$maxMb} MB).");
        }

        $bytes = (string) file_get_contents($file->getRealPath());

        // Inhalt pruefen, nicht den gemeldeten Typ: jede PDF beginnt mit %PDF-.
        if (substr($bytes, 0, 5) !== '%PDF-') {
            throw new HttpError(400, 'Die Datei ist keine PDF.');
        }

        self::ensureCards($user->restaurant_id);

        $card = MenuCard::query()->where('restaurant_id', $user->restaurant_id)->where('slug', $slug)->first(['id']);

        if (! $card) {
            throw new HttpError(404, 'Karte nicht gefunden.');
        }

        $name = $file->getClientOriginalName();

        MenuCard::query()->where('id', $card->id)->toBase()->update([
            'file_name' => Js::slice($name, 200),
            'size_bytes' => strlen($bytes),
            'data' => $bytes,
            'uploaded_at' => now()->format('Y-m-d H:i:s.u'),
        ]);

        return ReservationsController::json(['slug' => $slug, 'fileName' => $name, 'sizeBytes' => strlen($bytes)]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);
        $slug = $request->query('slug');
        $slug = is_string($slug) ? $slug : '';

        if (! in_array($slug, MenuCards::slugs(), true)) {
            throw new HttpError(400, 'Unbekannte Karte.');
        }

        $card = MenuCard::query()->where('restaurant_id', $user->restaurant_id)->where('slug', $slug)->first(['id']);

        if (! $card) {
            throw new HttpError(404, 'Karte nicht gefunden.');
        }

        // Nur die Datei entfernen, die Karte bleibt bestehen.
        MenuCard::query()->where('id', $card->id)->toBase()->update(['file_name' => null, 'size_bytes' => null, 'data' => null, 'uploaded_at' => null]);

        return ReservationsController::json(['success' => true]);
    }
}
