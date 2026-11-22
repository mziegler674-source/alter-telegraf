{{-- DeliveryLinks (Abschnitt) aus components/DeliveryLinks.tsx --}}
@props(['dark' => false])
<section class="{{ $dark ? 'border-t border-white/10 bg-[#211f1b] px-6 py-20 text-[#f5f1e8] lg:px-10' : 'border-t border-[#211f1b]/10 px-6 py-20 lg:px-10' }}">
    <div class="mx-auto max-w-3xl text-center">
        <p class="text-xs font-bold uppercase tracking-[0.3em] {{ $dark ? 'text-[#d8c39a]' : 'text-[#b08a4a]' }}">Online bestellen</p>

        <h2 class="mt-5 font-serif text-3xl leading-tight sm:text-4xl">
            Lassen Sie sich unsere Küche
            <br>
            <span class="{{ $dark ? 'italic text-[#d8c39a]' : 'italic text-[#b08a4a]' }}">nach Hause liefern.</span>
        </h2>

        <div class="mt-9 flex flex-wrap justify-center gap-3">
            @foreach (config('site.lieferdienste') as $service)
                <a href="{{ $service['href'] }}" target="_blank" rel="noopener noreferrer" aria-label="Bei {{ $service['name'] }} online bestellen"
                   style="--marke: {{ $service['color'] }}"
                   class="group inline-flex min-h-[44px] items-center gap-3 rounded-full border px-7 py-3.5 text-sm font-semibold transition hover:border-[var(--marke)] {{ $dark ? 'border-white/25 text-[#f5f1e8]' : 'border-[#211f1b]/20 text-[#211f1b]' }}">
                    <span aria-hidden="true" class="h-2.5 w-2.5 shrink-0 rounded-full transition group-hover:scale-125" style="background-color: {{ $service['color'] }}"></span>
                    {{ $service['name'] }}
                </a>
            @endforeach
        </div>
    </div>
</section>
