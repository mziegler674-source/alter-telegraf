<?php

namespace App\Services\Hotel;

use App\Domain\Hotel\Availability;
use App\Domain\Support\Money;
use App\Models\Amenity;
use App\Models\Hotel;
use App\Models\RatePrice;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\RoomTypeAmenity;
use App\Models\RoomTypeImage;

/**
 * Redaktionelle Darstellung der Zimmerkategorien - uebertragen aus
 * lib/hotel/rooms.ts (loadRoomPresentations, loadPublicRooms). Bewusst
 * getrennt von Verfuegbarkeit und Preis; diese werden hier nicht nachgebaut.
 * Zimmernummern kommen nicht vor.
 */
class RoomPresentationService
{
    /** @return list<array<string, mixed>> */
    public function load(int $hotelId): array
    {
        $types = RoomType::query()->where('hotel_id', $hotelId)->where('active', true)->orderBy('sort_order')->orderBy('name')->get();

        $rooms = Room::query()->where('hotel_id', $hotelId)->where('active', true)->orderBy('id')->get()
            ->map(fn (Room $r) => ['id' => $r->id, 'number' => $r->number, 'roomTypeId' => $r->room_type_id, 'bedType' => $r->bed_type->value, 'maxOccupancy' => $r->max_occupancy, 'active' => $r->active])
            ->all();

        $images = RoomTypeImage::query()->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'room_type_id', 'url', 'alt', 'is_primary', 'sort_order', 'size_bytes', 'uploaded_at']);

        $links = RoomTypeAmenity::query()->orderBy('id')->get(['room_type_id', 'amenity_id']);
        $amenities = Amenity::query()->where('hotel_id', $hotelId)->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');

        // Grundpreise (ohne Datum) aller Rate Plans, wie in der Quelle.
        $prices = RatePrice::query()->whereNull('date')->orderBy('id')->get(['room_type_id', 'occupancy', 'amount']);

        return $types->map(function (RoomType $type) use ($rooms, $images, $links, $amenities, $prices) {
            // Hauptbild zuerst, sonst gepflegte Reihenfolge (stabil).
            $own = $images->where('room_type_id', $type->id)->values()->all();
            usort($own, fn ($a, $b) => (int) $b->is_primary <=> (int) $a->is_primary);

            $ownImages = [];
            foreach ($own as $img) {
                $src = StaySearchService::imageSrc($img);
                if ($src !== null) {
                    $ownImages[] = ['id' => $img->id, 'src' => $src, 'alt' => $img->alt ?? $type->name];
                }
            }

            // Ausstattung in der Reihenfolge der Zuordnungen (wie die Quelle).
            $ownAmenities = $links->where('room_type_id', $type->id)
                ->map(fn ($l) => $amenities->get($l->amenity_id))->filter()->values()
                ->map(fn ($a) => ['code' => $a->code, 'name' => $a->name, 'icon' => $a->icon])->all();

            $beds = array_map(fn ($o) => ['bedType' => $o['bedType'], 'label' => Availability::BED_TYPE_LABELS[$o['bedType']], 'rooms' => $o['rooms']],
                Availability::bedTypeOptions($rooms, $type->id, 1));

            $ownPrices = $prices->where('room_type_id', $type->id)->values()
                ->map(fn ($p) => ['occupancy' => $p->occupancy, 'amount' => $p->amount])->all();
            usort($ownPrices, fn ($a, $b) => Money::toCents($a['amount']) <=> Money::toCents($b['amount']));

            return [
                'roomTypeId' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'slug' => $type->slug,
                'shortDescription' => $type->short_description,
                'description' => $type->description,
                'sizeSqm' => $type->size_sqm,
                'standardOccupancy' => $type->standard_occupancy,
                'maxOccupancy' => $type->max_occupancy,
                'images' => $ownImages,
                'amenities' => $ownAmenities,
                'bedTypes' => $beds,
                'fromPrice' => $ownPrices[0]['amount'] ?? null,
                'fromOccupancy' => $ownPrices[0]['occupancy'] ?? null,
            ];
        })->all();
    }

    /** Kategorien, die oeffentlich gezeigt werden: nur mit Preis und Bettart. */
    public function publicRooms(): array
    {
        $hotel = Hotel::query()->orderBy('id')->first(['id']);

        if ($hotel === null) {
            return [];
        }

        return array_values(array_filter($this->load($hotel->id), fn ($r) => $r['fromPrice'] !== null && $r['bedTypes'] !== []));
    }
}
