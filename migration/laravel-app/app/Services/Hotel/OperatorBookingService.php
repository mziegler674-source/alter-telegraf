<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\Allocation;
use App\Domain\Hotel\Availability;
use App\Domain\Hotel\BookingNumber;
use App\Domain\Hotel\GuestValidation;
use App\Domain\Hotel\RateCalendar;
use App\Domain\Hotel\Stay;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Admin\Hotel\RateCalendarController;
use App\Models\Hotel;
use App\Services\Channel\ChannelSync;
use Illuminate\Support\Facades\DB;

/**
 * Buchungen, die der Betrieb selbst erfasst (Telefon, E-Mail, vor Ort,
 * per Mail gemeldete Portalreservierungen) - nach lib/hotel/operator-booking.ts.
 *
 * Dieselbe Verfuegbarkeitsrechnung und dieselbe Zeilensperre wie die
 * oeffentliche Strecke. Bewusster Unterschied wie in der Quelle: Der Betrieb
 * darf eine Ueberbuchung ausdruecklich erzwingen; sie wird gekennzeichnet.
 * Wie in der Quelle ohne Zusatzpositionen (booking_extras) und ohne
 * Naechtigungsabgabe in extras_total.
 */
class OperatorBookingService
{
    public const OPERATOR_SOURCES = ['PHONE', 'EMAIL', 'WALK_IN', 'MANUAL', 'BOOKING_COM', 'EXPEDIA', 'AIRBNB', 'OTHER'];

    public const EXTERNAL_SOURCES = ['BOOKING_COM', 'EXPEDIA', 'AIRBNB', 'OTHER'];

    public function __construct(
        private readonly HotelData $data,
        private readonly InventoryService $inventory,
        private readonly ChannelSync $channel,
    ) {}

    public static function parse(array $raw): array
    {
        $source = Js::toJsString($raw['source'] ?? '');
        if (! in_array($source, self::OPERATOR_SOURCES, true)) {
            throw new HttpError(400, 'Bitte eine gültige Buchungsquelle wählen.');
        }

        $checkIn = Js::toJsString($raw['checkIn'] ?? '');
        $checkOut = Js::toJsString($raw['checkOut'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkIn) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $checkOut)) {
            throw new HttpError(400, 'Bitte Anreise und Abreise angeben.');
        }
        if (! CalendarDate::isValid($checkIn) || ! CalendarDate::isValid($checkOut)) {
            throw new HttpError(400, 'Die Datumsangaben sind ungültig.');
        }

        $nights = CalendarDate::nightsBetween($checkIn, $checkOut);
        if ($nights < 1) {
            throw new HttpError(400, 'Die Abreise muss nach der Anreise liegen.');
        }
        if ($nights > 365) {
            throw new HttpError(400, 'Bitte höchstens 365 Nächte erfassen.');
        }

        $adults = Js::toNumber($raw['adults'] ?? null);
        $children = Js::toNumber($raw['children'] ?? 0);
        if (! array_key_exists('adults', $raw)) {
            $adults = NAN;
        }
        if (! Js::isInteger($adults) || $adults < 1 || $adults > 20) {
            throw new HttpError(400, 'Die Anzahl der Erwachsenen ist ungültig.');
        }
        if (! Js::isInteger($children) || $children < 0 || $children > 20) {
            throw new HttpError(400, 'Die Anzahl der Kinder ist ungültig.');
        }

        $roomTypeId = array_key_exists('roomTypeId', $raw) ? Js::toNumber($raw['roomTypeId']) : NAN;
        if (! Js::isInteger($roomTypeId) || $roomTypeId < 1) {
            throw new HttpError(400, 'Bitte eine Zimmerart wählen.');
        }

        $bedType = Js::trim(Js::toJsString($raw['bedType'] ?? ''));
        if ($bedType !== '' && ! array_key_exists($bedType, Availability::BED_TYPE_LABELS)) {
            throw new HttpError(400, 'Die Bettart ist ungültig.');
        }

