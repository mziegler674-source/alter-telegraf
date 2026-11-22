{{-- AmenityList aus components/hotel/RoomPresentation.tsx --}}
@props(['amenities', 'limit' => null])
@if (count($amenities) > 0)
    @php($shown = $limit ? array_slice($amenities, 0, $limit) : $amenities)
    @php($rest = count($amenities) - count($shown))
    <ul class="flex flex-wrap gap-x-5 gap-y-2">
        @foreach ($shown as $amenity)
            <li class="flex items-center gap-2 text-sm"><span class="text-[#315c45]" aria-hidden="true">✓</span>{{ $amenity['name'] }}</li>
        @endforeach
        @if ($rest > 0)
            <li class="text-sm text-[#756f64]">und {{ $rest }} weitere</li>
        @endif
    </ul>
@endif
