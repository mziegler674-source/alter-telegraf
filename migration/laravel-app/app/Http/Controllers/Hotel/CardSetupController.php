<?php

namespace App\Http\Controllers\Hotel;

use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentError;
use App\Services\Payment\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/hotel/zahlung/setup - beginnt die Kartenhinterlegung
 * (app/api/hotel/zahlung/setup/route.ts). Die Antwort enthaelt nur das
 * Geheimnis fuer den Browser und den oeffentlichen Schluessel; die Karte
 * wird direkt beim Anbieter eingegeben und beruehrt diesen Server nie.
 * Eine Hinterlegung ist keine Zahlung.
 */
class CardSetupController extends Controller
{
    private const PHONE = '+43 316 686558';

    public function __invoke(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $provider = $gateway->provider();

        if (! $provider) {
            throw new HttpError(503, 'Die Kartenhinterlegung ist derzeit nicht verfügbar.');
        }

        $limits = config('services.card_setup_limits');

        // Vor dem Anbieter zaehlen: Ein abgewiesener Aufruf legt dort keinen Kunden an.
        $this->consume('zahlung-setup-aufrufer:'.sha1((string) $request->ip()), $limits['caller'],
            'Zu viele Versuche. Bitte versuchen Sie es in einigen Minuten erneut oder rufen Sie das Hotel an: '.self::PHONE.'.');

        $body = JsonBody::read($request);
        $email = Js::trim(Js::toJsString($body['email'] ?? ''));
        $name = Js::trim(Js::toJsString($body['name'] ?? ''));

        if (! preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u', $email)) {
            throw new HttpError(400, 'Bitte eine gültige E-Mail-Adresse angeben.');
        }

        if (Js::length($name) < 2 || Js::length($name) > 160) {
            throw new HttpError(400, 'Bitte Vor- und Nachnamen angeben.');
        }

        // Erst nach der Pruefung der Eingaben zaehlen.
        $this->consume('zahlung-setup-adresse:'.sha1($email), $limits['email'],
            'Für diese E-Mail-Adresse wurde die Kartenerfassung zu oft gestartet. Bitte versuchen Sie es später erneut oder rufen Sie das Hotel an: '.self::PHONE.'.');

        try {
            $session = $provider->startCardSetup($email, $name, 'setup-'.(int) floor(microtime(true) * 1000));
        } catch (PaymentError) {
            throw new HttpError(502, 'Die Kartenerfassung konnte nicht gestartet werden.');
        }

        return response()->json(['clientSecret' => $session['clientSecret'], 'publishableKey' => $session['publishableKey']]);
    }

    private function consume(string $key, array $limit, string $message): void
    {
        if (RateLimiter::tooManyAttempts($key, $limit['limit'])) {
            throw new HttpError(429, $message, ['retryAfterSeconds' => max(1, RateLimiter::availableIn($key))]);
        }

        RateLimiter::hit($key, $limit['window']);
    }
}
