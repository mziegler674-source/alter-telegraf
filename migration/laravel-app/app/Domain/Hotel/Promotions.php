<?php

namespace App\Domain\Hotel;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;

/**
 * Rabattaktionen - uebertragen aus lib/hotel/promotions.ts. Einzige Stelle,
 * an der ueber Rabatte entschieden wird (auch Langzeitrabatte LONGSTAY_*).
 *
 * REGELN (unveraendert):
 *   - Es wirkt immer GENAU EINE Aktion, nie mehrere zusammen.
 *   - Automatisch gewinnt die fuer den Gast guenstigste, bei Gleichstand die
 *     kleinere ID. Aktionen mit Codepflicht greifen nie von selbst.
 *   - Ein gueltiger Code wird mit der besten automatischen Aktion
 *     verglichen; es gewinnt die guenstigere, bei Gleichstand der Code.
 *   - Prozent wirkt auf den Zimmerpreis, Festbetrag einmal je Aufenthalt;
 *     nie mehr als der Zimmerpreis.
 *
 * Abweichung: Der Prozentrabatt wird exakt gerechnet (Money::percentOfCents)
 * statt in Gleitkomma. Siehe docs/FORTSCHRITT.md.
 *
 * Eine Aktion ist ein Array mit den Schluesseln der Quelle (PromotionLike):
 * id, code, name, type, channel, active, discountPercent, discountAmount,
 * bookingFrom, bookingTo, stayFrom, arrivalTo, departureFrom, stayTo,
 * minStayNights, maxStayNights, earlyBookerDays, lastMinuteDays,
 * requiresCode, roomTypeIds, ratePlanIds.
 */
final class Promotions
{
    public const TYPES = ['BASIC', 'EARLY_BOOKER', 'LAST_MINUTE'];

    public const TYPE_LABELS = ['BASIC' => 'Standard', 'EARLY_BOOKER' => 'Frühbucher', 'LAST_MINUTE' => 'Last Minute'];

    public const CHANNELS = ['PUBLIC', 'MOBILE'];

    public const CHANNEL_LABELS = ['PUBLIC' => 'Website', 'MOBILE' => 'Mobil'];

    public const LONG_STAY_PREFIX = 'LONGSTAY_';

    public static function isLongStay(string $code): bool
    {
        return str_starts_with($code, self::LONG_STAY_PREFIX);
    }

    /** Aktionscodes ohne Ruecksicht auf Schreibweise. */
    public static function normalizeCode(?string $raw): string
    {
        return Js::upper(Js::trim($raw ?? ''));
    }

