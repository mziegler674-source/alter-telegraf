{{--
    DetailModal aus components/hotel-admin/DetailModal.tsx.
    titel, unterzeile, close: Alpine-Ausdruecke. Slot "aktionen" optional.
    Verhalten (Escape, Fokusfalle, Fokus zurueck, Seite scrollt nicht) in resources/js/admin/bookings.js -> detailModal().
--}}
@props(['titel', 'unterzeile' => null, 'close'])
<div x-data="detailModal" x-on:keydown.window="taste($event, () => { {{ $close }} })"
    class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-[#211f1b]/50 p-4 backdrop-blur-[2px] sm:items-center sm:p-6"
    x-on:mousedown="if ($event.target === $event.currentTarget) { {{ $close }} }">
    <div x-ref="rahmen" role="dialog" aria-modal="true" x-bind:aria-label="{{ $titel }}" tabindex="-1"
        class="my-auto flex max-h-[calc(100vh-2rem)] w-full max-w-4xl flex-col rounded-2xl bg-white shadow-2xl outline-none sm:max-h-[calc(100vh-3rem)]">
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-[#211f1b]/10 px-5 py-4 sm:px-7 sm:py-5">
            <div class="min-w-0">
                <h2 class="font-serif text-xl sm:text-2xl" x-text="{{ $titel }}"></h2>
                @if ($unterzeile)
                    <template x-if="{{ $unterzeile }}"><p class="mt-1 text-sm text-[#756f64]" x-text="{{ $unterzeile }}"></p></template>
                @endif
            </div>
            <div class="flex shrink-0 items-center gap-2">
                {{ $aktionen ?? '' }}
                <button type="button" x-on:click="{{ $close }}" class="flex h-9 w-9 items-center justify-center rounded-full border border-[#211f1b]/15 text-lg leading-none text-[#756f64] transition hover:border-[#211f1b]/40 hover:text-[#211f1b] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]"><span aria-hidden="true">×</span><span class="sr-only">Schließen</span></button>
            </div>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-7 sm:py-6">{{ $slot }}</div>
        <div class="border-t border-[#211f1b]/10 px-5 py-3 text-right sm:px-7">
            <button type="button" x-on:click="{{ $close }}" class="text-sm font-bold text-[#756f64] underline-offset-4 transition hover:text-[#211f1b] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]">Schließen</button>
        </div>
    </div>
</div>
