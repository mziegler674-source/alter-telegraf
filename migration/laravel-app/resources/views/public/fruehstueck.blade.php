{{-- Uebertragen aus app/fruehstueck/page.tsx und components/FruehstueckGalerie.tsx der Quelle. --}}
@extends('layouts.base')

@php($F = \App\Domain\Content\Fruehstueck::class)
@php($titel = $F::TITELBILD)
@php($slides = $F::slideshow())
@php($fotos = $F::FOTOS)

@section('title', 'Frühstück')
@section('description', 'Das Frühstück im Alter Telegraf in Graz: Buffet mit Gebäck, Aufschnitt, Käse, Eiern und Obst, dazu Kaffee aus der Siebträgermaschine – in Bildern.')
@section('canonical', '/fruehstueck')
@section('og_title', 'Frühstück im Alter Telegraf Graz')
@section('og_description', 'Ein guter Morgen beginnt bei uns. Unser Frühstück in Bildern.')
@push('head')
    <meta property="og:image" content="{{ rtrim(config('app.url'), '/').$F::pfad($titel['datei'], 1600) }}">
@endpush

@php($pfeilKlasse = 'absolute top-1/2 flex h-11 w-11 -translate-y-1/2 items-center justify-center rounded-full bg-black/40 text-2xl leading-none text-white backdrop-blur-sm transition hover:bg-black/70 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white')

@section('body')
<x-navbar section="hotel" />

