{{--
    GoogleMap aus components/GoogleMap.tsx der Quelle: Die Karte wird erst
    nach einem Klick geladen. Vorher besteht keine Verbindung zu Google -
    die IP-Adresse des Gastes wird nicht ungefragt uebertragen.
--}}
@php
    $b = config('site.betrieb');
    $a = config('site.anschrift');
    $embed = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d2716.967292200588!2d15.436336976710377!3d47.080105024185706!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x476e35853eede0f9%3A0x3c43408b39d9d434!2sHotel%20Alter%20Telegraf!5e0!3m2!1sde!2sat!4v1789086326463!5m2!1sde!2sat';
    // encodeURIComponent wie in der Quelle (Leerzeichen als %20)
    $route = 'https://www.google.com/maps/search/?api=1&query='.rawurlencode("{$b['name']} {$a['strasse']} {$a['plz']} {$a['stadt']}");
@endphp
<div x-data="{ geladen: false }" style="display: contents">
    <template x-if="geladen">
        <div class="h-full w-full">
            <iframe src="{{ $embed }}" width="100%" height="100%" style="border: 0; min-height: 320px" allowfullscreen loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin" title="{{ $b['name'] }} auf Google Maps"></iframe>
        </div>
    </template>
    <div x-show="!geladen" class="flex h-full min-h-[320px] w-full flex-col items-center justify-center gap-5 bg-[#2b2822] px-6 py-10 text-center">
        <div>
            <p class="font-serif text-xl text-white">{{ $a['strasse'] }}, {{ $a['plz'] }} {{ $a['stadt'] }}</p>
            <p class="mx-auto mt-3 max-w-sm text-sm leading-relaxed text-white/55">Die Karte wird von Google geladen. Dabei erhält Google Ihre IP-Adresse. Sie wird erst geladen, wenn Sie es möchten.</p>
        </div>
        <div class="flex flex-wrap items-center justify-center gap-3">
            <button type="button" @click="geladen = true" class="rounded-full bg-[#d8c39a] px-6 py-3 text-sm font-bold uppercase tracking-wider text-[#211f1b] transition hover:bg-[#eadbbd]">Karte laden</button>
            <a href="{{ $route }}" target="_blank" rel="noreferrer noopener" class="rounded-full border border-white/30 px-6 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:border-[#d8c39a] hover:text-[#d8c39a]">In Google Maps öffnen</a>
        </div>
    </div>
</div>
