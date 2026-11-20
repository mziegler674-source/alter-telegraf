@extends('layouts.admin')

@section('title', 'Hotelverwaltung')

@section('content')
    <h1 class="text-3xl text-[#211f1b]">Hotelverwaltung</h1>
    <p class="mt-3 text-sm text-[#756f64]">Nur für die Rolle „admin“.</p>

    <div class="mt-8 border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-900">
        Buchungen, Kalender, Gäste, Zimmer, Preise, Aktionen, Stornobedingungen und Kanäle
        werden in den nächsten Etappen übertragen – siehe docs/FORTSCHRITT.md.
    </div>
@endsection
