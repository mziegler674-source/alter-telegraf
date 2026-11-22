{{-- Uebertragen aus components/SiteFooter.tsx (SiteFooter). --}}
@props(['lieferdienste' => false])
@php($b = config('site.betrieb'))
<footer class="mt-auto bg-[#211f1b] px-5 py-14 text-white sm:px-8 lg:px-10">
    <div class="mx-auto max-w-7xl">
        <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="text-lg font-semibold tracking-[0.18em]">{{ mb_strtoupper($b['name']) }}</p>
                <p class="mt-2 text-[10px] uppercase tracking-[0.35em] text-[#c9a96a]">{{ $b['zusatz'] }} · {{ $b['ort'] }}</p>
            </div>

            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wider text-white/50">Adresse</h2>
                <p class="mt-3 text-white/80">{{ config('site.anschrift.strasse') }}<br>{{ config('site.anschrift.plz') }} {{ config('site.anschrift.stadt') }}</p>
            </div>

            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wider text-white/50">Kontakt</h2>
                <a href="tel:{{ config('site.kontakt.telefonRoh') }}" class="mt-3 block text-white/80 transition hover:text-[#c9a96a]">{{ config('site.kontakt.telefon') }}</a>
                <a href="mailto:{{ config('site.kontakt.email') }}" class="mt-1 block break-all text-white/80 transition hover:text-[#c9a96a]">{{ config('site.kontakt.email') }}</a>
            </div>

            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wider text-white/50">Rezeption</h2>
                <p class="mt-3 text-white/80">{{ config('site.zeiten.rezeption') }}</p>
                <p class="mt-1 text-sm text-white/50">{{ config('site.zeiten.ruhetag') }}</p>
            </div>
        </div>

        @if ($lieferdienste)
            <div class="mt-12 border-t border-white/10 pt-8">
                <h2 class="text-sm font-semibold uppercase tracking-wider text-white/50">Online bestellen</h2>
                <div class="mt-4"><x-delivery-buttons /></div>
            </div>
        @endif

        <nav aria-label="Seiten" class="mt-12 border-t border-white/10 pt-8">
            <ul class="flex flex-wrap gap-x-6 gap-y-3 text-sm">
                @foreach (config('site.seiten') as $seite)
                    <li><a href="{{ $seite['href'] }}" class="text-white/70 underline-offset-4 transition hover:text-[#c9a96a] hover:underline">{{ $seite['titel'] }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="mt-10 flex flex-col gap-5 border-t border-white/10 pt-6 text-white/45 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm">© {{ now(config('site.timezone'))->year }} {{ $b['langName'] }}</p>
            <x-legal-links />
        </div>
    </div>
</footer>
