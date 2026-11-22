<?php

namespace App\Http\Controllers\Hotel;

use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\PaymentEvent;
use App\Services\Payment\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/zahlung/webhook - Webhook des Zahlungsanbieters
 * (app/api/zahlung/webhook/route.ts). Ohne Sitzung und ohne CSRF, aber:
 *   1. Signatur pruefen, bevor irgendetwas gelesen wird.
 *   2. Jedes Ereignis genau einmal (Eindeutigkeit in der Datenbank).
 *   3. Nur dieser Weg aendert den Zahlungsstatus; der Browser wird nie geglaubt.
 */
class PaymentWebhookController extends Controller
{
    public function __invoke(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $provider = $gateway->provider();

        if (! $provider) {
            return response()->json(['error' => 'Kein Anbieter eingerichtet.'], 503);
        }

        $raw = $request->getContent();
        $event = $provider->verifyWebhook($raw, $request->header('stripe-signature'));

        if (! $event) {
            // Ohne Einzelheiten: wer die Signatur nicht trifft, erfaehrt nicht, woran es lag.
            return response()->json(['error' => 'Ungültige Signatur.'], 400, [], JSON_UNESCAPED_UNICODE);
        }

        try {
            PaymentEvent::query()->create(['provider' => $provider->name(), 'event_id' => $event['id'], 'event_type' => $event['type']]);
        } catch (\Illuminate\Database\QueryException) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        $methodRef = $event['data']['methodRef'];
        $booking = $methodRef ? Booking::query()->where('payment_method_ref', $methodRef)->orderBy('id')->first(['id', 'payment_status', 'payment_charged_at']) : null;
        $scope = PaymentEvent::query()->where('provider', $provider->name())->where('event_id', $event['id'])->toBase();

        if ($booking) {
            $status = self::statusFor($event['type'], $event['data']['status']);

            if ($status) {
                $now = HotelAdmin::now();
                $update = ['payment_status' => $status, 'updated_at' => $now];
                if ($status === 'CHARGED' && $booking->payment_charged_at === null) {
                    $update['payment_charged_at'] = $now;
                }
                if ($status === 'VERIFIED') {
                    $update['payment_authorized_at'] = $now;
                }
                Booking::query()->whereKey($booking->id)->toBase()->update($update);
                $result = "Buchung {$booking->id} → {$status}";
            } else {
                $result = "Buchung {$booking->id}, kein Statuswechsel";
            }

            $scope->update(['booking_id' => $booking->id, 'result' => $result]);
        } else {
            $scope->update(['result' => 'ohne Zuordnung']);
        }

        return response()->json(['received' => true]);
    }

    public static function statusFor(string $type, ?string $status): ?string
    {
        return match ($type) {
            'setup_intent.succeeded' => 'VERIFIED',
            'setup_intent.setup_failed' => 'FAILED',
            'payment_intent.succeeded' => 'CHARGED',
            // Auch eine bloss bestaetigungspflichtige Belastung kommt als payment_failed.
            'payment_intent.payment_failed' => $status === 'requires_action' ? 'PENDING' : 'FAILED',
            'payment_intent.requires_action' => 'PENDING',
            'payment_method.detached' => 'CANCELLED',
            default => null,
        };
    }
}
