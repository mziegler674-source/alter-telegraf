<?php

namespace App\Domain\Hotel;

use App\Domain\Support\Js;

/**
 * Welche Kategorie ist fuer wie viele Personen buchbar? - uebertragen aus
 * lib/hotel/availability.ts. Zwei Bedingungen zusammen:
 *   1. Es gibt einen Preis fuer genau diese Personenzahl.
 *   2. Mindestens ein aktives Zimmer traegt die Belegung (maxOccupancy).
 * Zimmer 17/18 (Einzelbett) duerfen nie fuer zwei Personen gewaehlt werden.
 */
final class Availability
{
    public const BED_TYPES = ['EINZELBETT', 'DOPPELBETT', 'ZWEI_EINZELBETTEN', 'DOPPELBETT_PLUS_ZWEI', 'DREI_BETTEN'];

    public const BED_TYPE_LABELS = [
        'EINZELBETT' => '1 Einzelbett',
        'DOPPELBETT' => '1 Doppelbett',
        'ZWEI_EINZELBETTEN' => '2 Einzelbetten',
        'DOPPELBETT_PLUS_ZWEI' => '1 Doppelbett + 2 weitere Betten',
        'DREI_BETTEN' => '3 Betten',
    ];

    public static function roomsForOccupancy(array $rooms, int $roomTypeId, int|float $persons): array
    {
        return array_values(array_filter($rooms, fn ($r) => $r['active'] && $r['roomTypeId'] === $roomTypeId && $r['maxOccupancy'] >= $persons));
    }

    /** @return list<array{bedType: string, label: string, rooms: int}> */
    public static function bedTypeOptions(array $rooms, int $roomTypeId, int|float $persons): array
    {
        $counts = [];
        foreach (self::roomsForOccupancy($rooms, $roomTypeId, $persons) as $room) {
            $counts[$room['bedType']] = ($counts[$room['bedType']] ?? 0) + 1;
        }

        $options = [];
        foreach (self::BED_TYPES as $bedType) {
            if (isset($counts[$bedType])) {
                $options[] = ['bedType' => $bedType, 'label' => self::BED_TYPE_LABELS[$bedType], 'rooms' => $counts[$bedType]];
            }
        }

        return $options;
    }

    /** Alle Kategorien, die fuer diese Personenzahl angeboten werden koennen. */
    public static function offersForOccupancy(array $roomTypes, array $rooms, array $prices, mixed $persons): array
    {
        if (! Js::isInteger($persons) || $persons < 1) {
            return [];
        }
        $persons = (int) $persons;

        $offers = [];

        foreach ($roomTypes as $type) {
            if (! $type['active']) {
                continue;
            }

            $price = null;
            foreach ($prices as $entry) {
                if ($entry['roomTypeId'] === $type['id'] && $entry['occupancy'] === $persons) {
                    $price = $entry;
                    break;
                }
            }
            if ($price === null) {
                continue;
            }

            $matching = self::roomsForOccupancy($rooms, $type['id'], $persons);
            if ($matching === []) {
                continue;
            }

            $offers[] = [
                'roomTypeId' => $type['id'],
                'code' => $type['code'],
                'name' => $type['name'],
                'persons' => $persons,
                'pricePerNight' => $price['amount'],
                'rooms' => count($matching),
                'bedTypes' => self::bedTypeOptions($rooms, $type['id'], $persons),
            ];
        }

        return $offers;
    }
}
