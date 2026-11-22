{{-- /admin/hotel/promotions - Port von app/admin/hotel/promotions/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')
@php($text = fn (string $model, string $type = 'text', string $extra = '') => '<input class="'.$ic.'"'.($type !== 'text' ? ' type="'.$type.'"' : '').' x-bind:value="'.$model.'" x-on:input="'.$model.' = $event.target.value'.$extra.'">')

@section('hotel')
<div x-data="promotionsPage">
    <x-admin.page-intro eyebrow="Hotel" title="Promotions" description="Rabattaktionen mit Zeiträumen, Mindestaufenthalt und Zuordnung zu Zimmerarten und Rate Plans. Es wirkt immer genau eine Aktion – die für den Gast günstigste.">
        <x-slot:action><x-admin.button x-on:click="neu()">Aktion anlegen</x-admin.button></x-slot:action>
    </x-admin.page-intro>

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="form">
        <x-admin.card class="mt-8">
            <div class="flex items-center justify-between gap-4">
                <h2 class="font-serif text-2xl" x-text="form.id ? `Aktion bearbeiten: ${form.name}` : 'Neue Aktion'"></h2>
                <x-admin.button variant="ghost" small x-on:click="form = null">Abbrechen</x-admin.button>
            </div>

            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <template x-if="!form.id">
                    <x-admin.field label="Code" required hint="Eindeutig, z. B. FRUEHLING2027."><input class="{{ $ic }}" x-bind:value="form.code" x-on:input="form.code = $event.target.value.toUpperCase(); $event.target.value = form.code"></x-admin.field>
                </template>
                <x-admin.field label="Name" required hint="So heißt die Aktion im Haus.">{!! $text('form.name') !!}</x-admin.field>
                <x-admin.field label="Art" required>
                    <select class="{{ $ic }}" x-effect="$el.value = form.type" x-on:change="form.type = $event.target.value">
                        @foreach (\App\Domain\Hotel\Promotions::TYPE_LABELS as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field label="Kanal" required>
                    <select class="{{ $ic }}" x-effect="$el.value = form.channel" x-on:change="form.channel = $event.target.value">
                        @foreach (\App\Domain\Hotel\Promotions::CHANNEL_LABELS as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field label="Interne Beschreibung" class="sm:col-span-2">
                    <textarea class="{{ $ic }}" rows="2" x-bind:value="form.description" x-on:input="form.description = $event.target.value"></textarea>
                </x-admin.field>
                <x-admin.field label="Rabattart" required>
                    <select class="{{ $ic }}" x-effect="$el.value = form.discountKind" x-on:change="form.discountKind = $event.target.value">
                        <option value="PERCENT">Prozent vom Zimmerpreis</option>
                        <option value="AMOUNT">Fester Betrag je Aufenthalt</option>
                    </select>
                </x-admin.field>
                <template x-if="form.discountKind === 'PERCENT'"><x-admin.field label="Prozentsatz" required hint="0 bis 100.">{!! $text('form.discountPercent') !!}</x-admin.field></template>
                <template x-if="form.discountKind !== 'PERCENT'"><x-admin.field label="Betrag in Euro" required hint="Gilt einmal je Aufenthalt.">{!! $text('form.discountAmount') !!}</x-admin.field></template>
            </div>

            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-admin.field label="Buchbar ab">{!! $text('form.bookingFrom', 'date') !!}</x-admin.field>
                <x-admin.field label="Buchbar bis">{!! $text('form.bookingTo', 'date') !!}</x-admin.field>
                <x-admin.field label="Anreise ab">{!! $text('form.stayFrom', 'date') !!}</x-admin.field>
                <x-admin.field label="Anreise bis">{!! $text('form.arrivalTo', 'date') !!}</x-admin.field>
                <x-admin.field label="Abreise ab">{!! $text('form.departureFrom', 'date') !!}</x-admin.field>
                <x-admin.field label="Abreise bis">{!! $text('form.stayTo', 'date') !!}</x-admin.field>
                <x-admin.field label="Mindestaufenthalt" hint="Nächte. Leer = keine Vorgabe.">{!! $text('form.minStayNights') !!}</x-admin.field>
                <x-admin.field label="Maximalaufenthalt" hint="Nächte. Leer = keine Vorgabe.">{!! $text('form.maxStayNights') !!}</x-admin.field>
                <template x-if="form.type === 'EARLY_BOOKER'"><x-admin.field label="Vorlauf in Tagen" required hint="Buchung mindestens so viele Tage vor Anreise.">{!! $text('form.earlyBookerDays') !!}</x-admin.field></template>
                <template x-if="form.type === 'LAST_MINUTE'"><x-admin.field label="Fenster in Tagen" required hint="Buchung höchstens so viele Tage vor Anreise.">{!! $text('form.lastMinuteDays') !!}</x-admin.field></template>
            </div>

            <div class="mt-8 grid gap-6 sm:grid-cols-2">
                <div>
                    <p class="text-sm font-bold">Zimmerarten</p>
                    <p class="mt-1 text-xs text-[#756f64]">Keine Auswahl bedeutet: gilt für alle Zimmerarten.</p>
                    <div class="mt-3 space-y-2">
                        <template x-for="typ in (data?.roomTypes ?? [])" :key="typ.id">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = form.roomTypeIds.includes(typ.id)" x-on:change="toggleId('roomTypeIds', typ.id, $event.target.checked)"><template x-tn="typ.name"></template><template x-if="!typ.active"><span class="text-xs text-[#756f64]">(inaktiv)</span></template>
                            </label>
                        </template>
                    </div>
                </div>
                <div>
                    <p class="text-sm font-bold">Rate Plans</p>
                    <p class="mt-1 text-xs text-[#756f64]">Keine Auswahl bedeutet: gilt für alle Rate Plans.</p>
                    <div class="mt-3 space-y-2">
                        <template x-for="plan in (data?.ratePlans ?? [])" :key="plan.id">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = form.ratePlanIds.includes(plan.id)" x-on:change="toggleId('ratePlanIds', plan.id, $event.target.checked)"><template x-tn="plan.name"></template>
                            </label>
                        </template>
                    </div>
                </div>
            </div>

            <div class="mt-6 space-y-3">
                <label class="flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = form.active" x-on:change="form.active = $event.target.checked">Aktion ist aktiv
                </label>
                <label class="flex items-start gap-2 text-sm font-semibold">
                    <input type="checkbox" class="mt-0.5 h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = form.requiresCode" x-on:change="form.requiresCode = $event.target.checked">
                    <span>Nur mit Aktionscode<span class="mt-1 block font-normal text-[#756f64]" x-text="`Mit Haken greift die Aktion nur, wenn der Gast den Code ${form.code ? `„${form.code}“ ` : ''}in der Buchungsstrecke eingibt. Ohne Haken wirkt sie automatisch für jeden passenden Aufenthalt.`"></span></span>
                </label>
            </div>

            <div class="mt-6"><x-admin.button x-on:click="speichern()" x-bind:disabled="busy" x-text="form.id ? 'Speichern' : 'Anlegen'">Anlegen</x-admin.button></div>
        </x-admin.card>
    </template>

    <section class="mt-8">
        <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
        <template x-if="!loading && promotions.length === 0">
            <x-admin.empty-state title="Noch keine Aktionen">Legen Sie eine Aktion an, oder pflegen Sie die Langzeitstaffel unter „Preise“.</x-admin.empty-state>
        </template>
        <template x-if="!loading && promotions.length > 0">
            <div class="space-y-4">
                <template x-for="p in promotions" :key="p.id">
                    <x-admin.card>
                        <div class="flex flex-wrap items-start justify-between gap-4">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-serif text-xl" x-text="p.name"></h3>
                                    <span :class="badgeClass(p.active ? 'green' : 'gray')" x-text="p.active ? 'aktiv' : 'inaktiv'"></span>
                                    <span :class="badgeClass('neutral')" x-text="typLabel(p.type)"></span>
                                    <template x-if="p.requiresCode"><x-admin.badge tone="amber">nur mit Code</x-admin.badge></template>
                                    <template x-if="p.managedUnderPricing"><x-admin.badge tone="amber">Staffel unter „Preise“</x-admin.badge></template>
                                </div>
                                <p class="mt-1 font-mono text-xs text-[#756f64]" x-text="p.code"></p>
                                <template x-if="p.description"><p class="mt-2 max-w-2xl text-sm text-[#756f64]" x-text="p.description"></p></template>
                                <ul class="mt-3 space-y-1 text-sm">
                                    <template x-for="zeile in p.conditions" :key="zeile"><li x-text="`· ${zeile}`"></li></template>
                                </ul>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <x-admin.button small variant="secondary" x-bind:disabled="busy" x-on:click="umschalten(p)" x-text="p.active ? 'Deaktivieren' : 'Aktivieren'"></x-admin.button>
                                <template x-if="p.managedUnderPricing"><a href="/admin/hotel/preise" class="self-center text-xs font-bold text-[#315c45] hover:underline">Unter „Preise“ bearbeiten →</a></template>
                                <template x-if="!p.managedUnderPricing"><x-admin.button small variant="secondary" x-on:click="bearbeiten(p)">Bearbeiten</x-admin.button></template>
                                <template x-if="!p.managedUnderPricing"><x-admin.button small variant="danger" x-bind:disabled="busy" x-on:click="entfernen(p)">Löschen</x-admin.button></template>
                            </div>
                        </div>
                    </x-admin.card>
                </template>
            </div>
        </template>
    </section>

    <x-admin.card class="mt-8">
        <h2 class="font-serif text-2xl">Vorschau für einen Beispielaufenthalt</h2>
        <p class="mt-2 text-sm text-[#756f64]">Gerechnet wird serverseitig mit derselben Funktion wie bei einer echten Buchung. Der Buchungstag ist frei wählbar, damit sich auch Frühbucher- und Last-Minute-Aktionen prüfen lassen.</p>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
            <x-admin.field label="Anreise">{!! $text('probe.checkIn', 'date') !!}</x-admin.field>
            <x-admin.field label="Abreise">{!! $text('probe.checkOut', 'date') !!}</x-admin.field>
            <x-admin.field label="Erwachsene">{!! $text('probe.adults') !!}</x-admin.field>
            <x-admin.field label="Kinder">{!! $text('probe.children') !!}</x-admin.field>
            <x-admin.field label="Buchungstag" hint="Wirkt auf Frühbucher und Last Minute.">{!! $text('probe.bookedOn', 'date') !!}</x-admin.field>
            <x-admin.field label="Aktionscode" hint="Für Aktionen mit Codepflicht."><input class="{{ $ic }}" x-bind:value="probe.promotionCode" x-on:input="probe.promotionCode = $event.target.value.toUpperCase(); $event.target.value = probe.promotionCode"></x-admin.field>
        </div>
        <div class="mt-4 flex flex-wrap items-center gap-4">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = probe.breakfast" x-on:change="probe.breakfast = $event.target.checked">mit Frühstück</label>
            <x-admin.button x-on:click="vorschauLaden()" x-bind:disabled="busy">Vorschau berechnen</x-admin.button>
        </div>

        <template x-if="preview">
            <div class="mt-6">
                <p class="text-sm text-[#756f64]" x-text="stayLine"></p>
                <template x-if="preview.note"><div class="mt-4"><x-admin.alert kind="info" x-text="preview.note" /></div></template>
                <template x-for="z in preview.rows" :key="z.roomTypeId">
                    <div class="mt-4 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-5">
                        <div class="flex flex-wrap items-baseline justify-between gap-3">
                            <p class="font-semibold" x-text="z.roomTypeName"></p>
                            <p class="text-sm text-[#756f64]" x-text="`${formatMoney(z.pricePerNight)} pro Nacht`"></p>
                        </div>
                        <dl class="mt-3 space-y-1 text-sm">
                            <div class="flex justify-between gap-6"><dt class="text-[#756f64]">Zimmerpreis</dt><dd class="font-semibold" x-text="formatMoney(z.totals.roomsTotal)"></dd></div>
                            <div class="flex justify-between gap-6"><dt class="text-[#756f64]" x-text="discountLabel(z)"></dt><dd class="font-semibold" x-text="`− ${formatMoney(z.totals.discountTotal)}`"></dd></div>
                            <div class="flex justify-between gap-6"><dt class="text-[#756f64]">Frühstück</dt><dd class="font-semibold" x-text="formatMoney(z.totals.breakfastTotal)"></dd></div>
                            <div class="flex justify-between gap-6 border-t border-[#211f1b]/10 pt-2"><dt class="font-bold">Gesamt</dt><dd class="text-lg font-bold" x-text="formatMoney(z.totals.total)"></dd></div>
                        </dl>
                        <template x-if="z.promotionCode.status !== 'NONE'"><p class="mt-3 text-sm" :class="codeClass(z)" x-text="codeText(z)"></p></template>
                        <template x-if="z.evaluations.length > 0">
                            <div class="mt-4">
                                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Bewertung je Aktion</p>
                                <ul class="mt-2 space-y-1 text-sm">
                                    <template x-for="b in z.evaluations" :key="b.promotionId">
                                        <li class="flex flex-wrap gap-2">
                                            <span class="font-semibold" x-text="b.name"></span>
                                            <template x-if="b.requiresCode"><x-admin.badge tone="amber">Code</x-admin.badge></template>
                                            <template x-if="b.wins"><span :class="badgeClass('green')" x-text="`wirkt · ${formatMoneyCents(b.discountCents)}`"></span></template>
                                            <template x-if="!b.wins && b.applies"><span :class="badgeClass('neutral')" x-text="`möglich · ${formatMoneyCents(b.discountCents)}`"></span></template>
                                            <template x-if="!b.wins && !b.applies"><span class="text-[#756f64]" x-text="b.reason"></span></template>
                                        </li>
                                    </template>
                                </ul>
                                <p class="mt-2 text-xs text-[#756f64]">Es wirkt immer genau eine Aktion. Rabatte werden nicht addiert.</p>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </x-admin.card>
</div>
@endsection
