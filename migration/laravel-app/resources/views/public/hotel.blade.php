{{-- Uebertragen aus app/hotel/page.tsx der Quelle. --}}
@extends('layouts.base')

@section('title', 'Zimmer & Hotel')
@section('description', 'Zimmer im Alter Telegraf in Graz: Einzel- und Doppelzimmer mitten in der Stadt, mit Frühstück buchbar. Preise, Ausstattung und freie Termine auf einen Blick.')
@section('canonical', '/hotel')
@section('og_title', 'Zimmer im Alter Telegraf Graz')
@section('og_description', 'Einzel- und Doppelzimmer mitten in Graz, mit Frühstück buchbar.')

@section('body')
<x-navbar section="hotel" />

<main class="bg-[#f5f1e8] text-[#211f1b]">
    <section class="relative min-h-screen overflow-hidden bg-[#211f1b]">
        <div class="absolute inset-0 bg-[position:50%_45%] bg-cover bg-no-repeat" style="background-image: url('/images/haus-fassade.jpg')"></div>
        <div class="absolute inset-0 bg-black/40"></div>
        <div class="absolute inset-0 bg-gradient-to-r from-[#211f1b]/95 via-[#211f1b]/60 to-[#211f1b]/20"></div>

        <div class="relative mx-auto flex min-h-screen max-w-7xl items-center px-6 py-32 lg:px-10">
            <div class="max-w-3xl">
                <p class="mb-6 text-sm font-bold uppercase tracking-[0.35em] text-[#d8c39a]">Hotel in Graz</p>
                <h1 class="text-6xl leading-[0.95] text-[#f5f1e8] sm:text-7xl lg:text-8xl">Hotel<br><span class="italic text-[#d8c39a]">Alter Telegraf</span></h1>
                <p class="mt-8 max-w-xl text-lg leading-8 text-white/80 sm:text-xl">Übernachten mitten in Graz, in einem Haus, das unsere Familie
                    führt – mit dem Hendl-Eck als Wirtshaus im Erdgeschoss.</p>
                <div class="mt-10 flex flex-col gap-4 sm:flex-row">
                    <a href="#zimmer" class="rounded-full bg-[#315c45] px-7 py-4 text-center text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#264936]">Zimmer entdecken</a>
                    <a href="/hotel/buchen" class="rounded-full border border-white/40 bg-white/5 px-7 py-4 text-center text-sm font-bold uppercase tracking-wider text-white backdrop-blur-sm transition hover:bg-white/10">Zimmer buchen</a>
                </div>
            </div>
        </div>

        <div class="absolute bottom-8 left-1/2 hidden -translate-x-1/2 md:block">
            <p class="text-xs uppercase tracking-[0.3em] text-white/60">Graz · Grabenstraße</p>
        </div>
    </section>

    <section id="uebernachten" class="bg-[#f5f1e8] px-6 py-24 lg:px-10 lg:py-32">
        <div class="mx-auto grid max-w-7xl gap-16 lg:grid-cols-[1.05fr_0.95fr] lg:items-center">
            <div>
                <p class="mb-5 text-sm font-bold uppercase tracking-[0.3em] text-[#315c45]">Übernachten in Graz</p>
                <h2 class="text-4xl leading-tight sm:text-6xl">Ihr Aufenthalt<br><span class="italic text-[#315c45]">im Alten Telegraf.</span></h2>
                <div class="mt-8 max-w-2xl space-y-5 text-lg leading-8 text-[#756f64]">
                    <p>Der Hotelbereich des Alten Telegraf erhält seinen eigenen Auftritt und bleibt bewusst vom Restaurantbereich des Hendl-Eck getrennt.</p>
                    <p>Hier finden Gäste künftig alle Informationen rund um ihren Aufenthalt, die Zimmer und die Ausstattung.</p>
                </div>
            </div>

            <div class="border border-[#211f1b]/10 bg-[#e9e2d5] p-8 sm:p-10">
                <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Hotel Alter Telegraf</p>
                <div class="mt-10 space-y-8">
                    <div class="border-b border-[#211f1b]/10 pb-8">
                        <p class="text-2xl font-semibold">Mitten in Graz</p>
                        <p class="mt-2 leading-6 text-[#756f64]">Grabenstraße 12 · 8010 Graz</p>
                    </div>
                    <div class="border-b border-[#211f1b]/10 pb-8">
                        <p class="text-2xl font-semibold">Restaurant &amp; Hotel</p>
                        <p class="mt-2 leading-6 text-[#756f64]">Zwei eigenständige Bereiche unter einer gemeinsamen Adresse.</p>
                    </div>
                    <div>
                        <p class="text-2xl font-semibold">Persönliche Anfrage</p>
                        <p class="mt-2 leading-6 text-[#756f64]">Kontaktieren Sie das Hotel direkt für Ihren Aufenthalt.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="zimmer" class="bg-[#e9e2d5] px-6 py-24 lg:px-10 lg:py-32">
        <div class="mx-auto max-w-7xl">
            <div class="max-w-3xl">
                <p class="mb-5 text-sm font-bold uppercase tracking-[0.3em] text-[#315c45]">Übernachten</p>
                <h2 class="text-4xl leading-tight sm:text-6xl">Unsere<br><span class="italic text-[#315c45]">Zimmer.</span></h2>
                <p class="mt-7 text-lg leading-8 text-[#756f64]">{{ count($showcase) > 0
                    ? 'Alle Zimmer verfügen über dieselbe Standardausstattung. Wählen Sie die Kategorie, die zu Ihrem Aufenthalt passt.'
                    : 'Die Zimmerdaten werden derzeit eingepflegt.' }}</p>
            </div>

            <div class="mt-14">
                @if (count($showcase) > 0)
                    <x-hotel.room-showcase :rooms="$showcase" />
                @else
                    <div class="border border-[#211f1b]/10 bg-[#f5f1e8] p-8">
                        <h3 class="text-2xl">Zimmer folgen</h3>
                        <p class="mt-4 leading-7 text-[#756f64]">Für Ihre Anfrage erreichen Sie uns unter <a href="tel:+43316686558" class="underline">+43 316 686558</a>.</p>
                    </div>
                @endif
            </div>

            @if (count($showcase) > 0)
                <div class="mt-12 text-center">
                    <a href="/hotel/buchen" class="inline-block rounded-full bg-[#211f1b] px-8 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630]">Verfügbarkeit prüfen</a>
                </div>
            @endif
        </div>
    </section>

    <section id="ausstattung" class="bg-[#f5f1e8] px-6 py-24 lg:px-10 lg:py-32">
        <div class="mx-auto grid max-w-7xl gap-16 lg:grid-cols-2 lg:items-center">
            <div>
                <p class="mb-5 text-sm font-bold uppercase tracking-[0.3em] text-[#315c45]">Hotel</p>
                <h2 class="text-4xl leading-tight sm:text-6xl">Alles für Ihren<br><span class="italic text-[#315c45]">Aufenthalt.</span></h2>
                <p class="mt-8 max-w-xl text-lg leading-8 text-[#756f64]">{{ count($sharedAmenities) > 0
                    ? 'Diese Ausstattung finden Sie in jedem unserer Zimmer.'
                    : 'Die Ausstattungsmerkmale werden derzeit eingepflegt.' }}</p>

                @if (count($sharedAmenities) > 0)
                    <ul class="mt-8 grid max-w-xl gap-x-8 gap-y-3 sm:grid-cols-2">
                        @foreach ($sharedAmenities as $amenity)
                            <li class="flex items-center gap-3 border-b border-[#211f1b]/10 pb-3 text-lg"><span class="text-[#315c45]" aria-hidden="true">✓</span>{{ $amenity['name'] }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <div class="overflow-hidden">
                <img src="/images/hotel-flur.jpg" alt="Flur im Hotel Alter Telegraf mit Wegweiser zu den Zimmern" class="h-[420px] w-full object-cover">
            </div>
        </div>
    </section>

    <section id="kontakt" class="bg-[#315c45] px-6 py-24 text-white lg:px-10 lg:py-32">
        <div class="mx-auto max-w-5xl text-center">
            <p class="mb-5 text-sm font-bold uppercase tracking-[0.3em] text-[#d8c39a]">Hotel Alter Telegraf</p>
            <h2 class="text-4xl leading-tight sm:text-6xl">Aufenthalt<br><span class="italic text-[#f0dfb8]">anfragen.</span></h2>
            <p class="mx-auto mt-7 max-w-2xl text-lg leading-8 text-white/75">Sie möchten im Alten Telegraf übernachten? Kontaktieren
                Sie das Hotel direkt für weitere Informationen und Ihre Anfrage.</p>
            <a href="mailto:hotel@altertelegraf.at" class="mt-10 inline-block rounded-full bg-[#f5f1e8] px-8 py-4 text-sm font-bold uppercase tracking-wider text-[#211f1b] transition hover:bg-white">hotel@altertelegraf.at</a>
        </div>
    </section>
</main>

<x-site-footer />
@endsection
