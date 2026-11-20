<?php

namespace App\Domain\Hotel;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;

/**
 * Stornierungsbedingungen - uebertragen aus lib/hotel/cancellation.ts.
 * Fristen und Saetze sind Daten (vom Betrieb gepflegt), hier steht nur,
 * wie daraus Gebuehr und Text entstehen.
 *
 * REGELN (unveraendert):
 *   - Eine Regel greift, wenn bis zur Anreise WENIGER als
 *     appliesFromDaysBefore Tage verbleiben. Greifen mehrere, gilt die mit
 *     dem kleinsten Wert. Greift keine: kostenlos.
 *   - Kostenlos storniert werden kann bis zur GROESSTEN Frist.
 *   - Nichtanreise: noShowFeePercent des Gesamtbetrags.
 *   - FIRST_NIGHT ohne Prozentsatz: voller Preis der ersten Nacht.
 *
 * Eine Richtlinie (PolicyLike) ist ein Array:
 *   code, name, description, noShowFeePercent, rules[appliesFromDaysBefore, basis, feePercent, feeAmount]
 *
 * Abweichung: Prozentbetraege exakt (Money::percentOfCents). Siehe FORTSCHRITT.md.
 */
final class Cancellation
{
    public const BASES = ['PERCENT_OF_TOTAL', 'FIRST_NIGHT', 'FIXED_AMOUNT'];

    public const BASIS_LABELS = [
        'PERCENT_OF_TOTAL' => 'Prozent vom Gesamtbetrag',
        'FIRST_NIGHT' => 'Preis der ersten Nacht',
        'FIXED_AMOUNT' => 'fester Betrag',
    ];

    public static function daysBetween(string $from, string $to): int
    {
        return CalendarDate::daysBetween($from, $to);
    }

    public static function applicableRule(array $rules, int $daysBeforeArrival): ?array
    {
        $best = null;

        foreach ($rules as $rule) {
            if ($daysBeforeArrival < $rule['appliesFromDaysBefore']
                && ($best === null || $rule['appliesFromDaysBefore'] < $best['appliesFromDaysBefore'])) {
                $best = $rule;
            }
        }

        return $best;
    }

    public static function freeUntilDaysBefore(array $rules): ?int
    {
        if ($rules === []) {
            return null;
        }

        return max(array_column($rules, 'appliesFromDaysBefore'));
    }

    private static function percentAmount(string $amount, int|float $percent): string
    {
        return Money::fromCents(Money::percentOfCents(Money::toCents($amount), $percent));
    }

    /**
     * @param array{policy: array, totalAmount: string, firstNightAmount: string, checkIn: string, cancelledOn: string, noShow?: bool} $in
     * @return array{daysBeforeArrival: int, free: bool, percent: int|float|null, basis: ?string, amount: string, reason: string}
     */
    public static function calculateFee(array $in): array
    {
        $days = self::daysBetween($in['cancelledOn'], $in['checkIn']);
        $policy = $in['policy'];

        if (! empty($in['noShow'])) {
            $percent = Js::decimalToNumber($policy['noShowFeePercent'] ?? '0');

            return [
                'daysBeforeArrival' => $days,
                'free' => $percent == 0,
                'percent' => $percent,
                'basis' => 'PERCENT_OF_TOTAL',
                'amount' => self::percentAmount($in['totalAmount'], $percent),
                'reason' => $percent == 0
                    ? 'Für Nichtanreise ist keine Gebühr hinterlegt.'
                    : 'Nichtanreise: '.Js::numberToString($percent).' % des Gesamtbetrags.',
            ];
        }

        $rule = self::applicableRule($policy['rules'], $days);

        if ($rule === null) {
            return [
                'daysBeforeArrival' => $days,
                'free' => true,
                'percent' => 0,
                'basis' => null,
                'amount' => '0.00',
                'reason' => 'Kostenlose Stornierung: Die Frist ist noch nicht abgelaufen.',
            ];
        }

        if ($rule['basis'] === 'FIXED_AMOUNT') {
            $amount = $rule['feeAmount'] ?? '0.00';

            return [
                'daysBeforeArrival' => $days,
                'free' => Money::toCents($amount) === 0,
                'percent' => null,
                'basis' => $rule['basis'],
                'amount' => $amount,
                'reason' => "Weniger als {$rule['appliesFromDaysBefore']} Tage vor Anreise: fester Betrag.",
            ];
        }

        $percent = Js::decimalToNumber($rule['feePercent'] ?? '0');
        $base = $rule['basis'] === 'FIRST_NIGHT' ? $in['firstNightAmount'] : $in['totalAmount'];
        $amount = $rule['basis'] === 'FIRST_NIGHT' && $percent == 0 ? $base : self::percentAmount($base, $percent);

        return [
            'daysBeforeArrival' => $days,
            'free' => Money::toCents($amount) === 0,
            'percent' => $percent,
            'basis' => $rule['basis'],
            'amount' => $amount,
            'reason' => $rule['basis'] === 'FIRST_NIGHT'
                ? "Weniger als {$rule['appliesFromDaysBefore']} Tage vor Anreise: Preis der ersten Nacht."
                : "Weniger als {$rule['appliesFromDaysBefore']} Tage vor Anreise: ".Js::numberToString($percent).' % des Gesamtbetrags.',
        ];
    }

