<?php

namespace App\Http\Controllers\Admin\Restaurant;

use App\Domain\Support\Js;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\ApiRow;
use App\Http\Controllers\Controller;
use App\Models\MenuTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** /api/admin/menue-vorlagen - nach app/api/admin/menue-vorlagen/route.ts. */
class MenuTemplatesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        try {
            $user = AdminAuth::legacy($request);

            if (! $user) {
                return ReservationsController::json(['error' => 'Nicht angemeldet.'], 401);
            }

            $rows = MenuTemplate::query()->where('restaurant_id', $user->restaurant_id)->orderBy('id')->get();

            return ReservationsController::json(['templates' => ApiRow::list($rows, ['id', 'dish', 'description', 'price'])]);
        } catch (Throwable $e) {
            Log::error('Menu templates GET error: '.$e->getMessage());

            return ReservationsController::json(['error' => 'Die gespeicherten Menüs konnten nicht geladen werden.'], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        try {
            $user = AdminAuth::legacy($request);

            if (! $user) {
                return ReservationsController::json(['error' => 'Nicht angemeldet.'], 401);
            }

            $body = ReservationsController::body($request);
            $id = Js::toNumber($body['id'] ?? null);

            if (! Js::isInteger($id) || $id <= 0) {
                return ReservationsController::json(['error' => 'Ungültige Menü-ID.'], 400);
            }

            $template = MenuTemplate::query()->where('id', (int) $id)->where('restaurant_id', $user->restaurant_id)->first();

            if (! $template) {
                return ReservationsController::json(['error' => 'Menüvorlage nicht gefunden.'], 404);
            }

            MenuTemplate::query()->where('id', $template->id)->where('restaurant_id', $user->restaurant_id)->toBase()->delete();

            return ReservationsController::json(['success' => true]);
        } catch (Throwable $e) {
            Log::error('Menu template DELETE error: '.$e->getMessage());

            return ReservationsController::json(['error' => 'Das Menü konnte nicht gelöscht werden.'], 500);
        }
    }
}
