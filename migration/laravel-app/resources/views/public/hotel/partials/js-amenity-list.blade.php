{{-- AmenityList (RoomPresentation.tsx) fuer Daten aus dem Browser. $limit optional. --}}
@php($r = $r ?? 'offer.room')
@php($shown = isset($limit) ? "{$r}.amenities.slice(0, {$limit})" : "{$r}.amenities")
<ul class="flex flex-wrap gap-x-5 gap-y-2">
    <template x-for="amenity in {{ $shown }}" :key="amenity.code">
        <li class="flex items-center gap-2 text-sm"><span class="text-[#315c45]" aria-hidden="true">✓</span><template x-tn="amenity.name"></template></li>
    </template>
    @isset($limit)
        <template x-if="{{ $r }}.amenities.length - {{ $shown }}.length > 0">
            <li class="text-sm text-[#756f64]" x-text="`und ${ {{ $r }}.amenities.length - {{ $shown }}.length } weitere`"></li>
        </template>
    @endisset
</ul>
