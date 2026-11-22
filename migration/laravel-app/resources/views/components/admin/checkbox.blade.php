{{-- Checkbox aus components/hotel-admin/ui.tsx. model: Alpine-Ausdruck fuer den Wert. --}}
@props(['label', 'description' => null, 'model'])
<label class="flex cursor-pointer items-start gap-3 rounded-xl bg-[#e9e2d5] p-4">
    <input type="checkbox" x-bind:checked="{{ $model }}" x-on:change="{{ $model }} = $event.target.checked" class="mt-0.5 h-5 w-5 accent-[#b08a4a]">
    <span>
        <span class="block font-semibold">{{ $label }}</span>
        @if ($description)
            <span class="mt-1 block text-sm text-[#756f64]">{{ $description }}</span>
        @endif
    </span>
</label>
