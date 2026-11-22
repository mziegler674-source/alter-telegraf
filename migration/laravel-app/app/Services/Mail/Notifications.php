<?php

namespace App\Services\Mail;

use App\Domain\Hotel\Availability;
use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\CityTax;
use App\Domain\Hotel\Pricing;
use App\Domain\Mail\MailTemplates;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Bindeglied zwischen Datenbank und Vorlagen - nach lib/mail/notifications.ts.
 * Jede Funktion laedt ihre Daten selbst anhand der ID; dadurch laesst sich
 * jede Mail jederzeit erneut erzeugen ("Bestätigung erneut senden").
 */
class Notifications
{
    public function __construct(private readonly MailService $mail) {}

    /** "16:00:00" -> "16:00" */
    private static function hhmm(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = (string) $value;

        return preg_match('/^(\d{2}:\d{2})/', $text, $m) ? $m[1] : $text;
    }

    public function hotelBookingMailData(int $bookingId): ?array
    {
        $b = DB::table('bookings')->where('id', $bookingId)->first();

        if (! $b) {
            return null;
        }

        $guest = DB::table('guests')->where('id', $b->guest_id)->first(['first_name', 'last_name', 'email']);
        $hotel = DB::table('hotels')->where('id', $b->hotel_id)->first();
        $first = DB::table('booking_rooms')
            ->join('room_types', 'room_types.id', '=', 'booking_rooms.room_type_id')
            ->where('booking_id', $bookingId)
            ->orderBy('booking_rooms.id')
            ->first(['booking_rooms.bed_type', 'booking_rooms.meal_plan_snapshot', 'room_types.name as room_type_name']);

        $snapshot = Cancellation::readSnapshot($b->cancellation_policy_snapshot === null ? null : json_decode($b->cancellation_policy_snapshot, true));

        $extras = DB::table('booking_extras')
            ->join('service_items', 'service_items.id', '=', 'booking_extras.service_item_id')
            ->where('booking_id', $bookingId)
            ->get(['booking_extras.total_amount', 'booking_extras.unit_price', 'service_items.code']);

        $summe = fn (string $code) => Money::fromCents($extras->where('code', $code)->reduce(fn ($c, $e) => $c + Money::toCents((string) $e->total_amount), 0));

        $cityTaxRates = array_values(array_unique($extras->where('code', CityTax::SERVICE_CODE)->map(fn ($e) => (string) $e->unit_price)->all()));

        $checkIn = substr((string) $b->check_in, 0, 10);
        $checkOut = substr((string) $b->check_out, 0, 10);

        return [
            'hotel' => [
                'name' => $hotel->name,
                'street' => $hotel->street,
                'postalCode' => $hotel->postal_code,
                'city' => $hotel->city,
                'phone' => $hotel->phone,
                'email' => $hotel->email,
                'checkInFrom' => self::hhmm($hotel->check_in_from),
                'checkOutUntil' => self::hhmm($hotel->check_out_until),
            ],
            'bookingNumber' => $b->booking_number,
            'guest' => ['firstName' => $guest->first_name, 'lastName' => $guest->last_name, 'email' => $guest->email],
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'nights' => CalendarDate::nightsBetween($checkIn, $checkOut),
            'adults' => (int) $b->adults,
            'children' => (int) $b->children,
            'roomTypeName' => $first->room_type_name ?? 'Zimmer',
            'bedTypeLabel' => ($first->bed_type ?? null) ? (Availability::BED_TYPE_LABELS[$first->bed_type] ?? null) : null,
            'breakfast' => ($first->meal_plan_snapshot ?? null) === 'BREAKFAST',
            'currency' => $b->currency,
            'roomsTotal' => (string) $b->rooms_total,
            // Altbuchungen ohne Zeilen: extrasTotal gilt weiterhin als Fruehstueck.
            'breakfastTotal' => $extras->count() > 0 ? $summe(Pricing::BREAKFAST_SERVICE_CODE) : (string) $b->extras_total,
            'cityTaxTotal' => $summe(CityTax::SERVICE_CODE),
            'cityTaxRates' => $cityTaxRates,
            'discountTotal' => (string) $b->discount_total,
            'totalAmount' => (string) $b->total_amount,
            'cancellation' => $snapshot ? ['name' => $snapshot['name'], 'text' => $snapshot['text'] ?? []] : null,
            'cardGuarantee' => $b->payment_method === 'CARD_GUARANTEE',
            'guestMessage' => $b->guest_message,
        ];
    }

