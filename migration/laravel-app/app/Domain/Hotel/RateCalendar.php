<?php

namespace App\Domain\Hotel;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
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

    // ------------------------------------------------------------------
    // Preiskalender der Verwaltung: indexPrices, planPriceChange,
    // summarisePlan. Berechnen nur, schreiben nichts (Vorschau vor dem
    // Speichern).
    // ------------------------------------------------------------------

    public const MODES = ['SET', 'PERCENT', 'DELTA', 'RESET'];

    /**
     * indexPrices: Zuordnung "Belegung|Datum" bzw. "Belegung|BASE" -> Betrag
     * fuer eine Zimmerart; spaetere Zeilen ueberschreiben fruehere (Map.set).
     *
     * @return array<string, string>
     */
    public static function index(array $rows, int $roomTypeId): array
    {
        $map = [];
        foreach ($rows as $row) {
            if ($row['roomTypeId'] !== $roomTypeId) {
                continue;
            }
            $map[$row['occupancy'].'|'.($row['date'] ?? 'BASE')] = $row['amount'];
        }

        return $map;
    }

    public static function dated(array $index, int $occupancy, string $date): ?string
    {
        return $index["{$occupancy}|{$date}"] ?? null;
    }

    public static function base(array $index, int $occupancy): ?string
    {
        return $index["{$occupancy}|BASE"] ?? null;
    }

    /** Cent als Dezimaltext mit zwei Stellen, nie negativ. */
    public static function centsToText(int|float $cents): string
    {
        $safe = max(0, Js::round($cents));

        return intdiv($safe, 100).'.'.str_pad((string) ($safe % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * planPriceChange: Aenderung je betroffenem Tag in [from, to], nur
     * gewaehlte Wochentage (leer = alle).
     *
     * @param  array{mode: string, value: int|float, from: string, to: string, weekdays: list<int>, occupancy: int, roomTypeId: int, rows: list<array>}  $input
     * @return list<array{date: string, before: ?string, beforeSource: ?string, after: ?string, effective: ?string, changes: bool, problem: ?string}>
     */
    public static function planPriceChange(array $input): array
    {
        $datum = '/^\d{4}-\d{2}-\d{2}$/';
        if (! preg_match($datum, $input['from']) || ! preg_match($datum, $input['to'])) {
            throw new \InvalidArgumentException('Ungültiger Zeitraum.');
        }
        if (strcmp($input['to'], $input['from']) < 0) {
            throw new \InvalidArgumentException('Das Ende des Zeitraums liegt vor dem Beginn.');
        }

        $index = self::index($input['rows'], $input['roomTypeId']);
        $grund = self::base($index, $input['occupancy']);
        $value = $input['value'];
        $runden = fn (int|float $c) => max(0, Js::round($c));

        $plan = [];
        $current = $input['from'];

        for ($i = 0; strcmp($current, $input['to']) <= 0 && $i < 400; $i++) {
            $tag = $current;
            $current = CalendarDate::next($current);

            if ($input['weekdays'] !== [] && ! in_array(CalendarDate::weekday($tag), $input['weekdays'], true)) {
                continue;
            }

            $tagespreis = self::dated($index, $input['occupancy'], $tag);
            $bisher = $tagespreis ?? $grund;
            $quelle = $tagespreis !== null && $tagespreis !== '' ? self::SOURCE_DATE : ($grund !== null && $grund !== '' ? self::SOURCE_BASE : null);

            if ($input['mode'] === 'RESET') {
                $plan[] = [
                    'date' => $tag, 'before' => $bisher, 'beforeSource' => $quelle, 'after' => null, 'effective' => $grund,
                    'changes' => $tagespreis !== null,
                    'problem' => $grund === null ? 'Ohne Grundpreis bliebe dieser Tag unbepreist.' : null,
                ];

                continue;
            }

            if ($input['mode'] === 'SET') {
                $neu = $runden(Js::round($value * 100));
                $plan[] = [
                    'date' => $tag, 'before' => $bisher, 'beforeSource' => $quelle,
                    'after' => self::centsToText($neu), 'effective' => self::centsToText($neu),
                    'changes' => $bisher === null || Money::toCents($bisher) !== $neu,
                    'problem' => $value < 0 ? 'Ein negativer Preis ist nicht möglich.' : null,
                ];

                continue;
            }

            if ($bisher === null) {
                $plan[] = [
                    'date' => $tag, 'before' => null, 'beforeSource' => null, 'after' => null, 'effective' => null, 'changes' => false,
                    'problem' => 'Für diesen Tag ist kein Preis hinterlegt, auf den sich die Änderung beziehen könnte.',
                ];

                continue;
            }

            $basis = Money::toCents($bisher);
            $neu = $input['mode'] === 'PERCENT'
                ? $runden($basis + Js::round(($basis * $value) / 100))
                : $runden($basis + Js::round($value * 100));

            $plan[] = [
                'date' => $tag, 'before' => $bisher, 'beforeSource' => $quelle,
                'after' => self::centsToText($neu), 'effective' => self::centsToText($neu),
                'changes' => $neu !== $basis, 'problem' => null,
            ];
        }

        return $plan;
    }

    /** @return array{days: int, changedDays: int, problems: list<string>, min: ?string, max: ?string} */
    public static function summarisePlan(array $plan): array
    {
        $changed = array_values(array_filter($plan, fn ($z) => $z['changes']));
        $values = array_map(fn ($z) => Money::toCents($z['effective']), array_values(array_filter($changed, fn ($z) => $z['effective'] !== null)));
        $problems = [];
        foreach ($plan as $z) {
            if (Js::truthy($z['problem']) && ! in_array($z['problem'], $problems, true)) {
                $problems[] = $z['problem'];
            }
        }

        return [
            'days' => count($plan),
            'changedDays' => count($changed),
            'problems' => $problems,
            'min' => $values !== [] ? self::centsToText(min($values)) : null,
            'max' => $values !== [] ? self::centsToText(max($values)) : null,
        ];
    }
}
