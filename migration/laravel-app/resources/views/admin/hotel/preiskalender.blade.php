{{-- /admin/hotel/preiskalender - Port von app/admin/hotel/preiskalender/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')

@section('hotel')
<div x-data="rateCalendarPage">
    <x-admin.page-intro eyebrow="Hotel" title="Preiskalender" description="Preise je Übernachtungsdatum. Ein Tagespreis gilt genau für seine Nacht und hat Vorrang vor dem Grundpreis. Preise sagen nichts über die Verfügbarkeit – belegte und gesperrte Tage sind nur gekennzeichnet." />

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <x-admin.card class="mt-8">
        <div class="flex flex-wrap items-end gap-4">
            <div class="flex gap-2">
                <x-admin.button small variant="secondary" x-on:click="from = plusTage(from, -days)">← Zurück</x-admin.button>
                <x-admin.button small variant="secondary" x-on:click="from = data?.today ?? from">Heute</x-admin.button>
                <x-admin.button small variant="secondary" x-on:click="from = plusTage(from, days)">Weiter →</x-admin.button>
            </div>
            <x-admin.field label="Ab Datum">
                <input class="{{ $ic }}" type="date" x-bind:value="from" x-on:input="from = $event.target.value">
            </x-admin.field>
            <x-admin.field label="Ansicht">
                <select class="{{ $ic }}" x-effect="const v = String(days); $nextTick(() => { $el.value = v })" x-on:change="days = Number($event.target.value)">
                    <template x-for="e in ANSICHTEN" :key="e.value"><option :value="e.value" x-text="e.label"></option></template>
                </select>
            </x-admin.field>
            <x-admin.field label="Zimmerart">
                <select class="{{ $ic }}" x-effect="const v = String(roomTypeId ?? ''); data; $nextTick(() => { $el.value = v })" x-on:change="roomTypeId = Number($event.target.value)">
                    <template x-for="e in (data?.rows ?? [])" :key="e.roomTypeId"><option :value="e.roomTypeId" x-text="`${e.name}${e.active ? '' : ' (inaktiv)'}`"></option></template>
                </select>
            </x-admin.field>
            <x-admin.field label="Belegung" hint="Preise werden je Personenzahl gepflegt.">
                <select class="{{ $ic }}" x-effect="const v = String(occupancyGewaehlt ?? ''); $nextTick(() => { $el.value = v })" x-on:change="occupancy = Number($event.target.value)">
                    <template x-for="e in (zeile?.occupancies ?? [])" :key="e.occupancy"><option :value="e.occupancy" x-text="`${e.occupancy} ${e.occupancy === 1 ? 'Person' : 'Personen'}`"></option></template>
                </select>
            </x-admin.field>
        </div>

        <div class="mt-5 flex flex-wrap items-center gap-4 border-t border-[#211f1b]/10 pt-5 text-xs">
            <span class="font-bold uppercase tracking-wider text-[#756f64]">Legende</span>
            <span class="flex items-center gap-2"><span class="inline-flex h-6 w-6 items-center justify-center rounded border border-[#211f1b]/15 bg-white">=</span>Grundpreis</span>
            <span class="flex items-center gap-2"><span class="inline-flex h-6 w-6 items-center justify-center rounded border-2 border-[#b08a4a] bg-[#f4ead5] font-bold text-[#8a682d]">✎</span>Individueller Tagespreis</span>
            <span class="flex items-center gap-2"><span class="inline-flex h-6 w-6 items-center justify-center rounded border border-red-300 bg-red-50 text-red-700">✕</span>Ausgebucht oder gesperrt</span>
            <template x-if="data"><span class="text-[#756f64]" x-text="legendText"></span></template>
        </div>
    </x-admin.card>

    <section class="mt-8">
        <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
        <template x-if="!loading && (!zeile || !belegung)">
            <x-admin.empty-state title="Keine Preise hinterlegt">Für diese Zimmerart ist noch kein Grundpreis gespeichert. Grundpreise werden unter „Preise“ gepflegt.</x-admin.empty-state>
        </template>
        <template x-if="!loading && zeile && belegung">
            <div class="rounded-2xl border border-[#211f1b]/10 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h2 class="font-serif text-2xl"><template x-tn="zeile.name"></template><span class="ml-2 text-base font-normal text-[#756f64]" x-text="`${belegung.occupancy} ${belegung.occupancy === 1 ? 'Person' : 'Personen'}`"></span></h2>
                    <p class="text-sm text-[#756f64]" x-text="`${formatDateLong(data.range.from)} bis ${formatDateLong(data.range.to)}`"></p>
                </div>
                <div class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
                    <template x-for="tag in belegung.days" :key="tag.date">
                        <button type="button" x-on:click="tagBearbeiten(tag)" :aria-label="tagLabel(tag)"
                            class="rounded-xl border p-3 text-left transition hover:border-[#b08a4a] focus:border-[#b08a4a] focus:outline-none focus:ring-2 focus:ring-[#b08a4a]/40" :class="tagClass(tag)">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-xs font-semibold text-[#756f64]" x-text="formatDay(tag.date)"></span>
                                <span class="text-xs" aria-hidden="true" x-text="tag.source === 'DATE' ? '✎' : '='"></span>
                            </div>
                            <div class="mt-1 text-base font-bold leading-tight" x-text="tag.price ? formatMoney(tag.price) : '–'"></div>
                            <div class="mt-1 text-[11px] leading-tight text-[#756f64]" x-text="tag.source ? PRICE_SOURCE_LABELS[tag.source] : 'kein Preis'"></div>
                            <template x-if="verfuegbar(tag.date)">
                                <div class="mt-1 text-[11px] leading-tight" :class="verfuegbar(tag.date).soldOut ? 'font-semibold text-red-700' : 'text-[#315c45]'"
                                    x-text="verfuegbar(tag.date).soldOut ? '✕ ausgebucht' : `${verfuegbar(tag.date).free} von ${verfuegbar(tag.date).totalRooms} frei`"></div>
                            </template>
                        </button>
                    </template>
                </div>
                <p class="mt-4 text-xs text-[#756f64]">Auf einen Tag klicken, um nur diesen Tag zu ändern. Für Zeiträume und Wochentage die Maske darunter verwenden.</p>
            </div>
        </template>
    </section>

    <x-admin.card class="mt-8">
        <h2 class="font-serif text-2xl">Preise ändern</h2>
        <p class="mt-2 max-w-2xl text-sm text-[#756f64]">Es wird nur geändert, was in der Vorschau steht: ausschließlich Tage im gewählten Zeitraum und nur die gewählten Wochentage.</p>

        <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <x-admin.field label="Art der Änderung" required>
                <select class="{{ $ic }}" x-effect="const v = form?.mode ?? 'SET'; $nextTick(() => { $el.value = v })" x-on:change="formSetzen({ mode: $event.target.value })">
                    @foreach (['SET' => 'Festen Preis setzen', 'PERCENT' => 'Prozentual ändern', 'DELTA' => 'Festen Betrag ändern', 'RESET' => 'Grundpreis wiederherstellen'] as $mode => $label)
                        <option value="{{ $mode }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-admin.field>
            <template x-if="form?.mode !== 'RESET'">
                <label class="block">
                    <span class="text-sm font-bold"><template x-tn="valueLabel"></template><span class="text-[#b08a4a]"> *</span></span>
                    <input class="{{ $ic }}" inputmode="decimal" x-bind:value="form?.value ?? ''" x-on:input="formSetzen({ value: $event.target.value })">
                    <span class="mt-1 block text-xs text-[#756f64]" x-text="MODE_HINTS[form?.mode ?? 'SET']"></span>
                </label>
            </template>
            <x-admin.field label="Von" required>
                <input class="{{ $ic }}" type="date" x-bind:value="form?.from ?? data?.range.from ?? ''" x-on:input="formSetzen({ from: $event.target.value })">
            </x-admin.field>
            <x-admin.field label="Bis" required hint="Einschließlich dieses Tages.">
                <input class="{{ $ic }}" type="date" x-bind:value="form?.to ?? data?.range.to ?? ''" x-on:input="formSetzen({ to: $event.target.value })">
            </x-admin.field>
        </div>

        <template x-if="form?.mode === 'RESET'">
            <div class="mt-4"><x-admin.alert kind="info">Entfernt den individuellen Tagespreis. Danach gilt wieder der Grundpreis.</x-admin.alert></div>
        </template>

        <div class="mt-5">
            <p class="text-sm font-bold">Wochentage</p>
            <p class="mt-1 text-xs text-[#756f64]">Keine Auswahl bedeutet: alle Tage des Zeitraums.</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <template x-for="tag in WEEKDAYS" :key="tag.value">
                    <button type="button" :aria-pressed="(form?.weekdays ?? []).includes(tag.value) ? 'true' : 'false'" x-on:click="toggleWeekday(tag.value)"
                        class="rounded-full border px-4 py-2 text-sm font-bold transition focus:outline-none focus:ring-2 focus:ring-[#b08a4a]/40"
                        :class="(form?.weekdays ?? []).includes(tag.value) ? 'border-[#211f1b] bg-[#211f1b] text-white' : 'border-[#211f1b]/15 bg-white text-[#211f1b] hover:border-[#b08a4a]'"
                        x-text="tag.short"></button>
                </template>
            </div>
        </div>

        <div class="mt-6 flex flex-wrap gap-3">
            <x-admin.button x-bind:disabled="busy || !form || roomTypeId === null || occupancyGewaehlt === null" x-on:click="form && vorschau(form)">Vorschau berechnen</x-admin.button>
            <template x-if="form"><x-admin.button variant="ghost" small x-on:click="form = null; preview = null">Zurücksetzen</x-admin.button></template>
        </div>

        <template x-if="preview">
            <div class="mt-8 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-5">
                <h3 class="font-serif text-xl">Vorschau</h3>
                <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <template x-for="[label, wert] in previewStats" :key="label">
                        <div class="rounded-xl border border-[#211f1b]/10 bg-white p-4">
                            <p class="text-xs text-[#756f64]" x-text="label"></p>
                            <p class="mt-1 text-lg font-bold" x-text="wert"></p>
                        </div>
                    </template>
                </dl>

                <template x-if="preview.summary.problems.length > 0">
                    <div class="mt-4 space-y-2">
                        <template x-for="problem in preview.summary.problems" :key="problem"><x-admin.alert kind="error" x-text="problem" /></template>
                    </div>
                </template>

                <template x-if="preview.summary.changedDays === 0">
                    <div class="mt-4"><x-admin.alert kind="info">Diese Änderung würde nichts bewirken – die Preise sind bereits so hinterlegt.</x-admin.alert></div>
                </template>
                <template x-if="preview.summary.changedDays !== 0">
                    <div class="mt-4 max-h-72 overflow-auto rounded-xl border border-[#211f1b]/10 bg-white">
                        <table class="w-full text-left text-sm">
                            <thead class="sticky top-0 bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                                <tr><th class="px-4 py-3">Tag</th><th class="px-4 py-3">Bisher</th><th class="px-4 py-3">Neu</th><th class="px-4 py-3">Hinweis</th></tr>
                            </thead>
                            <tbody class="divide-y divide-[#211f1b]/10">
                                <template x-for="row in preview.plan" :key="row.date">
                                    <tr :class="row.changes ? '' : 'text-[#756f64]'">
                                        <td class="px-4 py-2" x-text="formatDateLong(row.date)"></td>
                                        <td class="px-4 py-2"><template x-tn="row.before ? formatMoney(row.before) : '–'"></template><template x-if="row.beforeSource"><span class="ml-2 text-xs text-[#756f64]" x-text="PRICE_SOURCE_LABELS[row.beforeSource]"></span></template></td>
                                        <td class="px-4 py-2 font-semibold"><template x-tn="row.effective ? formatMoney(row.effective) : '–'"></template><template x-if="row.after === null && row.changes"><span class="ml-2 text-xs text-[#756f64]">Grundpreis</span></template></td>
                                        <td class="px-4 py-2 text-xs">
                                            <template x-if="row.problem"><span class="text-red-700" x-text="row.problem"></span></template>
                                            <template x-if="!row.problem && row.changes"><span class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold bg-[#f4ead5] text-[#8a682d]">wird geändert</span></template>
                                            <template x-tn="!row.problem && !row.changes ? 'unverändert' : ''"></template>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>

                <div class="mt-5 flex flex-wrap gap-3">
                    <x-admin.button x-bind:disabled="busy || preview.summary.changedDays === 0" x-on:click="speichern()" x-text="`${preview.summary.changedDays} ${preview.summary.changedDays === 1 ? 'Tag' : 'Tage'} speichern`"></x-admin.button>
                    <x-admin.button variant="ghost" small x-on:click="preview = null">Abbrechen</x-admin.button>
                </div>
            </div>
        </template>
    </x-admin.card>
</div>
@endsection
