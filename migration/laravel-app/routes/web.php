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

Route::view('/', 'public.home')->name('home');

// ---- Buchungsstrecke (JSON, Sitzung + CSRF) -------------------------------
// URLs wie in der Quelle. CSRF-Token per Kopfzeile X-CSRF-TOKEN.
Route::prefix('api/hotel')->name('hotel.api.')->group(function () {
    Route::post('/verfuegbarkeit', \App\Http\Controllers\Hotel\AvailabilityController::class)->name('availability');
    Route::post('/buchung', \App\Http\Controllers\Hotel\BookingController::class)->name('booking');
});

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

// ---- Verwaltung ----------------------------------------------------------
// Verwaltung und Mitarbeit (Rollen admin, employee)
Route::middleware('role:admin,employee')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Hotelverwaltung: aendert Buchungen, Preise, Stornobedingungen -> nur admin
    Route::middleware('role:admin')->prefix('hotel')->name('hotel.')->group(function () {
        Route::get('/', [DashboardController::class, 'hotel'])->name('index');
    });
});
