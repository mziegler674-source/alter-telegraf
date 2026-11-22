{{-- LegalShell aus components/LegalShell.tsx: Rahmen der rechtlichen Seiten. --}}
@props(['titel', 'stand' => null])
<x-navbar tone="dunkel" />

<main class="flex-1 bg-[#f5f1e8] px-5 pb-20 pt-28 text-[#3a362f] sm:px-8 sm:pt-32 lg:px-10">
    <div class="mx-auto max-w-3xl">
        <h1 class="font-serif text-4xl leading-tight text-[#211f1b] sm:text-5xl">{{ $titel }}</h1>

        @if ($stand)
            <p class="mt-4 text-sm text-[#756f64]">Stand: {{ $stand }}</p>
        @endif

        @isset($einleitung)
            <div class="mt-6 text-lg leading-relaxed text-[#3a362f]">{{ $einleitung }}</div>
        @endisset

        <div class="legal mt-12">{{ $slot }}</div>
    </div>
</main>

<x-site-footer />