<main class="flex min-h-screen flex-col bg-[#f5f1e8] text-[#211f1b]">
    <section class="relative overflow-hidden bg-[#211f1b]">
        <img src="{{ $F::pfad($titel['datei'], 1600) }}"
             srcset="{{ $F::pfad($titel['datei'], 800) }} 800w, {{ $F::pfad($titel['datei'], 1600) }} 1600w, {{ $F::pfad($titel['datei'], 2400) }} 2400w"
             sizes="100vw" alt="{{ $titel['beschreibung'] }}" width="2400" height="1350" fetchpriority="high"
             class="absolute inset-0 h-full w-full object-cover object-[50%_55%]">

        <div class="absolute inset-0 bg-gradient-to-b from-[#211f1b]/80 via-[#211f1b]/55 to-[#211f1b]/85"></div>

        <div class="relative mx-auto flex min-h-[78vh] max-w-7xl items-end px-6 py-28 lg:px-10 lg:py-36">
            <div class="max-w-3xl">
                <p class="mb-6 text-sm font-bold uppercase tracking-[0.35em] text-[#d8c39a]">Frühstück</p>
                <h1 class="text-5xl leading-[1.02] text-[#f5f1e8] sm:text-6xl lg:text-7xl">Ein guter Morgen<br><span class="italic text-[#d8c39a]">beginnt bei uns.</span></h1>
                <p class="mt-8 max-w-xl text-lg leading-8 text-white/80">Beginnen Sie Ihren Tag in gemütlicher Atmosphäre und genießen Sie einen entspannten Start in den Morgen.</p>
            </div>
        </div>
    </section>

    <section class="mx-auto w-full max-w-3xl px-6 py-20 text-center lg:px-10 lg:py-24">
        <h2 class="text-3xl leading-tight sm:text-4xl">Unser Frühstück in Bildern</h2>
        <p class="mt-6 text-lg leading-8 text-[#756f64]">Vom Buffet holen Sie sich, worauf Sie Lust haben: Gebäck und Brot, Aufschnitt und Käse, Eier, Obst und Müsli. Den Kaffee bereiten wir
            an der Siebträgermaschine zu. Freuen Sie sich auf eine angenehme Auszeit im Alter Telegraf.</p>
    </section>

    <section class="mx-auto w-full max-w-6xl px-6 pb-20 lg:px-10 lg:pb-24">
        {{-- SLIDESHOW --}}
        <section aria-roledescription="Bilderfolge" aria-label="Frühstück im Alter Telegraf" class="relative"
                 x-data="fruehstueckSlideshow({{ count($slides) }})" x-on:keydown="taste($event)">
            <div class="relative aspect-[3/2] overflow-hidden rounded-3xl bg-[#211f1b] sm:aspect-[16/9]"
                 x-on:touchstart="wischAnfang($event)" x-on:touchend="wischEnde($event)">
                @foreach ($slides as $nr => $foto)
                    <img src="{{ $F::pfad($foto['datei'], 1600) }}" srcset="{{ $F::satz($foto['datei']) }}" sizes="(min-width: 1024px) 60rem, 100vw"
                         alt="{{ $foto['beschreibung'] }}" width="1600" height="900" loading="{{ $nr === 0 ? 'eager' : 'lazy' }}" decoding="async"
                         aria-hidden="{{ $nr === 0 ? 'false' : 'true' }}" x-bind:aria-hidden="(index !== {{ $nr }}).toString()"
                         class="absolute inset-0 h-full w-full object-cover transition-opacity duration-700 {{ $nr === 0 ? 'opacity-100' : 'opacity-0' }}"
                         x-bind:class="{ 'opacity-100': index === {{ $nr }}, 'opacity-0': index !== {{ $nr }} }">
                @endforeach

                <div class="pointer-events-none absolute inset-x-0 bottom-0 h-32 bg-gradient-to-t from-black/60 to-transparent"></div>

                <button type="button" x-on:click="anhalten(); weiter(-1)" aria-label="Vorheriges Bild" class="{{ $pfeilKlasse }} left-3 sm:left-5"><span aria-hidden="true">‹</span></button>
                <button type="button" x-on:click="anhalten(); weiter(1)" aria-label="Nächstes Bild" class="{{ $pfeilKlasse }} right-3 sm:right-5"><span aria-hidden="true">›</span></button>

                <p class="absolute inset-x-0 bottom-14 px-6 text-center text-sm text-white/90 sm:bottom-16 sm:text-base"
                   x-text="@js(array_column($slides, 'beschreibung'))[index]">{{ $slides[0]['beschreibung'] }}</p>

                <p class="sr-only" aria-live="polite"
                   x-text="'Bild ' + (index + 1) + ' von {{ count($slides) }}: ' + @js(array_column($slides, 'beschreibung'))[index]">Bild 1 von {{ count($slides) }}: {{ $slides[0]['beschreibung'] }}</p>
            </div>

            <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                <button type="button" x-on:click="umschalten()" x-text="laeuft ? 'Pause' : 'Abspielen'"
                        class="rounded-full border border-[#211f1b]/15 px-4 py-1.5 text-xs uppercase tracking-[0.2em] text-[#756f64] transition hover:border-[#b08a4a] hover:text-[#211f1b] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]">Pause</button>

                <ul class="flex flex-wrap justify-center gap-2">
                    @foreach ($slides as $nr => $foto)
                        <li><button type="button" aria-label="Bild {{ $nr + 1 }} von {{ count($slides) }} anzeigen" @if ($nr === 0) aria-current="true" @endif
                                    x-bind:aria-current="index === {{ $nr }} ? 'true' : null" x-on:click="zeige({{ $nr }})"
                                    class="h-2.5 w-2.5 rounded-full transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a] {{ $nr === 0 ? 'bg-[#b08a4a]' : 'bg-[#211f1b]/20 hover:bg-[#211f1b]/40' }}"
                                    x-bind:class="index === {{ $nr }} ? 'bg-[#b08a4a]' : 'bg-[#211f1b]/20 hover:bg-[#211f1b]/40'"></button></li>
                    @endforeach
                </ul>
            </div>
        </section>

        {{-- GALERIE --}}
        <div x-data="fruehstueckGalerie({{ count($fotos) }})" x-on:keydown.window="taste($event)">
            <ul class="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-4">
                @foreach ($fotos as $nr => $foto)
                    <li>
                        <button type="button" x-on:click="oeffnen({{ $nr }}, $event)"
                                class="group block w-full overflow-hidden rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#b08a4a]">
                            <img src="{{ $F::pfad($foto['datei'], 800) }}" alt="{{ $foto['beschreibung'] }}" width="800" height="450" loading="lazy" decoding="async"
                                 class="aspect-[4/3] w-full object-cover transition duration-500 group-hover:scale-105">
                            <span class="sr-only">Größer anzeigen</span>
                        </button>
                    </li>
                @endforeach
            </ul>

            <template x-if="offen !== null">
                <div role="dialog" aria-modal="true" x-bind:aria-label="'Bild ' + (offen + 1) + ' von {{ count($fotos) }}'"
                     class="fixed inset-0 z-50 flex flex-col bg-black/90 p-4 sm:p-8" x-on:click.self="schliessen()">
                    <div x-ref="rahmen" class="flex h-full flex-col">
                        <div class="flex justify-end">
                            <button x-ref="schliessen" type="button" x-on:click="schliessen()"
                                    class="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-2xl leading-none text-white transition hover:bg-white/25 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">
                                <span aria-hidden="true">×</span><span class="sr-only">Vollbild schließen</span>
                            </button>
                        </div>
                        <div class="relative flex min-h-0 flex-1 items-center justify-center" x-on:touchstart="wischAnfang($event)" x-on:touchend="wischEnde($event)">
                            <img x-bind:src="@js(array_map(fn ($f) => $F::pfad($f['datei'], 1600), $fotos))[offen]"
                                 x-bind:srcset="@js(array_map(fn ($f) => $F::satz($f['datei']), $fotos))[offen]" sizes="100vw"
                                 x-bind:alt="@js(array_column($fotos, 'beschreibung'))[offen]" class="max-h-full max-w-full object-contain">
                            <button type="button" x-on:click="weiter(-1)" aria-label="Vorheriges Bild" class="{{ $pfeilKlasse }} left-3 sm:left-5"><span aria-hidden="true">‹</span></button>
                            <button type="button" x-on:click="weiter(1)" aria-label="Nächstes Bild" class="{{ $pfeilKlasse }} right-3 sm:right-5"><span aria-hidden="true">›</span></button>
                        </div>
                        <p class="mt-4 text-center text-sm text-white/80">
                            <span x-text="@js(array_column($fotos, 'beschreibung'))[offen]"></span>
                            <span class="mt-1 block text-xs text-white/50" x-text="'Bild ' + (offen + 1) + ' von {{ count($fotos) }} · Escape schließt'"></span>
                        </p>
                    </div>
                </div>
            </template>
        </div>

        <p class="mt-6 text-center text-xs text-[#756f64]">Fotos: Erik Farid</p>
    </section>

    <section class="bg-[#211f1b] px-6 py-20 text-center lg:px-10 lg:py-24">
        <h2 class="text-3xl leading-tight text-[#f5f1e8] sm:text-4xl">Mit Frühstück übernachten</h2>
        <p class="mx-auto mt-5 max-w-xl text-lg leading-8 text-white/70">Unsere Zimmer sind mit und ohne Frühstück buchbar. Was im
            jeweiligen Angebot enthalten ist und was es kostet, sehen Sie direkt bei der Auswahl.</p>
        <div class="mt-10 flex flex-col items-center justify-center gap-4 sm:flex-row">
            <a href="/hotel/buchen" class="rounded-full bg-[#b08a4a] px-9 py-4 text-sm font-bold uppercase tracking-[0.2em] text-[#211f1b] transition hover:bg-[#d8c39a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d8c39a]">Zimmer buchen</a>
            <a href="/hotel" class="rounded-full border border-white/25 px-9 py-4 text-sm font-bold uppercase tracking-[0.2em] text-white transition hover:border-[#d8c39a] hover:text-[#d8c39a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d8c39a]">Zimmer ansehen</a>
        </div>
    </section>
</main>

<x-site-footer />
@endsection
