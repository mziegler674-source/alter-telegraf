{{-- PageIntro aus components/hotel-admin/ui.tsx. Slots "action" bzw. "actionRaw" optional. --}}
@props(['eyebrow', 'title', 'description' => null])
<div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <p class="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">{{ $eyebrow }}</p>
        <h1 class="mt-3 text-4xl sm:text-5xl">{{ $title }}</h1>
        @if ($description)
            <p class="mt-4 max-w-2xl text-[#756f64]">{{ $description }}</p>
        @endif
    </div>
    @isset($action)
        <div class="shrink-0">{{ $action }}</div>
    @endisset
    {{-- actionRaw: Aktion inkl. eigenem <div class="shrink-0">, wenn sie wie
         in der Quelle ganz entfallen kann (action = null). --}}
    @isset($actionRaw)
        {{ $actionRaw }}
    @endisset
</div>
