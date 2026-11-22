{{-- Uebertragen aus app/not-found.tsx der Quelle. --}}
@extends('layouts.base')

@section('title', 'Seite nicht gefunden')
@section('robots', 'noindex, nofollow')

@section('body')
<x-navbar tone="dunkel" />

<main class="flex-1 bg-[#f5f1e8] px-5 pb-20 pt-28 text-[#3a362f] sm:px-8 sm:pt-32 lg:px-10">
    <div class="mx-auto max-w-2xl">
        <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Fehler 404</p>

        <h1 class="mt-4 font-serif text-4xl leading-tight text-[#211f1b] sm:text-5xl">Diese Seite gibt es nicht.</h1>

        <p class="mt-6 text-lg leading-relaxed">Vielleicht hat sich die Adresse geändert. Hier sind die Wege, die weiterhelfen:</p>

        <ul class="mt-8 grid gap-3">
            @foreach ([['/', 'Startseite'], ['/hotel', 'Zimmer ansehen'], ['/hotel/buchen', 'Zimmer buchen'], ['/restaurant', 'Restaurant'], ['/restaurant/speisekarte', 'Speisekarte'], ['/kontakt', 'Kontakt']] as [$href, $titel])
                <li><a href="{{ $href }}" class="inline-block border-b border-[#315c45]/40 pb-0.5 text-[#315c45] transition hover:border-[#211f1b] hover:text-[#211f1b]">{{ $titel }}</a></li>
            @endforeach
        </ul>

        <p class="mt-10 text-[#756f64]">Lieber direkt fragen? Rufen Sie uns an:
            <a href="tel:{{ config('site.kontakt.telefonRoh') }}" class="text-[#315c45] underline underline-offset-4">{{ config('site.kontakt.telefon') }}</a></p>
    </div>
</main>

<x-site-footer />
@endsection
