{{-- Uebertragen aus app/restaurant/speisekarte/page.tsx der Quelle. --}}
@extends('layouts.base')

@section('title', 'Speisekarte · Hendl-Eck Graz')
@section('description', 'Die Speisekarte des Hendl-Eck im Alten Telegraf, Grabenstraße 12 in Graz.')
@section('canonical', '/restaurant/speisekarte')

@section('body')
<x-public-menu menu="SPEISEKARTE" eyebrow="Aus unserer Küche" title="Unsere" title-accent="Speisekarte."
               intro="Frisch zubereitet in unserer Küche mitten in Graz. Unsere Speisen gibt es auch zum Mitnehmen.">
    <x-slot:footer>
        <section class="border-t border-[#211f1b]/10 px-6 py-16 lg:px-10">
            <div class="mx-auto flex max-w-3xl flex-col items-start gap-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-[#756f64]">Unsere Speisen auch zum Mitnehmen.</p>
                <a href="/restaurant/gassenverkauf" class="rounded-full bg-[#211f1b] px-7 py-3.5 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630]">Gassenverkauf ansehen</a>
            </div>
        </section>
    </x-slot:footer>
</x-public-menu>
@endsection
