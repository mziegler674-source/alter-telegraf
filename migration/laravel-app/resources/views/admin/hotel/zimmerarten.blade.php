{{-- /admin/hotel/zimmerarten - Port von app/admin/hotel/zimmerarten/page.tsx. --}}
@extends('layouts.hotel-admin')

@section('hotel')
<div x-data="roomTypesPage">
    <x-admin.page-intro eyebrow="Zimmer" title="Zimmerarten" description="Kategorien, die Gäste buchen. Hier die Texte und Eckdaten, Bilder und Ausstattung in den eigenen Bereichen.">
        <x-slot:actionRaw>
            <template x-if="hotelReady && editingId === null"><div class="shrink-0"><x-admin.button x-on:click="openForm()">+ Neue Zimmerart</x-admin.button></div></template>
        </x-slot:actionRaw>
    </x-admin.page-intro>

    @include('admin.hotel.partials.room-tabs', ['current' => 'allgemein'])

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="editingId !== null">
        <x-admin.card class="mt-8">
            <h2 class="font-serif text-2xl" x-text="editingId === 'new' ? 'Neue Zimmerart' : 'Zimmerart bearbeiten'"></h2>

            <div class="mt-6 grid gap-5 md:grid-cols-3">
                <x-admin.input label="Code" required hint="z. B. DZ" model="form.code" />
                <x-admin.input label="Name" required model="form.name" after="nameChanged()" />
                <x-admin.input label="Slug" required hint="Wird aus dem Namen vorgeschlagen." model="form.slug" after="slugTouched = true" />
            </div>

            <div class="mt-5 grid gap-5">
                <x-admin.input label="Kurzbeschreibung" model="form.shortDescription" />
                <x-admin.field label="Beschreibung">
                    <textarea rows="4" x-bind:value="form.description" x-on:input="form.description = $event.target.value" class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60 resize-y"></textarea>
                </x-admin.field>
            </div>

            <div class="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-admin.input label="Standardbelegung" required type="number" min="1" model="form.standardOccupancy" />
                <x-admin.input label="Maximalbelegung" required type="number" min="1" model="form.maxOccupancy" />
                <x-admin.input label="Max. Erwachsene" type="number" min="1" model="form.maxAdults" />
                <x-admin.input label="Max. Kinder" type="number" min="0" model="form.maxChildren" />
                <x-admin.input label="Bettenkonfiguration" hint="z. B. 1 Doppelbett" model="form.bedConfiguration" />
                <x-admin.input label="Größe (m²)" type="number" min="1" model="form.sizeSqm" />
                <x-admin.field label="Preisart" required>
                    <select x-effect="$el.value = form.pricingMode" x-on:change="form.pricingMode = $event.target.value" class="mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60">
                        @foreach (['PER_ROOM' => 'Pro Zimmer', 'PER_PERSON' => 'Pro Person'] as $mode => $label)
                            <option value="{{ $mode }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <x-admin.input label="Channel-Code" hint="Für Booking.com o. ä." model="form.channelCode" />
                <x-admin.input label="Sortierung" type="number" model="form.sortOrder" />
            </div>

            <div class="mt-5 grid gap-4 md:grid-cols-2">
                <x-admin.checkbox label="Frühstück inklusive" model="form.breakfastIncluded" />
                <x-admin.checkbox label="Aktiv" description="Inaktive Zimmerarten sind nicht buchbar." model="form.active" />
            </div>

            <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-admin.button variant="ghost" x-on:click="editingId = null" x-bind:disabled="busy">Abbrechen</x-admin.button>
                <x-admin.button x-on:click="handleSave()" x-bind:disabled="busy" x-text="busy ? 'Speichern...' : 'Speichern'">Speichern</x-admin.button>
            </div>
        </x-admin.card>
    </template>

    <section class="mt-8">
        <template x-if="loading"><x-admin.empty-state title="Zimmerarten werden geladen..." /></template>
        <template x-if="!loading && hotelReady && roomTypes.length === 0">
            <x-admin.empty-state title="Noch keine Zimmerarten">Legen Sie die erste Zimmerart an, z. B. Einbettzimmer oder Doppelbettzimmer.</x-admin.empty-state>
        </template>
        <template x-if="!loading && roomTypes.length > 0">
            <div class="overflow-x-auto rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                        <tr>
                            <th class="px-4 py-3">Code</th>
                            <th class="px-4 py-3">Name</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Belegung</th>
                            <th class="px-4 py-3">Preisart</th>
                            <th class="px-4 py-3">Frühstück</th>
                            <th class="px-4 py-3">Sort.</th>
                            <th class="px-4 py-3 text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#211f1b]/10">
                        <template x-for="t in roomTypes" :key="t.id">
                            <tr :class="t.active ? '' : 'bg-[#f5f1e8]/60 text-[#756f64]'">
                                <td class="px-4 py-4 font-mono font-semibold" x-text="t.code"></td>
                                <td class="px-4 py-4">
                                    <p class="font-semibold" x-text="t.name"></p>
                                    <p class="text-xs text-[#756f64]" x-text="`${t.rooms} Zimmer`"></p>
                                </td>
                                <td class="px-4 py-4"><span :class="t.active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'" class="inline-block whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold" x-text="t.active ? 'Aktiv' : 'Inaktiv'"></span></td>
                                <td class="px-4 py-4" x-text="`${t.standardOccupancy} / max. ${t.maxOccupancy}`"></td>
                                <td class="px-4 py-4" x-text="PRICING_MODE_LABELS[t.pricingMode]"></td>
                                <td class="px-4 py-4" x-text="t.breakfastIncluded ? 'Ja' : 'Nein'"></td>
                                <td class="px-4 py-4" x-text="t.sortOrder"></td>
                                <td class="px-4 py-4">
                                    <div class="flex justify-end gap-2">
                                        <x-admin.button small variant="secondary" x-on:click="openForm(t)" x-bind:disabled="busy">Bearbeiten</x-admin.button>
                                        <x-admin.button small variant="secondary" x-on:click="toggleActive(t)" x-bind:disabled="busy" x-text="t.active ? 'Deaktivieren' : 'Aktivieren'"></x-admin.button>
                                        <x-admin.button small variant="danger" x-on:click="remove(t)" x-bind:disabled="busy">Löschen</x-admin.button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>
    </section>
</div>
@endsection
