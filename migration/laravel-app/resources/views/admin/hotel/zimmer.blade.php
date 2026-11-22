{{-- /admin/hotel/zimmer - Port von app/admin/hotel/zimmer/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')

@section('hotel')
<div x-data="roomsPage">
    <x-admin.page-intro eyebrow="Zimmer" title="Zimmer" description="Zimmernummer, Etage, Status und Notizen sind bearbeitbar. Bettart und maximale Belegung beschreiben die feste Beschaffenheit des Zimmers und werden nur angezeigt." />

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="noRoomTypes"><x-admin.alert kind="info">Bitte zuerst eine <a href="/admin/hotel/zimmerarten" class="underline">Zimmerart anlegen</a>.</x-admin.alert></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="editingId !== null && form">
        <x-admin.card class="mt-8">
            <h2 class="font-serif text-2xl" x-text="editingId === 'new' ? 'Neues Zimmer' : `Zimmer ${form.number} bearbeiten`"></h2>

            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-admin.field label="Zimmernummer" required hint="Eindeutig innerhalb des Hotels.">
                    <input x-bind:value="form.number" x-on:input="form.number = $event.target.value" class="{{ $ic }}">
                </x-admin.field>
                <x-admin.field label="Zimmerart" required>
                    <select x-on:change="form.roomTypeId = $event.target.value" x-effect="roomTypes; const v = form?.roomTypeId; $nextTick(() => { if (v !== undefined) $el.value = v })" class="{{ $ic }}">
                        <option value="">Bitte wählen</option>
                        <template x-for="t in roomTypes" :key="t.id"><option :value="t.id" x-text="`${t.name} (${t.code})${t.active ? '' : ' – inaktiv'}`"></option></template>
                    </select>
                </x-admin.field>
                <x-admin.field label="Etage">
                    <input type="number" x-bind:value="form.floor" x-on:input="form.floor = $event.target.value" class="{{ $ic }}">
                </x-admin.field>
                <x-admin.field label="Status" required>
                    <select x-effect="$el.value = form.status" x-on:change="form.status = $event.target.value" class="{{ $ic }}">
                        @foreach (\App\Http\Admin\HotelAdmin::ROOM_STATUS_LABELS as $status => $label)
                            <option value="{{ $status }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
            </div>

            <div class="mt-5 grid gap-5 md:grid-cols-2">
                <x-admin.field label="Notizen">
                    <textarea rows="3" x-bind:value="form.notes" x-on:input="form.notes = $event.target.value" class="{{ $ic }} resize-y"></textarea>
                </x-admin.field>
                <div class="md:pt-7">
                    <x-admin.checkbox label="Aktiv" description="Inaktive Zimmer werden nicht vergeben." model="form.active" />
                </div>
            </div>

            <div class="mt-8 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <x-admin.button variant="ghost" x-on:click="cancel()" x-bind:disabled="busy">Abbrechen</x-admin.button>
                <x-admin.button x-on:click="handleSave()" x-bind:disabled="busy" x-text="busy ? 'Speichern...' : 'Speichern'">Speichern</x-admin.button>
            </div>
        </x-admin.card>
    </template>

    <section class="mt-8">
        <template x-if="loading"><x-admin.empty-state title="Zimmer werden geladen..." /></template>
        <template x-if="!loading && hotelReady && !noRoomTypes && rooms.length === 0">
            <x-admin.empty-state title="Noch keine Zimmer">Legen Sie die Zimmer des Hotels mit ihrer Nummer und Zimmerart an.</x-admin.empty-state>
        </template>
        <template x-if="!loading && !(hotelReady && !noRoomTypes && rooms.length === 0) && rooms.length > 0">
            <div class="overflow-x-auto rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                        <tr>
                            <th class="px-4 py-3">Nr.</th>
                            <th class="px-4 py-3">Zimmerart</th>
                            <th class="px-4 py-3">Betten</th>
                            <th class="px-4 py-3">Etage</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Aktiv</th>
                            <th class="px-4 py-3 text-right">Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#211f1b]/10">
                        <template x-for="room in rooms" :key="room.id">
                            <tr :class="room.active ? '' : 'bg-[#f5f1e8]/60 text-[#756f64]'">
                                <td class="px-4 py-4 font-serif text-xl" x-text="room.number"></td>
                                <td class="px-4 py-4" x-text="roomTypeName(room.roomTypeId)"></td>
                                <td class="px-4 py-4"><template x-tn="BED_TYPE_LABELS[room.bedType]"></template><span class="mt-1 block text-xs text-[#756f64]" x-text="`max. ${room.maxOccupancy} ${room.maxOccupancy === 1 ? 'Person' : 'Personen'}`"></span></td>
                                <td class="px-4 py-4" x-text="room.floor ?? '–'"></td>
                                <td class="px-4 py-4">
                                    <div class="flex items-center gap-2">
                                        <span :class="statusBadge(room.status)" x-text="ROOM_STATUS_LABELS[room.status]"></span>
                                        <select :aria-label="`Status Zimmer ${room.number}`" x-effect="$el.value = room.status" :disabled="busy" x-on:change="setStatus(room, $event.target.value)" class="rounded-lg border border-[#211f1b]/15 bg-white px-2 py-1 text-xs">
                                            @foreach (\App\Http\Admin\HotelAdmin::ROOM_STATUS_LABELS as $status => $label)
                                                <option value="{{ $status }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </td>
                                <td class="px-4 py-4"><span :class="badgeClass(room.active ? 'green' : 'gray')" x-text="room.active ? 'Aktiv' : 'Inaktiv'"></span></td>
                                <td class="px-4 py-4">
                                    <div class="flex justify-end gap-2">
                                        <x-admin.button small variant="secondary" x-on:click="openForm(room)" x-bind:disabled="busy">Bearbeiten</x-admin.button>
                                        <x-admin.button small variant="secondary" x-on:click="toggleActive(room)" x-bind:disabled="busy" x-text="room.active ? 'Deaktivieren' : 'Aktivieren'"></x-admin.button>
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
