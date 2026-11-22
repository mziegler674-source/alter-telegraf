{{-- Uebertragen aus app/restaurant/gassenverkauf/page.tsx der Quelle. --}}
@extends('layouts.base')

@section('title', 'Gassenverkauf · Hendl-Eck Graz')
@section('description', 'Frisch gekochte Speisen vom Hendl-Eck im Alten Telegraf in Graz – zum Abholen und über unsere Lieferpartner bestellen.')
@section('canonical', '/restaurant/gassenverkauf')

@php($karte = \App\Domain\Content\MenuCards::gassenkarte())

@section('body')
<main class="min-h-screen bg-[#f5f1e8] text-[#211f1b]">
    <x-navbar section="restaurant" accent="sand" />

    <section class="relative overflow-hidden bg-[#315c45]">
        <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,rgba(216,195,154,0.18),transparent_38%),radial-gradient(circle_at_bottom_left,rgba(0,0,0,0.18),transparent_40%)]"></div>

        <div class="relative mx-auto max-w-7xl px-6 pb-20 pt-28 sm:px-8 lg:px-12 lg:pb-28 lg:pt-36">
            <div class="mb-10 flex items-center gap-3 text-sm font-medium tracking-[0.18em] text-[#d8c39a] uppercase"><span class="h-px w-8 bg-[#d8c39a]"></span>Hendl-Eck · Alter Telegraf</div>

            <div class="max-w-4xl">
                <p class="mb-5 text-sm font-semibold tracking-[0.22em] text-[#d8c39a] uppercase">Frisch gekocht · direkt zum Mitnehmen</p>
                <h1 class="text-5xl font-semibold leading-[0.95] tracking-[-0.04em] text-[#f5f1e8] sm:text-6xl lg:text-8xl">Gassen<span class="block text-[#d8c39a]">verkauf.</span></h1>
                <p class="mt-8 max-w-2xl text-lg leading-8 text-[#f5f1e8]/85 sm:text-xl">Unsere Küche gibt es nicht nur bei uns im Wirtshaus. Viele
                    unserer Speisen können Sie auch bequem mitnehmen und zu Hause genießen – frisch zubereitet und direkt aus dem Hendl-Eck.</p>
                <div class="mt-10 flex flex-col gap-3 sm:flex-row">
                    <a href="#speisekarte" class="inline-flex items-center justify-center rounded-full bg-[#d8c39a] px-7 py-4 text-sm font-semibold text-[#211f1b] transition hover:-translate-y-0.5 hover:bg-[#eadbbd]">Gassenverkauf entdecken<span class="ml-3 text-lg">↓</span></a>
                    <a href="tel:+43316686558" class="inline-flex items-center justify-center rounded-full border border-[#f5f1e8]/30 px-7 py-4 text-sm font-semibold text-[#f5f1e8] transition hover:border-[#d8c39a] hover:text-[#d8c39a]">Telefonisch vorbestellen</a>
                </div>
            </div>

            <div class="mt-16 grid gap-px overflow-hidden rounded-2xl border border-[#f5f1e8]/10 bg-[#f5f1e8]/10 sm:grid-cols-3">
                @foreach ([['Frisch', 'Frisch zubereitete Speisen aus unserer Küche.'], ['Abholung', 'In der Grabenstraße 12 in Graz abholen.'], ['Zuhause genießen', 'Oder bequem über unsere Lieferpartner bestellen.']] as [$k, $t])
                    <div class="bg-[#264936]/80 px-6 py-6">
                        <p class="text-xs font-semibold tracking-[0.18em] text-[#d8c39a] uppercase">{{ $k }}</p>
                        <p class="mt-2 text-base text-[#f5f1e8]">{{ $t }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-7xl px-6 py-20 sm:px-8 lg:px-12 lg:py-28">
        <div class="grid gap-12 lg:grid-cols-[0.8fr_1.2fr] lg:items-start">
            <div>
                <p class="text-sm font-semibold tracking-[0.2em] text-[#315c45] uppercase">Aus unserer Küche</p>
                {{-- L1 (22.11.2026): bedingte Trennung (&shy;), sonst ist "Wirtshausküche," bei 320 px 2 px zu breit (wie in A). Unsichtbar, solange das Wort passt. --}}
                <h2 class="mt-4 text-4xl font-semibold tracking-[-0.035em] sm:text-5xl">Wirtshaus&shy;küche,<span class="block text-[#315c45]">die auch zu Hause schmeckt.</span></h2>
            </div>
            <div class="max-w-2xl text-base leading-8 text-[#756f64] sm:text-lg">
                <p>Wer nicht bei uns im Alten Telegraf Platz nehmen kann, muss trotzdem nicht auf unsere Küche verzichten. Im Gassenverkauf
                    finden Sie ausgewählte Speisen, die Sie direkt bei uns abholen können.</p>
                <p class="mt-5">Damit es unkompliziert bleibt, können Sie Ihre Bestellung telefonisch vorbestellen und anschließend bei uns in der
                    Grabenstraße 12 abholen.</p>
                <p class="mt-5">Wer lieber liefern lässt, findet unsere Küche außerdem bei ausgewählten Lieferdiensten.</p>
            </div>
        </div>
    </section>

    <section id="speisekarte" class="border-y border-[#211f1b]/10 bg-[#ebe5d9]">
        <div class="mx-auto max-w-7xl px-6 py-20 sm:px-8 lg:px-12 lg:py-28">
            <div class="mb-12 max-w-2xl">
                <p class="text-sm font-semibold tracking-[0.2em] text-[#315c45] uppercase">Zum Mitnehmen</p>
                <h2 class="mt-3 text-4xl font-semibold tracking-[-0.035em] sm:text-5xl">Unsere Auswahl</h2>
                <p class="mt-5 text-base leading-7 text-[#756f64] sm:text-lg">{{ $karteVorhanden
                    ? 'Unsere gesamte Auswahl zum Mitnehmen – in einer Karte, zum Ansehen und Ausdrucken.'
                    : 'Die aktuelle Auswahl unseres Gassenverkaufs. Preise und Gerichte werden laufend von unserem Team aktualisiert.' }}</p>
            </div>

            @if ($karteVorhanden)
                <div class="rounded-2xl border border-[#211f1b]/10 bg-white p-8 sm:flex sm:items-center sm:justify-between sm:gap-8 sm:p-10">
                    <div class="max-w-xl">
                        <p class="font-serif text-2xl sm:text-3xl">{{ $karte['title'] }}</p>
                        <p class="mt-3 text-base leading-7 text-[#756f64]">{{ $karte['teaser'] }}</p>
                    </div>
                    <a href="/karten/{{ $karte['slug'] }}" target="_blank" rel="noopener noreferrer"
                       class="mt-6 inline-flex min-h-[44px] items-center justify-center rounded-full bg-[#315c45] px-8 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#264936] sm:mt-0 sm:shrink-0">Gassenkarte öffnen (PDF)</a>
                </div>
            @else
                <x-public-menu menu="GAESTEVERKAUF" :embedded="true" />
            @endif
        </div>
    </section>

    <section class="bg-[#f5f1e8]">
        <div class="mx-auto max-w-7xl px-6 py-20 sm:px-8 lg:px-12 lg:py-28">
            <div class="overflow-hidden rounded-3xl bg-[#211f1b]">
                <div class="grid lg:grid-cols-[1.2fr_0.8fr]">
                    <div class="p-8 sm:p-12 lg:p-16">
                        <p class="text-sm font-semibold tracking-[0.2em] text-[#d8c39a] uppercase">Abholung in Graz</p>
                        <h2 class="mt-4 max-w-xl text-4xl font-semibold leading-tight tracking-[-0.035em] text-[#f5f1e8] sm:text-5xl">Bestellen, abholen,<span class="block text-[#d8c39a]">genießen.</span></h2>
                        <p class="mt-6 max-w-xl text-base leading-8 text-[#f5f1e8]/70 sm:text-lg">Sie möchten Wartezeit vermeiden? Rufen Sie uns kurz an und
                            geben Sie Ihre Bestellung telefonisch durch. Anschließend können Sie Ihre Speisen direkt bei uns abholen.</p>
                        <div class="mt-8">
                            <a href="tel:+43316686558" class="inline-flex items-center rounded-full bg-[#d8c39a] px-7 py-4 text-sm font-semibold text-[#211f1b] transition hover:-translate-y-0.5 hover:bg-[#eadbbd]">+43 316 686558</a>
                        </div>
                    </div>
                    <div class="flex items-center border-t border-[#f5f1e8]/10 bg-[#264936] p-8 sm:p-12 lg:border-l lg:border-t-0 lg:p-16">
                        <div>
                            <p class="text-sm font-semibold tracking-[0.2em] text-[#d8c39a] uppercase">Abholadresse</p>
                            <p class="mt-4 text-2xl font-semibold text-[#f5f1e8]">Alter Telegraf</p>
                            <p class="mt-2 leading-7 text-[#f5f1e8]/70">Grabenstraße 12<br>8010 Graz</p>
                            <a href="https://www.google.com/maps/search/?api=1&amp;query=Alter+Telegraf+Grabenstra%C3%9Fe+12+8010+Graz" target="_blank" rel="noreferrer"
                               class="mt-6 inline-flex text-sm font-semibold text-[#d8c39a] underline decoration-[#d8c39a]/40 underline-offset-4 transition hover:text-[#f5f1e8]">Route anzeigen →</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="bg-[#315c45]">
        <div class="mx-auto max-w-7xl px-6 py-20 sm:px-8 lg:px-12 lg:py-28">
            <div class="grid gap-12 lg:grid-cols-[0.9fr_1.1fr] lg:items-center">
                <div>
                    <p class="text-sm font-semibold tracking-[0.2em] text-[#d8c39a] uppercase">Keine Zeit für die Abholung?</p>
                    <h2 class="mt-4 text-4xl font-semibold leading-tight tracking-[-0.035em] text-[#f5f1e8] sm:text-5xl">Dann kommt das<span class="block text-[#d8c39a]">Hendl-Eck zu Ihnen.</span></h2>
                    <p class="mt-6 max-w-xl text-base leading-8 text-[#f5f1e8]/75 sm:text-lg">Unsere Speisen können Sie auch bequem über unsere
                        Lieferpartner bestellen. Einfach auswählen, online bestellen und zu Hause genießen.</p>
                </div>
                <div class="rounded-3xl bg-[#f5f1e8] p-6 shadow-2xl sm:p-8">
                    <div class="mb-6">
                        <p class="text-xs font-semibold tracking-[0.18em] text-[#315c45] uppercase">Online bestellen</p>
                        <h3 class="mt-2 text-2xl font-semibold tracking-[-0.025em] text-[#211f1b]">Unsere Lieferpartner</h3>
                    </div>
                    <x-delivery-links :dark="false" />
                </div>
            </div>
        </div>
    </section>

    <section class="bg-[#f5f1e8]">
        <div class="mx-auto max-w-7xl px-6 py-20 sm:px-8 lg:px-12 lg:py-28">
            <div class="mx-auto max-w-3xl text-center">
                <p class="text-sm font-semibold tracking-[0.2em] text-[#315c45] uppercase">Alter Telegraf · Hendl-Eck</p>
                <h2 class="mt-4 text-4xl font-semibold tracking-[-0.035em] sm:text-5xl">Gute Küche muss nicht kompliziert sein.</h2>
                <p class="mt-6 text-base leading-8 text-[#756f64] sm:text-lg">Als Familienbetrieb mitten in Graz verbinden wir traditionelle
                    Wirtshausküche mit frischen Zutaten und echtem Handwerk. Mit dem Gassenverkauf möchten wir Ihnen diese Küche auch dann anbieten,
                    wenn Sie gerade nicht bei uns im Gastgarten oder im Wirtshaus Platz nehmen können.</p>
                <div class="mt-10">
                    <a href="/restaurant" class="inline-flex items-center rounded-full border border-[#315c45]/25 px-7 py-4 text-sm font-semibold text-[#315c45] transition hover:border-[#315c45] hover:bg-[#315c45] hover:text-[#f5f1e8]">Zum Hendl-Eck<span class="ml-3">→</span></a>
                </div>
            </div>
        </div>
    </section>

    <section class="border-t border-[#211f1b]/10 bg-[#ebe5d9]">
        <div class="mx-auto max-w-7xl px-6 py-16 text-center sm:px-8 lg:px-12 lg:py-20">
            <p class="text-sm font-semibold tracking-[0.2em] text-[#315c45] uppercase">Hendl-Eck Graz</p>
            <h2 class="mt-3 text-3xl font-semibold tracking-[-0.03em] sm:text-4xl">Heute schon entschieden, was auf den Tisch kommt?</h2>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <a href="#speisekarte" class="inline-flex items-center justify-center rounded-full bg-[#315c45] px-7 py-4 text-sm font-semibold text-[#f5f1e8] transition hover:bg-[#264936]">Gassenverkauf ansehen</a>
                <a href="tel:+43316686558" class="inline-flex items-center justify-center rounded-full border border-[#211f1b]/20 px-7 py-4 text-sm font-semibold text-[#211f1b] transition hover:border-[#315c45] hover:text-[#315c45]">Vorbestellen</a>
            </div>
        </div>
    </section>

    <x-site-footer :lieferdienste="true" />
</main>
@endsection
