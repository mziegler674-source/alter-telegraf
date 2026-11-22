<?php

namespace App\Domain\Support;

/**
 * JavaScript-Semantik, wo die Quelle (Next.js/TypeScript) sich darauf
 * verlaesst und PHP sich anders verhaelt. Eine Stelle, damit die
 * Fachklassen frei von diesen Sonderfaellen bleiben.
 *
 * Belegt durch die Paritaetstests (tests/Unit/Parity) gegen die
 * Originalfunktionen der Quelle.
 */
final class Js
{
    /**
     * Zeichenklasse von JavaScript \s (immer Unicode, auch ohne u-Flag).
     * PCRE \s erfasst ohne UCP nur ASCII-Leerraum.
     */
    public const WS = '\t\n\x{0B}\f\r \x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

    /** String.prototype.trim() */
    public static function trim(?string $value): string
    {
        return (string) preg_replace('/^['.self::WS.']+|['.self::WS.']+$/u', '', (string) $value);
    }

    /** value.replace(/\s+/g, " ").trim() */
    public static function squash(?string $value): string
    {
        return self::trim((string) preg_replace('/['.self::WS.']+/u', ' ', (string) $value));
    }

    /** Enthaelt der Text JavaScript-Leerraum? (/\s/.test) */
    public static function hasWhitespace(string $value): bool
    {
        return preg_match('/['.self::WS.']/u', $value) === 1;
    }

    /** String.prototype.length - zaehlt UTF-16-Einheiten, nicht Zeichen. */
    public static function length(string $value): int
    {
        return intdiv(strlen((string) mb_convert_encoding($value, 'UTF-16LE', 'UTF-8')), 2);
    }

    public static function upper(string $value): string
    {
        return mb_strtoupper($value, 'UTF-8');
    }

    public static function lower(string $value): string
    {
        return mb_strtolower($value, 'UTF-8');
    }

    /**
     * Math.round: rundet halbe Werte Richtung +unendlich (-2.5 -> -2).
     * PHP round() rundet halbe Werte weg von null (-2.5 -> -3).
     */
    public static function round(float|int $value): int
    {
        return (int) floor($value + 0.5);
    }

    /** Number.isInteger */
    public static function isInteger(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value) && floor($value) === $value);
    }

    /**
     * Number(x) fuer die Eingabetypen, die aus JSON kommen koennen.
     * Liefert NAN, wo JavaScript NaN liefert.
     */
    public static function toNumber(mixed $value): float|int
    {
        return match (true) {
            $value === null => 0,
            is_bool($value) => $value ? 1 : 0,
            is_int($value), is_float($value) => $value,
            is_string($value) => self::stringToNumber($value),
            is_array($value) && $value === [] => 0,
            default => NAN,
        };
    }

    private static function stringToNumber(string $value): float|int
    {
        $text = self::trim($value);

        if ($text === '') {
            return 0;
        }

        if (preg_match('/^0[xX][0-9a-fA-F]+$/', $text)) {
            return hexdec(substr($text, 2));
        }

        if (preg_match('/^[+-]?(Infinity)$/', $text)) {
            return str_starts_with($text, '-') ? -INF : INF;
        }

        if (preg_match('/^[+-]?(\d+\.?\d*|\.\d+)([eE][+-]?\d+)?$/', $text)) {
            $number = (float) $text;

            return floor($number) === $number && abs($number) < PHP_INT_MAX ? (int) $number : $number;
        }

        return NAN;
    }

    /**
     * String(number) fuer die Zahlen dieses Projekts (Prozentsaetze,
     * Betraege): ganzzahlig ohne Nachkommastellen, sonst die kuerzeste
     * Darstellung - "12.5", nicht "12.50".
     */
    public static function numberToString(float|int $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        if (floor($value) === $value && abs($value) < 1e21) {
            return number_format($value, 0, '', '');
        }

        return var_export($value, true);
    }

    /**
     * Wahrheitswert wie `!!x` fuer Werte aus JSON: false, null, 0, NaN und ""
     * sind falsy; Arrays und Objekte (auch leere) sind truthy.
     */
    public static function truthy(mixed $value): bool
    {
        return match (true) {
            $value === null, $value === false, $value === '' => false,
            is_int($value) => $value !== 0,
            is_float($value) => $value !== 0.0 && ! is_nan($value),
            default => true,
        };
    }

    /**
     * String(x) fuer Werte aus JSON (json_decode assoc). Ein JSON-Array
     * ergibt wie in JavaScript die mit Komma verbundenen Elemente
     * (String(["a"]) === "a", null -> ""), ein Objekt "[object Object]".
     */
    public static function toJsString(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => is_float($value) && is_nan($value) ? 'NaN' : self::numberToString($value),
            is_string($value) => $value,
            is_array($value) && array_is_list($value) => implode(',', array_map(
                fn ($v) => $v === null ? '' : self::toJsString($v), $value)),
            default => '[object Object]',
        };
    }

    /** String.prototype.slice(0, $length) - in UTF-16-Einheiten. */
    public static function slice(string $value, int $length): string
    {
        $utf16 = (string) mb_convert_encoding($value, 'UTF-16LE', 'UTF-8');

        return (string) mb_convert_encoding(substr($utf16, 0, $length * 2), 'UTF-8', 'UTF-16LE');
    }

    /**
     * Number("12.50") als JavaScript-Zahl: ganzzahlig -> int, sonst float.
     * Fuer Dezimaltexte aus der Datenbank.
     */
    public static function decimalToNumber(?string $decimal): float|int
    {
        $n = self::toNumber($decimal);

        return is_float($n) && is_nan($n) ? 0 : $n;
    }
}
