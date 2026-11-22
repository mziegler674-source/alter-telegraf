{{-- RoomFacts (RoomPresentation.tsx) fuer Daten aus dem Browser. Erwartet "room" im Alpine-Kontext (offer.room oder detailOffer.room). --}}
@php($r = $r ?? 'offer.room')
<div class="flex flex-wrap gap-x-6 gap-y-2">
    <span class="inline-flex items-center gap-2 text-sm text-[#756f64]"><span class="text-[#315c45]" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="8" cy="5" r="2.6"></circle><path d="M2.8 14c0-2.9 2.3-4.6 5.2-4.6s5.2 1.7 5.2 4.6"></path></svg></span><template x-tn="plural({{ $r }}.persons, 'Person', 'Personen')"></template></span>
    <template x-if="{{ $r }}.bedTypes.length > 0">
        <span class="inline-flex items-center gap-2 text-sm text-[#756f64]"><span class="text-[#315c45]" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M1.8 12V5.5M1.8 8.6h12.4V12"></path><path d="M4.6 8.6V6.4h4.2v2.2"></path></svg></span><template x-tn="{{ $r }}.bedTypes.map((bed) => bed.label).join(' oder ')"></template></span>
    </template>
    <template x-if="{{ $r }}.sizeSqm !== null">
        <span class="inline-flex items-center gap-2 text-sm text-[#756f64]"><span class="text-[#315c45]" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4"><rect x="2.2" y="2.2" width="11.6" height="11.6" rx="1"></rect><path d="M5 11V5h6"></path></svg></span><template x-tn="`${ {{ $r }}.sizeSqm } m²`"></template></span>
    </template>
</div>
