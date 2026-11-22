{{-- /admin/hotel - Port von app/admin/hotel/page.tsx (Server-Seite). --}}
@extends('layouts.hotel-admin')

@section('hotel')
<div>
    <x-admin.page-intro eyebrow="Übersicht" :title="$hotel ? $hotel->name : 'Hotel-PMS'" description="Zentrale Verwaltung für Zimmer, Preise und künftig Buchungen des Hotels." />

    @unless ($hotel)
        <div class="mt-8"><x-admin.hotel-missing /></div>
    @endunless

    <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($stats as $stat)
            <div class="border border-[#211f1b]/10 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#756f64]">{{ $stat['label'] }}</p>
                <p class="mt-4 font-serif text-5xl">{{ $stat['value'] }}</p>
                <p class="mt-2 text-sm text-[#756f64]">{{ $stat['sub'] }}</p>
            </div>
        @endforeach
    </div>

    @if ($statusCounts)
        <section class="mt-8 border border-[#211f1b]/10 bg-white p-6 shadow-sm">
            <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#756f64]">Zimmerstatus (aktive Zimmer)</p>
            <div class="mt-4 flex flex-wrap gap-3">
                @foreach ($statusCounts as $s)
                    <x-admin.badge :tone="$s['status'] === 'OUT_OF_SERVICE' ? 'red' : ($s['status'] === 'DIRTY' ? 'amber' : 'green')">{{ $s['label'] }}: {{ $s['count'] }}</x-admin.badge>
                @endforeach
            </div>
        </section>
    @endif

    <section class="mt-12">
        <h2 class="font-serif text-3xl">Bereiche</h2>
        <div class="mt-6 grid gap-5 md:grid-cols-2 lg:grid-cols-3">
            @foreach (\App\Http\Admin\HotelAdmin::NAV as $item)
                @continue($item['href'] === '/admin/hotel')
                <a href="{{ $item['href'] }}" class="group border border-[#211f1b]/10 bg-white p-7 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="font-serif text-2xl">{{ $item['label'] }}</h3>
                        @if ($item['ready'])
                            <span class="text-xl text-[#315c45] transition group-hover:translate-x-1">→</span>
                        @else
                            <x-admin.badge tone="amber">In Vorbereitung</x-admin.badge>
                        @endif
                    </div>
                    <p class="mt-3 text-sm leading-6 text-[#756f64]">{{ \App\Http\Controllers\Admin\DashboardController::MODULE_DESCRIPTIONS[$item['href']] ?? '' }}</p>
                </a>
            @endforeach
        </div>
    </section>
</div>
@endsection
