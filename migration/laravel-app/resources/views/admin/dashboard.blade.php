@extends('layouts.admin')

@section('title', 'Verwaltung')

@section('content')
    <h1 class="text-3xl text-[#211f1b]">Verwaltung</h1>
    <p class="mt-3 text-sm text-[#756f64]">
        Angemeldet als {{ $user->email }} ({{ $user->role }}).
    </p>

    <div class="mt-8 border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-900">
        Laravel-Migration, Etappe 1: Anmeldung und Zugriffsschutz sind umgesetzt.
        Die Verwaltungsfunktionen (Tagesmenü, Speisekarten, Reservierungen, Hotel-PMS)
        werden etappenweise übertragen – siehe docs/FORTSCHRITT.md.
    </div>
@endsection
