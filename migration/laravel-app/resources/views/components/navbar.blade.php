{{-- Uebertragen aus components/Navbar.tsx der Quelle. Klassen unveraendert. --}}
@props(['section' => 'home', 'tone' => 'hell', 'accent' => 'gruen'])
@php
    $accentClass = [
        'gruen' => 'bg-[#315c45] text-white hover:bg-[#264936]',
        'sand' => 'bg-[#d8c39a] text-[#211f1b] hover:bg-[#eadbbd]',
    ][$accent];
    $farbe = [
        'hell' => ['logo' => 'text-white', 'sub' => 'text-[#d8c39a]', 'link' => 'text-white/85 hover:text-[#d8c39a]', 'button' => 'border-white/30 text-white hover:border-[#d8c39a] hover:text-[#d8c39a]'],
        'dunkel' => ['logo' => 'text-[#211f1b]', 'sub' => 'text-[#315c45]', 'link' => 'text-[#211f1b] hover:text-[#315c45]', 'button' => 'border-[#211f1b]/30 text-[#211f1b] hover:border-[#315c45] hover:text-[#315c45]'],
    ][$tone];
    $links = match ($section) {
        'restaurant' => [
            ['label' => 'Unsere Karten', 'href' => '/restaurant#speisekarte'],
            ['label' => 'Gassenverkauf', 'href' => '/restaurant/gassenverkauf'],
            ['label' => 'Tagesempfehlung', 'href' => '/restaurant#tagesempfehlung'],
            ['label' => 'Gastgarten', 'href' => '/restaurant#gastgarten'],
        ],
        'hotel' => [
            ['label' => 'Zimmer', 'href' => '/hotel#zimmer'],
            ['label' => 'Frühstück', 'href' => '/fruehstueck'],
            ['label' => 'Übernachten', 'href' => '/hotel#uebernachten'],
            ['label' => 'Ausstattung', 'href' => '/hotel#ausstattung'],
            ['label' => 'Kontakt', 'href' => '/hotel#kontakt'],
        ],
        default => [],
    };
    $isHome = $section === 'home';
    $other = $section === 'restaurant' ? ['/hotel', 'Hotel'] : ['/restaurant', 'Restaurant'];
@endphp
<header class="absolute left-0 right-0 top-0 z-50" x-data="{ open: false }">
    <div class="mx-auto max-w-7xl px-6 py-5 lg:px-10">
        <nav class="flex items-center justify-between">
            <a href="/" x-on:click="open = false" class="flex flex-col leading-none">
                <span class="text-lg font-semibold tracking-[0.18em] {{ $farbe['logo'] }}">ALTER TELEGRAF</span>
                <span class="mt-1 text-[10px] uppercase tracking-[0.35em] {{ $farbe['sub'] }}">Graz · Grabenstraße</span>
            </a>

            {{-- L1 (22.11.2026): gap-4 zwischen md und lg, damit die Navigation bei 768 px nicht ueberlaeuft (in A 21-51 px). Ab lg wie in A. --}}
            <div class="hidden items-center gap-4 md:flex lg:gap-7">
                @if ($isHome)
                    <a href="/restaurant" class="text-sm font-medium transition {{ $farbe['link'] }}">Hendl-Eck</a>
                    <a href="/hotel" class="text-sm font-medium transition {{ $farbe['link'] }}">Hotel</a>
                @else
                    @foreach ($links as $link)
                        <a href="{{ $link['href'] }}" class="text-sm font-medium transition {{ $farbe['link'] }}">{{ $link['label'] }}</a>
                    @endforeach

                    <a href="{{ $other[0] }}" class="text-sm font-medium transition {{ $farbe['link'] }}">{{ $other[1] }}</a>

                    @if ($section === 'restaurant')
                        <a href="/restaurant#reservieren" class="ml-2 rounded-full px-5 py-2.5 text-sm font-semibold transition {{ $accentClass }}">Tisch reservieren</a>
                    @endif
                    @if ($section === 'hotel')
                        <a href="/hotel/buchen" class="ml-2 rounded-full px-5 py-2.5 text-sm font-semibold transition {{ $accentClass }}">Zimmer buchen</a>
                    @endif
                @endif
            </div>

            <button type="button" x-on:click="open = !open" aria-label="Menü öffnen" x-bind:aria-expanded="open.toString()" aria-expanded="false"
                    class="flex h-11 w-11 items-center justify-center rounded-full border transition md:hidden {{ $farbe['button'] }}">
                <div class="flex flex-col gap-1.5">
                    <span class="block h-px w-5 bg-current transition" x-bind:class="open && 'translate-y-[4px] rotate-45'"></span>
                    <span class="block h-px w-5 bg-current transition" x-bind:class="open && 'opacity-0'"></span>
                    <span class="block h-px w-5 bg-current transition" x-bind:class="open && '-translate-y-[4px] -rotate-45'"></span>
                </div>
            </button>
        </nav>

        <div x-show="open" x-cloak class="mt-4 overflow-hidden rounded-2xl border border-white/10 bg-[#211f1b]/95 p-4 shadow-2xl backdrop-blur-md md:hidden">
            <div class="flex flex-col">
                @if ($isHome)
                    <a href="/restaurant" x-on:click="open = false" class="border-b border-white/10 px-4 py-4 text-sm font-medium text-white/85">Hendl-Eck</a>
                    <a href="/hotel" x-on:click="open = false" class="px-4 py-4 text-sm font-medium text-white/85">Hotel Alter Telegraf</a>
                @else
                    @foreach ($links as $link)
                        <a href="{{ $link['href'] }}" x-on:click="open = false" class="border-b border-white/10 px-4 py-4 text-sm font-medium text-white/85">{{ $link['label'] }}</a>
                    @endforeach
                    <a href="{{ $other[0] }}" x-on:click="open = false" class="border-b border-white/10 px-4 py-4 text-sm font-medium text-white/85">{{ $other[1] }}</a>
                    @if ($section === 'restaurant')
                        <a href="/restaurant#reservieren" x-on:click="open = false" class="mt-4 rounded-full px-5 py-4 text-center text-sm font-bold uppercase tracking-wider {{ $accentClass }}">Tisch reservieren</a>
                    @endif
                    @if ($section === 'hotel')
                        <a href="/hotel/buchen" x-on:click="open = false" class="mt-4 rounded-full px-5 py-4 text-center text-sm font-bold uppercase tracking-wider {{ $accentClass }}">Zimmer buchen</a>
                    @endif
                @endif
            </div>
        </div>
    </div>
</header>
