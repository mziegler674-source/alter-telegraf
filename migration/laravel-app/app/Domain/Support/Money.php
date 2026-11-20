<?php

namespace App\Domain\Support;

use InvalidArgumentException;

/**
 * Geldbetraege - uebertragen aus lib/hotel/pricing.ts (toCents/fromCents)
 * und lib/money.ts (Darstellung).
 *
 * Gerechnet wird wie in der Quelle in GANZEN CENT als Ganzzahl. Es gibt
 * keine Gleitkommarechnung mit Betraegen.
 *
 * Einzige bewusste Abweichung: Prozentanteile (percentOfCents) werden
 * EXAKT gerechnet. Die Quelle rechnet Math.round(cents * prozent / 100) in
 * Gleitkomma; bei Saetzen wie 12,35 % kann das einen Cent daneben liegen.
 * Siehe docs/FORTSCHRITT.md, Abweichungen.
 */
final class Money
{
    public const PLACEHOLDER = '–';

    /** Geschuetztes Leerzeichen vor dem Eurozeichen (U+00A0), wie in der Quelle. */
    private const NBSP = "\u{00A0}";

    /**
     * NUR FUER DEN PARITAETSVERGLEICH (tests/Unit/Parity): rechnet
     * Prozentanteile mit der Gleitkommaformel der Quelle, um zu belegen,
     * dass sich alles Uebrige exakt gleich verhaelt. Im Betrieb immer false.
     *
     * @internal
     */
    public static bool $sourceFloatRounding = false;

    /** toCents aus lib/hotel/pricing.ts */
    public static function toCents(string|int|float $decimal): int
    {
        $value = is_string($decimal) ? Js::trim($decimal) : self::toFixed2((float) $decimal);

        if (! preg_match('/^(-?)(\d+)(?:[.,](\d{1,2}))?$/', $value, $m)) {
            throw new InvalidArgumentException("Ungültiger Betrag: {$decimal}");
        }

        $cents = ((int) $m[2]) * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$cents : $cents;
    }

    /** fromCents aus lib/hotel/pricing.ts: 1880 -> "18.80" */
    public static function fromCents(int|float $cents): string
    {
        $rounded = Js::round($cents);
        $sign = $rounded < 0 ? '-' : '';
        $abs = abs($rounded);

        return $sign.intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * Prozentanteil eines Centbetrags, EXAKT und mit derselben Rundung wie
     * Math.round (halbe Cent Richtung +unendlich).
     *
     * $percent ist ein Dezimaltext mit hoechstens zwei Nachkommastellen
     * (DECIMAL(5,2) in der Datenbank), z. B. "12.35".
     */
    public static function percentOfCents(int $cents, string|int|float $percent): int
    {
        if (self::$sourceFloatRounding) {
            // Formel der Quelle, nur fuer den Paritaetsvergleich.
            return Js::round(($cents * Js::decimalToNumber(is_string($percent) ? $percent : Js::numberToString($percent))) / 100);
        }

        $hundredths = self::toCents(is_string($percent) ? $percent : Js::numberToString($percent));

        // cents * prozent / 100 = cents * hundredths / 10000
        // Math.round(x) = floor(x + 1/2) = floor((2n + 10000) / 20000)
        $n = $cents * $hundredths;

        return self::floorDiv(2 * $n + 10000, 20000);
    }

    private static function floorDiv(int $a, int $b): int
    {
        $q = intdiv($a, $b);

        return ($a % $b !== 0 && (($a < 0) !== ($b < 0))) ? $q - 1 : $q;
    }

    /** Number.prototype.toFixed(2) fuer die (seltenen) Zahleneingaben. */
    private static function toFixed2(float $value): string
    {
        return self::roundDecimal(self::shortest($value), 2);
    }

    // ---------------------------------------------------------------- Darstellung

    /** toNumber aus lib/money.ts. Null bedeutet "kein Betrag". */
    public static function toNumber(string|int|float|null $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }

        $text = Js::trim($value);

        if ($text === '') {
            return null;
        }

        $normalised = str_contains($text, ',') ? preg_replace('/,/', '.', str_replace('.', '', $text), 1) : $text;

        if (! preg_match('/^-?\d+(\.\d+)?$/', (string) $normalised)) {
            return null;
        }

        return (float) $normalised;
    }

