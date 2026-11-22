{{-- /admin/tagesmenue - Port von app/admin/tagesmenue/page.tsx. --}}
@extends('layouts.admin')

@section('content')
<main class="min-h-screen bg-[#f5f1e8] text-[#211f1b]" x-data="adminDailyMenu">
    <header class="border-b border-[#211f1b]/10 bg-[#211f1b] text-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-5 lg:px-10">
            <div>
                <p class="text-sm font-semibold tracking-[0.18em]">ALTER TELEGRAF</p>
                <p class="mt-1 text-[10px] uppercase tracking-[0.3em] text-[#c9a96a]">Administration</p>
            </div>
            <a href="/admin" class="text-sm text-white/60 transition hover:text-white">← Dashboard</a>
        </div>
    </header>

    <div class="mx-auto max-w-5xl px-6 py-12 lg:px-10 lg:py-16">
        <div>
            <p class="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Speiseverwaltung</p>
            <h1 class="mt-3 text-4xl sm:text-5xl">Tagesmenü bearbeiten</h1>
            <p class="mt-4 max-w-2xl text-[#756f64]">Aktualisieren Sie hier das Tagesmenü für Ihre Gäste.</p>
        </div>

        <div class="mt-10 rounded-2xl border border-[#211f1b]/10 bg-white p-7 shadow-sm sm:p-10">
            <div>
                <label class="text-sm font-bold">Wochentag</label>
                <select x-model="selectedDay" class="mt-3 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-4 text-[#211f1b] outline-none transition focus:border-[#b08a4a]">
                    <template x-for="day in days" :key="day"><option :value="day" x-text="day"></option></template>
                </select>
            </div>

            <div class="mt-7">
                <label class="text-sm font-bold">Gericht</label>
                <input type="text" :value="dish" @input="dish = $event.target.value" placeholder="z. B. Backhendl mit Erdäpfelsalat" class="mt-3 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-4 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a]">
            </div>

            <div class="mt-7">
                <label class="text-sm font-bold">Beschreibung</label>
                <textarea :value="description" @input="description = $event.target.value" placeholder="Kurze Beschreibung des Tagesmenüs" rows="4" class="mt-3 w-full resize-none rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-4 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a]"></textarea>
            </div>

            <div class="mt-7">
                <label class="text-sm font-bold">Preis</label>
                <div class="relative mt-3">
                    <input type="number" step="0.10" min="0" :value="price" @input="price = $event.target.value" placeholder="12,90" class="w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-4 pr-14 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a]">
                    <span class="absolute right-4 top-1/2 -translate-y-1/2 font-semibold text-[#756f64]">€</span>
                </div>
            </div>

            <div class="mt-8 rounded-xl bg-[#e9e2d5] p-5">
                <label class="flex cursor-pointer items-center gap-4">
                    <input type="checkbox" :checked="visible" @change="visible = $event.target.checked" class="h-5 w-5 accent-[#b08a4a]">
                    <div>
                        <p class="font-semibold">Auf Website anzeigen</p>
                        <p class="mt-1 text-sm text-[#756f64]">Das Menü wird für Gäste sichtbar.</p>
                    </div>
                </label>
            </div>

            <div class="mt-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <a href="/admin" class="text-center text-sm font-semibold text-[#756f64] hover:text-[#211f1b]">Abbrechen</a>
                <button type="button" @click="handleSave()" :disabled="saving" class="rounded-full bg-[#211f1b] px-8 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630] disabled:cursor-not-allowed disabled:opacity-60" x-text="saving ? 'Speichern...' : 'Menü speichern'">Menü speichern</button>
            </div>

            <template x-if="saved">
                <div class="mt-6 rounded-xl border border-green-200 bg-green-50 p-4 text-sm font-semibold text-green-800">✓ Tagesmenü wurde erfolgreich gespeichert.<template x-if="notice"><span class="mt-1 block font-normal text-green-900/80" x-text="notice"></span></template></div>
            </template>

            <template x-if="error">
                <div class="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-800" x-text="error"></div>
            </template>
        </div>

        <section class="mt-14">
            <div>
                <p class="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Wiederverwenden</p>
                <h2 class="mt-3 text-3xl sm:text-4xl">Bereits verwendete Menüs</h2>
                <p class="mt-3 max-w-2xl text-[#756f64]">Hier finden Sie bereits eingegebene Menüs. Mit „Übernehmen“ werden Gericht, Beschreibung und Preis automatisch in das Formular geladen.</p>
            </div>

            <template x-if="loadingTemplates">
                <div class="mt-7 rounded-2xl border border-[#211f1b]/10 bg-white p-8 text-center text-sm text-[#756f64]">Gespeicherte Menüs werden geladen...</div>
            </template>

            <template x-if="!loadingTemplates && templates.length === 0">
                <div class="mt-7 rounded-2xl border border-[#211f1b]/10 bg-white p-8 text-center">
                    <p class="text-lg font-semibold">Noch keine gespeicherten Menüs</p>
                    <p class="mt-2 text-sm text-[#756f64]">Sobald Sie ein Tagesmenü speichern, erscheint es hier und kann später wiederverwendet werden.</p>
                </div>
            </template>

            <template x-if="!loadingTemplates && templates.length > 0">
                <div class="mt-7 grid gap-4">
                    <template x-for="template in templates" :key="template.id">
                        <div class="rounded-2xl border border-[#211f1b]/10 bg-white p-6 shadow-sm transition hover:border-[#b08a4a]/40 sm:p-7">
                            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="text-xl font-semibold text-[#211f1b]" x-text="template.dish"></p>
                                    <template x-if="template.description"><p class="mt-2 text-sm leading-6 text-[#756f64]" x-text="template.description"></p></template>
                                    <p class="mt-3 text-sm font-bold text-[#b08a4a]" x-text="formatMoney(template.price)"></p>
                                </div>
                                <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                                    <button type="button" @click="vorlageUebernehmen(template)" class="rounded-full bg-[#e9e2d5] px-6 py-3 text-sm font-bold text-[#211f1b] transition hover:bg-[#b08a4a] hover:text-white">Übernehmen</button>
                                    <button type="button" @click="deleteTemplate(template.id)" :disabled="deletingId === template.id" class="rounded-full border border-red-200 px-6 py-3 text-sm font-bold text-red-700 transition hover:bg-red-600 hover:text-white disabled:cursor-not-allowed disabled:opacity-50" x-text="deletingId === template.id ? 'Löschen...' : 'Löschen'"></button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </template>
        </section>

        <section class="mt-14">
            <p class="text-sm font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Vorschau</p>
            <div class="mt-5 rounded-2xl border border-[#211f1b]/10 bg-[#e9e2d5] p-7 sm:p-8">
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#b08a4a]" x-text="selectedDay">Dienstag</p>
                <h2 class="mt-3 text-2xl" x-text="dish || 'Ihr Tagesmenü'">Ihr Tagesmenü</h2>
                <p class="mt-3 leading-7 text-[#756f64]" x-text="description || 'Die Beschreibung des Tagesmenüs erscheint hier.'">Die Beschreibung des Tagesmenüs erscheint hier.</p>
                <template x-if="price"><p class="mt-5 text-xl font-bold text-[#211f1b]" x-text="formatMoney(price)"></p></template>
                <template x-if="!visible"><p class="mt-5 text-xs font-bold uppercase tracking-wider text-red-700">Aktuell nicht auf der Website sichtbar</p></template>
            </div>
        </section>
    </div>
</main>
@endsection
