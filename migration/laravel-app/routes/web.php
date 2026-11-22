<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web-Routen
|--------------------------------------------------------------------------
| Die URLs der Next.js-Anwendung bleiben erhalten. Vollstaendige Zuordnung
| und Etappenstand: docs/API_MAPPING.md.
|
| Etappe 1 (diese Datei): Anmeldung, Abmeldung, geschuetzte Admin-Bereiche,
| Startseite als Grundgeruest. Alle weiteren Seiten folgen etappenweise.
*/


// ---- Buchungsstrecke (JSON, Sitzung + CSRF) -------------------------------
// URLs wie in der Quelle. CSRF-Token per Kopfzeile X-CSRF-TOKEN.
Route::prefix('api/hotel')->name('hotel.api.')->group(function () {
    Route::post('/verfuegbarkeit', \App\Http\Controllers\Hotel\AvailabilityController::class)->name('availability');
    Route::post('/buchung', \App\Http\Controllers\Hotel\BookingController::class)->name('booking');
    Route::post('/zahlung/setup', \App\Http\Controllers\Hotel\CardSetupController::class)->name('card-setup');
});

// ---- Tischreservierung (JSON, Sitzung + CSRF) ----------------------------
Route::post('/api/reservations', \App\Http\Controllers\Restaurant\ReservationController::class)->name('reservations.store');

// ---- CSRF-Token fuer Formulare auf den oeffentlichen Seiten ---------------
// Die oeffentlichen Seiten setzen kein Cookie (routes/public.php). Erst wenn
// ein Gast ein Formular abschickt, holt das Skript hier ein Token - erst
// dann entsteht die Sitzung mit ihrem Cookie. Neu gegenueber der Quelle
// (die kein CSRF-Token kennt), siehe docs/SECURITY.md.
Route::get('/api/csrf-token', fn () => response()
    ->json(['token' => csrf_token()])
    ->header('Cache-Control', 'no-store'))->name('csrf-token');

// ---- Anmeldung -----------------------------------------------------------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:login-hard')
        ->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Abmelden per JSON wie app/api/auth/logout/route.ts (LogoutButton der Quelle).
Route::post('/api/auth/logout', [LoginController::class, 'logoutJson'])->name('logout.json');

// ---- Verwaltung: JSON-Endpunkte (URLs wie in der Quelle) -----------------
// Anmeldung und Rolle prueft jeder Endpunkt selbst (App\Http\Admin\AdminAuth),
// damit Status und Meldungen exakt der Quelle entsprechen (401/403 als JSON).
Route::prefix('api/admin')->name('admin.api.')->group(function () {
    $r = 'App\\Http\\Controllers\\Admin\\Restaurant\\';
    Route::get('/reservations', [$r.'ReservationsController', 'index']);
    Route::patch('/reservations', [$r.'ReservationsController', 'update']);
    Route::delete('/reservations', [$r.'ReservationsController', 'destroy']);
    Route::post('/tagesmenue', [$r.'DailyMenuController', 'store']);
    Route::get('/menue-vorlagen', [$r.'MenuTemplatesController', 'index']);
    Route::delete('/menue-vorlagen', [$r.'MenuTemplatesController', 'destroy']);
    Route::get('/speisekarte', [$r.'MenuItemsController', 'index']);
    Route::post('/speisekarte', [$r.'MenuItemsController', 'store']);
    Route::patch('/speisekarte', [$r.'MenuItemsController', 'update']);
    Route::delete('/speisekarte', [$r.'MenuItemsController', 'destroy']);
    Route::get('/karten', [$r.'MenuCardsController', 'index']);
    Route::post('/karten', [$r.'MenuCardsController', 'store']);
    Route::delete('/karten', [$r.'MenuCardsController', 'destroy']);

    // Hotelverwaltung (nur Rolle admin, geprueft in AdminAuth::hotel)
    $h = 'App\\Http\\Controllers\\Admin\\Hotel\\';
    Route::get('/hotel/einstellungen', [$h.'SettingsController', 'show']);
    Route::put('/hotel/einstellungen', [$h.'SettingsController', 'update']);
    foreach (['zimmerarten' => 'RoomTypesController', 'zimmer' => 'RoomsController', 'ausstattung' => 'AmenitiesController', 'zimmerbilder' => 'RoomImagesController'] as $path => $controller) {
        Route::get("/hotel/{$path}", [$h.$controller, 'index']);
        Route::post("/hotel/{$path}", [$h.$controller, 'store']);
        Route::patch("/hotel/{$path}", [$h.$controller, 'update']);
        Route::delete("/hotel/{$path}", [$h.$controller, 'destroy']);
    }
    Route::put('/hotel/ausstattung/zuordnung', [$h.'AmenitiesController', 'assign']);
    Route::get('/hotel/preise', [$h.'PricesController', 'show']);
    Route::put('/hotel/preise', [$h.'PricesController', 'update']);
    Route::get('/hotel/preiskalender', [$h.'RateCalendarController', 'show']);
    Route::post('/hotel/preiskalender', [$h.'RateCalendarController', 'store']);
    Route::get('/hotel/stornobedingungen', [$h.'CancellationController', 'index']);
    Route::post('/hotel/stornobedingungen', [$h.'CancellationController', 'store']);
    Route::patch('/hotel/stornobedingungen', [$h.'CancellationController', 'update']);
    Route::delete('/hotel/stornobedingungen', [$h.'CancellationController', 'destroy']);
    Route::get('/hotel/promotions', [$h.'PromotionsController', 'index']);
    Route::post('/hotel/promotions', [$h.'PromotionsController', 'store']);
    Route::patch('/hotel/promotions', [$h.'PromotionsController', 'update']);
    Route::delete('/hotel/promotions', [$h.'PromotionsController', 'destroy']);
    Route::get('/hotel/buchungen', [$h.'BookingsController', 'index']);
    Route::post('/hotel/buchungen', [$h.'BookingsController', 'store']);
    Route::patch('/hotel/buchungen', [$h.'BookingsController', 'update']);
    Route::get('/hotel/gaeste', [$h.'GuestsController', 'index']);
    Route::post('/hotel/gaeste', [$h.'GuestsController', 'store']);
    Route::patch('/hotel/gaeste', [$h.'GuestsController', 'update']);
    Route::get('/hotel/kalender', [$h.'CalendarController', 'index']);
    Route::post('/hotel/kalender', [$h.'CalendarController', 'store']);
    Route::patch('/hotel/kalender', [$h.'CalendarController', 'update']);
    Route::delete('/hotel/kalender', [$h.'CalendarController', 'destroy']);
    Route::get('/hotel/kanaele', [$h.'ChannelsController', 'index']);
    Route::post('/hotel/kanaele', [$h.'ChannelsController', 'store']);
});

