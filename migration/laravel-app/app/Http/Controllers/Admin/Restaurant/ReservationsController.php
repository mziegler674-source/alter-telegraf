<?php

namespace App\Http\Controllers\Admin\Restaurant;

use App\Domain\Support\Js;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\ApiRow;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Services\Mail\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * /api/admin/reservations - nach app/api/admin/reservations/route.ts.
 * Nur Reservierungen des eigenen Restaurants. Rollen admin und employee.
 *
 * Abweichung D14: Bei unerwarteten Fehlern gibt die Quelle error.message
 * aus (interne Details). Hier steht immer der feste Ersatztext der Quelle.
 */
class ReservationsController extends Controller
{
    private const STATUSES = ['NEW', 'CONFIRMED', 'REJECTED', 'COMPLETED'];

    public function index(Request $request): JsonResponse
    {
        try {
            $user = AdminAuth::legacy($request);

            if (! $user) {
                return self::json(['error' => 'Nicht angemeldet.'], 401);
            }

            // Nach Datum und anschliessend Uhrzeit, bei Gleichstand stabil.
            $rows = Reservation::query()
                ->where('restaurant_id', $user->restaurant_id)
                ->orderBy('reservation_date')
                ->orderBy('reservation_time')
                ->orderBy('id')
                ->get();

            return self::json(['success' => true, 'reservations' => ApiRow::list($rows)]);
        } catch (Throwable $e) {
            Log::error('Admin reservations GET error: '.$e->getMessage());

            return self::json(['error' => 'Reservierungen konnten nicht geladen werden.'], 500);
        }
    }

    public function update(Request $request, Notifications $notifications): JsonResponse
    {
        try {
            $user = AdminAuth::legacy($request);

            if (! $user) {
                return self::json(['error' => 'Nicht angemeldet.'], 401);
            }

            $body = self::body($request);
            $id = Js::toNumber($body['id'] ?? null);
            $status = is_string($body['status'] ?? null) ? $body['status'] : '';
            // Reiner Mailversand ohne Statuswechsel: "Bestaetigung erneut senden".
            $resendOnly = ($body['resend'] ?? null) === true;

            if (! Js::isInteger($id) || $id <= 0) {
                return self::json(['error' => 'Ungültige Reservierungs-ID.'], 400);
            }

            if (! $resendOnly && ! in_array($status, self::STATUSES, true)) {
                return self::json(['error' => 'Ungültiger Reservierungsstatus.'], 400);
            }

            $reservation = Reservation::query()->where('id', (int) $id)->where('restaurant_id', $user->restaurant_id)->first();

            if (! $reservation) {
                return self::json(['error' => 'Reservierung nicht gefunden.'], 404);
            }

            if ($resendOnly) {
                $resent = $notifications->sendRestaurantReservationMail($reservation->id, $reservation->status === 'CONFIRMED' ? 'CONFIRMED' : 'RECEIVED');

                return self::json(['success' => true, 'reservation' => ApiRow::of($reservation), 'mail' => self::mail($resent)]);
            }

            Reservation::query()->where('id', $reservation->id)->where('restaurant_id', $user->restaurant_id)->toBase()->update(['status' => $status]);
            $updated = $reservation->fresh();

            // Mit der Bestaetigung wird die Reservierung verbindlich -> Zusage
            // per E-Mail. Der Statuswechsel ist bereits gespeichert.
            $mail = $status === 'CONFIRMED' && $reservation->status !== 'CONFIRMED'
                ? $notifications->sendRestaurantReservationMail($reservation->id, 'CONFIRMED')
                : null;

            return self::json(['success' => true, 'reservation' => ApiRow::of($updated), 'mail' => self::mail($mail)]);
        } catch (Throwable $e) {
            Log::error('Admin reservations PATCH error: '.$e->getMessage());

            return self::json(['error' => 'Der Reservierungsstatus konnte nicht geändert werden.'], 500);
        }
    }

    public function destroy(Request $request): JsonResponse
    {
        try {
            $user = AdminAuth::legacy($request);

            if (! $user) {
                return self::json(['error' => 'Nicht angemeldet.'], 401);
            }

            $body = self::body($request);
            $id = Js::toNumber($body['id'] ?? null);

            if (! Js::isInteger($id) || $id <= 0) {
                return self::json(['error' => 'Ungültige Reservierungs-ID.'], 400);
            }

            $reservation = Reservation::query()->where('id', (int) $id)->where('restaurant_id', $user->restaurant_id)->first();

            if (! $reservation) {
                return self::json(['error' => 'Reservierung nicht gefunden.'], 404);
            }

            Reservation::query()->where('id', $reservation->id)->where('restaurant_id', $user->restaurant_id)->toBase()->delete();

            return self::json(['success' => true]);
        } catch (Throwable $e) {
            Log::error('Admin reservations DELETE error: '.$e->getMessage());

            return self::json(['error' => 'Die Reservierung konnte nicht gelöscht werden.'], 500);
        }
    }

    /** request.json() der Quelle: kein JSON -> Fehler (500 wie dort), sonst Objekt oder Liste. */
    public static function body(Request $request): array
    {
        $decoded = json_decode($request->getContent(), true);

        // Kein JSON oder null: request.json() bzw. body.id wirft -> 500.
        if ($decoded === null) {
            throw new \RuntimeException('Ungültiger Anfrageinhalt.');
        }

        // Zahl oder Text: body.id ist undefined -> Pruefung der ID schlaegt fehl.
        return is_array($decoded) ? $decoded : [];
    }

    private static function mail(?array $result): ?array
    {
        return $result === null ? null : ['status' => $result['status'], 'error' => $result['error'], 'attempt' => $result['attempt']];
    }

    public static function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [], JSON_UNESCAPED_UNICODE);
    }
}
