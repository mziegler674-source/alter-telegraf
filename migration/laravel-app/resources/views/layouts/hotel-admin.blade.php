{{--
    Rahmen der Hotelverwaltung - Port von components/hotel-admin/HotelAdminShell.tsx
    (Kopf, Navigation HOTEL_NAV mit aktivem Eintrag, Abmelden per JSON wie
    components/LogoutButton.tsx).
--}}
@extends('layouts.admin')

@php
    $pathname = '/'.ltrim(request()->path(), '/');
@endphp

@section('content')
<main class="min-h-screen bg-[#f5f1e8] text-[#211f1b]">
    <header class="bg-[#211f1b] text-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-6 py-5 lg:px-10">
            <div>
                <p class="text-sm font-semibold tracking-[0.18em]">ALTER TELEGRAF</p>
                <p class="mt-1 text-[10px] uppercase tracking-[0.3em] text-[#c9a96a]">Hotel-PMS</p>
            </div>

            <div class="flex items-center gap-5">
                <a href="/admin" class="text-sm text-white/60 transition hover:text-white">← Dashboard</a>
                <button type="button" x-data="logoutButton" x-on:click="logout()" x-bind:disabled="loading" class="text-sm text-white/60 transition hover:text-white disabled:opacity-50" x-text="loading ? 'Abmelden...' : 'Abmelden'">Abmelden</button>
            </div>
        </div>

        <nav class="border-t border-white/10">
            <div class="mx-auto flex max-w-7xl gap-1 overflow-x-auto px-4 lg:px-8">
                @foreach (\App\Http\Admin\HotelAdmin::NAV as $item)
                    @php($active = $item['href'] === '/admin/hotel' ? $pathname === $item['href'] : str_starts_with($pathname, $item['href']))
                    <a href="{{ $item['href'] }}" class="whitespace-nowrap border-b-2 px-3 py-3 text-sm transition {{ $active ? 'border-[#c9a96a] font-semibold text-white' : 'border-transparent text-white/60 hover:text-white' }}">{{ $item['label'] }}@unless ($item['ready'])<span class="ml-1.5 align-middle text-[9px] uppercase tracking-wider text-white/35">bald</span>@endunless</a>
                @endforeach
            </div>
        </nav>
    </header>

    <div class="mx-auto max-w-7xl px-6 py-10 lg:px-10 lg:py-14">
        @yield('hotel')
    </div>
</main>
@endsection
