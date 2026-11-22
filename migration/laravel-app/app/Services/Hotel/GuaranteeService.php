<?php

namespace App\Services\Hotel;

use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use App\Http\Admin\HotelAdmin;
use App\Models\Booking;
use App\Models\PaymentEvent;
use App\Models\RatePlan;
use App\Services\Payment\PaymentError;
use App\Services\Payment\PaymentGateway;
use App\Services\Payment\PaymentProvider;

/**
 * Kreditkartengarantie - nach lib/hotel/payment/guarantee.ts der Quelle.
 *
 * REGELN:
 *   1. Ob eine Karte verlangt wird, entscheidet der Rate Plan
 *      (card_guarantee_required) - nie der Browser.
 *   2. Wie viel belastet werden darf, entscheidet ausschliesslich der bei
 *      der Buchung eingefrorene Stornoschnappschuss.
 *   3. Eine Kartenhinterlegung ist KEINE Zahlung. Belastet wird nur auf
 *      ausdruecklichen Schritt in der Verwaltung, mit bestaetigtem Betrag,
 *      Vertragsgrundlage und Idempotenzschluessel.
 */
class GuaranteeService
{
    private const CHARGE_STATUS = ['SUCCEEDED' => 'CHARGED', 'REQUIRES_ACTION' => 'PENDING', 'DECLINED' => 'FAILED'];