        $roomIdRaw = $raw['roomId'] ?? null;
        $roomId = $roomIdRaw === null || $roomIdRaw === '' ? null : Js::toNumber($roomIdRaw);
        if ($roomId !== null && (! Js::isInteger($roomId) || $roomId < 1)) {
            throw new HttpError(400, 'Das Zimmer ist ungültig.');
        }

        $g = is_array($raw['guest'] ?? null) ? $raw['guest'] : [];
        $input = [];
        foreach (['firstName', 'lastName', 'email', 'phone', 'street', 'postalCode', 'city', 'countryCode'] as $f) {
            $input[$f] = is_string($g[$f] ?? null) ? $g[$f] : null;
        }

        $errors = GuestValidation::validate($input, GuestValidation::REQUIRED_OPERATOR);
        $first = GuestValidation::firstError($errors);
        if ($first) {
            throw new HttpError(400, $first['message'], ['fieldErrors' => $errors, 'field' => $first['field']]);
        }

        $clean = GuestValidation::clean($input);
        $amountRaw = Js::trim(Js::toJsString($raw['totalAmount'] ?? ''));
        if ($amountRaw !== '') {
            try {
                Money::toCents(preg_replace('/,/', '.', $amountRaw, 1));
            } catch (\Throwable) {
                throw new HttpError(400, 'Der Betrag ist keine gültige Zahl.');
            }
        }

        $externalRef = Js::trim(Js::toJsString($raw['externalRef'] ?? ''));
        if (Js::length($externalRef) > 80) {
            throw new HttpError(400, 'Die externe Referenz ist zu lang.');
        }

        $or = fn ($v) => ($v ?? '') !== '' ? $v : null;