    private static function days(int $n): string
    {
        return $n.' '.($n === 1 ? 'Tag' : 'Tage');
    }

    /** Text fuer den Gast, ausschliesslich aus den gepflegten Werten. @return list<string> */
    public static function describe(array $policy): array
    {
        $lines = [];
        $sorted = $policy['rules'];
        usort($sorted, fn ($a, $b) => $b['appliesFromDaysBefore'] <=> $a['appliesFromDaysBefore']);

        $free = self::freeUntilDaysBefore($policy['rules']);

        $lines[] = $free === null
            ? 'Diese Buchung können Sie jederzeit kostenfrei stornieren.'
            : 'Kostenlose Stornierung bis '.self::days($free).' vor Anreise.';

        foreach ($sorted as $rule) {
            $from = 'Ab weniger als '.self::days($rule['appliesFromDaysBefore']).' vor Anreise';

            $lines[] = match ($rule['basis']) {
                'FIXED_AMOUNT' => "{$from} berechnen wir ".Money::format($rule['feeAmount'] ?? '0').'.',
                'FIRST_NIGHT' => "{$from} berechnen wir den Preis der ersten Nacht.",
                default => "{$from} berechnen wir ".Js::numberToString(Js::decimalToNumber($rule['feePercent'] ?? '0')).' % des Buchungsbetrags.',
            };
        }

        $noShow = Js::decimalToNumber($policy['noShowFeePercent'] ?? '0');
        if ($noShow > 0) {
            $lines[] = 'Bei Nichtanreise berechnen wir '.Js::numberToString($noShow).' % des Buchungsbetrags.';
        }

        return $lines;
    }

    /** Letzter Tag, an dem kostenlos storniert werden kann; null = jederzeit. */
    public static function freeUntilDate(array $rules, string $checkIn): ?string
    {
        $free = self::freeUntilDaysBefore($rules);

        return $free === null ? null : CalendarDate::addDays($checkIn, -$free);
    }

    /** @return array{freeUntilDate: ?string, feeAmount: ?string, feeReason: ?string, noShowAmount: ?string} */
    public static function preview(array $policy, string $totalAmount, ?string $firstNightAmount, string $checkIn): array
    {
        $free = self::freeUntilDate($policy['rules'], $checkIn);
        $chargeable = $free === null ? null : CalendarDate::next($free);

        $fee = $chargeable === null ? null : self::calculateFee([
            'policy' => $policy,
            'totalAmount' => $totalAmount,
            'firstNightAmount' => $firstNightAmount ?? '0.00',
            'checkIn' => $checkIn,
            'cancelledOn' => $chargeable,
        ]);

        $needsNight = ($fee['basis'] ?? null) === 'FIRST_NIGHT' && $firstNightAmount === null;
        $noShow = Js::decimalToNumber($policy['noShowFeePercent'] ?? '0');

        return [
            'freeUntilDate' => $free,
            'feeAmount' => $fee !== null && ! $needsNight ? $fee['amount'] : null,
            'feeReason' => $fee !== null && ! $needsNight ? $fee['reason'] : null,
            'noShowAmount' => $noShow > 0 ? self::percentAmount($totalAmount, $noShow) : null,
        ];
    }

    /**
     * Eingefrorener Stand der Richtlinie fuer eine Buchung. Spaetere
     * Aenderungen der Hotelrichtlinie beruehren bestehende Buchungen nicht.
     */
    public static function buildSnapshot(array $policy, string $checkIn, string $frozenAt): array
    {
        return [
            'version' => 1,
            'code' => $policy['code'],
            'name' => $policy['name'],
            'description' => $policy['description'],
            'noShowFeePercent' => $policy['noShowFeePercent'],
            'rules' => array_map(fn ($r) => [
                'appliesFromDaysBefore' => $r['appliesFromDaysBefore'],
                'basis' => $r['basis'],
                'feePercent' => $r['feePercent'],
                'feeAmount' => $r['feeAmount'],
            ], $policy['rules']),
            'frozenAt' => $frozenAt,
            'freeUntilDate' => self::freeUntilDate($policy['rules'], $checkIn),
            'text' => self::describe($policy),
        ];
    }

    /** Gespeicherten Schnappschuss lesen, soweit brauchbar. */
    public static function readSnapshot(mixed $value): ?array
    {
        if (! is_array($value) || ! isset($value['rules']) || ! is_array($value['rules']) || ! is_string($value['name'] ?? null)) {
            return null;
        }

        return $value;
    }
}
