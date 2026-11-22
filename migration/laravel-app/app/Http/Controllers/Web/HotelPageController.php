<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Hotel\RoomPresentationService;
use Illuminate\View\View;

/** /hotel - uebertragen aus app/hotel/page.tsx der Quelle. Rein lesend. */
class HotelPageController extends Controller
{
    public function __invoke(RoomPresentationService $presentations): View
    {
        // Die Standardbelegung ist die Zahl, mit der die Kategorie beworben wird.
        $showcase = array_map(fn (array $room) => [
            'roomTypeId' => $room['roomTypeId'],
            'name' => $room['name'],
            'shortDescription' => $room['shortDescription'],
            'description' => $room['description'],
            'sizeSqm' => $room['sizeSqm'],
            'persons' => $room['fromOccupancy'] ?? $room['standardOccupancy'],
            'maxOccupancy' => $room['maxOccupancy'],
            'images' => $room['images'],
            'amenities' => $room['amenities'],
            'bedTypes' => array_map(fn ($b) => ['bedType' => $b['bedType'], 'label' => $b['label']], $room['bedTypes']),
            'price' => $room['fromPrice'],
            'priceIsFrom' => true,
        ], $presentations->publicRooms());

        // Ausstattung, die in allen gezeigten Kategorien vorhanden ist.
        $shared = $showcase === [] ? [] : array_values(array_filter(
            $showcase[0]['amenities'],
            fn ($a) => collect($showcase)->every(fn ($room) => collect($room['amenities'])->contains('code', $a['code'])),
        ));

        return view('public.hotel', ['showcase' => $showcase, 'sharedAmenities' => $shared]);
    }
}