    /** Bestaetigungsmail zur Hotelbuchung; beliebig oft wiederholbar. */
    public function sendHotelBookingConfirmation(int $bookingId): ?array
    {
        $data = $this->hotelBookingMailData($bookingId);

        if ($data === null) {
            return null;
        }

        $mail = MailTemplates::hotelBookingConfirmation($data);

        return $this->mail->send([
            'type' => MailService::TYPES['HOTEL_BOOKING_CONFIRMATION'],
            'subjectType' => MailService::SUBJECT_HOTEL_BOOKING,
            'subjectId' => $bookingId,
            'to' => $data['guest']['email'] ?? '',
            'subject' => $mail['subject'],
            'html' => $mail['html'],
            'text' => $mail['text'],
            'replyTo' => $data['hotel']['email'],
        ]);
    }

    private function reservationMailData(int $reservationId): ?array
    {
        $r = DB::table('reservations')
            ->join('restaurants', 'restaurants.id', '=', 'reservations.restaurant_id')
            ->where('reservations.id', $reservationId)
            ->first(['reservations.*', 'restaurants.name as restaurant_name']);

        if (! $r) {
            return null;
        }

        return [
            'restaurantName' => $r->restaurant_name,
            'firstName' => $r->first_name,
            'lastName' => $r->last_name,
            'email' => $r->email,
            'phone' => $r->phone,
            // isoDate(): Datumsanteil des (UTC-)Zeitstempels
            'date' => substr((string) $r->reservation_date, 0, 10),
            'time' => $r->reservation_time,
            'guests' => (int) $r->guests,
            'message' => $r->message,
        ];
    }

    /** RECEIVED bei Eingang der Anfrage, CONFIRMED nach Bestaetigung durch den Betrieb. */
    public function sendRestaurantReservationMail(int $reservationId, string $variant): ?array
    {
        $data = $this->reservationMailData($reservationId);

        if ($data === null) {
            return null;
        }

        $mail = MailTemplates::restaurantReservation($data, $variant);

        return $this->mail->send([
            'type' => $variant === 'CONFIRMED' ? MailService::TYPES['RESTAURANT_RESERVATION_CONFIRMED'] : MailService::TYPES['RESTAURANT_RESERVATION_RECEIVED'],
            'subjectType' => MailService::SUBJECT_RESTAURANT_RESERVATION,
            'subjectId' => $reservationId,
            'to' => $data['email'],
            'subject' => $mail['subject'],
            'html' => $mail['html'],
            'text' => $mail['text'],
        ]);
    }

    /** Benachrichtigung an den Betrieb; ohne Betriebsadresse entfaellt sie. */
    public function sendRestaurantOperatorNotice(int $reservationId): ?array
    {
        $to = trim((string) config('mail.reservation_notification'));

        if ($to === '') {
            return null;
        }

        $data = $this->reservationMailData($reservationId);

        if ($data === null) {
            return null;
        }

        $mail = MailTemplates::restaurantOperatorNotice($data);

        return $this->mail->send([
            'type' => MailService::TYPES['RESTAURANT_RESERVATION_OPERATOR'],
            'subjectType' => MailService::SUBJECT_RESTAURANT_RESERVATION,
            'subjectId' => $reservationId,
            'to' => $to,
            'subject' => $mail['subject'],
            'html' => $mail['html'],
            'text' => $mail['text'],
            // Eine Antwort des Betriebs soll direkt beim Gast landen.
            'replyTo' => $data['email'],
        ]);
    }
}
