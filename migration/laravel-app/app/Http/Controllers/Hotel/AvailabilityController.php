<?php

namespace App\Http\Controllers\Hotel;

use App\Domain\Hotel\Stay;
use App\Http\Controllers\Controller;
use App\Services\Hotel\StaySearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/hotel/verfuegbarkeit - oeffentliche Verfuegbarkeitssuche
 * (app/api/hotel/verfuegbarkeit/route.ts). Keine Zimmernummern in der Antwort.
 */
class AvailabilityController extends Controller
{
    public function __invoke(Request $request, StaySearchService $search): JsonResponse
    {
        $stay = Stay::parseQuery(JsonBody::read($request));

        return response()->json($search->search($stay), 200, [], JSON_UNESCAPED_UNICODE);
    }
}
