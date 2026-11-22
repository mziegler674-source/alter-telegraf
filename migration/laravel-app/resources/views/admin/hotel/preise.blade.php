{{-- /admin/hotel/preise - Port von app/admin/hotel/preise/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')

@section('hotel')
<div x-data="pricesPage">
    <x-admin.page-intro eyebrow="Hotel" title="Preise" description="Preis pro Nacht je Zimmerart und Belegung. Frühstück und Langzeitrabatt werden bei der Buchung automatisch dazugerechnet." />

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="loading"><div class="mt-8"><x-admin.empty-state title="Wird geladen..." /></div></template>

    <template x-if="!loading">
        <div class="mt-8 grid gap-6">
            <x-admin.card>
                <h2 class="font-serif text-2xl">Zimmerpreise pro Nacht</h2>
                <template x-if="roomTypes.length === 0"><p class="mt-4 text-sm text-[#756f64]">Es sind keine aktiven Zimmerarten vorhanden.</p></template>
                <template x-if="roomTypes.length > 0">
                    <div class="mt-6 grid gap-8">
                        <template x-for="roomType in roomTypes" :key="roomType.id">
                            <div class="border-t border-[#211f1b]/10 pt-6 first:border-0 first:pt-0">
                                <p class="font-semibold" x-text="roomType.name"></p>
                                <div class="mt-4 grid gap-4 sm:max-w-md">
                                    <template x-if="rowsFor(roomType).length === 0"><p class="text-sm text-[#756f64]">Noch kein Preis hinterlegt.</p></template>
                                    <template x-for="row in rowsFor(roomType)" :key="`${row.roomTypeId}-${row.occupancy}`">
                                        <div class="flex items-end gap-3">
                                            <label class="block flex-1">
                                                <span class="text-sm font-bold" x-text="`${row.occupancy} ${row.occupancy === 1 ? 'Person' : 'Personen'}`"></span>
                                                <div class="relative">
                                                    <input x-bind:value="row.amount" x-on:input="setAmount(row.roomTypeId, row.occupancy, $event.target.value)" placeholder="139,00" class="{{ $ic }} pr-12">
                                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 font-semibold text-[#756f64]">€</span>
                                                </div>
                                            </label>
                                            <template x-if="countFor(roomType) > 1">
                                                <x-admin.button small variant="ghost" x-on:click="removePrice(row.roomTypeId, row.occupancy)" x-bind:disabled="saving">Entfernen</x-admin.button>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="rowsFor(roomType).length < roomType.maxOccupancy">
                                        <div><x-admin.button small variant="secondary" x-on:click="addOccupancy(roomType)" x-bind:disabled="saving">+ Belegung hinzufügen</x-admin.button></div>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </x-admin.card>

            <x-admin.card>
                <h2 class="font-serif text-2xl">Frühstück</h2>
                <div class="mt-6 sm:max-w-xs">
                    <x-admin.field label="Pro Person und Nacht" required>
                        <div class="relative">
                            <input x-bind:value="breakfast" x-on:input="breakfast = $event.target.value" placeholder="15,00" class="{{ $ic }} pr-12">
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 font-semibold text-[#756f64]">€</span>
                        </div>
                    </x-admin.field>
                </div>
                <p class="mt-4 text-sm text-[#756f64]">Wird bei der Buchung als Personen × Nächte × Preis berechnet.</p>
            </x-admin.card>

            <x-admin.card>
                <h2 class="font-serif text-2xl">Langzeitrabatt</h2>
                <p class="mt-2 text-sm text-[#756f64]">Gilt automatisch ab der angegebenen Anzahl Nächte. Es greift immer die höchste erreichte Stufe, und der Rabatt gilt nur auf den Zimmerpreis.</p>
                <div class="mt-6 grid gap-4 sm:max-w-md">
                    <template x-if="tiers.length === 0"><p class="text-sm text-[#756f64]">Kein Rabatt hinterlegt.</p></template>
                    <template x-for="(tier, index) in tiers" :key="index">
                        <div class="flex items-end gap-3">
                            <x-admin.field label="ab Nächten" class="w-32">
                                <input x-bind:value="tier.minNights" x-on:input="setTier(index, 'minNights', $event.target.value)" class="{{ $ic }}">
                            </x-admin.field>
                            <x-admin.field label="Rabatt" class="flex-1">
                                <div class="relative">
                                    <input x-bind:value="tier.percent" x-on:input="setTier(index, 'percent', $event.target.value)" class="{{ $ic }} pr-12">
                                    <span class="absolute right-4 top-1/2 -translate-y-1/2 font-semibold text-[#756f64]">%</span>
                                </div>
                            </x-admin.field>
                            <x-admin.button small variant="ghost" x-on:click="tiers = tiers.filter((_, i) => i !== index)" x-bind:disabled="saving">Entfernen</x-admin.button>
                        </div>
                    </template>
                    <div><x-admin.button small variant="secondary" x-on:click="tiers = [...tiers, { minNights: '', percent: '' }]" x-bind:disabled="saving">+ Stufe hinzufügen</x-admin.button></div>
                </div>
            </x-admin.card>

            <div class="flex justify-end">
                <x-admin.button x-on:click="save()" x-bind:disabled="saving || !hotelReady" x-text="saving ? 'Speichern...' : 'Speichern'">Speichern</x-admin.button>
            </div>
        </div>
    </template>
</div>
@endsection
