{{--
    Grundgeruest der Verwaltung. Nie im Suchindex. Die Navigation der Quelle
    (app/admin/layout.tsx, components/hotel-admin/HotelAdminShell.tsx) wird
    mit den Admin-Seiten etappenweise uebertragen.
--}}
@extends('layouts.base')

@section('robots', 'noindex, nofollow')

@section('body')
<header class="border-b border-[#211f1b]/10 bg-white">
    <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-4">
        <a href="{{ route('admin.dashboard') }}" class="text-sm font-semibold tracking-[0.18em] text-[#211f1b]">
            ALTER TELEGRAF
            <span class="ml-2 text-[10px] uppercase tracking-[0.3em] text-[#b08a4a]">Administration</span>
        </a>

        <nav class="flex items-center gap-6 text-sm">
            <a href="{{ route('admin.dashboard') }}" class="text-[#756f64] hover:text-[#b08a4a]">Übersicht</a>
            @if (auth()->user()?->isAdmin())
                <a href="{{ route('admin.hotel.index') }}" class="text-[#756f64] hover:text-[#b08a4a]">Hotel</a>
            @endif

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-[#756f64] hover:text-[#b08a4a]">Abmelden</button>
            </form>
        </nav>
    </div>
</header>

<main class="mx-auto w-full max-w-7xl flex-1 px-6 py-10">
    @yield('content')
</main>
@endsection
