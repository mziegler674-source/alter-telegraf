{{-- EmptyState aus components/hotel-admin/ui.tsx --}}
@props(['title'])
<div {{ $attributes }} class="rounded-2xl border border-dashed border-[#211f1b]/15 bg-white p-10 text-center">
    <p class="text-lg font-semibold">{{ $title }}</p>
    @if (trim($slot) !== '')
        <div class="mt-2 text-sm text-[#756f64]">{{ $slot }}</div>
    @endif
</div>
