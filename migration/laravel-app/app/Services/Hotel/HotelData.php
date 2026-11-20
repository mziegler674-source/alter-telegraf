<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\CityTax;
use App\Domain\Hotel\Pricing;
use App\Exceptions\HttpError;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\CancellationPolicy;
use App\Models\Hotel;
use App\Models\Promotion;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\ServiceItem;

/**
 * Laedt die Daten fuer Verfuegbarkeit, Preis und Buchung - uebertragen aus
 * den Ladefunktionen in lib/hotel/booking-service.ts. Liefert genau die
 * Strukturen, die die (gegen die Quelle getestete) Fachlogik in
 * App\Domain\Hotel erwartet.
 */
class HotelData
{
    /** Diese Status belegen ein Zimmer. Storniert und No-Show nicht. */
    public const BLOCKING_STATUSES = ['PENDING', 'CONFIRMED', 'CHECKED_IN'];

    public function requireHotel(): Hotel
    {
        $hotel = Hotel::query()->orderBy('id')->first();

        if ($hotel === null) {
            throw new HttpError(503, 'Die Online-Buchung ist derzeit nicht verfügbar.');
        }

        return $hotel;
    }

    /** Hinterlegte, AKTIVE Stornorichtlinie des Rate Plans, oder null. */
    public function cancellationPolicy(int $ratePlanId): ?array
    {
        $policyId = RatePlan::query()->whereKey($ratePlanId)->value('cancellation_policy_id');

        if ($policyId === null) {
            return null;
        }

        $policy = CancellationPolicy::query()->with('rules')->whereKey($policyId)->where('active', true)->first();

        if ($policy === null) {
            return null;
        }

        $rules = $policy->rules->map(fn ($r) => [
            'appliesFromDaysBefore' => $r->applies_from_days_before,
            'basis' => $r->basis->value,
            'feePercent' => $r->fee_percent,
            'feeAmount' => $r->fee_amount,
        ])->sortBy('appliesFromDaysBefore')->values()->all();

        return [
            'code' => $policy->code,
            'name' => $policy->name,
            'description' => $policy->description,
            'noShowFeePercent' => $policy->no_show_fee_percent,
            'rules' => $rules,
        ];
    }

    /**
     * Alle Aktionen samt Zuordnungen - auch INAKTIVE. Ob eine Aktion greift,
     * entscheidet allein Promotions::check (dort wird der Aktivstatus
     * geprueft). So erfaehrt ein Gast mit dem Code einer abgeschalteten
     * Aktion, dass sie nicht mehr aktiv ist - nicht, dass es sie nicht gibt.
     */
    public function promotions(int $hotelId): array
    {
        return Promotion::query()
            ->where('hotel_id', $hotelId)
            ->with(['roomTypeLinks:id,promotion_id,room_type_id', 'ratePlanLinks:id,promotion_id,rate_plan_id'])
            ->orderBy('id')
            ->get()
            ->map(fn (Promotion $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'type' => $p->type->value,
                'channel' => $p->channel->value,
                'active' => $p->active,
                'discountPercent' => $p->discount_percent,
                'discountAmount' => $p->discount_amount,
                'bookingFrom' => $p->booking_from?->format('Y-m-d'),
                'bookingTo' => $p->booking_to?->format('Y-m-d'),
                'stayFrom' => $p->stay_from?->format('Y-m-d'),
                'arrivalTo' => $p->arrival_to?->format('Y-m-d'),
                'departureFrom' => $p->departure_from?->format('Y-m-d'),
                'stayTo' => $p->stay_to?->format('Y-m-d'),
                'minStayNights' => $p->min_stay_nights,
                'maxStayNights' => $p->max_stay_nights,
                'earlyBookerDays' => $p->early_booker_days,
                'lastMinuteDays' => $p->last_minute_days,
                'requiresCode' => $p->requires_code,
                'roomTypeIds' => $p->roomTypeLinks->pluck('room_type_id')->all(),
                'ratePlanIds' => $p->ratePlanLinks->pluck('rate_plan_id')->all(),
            ])
            ->all();
    }

    /**
     * Die Leistung "Naechtigungsabgabe" muss es geben, damit eine Buchung sie
     * als Position festhalten kann. Fehlt sie, wird sie angelegt - wie in
     * der Quelle. Der Preis ist nur der aktuelle Satz zur Anzeige; gerechnet
     * wird immer je Nacht.
     */
    public function ensureCityTaxService(int $hotelId): ServiceItem
    {
        return ServiceItem::query()->firstOrCreate(
            ['hotel_id' => $hotelId, 'code' => CityTax::SERVICE_CODE],
            [
                'name' => CityTax::LABEL,
                'description' => 'Gesetzliche Abgabe je Person und Nacht. Der Satz richtet sich nach dem Datum der Nacht.',
                'price' => CityTax::rateForNight(gmdate('Y-m-d')),
                'unit' => 'PER_PERSON_NIGHT',
                'mandatory' => true,
                'active' => true,
                'sort_order' => 20,
            ],
        );
    }

