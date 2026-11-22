{{-- Badge aus components/hotel-admin/ui.tsx --}}
@props(['tone' => 'neutral'])
@php
    $styles = [
        'neutral' => 'bg-[#e9e2d5] text-[#211f1b]',
        'green' => 'bg-green-100 text-green-700',
        'amber' => 'bg-[#f4ead5] text-[#8a682d]',
        'red' => 'bg-red-100 text-red-700',
        'gray' => 'bg-gray-100 text-gray-600',
    ][$tone];
@endphp
<span {{ $attributes }} class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold {{ $styles }}">{{ $slot }}</span>
