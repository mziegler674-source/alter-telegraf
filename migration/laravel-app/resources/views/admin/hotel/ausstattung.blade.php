{{-- /admin/hotel/ausstattung - Port von app/admin/hotel/ausstattung/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')

@section('hotel')
<div x-data="amenitiesPage">
    <x-admin.page-intro eyebrow="Zimmer" title="Ausstattung" description="Ausstattungsmerkmale pflegen und den Zimmerarten zuordnen.">
        <x-slot:actionRaw>
            <template x-if="hotelReady && editingId === null">
                <div class="shrink-0">
                    <div class="flex flex-wrap gap-2">
                        <x-admin.button variant="secondary" x-on:click="createExamples()" x-bind:disabled="busy || loading">Standardausstattung anlegen</x-admin.button>
                        <x-admin.button x-on:click="openForm()">+ Neue Ausstattung</x-admin.button>
                    </div>
                </div>
            </template>
        </x-slot:actionRaw>
    </x-admin.page-intro>

    @include('admin.hotel.partials.room-tabs', ['current' => 'ausstattung'])

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="editingId !== null">
        <x-admin.card class="mt-8">
            <h2 class="font-serif text-2xl" x-text="editingId === 'new' ? 'Neue Ausstattung' : 'Ausstattung bearbeiten'"></h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-admin.field label="Code" required hint="z. B. WLAN"><input x-bind:value="form.code" x-on:input="form.code = $event.target.value" class="{{ $ic }}"></x-admin.field>
                <x-admin.field label="Name" required><input x-bind:value="form.name" x-on:input="form.name = $event.target.value" class="{{ $ic }}"></x-admin.field>
                <x-admin.field label="Icon" hint="Optionaler Kurzname"><input x-bind:value="form.icon" x-on:input="form.icon = $event.target.value" class="{{ $ic }}"></x-admin.field>
                <x-admin.field label="Sortierung"><input type="number" x-bind:value="form.sortOrder" x-on:input="form.sortOrder = $event.target.value" class="{{ $ic }}"></x-admin.field>
            </div>
            <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-admin.button variant="ghost" x-on:click="editingId = null" x-bind:disabled="busy">Abbrechen</x-admin.button>
                <x-admin.button x-on:click="handleSave()" x-bind:disabled="busy" x-text="busy ? 'Speichern...' : 'Speichern'">Speichern</x-admin.button>
            </div>
        </x-admin.card>
    </template>

    <div class="mt-8 grid gap-8 lg:grid-cols-2">
        <section>
            <h2 class="font-serif text-2xl">Katalog</h2>
            <div class="mt-4">
                <template x-if="loading"><x-admin.empty-state title="Ausstattung wird geladen..." /></template>
                <template x-if="!loading && hotelReady && amenities.length === 0">
                    <x-admin.empty-state title="Noch keine Ausstattung">Mit „Standardausstattung anlegen“ werden WLAN, SAT-TV, Klimaanlage, Bad/WC, Föhn, Safe und Balkon erstellt.</x-admin.empty-state>
                </template>
                <template x-if="!loading && !(hotelReady && amenities.length === 0)">
                    <div class="divide-y divide-[#211f1b]/10 overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                        <template x-for="a in amenities" :key="a.id">
                            <div class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="font-semibold" x-text="a.name"></p>
                                    <p class="text-xs text-[#756f64]"><span class="font-mono" x-text="a.code"></span><template x-tn="` · ${assignedCount(a.id)} Zimmerart(en)`"></template></p>
                                </div>
                                <div class="flex gap-2">
                                    <x-admin.button small variant="secondary" x-on:click="openForm(a)" x-bind:disabled="busy">Bearbeiten</x-admin.button>
                                    <x-admin.button small variant="danger" x-on:click="remove(a)" x-bind:disabled="busy">Löschen</x-admin.button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </section>

        <section>
            <h2 class="font-serif text-2xl">Zuordnung zu Zimmerarten</h2>
            <div class="mt-4">
                <template x-if="!loading && hotelReady && roomTypes.length === 0">
                    <x-admin.empty-state title="Noch keine Zimmerarten"><a href="/admin/hotel/zimmerarten" class="underline">Zimmerart anlegen</a>, um Ausstattung zuzuordnen.</x-admin.empty-state>
                </template>
                <template x-if="!(!loading && hotelReady && roomTypes.length === 0) && roomTypes.length > 0">
                    <x-admin.card>
                        <x-admin.field label="Zimmerart">
                            <select x-effect="roomTypes; const v = String(selectedRoomType?.id ?? ''); $nextTick(() => { $el.value = v })" x-on:change="selectRoomType($event.target.value)" class="{{ $ic }}">
                                <template x-for="t in roomTypes" :key="t.id"><option :value="t.id" x-text="`${t.name} (${t.code})${t.active ? '' : ' – inaktiv'}`"></option></template>
                            </select>
                        </x-admin.field>
                        <template x-if="amenities.length === 0"><p class="mt-5 text-sm text-[#756f64]">Zuerst Ausstattung im Katalog anlegen.</p></template>
                        <template x-if="amenities.length > 0">
                            <div class="mt-5 grid gap-2 sm:grid-cols-2">
                                <template x-for="a in amenities" :key="a.id">
                                    <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-[#f5f1e8] px-4 py-3">
                                        <input type="checkbox" class="h-5 w-5 accent-[#b08a4a]" x-effect="$el.checked = selection.includes(a.id)" x-on:change="toggleSelection(a.id, $event.target.checked)">
                                        <span class="text-sm font-semibold" x-text="a.name"></span>
                                    </label>
                                </template>
                            </div>
                        </template>
                        <div class="mt-6 flex justify-end">
                            <x-admin.button x-on:click="saveAssignment()" x-bind:disabled="busy || amenities.length === 0">Zuordnung speichern</x-admin.button>
                        </div>
                    </x-admin.card>
                </template>
            </div>
        </section>
    </div>
</div>
@endsection
