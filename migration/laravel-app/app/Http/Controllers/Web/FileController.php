<?php

namespace App\Http\Controllers\Web;

use App\Domain\Content\MenuCards;
use App\Http\Controllers\Controller;
use App\Models\MenuCard;
use App\Models\Restaurant;
use App\Models\RoomTypeImage;
use Illuminate\Http\Response;

/** Auslieferung der Dateien aus der Datenbank. Rein lesend, oeffentlich. */
class FileController extends Controller
{
    /** /karten/{slug} - app/karten/[slug]/route.ts */
    public function menuCard(string $slug): Response
    {
        if (! in_array($slug, MenuCards::slugs(), true)) {
            return response('Karte nicht gefunden.', 404);
        }

        $restaurant = Restaurant::query()->where('slug', 'alter-telegraf')->first();

        if ($restaurant === null) {
            return response('Karte nicht gefunden.', 404);
        }

        $card = MenuCard::query()->where('restaurant_id', $restaurant->id)->where('slug', $slug)->first(['slug', 'data']);

        if ($card === null || $card->data === null || $card->data === '') {
            return response('Diese Karte ist derzeit nicht verfügbar.', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return response($card->data, 200, [
            'Content-Type' => 'application/pdf',
            // inline: der Browser zeigt die PDF an
            'Content-Disposition' => 'inline; filename="'.$card->slug.'.pdf"',
            'Content-Length' => (string) strlen($card->data),
            // Nach einem Austausch sofort die neue Datei
            'Cache-Control' => 'no-store, must-revalidate',
        ]);
    }

    /** /hotel/zimmerbild/{id} - app/hotel/zimmerbild/[id]/route.ts */
    public function roomImage(string $id): Response
    {
        if (! preg_match('/^[1-9]\d*$/', $id)) {
            return response('Nicht gefunden', 404);
        }

        $image = RoomTypeImage::query()->whereKey((int) $id)->first(['data', 'content_type', 'uploaded_at']);

        if ($image === null || $image->data === null || $image->data === '') {
            return response('Nicht gefunden', 404);
        }

        return response($image->data, 200, [
            'Content-Type' => $image->content_type ?? 'application/octet-stream',
            'Content-Length' => (string) strlen($image->data),
            // Die Adresse traegt den Upload-Zeitstempel -> darf lange gecacht werden
            'Cache-Control' => 'public, max-age=86400, stale-while-revalidate=604800',
            // Hochgeladene Dateien nie als etwas anderes deuten lassen
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
