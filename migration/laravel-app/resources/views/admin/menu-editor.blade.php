{{--
    Einzelgerichte - Port von components/menu-admin/MenuEditor.tsx.
    Parameter: $menu, $title, $intro, $publicHref.
--}}
@extends('layouts.admin')

@section('content')
<main class="min-h-screen bg-[#f5f1e8] text-[#211f1b]" x-data="menuEditor(@js($menu))">
    <header class="bg-[#211f1b] text-white">
        <div class="mx-auto flex max-w-5xl items-center justify-between px-6 py-5 lg:px-10">
            <div>
                <p class="text-sm font-semibold tracking-[0.18em]">ALTER TELEGRAF</p>
                <p class="mt-1 text-[10px] uppercase tracking-[0.3em] text-[#c9a96a]">Administration</p>
            </div>
            <div class="flex items-center gap-5">
                <a href="{{ $publicHref }}" class="text-sm text-white/60 transition hover:text-white">Seite ansehen</a>
                <a href="/admin" class="text-sm text-white/60 transition hover:text-white">← Dashboard</a>
            </div>
        </div>
    </header>

    <div class="mx-auto max-w-5xl px-6 py-12 lg:px-10">
        <x-admin.page-intro eyebrow="Restaurant" :title="$title" :description="$intro">
            <x-slot:actionRaw>
                <template x-if="editingId === null"><div class="shrink-0"><x-admin.button x-on:click="openForm()">+ Gericht hinzufügen</x-admin.button></div></template>
            </x-slot:actionRaw>
        </x-admin.page-intro>

        <div class="mt-8 space-y-3">
            <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
            <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
        </div>

        <template x-if="editingId !== null">
            <x-admin.card class="mt-8">
                <h2 class="font-serif text-2xl" x-text="editingId === 'new' ? 'Neues Gericht' : 'Gericht bearbeiten'"></h2>

                <div class="mt-6 grid gap-5">
                    <x-admin.field label="Name" required>
                        <input x-model="form.name" placeholder="Backhendl" class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60">
                    </x-admin.field>
                    <x-admin.field label="Beschreibung">
                        <input x-model="form.description" placeholder="mit Erdäpfelsalat" class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60">
                    </x-admin.field>
                    <x-admin.field label="Preis" required hint="Zum Beispiel 16,90">
                        <div class="relative">
                            <input x-model="form.price" placeholder="16,90" class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60 pr-12">
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 font-semibold text-[#756f64]">€</span>
                        </div>
                    </x-admin.field>
                    <x-admin.checkbox label="Auf der Website anzeigen" model="form.active" />
                </div>

                <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <x-admin.button variant="ghost" x-on:click="editingId = null" x-bind:disabled="busy">Abbrechen</x-admin.button>
                    <x-admin.button x-on:click="save()" x-bind:disabled="busy" x-text="busy ? 'Speichern...' : 'Speichern'">Speichern</x-admin.button>
                </div>
            </x-admin.card>
        </template>

        <section class="mt-8">
            <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
            <template x-if="!loading && items.length === 0">
                <x-admin.empty-state title="Noch keine Gerichte">Legen Sie das erste Gericht über „Gericht hinzufügen“ an.</x-admin.empty-state>
            </template>
            <template x-if="!loading && items.length > 0">
                <div class="divide-y divide-[#211f1b]/10 overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                    <template x-for="item in items" :key="item.id">
                        <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between" :class="item.active ? '' : 'bg-[#f5f1e8]/60'">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-3">
                                    <p class="font-semibold" x-text="item.name"></p>
                                    <template x-if="!item.active"><x-admin.badge tone="gray">Ausgeblendet</x-admin.badge></template>
                                </div>
                                <template x-if="item.description"><p class="mt-1 text-sm text-[#756f64]" x-text="item.description"></p></template>
                            </div>
                            <div class="flex shrink-0 items-center gap-3">
                                <span class="font-serif text-xl" x-text="formatMoney(item.price)"></span>
                                <x-admin.button small variant="secondary" x-on:click="openForm(item)" x-bind:disabled="busy">Bearbeiten</x-admin.button>
                                <x-admin.button small variant="secondary" x-on:click="toggleActive(item)" x-bind:disabled="busy" x-text="item.active ? 'Ausblenden' : 'Anzeigen'"></x-admin.button>
                                <x-admin.button small variant="danger" x-on:click="remove(item)" x-bind:disabled="busy">Löschen</x-admin.button>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </section>
    </div>
</main>
@endsection
