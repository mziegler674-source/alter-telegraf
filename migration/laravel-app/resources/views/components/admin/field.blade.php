{{-- Field aus components/hotel-admin/ui.tsx: <label> mit Titel, Inhalt, Hinweis. --}}
@props(['label', 'hint' => null, 'required' => false, 'class' => ''])
<label {{ $attributes->except('class') }} class="block {{ $class }}">
    <span class="text-sm font-bold">{{ $label }}@if ($required)<span class="text-[#b08a4a]"> *</span>@endif</span>
    {{ $slot }}
    @if ($hint)
        <span class="mt-1 block text-xs text-[#756f64]">{{ $hint }}</span>
    @endif
</label>
