{{-- /admin/karten - Port von app/admin/karten/page.tsx. --}}
@extends('layouts.admin')

@section('content')
<main class="min-h-screen bg-[#f5f1e8] text-[#211f1b]" x-data="adminCards">
    <header class="bg-[#211f1b] text-white">
        <div class="mx-auto flex max-w-4xl items-center justify-between px-6 py-5 lg:px-10">
            <div>
                <p class="text-sm font-semibold tracking-[0.18em]">ALTER TELEGRAF</p>
                <p class="mt-1 text-[10px] uppercase tracking-[0.3em] text-[#c9a96a]">Administration</p>
            </div>
            <div class="flex items-center gap-5">
                <a href="/restaurant" class="text-sm text-white/60 transition hover:text-white">Seite ansehen</a>
                <a href="/admin" class="text-sm text-white/60 transition hover:text-white">← Dashboard</a>
            </div>
        </div>
    </header>

    <div class="mx-auto max-w-4xl px-6 py-12 lg:px-10">
        <x-admin.page-intro eyebrow="Restaurant" title="Unsere Karten"
            description="Jede Karte ist eine eigene PDF. Wählen Sie eine neue Datei aus und laden Sie sie hoch – die alte wird ersetzt und die neue ist sofort auf der Website sichtbar." />

        <div class="mt-8 space-y-3">
            <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
            <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
        </div>

        <section class="mt-8">
            <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
            <template x-if="!loading">
                <div class="divide-y divide-[#211f1b]/10 overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                    <template x-for="card in cards" :key="card.slug">
                        <div class="p-5 sm:p-6">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold" x-text="card.title"></p>
                                    <p class="mt-1 text-sm text-[#756f64]" x-text="card.fileName ? details(card) : 'Noch keine PDF hinterlegt'"></p>
                                </div>
                                <template x-if="card.fileName">
                                    <div class="flex items-center gap-3">
                                        <x-admin.badge tone="green">Online</x-admin.badge>
                                        <a x-bind:href="`/karten/${card.slug}`" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-[#315c45] underline underline-offset-4">Ansehen</a>
                                    </div>
                                </template>
                                <template x-if="!card.fileName"><x-admin.badge tone="gray">Nicht sichtbar</x-admin.badge></template>
                            </div>

                            <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                                <input type="file" accept="application/pdf,.pdf" x-bind:data-karte="card.slug"
                                    class="w-full text-sm text-[#756f64] file:mr-4 file:rounded-full file:border-0 file:bg-[#e9e2d5] file:px-5 file:py-2.5 file:text-sm file:font-bold file:text-[#211f1b] hover:file:bg-[#dbd2c2] sm:w-auto">
                                <div class="flex gap-2">
                                    <x-admin.button small x-on:click="upload(card.slug, $el.closest('.p-5').querySelector('input[type=file]'))" x-bind:disabled="busySlug === card.slug" x-text="busySlug === card.slug ? 'Hochladen...' : 'Hochladen'">Hochladen</x-admin.button>
                                    <template x-if="card.fileName">
                                        <x-admin.button variant="danger" small x-on:click="removeFile(card)" x-bind:disabled="busySlug === card.slug">Entfernen</x-admin.button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </section>

        <p class="mt-6 text-sm text-[#756f64]">Es sind {{ count(\App\Domain\Content\MenuCards::LIST) }} Karten vorgesehen. Karten ohne PDF werden auf der Website nicht angeboten.</p>
    </div>
</main>
@endsection
