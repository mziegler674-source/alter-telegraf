<?php

namespace App\Domain\Restaurant;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;

/**
 * Pruefregeln der Tischreservierung - uebertragen aus
 * app/api/reservations/route.ts der Quelle (A @ acb5aae).
 *
 * Bewusst unveraendert uebernommen (siehe docs/FORTSCHRITT.md, R1):
 * Der Server lehnt JEDEN Montag ab, auch einen Feiertag. Das Formular der
 * Quelle bietet Montags-Feiertage zur Auswahl an; der Server der Quelle
 * weist sie trotzdem ab. Eine Angleichung waere eine neue Geschaeftsregel
 * und bleibt der Entscheidung des Betriebs ueberlassen.
 */
final class ReservationRules
{
    public const TIMES = [
        '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30',
        '17:00', '17:30', '18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30',
    ];

    public const MAX_GUESTS = 20;

    public const MAX_MESSAGE = 500;

    /** /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/i auf email.trim() */
    public static function isValidEmail(string $email): bool
    {
        $c = '[^'.Js::WS.'@]';
        // Ohne u-Flag zaehlt JavaScript UTF-16-Einheiten: ein Zeichen ausserhalb
        // der BMP sind zwei. Fuer {2,} gleich gezaehlt durch zwei Platzhalter.
        $units = (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', "\u{E000}\u{E000}", Js::trim($email));

        return preg_match("/^{$c}+@{$c}+\\.{$c}{2,}$/u", $units) === 1;
    }

    /** Ohne Leerraum, -, (, ), / muessen 7 bis 15 Ziffern bleiben (optional +). */
    public static function isValidPhone(string $phone): bool
    {
        $cleaned = (string) preg_replace('/['.Js::WS.'\-()\/]/u', '', $phone);

        return preg_match('/^\+?[0-9]{7,15}$/', $cleaned) === 1;
    }

    /**
     * /^[A-Za-zÀ-ÖØ-öø-ÿÄÖÜäöüß' -]{2,50}$/ auf name.trim(). Alle erlaubten
     * Zeichen liegen in der BMP - Zeichen und UTF-16-Einheiten fallen
     * zusammen, die Laenge zaehlt in beiden Sprachen gleich.
     */
    public static function isValidName(string $name): bool
    {
        return preg_match("/^[A-Za-z\x{C0}-\x{D6}\x{D8}-\x{F6}\x{F8}-\x{FF}' -]{2,50}$/u", Js::trim($name)) === 1;
    }

    /**
     * isValidDate der Quelle: nicht in der Vergangenheit, kein Montag.
     *
     * Abweichung (dokumentiert): Nur echte Kalenderdaten YYYY-MM-DD gelten.
     * Die Quelle laesst ueber den Datumsparser von V8 auch "2027-02-30" zu
     * und scheitert danach beim Speichern mit 500; hier gibt es 400.
     *
     * "Heute" ist der Kalendertag in Graz (Europe/Vienna). Die Quelle nimmt
     * die Uhr des Servers - auf Vercel UTC.
     */
    public static function isValidDate(string $date, string $today): bool
    {
        if (! CalendarDate::isValid($date)) {
            return false;
        }

        if (strcmp($date, $today) < 0) {
            return false;
        }

        return CalendarDate::weekday($date) !== 1;
    }
}
