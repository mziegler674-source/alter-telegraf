<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Oeffentliche Seiten (Middleware-Gruppe "public": ohne Sitzung, ohne Cookie)
|--------------------------------------------------------------------------
| URLs unveraendert wie in der Quelle. Formulare (Buchung, Reservierung)
| senden an Endpunkte in routes/web.php, die eine Sitzung fuer das
| CSRF-Token brauchen - die Sitzung beginnt erst dort.
*/

Route::view('/', 'public.home')->name('home');
Route::view('/impressum', 'public.legal.impressum')->name('impressum');
Route::view('/datenschutz', 'public.legal.datenschutz')->name('datenschutz');
Route::view('/kontakt', 'public.legal.kontakt')->name('kontakt');
Route::get('/agb', [\App\Http\Controllers\Web\LegalPageController::class, 'agb'])->name('agb');
Route::get('/stornobedingungen', [\App\Http\Controllers\Web\LegalPageController::class, 'stornobedingungen'])->name('stornobedingungen');
Route::view('/fruehstueck', 'public.fruehstueck')->name('fruehstueck');
Route::get('/hotel', \App\Http\Controllers\Web\HotelPageController::class)->name('hotel');
Route::view('/hotel/buchen', 'public.hotel.buchen')->name('hotel.book');
Route::get('/robots.txt', [\App\Http\Controllers\Web\SeoController::class, 'robots']);
Route::get('/sitemap.xml', [\App\Http\Controllers\Web\SeoController::class, 'sitemap']);
Route::get('/karten/{slug}', [\App\Http\Controllers\Web\FileController::class, 'menuCard'])->name('menu-card');
Route::get('/hotel/zimmerbild/{id}', [\App\Http\Controllers\Web\FileController::class, 'roomImage'])->name('room-image');
Route::get('/restaurant', \App\Http\Controllers\Web\RestaurantPageController::class)->name('restaurant');
Route::view('/restaurant/speisekarte', 'public.restaurant.speisekarte')->name('speisekarte');
// Liegt die Gassenkarte als PDF vor? Nur dann wird sie verlinkt (wie in der Quelle, ohne Restaurantfilter).
Route::get('/restaurant/gassenverkauf', fn () => view('public.restaurant.gassenverkauf', [
    'karteVorhanden' => (bool) \App\Models\MenuCard::query()->where('slug', \App\Domain\Content\MenuCards::gassenkarte()['slug'])->value('file_name'),
]))->name('gassenverkauf');

// Webhook des Zahlungsanbieters: ohne Sitzung und ohne CSRF-Token, dafuer
// mit Signaturpruefung (app/api/zahlung/webhook/route.ts).
Route::post('/api/zahlung/webhook', \App\Http\Controllers\Hotel\PaymentWebhookController::class)->name('payment.webhook');

// Vertriebskanal: Eingang (Signatur X-Channel-Signature) und geplanter Lauf
// (Bearer CRON_SECRET). Ohne Sitzung, ohne CSRF.
Route::post('/api/channel/webhook', [\App\Http\Controllers\Hotel\ChannelEndpointsController::class, 'webhook'])->name('channel.webhook');
Route::get('/api/cron/channel', [\App\Http\Controllers\Hotel\ChannelEndpointsController::class, 'cron'])->name('channel.cron');

// Alte Adressen aus next.config.ts (redirects, permanent: true). Next.js
// antwortet dabei mit 308 und uebernimmt die Query; die Weiterleitung greift
// vor jeder Anmeldepruefung. Bestehende Links und Lesezeichen bleiben gueltig.
foreach (['/restaurant/gaesteverkauf' => '/restaurant/gassenverkauf', '/admin/gaesteverkauf' => '/admin/gassenverkauf'] as $alt => $neu) {
    Route::get($alt, fn (\Illuminate\Http\Request $request) => redirect(
        $neu.($request->getQueryString() !== null ? '?'.$request->getQueryString() : ''),
        308,
    ));
}
