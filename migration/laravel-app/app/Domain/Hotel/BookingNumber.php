<?php

namespace App\Domain\Hotel;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Buchungsnummer AT-JJJJ-NNNNNN - uebertragen aus lib/hotel/booking-number.ts.
 * Die Eindeutigkeit sichert der Unique-Index; der Aufrufer versucht es bei
 * einer Kollision erneut.
 *
 * Das Jahr entspricht der Quelle: new Date().getFullYear() auf dem
 * Server, also UTC.
 */
final class BookingNumber
{
    public static function generate(?DateTimeImmutable $now = null): string
    {
        $year = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y');

        return sprintf('AT-%s-%06d', $year, random_int(0, 999999));
    }
}