    private static function set(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array{checkIn: string, checkOut: string, nights: int, bookedOn: string, roomTypeId: int, ratePlanId: int, channel?: string}  $c
     * @return array{ok: true}|array{ok: false, reason: string}
     */
    public static function check(array $p, array $c): array
    {
        $no = fn (string $reason) => ['ok' => false, 'reason' => $reason];

        if (! $p['active']) {
            return $no('Aktion ist nicht aktiv.');
        }

        $channel = $c['channel'] ?? 'PUBLIC';
        if ($p['channel'] !== $channel) {
            return $no("Aktion gilt nur für den Kanal {$p['channel']}.");
        }

        if (self::set($p['bookingFrom']) && strcmp($c['bookedOn'], $p['bookingFrom']) < 0) {
            return $no("Buchbar erst ab {$p['bookingFrom']}.");
        }
        if (self::set($p['bookingTo']) && strcmp($c['bookedOn'], $p['bookingTo']) > 0) {
            return $no("Buchbar nur bis {$p['bookingTo']}.");
        }
        if (self::set($p['stayFrom']) && strcmp($c['checkIn'], $p['stayFrom']) < 0) {
            return $no("Anreise erst ab {$p['stayFrom']}.");
        }
        if (self::set($p['arrivalTo']) && strcmp($c['checkIn'], $p['arrivalTo']) > 0) {
            return $no("Anreise nur bis {$p['arrivalTo']}.");
        }
        if (self::set($p['departureFrom']) && strcmp($c['checkOut'], $p['departureFrom']) < 0) {
            return $no("Abreise erst ab {$p['departureFrom']}.");
        }
        if (self::set($p['stayTo']) && strcmp($c['checkOut'], $p['stayTo']) > 0) {
            return $no("Abreise nur bis {$p['stayTo']}.");
        }
        if ($p['minStayNights'] !== null && $c['nights'] < $p['minStayNights']) {
            return $no("Mindestens {$p['minStayNights']} Nächte nötig.");
        }
        if ($p['maxStayNights'] !== null && $c['nights'] > $p['maxStayNights']) {
            return $no("Höchstens {$p['maxStayNights']} Nächte erlaubt.");
        }

        // Vorlauf zwischen Buchung und Anreise.
        $lead = CalendarDate::nightsBetween($c['bookedOn'], $c['checkIn']);

        if ($p['earlyBookerDays'] !== null && $lead < $p['earlyBookerDays']) {
            return $no("Buchung muss mindestens {$p['earlyBookerDays']} Tage vor Anreise erfolgen.");
        }
        if ($p['lastMinuteDays'] !== null && $lead > $p['lastMinuteDays']) {
            return $no("Nur innerhalb von {$p['lastMinuteDays']} Tagen vor Anreise.");
        }
        if ($p['roomTypeIds'] !== [] && ! in_array($c['roomTypeId'], $p['roomTypeIds'], true)) {
            return $no('Aktion gilt nicht für diese Zimmerart.');
        }
        if ($p['ratePlanIds'] !== [] && ! in_array($c['ratePlanId'], $p['ratePlanIds'], true)) {
            return $no('Aktion gilt nicht für diesen Rate Plan.');
        }

        return ['ok' => true];
    }

    /** Rabatt in Cent, hoechstens der Zimmerpreis. */
    public static function discountCentsFor(array $p, int $roomsTotalCents): int
    {
        if ($roomsTotalCents <= 0) {
            return 0;
        }

        $percent = Js::decimalToNumber((string) $p['discountPercent']);

        $raw = $percent > 0
            ? Money::percentOfCents($roomsTotalCents, (string) $p['discountPercent'])
            : (self::set($p['discountAmount']) ? Money::toCents($p['discountAmount']) : 0);

        return max(0, min($raw, $roomsTotalCents));
    }

    private static function resolved(array $p, int $cents, string $source): array
    {
        return [
            'promotionId' => $p['id'],
            'code' => $p['code'],
            'name' => $p['name'],
            'percent' => Js::decimalToNumber((string) $p['discountPercent']),
            'cents' => $cents,
            'source' => $source,
        ];
    }

    /** Beste automatische Aktion, oder null. */
    public static function resolveDiscount(array $promotions, array $context, int $roomsTotalCents): ?array
    {
        $best = null;

        foreach ($promotions as $p) {
            if ($p['requiresCode']) {
                continue;
            }
            if (! self::check($p, $context)['ok']) {
                continue;
            }

            $cents = self::discountCentsFor($p, $roomsTotalCents);
            if ($cents <= 0) {
                continue;
            }

            if ($best === null || $cents > $best['cents'] || ($cents === $best['cents'] && $p['id'] < $best['promotionId'])) {
                $best = self::resolved($p, $cents, 'AUTOMATIC');
            }
        }

        return $best;
    }

    /**
     * @return array{discount: ?array, code: array{code: ?string, status: string, reason: ?string}}
     */
    public static function resolveDiscountWithCode(array $promotions, array $context, int $roomsTotalCents, ?string $rawCode = null): array
    {
        $automatic = self::resolveDiscount($promotions, $context, $roomsTotalCents);
        $code = self::normalizeCode($rawCode);

        if ($code === '') {
            return ['discount' => $automatic, 'code' => ['code' => null, 'status' => 'NONE', 'reason' => null]];
        }

        $match = null;
        foreach ($promotions as $p) {
            if (self::normalizeCode($p['code']) === $code && ! self::isLongStay($p['code'])) {
                $match = $p;
                break;
            }
        }

        if ($match === null) {
            return ['discount' => $automatic, 'code' => [
                'code' => $code, 'status' => 'UNKNOWN',
                'reason' => 'Diesen Aktionscode kennen wir nicht. Bitte prüfen Sie die Schreibweise.',
            ]];
        }

        $verdict = self::check($match, $context);
        if (! $verdict['ok']) {
            return ['discount' => $automatic, 'code' => ['code' => $code, 'status' => 'NOT_APPLICABLE', 'reason' => $verdict['reason']]];
        }

        $cents = self::discountCentsFor($match, $roomsTotalCents);
        if ($cents <= 0) {
            return ['discount' => $automatic, 'code' => [
                'code' => $code, 'status' => 'NOT_APPLICABLE',
                'reason' => 'Dieser Aktionscode ergibt für diesen Aufenthalt keinen Rabatt.',
            ]];
        }

        if ($automatic !== null && $automatic['cents'] > $cents) {
            return ['discount' => $automatic, 'code' => [
                'code' => $code, 'status' => 'OUTPERFORMED',
                'reason' => "Ihr Code ist gültig. Die Aktion „{$automatic['name']}“ ist für Sie jedoch günstiger und wurde angewendet.",
            ]];
        }

        return ['discount' => self::resolved($match, $cents, 'CODE'), 'code' => ['code' => $code, 'status' => 'APPLIED', 'reason' => null]];
    }

    /** Alle Aktionen mit Urteil - Grundlage der Admin-Vorschau. */
    public static function evaluate(array $promotions, array $context, int $roomsTotalCents, ?string $rawCode = null): array
    {
        $winner = self::resolveDiscountWithCode($promotions, $context, $roomsTotalCents, $rawCode)['discount'];
        $code = self::normalizeCode($rawCode);

        return array_map(function (array $p) use ($context, $roomsTotalCents, $winner, $code) {
            $verdict = self::check($p, $context);
            $cents = $verdict['ok'] ? self::discountCentsFor($p, $roomsTotalCents) : 0;
            $codeMissing = $p['requiresCode'] && self::normalizeCode($p['code']) !== $code;

            return [
                'promotionId' => $p['id'],
                'code' => $p['code'],
                'name' => $p['name'],
                'requiresCode' => $p['requiresCode'],
                'applies' => $verdict['ok'] && $cents > 0 && ! $codeMissing,
                'wins' => ($winner['promotionId'] ?? null) === $p['id'],
                'discountCents' => $cents,
                'reason' => $codeMissing
                    ? 'Greift nur mit Aktionscode.'
                    : ($verdict['ok'] ? ($cents > 0 ? null : 'Aktion ergibt keinen Rabatt.') : $verdict['reason']),
            ];
        }, $promotions);
    }

    /** @return list<string> */
    public static function describe(array $p): array
    {
        $lines = [];

        if ($p['requiresCode']) {
            $lines[] = "Nur mit Aktionscode „{$p['code']}“";
        }

        $percent = Js::decimalToNumber((string) $p['discountPercent']);
        $lines[] = $percent > 0
            ? Js::numberToString($percent).' % Rabatt auf den Zimmerpreis'
            : Money::format($p['discountAmount'] ?? '0').' Rabatt je Aufenthalt';

        if (self::set($p['bookingFrom']) || self::set($p['bookingTo'])) {
            $lines[] = 'Buchbar '.($p['bookingFrom'] ?? 'jederzeit').' bis '.($p['bookingTo'] ?? 'offen');
        }
        if (self::set($p['stayFrom']) || self::set($p['arrivalTo'])) {
            $lines[] = 'Anreise '.($p['stayFrom'] ?? 'offen').' bis '.($p['arrivalTo'] ?? 'offen');
        }
        if (self::set($p['departureFrom']) || self::set($p['stayTo'])) {
            $lines[] = 'Abreise '.($p['departureFrom'] ?? 'offen').' bis '.($p['stayTo'] ?? 'offen');
        }
        if ($p['minStayNights'] !== null) {
            $lines[] = "Mindestens {$p['minStayNights']} Nächte";
        }
        if ($p['maxStayNights'] !== null) {
            $lines[] = "Höchstens {$p['maxStayNights']} Nächte";
        }
        if ($p['earlyBookerDays'] !== null) {
            $lines[] = "Buchung mindestens {$p['earlyBookerDays']} Tage vor Anreise";
        }
        if ($p['lastMinuteDays'] !== null) {
            $lines[] = "Buchung höchstens {$p['lastMinuteDays']} Tage vor Anreise";
        }
        if ($p['roomTypeIds'] !== []) {
            $lines[] = 'Nur für '.count($p['roomTypeIds']).' Zimmerart(en)';
        }
        if ($p['ratePlanIds'] !== []) {
            $lines[] = 'Nur für '.count($p['ratePlanIds']).' Rate Plan(s)';
        }

        return $lines;
    }

    /**
     * Widersprueche einer Eingabe (serverseitig vor dem Speichern).
     *
     * @return list<string>
     */
    public static function validate(array $in): array
    {
        $problems = [];
        $hasPercent = $in['discountPercent'] > 0;
        $hasAmount = $in['discountAmount'] !== null && $in['discountAmount'] > 0;

        if ($hasPercent && $hasAmount) {
            $problems[] = 'Bitte entweder einen Prozentsatz oder einen Festbetrag angeben, nicht beides.';
        }
        if (! $hasPercent && ! $hasAmount) {
            $problems[] = 'Ohne Rabattwert hätte die Aktion keine Wirkung.';
        }
        if ($in['discountPercent'] < 0 || $in['discountPercent'] > 100) {
            $problems[] = 'Der Prozentsatz muss zwischen 0 und 100 liegen.';
        }
        if ($in['discountAmount'] !== null && $in['discountAmount'] < 0) {
            $problems[] = 'Der Festbetrag darf nicht negativ sein.';
        }

        foreach ([
            ['Das Buchungsfenster', $in['bookingFrom'], $in['bookingTo']],
            ['Das Anreisefenster', $in['stayFrom'], $in['arrivalTo']],
            ['Das Abreisefenster', $in['departureFrom'], $in['stayTo']],
        ] as [$name, $from, $to]) {
            if (self::set($from) && self::set($to) && strcmp($from, $to) > 0) {
                $problems[] = "{$name} endet vor seinem Beginn.";
            }
        }

        if (self::set($in['stayFrom']) && self::set($in['stayTo']) && strcmp($in['stayFrom'], $in['stayTo']) > 0) {
            $problems[] = 'Die Anreise liegt nach dem spätesten Abreisetag.';
        }

        if ($in['minStayNights'] !== null && $in['maxStayNights'] !== null && $in['minStayNights'] > $in['maxStayNights']) {
            $problems[] = 'Der Mindestaufenthalt ist länger als der Maximalaufenthalt.';
        }

        foreach ([
            ['Mindestaufenthalt', $in['minStayNights']],
            ['Maximalaufenthalt', $in['maxStayNights']],
            ['Frühbucher-Vorlauf', $in['earlyBookerDays']],
            ['Last-Minute-Fenster', $in['lastMinuteDays']],
        ] as [$name, $value]) {
            if ($value !== null && $value < 1) {
                $problems[] = "{$name} muss mindestens 1 betragen.";
            }
        }

        if ($in['earlyBookerDays'] !== null && $in['lastMinuteDays'] !== null && $in['earlyBookerDays'] > $in['lastMinuteDays']) {
            $problems[] = 'Vorlauf und Last-Minute-Fenster widersprechen sich: So kann die Aktion nie greifen.';
        }
        if ($in['type'] === 'EARLY_BOOKER' && $in['earlyBookerDays'] === null) {
            $problems[] = 'Eine Frühbucher-Aktion braucht einen Vorlauf in Tagen.';
        }
        if ($in['type'] === 'LAST_MINUTE' && $in['lastMinuteDays'] === null) {
            $problems[] = 'Eine Last-Minute-Aktion braucht ein Fenster in Tagen.';
        }

        return $problems;
    }
}
