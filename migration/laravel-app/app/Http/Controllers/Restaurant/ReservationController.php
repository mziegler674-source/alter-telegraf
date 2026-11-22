<?php

namespace App\Http\Controllers\Restaurant;

use App\Domain\Restaurant\ReservationRules;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Events\Restaurant\ReservationPlaced;
use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/reservations - Tischreservierung (app/api/reservations/route.ts).
 *
 * Reihenfolge der Pruefungen, Meldungen, Statuscodes und Antwortformat wie
 * in der Quelle. Zusaetzlich (Laravel): Sitzung + CSRF-Token (X-CSRF-TOKEN).
 */
class ReservationController extends Controller
{
    private const PHONE = '+43 316 686558';

    public function __invoke(Request $request): JsonResponse
    {
        try {
            return $this->handle($request);
        } catch (\Throwable $e) {
            // Wie die Quelle: Fehler protokollieren, ohne Eingaben des Gastes.
            Log::error('Reservation error', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return self::fail(500, 'Die Reservierungsanfrage konnte nicht gespeichert werden.');
        }
    }

    private function handle(Request $request): JsonResponse
    {
        $limits = config('services.reservation_limits');

        // Jeder Aufruf zaehlt - auch einer mit ungueltigem Inhalt.
        $caller = 'reservierung-aufrufer:'.sha1((string) $request->ip());
        if ($retry = self::consume($caller, $limits['caller'])) {
            return response()->json(
                ['error' => 'Zu viele Reservierungsversuche. Bitte in einigen Minuten erneut versuchen oder anrufen: '.self::PHONE.'.'],
                429, ['Retry-After' => (string) $retry], JSON_UNESCAPED_UNICODE);
        }

        $body = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
        if ($body === null) {
            // const { ... } = null wirft in der Quelle -> 500
            throw new \UnexpectedValueException('Leerer Inhalt');
        }
        $body = is_array($body) && ! array_is_list($body) ? $body : [];

        $f = fn (string $k) => $body[$k] ?? null;
        $present = fn (string $k) => array_key_exists($k, $body);

        if (! Js::truthy($f('date')) || ! Js::truthy($f('time')) || ! $present('guests') || $f('guests') === null
            || ! Js::truthy($f('firstName')) || ! Js::truthy($f('lastName')) || ! Js::truthy($f('email')) || ! Js::truthy($f('phone'))) {
            return self::fail(400, 'Bitte füllen Sie alle Pflichtfelder aus.');
        }

        [$date, $time, $firstName, $lastName, $email, $phone] = array_map(
            fn ($k) => Js::toJsString($f($k)), ['date', 'time', 'firstName', 'lastName', 'email', 'phone']);

        if (! ReservationRules::isValidName($firstName)) {
            return self::fail(400, 'Bitte geben Sie einen gültigen Vornamen ein.');
        }
        if (! ReservationRules::isValidName($lastName)) {
            return self::fail(400, 'Bitte geben Sie einen gültigen Nachnamen ein.');
        }
        if (! ReservationRules::isValidEmail($email)) {
            return self::fail(400, 'Bitte geben Sie eine gültige E-Mail-Adresse ein.');
        }

        // Erst nach der Pruefung zaehlen, damit ein Tippfehler in der Adresse
        // nicht das Limit einer anderen Adresse verbraucht.
        $address = 'reservierung-adresse:'.sha1(Js::lower(Js::trim($email)));
        if ($retry = self::consume($address, $limits['email'])) {
            return response()->json([
                'success' => false,
                'error' => 'Für diese E-Mail-Adresse liegen bereits mehrere Reservierungsversuche vor. Bitte in einigen Minuten erneut versuchen oder anrufen: '.self::PHONE.'.',
            ], 429, ['Retry-After' => (string) $retry], JSON_UNESCAPED_UNICODE);
        }

        if (! ReservationRules::isValidPhone($phone)) {
            return self::fail(400, 'Bitte geben Sie eine gültige Telefonnummer ein.');
        }
        if (! ReservationRules::isValidDate($date, CalendarDate::today(config('site.timezone')))) {
            return self::fail(400, 'Das gewählte Datum ist nicht gültig. Montags ist das Restaurant geschlossen.');
        }
        if (! in_array($time, ReservationRules::TIMES, true)) {
            return self::fail(400, 'Diese Uhrzeit ist nicht verfügbar.');
        }

        $guests = Js::toNumber($f('guests'));
        if (! Js::isInteger($guests) || $guests < 1 || $guests > ReservationRules::MAX_GUESTS) {
            return self::fail(400, 'Die Personenanzahl muss zwischen 1 und 20 liegen.');
        }

        $message = Js::truthy($f('message'))
            ? Js::slice(Js::trim(Js::toJsString($f('message'))), ReservationRules::MAX_MESSAGE)
            : null;

        $restaurant = Restaurant::query()->where('slug', 'alter-telegraf')->first();
        if (! $restaurant) {
            return self::fail(404, 'Restaurant konnte nicht gefunden werden.');
        }

        $reservation = Reservation::create([
            'restaurant_id' => $restaurant->id,
            'first_name' => Js::trim($firstName),
            'last_name' => Js::trim($lastName),
            'email' => Js::lower(Js::trim($email)),
            'phone' => Js::trim($phone),
            // Temporal.Instant.from(`${date}T00:00:00Z`) - Mitternacht UTC
            'reservation_date' => $date.' 00:00:00',
            'reservation_time' => $time,
            'guests' => (int) $guests,
            'message' => $message,
            'status' => 'NEW',
        ]);

        // Erst gespeichert, dann verschickt. Der Mailversand wirft nie; ein
        // Ausfall steht im Protokoll und laesst sich in der Verwaltung erneut
        // anstossen.
        $notifications = app(\App\Services\Mail\Notifications::class);
        $guestMail = $notifications->sendRestaurantReservationMail($reservation->id, 'RECEIVED');
        $notifications->sendRestaurantOperatorNotice($reservation->id);

        ReservationPlaced::dispatch($reservation->id);

        return response()->json([
            'success' => true,
            'reservationId' => $reservation->id,
            'emailSent' => ($guestMail['status'] ?? null) === 'SENT',
        ], 201);
    }

    private static function fail(int $status, string $error): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $error], $status, [], JSON_UNESCAPED_UNICODE);
    }

    /** consumeRateLimit der Quelle. Liefert die Wartezeit, wenn das Limit erreicht ist. */
    private static function consume(string $key, array $limit): ?int
    {
        if (RateLimiter::tooManyAttempts($key, $limit['limit'])) {
            return max(1, RateLimiter::availableIn($key));
        }

        RateLimiter::hit($key, $limit['window']);

        return null;
    }
}
