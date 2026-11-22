{{-- /admin/hotel/gaeste - Port von app/admin/hotel/gaeste/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')
@php($t = fn (string $model, string $type = 'text', string $extra = '') => '<input class="'.$ic.'"'.($type !== 'text' ? ' type="'.$type.'"' : '').$extra.' x-bind:value="form.'.$model.'" x-on:input="form.'.$model.' = $event.target.value">')

@section('hotel')
<div x-data="guestsPage">
    <x-admin.page-intro eyebrow="Hotel" title="Gäste" description="Stammdaten der Gäste mit allen Aufenthalten. Eine Änderung hier wirkt nur auf die Stammdaten – gespeicherte Buchungen behalten ihre ursprünglichen Daten.">
        <x-slot:action><x-admin.button x-on:click="neu()">Gast anlegen</x-admin.button></x-slot:action>
    </x-admin.page-intro>

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="form">
        <x-admin.detail-modal titel="form.id ? 'Stammdaten bearbeiten' : 'Neuen Gast anlegen'" close="form = null">
            <x-slot:aktionen><x-admin.button variant="ghost" small x-on:click="form = null">Abbrechen</x-admin.button></x-slot:aktionen>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.field label="Vorname" required>{!! $t('firstName') !!}</x-admin.field>
                <x-admin.field label="Nachname" required>{!! $t('lastName') !!}</x-admin.field>
                <x-admin.field label="E-Mail" hint="Dient auch der Erkennung von Dubletten.">{!! $t('email', 'email') !!}</x-admin.field>
                <x-admin.field label="Telefon">{!! $t('phone') !!}</x-admin.field>
                <x-admin.field label="Straße" class="sm:col-span-2">{!! $t('street') !!}</x-admin.field>
                <x-admin.field label="PLZ">{!! $t('postalCode') !!}</x-admin.field>
                <x-admin.field label="Ort">{!! $t('city') !!}</x-admin.field>
                <x-admin.field label="Land" hint="Zweistelliger Ländercode, z. B. AT."><input class="{{ $ic }}" maxlength="2" x-bind:value="form.countryCode" x-on:input="form.countryCode = $event.target.value.toUpperCase(); $event.target.value = form.countryCode"></x-admin.field>
            </div>
            <div class="mt-8 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-5">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Meldedaten – freiwillig</p>
                <p class="mt-2 text-sm text-[#756f64]">Diese Felder bleiben leer, solange sie nicht erhoben werden. Ein rechtlich geprüftes Gästeblatt nach Meldegesetz ist damit noch nicht umgesetzt.</p>
                <div class="mt-5 grid gap-5 sm:grid-cols-2">
                    <x-admin.field label="Geburtsdatum">{!! $t('birthDate', 'date') !!}</x-admin.field>
                    <x-admin.field label="Staatsangehörigkeit">{!! $t('nationality') !!}</x-admin.field>
                    <x-admin.field label="Ausweisart">{!! $t('idDocumentType') !!}</x-admin.field>
                    <x-admin.field label="Ausweisnummer">{!! $t('idDocumentNo') !!}</x-admin.field>
                </div>
            </div>
            <x-admin.field label="Interne Notiz" class="mt-6" hint="Nur für den Betrieb sichtbar."><textarea class="{{ $ic }}" rows="3" x-bind:value="form.notes" x-on:input="form.notes = $event.target.value"></textarea></x-admin.field>
            <div class="mt-6 flex flex-wrap gap-3">
                <x-admin.button x-on:click="speichern(false)" x-bind:disabled="busy" x-text="form.id ? 'Speichern' : 'Anlegen'">Anlegen</x-admin.button>
                <template x-if="!form.id"><x-admin.button variant="secondary" x-bind:disabled="busy" x-on:click="speichern(true)">Trotz Dublette anlegen</x-admin.button></template>
            </div>
        </x-admin.detail-modal>
    </template>

    <x-admin.card class="mt-8">
        <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
            <x-admin.field label="Suche" hint="Name, E-Mail, Telefon oder Buchungsnummer.">
                <input class="{{ $ic }}" x-bind:value="suche" placeholder="z. B. Gruber, AT-2026-…" x-on:input="seite = 1; suche = $event.target.value">
            </x-admin.field>
            <x-admin.field label="Sortierung">
                <select class="{{ $ic }}" x-effect="const v = sort; $nextTick(() => { $el.value = v })" x-on:change="seite = 1; sort = $event.target.value">
                    <template x-for="e in SORTS" :key="e.value"><option :value="e.value" x-text="e.label"></option></template>
                </select>
            </x-admin.field>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-4 text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = nurMitBuchung" x-on:change="seite = 1; nurMitBuchung = $event.target.checked">Nur Gäste mit Buchung</label>
            <label class="flex items-center gap-2"><input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = nurDubletten" x-on:change="seite = 1; nurDubletten = $event.target.checked">Nur mögliche Dubletten<template x-if="data && data.duplicates > 0"><span :class="badgeClass('amber')" x-text="data.duplicates"></span></template></label>
            <template x-if="data"><span class="text-[#756f64]" x-text="`${data.total} von ${data.totalAll} Gästen`"></span></template>
        </div>
    </x-admin.card>

    <section class="mt-8">
        <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
        <template x-if="!loading && gaeste.length === 0">
            <x-admin.empty-state title="Keine Gäste gefunden">Gäste entstehen automatisch mit der ersten Buchung oder lassen sich hier anlegen.</x-admin.empty-state>
        </template>
        <template x-if="!loading && gaeste.length > 0">
            <div class="overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                            <tr>
                                <th class="px-4 py-3">ID</th><th class="px-4 py-3">Name</th><th class="px-4 py-3">Kontakt</th><th class="px-4 py-3">Ort</th>
                                <th class="px-4 py-3 text-right">Buchungen</th><th class="px-4 py-3">Letzter Aufenthalt</th><th class="px-4 py-3 text-right">Umsatz</th><th class="px-4 py-3">Hinweise</th><th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#211f1b]/10">
                            <template x-for="g in gaeste" :key="g.id">
                                <tr>
                                    <td class="px-4 py-4 font-mono text-xs text-[#756f64]" x-text="g.id"></td>
                                    <td class="px-4 py-4 font-semibold" x-text="`${g.lastName}, ${g.firstName}`"></td>
                                    <td class="px-4 py-4"><div class="break-all" x-text="g.email ?? '–'"></div><div class="text-xs text-[#756f64]" x-text="g.phone ?? '–'"></div></td>
                                    <td class="px-4 py-4" x-text="`${g.city ?? '–'}${g.countryCode ? ` (${g.countryCode})` : ''}`"></td>
                                    <td class="px-4 py-4 text-right"><template x-tn="g.bookings"></template><template x-if="g.cancelled + g.noShows > 0"><span class="ml-1 text-xs text-[#756f64]" x-text="`(${g.cancelled + g.noShows} storniert)`"></span></template></td>
                                    <td class="px-4 py-4"><template x-tn="g.lastStay ? formatDate(g.lastStay) : '–'"></template><template x-if="g.nextStay"><div class="text-xs text-[#315c45]" x-text="`kommt ${formatDate(g.nextStay)}`"></div></template></td>
                                    <td class="px-4 py-4 text-right font-semibold" x-text="formatMoney(g.revenue)"></td>
                                    <td class="px-4 py-4">
                                        <div class="flex flex-wrap gap-1">
                                            <template x-if="g.duplicateOf"><x-admin.badge tone="amber">Dublette?</x-admin.badge></template>
                                            <template x-if="g.noShows > 0"><x-admin.badge tone="red">No-Show</x-admin.badge></template>
                                            <template x-if="g.hasNotes"><x-admin.badge tone="neutral">Notiz</x-admin.badge></template>
                                        </div>
                                    </td>
                                    <td class="px-4 py-4 text-right"><x-admin.button small variant="secondary" x-bind:disabled="busy" x-on:click="oeffnen(g.id)">Öffnen</x-admin.button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <template x-if="data && data.pages > 1">
                    <div class="flex items-center justify-between gap-4 border-t border-[#211f1b]/10 px-4 py-4">
                        <x-admin.button small variant="secondary" x-bind:disabled="data.page <= 1" x-on:click="seite = data.page - 1">← Zurück</x-admin.button>
                        <span class="text-sm text-[#756f64]" x-text="`Seite ${data.page} von ${data.pages}`"></span>
                        <x-admin.button small variant="secondary" x-bind:disabled="data.page >= data.pages" x-on:click="seite = data.page + 1">Weiter →</x-admin.button>
                    </div>
                </template>
            </div>
        </template>
    </section>

    <template x-if="detail">
        <x-admin.detail-modal titel="`${detail.firstName} ${detail.lastName}`" unterzeile="`Gast-ID ${detail.id} · angelegt am ${formatDate(detail.createdAt)}`" close="detail = null">
            <x-slot:aktionen><x-admin.button small variant="secondary" x-on:click="bearbeitenAusDetail()">Bearbeiten</x-admin.button></x-slot:aktionen>
            <template x-if="detail.duplicateOf">
                <div class="mb-5"><x-admin.alert kind="info" x-text="`Mögliche Dublette: gleiche E-Mail oder gleicher Name mit gleicher Telefonnummer wie Gast-ID ${detail.duplicateOf.join(', ')}. Zusammengeführt wird nichts automatisch.`" /></div>
            </template>
            <div class="grid gap-6 lg:grid-cols-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Stammdaten</p>
                    <dl class="mt-3 space-y-2 text-sm">
                        <template x-for="[label, value] in stammdaten(detail)" :key="label">
                            <div class="flex justify-between gap-6"><dt class="text-[#756f64]" x-text="label"></dt><dd class="break-all text-right font-semibold" x-text="value"></dd></div>
                        </template>
                    </dl>
                    <template x-if="detail.notes">
                        <div class="mt-5 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-4 text-sm">
                            <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Interne Notiz</p>
                            <p class="mt-1 whitespace-pre-wrap" x-text="detail.notes"></p>
                        </div>
                    </template>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Kennzahlen</p>
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <template x-for="[label, value] in kennzahlen(detail)" :key="label">
                            <div class="rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-4"><p class="text-xs text-[#756f64]" x-text="label"></p><p class="mt-1 text-lg font-bold" x-text="value"></p></div>
                        </template>
                    </div>
                    <p class="mt-3 text-xs text-[#756f64]">Der Umsatz zählt bestätigte, laufende und abgeschlossene Aufenthalte. Stornierungen und Nichtanreisen bleiben außen vor.</p>
                </div>
            </div>
            <div class="mt-8">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Aufenthalte</p>
                <template x-if="detail.stayList.length === 0"><p class="mt-3 text-sm text-[#756f64]">Für diesen Gast ist noch keine Buchung gespeichert.</p></template>
                <template x-if="detail.stayList.length > 0">
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[720px] text-left text-sm">
                            <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                                <tr><th class="px-3 py-2">Nummer</th><th class="px-3 py-2">Zeitraum</th><th class="px-3 py-2">Nächte</th><th class="px-3 py-2">Personen</th><th class="px-3 py-2">Zimmer</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Betrag</th></tr>
                            </thead>
                            <tbody class="divide-y divide-[#211f1b]/10">
                                <template x-for="a in detail.stayList" :key="a.bookingId">
                                    <tr>
                                        <td class="px-3 py-3 font-mono text-xs font-semibold" x-text="a.bookingNumber"></td>
                                        <td class="px-3 py-3" x-text="`${formatDate(a.checkIn)} – ${formatDate(a.checkOut)}`"></td>
                                        <td class="px-3 py-3" x-text="a.nights"></td>
                                        <td class="px-3 py-3" x-text="a.adults + a.children"></td>
                                        <td class="px-3 py-3"><template x-tn="a.roomTypeName ?? '–'"></template><template x-if="a.roomNumber"><span class="ml-1 text-xs text-[#315c45]" x-text="`→ Zi. ${a.roomNumber}`"></span></template><template x-if="a.bedTypeLabel"><div class="text-xs text-[#756f64]" x-text="a.bedTypeLabel"></div></template></td>
                                        <td class="px-3 py-3"><span :class="statusBadge(a.status)" x-text="STATUS_LABELS[a.status] ?? a.status"></span></td>
                                        <td class="px-3 py-3 text-right font-semibold" x-text="formatMoney(a.totalAmount)"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
                <a href="/admin/hotel/buchungen" class="mt-4 inline-block text-sm font-bold text-[#315c45] hover:underline">Zu den Buchungen →</a>
            </div>
        </x-admin.detail-modal>
    </template>
</div>
@endsection
