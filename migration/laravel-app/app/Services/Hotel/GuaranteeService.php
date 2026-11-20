<?php

namespace App\Services\Hotel;

use App\Exceptions\HttpError;
use App\Models\RatePlan;
use RuntimeException;

/**
 * Kreditkartengarantie - Teil aus lib/hotel/payment/guarantee.ts, der fuer
 * die Buchungsstrecke noetig ist.
 *
 * REGELN der Quelle:
 *   - Ob eine Karte verlangt wird, entscheidet der Rate Plan
 *     (card_guarantee_required) - nie der Browser.
 *   - Die Karte wird VOR dem Anlegen der Buchung beim Anbieter geprueft.
 *     Schlaegt das fehl, entsteht keine Buchung.
 *   - Eine Kartenhinterlegung ist KEINE Zahlung.
 *
 * STAND ETAPPE 2: Die Stripe-Anbindung (SetupIntent, Pruefung beim
 * Anbieter) folgt in Etappe 5. Bis dahin gilt die sichere Richtung: Verlangt
 * ein Rate Plan eine Karte, entsteht KEINE Buchung (503) - es wird nie eine
 * Buchung ohne geprueften Kartennachweis angelegt.
 */
class GuaranteeService
{
    public function providerName(): ?string
    {
        return $this->providerAvailable() ? 'stripe' : null;
    }

    /** Wie paymentConfigured()/getPaymentProvider() der Quelle. */
    public function providerAvailable(): bool
    {
        $cfg = config('services.stripe');

        if (! ($cfg['secret'] ?? null) || ! ($cfg['publishable'] ?? null) || ! ($cfg['webhook_secret'] ?? null)) {
            return false;
        }

        if (str_starts_with((string) $cfg['secret'], 'sk_live_') && ! ($cfg['allow_live'] ?? false)) {
            throw new RuntimeException('Es ist ein Stripe-Live-Schlüssel hinterlegt. Für den Testbetrieb bitte einen sk_test_-Schlüssel verwenden.');
        }

        return true;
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
     * Prueft die Hinterlegung beim Anbieter und liefert die Kartenangaben
     * (customerRef, methodRef, cardBrand, cardLast4).
     */
    public function verifyCardSetup(string $setupRef, string $email): array
    {
        if (! $this->providerAvailable()) {
            throw new HttpError(503, 'Die Kartenhinterlegung ist derzeit nicht verfügbar.');
        }

        // Etappe 5: Pruefung beim Anbieter. Bis dahin keine Buchung.
        throw new HttpError(503, 'Die Kartenhinterlegung ist derzeit nicht verfügbar.');
    }

    /**
     * Haengt die Zahlungsmethode schon an einer anderen wirksamen Buchung?
     * Rein, wie cardIsReused der Quelle.
     */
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
}
