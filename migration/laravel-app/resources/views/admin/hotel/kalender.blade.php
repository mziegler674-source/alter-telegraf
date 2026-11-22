{{-- /admin/hotel/kalender - Port von app/admin/hotel/kalender/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')
@php($stickyKopf = 'sticky left-0 top-0 z-40 min-w-[200px] border-b-2 border-r-2 border-[#211f1b]/15 bg-[#e9e2d5] px-4 py-3 sm:min-w-[230px]')
@php($stickyZeile = 'sticky left-0 z-20 min-w-[200px] border-r-2 border-[#211f1b]/15 px-4 py-3 text-left align-top font-normal sm:min-w-[230px]')

@section('hotel')
<div x-data="calendarPage">
    <x-admin.page-intro eyebrow="Hotel" title="Kalender" description="Belegung je physischem Zimmer und je Kategorie. Grundlage sind dieselben Buchungen und Zimmersperren, mit denen auch die Online-Buchung rechnet." />

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <x-admin.card class="mt-8">
        <div class="flex flex-wrap items-end gap-4">
            <div class="flex gap-2">
                <x-admin.button small variant="secondary" x-on:click="zurueck()">← Zurück</x-admin.button>
                <x-admin.button small variant="secondary" x-on:click="from = heute">Heute</x-admin.button>
                <x-admin.button small variant="secondary" x-on:click="weiter()">Weiter →</x-admin.button>
            </div>
            <x-admin.field label="Ab Datum">
                <input class="{{ $ic }}" type="date" x-bind:value="from" x-on:input="from = $event.target.value">
            </x-admin.field>
            <x-admin.field label="Zeitraum">
                <select class="{{ $ic }}" x-effect="const v = String(days); $nextTick(() => { $el.value = v })" x-on:change="days = Number($event.target.value)">
                    <template x-for="e in ANSICHTEN" :key="e.value"><option :value="e.value" x-text="e.label"></option></template>
                </select>
            </x-admin.field>
            <x-admin.field label="Ansicht">
                <select class="{{ $ic }}" x-effect="const v = ansicht; $nextTick(() => { $el.value = v })" x-on:change="ansicht = $event.target.value">
                    <option value="ZIMMER">Physische Zimmer</option>
                    <option value="KATEGORIE">Zimmerkategorien</option>
                </select>
            </x-admin.field>
            <x-admin.field label="Kategorie">
                <select class="{{ $ic }}" x-effect="const v = filterTyp; data; $nextTick(() => { $el.value = v })" x-on:change="filterTyp = $event.target.value">
                    <option value="">Alle</option>
                    <template x-for="t in data?.roomTypes ?? []" :key="t.id"><option :value="t.id" x-text="t.name"></option></template>
                </select>
            </x-admin.field>
            <x-admin.field label="Zimmerstatus">
                <select class="{{ $ic }}" x-effect="const v = filterStatus; $nextTick(() => { $el.value = v })" x-on:change="filterStatus = $event.target.value">
                    <option value="">Alle</option>
                    <template x-for="[code, label] in Object.entries(ROOM_STATUS_LABELS)" :key="code"><option :value="code" x-text="label"></option></template>
                </select>
            </x-admin.field>
            <x-admin.field label="Suche" hint="Zimmernummer oder Buchungsnummer.">
                <input class="{{ $ic }}" x-bind:value="suche" placeholder="z. B. 21 oder AT-2026-…" x-on:input="suche = $event.target.value">
            </x-admin.field>
        </div>

        <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-[#211f1b]/10 pt-5 text-xs">
            <span class="font-bold uppercase tracking-wider text-[#756f64]">Legende</span>
            <template x-for="[status, stil] in Object.entries(ZELLE)" :key="status">
                <span class="flex items-center gap-2"><span class="inline-flex h-6 w-6 items-center justify-center rounded" :class="stil.klasse" x-text="stil.zeichen"></span><template x-tn="DAY_STATUS_LABELS[status]"></template></span>
            </template>
        </div>
    </x-admin.card>

    <template x-if="loading">
        <div class="mt-8"><x-admin.empty-state title="Wird geladen..." /></div>
    </template>

    <template x-if="!loading && ansicht === 'ZIMMER'">
        <section class="mt-8">
            <template x-if="zimmer.length === 0"><x-admin.empty-state title="Keine Zimmer zu diesen Filtern" /></template>
            <template x-if="zimmer.length > 0">
                <div class="overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                    <div class="max-h-[70vh] overflow-auto">
                        <table class="w-full border-collapse text-left text-sm">
                            <thead class="text-xs text-[#756f64]">
                                <tr>
                                    <th class="{{ $stickyKopf }} text-left">Zimmer</th>
                                    <template x-for="k in kopfzeile" :key="k.tag">
                                        <th :title="k.titel" :class="k.klasse"><div class="uppercase tracking-wide" x-text="k.wochentag"></div><div class="text-base font-bold leading-tight text-[#211f1b]" x-text="k.zahl"></div><div class="text-[10px] leading-tight" x-text="k.monat"></div></th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(raum, zeilenIndex) in zimmer" :key="raum.id">
                                    <tr class="border-b border-[#211f1b]/10" :class="zeilenFarbe(zeilenIndex)">
                                        <th class="{{ $stickyZeile }}" :class="zeilenFarbe(zeilenIndex)">
                                            <div class="flex items-center gap-2">
                                                <span class="text-base font-bold" x-text="`Zimmer ${raum.number}`"></span>
                                                <template x-if="raum.status !== 'CLEAN'"><span :class="badgeClass(raum.status === 'OUT_OF_SERVICE' ? 'red' : 'amber')" x-text="ROOM_STATUS_LABELS[raum.status] ?? raum.status"></span></template>
                                            </div>
                                            <div class="text-xs text-[#756f64]" x-text="`${raum.roomTypeName} · ${raum.bedTypeLabel} · max. ${raum.maxOccupancy}`"></div>
                                            <button type="button" class="mt-1 text-xs font-bold text-[#315c45] hover:underline" x-on:click="sperreOeffnen(raum)">Sperren</button>
                                        </th>
                                        <template x-for="zelle in zellen(raum)" :key="zelle.tag">
                                            <td :class="zelle.tdKlasse">
                                                <button type="button" :title="zelle.titel" :aria-label="zelle.titel" :class="zelle.knopfKlasse" x-on:click="zelleKlick(raum, zelle)">
                                                    <template x-if="zelle.anreiseName !== null"><span class="block truncate" x-text="zelle.anreiseName"></span></template>
                                                    <template x-if="zelle.anreiseName === null"><span aria-hidden="true" x-text="zelle.zeichen"></span></template>
                                                </button>
                                            </td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <template x-if="offen.length > 0">
                <x-admin.card class="mt-6">
                    <h2 class="font-serif text-xl">Noch ohne Zimmerzuweisung</h2>
                    <p class="mt-2 text-sm text-[#756f64]">Diese Buchungen belegen ihre Kategorie, haben aber noch kein konkretes Zimmer. Sie erscheinen bewusst nicht in einer Zimmerzeile.</p>
                    <div class="mt-4 space-y-2">
                        <template x-for="e in offen" :key="e.bookingRoomId">
                            <button type="button" x-on:click="auswahl = e" class="flex w-full flex-wrap items-center justify-between gap-3 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] px-4 py-3 text-left text-sm hover:border-[#b08a4a]">
                                <span class="font-mono text-xs font-bold" x-text="e.bookingNumber"></span>
                                <span x-text="e.guestName"></span>
                                <span x-text="`${formatDate(e.checkIn)} – ${formatDate(e.checkOut)}`"></span>
                                <span class="text-[#756f64]" x-text="typ(e.roomTypeId)?.name"></span>
                                <x-admin.badge tone="amber">Zimmer offen</x-admin.badge>
                            </button>
                        </template>
                    </div>
                </x-admin.card>
            </template>
        </section>
    </template>

    <template x-if="!loading && ansicht !== 'ZIMMER'">
        <section class="mt-8">
            <div class="overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                <div class="max-h-[70vh] overflow-auto">
                    <table class="w-full border-collapse text-left text-sm">
                        <thead class="text-xs text-[#756f64]">
                            <tr>
                                <th class="{{ $stickyKopf }}">Kategorie</th>
                                <template x-for="k in kopfzeile" :key="k.tag">
                                    <th :title="k.titel" :class="k.klasse"><div class="uppercase tracking-wide" x-text="k.wochentag"></div><div class="text-base font-bold leading-tight text-[#211f1b]" x-text="k.zahl"></div><div class="text-[10px] leading-tight" x-text="k.monat"></div></th>
                                </template>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(zeile, zeilenIndex) in kategorien" :key="zeile.roomTypeId">
                                <tr class="border-b border-[#211f1b]/10" :class="zeilenFarbe(zeilenIndex)">
                                    <th class="{{ $stickyZeile }}" :class="zeilenFarbe(zeilenIndex)">
                                        <div class="text-base font-bold" x-text="typ(zeile.roomTypeId)?.name ?? '–'"></div>
                                        <div class="text-xs text-[#756f64]" x-text="`${zeile.rooms} Zimmer · max. ${typ(zeile.roomTypeId)?.maxOccupancy ?? ''} Personen`"></div>
                                    </th>
                                    <template x-for="tag in zeile.days" :key="tag.date">
                                        <td class="border-l border-[#211f1b]/10 p-0 text-center" :class="spaltenBreite">
                                            <div :title="kategorieZelle(tag).titel" :class="kategorieZelle(tag).klasse"><span x-text="kategorieZelle(tag).free"></span><span class="text-[10px] font-normal opacity-80" x-text="kategorieZelle(tag).wort"></span></div>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
            <p class="mt-3 text-xs text-[#756f64]">Die Zahl nennt die freien Zimmer der Kategorie an diesem Tag. Gesperrte Zimmer und Buchungen ohne Zuweisung sind bereits abgezogen. Ob eine Kategorie für eine bestimmte Personenzahl noch buchbar ist, entscheidet zusätzlich die Bettenlage des einzelnen Zimmers – das prüft die Buchungsstrecke.</p>
        </section>
    </template>

    <template x-if="sperre">
        <x-admin.card class="mt-8">
            <div class="flex items-center justify-between gap-4">
                <h2 class="font-serif text-2xl" x-text="`Zimmer ${sperre.roomNumber} sperren`"></h2>
                <x-admin.button variant="ghost" small x-on:click="sperre = null">Abbrechen</x-admin.button>
            </div>
            <p class="mt-2 text-sm text-[#756f64]">Eine Sperre wirkt wie eine Belegung: Das Zimmer steht der Online-Buchung in diesem Zeitraum nicht zur Verfügung. Der Endtag ist der Abreisetag – an ihm ist das Zimmer wieder frei.</p>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-admin.field label="Von" required><input class="{{ $ic }}" type="date" x-bind:value="sperre.startDate" x-on:input="sperre.startDate = $event.target.value"></x-admin.field>
                <x-admin.field label="Bis" required hint="Exklusiv, wie ein Abreisetag."><input class="{{ $ic }}" type="date" x-bind:value="sperre.endDate" x-on:input="sperre.endDate = $event.target.value"></x-admin.field>
                <x-admin.field label="Grund" required>
                    <select class="{{ $ic }}" x-effect="const v = sperre?.reason; data; $nextTick(() => { $el.value = v })" x-on:change="sperre.reason = $event.target.value">
                        <template x-for="g in data?.blockReasons ?? []" :key="g.code"><option :value="g.code" x-text="g.label"></option></template>
                    </select>
                </x-admin.field>
                <x-admin.field label="Notiz"><input class="{{ $ic }}" x-bind:value="sperre.note" x-on:input="sperre.note = $event.target.value"></x-admin.field>
            </div>
            <div class="mt-6"><x-admin.button x-on:click="sperreSpeichern()" x-bind:disabled="busy">Sperre eintragen</x-admin.button></div>
        </x-admin.card>
    </template>

    <template x-if="auswahl">
        <x-admin.card class="mt-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="font-serif text-2xl" x-text="`Buchung ${auswahl.bookingNumber ?? ''}`"></h2>
                    <p class="mt-1 text-sm text-[#756f64]" x-text="auswahl.guestName"></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span :class="badgeClass('neutral')" x-text="STATUS_LABELS[auswahl.status ?? ''] ?? auswahl.status ?? '–'"></span>
                    <x-admin.button variant="ghost" small x-on:click="auswahl = null">Schließen</x-admin.button>
                </div>
            </div>
            <dl class="mt-6 grid gap-3 sm:grid-cols-2">
                <template x-for="[label, value] in auswahlZeilen(auswahl)" :key="label">
                    <div class="flex justify-between gap-6 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] px-4 py-3 text-sm"><dt class="text-[#756f64]" x-text="label"></dt><dd class="text-right font-semibold" x-text="value"></dd></div>
                </template>
            </dl>
            <p class="mt-4 text-xs text-[#756f64]">Zimmerzuweisung, Bestätigung und Storno erfolgen im Buchungsdetail. Zahlungsdaten werden hier nicht angezeigt.</p>
            <a href="/admin/hotel/buchungen" class="mt-4 inline-block text-sm font-bold text-[#315c45] hover:underline">Zum Buchungsdetail →</a>
        </x-admin.card>
    </template>
</div>
@endsection
