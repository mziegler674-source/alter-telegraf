<?php

namespace App\Domain\Hotel;

use App\Domain\Support\Money;

/**
 * Welcher Preis gilt in welcher Nacht? - uebertragen aus
 * lib/hotel/rate-calendar.ts.
 *
 * VORRANGREGEL (unveraendert):
 *   1. Tagespreis fuer (Zimmerart, Belegung, genau diese Nacht) gilt immer.
 *   2. Sonst der Grundpreis fuer (Zimmerart, Belegung).
 *   3. Fehlt beides fuer auch nur eine Nacht, wird die Kategorie NICHT
 *      angeboten - es wird nichts geschaetzt.
 *
 * Die Funktionen zum Aendern von Preisen (planPriceChange) folgen mit dem
 * Preiskalender der Verwaltung (Etappe 6).
 */
final class RateCalendar
{
    public const SOURCE_BASE = 'BASE';

    public const SOURCE_DATE = 'DATE';

    /**
     * @param  list<string>  $nights
     * @param  list<array{roomTypeId: int, occupancy: int, date: ?string, amount: string}>  $rows
     * @return list<array{date: string, amount: string, source: string}>|null
     */
    public static function resolveNightPrices(array $nights, array $rows, int $roomTypeId, int $occupancy): ?array
    {
        if ($nights === []) {
            return null;
        }

        // Zuordnung wie indexPrices: spaetere Zeile ueberschreibt fruehere.
        $index = [];
        foreach ($rows as $row) {
            if ($row['roomTypeId'] !== $roomTypeId) {
                continue;
            }
            $index[$row['occupancy'].'|'.($row['date'] ?? 'BASE')] = $row['amount'];
        }

        $base = $index[$occupancy.'|BASE'] ?? null;
        $result = [];

        foreach ($nights as $night) {
            $dated = $index[$occupancy.'|'.$night] ?? null;

            if ($dated !== null) {
                $result[] = ['date' => $night, 'amount' => $dated, 'source' => self::SOURCE_DATE];

                continue;
            }

            if ($base === null) {
                return null;
            }

            $result[] = ['date' => $night, 'amount' => $base, 'source' => self::SOURCE_BASE];
        }

        return $result;
    }

    /** @param list<array{amount: string}> $nights */
    public static function nightsTotalCents(array $nights): int
    {
        return array_sum(array_map(fn ($n) => Money::toCents($n['amount']), $nights));
    }

    /**
     * @param  list<array{date: string, amount: string, source: string}>  $nights
     * @return array{min: string, max: string, varies: bool, hasIndividual: bool}
     */
    public static function priceSpan(array $nights): array
    {
        if ($nights === []) {
            return ['min' => '0.00', 'max' => '0.00', 'varies' => false, 'hasIndividual' => false];
        }

        $min = $max = $nights[0];

        foreach ($nights as $night) {
            if (Money::toCents($night['amount']) < Money::toCents($min['amount'])) {
                $min = $night;
            }
            if (Money::toCents($night['amount']) > Money::toCents($max['amount'])) {
                $max = $night;
            }
        }

        return [
            'min' => $min['amount'],
            'max' => $max['amount'],
            'varies' => Money::toCents($min['amount']) !== Money::toCents($max['amount']),
            'hasIndividual' => in_array(self::SOURCE_DATE, array_column($nights, 'source'), true),
        ];
    }
}
