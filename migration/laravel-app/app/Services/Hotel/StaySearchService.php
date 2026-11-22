<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\Allocation;
use App\Domain\Hotel\Availability;
use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\Consent;
use App\Domain\Hotel\RateCalendar;
use App\Domain\Hotel\Stay;
use App\Domain\Support\CalendarDate;
use App\Exceptions\HttpError;
use App\Models\Amenity;
use App\Models\RoomType;
use App\Models\RoomTypeImage;

/**
 * Verfuegbarkeitssuche - uebertragen aus searchStay() in
 * lib/hotel/booking-service.ts. Antwortstruktur unveraendert; die Antwort
 * enthaelt bewusst keine Zimmernummern.
 */
class StaySearchService
{
    public function __construct(
        private readonly HotelData $data,
        private readonly GuaranteeService $guarantee,
    ) {}

    /**
     * Eine Anreise in der Vergangenheit (Kalender des Hotels) ist
     * unzulaessig. Was dort noch heute ist, bleibt buchbar.
     */
    public static function assertNotInPast(string $checkIn, string $timezone): void
    {
        if (strcmp($checkIn, CalendarDate::today($timezone)) < 0) {
            throw new HttpError(400, 'Die Anreise kann nicht in der Vergangenheit liegen.');
        }
    }

    /** @param array{checkIn: string, checkOut: string, adults: int, children: int, breakfast: bool, promotionCode: ?string} $query */
    public function search(array $query): array
    {
        $hotel = $this->data->requireHotel();

        self::assertNotInPast($query['checkIn'], $hotel->timezone);

        $nights = CalendarDate::nightsBetween($query['checkIn'], $query['checkOut']);
        $persons = $query['adults'] + $query['children'];
        $context = $this->data->pricingContext($hotel->id);

        $roomTypes = RoomType::query()->where('hotel_id', $hotel->id)->where('active', true)
            ->orderBy('sort_order')->orderBy('name')->get();

        $typeRows = $roomTypes->map(fn (RoomType $t) => ['id' => $t->id, 'code' => $t->code, 'name' => $t->name, 'active' => $t->active])->all();

        $rooms = $this->data->rooms($hotel->id);
        $demands = $this->data->demands($query['checkIn'], $query['checkOut']);
        $blocks = $this->data->blocks($query['checkIn'], $query['checkOut']);
        $today = CalendarDate::today($hotel->timezone);

        $stayNights = CalendarDate::stayNights($query['checkIn'], $query['checkOut']);
        $priceRows = $this->data->ratePriceRows($context['ratePlan']->id, $query['checkIn'], $query['checkOut']);
        $presentations = $this->presentations($hotel->id);

        $breakfastPrice = $context['breakfast']?->price;

        $offers = [];

        foreach (Availability::offersForOccupancy($typeRows, $rooms, $context['prices'], $persons) as $base) {
            $request = fn (?string $bedType) => [
                'roomTypeId' => $base['roomTypeId'], 'persons' => $persons, 'bedType' => $bedType,
                'checkIn' => $query['checkIn'], 'checkOut' => $query['checkOut'],
            ];

            $roomsAvailable = Allocation::availableForRequest($rooms, $demands, $blocks, $request(null));

            if ($roomsAvailable < 1) {
                continue;
            }

            $bedTypes = array_values(array_filter(array_map(fn ($o) => [
                'bedType' => $o['bedType'],
                'label' => $o['label'],
                'roomsAvailable' => Allocation::availableForRequest($rooms, $demands, $blocks, $request($o['bedType'])),
            ], $base['bedTypes']), fn ($o) => $o['roomsAvailable'] > 0));

            if ($bedTypes === []) {
                continue;
            }

            // Fehlt fuer eine Nacht jeder Preis, wird nicht angeboten.
            $nightPrices = RateCalendar::resolveNightPrices($stayNights, $priceRows, $base['roomTypeId'], $persons);

            if ($nightPrices === null) {
                continue;
            }

            $span = RateCalendar::priceSpan($nightPrices);

            $quote = Stay::quote([
                'nights' => $nights,
                'nightPrices' => $nightPrices,
                'persons' => $persons,
                'adults' => $query['adults'],
                'children' => $query['children'],
                'breakfast' => $query['breakfast'],
                'breakfastPrice' => $breakfastPrice,
                'promotions' => $context['promotions'],
                'roomTypeId' => $base['roomTypeId'],
                'ratePlanId' => $context['ratePlan']->id,
                'checkIn' => $query['checkIn'],
                'checkOut' => $query['checkOut'],
                'bookedOn' => $today,
                'promotionCode' => $query['promotionCode'],
            ]);

            $type = $roomTypes->firstWhere('id', $base['roomTypeId']);
            $presentation = $presentations[$base['roomTypeId']] ?? null;

            $offers[] = [
                'roomTypeId' => $base['roomTypeId'],
                'code' => $base['code'],
                'name' => $base['name'],
                'slug' => $presentation['slug'] ?? strtolower($base['code']),
                'description' => $type?->short_description ?? $type?->description,
                'longDescription' => $type?->description,
                'persons' => $persons,
                'maxOccupancy' => $type?->max_occupancy ?? $persons,
                'sizeSqm' => $presentation['sizeSqm'] ?? null,
                'images' => $presentation['images'] ?? [],
                'amenities' => $presentation['amenities'] ?? [],
                'pricePerNight' => $span['min'],
                'pricePerNightMax' => $span['max'],
                'priceVaries' => $span['varies'],
                'hasIndividualPrice' => $span['hasIndividual'],
                'nightPrices' => $nightPrices,
                'roomsAvailable' => $roomsAvailable,
                'bedTypes' => $bedTypes,
                'totals' => $quote['totals'],
                'cityTax' => $quote['cityTax'],
                'cancellationPreview' => $context['cancellationPolicy']
                    ? Cancellation::preview($context['cancellationPolicy'], $quote['totals']['total'], $nightPrices[0]['amount'] ?? null, $query['checkIn'])
                    : null,
                'promotion' => $quote['discount'] ? [
                    'code' => $quote['discount']['code'],
                    'name' => $quote['discount']['name'],
                    'percent' => $quote['discount']['percent'],
                    'source' => $quote['discount']['source'],
                ] : null,
                'promotionCode' => $quote['code'],
            ];
        }

        $policy = $context['cancellationPolicy'];
        $policyText = $policy ? Cancellation::describe($policy) : null;

        return [
            'checkIn' => $query['checkIn'],
            'checkOut' => $query['checkOut'],
            'nights' => $nights,
            'adults' => $query['adults'],
            'children' => $query['children'],
            'persons' => $persons,
            'breakfast' => $query['breakfast'],
            'breakfastPricePerPersonNight' => $breakfastPrice,
            'promotionCode' => self::codeStatus($query['promotionCode'], $offers),
            'cancellation' => $policy ? [
                'name' => $policy['name'],
                'text' => $policyText,
                'freeUntilDate' => Cancellation::freeUntilDate($policy['rules'], $query['checkIn']),
                'hash' => Consent::hashPolicyText($policyText),
            ] : null,
            'guarantee' => $this->guarantee->requirement($context['ratePlan']->id),
            'offers' => $offers,
        ];
    }

