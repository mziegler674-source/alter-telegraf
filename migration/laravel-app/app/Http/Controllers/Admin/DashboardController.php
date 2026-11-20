<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Einstieg der Verwaltung (/admin). Die Inhalte der Quelle
 * (app/admin/page.tsx) werden in einer spaeteren Etappe uebertragen.
 */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.dashboard', ['user' => $request->user()]);
    }

    public function hotel(Request $request): View
    {
        return view('admin.hotel.index', ['user' => $request->user()]);
    }
}