        return [
            'source' => $source,
            'externalRef' => $externalRef !== '' ? $externalRef : null,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'adults' => (int) $adults,
            'children' => (int) $children,
            'breakfast' => ($raw['breakfast'] ?? null) === true,
            'roomTypeId' => (int) $roomTypeId,
            'bedType' => $bedType !== '' ? $bedType : null,
            'roomId' => $roomId === null ? null : (int) $roomId,
            'guest' => [
                'firstName' => $clean['firstName'], 'lastName' => $clean['lastName'], 'email' => $or($clean['email']), 'phone' => $or($clean['phone']),
                'street' => $or($clean['street']), 'postalCode' => $or($clean['postalCode']), 'city' => $or($clean['city']), 'countryCode' => $or($clean['countryCode']),
            ],
            'totalAmount' => $amountRaw !== '' ? (string) preg_replace('/,/', '.', $amountRaw, 1) : null,
            'note' => Js::trim(Js::toJsString($raw['note'] ?? '')) ?: null,
            'allowOverbooking' => ($raw['allowOverbooking'] ?? null) === true,
        ];
    }

    public function create(array $in): array
    {
        $hotel = Hotel::query()->orderBy('id')->first() ?? throw new HttpError(409, 'Bitte zuerst die Hotel-Stammdaten speichern.');
        $nights = CalendarDate::nightsBetween($in['checkIn'], $in['checkOut']);
        $persons = $in['adults'] + $in['children'];

        $roomType = DB::table('room_types')->where('id', $in['roomTypeId'])->where('hotel_id', $hotel->id)->first() ?? throw new HttpError(400, 'Unbekannte Zimmerart.');

        if ($roomType->max_occupancy < $persons) {
            throw new HttpError(400, "{$roomType->name} ist für höchstens {$roomType->max_occupancy} Person(en) ausgelegt.");
        }

        $externalChannel = $in['externalRef'] && in_array($in['source'], self::EXTERNAL_SOURCES, true) ? $in['source'] : null;

        if ($externalChannel) {
            $dup = DB::table('bookings')->where('external_channel', $externalChannel)->where('external_booking_id', $in['externalRef'])->value('booking_number');
            if ($dup) {
                throw new HttpError(409, "Diese externe Referenz ist bereits als Buchung {$dup} erfasst.");
            }
        }

        $context = $this->data->pricingContext($hotel->id);
        $rows = $this->data->ratePriceRows($context['ratePlan']->id, $in['checkIn'], $in['checkOut']);
        $nightPrices = RateCalendar::resolveNightPrices(CalendarDate::stayNights($in['checkIn'], $in['checkOut']), $rows, $in['roomTypeId'], $persons);

        $breakfastShare = '0.00';
        $discount = '0.00';

        if ($in['totalAmount']) {
            $total = Money::fromCents(Money::toCents($in['totalAmount']));
            $roomsShare = $total;
            $nightPrices = null;
        } else {
            if (! $nightPrices) {
                throw new HttpError(400, "Für {$roomType->name} und {$persons} Person(en) ist für diesen Zeitraum kein Preis hinterlegt. Bitte einen Betrag angeben.");
            }

            $offer = Stay::quote([
                'nights' => $nights, 'nightPrices' => $nightPrices, 'persons' => $persons, 'adults' => $in['adults'], 'children' => $in['children'],
                'breakfast' => $in['breakfast'], 'breakfastPrice' => $context['breakfast'] ? (string) $context['breakfast']->getRawOriginal('price') : null,
                'promotions' => $context['promotions'], 'roomTypeId' => $in['roomTypeId'], 'ratePlanId' => $context['ratePlan']->id,
                'checkIn' => $in['checkIn'], 'checkOut' => $in['checkOut'], 'bookedOn' => RateCalendarController::today($hotel),
            ]);

            $total = $offer['totals']['total'];
            $roomsShare = $offer['totals']['roomsTotal'];
            $breakfastShare = $offer['totals']['breakfastTotal'];
            $discount = $offer['totals']['discountTotal'];
        }

        $place = $this->inventory->categoryHasRoom($hotel->id, $in['roomTypeId'], $in['checkIn'], $in['checkOut']);

        if (! $place['fits'] && ! $in['allowOverbooking']) {
            throw new HttpError(409, "{$roomType->name} ist am {$place['tightestDate']} ausgebucht. Erfassung nur mit ausdrücklicher Überbuchung möglich.");
        }

        $result = DB::transaction(function () use ($hotel, $in, $roomType, $context, $total, $roomsShare, $breakfastShare, $discount, $place, $externalChannel, $nights, $persons, $nightPrices) {
            Hotel::query()->lockedForBooking($hotel->id)->first();

            $rooms = $this->data->rooms($hotel->id, false);
            $demands = $this->data->demands($in['checkIn'], $in['checkOut']);
            $blocks = $this->data->blocks($in['checkIn'], $in['checkOut']);

            if (! $in['allowOverbooking']) {
                $free = Allocation::availableForRequest($rooms, $demands, $blocks, [
                    'roomTypeId' => $in['roomTypeId'], 'persons' => $persons, 'bedType' => $in['bedType'], 'checkIn' => $in['checkIn'], 'checkOut' => $in['checkOut'],
                ]);
                if ($free < 1) {
                    throw new HttpError(409, "{$roomType->name} ist im gewählten Zeitraum nicht mehr verfügbar.");
                }
            }

            $now = HotelAdmin::now();
            $guestId = $in['guest']['email'] ? DB::table('guests')->where('email', $in['guest']['email'])->orderBy('id')->value('id') : null;
            $guestId ??= DB::table('guests')->insertGetId([
                'first_name' => $in['guest']['firstName'], 'last_name' => $in['guest']['lastName'], 'email' => $in['guest']['email'],
                'phone' => $in['guest']['phone'], 'street' => $in['guest']['street'], 'postal_code' => $in['guest']['postalCode'],
                'city' => $in['guest']['city'], 'country_code' => $in['guest']['countryCode'], 'created_at' => $now,
            ]);

            $notes = [];
            if ($in['totalAmount']) {
                $notes[] = "Manuell vorgegebener Gesamtbetrag: {$total}.";
            }
            if (! $place['fits']) {
                $notes[] = "Bewusste Überbuchung: Am {$place['tightestDate']} war die Kategorie bereits voll belegt.";
            }
            if ($in['note']) {
                $notes[] = $in['note'];
            }

            $bookingId = null;
            $number = null;
            for ($attempt = 0; $attempt < 5 && ! $bookingId; $attempt++) {
                try {
                    $number = BookingNumber::generate();
                    $bookingId = (int) DB::table('bookings')->insertGetId([
                        'hotel_id' => $hotel->id, 'booking_number' => $number, 'guest_id' => $guestId, 'status' => 'CONFIRMED', 'source' => $in['source'],
                        'external_channel' => $externalChannel, 'external_booking_id' => $externalChannel ? $in['externalRef'] : null,
                        'check_in' => $in['checkIn'], 'check_out' => $in['checkOut'], 'adults' => $in['adults'], 'children' => $in['children'],
                        'currency' => $hotel->currency, 'rooms_total' => $roomsShare, 'extras_total' => $breakfastShare, 'discount_total' => $discount,
                        'total_amount' => $total, 'payment_status' => 'NOT_REQUIRED', 'payment_method' => 'PAY_AT_HOTEL',
                        'internal_note' => $notes !== [] ? implode(' ', $notes) : null, 'created_at' => $now,
                    ]);
                } catch (\Illuminate\Database\QueryException $e) {
                    if ($attempt === 4) {
                        throw $e;
                    }
                }
            }

            $positionId = (int) DB::table('booking_rooms')->insertGetId([
                'booking_id' => $bookingId, 'room_type_id' => $roomType->id, 'rate_plan_id' => $context['ratePlan']->id, 'bed_type' => $in['bedType'],
                'check_in' => $in['checkIn'], 'check_out' => $in['checkOut'], 'adults' => $in['adults'], 'children' => $in['children'],
                'pricing_mode_snapshot' => $roomType->pricing_mode, 'meal_plan_snapshot' => $in['breakfast'] ? 'BREAKFAST' : 'ROOM_ONLY',
                'total_amount' => $roomsShare, 'guest_name' => "{$in['guest']['firstName']} {$in['guest']['lastName']}",
            ]);

            // Preis je Nacht einfrieren: Tagespreis oder gleichmaessig verteilt (Rest auf die letzte Nacht).
            $cents = Money::toCents($roomsShare);
            $base = intdiv($cents, $nights);
            $rest = $cents - $base * $nights;
            for ($i = 0; $i < $nights; $i++) {
                DB::table('booking_room_nights')->insert([
                    'booking_room_id' => $positionId, 'date' => CalendarDate::addDays($in['checkIn'], $i),
                    'amount' => $nightPrices[$i]['amount'] ?? Money::fromCents($i === $nights - 1 ? $base + $rest : $base),
                    'occupancy_snapshot' => $persons,
                ]);
            }

            DB::table('booking_room_guests')->insert(['booking_room_id' => $positionId, 'guest_id' => $guestId, 'is_primary' => true, 'is_child' => false]);

            $roomNumber = null;
            if ($in['roomId'] !== null) {
                $room = collect($rooms)->firstWhere('id', $in['roomId']) ?? throw new HttpError(400, 'Das gewählte Zimmer existiert nicht.');
                $problem = Allocation::assignmentProblem($room, [
                    'key' => (string) $positionId, 'roomTypeId' => (int) $roomType->id, 'persons' => $persons, 'bedType' => $in['bedType'],
                    'roomId' => null, 'checkIn' => $in['checkIn'], 'checkOut' => $in['checkOut'],
                ], $demands, $blocks);

                if ($problem) {
                    throw new HttpError(409, "Zimmer {$room['number']} lässt sich dieser Buchung nicht zuweisen ({$problem['kind']}).");
                }

                DB::table('booking_rooms')->where('id', $positionId)->update(['room_id' => $room['id']]);
                $roomNumber = $room['number'];
            }

            return ['bookingId' => $bookingId, 'bookingNumber' => $number, 'roomNumber' => $roomNumber];
        });

        $this->channel->enqueueAvailabilityForBooking($result['bookingId']);

        return [
            'bookingId' => $result['bookingId'],
            'bookingNumber' => $result['bookingNumber'],
            'totalAmount' => $total,
            'overbooked' => ! $place['fits'],
            'assignedRoomNumber' => $result['roomNumber'],
            'warning' => ! $place['fits'] ? "Diese Buchung ist eine Überbuchung: Am {$place['tightestDate']} war die Kategorie voll belegt." : null,
        ];
    }
}
