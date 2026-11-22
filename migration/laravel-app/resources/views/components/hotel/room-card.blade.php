{{-- RoomCard aus components/hotel/RoomPresentation.tsx (serverseitig fuer die Hotelseite). --}}
@props(['room', 'selected' => false])
@php($primary = $room['images'][0] ?? null)
<article class="flex flex-col overflow-hidden rounded-2xl border bg-white transition {{ $selected ? 'border-[#b08a4a] shadow-md' : 'border-[#211f1b]/10' }}">
    <button type="button" x-on:click="openId = {{ $room['roomTypeId'] }}" aria-label="{{ $room['name'] }} ansehen" class="relative aspect-[4/3] w-full overflow-hidden">
        @if ($primary)
            <img src="{{ $primary['src'] }}" alt="{{ $primary['alt'] }}" class="h-full w-full object-cover transition duration-500 hover:scale-[1.03]" loading="lazy">
        @else
            <div class="flex h-full w-full items-center justify-center bg-[#e9e2d5]"><span class="px-6 text-center text-xs uppercase tracking-[0.3em] text-[#756f64]">{{ $room['name'] }}</span></div>
        @endif
        @if (count($room['images']) > 1)
            <span class="absolute bottom-3 right-3 rounded-full bg-[#211f1b]/70 px-3 py-1 text-xs text-white">{{ count($room['images']) }} Fotos</span>
        @endif
    </button>

    <div class="flex flex-1 flex-col p-6">
        <h3 class="font-serif text-2xl">{{ $room['name'] }}</h3>
        @if ($room['shortDescription'])
            <p class="mt-2 text-sm leading-6 text-[#756f64]">{{ $room['shortDescription'] }}</p>
        @endif

        <div class="mt-4"><x-hotel.room-facts :room="$room" /></div>

        @if (count($room['amenities']) > 0)
            <div class="mt-4 border-t border-[#211f1b]/10 pt-4"><x-hotel.amenity-list :amenities="$room['amenities']" :limit="4" /></div>
        @endif

        {{ $slot }}

        <div class="mt-auto flex flex-wrap items-end justify-between gap-4 border-t border-[#211f1b]/10 pt-5">
            <div>
                <x-hotel.price :room="$room" />
                @if (isset($room['roomsAvailable']))
                    <p class="mt-1 text-xs text-[#756f64]">{{ $room['roomsAvailable'] === 1 ? 'Noch 1 Zimmer frei' : $room['roomsAvailable'].' Zimmer frei' }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" x-on:click="openId = {{ $room['roomTypeId'] }}" class="rounded-full border border-[#211f1b]/20 px-5 py-3 text-sm font-bold uppercase tracking-wider transition hover:border-[#b08a4a]">Zimmer ansehen</button>
            </div>
        </div>
    </div>
</article>
