{{-- /admin/gassenverkauf - Port von app/admin/gassenverkauf/page.tsx mit CardUpload. --}}
@extends('layouts.admin')

@php($slug = \App\Domain\Content\MenuCards::gassenkarte()['slug'])
@php($publicHref = '/restaurant/gassenverkauf')

@section('content')
<main class="min-h-screen bg-[#f5f1e8] text-[#211f1b]">
    <header class="bg-[#211f1b] text-white">
        <div class="mx-auto flex max-w-4xl items-center justify-between px-6 py-5 lg:px-10">
            <div>
                <p class="text-sm font-semibold tracking-[0.18em]">ALTER TELEGRAF</p>
                <p class="mt-1 text-[10px] uppercase tracking-[0.3em] text-[#c9a96a]">Administration</p>
            </div>
            <a href="/admin" class="text-sm font-semibold underline underline-offset-4">Zurück</a>
        </div>
    </header>

    <div class="mx-auto max-w-4xl px-6 py-12 lg:px-10">
        <p class="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Gassenverkauf</p>
        <h1 class="mt-3 font-serif text-4xl">Gassenkarte</h1>
        <p class="mt-4 max-w-2xl text-sm leading-6 text-[#756f64]">Die gesamte Karte zum Mitnehmen liegt als eine PDF vor. Hier laden Sie sie hoch oder tauschen sie gegen eine neue Fassung – auf der Website ist sie danach sofort anklickbar.</p>

        <div class="mt-8" x-data="cardUpload(@js($slug))">
                <template x-if="loading"><p class="text-sm text-[#756f64]">Karte wird geladen …</p></template>
                <template x-if="!loading">
                    <div class="rounded-2xl border border-[#211f1b]/10 bg-white p-6">
                        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
                        <template x-if="success"><x-admin.alert kind="success" x-text="success" /></template>

                        <div class="flex flex-wrap items-center gap-3">
                            <p class="font-serif text-xl" x-text="card?.title ?? 'Gassenkarte'"></p>
                            <template x-if="card?.fileName"><x-admin.badge tone="green">online</x-admin.badge></template>
                            <template x-if="!card?.fileName"><x-admin.badge tone="amber">noch keine PDF</x-admin.badge></template>
                        </div>

                        <template x-if="card?.fileName"><p class="mt-2 text-sm text-[#756f64]" x-text="details"></p></template>
                        <template x-if="!card?.fileName"><p class="mt-2 text-sm text-[#756f64]">Solange keine PDF hinterlegt ist, erscheint auf der Website kein Download.</p></template>

                        <div class="mt-5 flex flex-wrap items-center gap-3">
                            <input x-ref="input" type="file" accept="application/pdf,.pdf" aria-label="PDF-Datei für die Gassenkarte auswählen" class="max-w-full text-sm file:mr-3 file:min-h-[40px] file:cursor-pointer file:rounded-full file:border-0 file:bg-[#211f1b] file:px-5 file:py-2.5 file:text-sm file:font-semibold file:text-white">
                            <x-admin.button x-on:click="upload()" x-bind:disabled="busy" x-text="busy ? 'Wird übertragen …' : card?.fileName ? 'PDF ersetzen' : 'PDF hochladen'">PDF hochladen</x-admin.button>
                            <template x-if="card?.fileName">
                                <a href="/karten/{{ $slug }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold underline underline-offset-4">PDF ansehen</a>
                            </template>
                            <template x-if="card?.fileName">
                                <button type="button" x-on:click="removeFile()" x-bind:disabled="busy" class="text-sm font-semibold text-red-700 underline underline-offset-4 disabled:opacity-50">PDF entfernen</button>
                            </template>
                        </div>

                        <p class="mt-5 text-xs leading-5 text-[#756f64]">Eine zusammenhängende PDF für die gesamte Karte, höchstens {{ \App\Domain\Content\MenuCards::MAX_PDF_BYTES / 1024 / 1024 }} MB. Beim Hochladen wird geprüft, ob es sich wirklich um eine PDF handelt. Eine neue Datei ersetzt die bisherige sofort – <a href="{{ $publicHref }}" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">auf der Website</a> ist danach die neue Fassung abrufbar.</p>
                    </div>
                </template>
        </div>

        <section class="mt-16 border-t border-[#211f1b]/10 pt-10">
            <p class="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Zusätzlich</p>
            <h2 class="mt-3 font-serif text-2xl">Einzelne Gerichte</h2>
            <p class="mt-3 max-w-2xl text-sm leading-6 text-[#756f64]">Diese Liste stammt aus der Zeit vor der Gassenkarte. Sobald oben eine PDF hinterlegt ist, zeigt die Website die PDF und nicht mehr diese Liste. Die Einträge bleiben erhalten und werden nicht gelöscht.</p>
            <a href="/admin/gassenverkauf/gerichte" class="mt-5 inline-flex min-h-[44px] items-center rounded-full border border-[#211f1b]/20 px-6 py-3 text-sm font-bold transition hover:border-[#211f1b]/50">Einzelne Gerichte bearbeiten →</a>
        </section>
    </div>
</main>
@endsection
