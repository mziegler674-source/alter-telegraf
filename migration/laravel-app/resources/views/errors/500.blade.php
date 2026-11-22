{{--
    Uebertragen aus app/error.tsx der Quelle. Bewusst ohne technische
    Einzelheiten. Der volle Fehler bleibt im Serverprotokoll.
--}}
@extends('layouts.base')

@section('title', 'Fehler')
@section('robots', 'noindex, nofollow')

@section('body')
<main class="flex min-h-screen flex-1 items-center bg-[#f5f1e8] px-5 py-24 text-[#3a362f] sm:px-8">
    <div class="mx-auto max-w-2xl">
        <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Unerwarteter Fehler</p>

        <h1 class="mt-4 font-serif text-4xl leading-tight text-[#211f1b] sm:text-5xl">Da ist etwas schiefgegangen.</h1>

        <p class="mt-6 text-lg leading-relaxed">Die Seite konnte nicht geladen werden. Es wurde nichts gebucht und nichts bezahlt. Bitte versuchen Sie es erneut.</p>

        <div class="mt-8 flex flex-wrap gap-3">
            <button type="button" onclick="window.location.reload()"
                    class="rounded-full bg-[#315c45] px-7 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#264936]">Erneut versuchen</button>
            <a href="/" class="rounded-full border border-[#211f1b]/25 px-7 py-3 text-sm font-bold uppercase tracking-wider text-[#211f1b] transition hover:border-[#315c45] hover:text-[#315c45]">Zur Startseite</a>
        </div>

        <p class="mt-10 text-[#756f64]">Wenn es weiter nicht geht, rufen Sie uns bitte an:
            <a href="tel:{{ config('site.kontakt.telefonRoh') }}" class="text-[#315c45] underline underline-offset-4">{{ config('site.kontakt.telefon') }}</a></p>
    </div>
</main>
@endsection
