{{-- LegalLinks aus components/SiteFooter.tsx. tone "dunkel" = heller Text auf dunklem Grund. --}}
@props(['tone' => 'dunkel'])
@php($farbe = $tone === 'dunkel' ? 'hover:text-[#d8c39a]' : 'text-[#756f64] hover:text-[#315c45]')
<nav aria-label="Rechtliche Hinweise" {{ $attributes }}>
    <ul class="flex flex-wrap gap-x-6 gap-y-2 text-xs uppercase tracking-[0.15em]">
        @foreach (config('site.rechtliches') as $seite)
            <li><a href="{{ $seite['href'] }}" class="underline-offset-4 transition hover:underline {{ $farbe }}">{{ $seite['titel'] }}</a></li>
        @endforeach
    </ul>
</nav>
