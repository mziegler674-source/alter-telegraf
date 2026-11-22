{{-- DeliveryButtons aus components/DeliveryLinks.tsx. Mindesthoehe 44 px. --}}
@props(['dark' => true])
@php($style = $dark
    ? 'border-white/15 bg-white/[0.06] text-white/85 hover:border-white/40 hover:bg-white/[0.12] hover:text-white'
    : 'border-[#211f1b]/15 bg-white text-[#211f1b] hover:border-[#211f1b]/35 hover:bg-[#f0ebdf]')
<div class="flex flex-wrap gap-2.5">
    @foreach (config('site.lieferdienste') as $service)
        <a href="{{ $service['href'] }}" target="_blank" rel="noopener noreferrer" aria-label="Bei {{ $service['name'] }} online bestellen"
           style="--marke: {{ $service['color'] }}"
           class="group inline-flex min-h-[44px] items-center gap-2.5 rounded-full border px-4 py-2.5 text-sm font-semibold transition hover:border-[var(--marke)] {{ $style }}">
            <span aria-hidden="true" class="h-2.5 w-2.5 shrink-0 rounded-full transition group-hover:scale-125" style="background-color: {{ $service['color'] }}"></span>
            {{ $service['name'] }}
        </a>
    @endforeach
</div>
