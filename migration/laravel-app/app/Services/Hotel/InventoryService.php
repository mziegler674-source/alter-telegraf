<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\Allocation;
use App\Domain\Support\CalendarDate;
use App\Models\RoomType;

/**
 * Gemeinsame Verfuegbarkeitsquelle des Hauses - nach lib/hotel/inventory.ts.
 * Wie viele Zimmer einer Kategorie sind an einem Tag frei? Grundlage nur
 * echte Daten: physische Zimmer, Buchungen (booking_rooms) und Sperren.
 * Genutzt vom Preiskalender, Belegungskalender und der Kanalsynchronisierung.
 */
class InventoryService
{
    public function __construct(private readonly HotelData $data) {}

    /** @return list<string> */
    public static function listDates(string $from, int $days): array
    {
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $out[] = CalendarDate::addDays($from, $i);
        }

        return $out;
    }

    /**
     * @return array{from: string, to: string, dates: list<string>, rows: list<array{roomTypeId: int, totalRooms: int, days: list<array>}>}
     */
    public function forRange(int $hotelId, string $from, int $days): array
    {
        $dates = self::listDates($from, $days);
        $to = CalendarDate::addDays($from, $days);

        $rooms = $this->data->rooms($hotelId, false);
        $types = RoomType::query()->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id']);
        $demands = $this->data->demands($from, $to);
        $blocks = $this->data->blocks($from, $to);

        $rows = [];
        foreach ($types as $type) {
            $bestand = array_values(array_filter($rooms, fn ($r) => $r['roomTypeId'] === $type->id && Allocation::roomUsable($r)));
            $ids = array_column($bestand, 'id');
            $eigene = array_values(array_filter($demands, fn ($d) => $d['roomTypeId'] === $type->id));

            $daysOut = [];
            foreach ($dates as $tag) {
                $amTag = array_filter($eigene, fn ($d) => strcmp($d['checkIn'], $tag) <= 0 && strcmp($d['checkOut'], $tag) > 0);
                $blocked = count(array_filter($blocks, fn ($b) => strcmp($b['startDate'], $tag) <= 0 && strcmp($b['endDate'], $tag) > 0 && in_array($b['roomId'], $ids, true)));
                $assigned = count(array_filter($amTag, fn ($d) => $d['roomId'] !== null));

                $daysOut[] = [
                    'date' => $tag,
                    'assigned' => $assigned,
                    'unassigned' => count($amTag) - $assigned,
                    'blocked' => $blocked,
                    'free' => max(0, count($bestand) - count($amTag) - $blocked),
                    'arrivals' => count(array_filter($eigene, fn ($d) => $d['checkIn'] === $tag)),
                    'departures' => count(array_filter($eigene, fn ($d) => $d['checkOut'] === $tag)),
                ];
            }

            $rows[] = ['roomTypeId' => $type->id, 'totalRooms' => count($bestand), 'days' => $daysOut];
        }

        return ['from' => $from, 'to' => $to, 'dates' => $dates, 'rows' => $rows];
    }

    /** categoryHasRoom: Reicht der Bestand der Kategorie im ganzen Zeitraum? */
    public function categoryHasRoom(int $hotelId, int $roomTypeId, string $checkIn, string $checkOut): array
    {
        $nights = CalendarDate::nightsBetween($checkIn, $checkOut);

        if ($nights < 1) {
            return ['fits' => false, 'tightestDate' => $checkIn, 'free' => 0];
        }

        $snapshot = $this->forRange($hotelId, $checkIn, $nights);
        $row = collect($snapshot['rows'])->firstWhere('roomTypeId', $roomTypeId);

        if (! $row) {
            return ['fits' => false, 'tightestDate' => $checkIn, 'free' => 0];
        }

        $tight = null;
        foreach ($row['days'] as $day) {
            if ($tight === null || $day['free'] < $tight['free']) {
                $tight = $day;
            }
        }

        return ['fits' => ($tight['free'] ?? 0) >= 1, 'tightestDate' => $tight['date'] ?? null, 'free' => $tight['free'] ?? 0];
    }
}
