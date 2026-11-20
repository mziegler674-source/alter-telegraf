<?php

namespace App\Domain\Hotel;

/**
 * Belegung auf Ebene der PHYSISCHEN Zimmer - uebertragen aus
 * lib/hotel/allocation.ts, Verfahren unveraendert.
 *
 * Geprueft wird, ob sich alle bestehenden Belegungen UND die Anfrage auf
 * verschiedene, geeignete Zimmer verteilen lassen (Kategorie,
 * maxOccupancy, Bettart, Sperren). Suche mit Rueckverfolgung und
 * Schrittgrenze; im Zweifel wird eher zu wenig angeboten als zu viel.
 *
 * Zeitraeume sind halboffen [von, bis): der Abreisetag ist keine Nacht.
 *
 * Strukturen (Arrays, Schluessel wie in der Quelle):
 *   Room:    id, number, roomTypeId, bedType, maxOccupancy, active, status
 *   Demand:  key, roomTypeId, persons, bedType|null, roomId|null, checkIn, checkOut
 *   Block:   roomId, startDate, endDate (exklusiv)
 *   Request: roomTypeId, persons, bedType|null, checkIn, checkOut
 */
final class Allocation
{
    public const DEFAULT_MAX_STEPS = 50000;

    public static function overlaps(string $aFrom, string $aTo, string $bFrom, string $bTo): bool
    {
        return strcmp($aFrom, $bTo) < 0 && strcmp($bFrom, $aTo) < 0;
    }

    public static function roomUsable(array $room): bool
    {
        return $room['active'] && $room['status'] !== 'OUT_OF_SERVICE';
    }

    private static function fits(array $room, int $roomTypeId, int $persons, ?string $bedType): bool
    {
        return self::roomUsable($room)
            && $room['roomTypeId'] === $roomTypeId
            && $room['maxOccupancy'] >= $persons
            && ($bedType === null || $bedType === '' || $room['bedType'] === $bedType);
    }

    /** Fest vergebene Zeitraeume je Zimmer: zugewiesene Belegungen und Sperren. */
    private static function fixedOccupancy(array $demands, array $blocks): array
    {
        $taken = [];

        foreach ($demands as $d) {
            if ($d['roomId'] !== null) {
                $taken[$d['roomId']][] = ['from' => $d['checkIn'], 'to' => $d['checkOut']];
            }
        }
        foreach ($blocks as $b) {
            $taken[$b['roomId']][] = ['from' => $b['startDate'], 'to' => $b['endDate']];
        }

        return $taken;
    }

    private static function freeInRange(?array $taken, string $from, string $to): bool
    {
        foreach ($taken ?? [] as $entry) {
            if (self::overlaps($entry['from'], $entry['to'], $from, $to)) {
                return false;
            }
        }

        return true;
    }

    /** Lassen sich alle offenen Forderungen auf verschiedene geeignete Zimmer verteilen? */
    public static function canDistribute(array $rooms, array $open, array $fixed, int $maxSteps = self::DEFAULT_MAX_STEPS): bool
    {
        if ($open === []) {
            return true;
        }

        // Kleinste passende Zimmer zuerst, dann nach id.
        usort($rooms, fn ($a, $b) => ($a['maxOccupancy'] - $b['maxOccupancy']) ?: ($a['id'] - $b['id']));

        $candidates = [];
        foreach ($open as $demand) {
            $possible = array_values(array_filter($rooms, fn ($room) => self::fits($room, $demand['roomTypeId'], $demand['persons'], $demand['bedType'])
                && self::freeInRange($fixed[$room['id']] ?? null, $demand['checkIn'], $demand['checkOut'])));

            if ($possible === []) {
                return false;
            }
            $candidates[$demand['key']] = $possible;
        }

        // Am staerksten eingeschraenkte Forderung zuerst.
        $order = $open;
        usort($order, fn ($a, $b) => (count($candidates[$a['key']]) - count($candidates[$b['key']])) ?: strcmp($a['checkIn'], $b['checkIn']));

        $assigned = [];
        $steps = 0;

        $search = function (int $index) use (&$search, &$assigned, &$steps, $order, $candidates, $maxSteps): bool {
            if ($index === count($order)) {
                return true;
            }
            if (++$steps > $maxSteps) {
                return false;
            }

            $demand = $order[$index];

            foreach ($candidates[$demand['key']] as $room) {
                if (! self::freeInRange($assigned[$room['id']] ?? null, $demand['checkIn'], $demand['checkOut'])) {
                    continue;
                }

                $assigned[$room['id']][] = ['from' => $demand['checkIn'], 'to' => $demand['checkOut']];

                if ($search($index + 1)) {
                    return true;
                }

                array_pop($assigned[$room['id']]);
            }

            return false;
        };

        return $search(0);
    }

