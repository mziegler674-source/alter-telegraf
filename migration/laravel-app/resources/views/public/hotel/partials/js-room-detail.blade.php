{{--
    RoomDetail + RoomGallery (RoomPresentation.tsx) in der Buchungsstrecke:
    Dialog mit "Zimmer auswählen". Escape und Klick auf den Hintergrund
    schliessen.
--}}
@php($r = 'detailOffer.room')
<div role="dialog" aria-modal="true" :aria-label="detailOffer.room.name" class="fixed inset-0 z-[100] overflow-y-auto bg-[#211f1b]/70 px-4 py-8 sm:px-6"
     @click.self="detailId = null" @keydown.escape.window="detailId = null">
    <div class="mx-auto max-w-4xl rounded-2xl bg-[#f5f1e8] shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-[#211f1b]/10 px-6 py-5 sm:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Hotel Alter Telegraf</p>
                <h2 class="mt-1 font-serif text-3xl" x-text="detailOffer.room.name"></h2>
            </div>
            <button type="button" @click="detailId = null" aria-label="Schließen" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-[#211f1b]/20 text-lg transition hover:border-[#b08a4a]">×</button>
        </div>

        <div class="px-6 py-6 sm:px-8">
            <template x-if="detailOffer.room.images.length === 0">
                <div class="aspect-[4/3] w-full overflow-hidden rounded-xl"><div class="flex h-full w-full items-center justify-center bg-[#e9e2d5]"><span class="px-6 text-center text-xs uppercase tracking-[0.3em] text-[#756f64]" x-text="detailOffer.room.name"></span></div></div>
            </template>
            <template x-if="detailOffer.room.images.length > 0">
                <div>
                    <div class="relative aspect-[4/3] w-full overflow-hidden rounded-xl bg-[#e9e2d5]">
                        <img :src="detailOffer.room.images[Math.min(galleryIndex, detailOffer.room.images.length - 1)].src" :alt="detailOffer.room.images[Math.min(galleryIndex, detailOffer.room.images.length - 1)].alt" class="h-full w-full object-cover" loading="lazy">
                        <template x-if="detailOffer.room.images.length > 1">
                            <button type="button" @click="galleryStep(-1)" aria-label="Vorheriges Bild" class="absolute left-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-lg shadow transition hover:bg-white">‹</button>
                        </template>
                        <template x-if="detailOffer.room.images.length > 1">
                            <button type="button" @click="galleryStep(1)" aria-label="Nächstes Bild" class="absolute right-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-lg shadow transition hover:bg-white">›</button>
                        </template>
                        <template x-if="detailOffer.room.images.length > 1">
                            <span class="absolute bottom-3 right-3 rounded-full bg-[#211f1b]/70 px-3 py-1 text-xs text-white" x-text="`${Math.min(galleryIndex, detailOffer.room.images.length - 1) + 1} / ${detailOffer.room.images.length}`"></span>
                        </template>
                    </div>
                    <template x-if="detailOffer.room.images.length > 1">
                        <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                            <template x-for="(image, position) in detailOffer.room.images" :key="image.id">
                                <button type="button" @click="galleryIndex = position" :aria-label="`Bild ${position + 1} anzeigen`" :aria-current="position === galleryIndex"
                                        class="h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 transition" :class="position === galleryIndex ? 'border-[#b08a4a]' : 'border-transparent opacity-70'">
                                    <img :src="image.src" alt="" class="h-full w-full object-cover" loading="lazy">
                                </button>
                            </template>
                        </div>
                    </template>
                </div>
            </template>

            <div class="mt-6">@include('public.hotel.partials.js-room-facts', ['r' => $r])</div>

            <template x-if="detailOffer.room.description || detailOffer.room.shortDescription">
                <div class="mt-6">
                    <h3 class="text-xs font-bold uppercase tracking-[0.3em] text-[#756f64]">Über das Zimmer</h3>
                    <p class="mt-3 whitespace-pre-line leading-7" x-text="detailOffer.room.description ?? detailOffer.room.shortDescription"></p>
                </div>
            </template>

            <template x-if="detailOffer.room.amenities.length > 0">
                <div class="mt-6">
                    <h3 class="text-xs font-bold uppercase tracking-[0.3em] text-[#756f64]">Ausstattung</h3>
                    <div class="mt-3">@include('public.hotel.partials.js-amenity-list', ['r' => $r])</div>
                </div>
            </template>

            <template x-if="detailOffer.room.bedTypes.length > 1">
                <div class="mt-6 rounded-xl border border-[#211f1b]/10 bg-white p-5">
                    <p class="font-semibold">Sie bevorzugen getrennte Betten?</p>
                    <p class="mt-1 text-sm leading-6 text-[#756f64]" x-text="`Diese Kategorie gibt es als ${detailOffer.room.bedTypes.map((bed) => bed.label).join(' und als ')}. Die gewünschte Bettkonfiguration wählen Sie bei der Buchung.`"></p>
                </div>
            </template>

            <div class="mt-8 flex flex-wrap items-end justify-between gap-4 border-t border-[#211f1b]/10 pt-6">
                <div>
                    @include('public.hotel.partials.js-price', ['r' => $r])
                    <p class="mt-1 text-xs text-[#756f64]" x-text="`Für ${plural(detailOffer.room.persons, 'Person', 'Personen')}, maximal ${plural(detailOffer.room.maxOccupancy, 'Person', 'Personen')}.`"></p>
                </div>
                <button type="button" @click="chooseOffer(detailOffer); detailId = null" class="rounded-full bg-[#211f1b] px-7 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630]">Zimmer auswählen</button>
            </div>
        </div>
    </div>
</div>
