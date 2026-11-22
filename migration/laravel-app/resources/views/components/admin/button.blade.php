{{-- Button aus components/hotel-admin/ui.tsx. Alpine-Bindungen als Attribute (x-on:click, x-bind:disabled). --}}
@props(['variant' => 'primary', 'small' => false, 'type' => 'button'])
@php
    $variants = [
        'primary' => 'bg-[#211f1b] text-white hover:bg-[#3a3630]',
        'secondary' => 'bg-[#e9e2d5] text-[#211f1b] hover:bg-[#b08a4a] hover:text-white',
        'danger' => 'border border-red-200 text-red-700 hover:bg-red-600 hover:text-white',
        'ghost' => 'text-[#756f64] hover:text-[#211f1b]',
    ];
@endphp
<button type="{{ $type }}" {{ $attributes }} class="rounded-full font-bold transition disabled:cursor-not-allowed disabled:opacity-50 {{ $small ? 'px-4 py-2 text-xs' : 'px-6 py-3 text-sm' }} {{ $variants[$variant] }}">{{ $slot }}</button>
