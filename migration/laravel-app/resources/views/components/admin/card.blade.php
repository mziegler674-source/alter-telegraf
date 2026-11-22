{{-- Card aus components/hotel-admin/ui.tsx --}}
@props(['class' => ''])
<div {{ $attributes->except('class') }} class="rounded-2xl border border-[#211f1b]/10 bg-white p-6 shadow-sm sm:p-8 {{ $class }}">{{ $slot }}</div>