// ---- Verwaltung ----------------------------------------------------------
// Verwaltung und Mitarbeit (Rollen admin, employee)
Route::middleware('role:admin,employee')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::view('/reservations', 'admin.reservations')->name('reservations');
    Route::view('/tagesmenue', 'admin.tagesmenue')->name('daily-menu');
    Route::view('/karten', 'admin.karten')->name('cards');
    Route::view('/gassenverkauf', 'admin.gassenverkauf')->name('takeaway');
    Route::view('/gassenverkauf/gerichte', 'admin.menu-editor', [
        'menu' => 'GAESTEVERKAUF',
        'title' => 'Gassenverkauf · Einzelne Gerichte',
        'intro' => 'Diese Liste wird auf der Website nur angezeigt, solange keine Gassenkarte als PDF hinterlegt ist. Die Einträge bleiben erhalten.',
        'publicHref' => '/restaurant/gassenverkauf',
    ])->name('takeaway.items');

    // Hotelverwaltung: aendert Buchungen, Preise, Stornobedingungen -> nur admin
    Route::middleware('role:admin')->prefix('hotel')->name('hotel.')->group(function () {
        Route::get('/', [DashboardController::class, 'hotel'])->name('index');
        Route::view('/einstellungen', 'admin.hotel.einstellungen')->name('settings');
        Route::view('/zimmerarten', 'admin.hotel.zimmerarten')->name('room-types');
        Route::view('/zimmerarten/bilder', 'admin.hotel.zimmerbilder')->name('room-images');
        Route::view('/zimmer', 'admin.hotel.zimmer')->name('rooms');
        Route::view('/ausstattung', 'admin.hotel.ausstattung')->name('amenities');
        Route::view('/preise', 'admin.hotel.preise')->name('prices');
        Route::view('/preiskalender', 'admin.hotel.preiskalender')->name('rate-calendar');
        Route::view('/stornobedingungen', 'admin.hotel.stornobedingungen')->name('cancellation');
        Route::view('/promotions', 'admin.hotel.promotions')->name('promotions');
        Route::view('/buchungen', 'admin.hotel.buchungen')->name('bookings');
        Route::view('/gaeste', 'admin.hotel.gaeste')->name('guests');
        Route::view('/kalender', 'admin.hotel.kalender')->name('calendar');
        Route::view('/kanaele', 'admin.hotel.kanaele')->name('channels');
    });
});
