{{-- Reiter der Zimmerpraesentation (Allgemein, Bilder, Ausstattung) wie auf den Seiten der Quelle. --}}
@php
    $tabs = ['allgemein' => ['Allgemein', '/admin/hotel/zimmerarten'], 'bilder' => ['Bilder', '/admin/hotel/zimmerarten/bilder'], 'ausstattung' => ['Ausstattung', '/admin/hotel/ausstattung']];
@endphp
<nav class="mt-6 flex flex-wrap gap-2 text-sm">
    @foreach ($tabs as $key => [$label, $href])
        @if ($key === $current)
            <span class="rounded-full bg-[#315c45] px-4 py-2 font-semibold text-white">{{ $label }}</span>
        @else
            <a href="{{ $href }}" class="rounded-full border border-[#211f1b]/15 bg-white px-4 py-2 font-semibold transition hover:border-[#315c45]">{{ $label }}</a>
        @endif
    @endforeach
</nav>
