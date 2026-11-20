<?php

namespace App\Domain\Hotel;

use App\Domain\Support\Money;
use InvalidArgumentException;

/**
 * Preisberechnung eines Aufenthalts - uebertragen aus lib/hotel/pricing.ts.
 *
 * Reihenfolge, eindeutig und unveraendert:
 *   1. Zimmerpreis = Summe der Naechte (bzw. gleichbleibender Preis x Naechte)
 *   2. abzueglich Rabatt, immer nur auf den Zimmerpreis, hoechstens bis 0
 *   3. zuzueglich Fruehstueck, nie rabattiert
 *   4. zuzueglich Naechtigungsabgabe, nie rabattiert, genau einmal
 *
 * Gerechnet in ganzen Cent (Ganzzahl).
 */
final class Pricing
{
    public const BREAKFAST_SERVICE_CODE = 'BREAKFAST';

    public const LONG_STAY_CODE_PREFIX = 'LONGSTAY_';

    public const DEFAULT_BREAKFAST_PRICE = '15.00';

    /**
     * @param array{
     *   nights: int,
     *   pricePerNight?: string|null,
     *   nightPrices?: list<array{amount: string}>|null,
     *   breakfastPersons: int,
     *   breakfastPricePerPersonNight: string,
     *   discount?: array{percent: int|float, cents: int, name: ?string}|null,
     *   cityTaxTotal?: string|null,
     * } $input
     * @return array{nights: int, roomsTotal: string, discountPercent: int|float, discountTotal: string, discountName: ?string, breakfastTotal: string, cityTaxTotal: string, total: string}
     */
    public static function calculateStay(array $input): array
    {
        if ($input['nights'] < 1) {
            throw new InvalidArgumentException('Der Aufenthalt muss mindestens eine Nacht umfassen.');
        }

        $nightPrices = $input['nightPrices'] ?? null;

        if (is_array($nightPrices) && $nightPrices !== []) {
            $roomsCents = array_sum(array_map(fn ($n) => Money::toCents($n['amount']), $nightPrices));
        } elseif (array_key_exists('pricePerNight', $input) && $input['pricePerNight'] !== null) {
            $roomsCents = Money::toCents($input['pricePerNight']) * $input['nights'];
        } else {
            throw new InvalidArgumentException('Für den Aufenthalt liegt kein Zimmerpreis vor.');
        }

        $discount = $input['discount'] ?? null;

        // Mehr als den Zimmerpreis kann kein Rabatt ausmachen.
        $discountCents = max(0, min($discount['cents'] ?? 0, $roomsCents));

        $breakfastCents = $input['breakfastPersons'] > 0
            ? Money::toCents($input['breakfastPricePerPersonNight']) * $input['breakfastPersons'] * $input['nights']
            : 0;

        $cityTax = $input['cityTaxTotal'] ?? null;
        $cityTaxCents = ($cityTax !== null && $cityTax !== '') ? Money::toCents($cityTax) : 0;

        return [
            'nights' => $input['nights'],
            'roomsTotal' => Money::fromCents($roomsCents),
            'discountPercent' => $discountCents > 0 ? ($discount['percent'] ?? 0) : 0,
            'discountTotal' => Money::fromCents($discountCents),
            'discountName' => $discountCents > 0 ? ($discount['name'] ?? null) : null,
            'breakfastTotal' => Money::fromCents($breakfastCents),
            'cityTaxTotal' => Money::fromCents($cityTaxCents),
            'total' => Money::fromCents($roomsCents - $discountCents + $breakfastCents + $cityTaxCents),
        ];
    }

    /**
     * Es gilt die hoechste Stufe, deren Mindestaufenthalt erreicht ist.
     *
     * @param  list<array{minNights: int, percent: int|float}>  $tiers
     */
    public static function pickDiscountPercent(int $nights, array $tiers): int|float
    {
        $best = 0;

        foreach ($tiers as $tier) {
            if ($nights >= $tier['minNights']) {
                $best = max($best, $tier['percent']);
            }
        }

        return $best;
    }
}
