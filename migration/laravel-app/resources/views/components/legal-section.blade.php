{{-- LegalSection aus components/LegalShell.tsx --}}
@props(['titel', 'id' => null])
<section @if ($id) id="{{ $id }}" @endif class="mt-10 first:mt-0">
    <h2 class="font-serif text-2xl text-[#211f1b]">{{ $titel }}</h2>
    <div class="mt-4 space-y-4 leading-relaxed">{{ $slot }}</div>
</section>
