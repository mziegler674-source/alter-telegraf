<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\Availability;
use App\Domain\Hotel\BookingNumber;
use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\Consent;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Money;
use App\Events\Hotel\BookingPlaced;
use App\Exceptions\HttpError;
use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomNight;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\RoomType;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Online-Buchung - uebertragen aus createBooking()/speichereBuchung() in
 * lib/hotel/booking-service.ts. Fachlicher Ablauf unveraendert.
 *
 * DOPPELBUCHUNGSSCHUTZ (siehe docs/BOOKING_CONCURRENCY.md):
 *   1. Transaktion mit Isolationsstufe READ COMMITTED.
 *   2. Erste Anweisung: SELECT ... FOR UPDATE auf die Hotelzeile. Das ist
 *      eine exklusive Zeilensperre bis COMMIT/ROLLBACK und serialisiert
 *      alle Buchungsversuche des Hauses - wie der Schreibzugriff auf
 *      hotel.updatedAt in der Quelle.
 *   3. Unter der Sperre wird die Verfuegbarkeit vollstaendig NEU berechnet
 *      (READ COMMITTED: jede Abfrage sieht alle bis dahin festgeschriebenen
 *      Buchungen). Ein konkurrierender Versuch ist entweder schon
 *      festgeschrieben und damit sichtbar, oder er wartet auf die Sperre.
 *   4. Erst dann wird geschrieben; Fehler -> vollstaendiger Rollback.
 */
class BookingService
{
    /** Zeitfenster, in dem ein erneutes Absenden als Wiederholung gilt. */
    public const DUPLICATE_WINDOW_MINUTES = 10;

