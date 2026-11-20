<?php

namespace App\Domain\Hotel;

use App\Domain\Support\Money;

/**
 * Naechtigungsabgabe (Ortstaxe) der Steiermark - uebertragen aus
 * lib/hotel/city-tax.ts, Regeln unveraendert:
 *
 *   - je Person und Nacht, Satz haengt am Datum der Nacht
 *       bis 31.12.2026  2,50 EUR
 *       ab  01.01.2027  2,80 EUR
 *   - es zahlen nur Erwachsene (Kinder befreit, Entscheidung des Betriebs)
 *   - eigene Position, nie rabattiert, genau einmal aufgeschlagen
 */
final class CityTax
{
    public const SERVICE_CODE = 'CITY_TAX';

    public const LABEL = 'Nächtigungsabgabe';

    /** Aufsteigend nach Gueltigkeitsbeginn. */
    public const RATES = [
        ['from' => '0000-01-01', 'amount' => '2.50'],
        ['from' => '2027-01-01', 'amount' => '2.80'],
    ];

    public static function rateForNight(string $date): string
    {
        $rate = self::RATES[0]['amount'];

        foreach (self::RATES as $entry) {
            if (strcmp($date, $entry['from']) >= 0) {
                $rate = $entry['amount'];
            }
        }

        return $rate;
    }

    /** @param array{adults: int|float, children: int|float} $input */
    public static function taxablePersons(array $input): int|float
    {
        return max(0, $input['adults']);
    }

    /**
     * @param  list<string>  $nights  Uebernachtungen YYYY-MM-DD (ohne Abreisetag)
     * @return array{persons: int, nights: int, bands: list<array{rate: string, nights: int, from: string, to: string, amount: string}>, total: string, mixed: bool}
     */
    public static function calculate(array $nights, int|float $persons): array
    {
        $persons = max(0, (int) $persons); // Math.trunc
        $sorted = $nights;
        sort($sorted, SORT_STRING);

        if ($persons === 0 || $sorted === []) {
            return ['persons' => $persons, 'nights' => count($sorted), 'bands' => [], 'total' => '0.00', 'mixed' => false];
        }

        $bands = [];

        foreach ($sorted as $night) {
            $rate = self::rateForNight($night);
            $last = array_key_last($bands);

            // Aufeinanderfolgende Naechte mit gleichem Satz zusammenfassen.
            if ($last !== null && $bands[$last]['rate'] === $rate) {
                $bands[$last]['nights']++;
                $bands[$last]['to'] = $night;
                $bands[$last]['amount'] = Money::fromCents(Money::toCents($rate) * $persons * $bands[$last]['nights']);

                continue;
            }

            $bands[] = [
                'rate' => $rate,
                'nights' => 1,
                'from' => $night,
                'to' => $night,
                'amount' => Money::fromCents(Money::toCents($rate) * $persons),
            ];
        }

        $total = array_sum(array_map(fn ($b) => Money::toCents($b['amount']), $bands));

        return [
            'persons' => $persons,
            'nights' => count($sorted),
            'bands' => $bands,
            'total' => Money::fromCents($total),
            'mixed' => count(array_unique(array_column($bands, 'rate'))) > 1,
        ];
    }
}