    private const NEXT_STEP = [
        'SUCCEEDED' => 'Die Stornogebühr wurde abgebucht.',
        'REQUIRES_ACTION' => 'Die Bank verlangt eine Bestätigung durch den Gast. Die Karte ist nicht abgelehnt – bitte den Gast kontaktieren; die Belastung bleibt offen.',
        'DECLINED' => 'Die Karte wurde abgelehnt. Bitte eine andere Zahlungsweise mit dem Gast klären.',
    ];

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly BookingStatusService $status,
    ) {}

    public function provider(): ?PaymentProvider
    {
        return $this->gateway->provider();
    }

    public function providerName(): ?string
    {
        return $this->provider()?->name();
    }

    /** paymentConfigured() der Quelle: alle drei Stripe-Werte gesetzt. */
    public function configured(): bool
    {
        return $this->gateway->configured();
    }

    public function providerAvailable(): bool
    {
        return $this->provider() !== null;
    }

    /** @return array{required: bool, available: bool} */
    public function requirement(int $ratePlanId): array
    {
        return [
            'required' => (bool) RatePlan::query()->whereKey($ratePlanId)->value('card_guarantee_required'),
            'available' => $this->providerAvailable(),
        ];
    }

    /**
     * Prueft die Hinterlegung beim Anbieter. Die Angabe des Browsers allein
     * genuegt nicht; die E-Mail beim ANBIETER muss zum Gast der Buchung passen.
     */
    public function verifyCardSetup(string $setupRef, string $email): array
    {
        $provider = $this->provider();

        if (! $provider) {
            throw new HttpError(503, 'Die Kartenhinterlegung ist derzeit nicht verfügbar.');
        }

        if ($setupRef === '') {
            throw new HttpError(400, 'Bitte hinterlegen Sie eine Kreditkarte.');
        }

        try {
            $card = $provider->confirmCardSetup($setupRef);
        } catch (PaymentError) {
            throw new HttpError(502, 'Die Karte konnte nicht geprüft werden. Bitte versuchen Sie es erneut.');
        } catch (\Throwable) {
            throw new HttpError(502, 'Die Kartenprüfung ist fehlgeschlagen.');
        }

        if (! $card) {
            throw new HttpError(400, 'Die Karte wurde nicht bestätigt. Bitte wiederholen Sie die Eingabe oder verwenden Sie eine andere Karte.');
        }

        $atProvider = mb_strtolower(trim((string) ($card['customerEmail'] ?? '')));
        $inBooking = mb_strtolower(trim($email));

        if ($atProvider === '') {
            throw new HttpError(409, 'Die hinterlegte Karte lässt sich dieser Buchung nicht zuordnen. Bitte hinterlegen Sie die Karte erneut.');
        }

        if ($atProvider !== $inBooking) {
            throw new HttpError(409, 'Die hinterlegte Karte gehört zu einer anderen E-Mail-Adresse. Bitte hinterlegen Sie die Karte mit den Daten dieser Buchung erneut.');
        }

        return $card;
    }

    /** Haengt die Zahlungsmethode schon an einer anderen wirksamen Buchung? */
    public static function cardIsReused(array $rows, array $blockingStatuses, ?int $allowBookingId = null): bool
    {
        foreach ($rows as $row) {
            if ($row['id'] !== $allowBookingId && in_array((string) $row['status'], $blockingStatuses, true)) {
                return true;
            }
        }

        return false;
    }

    public function assertCardNotReused(string $methodRef, array $blockingStatuses, HotelData $data, ?int $allowBookingId = null): void
    {
        if (self::cardIsReused($data->bookingsWithPaymentMethod($methodRef), $blockingStatuses, $allowBookingId)) {
            throw new HttpError(409, 'Diese Karte ist bereits für eine andere Buchung hinterlegt. Bitte verwenden Sie eine andere Karte.');
        }
    }

    /** chargeBasis(bookingId) der Quelle. */
    public function chargeBasisFor(int $bookingId): array
    {
        $booking = Booking::query()->find($bookingId);

        return $booking ? BookingStatusService::chargeBasis($booking) : ['ok' => false, 'grund' => 'Buchung nicht gefunden.'];
    }

    /** chargeDecision(bookingId, {noShow}) der Quelle. */
    public function chargeDecisionFor(int $bookingId, bool $noShow = false): array
    {
        $booking = Booking::query()->with('hotel')->find($bookingId) ?? throw new HttpError(404, 'Buchung nicht gefunden.');

        return $this->status->chargeDecision($booking, $noShow);
    }

    /**
     * Belastet die hinterlegte Karte mit der Stornogebuehr. Der Betrag kommt
     * ausschliesslich aus chargeDecision; confirmedAmount muss ihm entsprechen.
     */
    public function chargeCancellation(int $bookingId, bool $noShow, ?string $confirmedAmount): array
    {
        $provider = $this->provider();

        if (! $provider) {
            throw new HttpError(503, 'Es ist kein Zahlungsanbieter eingerichtet.');
        }

        $basis = $this->chargeBasisFor($bookingId);
        if (! $basis['ok']) {
            throw new HttpError(409, $basis['grund']);
        }

        $booking = Booking::query()->find($bookingId) ?? throw new HttpError(404, 'Buchung nicht gefunden.');

        if ($booking->payment_charged_at !== null) {
            throw new HttpError(409, 'Diese Buchung wurde bereits belastet.');
        }
        if (! $booking->payment_customer_ref || ! $booking->payment_method_ref) {
            throw new HttpError(409, 'Für diese Buchung ist keine Karte hinterlegt.');
        }

        $decision = $this->chargeDecisionFor($bookingId, $noShow);
        if (! $decision['allowed']) {
            throw new HttpError(409, 'Eine Belastung ist nicht zulässig: '.$decision['reason']);
        }

        if ($confirmedAmount !== null && Money::toCents($confirmedAmount) !== Money::toCents($decision['amount'])) {
            throw new HttpError(409, 'Der zu belastende Betrag hat sich geändert, seit er Ihnen angezeigt wurde. Es wurde nichts belastet.',
                ['amountChanged' => true, 'confirmed' => $confirmedAmount, 'actual' => $decision['amount']]);
        }

        // Der Schluessel zaehlt die protokollierten VERSUCHE mit: derselbe
        // Versuch -> keine zweite Belastung; ein neuer Anlauf nach einem
        // Fehlschlag -> neuer Schluessel.
        $attempts = PaymentEvent::query()->where('booking_id', $bookingId)->where('event_type', 'charge.attempt')->count();

        try {
            $result = $provider->chargeStoredCard([
                'card' => ['customerRef' => $booking->payment_customer_ref, 'methodRef' => $booking->payment_method_ref],
                'amountInCents' => Money::toCents($decision['amount']),
                'currency' => $booking->currency,
                'description' => "Stornogebühr Buchung {$booking->booking_number}",
                'idempotencyKey' => "cancel-{$booking->booking_number}-{$attempts}",
            ]);
        } catch (PaymentError $e) {
            // Wie in der Quelle: Ohne Aussage des Anbieters wird nichts angenommen (handle() -> 500).
            throw $e;
        }

        $now = HotelAdmin::now();
        Booking::query()->whereKey($bookingId)->toBase()->update([
            'payment_status' => self::CHARGE_STATUS[$result['outcome']],
            'payment_charged_at' => $result['succeeded'] ? $now : null,
            'cancellation_fee' => $result['succeeded'] ? $decision['amount'] : null,
            'updated_at' => $now,
        ]);

        $this->logAttempt($bookingId, $provider->name(), $result);

        return $result + ['amount' => $decision['amount'], 'reason' => $decision['reason'], 'nextStep' => self::NEXT_STEP[$result['outcome']]];
    }

    private function logAttempt(int $bookingId, string $provider, array $result): void
    {
        try {
            PaymentEvent::query()->create([
                'provider' => $provider,
                'event_id' => $result['chargeRef'],
                'event_type' => 'charge.attempt',
                'booking_id' => $bookingId,
                'result' => "{$result['outcome']} ({$result['status']}".($result['code'] ? ", {$result['code']}" : '').')',
            ]);
        } catch (\Throwable) {
            // Derselbe Versuch ist schon vermerkt (provider, event_id eindeutig).
        }
    }

    /** Hebt die Hinterlegung auf, etwa nach fristgerechter Stornierung. */
    public function releaseGuarantee(int $bookingId): bool
    {
        $booking = Booking::query()->find($bookingId, ['id', 'payment_customer_ref', 'payment_method_ref']);

        if (! $booking?->payment_customer_ref || ! $booking->payment_method_ref) {
            return false;
        }

        $provider = $this->provider();
        if ($provider) {
            try {
                $provider->releaseStoredCard(['customerRef' => $booking->payment_customer_ref, 'methodRef' => $booking->payment_method_ref]);
            } catch (\Throwable) {
                // Die Freigabe beim Anbieter darf die Stornierung nicht blockieren.
            }
        }

        Booking::query()->whereKey($bookingId)->toBase()->update(['payment_status' => 'CANCELLED', 'updated_at' => HotelAdmin::now()]);

        return true;
    }
}