    /** Wie viele weitere Buchungen dieser Art passen noch in den Zeitraum? */
    public static function availableForRequest(array $rooms, array $demands, array $blocks, array $request, ?int $limit = null): int
    {
        $matching = array_filter($rooms, fn ($room) => self::fits($room, $request['roomTypeId'], $request['persons'], $request['bedType']));

        if ($matching === []) {
            return 0;
        }

        $upper = min($limit ?? count($matching), count($matching));

        $relevant = array_values(array_filter($demands, fn ($d) => self::overlaps($d['checkIn'], $d['checkOut'], $request['checkIn'], $request['checkOut'])));
        $fixed = self::fixedOccupancy($relevant, $blocks);

        $open = array_values(array_map(fn ($d) => [
            'key' => $d['key'],
            'roomTypeId' => $d['roomTypeId'],
            'persons' => $d['persons'],
            'bedType' => $d['bedType'],
            'checkIn' => $d['checkIn'],
            'checkOut' => $d['checkOut'],
        ], array_filter($relevant, fn ($d) => $d['roomId'] === null)));

        // Schon der Bestand ist nicht verteilbar -> ueberbucht, nichts anbieten.
        if (! self::canDistribute($rooms, $open, $fixed)) {
            return 0;
        }

        $possible = 0;

        for ($count = 1; $count <= $upper; $count++) {
            $withRequest = $open;
            for ($i = 0; $i < $count; $i++) {
                $withRequest[] = [
                    'key' => "anfrage-{$i}",
                    'roomTypeId' => $request['roomTypeId'],
                    'persons' => $request['persons'],
                    'bedType' => $request['bedType'],
                    'checkIn' => $request['checkIn'],
                    'checkOut' => $request['checkOut'],
                ];
            }

            if (! self::canDistribute($rooms, $withRequest, $fixed)) {
                break;
            }

            $possible = $count;
        }

        return $possible;
    }

    public const DAY_STATUS_LABELS = [
        'FREI' => 'Frei', 'BELEGT' => 'Belegt', 'ANREISE' => 'Anreise', 'ABREISE' => 'Abreise',
        'GESPERRT' => 'Gesperrt', 'AUSSER_BETRIEB' => 'Außer Betrieb',
    ];

    /** Zustand eines Zimmers an einem Tag. Anreise wiegt schwerer als Abreise. */
    public static function dayStatus(array $room, string $day, array $demands, array $blocks): string
    {
        if (! self::roomUsable($room)) {
            return 'AUSSER_BETRIEB';
        }

        $own = array_filter($demands, fn ($d) => $d['roomId'] === $room['id']);

        foreach ($own as $d) {
            if ($d['checkIn'] === $day) {
                return 'ANREISE';
            }
        }
        foreach ($own as $d) {
            if (strcmp($d['checkIn'], $day) < 0 && strcmp($d['checkOut'], $day) > 0) {
                return 'BELEGT';
            }
        }
        foreach ($blocks as $b) {
            if ($b['roomId'] === $room['id'] && strcmp($b['startDate'], $day) <= 0 && strcmp($b['endDate'], $day) > 0) {
                return 'GESPERRT';
            }
        }
        foreach ($own as $d) {
            if ($d['checkOut'] === $day) {
                return 'ABREISE';
            }
        }

        return 'FREI';
    }

    /** Warum laesst sich diese Position NICHT in dieses Zimmer legen? null = zulaessig. */
    public static function assignmentProblem(array $room, array $demand, array $demands, array $blocks): ?array
    {
        if (! $room['active']) {
            return ['kind' => 'INACTIVE'];
        }
        if ($room['status'] === 'OUT_OF_SERVICE') {
            return ['kind' => 'OUT_OF_SERVICE'];
        }
        if ($room['roomTypeId'] !== $demand['roomTypeId']) {
            return ['kind' => 'WRONG_TYPE'];
        }
        if ($room['maxOccupancy'] < $demand['persons']) {
            return ['kind' => 'CAPACITY', 'maxOccupancy' => $room['maxOccupancy'], 'persons' => $demand['persons']];
        }
        if (($demand['bedType'] ?? null) && $room['bedType'] !== $demand['bedType']) {
            return ['kind' => 'BED_TYPE', 'roomBedType' => $room['bedType'], 'wanted' => $demand['bedType']];
        }

        foreach ($blocks as $b) {
            if ($b['roomId'] === $room['id'] && self::overlaps($b['startDate'], $b['endDate'], $demand['checkIn'], $demand['checkOut'])) {
                return ['kind' => 'BLOCKED', 'startDate' => $b['startDate'], 'endDate' => $b['endDate']];
            }
        }

        foreach ($demands as $other) {
            if ($other['key'] !== $demand['key'] && $other['roomId'] === $room['id']
                && self::overlaps($other['checkIn'], $other['checkOut'], $demand['checkIn'], $demand['checkOut'])) {
                return ['kind' => 'OCCUPIED', 'conflictKey' => $other['key']];
            }
        }

        return null;
    }

    /** @return list<array> Zimmer, in die diese Position gelegt werden darf. */
    public static function assignableRooms(array $rooms, array $demand, array $demands, array $blocks): array
    {
        return array_values(array_filter($rooms, fn ($room) => self::assignmentProblem($room, $demand, $demands, $blocks) === null));
    }
}