    /** Versuche bei einem Deadlock/Serialisierungsfehler der Datenbank. */
    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly HotelData $data,
        private readonly StaySearchService $search,
        private readonly GuaranteeService $guarantee,
    ) {}

    /**
     * @param array{
     *   stay: array, roomTypeId: int, bedType: string, guest: array,
     *   acceptedTerms: bool, acceptedPrivacy: bool, cardSetupRef?: ?string,
     *   expectedTotal?: ?string, acceptedPolicyHash?: ?string
     * } $input
     */
    public function create(array $input): array
    {
        $result = $this->store($input);
        $bookingId = $result['bookingId'];
        unset($result['bookingId']);

        // Reihenfolge wie in der Quelle: Die Buchung ist festgeschrieben, erst
        // danach geht die Bestaetigung hinaus (auch bei einer erkannten
        // Wiederholung). Ein Fehler beim Versand gefaehrdet sie nicht mehr.
        $confirmationMail = null;

        try {
            $confirmationMail = app(\App\Services\Mail\Notifications::class)->sendHotelBookingConfirmation($bookingId)['status'] ?? null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Booking confirmation mail error: '.$e->getMessage());
        }

        // Die Buchung ist bestaetigt. Ob ein Vertriebskanal davon erfaehrt, ist
        // eine getrennte Frage: Auftrag in sync_jobs (wirft nie).
        app(\App\Services\Channel\ChannelSync::class)->enqueueAvailabilityForBooking($bookingId);

        event(new BookingPlaced($bookingId, $result['duplicate']));

        return [...$result, 'confirmationMail' => $confirmationMail];
    }

    private function store(array $input): array
    {
        if (! ($input['acceptedTerms'] ?? false) || ! ($input['acceptedPrivacy'] ?? false)) {
            throw new HttpError(400, 'Bitte bestätigen Sie die Buchungsbedingungen und die Datenschutzerklärung.');
        }

        if (! in_array($input['bedType'], Availability::BED_TYPES, true)) {
            throw new HttpError(400, 'Bitte eine gültige Bettart wählen.');
        }

        $stay = $input['stay'];
        $hotel = $this->data->requireHotel();

        StaySearchService::assertNotInPast($stay['checkIn'], $hotel->timezone);

        $nights = CalendarDate::nightsBetween($stay['checkIn'], $stay['checkOut']);
        $persons = $stay['adults'] + $stay['children'];
        $context = $this->data->pricingContext($hotel->id);

        // Ob eine Karte verlangt wird, entscheidet der Rate Plan. Geprueft
        // wird VOR der Buchung; schlaegt das fehl, entsteht keine.
        $card = $this->guarantee->requirement($context['ratePlan']->id)['required']
            ? $this->guarantee->verifyCardSetup((string) ($input['cardSetupRef'] ?? ''), $input['guest']['email'])
            : null;

        return $this->lockedTransaction(function () use ($input, $stay, $hotel, $nights, $persons, $context, $card) {
            // (2) Exklusive Sperre der Hotelzeile bis zum Ende der Transaktion.
            Hotel::query()->lockedForBooking($hotel->id)->first();

            // (3) Verfuegbarkeit und Preis unter der Sperre neu berechnen.
            $fresh = $this->search->search($stay);
            $offer = collect($fresh['offers'])->firstWhere('roomTypeId', $input['roomTypeId']);

            if ($offer === null) {
                throw new HttpError(409, 'Diese Zimmerart ist für den gewählten Zeitraum nicht mehr verfügbar.');
            }

            if (collect($offer['bedTypes'])->firstWhere('bedType', $input['bedType']) === null) {
                throw new HttpError(409, 'Diese Bettart ist für den gewählten Zeitraum nicht mehr verfügbar.');
            }

            // Preis ausschliesslich aus der Serverberechnung.
            $totals = $offer['totals'];

            $this->assertExpectedTotal($input['expectedTotal'] ?? null, $totals, $offer);

            $guestData = $input['guest'];
            $guest = Guest::query()->where('email', $guestData['email'])->orderBy('id')->first()
                ?? Guest::create([
                    'first_name' => $guestData['firstName'],
                    'last_name' => $guestData['lastName'],
                    'email' => $guestData['email'],
                    'phone' => $guestData['phone'],
                    'street' => $guestData['street'],
                    'postal_code' => $guestData['postalCode'],
                    'city' => $guestData['city'],
                    'country_code' => $guestData['countryCode'],
                ]);

            $roomType = RoomType::query()->where('id', $input['roomTypeId'])->where('hotel_id', $hotel->id)->first();

            if ($roomType === null) {
                throw new HttpError(400, 'Unbekannte Zimmerart.');
            }

            // Doppeltes Absenden: dieselbe Buchung zurueckgeben statt einer zweiten.
            $duplicate = $this->recentDuplicate($hotel->id, $guest->id, $stay);

            if ($duplicate !== null) {
                return $this->duplicateResponse($duplicate, $input, $stay, $nights, $roomType, $offer);
            }

            if ($card !== null) {
                $this->guarantee->assertCardNotReused($card['methodRef'], HotelData::BLOCKING_STATUSES, $this->data);
            }

            $now = self::isoNow();

            // Stornobedingungen zum Buchungszeitpunkt einfrieren.
            $snapshot = $context['cancellationPolicy']
                ? Cancellation::buildSnapshot($context['cancellationPolicy'], $stay['checkIn'], $now)
                : null;

            if ($snapshot !== null && ! empty($input['acceptedPolicyHash'])) {
                $current = Consent::hashPolicyText($snapshot['text']);

                if (mb_strtolower($input['acceptedPolicyHash']) !== $current) {
                    throw new HttpError(409, 'Die Stornobedingungen haben sich geändert, seit sie Ihnen angezeigt wurden. Bitte lesen und bestätigen Sie den neuen Stand.', [
                        'policyChanged' => true,
                        'cancellation' => ['name' => $snapshot['name'], 'text' => $snapshot['text']],
                        'policyHash' => $current,
                    ]);
                }
            }

            $consent = $snapshot !== null
                ? Consent::buildRecord($input['acceptedTerms'], $input['acceptedPrivacy'], $snapshot['code'], $snapshot['version'], $snapshot['text'], $input['acceptedPolicyHash'] ?? null, $now)
                : null;

            if ($snapshot !== null && $consent !== null) {
                $snapshot['consent'] = $consent;
            }

            $booking = $this->insertBookingWithUniqueNumber([
                'hotel_id' => $hotel->id,
                'guest_id' => $guest->id,
                // Verfuegbarkeit, Bettart und Preis sind serverseitig geprueft:
                // verbindlich und sofort bestaetigt (wie in der Quelle).
                'status' => 'CONFIRMED',
                'source' => 'WEBSITE',
                'check_in' => $stay['checkIn'],
                'check_out' => $stay['checkOut'],
                'adults' => $stay['adults'],
                'children' => $stay['children'],
                'currency' => $hotel->currency,
                'rooms_total' => $totals['roomsTotal'],
                // Fruehstueck UND Abgabe; Aufschluesselung in booking_extras.
                'extras_total' => Money::fromCents(Money::toCents($totals['breakfastTotal']) + Money::toCents($totals['cityTaxTotal'])),
                'discount_total' => $totals['discountTotal'],
                'total_amount' => $totals['total'],
                'payment_status' => $card ? 'VERIFIED' : 'NOT_REQUIRED',
                'payment_method' => $card ? 'CARD_GUARANTEE' : 'PAY_AT_HOTEL',
                'payment_provider' => $card ? $this->guarantee->providerName() : null,
                'payment_customer_ref' => $card['customerRef'] ?? null,
                'payment_method_ref' => $card['methodRef'] ?? null,
                'card_brand' => $card['cardBrand'] ?? null,
                'card_last4' => $card['cardLast4'] ?? null,
                'payment_authorized_at' => $card ? now() : null,
                'cancellation_policy_snapshot' => $snapshot,
                'guest_message' => $guestData['message'],
            ]);

            $bookingRoom = BookingRoom::create([
                'booking_id' => $booking->id,
                'room_type_id' => $roomType->id,
                'rate_plan_id' => $context['ratePlan']->id,
                'bed_type' => $input['bedType'],
                'check_in' => $stay['checkIn'],
                'check_out' => $stay['checkOut'],
                'adults' => $stay['adults'],
                'children' => $stay['children'],
                'pricing_mode_snapshot' => $roomType->pricing_mode,
                'meal_plan_snapshot' => $stay['breakfast'] ? 'BREAKFAST' : 'ROOM_ONLY',
                'total_amount' => $totals['roomsTotal'],
                'guest_name' => "{$guestData['firstName']} {$guestData['lastName']}",
            ]);

            // Preis je Nacht einfrieren.
            for ($i = 0; $i < $nights; $i++) {
                BookingRoomNight::create([
                    'booking_room_id' => $bookingRoom->id,
                    'date' => CalendarDate::addDays($stay['checkIn'], $i),
                    'amount' => $offer['nightPrices'][$i]['amount'] ?? $offer['pricePerNight'],
                    'occupancy_snapshot' => $persons,
                ]);
            }

            BookingRoomGuest::create(['booking_room_id' => $bookingRoom->id, 'guest_id' => $guest->id, 'is_primary' => true]);

            $breakfast = $context['breakfast'];
            if ($stay['breakfast'] && $breakfast !== null && Money::toCents($totals['breakfastTotal']) > 0) {
                BookingExtra::create([
                    'booking_id' => $booking->id,
                    'booking_room_id' => $bookingRoom->id,
                    'service_item_id' => $breakfast->id,
                    'quantity' => $persons * $nights,
                    'unit_price' => $breakfast->price,
                    'unit_snapshot' => $breakfast->unit,
                    'total_amount' => $totals['breakfastTotal'],
                ]);
            }

            // Naechtigungsabgabe: je Satz eine Zeile (Jahreswechsel nachvollziehbar).
            foreach ($offer['cityTax']['bands'] as $band) {
                BookingExtra::create([
                    'booking_id' => $booking->id,
                    'booking_room_id' => $bookingRoom->id,
                    'service_item_id' => $context['cityTaxService']->id,
                    'quantity' => $offer['cityTax']['persons'] * $band['nights'],
                    'unit_price' => $band['rate'],
                    'unit_snapshot' => 'PER_PERSON_NIGHT',
                    'total_amount' => $band['amount'],
                ]);
            }

            return [
                'bookingId' => $booking->id,
                'bookingNumber' => $booking->booking_number,
                'status' => 'CONFIRMED',
                'checkIn' => $stay['checkIn'],
                'checkOut' => $stay['checkOut'],
                'nights' => $nights,
                'adults' => $stay['adults'],
                'children' => $stay['children'],
                'roomTypeName' => $roomType->name,
                'bedTypeLabel' => Availability::BED_TYPE_LABELS[$input['bedType']],
                'breakfast' => $stay['breakfast'],
                'totals' => $totals,
                'nightPrices' => $offer['nightPrices'],
                'duplicate' => false,
                'cancellation' => $snapshot ? ['name' => $snapshot['name'], 'text' => $snapshot['text']] : null,
                'currency' => $hotel->currency,
                'paymentMethod' => $card ? 'CARD_GUARANTEE' : 'PAY_AT_HOTEL',
                'cardGuarantee' => $card !== null,
                'guest' => ['firstName' => $guestData['firstName'], 'lastName' => $guestData['lastName'], 'email' => $guestData['email']],
            ];
        });
    }

    /**
     * Transaktion mit READ COMMITTED und Wiederholung bei Deadlock.
     *
     * SET TRANSACTION ISOLATION LEVEL gilt fuer die NAECHSTE Transaktion
     * und wird deshalb vor jedem Versuch neu gesetzt. Innerhalb einer
     * bereits laufenden Transaktion (nur in Tests mit RefreshDatabase) kann
     * MySQL die Stufe nicht wechseln; dann gilt die aeussere Transaktion.
     */
    private function lockedTransaction(Closure $fn): mixed
    {
        $connection = DB::connection();

        for ($attempt = 1; ; $attempt++) {
            try {
                if ($connection->transactionLevel() === 0) {
                    $connection->statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
                }

                return $connection->transaction($fn, 1);
            } catch (QueryException $e) {
                $deadlock = in_array((int) ($e->errorInfo[1] ?? 0), [1213, 1205], true) || ($e->errorInfo[0] ?? '') === '40001';

                if (! $deadlock || $attempt >= self::TRANSACTION_ATTEMPTS || $connection->transactionLevel() > 0) {
                    throw $e;
                }
            }
        }
    }

    private function assertExpectedTotal(?string $expected, array $totals, array $offer): void
    {
        if ($expected === null || $expected === '') {
            return;
        }

        try {
            $expectedCents = Money::toCents($expected);
        } catch (InvalidArgumentException) {
            return;
        }

        if ($expectedCents !== Money::toCents($totals['total'])) {
            throw new HttpError(409, 'Der Preis hat sich seit Ihrer Übersicht geändert. Bitte prüfen Sie den neuen Gesamtbetrag und senden Sie dann erneut ab.', [
                'priceChanged' => true,
                'expectedTotal' => $expected,
                'actualTotal' => $totals['total'],
                'totals' => $totals,
                'nightPrices' => $offer['nightPrices'],
            ]);
        }
    }

    private function recentDuplicate(int $hotelId, int $guestId, array $stay): ?Booking
    {
        $booking = Booking::query()
            ->where('hotel_id', $hotelId)
            ->where('guest_id', $guestId)
            ->where('check_in', $stay['checkIn'])
            ->where('check_out', $stay['checkOut'])
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->orderByDesc('id')
            ->first();

        return $booking !== null && in_array($booking->status->value, HotelData::BLOCKING_STATUSES, true) ? $booking : null;
    }

    private function duplicateResponse(Booking $existing, array $input, array $stay, int $nights, RoomType $roomType, array $offer): array
    {
        $snapshot = Cancellation::readSnapshot($existing->cancellation_policy_snapshot);

        return [
            'bookingId' => $existing->id,
            'bookingNumber' => $existing->booking_number,
            'status' => $existing->status->value,
            'checkIn' => $stay['checkIn'],
            'checkOut' => $stay['checkOut'],
            'nights' => $nights,
            'adults' => $stay['adults'],
            'children' => $stay['children'],
            'roomTypeName' => $roomType->name,
            'bedTypeLabel' => Availability::BED_TYPE_LABELS[$input['bedType']],
            'breakfast' => $stay['breakfast'],
            // Betraege der BESTEHENDEN Buchung, nicht neu gerechnet (wie in der Quelle).
            'totals' => [
                'nights' => $nights,
                'roomsTotal' => $existing->rooms_total,
                'discountPercent' => 0,
                'discountTotal' => $existing->discount_total,
                'discountName' => null,
                'breakfastTotal' => $existing->extras_total,
                'cityTaxTotal' => '0.00',
                'total' => $existing->total_amount,
            ],
            'nightPrices' => $offer['nightPrices'],
            'cancellation' => $snapshot ? ['name' => $snapshot['name'], 'text' => $snapshot['text']] : null,
            'currency' => $existing->currency,
            'paymentMethod' => $existing->payment_method->value,
            'cardGuarantee' => $existing->payment_method->value === 'CARD_GUARANTEE',
            'guest' => ['firstName' => $input['guest']['firstName'], 'lastName' => $input['guest']['lastName'], 'email' => $input['guest']['email']],
            'duplicate' => true,
        ];
    }

    /**
     * Buchungsnummer ist eindeutig; bei einer Kollision bis zu fuenfmal neu.
     * In MySQL rollt ein Unique-Fehler nur die eine Anweisung zurueck, die
     * Transaktion bleibt gueltig.
     */
    private function insertBookingWithUniqueNumber(array $attributes): Booking
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return Booking::create([...$attributes, 'booking_number' => BookingNumber::generate()]);
            } catch (QueryException $e) {
                $duplicateNumber = (int) ($e->errorInfo[1] ?? 0) === 1062 && str_contains($e->getMessage(), 'booking_number');

                if (! $duplicateNumber || $attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /** new Date().toISOString() */
    public static function isoNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
