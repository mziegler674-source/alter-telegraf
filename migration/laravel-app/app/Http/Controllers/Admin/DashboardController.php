<?php

namespace App\Http\Controllers\Admin;

use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Einstieg der Verwaltung (/admin, app/admin/page.tsx) und Uebersicht der
 * Hotelverwaltung (/admin/hotel, app/admin/hotel/page.tsx).
 */
class DashboardController extends Controller
{
    /** Kurzbeschreibungen wie moduleDescriptions in app/admin/hotel/page.tsx (nicht jeder Bereich hat eine). */
    public const MODULE_DESCRIPTIONS = [
        '/admin/hotel/einstellungen' => 'Stammdaten, Kontakt, Check-in/-out und Rezeptionszeiten.',
        '/admin/hotel/zimmerarten' => 'Kategorien mit Belegung, Preisart und Frühstück.',
        '/admin/hotel/zimmer' => 'Konkrete Zimmer mit Nummer, Etage, Bettenkonfiguration und Status.',
        '/admin/hotel/preise' => 'Rate Plans mit Verpflegung und Tagespreise je Zimmerart.',
        '/admin/hotel/promotions' => 'Basic, Early Booker und Last Minute mit Rabatt und Zeiträumen.',
        '/admin/hotel/buchungen' => 'Buchungen mit mehreren Zimmern, Gästen und Nächten.',
        '/admin/hotel/gaeste' => 'Gästestammdaten und Meldedaten.',
        '/admin/hotel/kalender' => 'Belegungskalender auf Ebene der physischen Zimmer.',
    ];

    public function index(Request $request): View
    {
        return view('admin.dashboard', ['user' => $request->user()]);
    }

    public function hotel(Request $request): View
    {
        $hotel = HotelAdmin::hotel();

        $roomTypes = $hotel ? DB::table('room_types')->where('hotel_id', $hotel->id)->get(['id', 'active']) : collect();
        $rooms = $hotel ? DB::table('rooms')->where('hotel_id', $hotel->id)->get(['id', 'status', 'active']) : collect();
        $ratePlans = $hotel ? DB::table('rate_plans')->where('hotel_id', $hotel->id)->count() : 0;
        $bookings = $hotel ? DB::table('bookings')->where('hotel_id', $hotel->id)->count() : 0;
        $activeRooms = $rooms->filter(fn ($r) => (bool) $r->active);

        return view('admin.hotel.index', [
            'hotel' => $hotel,
            'stats' => [
                ['label' => 'Zimmerarten', 'value' => $roomTypes->count(), 'sub' => $roomTypes->filter(fn ($t) => (bool) $t->active)->count().' aktiv'],
                ['label' => 'Zimmer', 'value' => $rooms->count(), 'sub' => $activeRooms->count().' aktiv'],
                ['label' => 'Rate Plans', 'value' => $ratePlans, 'sub' => 'Preisstrategien'],
                ['label' => 'Buchungen', 'value' => $bookings, 'sub' => 'gesamt'],
            ],
            'statusCounts' => $activeRooms->isEmpty() ? null : array_map(fn ($status) => [
                'status' => $status,
                'label' => HotelAdmin::ROOM_STATUS_LABELS[$status],
                'count' => $activeRooms->where('status', $status)->count(),
            ], HotelAdmin::ROOM_STATUSES),
        ]);
    }
}
