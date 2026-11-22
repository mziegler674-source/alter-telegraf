{{-- /admin/hotel/kanaele - Port von app/admin/hotel/kanaele/page.tsx.
     H1 (22.11.2026): Konfigurationsort ".env" statt ".env.local" (Laravel); im Browservergleich normalisiert. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')
@php($t = fn (string $model) => '<input class="'.$ic.'" x-bind:value="form.'.$model.'" x-on:input="form.'.$model.' = $event.target.value">')

@section('hotel')
<div x-data="channelsPage">
    <x-admin.page-intro eyebrow="Hotel" title="Kanäle" description="Verbindung zu Vertriebsportalen. Eine Buchung ist gespeichert, sobald sie hier erscheint – ob ein Portal davon weiß, steht getrennt daneben." />

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="loading">
        <div class="mt-8"><x-admin.empty-state title="Wird geladen..." /></div>
    </template>

            <template x-if="!loading && status && zustand"><x-admin.card class="mt-8">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-3">
                            <span :class="punktKlasse"></span>
                            <h2 class="font-serif text-2xl" x-text="zustand.titel"></h2>
                        </div>
                        <p class="mt-2 max-w-2xl text-sm text-[#756f64]" x-text="zustand.text"></p>
                        <dl class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <template x-for="[label, wert] in kennzahlen" :key="label">
                                <div class="rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-4"><p class="text-xs text-[#756f64]" x-text="label"></p><p class="mt-1 text-lg font-bold" x-text="wert"></p></div>
                            </template>
                        </dl>
                    </div>
                    <div class="flex flex-col gap-2">
                        <x-admin.button x-bind:disabled="busy || status.state === 'NOT_CONFIGURED'" x-on:click="aktion({ action: 'runJobs' }, 'Aufträge abgearbeitet.')">Aufträge jetzt abarbeiten</x-admin.button>
                        <x-admin.button variant="secondary" x-bind:disabled="busy || status.state === 'NOT_CONFIGURED'" x-on:click="aktion({ action: 'pullBookings' }, 'Reservierungen abgerufen.')">Reservierungen abrufen</x-admin.button>
                    </div>
                </div>

                <template x-if="status.state === 'NOT_CONFIGURED'">
                    <div class="mt-6"><x-admin.alert kind="info"><span class="font-bold">So läuft der Betrieb derzeit:</span> Dieses PMS führt den Bestand, das Portal wird im Extranet von Hand nachgezogen. Jede Änderung erzeugt unten eine Aufgabe. Das ist ausdrücklich <span class="font-bold">keine</span> Synchronisierung – es wird nichts übertragen.</x-admin.alert></div>
                </template>
                <template x-if="status.missing.length > 0">
                    <div class="mt-6"><x-admin.alert kind="info"><template x-tn="`Fehlende Konfiguration: ${status.missing.join(', ')}. Die Werte gehören in`"></template><span class="font-mono"> .env</span>, niemals in den Quellcode. Welcher Anbieter dafür in Frage kommt, steht in <span class="font-mono">docs/booking-com-integration.md</span>.</x-admin.alert></div>
                </template>
            </x-admin.card></template>

            <template x-if="!loading && status && zustand"><x-admin.card class="mt-8">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="font-serif text-2xl">Abgleich mit dem Portal<template x-if="aufgaben.length > 0"><span class="ml-3 align-middle"><span :class="badgeClass('amber')" x-text="`${aufgaben.length} offen`"></span></span></template></h2>
                        <p class="mt-2 max-w-2xl text-sm text-[#756f64]">Diese Zahlen gehören in das Extranet des Portals: freie Zimmer je Kategorie und Tag, berechnet aus denselben Buchungen wie der Belegungskalender. Nach dem Eintragen haken Sie die Aufgabe ab – das Abhaken übermittelt nichts, es hält nur fest, dass Sie es erledigt haben.</p>
                    </div>
                </div>
                <template x-if="aufgaben.length === 0">
                    <div class="mt-6"><x-admin.empty-state title="Nichts offen">Es liegt keine Änderung vor, die im Portal nachgezogen werden müsste.</x-admin.empty-state></div>
                </template>
                <template x-if="aufgaben.length > 0">
                    <div class="mt-6 space-y-4">
                        <template x-for="aufgabe in aufgaben" :key="aufgabe.id">
                            <div class="rounded-xl border p-5" :class="aufgabe.needsClosing ? 'border-red-200 bg-red-50' : 'border-[#211f1b]/10 bg-[#f5f1e8]'">
                                <div class="flex flex-wrap items-start justify-between gap-4">
                                    <div>
                                        <p class="font-semibold"><template x-tn="aufgabe.roomTypeName"></template><span class="ml-2 font-normal text-[#756f64]" x-text="`${formatDate(aufgabe.dateFrom)} bis ${formatDate(aufgabe.dateTo)}`"></span></p>
                                        <p class="mt-1 text-xs text-[#756f64]" x-text="`${aufgabe.totalRooms} Zimmer in dieser Kategorie${aufgabe.bookingNumber ? ` · Auslöser: ${aufgabe.bookingNumber}` : ''}`"></p>
                                        <template x-if="aufgabe.needsClosing"><p class="mt-2 text-sm font-semibold text-red-700">Mindestens ein Tag ist ausgebucht – im Portal auf 0 setzen bzw. schließen.</p></template>
                                    </div>
                                    <x-admin.button small variant="secondary" x-bind:disabled="busy" x-on:click="aktion({ action: 'completeManualTask', jobId: aufgabe.id }, 'Aufgabe abgehakt.')">Im Portal erledigt</x-admin.button>
                                </div>
                                <div class="mt-4 flex flex-wrap gap-2">
                                    <template x-for="tag in aufgabe.days" :key="tag.date">
                                        <span :title="`${formatDate(tag.date)}: ${tag.free} frei`" :class="tagKlasse(tag)"><span class="text-[10px] uppercase tracking-wide text-[#756f64]" x-text="`${tag.date.slice(8, 10)}.${tag.date.slice(5, 7)}.`"></span><span class="text-base font-bold leading-tight" x-text="tag.free"></span></span>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </x-admin.card></template>

            <template x-if="!loading && status && zustand"><x-admin.card class="mt-8">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h2 class="font-serif text-2xl">Zuordnungen</h2>
                        <p class="mt-2 max-w-2xl text-sm text-[#756f64]">Welche externe Zimmerart entspricht welcher eigenen? Die Kennungen kommen aus dem Portal und müssen ausdrücklich bestätigt werden. Ohne Bestätigung wird nichts übertragen und keine Reservierung übernommen – geraten wird nie.</p>
                    </div>
                    <x-admin.button x-on:click="neueZuordnung()">Zuordnung anlegen</x-admin.button>
                </div>

                <template x-if="form">
                    <div class="mt-6 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-5">
                        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                            <x-admin.field label="Anbieter" required hint="Kennung wie in CHANNEL_PROVIDER.">{!! $t('provider') !!}</x-admin.field>
                            <x-admin.field label="Eigene Zimmerart" required>
                                <select class="{{ $ic }}" x-effect="const v = form?.roomTypeId; data; $nextTick(() => { $el.value = v })" x-on:change="form.roomTypeId = $event.target.value">
                                    <option value="">Bitte wählen</option>
                                    <template x-for="typ in data?.roomTypes ?? []" :key="typ.id"><option :value="typ.id" x-text="typ.name"></option></template>
                                </select>
                            </x-admin.field>
                            <x-admin.field label="Eigener Rate Plan" hint="Optional.">
                                <select class="{{ $ic }}" x-effect="const v = form?.ratePlanId; data; $nextTick(() => { $el.value = v })" x-on:change="form.ratePlanId = $event.target.value">
                                    <option value="">Keiner</option>
                                    <template x-for="plan in data?.ratePlans ?? []" :key="plan.id"><option :value="plan.id" x-text="plan.name"></option></template>
                                </select>
                            </x-admin.field>
                            <x-admin.field label="Externe Unterkunft-ID" required>{!! $t('externalPropertyId') !!}</x-admin.field>
                            <x-admin.field label="Externe Zimmerart-ID" required>{!! $t('externalRoomTypeId') !!}</x-admin.field>
                            <x-admin.field label="Externe Tarifplan-ID" hint="Optional.">{!! $t('externalRatePlanId') !!}</x-admin.field>
                            <x-admin.field label="Status" required hint="Erst „Bestätigt“ schaltet frei.">
                                <select class="{{ $ic }}" x-effect="const v = form?.syncStatus; $nextTick(() => { $el.value = v })" x-on:change="form.syncStatus = $event.target.value">
                                    <option value="UNVERIFIED">Nicht bestätigt</option>
                                    <option value="CONFIRMED">Bestätigt</option>
                                    <option value="DISABLED">Abgeschaltet</option>
                                </select>
                            </x-admin.field>
                            <x-admin.field label="Notiz" class="sm:col-span-2">{!! $t('note') !!}</x-admin.field>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-3">
                            <x-admin.button x-bind:disabled="busy" x-on:click="speichern()">Speichern</x-admin.button>
                            <x-admin.button variant="ghost" small x-on:click="form = null">Abbrechen</x-admin.button>
                        </div>
                    </div>
                </template>

                <template x-if="(data?.mappings ?? []).length === 0">
                    <div class="mt-6"><x-admin.empty-state title="Keine Zuordnungen">Solange keine Zuordnung bestätigt ist, bleibt die Synchronisierung abgeschaltet.</x-admin.empty-state></div>
                </template>
                <template x-if="(data?.mappings ?? []).length > 0">
                    <div class="mt-6 overflow-x-auto">
                        <table class="w-full min-w-[820px] text-left text-sm">
                            <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                                <tr><th class="px-4 py-3">Anbieter</th><th class="px-4 py-3">Eigene Zimmerart</th><th class="px-4 py-3">Externe Kennungen</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
                            </thead>
                            <tbody class="divide-y divide-[#211f1b]/10">
                                <template x-for="m in data.mappings" :key="m.id">
                                    <tr>
                                        <td class="px-4 py-4 font-mono text-xs" x-text="m.provider"></td>
                                        <td class="px-4 py-4"><div class="font-semibold" x-text="m.roomTypeName"></div><template x-if="m.ratePlanName"><div class="text-xs text-[#756f64]" x-text="m.ratePlanName"></div></template></td>
                                        <td class="px-4 py-4 font-mono text-xs">
                                            <div x-text="`Unterkunft: ${m.externalPropertyId}`"></div>
                                            <div x-text="`Zimmerart: ${m.externalRoomTypeId}`"></div>
                                            <template x-if="m.externalRatePlanId"><div x-text="`Tarif: ${m.externalRatePlanId}`"></div></template>
                                        </td>
                                        <td class="px-4 py-4"><span :class="mappingBadge(m.syncStatus)" x-text="mappingLabel(m.syncStatus)"></span><template x-if="m.note"><div class="mt-1 text-xs text-[#756f64]" x-text="m.note"></div></template></td>
                                        <td class="px-4 py-4 text-right">
                                            <div class="flex flex-wrap justify-end gap-2">
                                                <x-admin.button small variant="secondary" x-on:click="bearbeiten(m)">Bearbeiten</x-admin.button>
                                                <x-admin.button small variant="danger" x-bind:disabled="busy" x-on:click="entfernen(m)">Entfernen</x-admin.button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </x-admin.card></template>

            <template x-if="!loading && status && zustand"><x-admin.card class="mt-8">
                <h2 class="font-serif text-2xl">Aufträge</h2>
                <p class="mt-2 max-w-2xl text-sm text-[#756f64]">Jede Übertragung und jede eingegangene Nachricht steht hier. Nur „Synchronisiert“ bedeutet, dass der Kanal die Änderung bestätigt hat.</p>
                <template x-if="(data?.jobs ?? []).length === 0">
                    <div class="mt-6"><x-admin.empty-state title="Keine Aufträge" /></div>
                </template>
                <template x-if="(data?.jobs ?? []).length > 0">
                    <div class="mt-6 overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                                <tr><th class="px-4 py-3">Nr.</th><th class="px-4 py-3">Richtung</th><th class="px-4 py-3">Vorgang</th><th class="px-4 py-3">Bezug</th><th class="px-4 py-3">Versuche</th><th class="px-4 py-3">Status</th><th class="px-4 py-3"></th></tr>
                            </thead>
                            <tbody class="divide-y divide-[#211f1b]/10">
                                <template x-for="job in data.jobs" :key="job.id">
                                    <tr>
                                        <td class="px-4 py-4 font-mono text-xs text-[#756f64]" x-text="job.id"></td>
                                        <td class="px-4 py-4 text-xs" x-text="job.direction === 'INBOUND' ? '← herein' : '→ hinaus'"></td>
                                        <td class="px-4 py-4"><div class="font-mono text-xs" x-text="job.operation"></div><template x-if="job.dateFrom && job.dateTo"><div class="text-xs text-[#756f64]" x-text="`${formatDate(job.dateFrom)} – ${formatDate(job.dateTo)}`"></div></template></td>
                                        <td class="px-4 py-4 text-xs"><template x-if="job.bookingNumber"><div class="font-mono font-semibold" x-text="job.bookingNumber"></div></template><template x-if="job.externalRef"><div class="break-all text-[#756f64]" x-text="job.externalRef"></div></template></td>
                                        <td class="px-4 py-4 text-xs"><template x-tn="`${job.attempts} / ${job.maxAttempts}`"></template><template x-if="job.nextAttemptAt && job.status === 'PENDING'"><div class="text-[#756f64]" x-text="`nächster: ${formatDateTime(job.nextAttemptAt)}`"></div></template></td>
                                        <td class="px-4 py-4"><span :class="jobBadge(job.status)" x-text="job.statusLabel"></span><template x-if="job.lastError"><div class="mt-1 max-w-xs text-xs text-red-700" x-text="job.lastError"></div></template></td>
                                        <td class="px-4 py-4 text-right"><template x-if="kannErneut(job)"><x-admin.button small variant="secondary" x-bind:disabled="busy" x-on:click="aktion({ action: 'retryJob', jobId: job.id }, `Auftrag ${job.id} erneut versucht.`)">Erneut versuchen</x-admin.button></template></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </template>
            </x-admin.card></template>

            <template x-if="!loading && status && zustand"><x-admin.card class="mt-8">
                <h2 class="font-serif text-2xl">Buchungen außerhalb der Website</h2>
                <p class="mt-2 max-w-2xl text-sm text-[#756f64]">Externe Reservierungen mit Portalreferenz und selbst erfasste Buchungen aus Telefon oder E-Mail. Erfasst werden sie unter „Buchungen“.</p>
                <template x-for="gruppe in gruppen" :key="gruppe.titel">
                    <div class="mt-6">
                        <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]" x-text="`${gruppe.titel} (${gruppe.liste.length})`"></p>
                        <template x-if="gruppe.liste.length === 0"><p class="mt-2 text-sm text-[#756f64]">Keine Einträge.</p></template>
                        <template x-if="gruppe.liste.length > 0">
                            <div class="mt-3 space-y-2">
                                <template x-for="b in gruppe.liste" :key="b.id">
                                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] px-4 py-3 text-sm">
                                        <span class="font-mono text-xs font-bold" x-text="b.bookingNumber"></span>
                                        <span x-text="b.sourceLabel"></span>
                                        <span x-text="`${formatDate(b.checkIn)} – ${formatDate(b.checkOut)}`"></span>
                                        <template x-if="gruppe.extern && b.externalRef"><span class="break-all font-mono text-xs text-[#756f64]" x-text="b.externalRef"></span></template>
                                        <span :class="jobBadge(b.syncState)" x-text="b.syncState === 'DONE' ? 'nichts offen' : b.syncState"></span>
                                        <template x-if="b.note"><span class="w-full text-xs text-red-700" x-text="b.note"></span></template>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
                <a href="/admin/hotel/buchungen" class="mt-6 inline-block text-sm font-bold text-[#315c45] hover:underline">Zu den Buchungen →</a>
            </x-admin.card></template>
</div>
@endsection
