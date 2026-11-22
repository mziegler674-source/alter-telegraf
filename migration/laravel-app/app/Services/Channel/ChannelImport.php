<?php

namespace App\Services\Channel;

use App\Domain\Hotel\BookingNumber;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use App\Http\Admin\HotelAdmin;
use App\Models\Hotel;
use App\Services\Hotel\InventoryService;
use Illuminate\Support\Facades\DB;

/**
 * Uebernahme externer Reservierungen - nach lib/hotel/channel/import.ts.
 * Externe Eingaben werden wie Fremdeingaben geprueft. Idempotenz ueber
 * (externalChannel, externalBookingId).
 */
class ChannelImport
{
    private const SOURCES = ['WEBSITE', 'PHONE', 'EMAIL', 'WALK_IN', 'MANUAL', 'BOOKING_COM', 'EXPEDIA', 'AIRBNB', 'OTHER'];

    public function __construct(private readonly InventoryService $inventory) {}

    /** @return list<string> */
    public static function validate(array $e): array
    {
        $problems = [];
        $str = fn ($v) => is_string($v) ? $v : '';

        if (Js::trim($str($e['externalRef'] ?? null)) === '') {
            $problems[] = 'Die externe Referenz fehlt.';
        }
        if (Js::trim($str($e['externalRoomTypeId'] ?? null)) === '') {
            $problems[] = 'Die externe Zimmerart fehlt.';
        }

        $in = $str($e['checkIn'] ?? null);
        $out = $str($e['checkOut'] ?? null);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $in) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $out)) {
            $problems[] = 'Anreise oder Abreise sind kein gültiges Datum.';
        } else {
            $nights = CalendarDate::isValid($in) && CalendarDate::isValid($out) ? CalendarDate::nightsBetween($in, $out) : 0;
            if ($nights < 1) {
                $problems[] = 'Die Abreise muss nach der Anreise liegen.';
            }
            if ($nights > 365) {
                $problems[] = 'Der Aufenthalt ist unplausibel lang.';
            }
        }

        $adults = $e['adults'] ?? null;
        if (! Js::isInteger($adults) || $adults < 1 || $adults > 20) {
            $problems[] = 'Die Anzahl der Erwachsenen ist ungültig.';
        }
        $children = $e['children'] ?? 0;
        if (! Js::isInteger($children) || $children < 0 || $children > 20) {
            $problems[] = 'Die Anzahl der Kinder ist ungültig.';
        }
        if (Js::trim($str($e['guest']['lastName'] ?? null)) === '') {
            $problems[] = 'Der Gastname fehlt.';
        }
        if (! in_array($e['status'] ?? null, ['NEW', 'MODIFIED', 'CANCELLED'], true)) {
            $problems[] = 'Der Status der Reservierung ist unbekannt.';
        }
        if (array_key_exists('totalAmount', $e) && $e['totalAmount'] !== null) {
            try {
                Money::toCents($e['totalAmount']);
            } catch (\Throwable) {
                $problems[] = 'Der Betrag ist keine gültige Zahl.';
            }
        }

        return $problems;
    }

    private static function distribute(int $total, int $nights): array
    {
        $base = intdiv($total, $nights) - (($total % $nights !== 0 && $total < 0) ? 1 : 0);
        $rest = $total - $base * $nights;

        return array_map(fn ($i) => $i === $nights - 1 ? $base + $rest : $base, range(0, $nights - 1));
    }

    private static function guestFor(array $g, string $provider): int
    {
        $email = Js::lower(Js::trim((string) ($g['email'] ?? ''))) ?: null;

        if ($email) {
            $id = DB::table('guests')->where('email', $email)->orderBy('id')->value('id');
            if ($id) {
                return (int) $id;
            }
        }

        $country = Js::slice(Js::upper(Js::trim((string) ($g['countryCode'] ?? ''))), 2);

        return (int) DB::table('guests')->insertGetId([
            'first_name' => Js::trim((string) ($g['firstName'] ?? '')) ?: 'Gast',
            'last_name' => Js::trim((string) $g['lastName']),
            'email' => $email,
            'phone' => Js::trim((string) ($g['phone'] ?? '')) ?: null,
            'country_code' => $country !== '' ? $country : null,
            'notes' => "Angelegt über den Vertriebskanal {$provider}.",
            'created_at' => HotelAdmin::now(),
        ]);
    }

    /** @return array{status: string, bookingId: ?int, bookingNumber: ?string, overbooked: bool, jobId: ?int, message: ?string} */
    public function import(string $provider, array $e, bool $recordJob = true): array
    {
        $log = fn (array $in) => $recordJob ? ChannelSync::enqueueJob($provider, $in) : null;
        $result = fn (string $status, ?int $id, ?string $number, bool $over, ?int $job, ?string $msg) => [
            'status' => $status, 'bookingId' => $id, 'bookingNumber' => $number, 'overbooked' => $over, 'jobId' => $job, 'message' => $msg,
        ];

        $problems = self::validate($e);
        if ($problems !== []) {
            $job = $log(['direction' => 'INBOUND', 'operation' => 'BOOKING_IMPORT', 'status' => 'FAILED', 'externalRef' => $e['externalRef'] ?? null,
                'messageId' => $e['messageId'] ?? null, 'lastError' => implode(' ', $problems)]);

            return $result('NEEDS_MAPPING', null, null, false, $job, implode(' ', $problems));
        }

        $hotel = Hotel::query()->orderBy('id')->first();
        if (! $hotel) {
            throw new HttpError(503, 'Es sind keine Hotel-Stammdaten vorhanden.');
        }

        $mapping = DB::table('channel_mappings')->where('provider', $provider)->where('external_room_type_id', $e['externalRoomTypeId'])->first();

        if (! $mapping || $mapping->sync_status !== 'CONFIRMED') {
            $reason = $mapping
                ? "Die Zuordnung der externen Zimmerart „{$e['externalRoomTypeId']}“ ist nicht bestätigt."
                : "Für die externe Zimmerart „{$e['externalRoomTypeId']}“ ist keine Zuordnung hinterlegt.";
            $job = $log(['direction' => 'INBOUND', 'operation' => 'BOOKING_IMPORT', 'status' => 'NEEDS_MAPPING', 'externalRef' => $e['externalRef'],
                'messageId' => $e['messageId'] ?? null, 'lastError' => $reason, 'payload' => [
                    'externalRoomTypeId' => $e['externalRoomTypeId'], 'externalRatePlanId' => $e['externalRatePlanId'] ?? null,
                    'checkIn' => $e['checkIn'], 'checkOut' => $e['checkOut'], 'adults' => $e['adults'], 'children' => $e['children'] ?? 0,
                    'guestLastName' => $e['guest']['lastName'],
                ]]);

            return $result('NEEDS_MAPPING', null, null, false, $job, $reason);
        }

        $source = in_array($e['source'] ?? null, self::SOURCES, true) ? $e['source'] : 'OTHER';
        $existing = DB::table('bookings')->where('external_channel', $provider)->where('external_booking_id', $e['externalRef'])->orderBy('id')->first();

        if ($e['status'] === 'CANCELLED') {
            if (! $existing) {
                $reason = 'Storno zu einer Reservierung, die hier nicht bekannt ist.';
                $job = $log(['direction' => 'INBOUND', 'operation' => 'BOOKING_CANCEL', 'status' => 'ATTENTION', 'externalRef' => $e['externalRef'],
                    'messageId' => $e['messageId'] ?? null, 'lastError' => $reason]);

                return $result('UNKNOWN_REFERENCE', null, null, false, $job, $reason);
            }

            if ($existing->status !== 'CANCELLED') {
                $now = HotelAdmin::now();
                DB::table('bookings')->where('id', $existing->id)->update(['status' => 'CANCELLED', 'cancelled_at' => $now, 'updated_at' => $now]);
            }

            $job = $log(['direction' => 'INBOUND', 'operation' => 'BOOKING_CANCEL', 'status' => 'DONE', 'bookingId' => $existing->id,
                'externalRef' => $e['externalRef'], 'messageId' => $e['messageId'] ?? null]);

            return $result('CANCELLED', (int) $existing->id, $existing->booking_number, false, $job, null);
        }

        if ($existing && $e['status'] === 'NEW') {
            $job = $log(['direction' => 'INBOUND', 'operation' => 'BOOKING_IMPORT', 'status' => 'DONE', 'bookingId' => $existing->id,
                'externalRef' => $e['externalRef'], 'messageId' => $e['messageId'] ?? null, 'lastError' => 'Bereits bekannt – es wurde keine zweite Buchung angelegt.']);

            return $result('DUPLICATE', (int) $existing->id, $existing->booking_number, false, $job, 'Diese Reservierung war bereits bekannt.');
        }

        $nights = CalendarDate::nightsBetween($e['checkIn'], $e['checkOut']);
        $children = (int) ($e['children'] ?? 0);
        $persons = (int) $e['adults'] + $children;
        $totalCents = Js::truthy($e['totalAmount'] ?? null) ? Money::toCents($e['totalAmount']) : 0;
        $room = $this->inventory->categoryHasRoom($hotel->id, (int) $mapping->room_type_id, $e['checkIn'], $e['checkOut']);
        $over = ! $room['fits'];
        $total = Money::fromCents($totalCents);
        $guestName = Js::trim(($e['guest']['firstName'] ?? '').' '.$e['guest']['lastName']);

        $done = DB::transaction(function () use ($hotel, $mapping, $e, $provider, $existing, $over, $room, $nights, $children, $persons, $totalCents, $total, $guestName, $source) {
            Hotel::query()->whereKey($hotel->id)->lockForUpdate()->first(['id']);

            $roomType = DB::table('room_types')->where('id', $mapping->room_type_id)->first();
            if (! $roomType) {
                throw new HttpError(409, 'Die zugeordnete Zimmerart existiert nicht mehr.');
            }
            $ratePlan = $mapping->rate_plan_id ? DB::table('rate_plans')->where('id', $mapping->rate_plan_id)->first() : null;
            $guestId = self::guestFor($e['guest'], $provider);
            $note = $over ? "Überbuchung: Am {$room['tightestDate']} war die Kategorie bereits voll belegt." : null;
            $now = HotelAdmin::now();
            $amounts = self::distribute($totalCents, $nights);

            if ($existing) {
                DB::table('bookings')->where('id', $existing->id)->update([
                    'status' => $existing->status === 'CANCELLED' ? 'CONFIRMED' : $existing->status,
                    'check_in' => $e['checkIn'], 'check_out' => $e['checkOut'], 'adults' => $e['adults'], 'children' => $children,
                    'rooms_total' => $total, 'total_amount' => $total, 'internal_note' => $note, 'updated_at' => $now,
                ]);

                foreach (DB::table('booking_rooms')->where('booking_id', $existing->id)->orderBy('id')->pluck('id') as $positionId) {
                    DB::table('booking_rooms')->where('id', $positionId)->update([
                        'room_type_id' => $mapping->room_type_id, 'rate_plan_id' => $mapping->rate_plan_id, 'room_id' => null,
                        'check_in' => $e['checkIn'], 'check_out' => $e['checkOut'], 'adults' => $e['adults'], 'children' => $children,
                        'total_amount' => $total, 'guest_name' => $guestName,
                    ]);
                    DB::table('booking_room_nights')->where('booking_room_id', $positionId)->delete();
                    for ($i = 0; $i < $nights; $i++) {
                        DB::table('booking_room_nights')->insert(['booking_room_id' => $positionId, 'date' => CalendarDate::addDays($e['checkIn'], $i),
                            'amount' => Money::fromCents($amounts[$i]), 'occupancy_snapshot' => $persons]);
                    }
                }

                return ['id' => (int) $existing->id, 'number' => $existing->booking_number, 'new' => false];
            }

            $bookingId = null;
            $number = null;
            for ($attempt = 0; $attempt < 5 && ! $bookingId; $attempt++) {
                try {
                    $number = BookingNumber::generate();
                    $bookingId = (int) DB::table('bookings')->insertGetId([
                        'hotel_id' => $hotel->id, 'booking_number' => $number, 'guest_id' => $guestId, 'status' => 'CONFIRMED', 'source' => $source,
                        'external_channel' => $provider, 'external_booking_id' => $e['externalRef'], 'check_in' => $e['checkIn'], 'check_out' => $e['checkOut'],
                        'adults' => $e['adults'], 'children' => $children,
                        'currency' => Js::upper(Js::trim((string) ($e['currency'] ?? ''))) ?: $hotel->currency,
                        'rooms_total' => $total, 'extras_total' => '0.00', 'discount_total' => '0.00', 'total_amount' => $total,
                        'payment_status' => 'NOT_REQUIRED', 'payment_method' => 'PAY_AT_HOTEL', 'guest_message' => $e['note'] ?? null,
                        'internal_note' => $note, 'created_at' => $now,
                    ]);
                } catch (\Illuminate\Database\QueryException $ex) {
                    if ($attempt === 4) {
                        throw $ex;
                    }
                }
            }

            $positionId = (int) DB::table('booking_rooms')->insertGetId([
                'booking_id' => $bookingId, 'room_type_id' => $mapping->room_type_id, 'rate_plan_id' => $mapping->rate_plan_id, 'bed_type' => null,
                'check_in' => $e['checkIn'], 'check_out' => $e['checkOut'], 'adults' => $e['adults'], 'children' => $children,
                'pricing_mode_snapshot' => $roomType->pricing_mode, 'meal_plan_snapshot' => $ratePlan->meal_plan ?? 'ROOM_ONLY',
                'total_amount' => $total, 'guest_name' => $guestName, 'note' => "Reservierung {$e['externalRef']} aus Kanal {$provider}.",
            ]);

            for ($i = 0; $i < $nights; $i++) {
                DB::table('booking_room_nights')->insert(['booking_room_id' => $positionId, 'date' => CalendarDate::addDays($e['checkIn'], $i),
                    'amount' => Money::fromCents($amounts[$i]), 'occupancy_snapshot' => $persons]);
            }

            DB::table('booking_room_guests')->insert(['booking_room_id' => $positionId, 'guest_id' => $guestId, 'is_primary' => true, 'is_child' => false]);

            return ['id' => $bookingId, 'number' => $number, 'new' => true];
        });

        $job = $log(['direction' => 'INBOUND', 'operation' => $done['new'] ? 'BOOKING_IMPORT' : 'BOOKING_CHANGE', 'status' => $over ? 'ATTENTION' : 'DONE',
            'bookingId' => $done['id'], 'externalRef' => $e['externalRef'], 'messageId' => $e['messageId'] ?? null,
            'lastError' => $over ? "Überbuchung: Am {$room['tightestDate']} war die Kategorie bereits voll belegt. Bitte Zimmer prüfen." : null]);

        return $result($done['new'] ? 'CREATED' : 'UPDATED', $done['id'], $done['number'], $over, $job, $over ? 'Die Kategorie war im Zeitraum bereits voll belegt.' : null);
    }
}