    /** "18,80 €" */
    public static function format(string|int|float|null $value): string
    {
        $n = self::toNumber($value);

        return $n === null ? self::PLACEHOLDER : self::number($n).self::NBSP.'€';
    }

    /** "18,80" */
    public static function formatAmount(string|int|float|null $value): string
    {
        $n = self::toNumber($value);

        return $n === null ? self::PLACEHOLDER : self::number($n);
    }

    public static function formatCents(int|float|null $cents): string
    {
        if ($cents === null || ! is_finite((float) $cents)) {
            return self::PLACEHOLDER;
        }

        return self::number(Js::round($cents) / 100).self::NBSP.'€';
    }

    /** "+20,00 €" bzw. "−10,00 €" (typografisches Minus) */
    public static function formatDelta(string|int|float|null $value): string
    {
        $n = self::toNumber($value);

        if ($n === null) {
            return self::PLACEHOLDER;
        }

        if ($n == 0) {
            return self::number(0.0).self::NBSP.'€';
        }

        return $n > 0
            ? '+'.self::number($n).self::NBSP.'€'
            : '−'.self::number(abs($n)).self::NBSP.'€';
    }

    /** "15 %" bzw. "−10 %" */
    public static function formatPercent(int|float|null $value): string
    {
        if ($value === null || ! is_finite((float) $value)) {
            return self::PLACEHOLDER;
        }

        $rounded = Js::round($value * 100) / 100;
        $text = self::group(rtrim(rtrim(self::roundDecimal(self::shortest(abs($rounded)), 2), '0'), '.'));

        return $rounded < 0 ? "−{$text} %" : "{$text} %";
    }

    /**
     * Intl.NumberFormat("de-DE", {min/maxFractionDigits: 2}).format(n):
     * kuerzeste Dezimaldarstellung, gerundet "halb weg von null",
     * Punkt als Tausender-, Komma als Dezimaltrenner.
     */
    private static function number(float $value): string
    {
        return self::group(self::roundDecimal(self::shortest($value), 2));
    }

    /** "1234567.89" -> "1.234.567,89" */
    private static function group(string $decimal): string
    {
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');
        [$int, $frac] = array_pad(explode('.', $decimal, 2), 2, null);
        $int = strrev(implode('.', str_split(strrev($int), 3)));

        return ($negative ? '-' : '').$int.($frac !== null ? ','.$frac : '');
    }

    /** Kuerzeste Dezimaldarstellung eines float, ohne Exponent. */
    private static function shortest(float $value): string
    {
        $text = var_export($value, true);

        if (stripos($text, 'e') !== false) {
            $text = rtrim(rtrim(sprintf('%.20F', $value), '0'), '.');
        }

        return str_contains($text, '.') ? $text : $text.'.0';
    }

    /** Dezimaltext auf $places Stellen, halbe Werte weg von null. */
    private static function roundDecimal(string $decimal, int $places): string
    {
        $negative = str_starts_with($decimal, '-');
        $decimal = ltrim($decimal, '-');
        [$int, $frac] = array_pad(explode('.', $decimal, 2), 2, '');
        $frac = str_pad($frac, $places + 1, '0');

        $digits = $int.substr($frac, 0, $places);
        $roundUp = (int) $frac[$places] >= 5;

        if ($roundUp) {
            $digits = self::incrementDigits($digits);
        }

        $digits = str_pad($digits, $places + 1, '0', STR_PAD_LEFT);
        $result = substr($digits, 0, -$places).'.'.substr($digits, -$places);
        $result = ltrim(substr($result, 0, strpos($result, '.')), '0') === '' ? '0'.substr($result, strpos($result, '.')) : ltrim($result, '0');

        $isZero = trim(str_replace('.', '', $result), '0') === '';

        return ($negative && ! $isZero ? '-' : ($negative && $isZero ? '-' : '')).$result;
    }

    private static function incrementDigits(string $digits): string
    {
        $i = strlen($digits) - 1;

        while ($i >= 0) {
            if ($digits[$i] !== '9') {
                $digits[$i] = (string) ((int) $digits[$i] + 1);

                return $digits;
            }
            $digits[$i] = '0';
            $i--;
        }

        return '1'.$digits;
    }
}