    /** Zusammenfassung des Code-Urteils ueber alle Angebote (codeStatus der Quelle). */
    public static function codeStatus(?string $code, array $offers): array
    {
        if ($code === null || $code === '') {
            return ['code' => null, 'status' => 'NONE', 'reason' => null];
        }

        foreach (['APPLIED', 'OUTPERFORMED'] as $status) {
            foreach ($offers as $offer) {
                if ($offer['promotionCode']['status'] === $status) {
                    return $offer['promotionCode'];
                }
            }
        }

        return $offers[0]['promotionCode'] ?? [
            'code' => $code,
            'status' => 'NOT_APPLICABLE',
            'reason' => 'Für diesen Zeitraum ist kein passendes Zimmer verfügbar.',
        ];
    }

    /**
     * Redaktionelle Angaben der Zimmerkarten (Auszug aus lib/hotel/rooms.ts):
     * Slug, Groesse, Bilder (Hauptbild zuerst), Ausstattung. Beeinflusst
     * Verfuegbarkeit und Preis nicht.
     */
    private function presentations(int $hotelId): array
    {
        $types = RoomType::query()->where('hotel_id', $hotelId)->where('active', true)->with('amenities')->get();

        $images = RoomTypeImage::query()->whereIn('room_type_id', $types->pluck('id'))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'room_type_id', 'url', 'alt', 'is_primary', 'size_bytes', 'uploaded_at']);

        $amenityOrder = Amenity::query()->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('name')->pluck('id')->flip();

        $result = [];

        foreach ($types as $type) {
            $own = $images->where('room_type_id', $type->id)->values()->all();
            // stabil: Hauptbild zuerst, sonst gepflegte Reihenfolge
            usort($own, fn ($a, $b) => (int) $b->is_primary <=> (int) $a->is_primary);

            $result[$type->id] = [
                'slug' => $type->slug,
                'sizeSqm' => $type->size_sqm,
                'images' => array_values(array_filter(array_map(fn ($img) => ($src = self::imageSrc($img)) === null ? null : [
                    'id' => $img->id, 'src' => $src, 'alt' => $img->alt ?? $type->name,
                ], $own))),
                'amenities' => $type->amenities->sortBy(fn ($a) => $amenityOrder[$a->id] ?? PHP_INT_MAX)->values()
                    ->map(fn ($a) => ['code' => $a->code, 'name' => $a->name, 'icon' => $a->icon])->all(),
            ];
        }

        return $result;
    }

    /** imageSrc aus lib/hotel/images.ts */
    public static function imageSrc(RoomTypeImage $image): ?string
    {
        if ($image->size_bytes !== null) {
            // String(Temporal.Instant) wie in der Quelle: Nachkommastellen ohne Nullen am Ende.
            $raw = $image->getRawOriginal('uploaded_at');
            $version = $raw ? '?v='.rawurlencode((string) \App\Http\Admin\ApiRow::instant($raw)) : '';

            return "/hotel/zimmerbild/{$image->id}{$version}";
        }

        return $image->url;
    }
}
