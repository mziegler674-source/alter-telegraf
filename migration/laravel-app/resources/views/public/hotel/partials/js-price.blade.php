{{-- Price (RoomPresentation.tsx) fuer Daten aus dem Browser. --}}
@php($r = $r ?? 'offer.room')
<template x-if="{{ $r }}.price">
    <p class="font-serif text-2xl text-[#211f1b]"><template x-if="{{ $r }}.priceIsFrom"><span class="mr-1 text-base text-[#756f64]">ab</span></template><template x-tn="formatMoney({{ $r }}.price)"></template><span class="ml-1 font-sans text-sm text-[#756f64]">/ Nacht</span></p>
</template>
