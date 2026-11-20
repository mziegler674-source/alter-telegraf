<?php

namespace App\Http\Controllers\Hotel;

use App\Domain\Hotel\GuestValidation;
use App\Domain\Hotel\Stay;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Controllers\Controller;
use App\Services\Hotel\BookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/hotel/buchung - Online-Buchung (app/api/hotel/buchung/route.ts).
 * Alles wird serverseitig erneut geprueft; Werte aus dem Frontend werden nie
 * uebernommen (expectedTotal und acceptedPolicyHash dienen nur dem Vergleich).
 */
class BookingController extends Controller
{
    private const PHONE_HINT = ' Bitte in einigen Minuten erneut versuchen oder rufen Sie das Hotel an: +43 316 686558.';

    public function __invoke(Request $request, BookingService $bookings): JsonResponse
    {
        $limits = config('services.booking_limits');

        $this->consume('buchung-aufrufer:'.sha1((string) $request->ip()), $limits['caller'], 'Zu viele Buchungsversuche.'.self::PHONE_HINT);

        $body = JsonBody::read($request);
        $stay = Stay::parseQuery($body);
        $guest = self::parseGuest(is_array($body['guest'] ?? null) ? $body['guest'] : []);

        $roomTypeId = Js::toNumber($body['roomTypeId'] ?? null);
        if (! Js::isInteger($roomTypeId) || $roomTypeId < 1) {
            throw new HttpError(400, 'Bitte eine Zimmerart wählen.');
        }

        // Erst nach der Pruefung der Eingaben zaehlen: Ein Formularfehler
        // darf das Limit nicht verbrauchen.
        $this->consume('buchung-adresse:'.sha1($guest['email']), $limits['email'],
            'Für diese E-Mail-Adresse liegen bereits mehrere Buchungsversuche vor.'.self::PHONE_HINT);

        $booking = $bookings->create([
            'stay' => $stay,
            'roomTypeId' => (int) $roomTypeId,
            'bedType' => is_string($body['bedType'] ?? null) ? $body['bedType'] : '',
            'guest' => $guest,
            'acceptedTerms' => ($body['acceptedTerms'] ?? null) === true,
            'acceptedPrivacy' => ($body['acceptedPrivacy'] ?? null) === true,
            'cardSetupRef' => is_string($body['cardSetupRef'] ?? null) ? $body['cardSetupRef'] : null,
            'expectedTotal' => is_string($body['expectedTotal'] ?? null) ? $body['expectedTotal'] : null,
            'acceptedPolicyHash' => is_string($body['acceptedPolicyHash'] ?? null) ? $body['acceptedPolicyHash'] : null,
        ]);

        return response()->json(['booking' => $booking], 201, [], JSON_UNESCAPED_UNICODE);
    }

    /** parseGuest der Quelle: Fehler je Feld in details.fieldErrors. */
    public static function parseGuest(array $raw): array
    {
        $input = [];
        foreach (['firstName', 'lastName', 'email', 'phone', 'street', 'postalCode', 'city', 'countryCode', 'message'] as $field) {
            $input[$field] = is_string($raw[$field] ?? null) ? $raw[$field] : null;
        }

        $errors = GuestValidation::validate($input);
        $first = GuestValidation::firstError($errors);

        if ($first !== null) {
            throw new HttpError(400, $first['message'], ['fieldErrors' => $errors, 'field' => $first['field']]);
        }

        return GuestValidation::clean($input);
    }

    /** consumeRateLimit der Quelle: jeder Versuch zaehlt. */
    private function consume(string $key, array $limit, string $message): void
    {
        if (RateLimiter::tooManyAttempts($key, $limit['limit'])) {
            throw new HttpError(429, $message, ['retryAfterSeconds' => max(1, RateLimiter::availableIn($key))]);
        }

        RateLimiter::hit($key, $limit['window']);
    }
}
