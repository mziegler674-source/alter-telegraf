{{-- Alert aus components/hotel-admin/ui.tsx --}}
@props(['kind' => 'info'])
@php
    $styles = [
        'error' => 'border-red-200 bg-red-50 text-red-800',
        'success' => 'border-green-200 bg-green-50 text-green-800',
        'info' => 'border-[#b08a4a]/30 bg-[#f4ead5] text-[#6b5125]',
    ][$kind];
@endphp
<div {{ $attributes }} class="rounded-xl border p-4 text-sm font-semibold {{ $styles }}">{{ $slot }}</div>