    /**
     * Rate Plan, Grundpreise, Fruehstueck, Aktionen, Stornorichtlinie.
     * Rate Plan wie in der Quelle: STANDARD_OHNE_FRUEHSTUECK, sonst der
     * erste mit ROOM_ONLY.
     */
    public function pricingContext(int $hotelId): array
    {
        $ratePlan = RatePlan::query()->where('hotel_id', $hotelId)->where('code', 'STANDARD_OHNE_FRUEHSTUECK')->first()
            ?? RatePlan::query()->where('hotel_id', $hotelId)->where('meal_plan', 'ROOM_ONLY')->orderBy('id')->first();

        if ($ratePlan === null) {
            throw new HttpError(503, 'Die Online-Buchung ist derzeit nicht verfügbar.');
        }

        $prices = RatePrice::query()->where('rate_plan_id', $ratePlan->id)->whereNull('date')->orderBy('id')->get()
            ->map(fn ($p) => ['roomTypeId' => $p->room_type_id, 'occupancy' => $p->occupancy, 'amount' => $p->amount])
            ->all();

        return [
            'ratePlan' => $ratePlan,
            'cancellationPolicy' => $this->cancellationPolicy($ratePlan->id),
            'cityTaxService' => $this->ensureCityTaxService($hotelId),
            'prices' => $prices,
            'breakfast' => ServiceItem::query()->where('hotel_id', $hotelId)->where('code', Pricing::BREAKFAST_SERVICE_CODE)->first(),
            'promotions' => $this->promotions($hotelId),
        ];
    }

    /** Grundpreise UND Tagespreise der betroffenen Naechte. */
    public function ratePriceRows(int $ratePlanId, string $checkIn, string $checkOut): array
    {
        return RatePrice::query()
            ->where('rate_plan_id', $ratePlanId)
            ->where(fn ($q) => $q->whereNull('date')->orWhere(fn ($q) => $q->where('date', '>=', $checkIn)->where('date', '<', $checkOut)))
            ->orderByRaw('`date` IS NOT NULL')->orderBy('id')
            ->get()
            ->map(fn ($p) => [
                'roomTypeId' => $p->room_type_id,
                'occupancy' => $p->occupancy,
                'date' => $p->date?->format('Y-m-d'),
                'amount' => $p->amount,
            ])
            ->all();
    }

    /**
     * Bestehende Belegungen im Zeitraum, je Buchungszimmer. Grundlage ist
     * ausschliesslich booking_rooms - kein zweiter Zaehler.
     */
    public function demands(string $checkIn, string $checkOut): array
    {
        return BookingRoom::query()
            ->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
            ->where('booking_rooms.check_in', '<', $checkOut)
            ->where('booking_rooms.check_out', '>', $checkIn)
            ->whereIn('bookings.status', self::BLOCKING_STATUSES)
            ->orderBy('booking_rooms.id')
            ->get(['booking_rooms.id', 'booking_rooms.room_type_id', 'booking_rooms.room_id', 'booking_rooms.bed_type',
                'booking_rooms.adults', 'booking_rooms.children', 'booking_rooms.check_in', 'booking_rooms.check_out'])
            ->map(fn (BookingRoom $r) => [
                'key' => (string) $r->id,
                'roomTypeId' => $r->room_type_id,
                'persons' => $r->adults + $r->children,
                'bedType' => $r->bed_type?->value,
                'roomId' => $r->room_id,
                'checkIn' => $r->check_in->format('Y-m-d'),
                'checkOut' => $r->check_out->format('Y-m-d'),
            ])
            ->all();
    }

    /** Zimmersperren, die den Zeitraum beruehren. */
    public function blocks(string $checkIn, string $checkOut): array
    {
        return RoomBlock::query()
            ->where('start_date', '<', $checkOut)
            ->where('end_date', '>', $checkIn)
            ->orderBy('id')
            ->get()
            ->map(fn ($b) => ['roomId' => $b->room_id, 'startDate' => $b->start_date->format('Y-m-d'), 'endDate' => $b->end_date->format('Y-m-d')])
            ->all();
    }

    /** Aktive Zimmer in der Struktur der Zuteilung. */
    public function rooms(int $hotelId, bool $onlyActive = true): array
    {
        return Room::query()
            ->where('hotel_id', $hotelId)
            ->when($onlyActive, fn ($q) => $q->where('active', true))
            ->orderBy('id')
            ->get()
            ->map(fn (Room $r) => [
                'id' => $r->id,
                'number' => $r->number,
                'roomTypeId' => $r->room_type_id,
                'bedType' => $r->bed_type->value,
                'maxOccupancy' => $r->max_occupancy,
                'active' => $r->active,
                'status' => $r->status->value,
            ])
            ->all();
    }

    /** Wird eine Zahlungsmethode schon von einer wirksamen Buchung verwendet? */
    public function bookingsWithPaymentMethod(string $methodRef): array
    {
        return Booking::query()->where('payment_method_ref', $methodRef)->get(['id', 'status'])
            ->map(fn ($b) => ['id' => $b->id, 'status' => $b->status->value])->all();
    }
}
