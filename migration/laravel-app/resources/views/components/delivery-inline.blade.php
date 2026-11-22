{{-- DeliveryInline aus components/DeliveryLinks.tsx --}}
<p {{ $attributes->merge(['class' => 'text-sm text-[#756f64]']) }}>
    Online bestellen:
    @foreach (config('site.lieferdienste') as $i => $service)
        <span>@if ($i > 0)<span class="px-1.5 text-[#756f64]/50">·</span>@endif<a href="{{ $service['href'] }}" target="_blank" rel="noopener noreferrer"
              class="underline decoration-[#b08a4a]/50 underline-offset-4 transition hover:text-[#211f1b] hover:decoration-[#b08a4a]">{{ $service['name'] }}</a></span>
    @endforeach
</p>
