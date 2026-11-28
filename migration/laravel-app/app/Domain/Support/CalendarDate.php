<?php

namespace App\Domain\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Kalendertage im Format YYYY-MM-DD, ohne Zeitzonenfallen.
 *
 * Uebertragen aus lib/hotel/pricing.ts (nightsBetween),
 * lib/hotel/cancellation.ts (daysBetween) und lib/hotel/rate-calendar.ts
 * (nextDate, stayNights, weekdayOf). Gerechnet wird in UTC; ein Kalendertag
 * hat damit immer 24 Stunden - Sommer- und Winterzeit wirken nicht.
 *
 * Wie Date.parse in der Quelle: Monat 01-12 und Tag 01-31 sind gueltig, ein
 * Tag jenseits des Monatsendes laeuft in den Folgemonat ueber
 * (2026-02-30 = 2026-03-02).
 */
final class CalendarDate
{
    public const PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    /** Tage von $from bis $to. */
    public static function daysBetween(string $from, string $to): int
    {
        return intdiv(self::epochDay($to) - self::epochDay($from), 1);
    }

    /** Naechte zwischen An- und Abreise (identisch mit daysBetween). */
    public static function nightsBetween(string $checkIn, string $checkOut): int
    {
        return self::daysBetween($checkIn, $checkOut);
    }

    public static function addDays(string $date, int $days): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return self::utc()->setDate($y, $m, $d + $days)->format('Y-m-d');
    }

    /** nextDate: ein Tag weiter, mit Ueberlauf wie Date.UTC. */
    public static function next(string $date): string
    {
        return self::addDays($date, 1);
    }

    /** Wochentag: 0 = Sonntag, 1 = Montag ... */
    public static function weekday(string $date): int
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return (int) self::utc()->setDate($y, $m, $d)->format('w');
    }

    /**
     * Die Naechte eines Aufenthalts. Der Abreisetag ist keine Nacht:
     * 10. bis 12. ergibt den 10. und den 11.
     *
     * @return list<string>
     */
    public static function stayNights(string $checkIn, string $checkOut): array
    {
        if (! preg_match(self::PATTERN, $checkIn) || ! preg_match(self::PATTERN, $checkOut)) {
            throw new InvalidArgumentException('Ungültiges Datum.');
        }

        $nights = [];
        $current = $checkIn;

        // Obergrenze als Schutz vor einer Endlosschleife, wie in der Quelle.
        for ($i = 0; strcmp($current, $checkOut) < 0 && $i < 400; $i++) {
            $nights[] = $current;
            $current = self::next($current);
        }

        return $nights;
    }

    /** Ist der Text ein echtes Kalenderdatum (ohne Ueberlauf)? */
    public static function isValid(string $date): bool
    {
        if (! preg_match(self::PATTERN, $date)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return checkdate($m, $d, $y);
    }

    /** Heute in der Zeitzone des Hotels (todayInHotelTimezone der Quelle). */
    public static function today(string $timezone, ?DateTimeImmutable $now = null): string
    {
        try {
            $zone = new DateTimeZone($timezone);
        } catch (\Exception) {
            $zone = new DateTimeZone('Europe/Vienna');
        }

        return ($now ?? \Illuminate\Support\Carbon::now()->toDateTimeImmutable())->setTimezone($zone)->format('Y-m-d');
    }

    /** Date.parse("YYYY-MM-DDT00:00:00Z") / 86400000, mit Pruefung wie V8. */
    private static function epochDay(string $date): int
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m)) {
            throw new InvalidArgumentException('Ungültiges Datum.');
        }

        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) {
            throw new InvalidArgumentException('Ungültiges Datum.');
        }

        return intdiv(self::utc()->setDate($y, $mo, $d)->getTimestamp(), 86400);
    }

    private static function utc(): DateTimeImmutable
    {
        return new DateTimeImmutable('1970-01-01 00:00:00', new DateTimeZone('UTC'));
    }
}
