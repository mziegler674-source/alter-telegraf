{{--
    RoomDetail und RoomGallery aus components/hotel/RoomPresentation.tsx.
    Wird nur innerhalb <template x-if> eingesetzt (in der Quelle erst beim
    Oeffnen gerendert). Escape schliesst.
--}}
@props(['room'])
@php($person = fn (int $n) => $n.' '.($n === 1 ? 'Person' : 'Personen'))
@php($total = count($room['images']))
<div role="dialog" aria-modal="true" aria-label="{{ $room['name'] }}" class="fixed inset-0 z-[100] overflow-y-auto bg-[#211f1b]/70 px-4 py-8 sm:px-6"
     x-on:click.self="openId = null" x-on:keydown.escape.window="openId = null">
    <div class="mx-auto max-w-4xl rounded-2xl bg-[#f5f1e8] shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-[#211f1b]/10 px-6 py-5 sm:px-8">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Hotel Alter Telegraf</p>
                <h2 class="mt-1 font-serif text-3xl">{{ $room['name'] }}</h2>
            </div>
            <button type="button" x-on:click="openId = null" aria-label="Schließen" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-[#211f1b]/20 text-lg transition hover:border-[#b08a4a]">×</button>
        </div>

        <div class="px-6 py-6 sm:px-8">
            @if ($total === 0)
                <div class="aspect-[4/3] w-full overflow-hidden rounded-xl"><div class="flex h-full w-full items-center justify-center bg-[#e9e2d5]"><span class="px-6 text-center text-xs uppercase tracking-[0.3em] text-[#756f64]">{{ $room['name'] }}</span></div></div>
            @else
                <div x-data="{ index: 0, total: {{ $total }}, bilder: @js($room['images']) }">
                    <div class="relative aspect-[4/3] w-full overflow-hidden rounded-xl bg-[#e9e2d5]">
                        <img x-bind:src="bilder[index].src" x-bind:alt="bilder[index].alt" src="{{ $room['images'][0]['src'] }}" alt="{{ $room['images'][0]['alt'] }}" class="h-full w-full object-cover" loading="lazy">
                        @if ($total > 1)
                            <button type="button" x-on:click="index = (index - 1 + total) % total" aria-label="Vorheriges Bild" class="absolute left-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-lg shadow transition hover:bg-white">‹</button>
                            <button type="button" x-on:click="index = (index + 1) % total" aria-label="Nächstes Bild" class="absolute right-3 top-1/2 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-white/90 text-lg shadow transition hover:bg-white">›</button>
                            <span class="absolute bottom-3 right-3 rounded-full bg-[#211f1b]/70 px-3 py-1 text-xs text-white" x-text="(index + 1) + ' / ' + total">1 / {{ $total }}</span>
                        @endif
                    </div>
                    @if ($total > 1)
                        <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                            @foreach ($room['images'] as $pos => $image)
                                <button type="button" x-on:click="index = {{ $pos }}" aria-label="Bild {{ $pos + 1 }} anzeigen" x-bind:aria-current="index === {{ $pos }}"
                                        class="h-16 w-24 shrink-0 overflow-hidden rounded-lg border-2 transition"
                                        x-bind:class="index === {{ $pos }} ? 'border-[#b08a4a]' : 'border-transparent opacity-70'">
                                    <img src="{{ $image['src'] }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            <div class="mt-6"><x-hotel.room-facts :room="$room" /></div>

            @if ($room['description'] || $room['shortDescription'])
                <div class="mt-6">
                    <h3 class="text-xs font-bold uppercase tracking-[0.3em] text-[#756f64]">Über das Zimmer</h3>
                    <p class="mt-3 whitespace-pre-line leading-7">{{ $room['description'] ?? $room['shortDescription'] }}</p>
                </div>
            @endif

            @if (count($room['amenities']) > 0)
                <div class="mt-6">
                    <h3 class="text-xs font-bold uppercase tracking-[0.3em] text-[#756f64]">Ausstattung</h3>
                    <div class="mt-3"><x-hotel.amenity-list :amenities="$room['amenities']" /></div>
                </div>
            @endif

            @if (count($room['bedTypes']) > 1)
                <div class="mt-6 rounded-xl border border-[#211f1b]/10 bg-white p-5">
                    <p class="font-semibold">Sie bevorzugen getrennte Betten?</p>
                    <p class="mt-1 text-sm leading-6 text-[#756f64]">Diese Kategorie gibt es als {{ implode(' und als ', array_column($room['bedTypes'], 'label')) }}. Die gewünschte
                        Bettkonfiguration wählen Sie bei der Buchung.</p>
                </div>
            @endif

            <div class="mt-8 flex flex-wrap items-end justify-between gap-4 border-t border-[#211f1b]/10 pt-6">
                <div>
                    <x-hotel.price :room="$room" />
                    <p class="mt-1 text-xs text-[#756f64]">Für {{ $person($room['persons']) }}, maximal {{ $person($room['maxOccupancy']) }}.</p>
                </div>
                <a href="/hotel/buchen" class="rounded-full bg-[#211f1b] px-7 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630]">Verfügbarkeit prüfen</a>
            </div>
        </div>
    </div>
</div>
