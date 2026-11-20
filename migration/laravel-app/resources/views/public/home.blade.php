{{--
    Platzhalter der Startseite im Grundgeruest. Die Startseite der Quelle
    (app/page.tsx) wird in der Etappe "Oeffentliche Website" vollstaendig
    uebertragen. Bis dahin nicht im Suchindex.
--}}
@extends('layouts.base')

@section('robots', 'noindex, nofollow')

@section('body')
<main class="flex min-h-screen items-center justify-center px-6">
    <div class="max-w-xl text-center">
        <p class="text-sm font-semibold tracking-[0.18em] text-[#211f1b]">ALTER TELEGRAF</p>
        <h1 class="mt-4 text-4xl text-[#211f1b]">Hendl-Eck Graz</h1>
        <p class="mt-4 text-sm leading-6 text-[#756f64]">
            Laravel-Grundgerüst. Die öffentlichen Seiten werden in einer späteren Etappe übertragen.
        </p>
        <div class="mt-8 flex justify-center">
            @include('partials.legal-links')
        </div>
    </div>
</main>
@endsection
