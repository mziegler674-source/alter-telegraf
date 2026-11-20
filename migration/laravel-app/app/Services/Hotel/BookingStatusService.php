<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\Consent;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Money;
use App\Events\Hotel\BookingStatusChanged;
use App\Exceptions\HttpError;
use App\Models\Booking;
use App\Models\BookingRoomNight;

/**
 * Statusaenderungen und Stornogebuehr - uebertragen aus
 * app/api/admin/hotel/buchungen/route.ts (PATCH confirm/cancel/markNoShow)
 * und lib/hotel/payment/guarantee.ts (chargeDecision, firstNightAmountOf,
 * evaluateChargeBasis).
 *
 * WIE IN DER QUELLE:
 *   - Stornieren und "Nichtanreise vermerken" setzen nur den Status.
 *     Eine Gebuehr wird dabei NICHT belastet und nicht gespeichert.
 *   - Die Gebuehr ergibt sich ausschliesslich aus dem bei der Buchung
 *     eingefrorenen Schnappschuss - eine spaetere Aenderung der
 *     Hotelrichtlinie beruehrt bestehende Buchungen nicht.
 *   - Die Belastung der Karte ist ein zweiter, ausdruecklicher Schritt
 *     (Etappe 5) und nur mit nachgewiesener Vertragsgrundlage moeglich.
 */
class BookingStatusService
{
    public function confirm(Booking $booking): void
    {
        if ($booking->status->value !== 'PENDING') {
            throw new HttpError(409, 'Nur offene Buchungen können bestätigt werden.');
        }

        $this->transition($booking, 'CONFIRMED');
    }

    public function cancel(Booking $booking): void
    {
        if ($booking->status->value === 'CANCELLED') {
            throw new HttpError(409, 'Die Buchung ist bereits storniert.');
        }

        $this->transition($booking, 'CANCELLED', ['cancelled_at' => now()]);
    }

    /** Nichtanreise vermerken - eine Feststellung, KEINE Belastung. */
    public function markNoShow(Booking $booking): void
    {
        if ($booking->status->value === 'NO_SHOW') {
            throw new HttpError(409, 'Die Buchung ist bereits als Nichtanreise vermerkt.');
        }

        if (! in_array($booking->status->value, ['PENDING', 'CONFIRMED'], true)) {
            throw new HttpError(409, 'Nur offene oder bestätigte Buchungen können als Nichtanreise vermerkt werden.');
        }

        $this->transition($booking, 'NO_SHOW');
    }

    private function transition(Booking $booking, string $to, array $extra = []): void
    {
        $from = $booking->status->value;
        $booking->forceFill(['status' => $to, ...$extra])->save();

        event(new BookingStatusChanged($booking->id, $from, $to));
    }

    /**
     * Preis der ersten Nacht aus den eingefrorenen Nachtpreisen (frueheste
     * Nacht ueber alle Zimmer, bei gleichem Datum summiert). Null, wenn keine
     * gespeichert sind - dann darf nicht auf dieser Grundlage abgerechnet
     * werden.
     */
    public function firstNightAmountOf(int $bookingId): ?string
    {
        $nights = BookingRoomNight::query()
            ->join('booking_rooms', 'booking_rooms.id', '=', 'booking_room_nights.booking_room_id')
            ->where('booking_rooms.booking_id', $bookingId)
            ->orderBy('booking_room_nights.id')
            ->get(['booking_room_nights.date', 'booking_room_nights.amount']);

        $earliest = null;

        foreach ($nights as $night) {
            $date = $night->date->format('Y-m-d');

            if ($earliest === null || strcmp($date, $earliest['date']) < 0) {
                $earliest = ['date' => $date, 'amount' => $night->amount];
            } elseif ($date === $earliest['date']) {
                $earliest['amount'] = Money::fromCents(Money::toCents($earliest['amount']) + Money::toCents($night->amount));
            }
        }

        return $earliest['amount'] ?? null;
    }

    /**
     * Was bei dieser Buchung am Stichtag belastet werden duerfte.
     *
     * @return array{allowed: bool, amount: string, reason: string}
     */
    public function chargeDecision(Booking $booking, bool $noShow = false, ?string $on = null): array
    {
        $snapshot = Cancellation::readSnapshot($booking->cancellation_policy_snapshot);

        if ($snapshot === null) {
            return ['allowed' => false, 'amount' => '0.00', 'reason' => 'Für diese Buchung sind keine Stornobedingungen gespeichert.'];
        }

        $day = $on ?? CalendarDate::today($booking->hotel->timezone);
        $checkIn = $booking->check_in->format('Y-m-d');

        $rule = $noShow ? null : Cancellation::applicableRule($snapshot['rules'], CalendarDate::daysBetween($day, $checkIn));
        $firstNight = ($rule['basis'] ?? null) === 'FIRST_NIGHT' ? $this->firstNightAmountOf($booking->id) : null;

        if (($rule['basis'] ?? null) === 'FIRST_NIGHT' && $firstNight === null) {
            return ['allowed' => false, 'amount' => '0.00', 'reason' => 'Für diese Buchung sind keine Nachtpreise gespeichert; die erste Nacht lässt sich nicht abrechnen.'];
        }

        $result = Cancellation::calculateFee([
            'policy' => $snapshot,
            'totalAmount' => $booking->total_amount,
            'firstNightAmount' => $firstNight ?? '0.00',
            'checkIn' => $checkIn,
            'cancelledOn' => $day,
            'noShow' => $noShow,
        ]);

        return [
            'allowed' => ! $result['free'] && Money::toCents($result['amount']) > 0,
            'amount' => $result['amount'],
            'reason' => $result['reason'],
        ];
    }

    /**
     * Vertragsgrundlage fuer eine Belastung (evaluateChargeBasis der Quelle):
     * Schnappschuss, Zustimmungsnachweis, hinterlegte Karte, noch nicht
     * belastet, kein laufender Vorgang.
     */
    public static function chargeBasis(Booking $booking): array
    {
        $snapshot = Cancellation::readSnapshot($booking->cancellation_policy_snapshot);

        if ($snapshot === null) {
            return ['ok' => false, 'grund' => 'Für diese Buchung sind keine Stornobedingungen eingefroren. Ohne sie steht nicht fest, was vereinbart war.'];
        }

        $consent = Consent::readRecord($snapshot['consent'] ?? null);

        if ($consent === null) {
            return ['ok' => false, 'grund' => 'Für diese Buchung ist keine Zustimmung des Gastes zu den Stornobedingungen nachgewiesen.'];
        }
        if (! $booking->payment_customer_ref || ! $booking->payment_method_ref) {
            return ['ok' => false, 'grund' => 'Für diese Buchung ist keine Karte hinterlegt.'];
        }
        if ($booking->payment_charged_at !== null) {
            return ['ok' => false, 'grund' => 'Diese Buchung wurde bereits belastet.'];
        }
        if ($booking->payment_status->value === 'PENDING') {
            return ['ok' => false, 'grund' => 'Für diese Buchung läuft bereits eine Belastung, die auf die Bestätigung des Gastes wartet. Bitte zuerst klären, ob sie durchgeht.'];
        }

        return ['ok' => true, 'policyName' => $snapshot['name'], 'consentAt' => $consent['at'], 'displayConfirmed' => $consent['cancellation']['displayConfirmed']];
    }
}
