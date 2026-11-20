<?php

namespace Tests\Feature\Hotel;

use App\Domain\Support\CalendarDate;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use Database\Seeders\HotelSeeder;

/**
 * Gemeinsame Helfer der Buchungstests. Alle Gastdaten sind kuenstlich,
 * E-Mail-Adressen auf .invalid (nie zustellbar).
 */
trait HotelTestHelpers
{
    protected function seedHotel(): Hotel
    {
        $this->seed(HotelSeeder::class);

        return Hotel::query()->sole();
    }

    /** Ein Tag relativ zu heute im Kalender des Hotels. */
    protected static function day(int $offset): string
    {
        return CalendarDate::addDays(CalendarDate::today('Europe/Vienna'), $offset);
    }

    /**
     * Zeitraum ab heute+$offset mit $nights Naechten, der NICHT ueber einen
     * Satzwechsel der Kurtaxe (01.01.2027) reicht.
     *
     * @return array{string, string}
     */
    protected static function sameYearRange(int $offset, int $nights): array
    {
        $in = self::day($offset);
        $out = CalendarDate::addDays($in, $nights);

        if (strcmp($in, '2027-01-01') < 0 && strcmp($out, '2027-01-01') > 0) {
            $in = '2027-01-05';
            $out = CalendarDate::addDays($in, $nights);
        }

        return [$in, $out];
    }

    protected function type(string $code): RoomType
    {
        return RoomType::query()->where('code', $code)->sole();
    }

    /** Sperrt alle Zimmer der Kategorie bis auf $keep im Zeitraum. */
    protected function leaveRooms(string $typeCode, int $keep, string $from, string $to): void
    {
        $rooms = Room::query()->where('room_type_id', $this->type($typeCode)->id)->orderBy('id')->get();

        foreach ($rooms->slice($keep) as $room) {
            RoomBlock::create(['room_id' => $room->id, 'start_date' => $from, 'end_date' => $to, 'reason' => 'MAINTENANCE']);
        }
    }

    protected static function guest(string $email = 'gast@test.invalid', array $override = []): array
    {
        return [
            'firstName' => 'Erika',
            'lastName' => 'Musterfrau',
            'email' => $email,
            'phone' => '+43 664 1234567',
            'street' => 'Teststraße 1',
            'postalCode' => '8010',
            'city' => 'Graz',
            'countryCode' => 'AT',
            'message' => null,
            ...$override,
        ];
    }

    protected function bookingPayload(string $typeCode, string $checkIn, string $checkOut, array $override = []): array
    {
        return [
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'adults' => 1,
            'children' => 0,
            'breakfast' => false,
            'roomTypeId' => $this->type($typeCode)->id,
            'bedType' => $typeCode === 'EZ' ? 'EINZELBETT' : 'DOPPELBETT',
            'guest' => self::guest(),
            'acceptedTerms' => true,
            'acceptedPrivacy' => true,
            ...$override,
        ];
    }
}
