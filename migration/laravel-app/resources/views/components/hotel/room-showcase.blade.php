{{-- RoomShowcase aus components/hotel/RoomPresentation.tsx: Kartengitter mit Detailansicht. --}}
@props(['rooms', 'columns' => 3])
<div x-data="{ openId: null }">
    <div class="grid gap-6 {{ $columns === 2 ? 'md:grid-cols-2' : 'md:grid-cols-2 lg:grid-cols-3' }}">
        @foreach ($rooms as $room)
            <x-hotel.room-card :room="$room" />
        @endforeach
    </div>

    @foreach ($rooms as $room)
        <template x-if="openId === {{ $room['roomTypeId'] }}">
            <x-hotel.room-detail :room="$room" />
        </template>
    @endforeach
</div>
