{{-- /admin/hotel/buchungen - Port von app/admin/hotel/buchungen/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')
@php($t = fn (string $model, string $type = 'text', string $extra = '') => '<input class="'.$ic.'"'.($type !== 'text' ? ' type="'.$type.'"' : '').$extra.' x-bind:value="erfassung.'.$model.'" x-on:input="erfassung.'.$model.' = $event.target.value">')

@section('hotel')
<div x-data="bookingsPage">
    <x-admin.page-intro eyebrow="Hotel" title="Buchungen" description="Online-Buchungen sind verbindlich bestätigt, sobald sie hier erscheinen; der Gast erhält die Bestätigung automatisch per E-Mail. Telefon-, E-Mail- und Portalbuchungen erfassen Sie hier selbst. Das physische Zimmer wird hier zugewiesen.">
        <x-slot:action><x-admin.button x-on:click="neueErfassung()">Buchung erfassen</x-admin.button></x-slot:action>
    </x-admin.page-intro>

    <div class="mt-8 space-y-3">
        <template x-if="!loading && !hotelReady"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="erfassung">
        <x-admin.card class="mt-8">
            <div class="flex items-center justify-between gap-4">
                <h2 class="font-serif text-2xl">Buchung erfassen</h2>
                <x-admin.button variant="ghost" small x-on:click="erfassung = null">Abbrechen</x-admin.button>
            </div>
            <p class="mt-2 max-w-2xl text-sm text-[#756f64]">Geprüft wird mit derselben Verfügbarkeitsrechnung wie bei einer Online-Buchung. Ohne freies Zimmer entsteht keine Buchung – es sei denn, Sie erlauben die Überbuchung ausdrücklich.</p>

            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-admin.field label="Quelle" required>
                    <select class="{{ $ic }}" x-effect="$el.value = erfassung.source" x-on:change="erfassung.source = $event.target.value">
                        @foreach (\App\Services\Hotel\OperatorBookingService::OPERATOR_SOURCES as $q)<option value="{{ $q }}">{{ \App\Http\Controllers\Admin\Hotel\BookingsController::SOURCE_LABELS[$q] }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field label="Externe Referenz" hint="Reservierungsnummer des Portals. Verhindert Doppelerfassung.">{!! $t('externalRef') !!}</x-admin.field>
                <x-admin.field label="Zimmerart" required>
                    <select class="{{ $ic }}" x-effect="const v = erfassung.roomTypeId; $nextTick(() => { $el.value = v })" x-on:change="erfassung.roomTypeId = $event.target.value">
                        <option value="">Bitte wählen</option>
                        <template x-for="typ in (data?.roomTypes ?? [])" :key="typ.id"><option :value="typ.id" x-text="typ.name"></option></template>
                    </select>
                </x-admin.field>
                <x-admin.field label="Anreise" required>{!! $t('checkIn', 'date') !!}</x-admin.field>
                <x-admin.field label="Abreise" required>{!! $t('checkOut', 'date') !!}</x-admin.field>
                <x-admin.field label="Bettart" hint="Leer lassen, wenn gleichgültig.">
                    <select class="{{ $ic }}" x-effect="$el.value = erfassung.bedType" x-on:change="erfassung.bedType = $event.target.value">
                        <option value="">Gleichgültig</option>
                        @foreach (\App\Domain\Hotel\Availability::BED_TYPE_LABELS as $bett => $label)<option value="{{ $bett }}">{{ $label }}</option>@endforeach
                    </select>
                </x-admin.field>
                <x-admin.field label="Erwachsene" required>{!! $t('adults') !!}</x-admin.field>
                <x-admin.field label="Kinder">{!! $t('children') !!}</x-admin.field>
                <x-admin.field label="Gesamtbetrag" hint="Leer lassen, um aus den hinterlegten Preisen zu rechnen.">{!! $t('totalAmount') !!}</x-admin.field>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-5 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = erfassung.breakfast" x-on:change="erfassung.breakfast = $event.target.checked">mit Frühstück</label>
                <label class="flex items-center gap-2"><input type="checkbox" class="h-4 w-4 accent-[#b08a4a]" x-effect="$el.checked = erfassung.allowOverbooking" x-on:change="erfassung.allowOverbooking = $event.target.checked">Überbuchung ausdrücklich erlauben</label>
            </div>

            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <x-admin.field label="Vorname" required>{!! $t('firstName') !!}</x-admin.field>
                <x-admin.field label="Nachname" required>{!! $t('lastName') !!}</x-admin.field>
                <x-admin.field label="E-Mail">{!! $t('email') !!}</x-admin.field>
                <x-admin.field label="Telefon">{!! $t('phone') !!}</x-admin.field>
                <x-admin.field label="Straße">{!! $t('street') !!}</x-admin.field>
                <x-admin.field label="PLZ">{!! $t('postalCode') !!}</x-admin.field>
                <x-admin.field label="Ort">{!! $t('city') !!}</x-admin.field>
                <x-admin.field label="Land"><input class="{{ $ic }}" maxlength="2" x-bind:value="erfassung.countryCode" x-on:input="erfassung.countryCode = $event.target.value.toUpperCase(); $event.target.value = erfassung.countryCode"></x-admin.field>
            </div>

            <x-admin.field label="Interne Notiz" class="mt-5">{!! $t('note') !!}</x-admin.field>

            <div class="mt-6"><x-admin.button x-on:click="erfassen()" x-bind:disabled="busy">Buchung anlegen</x-admin.button></div>
        </x-admin.card>
    </template>

    <section class="mt-8">
        <template x-if="loading"><x-admin.empty-state title="Wird geladen..." /></template>
        <template x-if="!loading && bookings.length === 0">
            <x-admin.empty-state title="Noch keine Buchungen">Online-Buchungen über die Website erscheinen hier automatisch.</x-admin.empty-state>
        </template>
        <template x-if="!loading && bookings.length > 0">
            <div class="overflow-hidden rounded-2xl border border-[#211f1b]/10 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[820px] text-left text-sm">
                        <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                            <tr>
                                <th class="px-4 py-3">Nummer</th><th class="px-4 py-3">Gast</th><th class="px-4 py-3">Anreise</th><th class="px-4 py-3">Abreise</th>
                                <th class="px-4 py-3">Pers.</th><th class="px-4 py-3">Zimmerart</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Gesamt</th><th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#211f1b]/10">
                            <template x-for="b in bookings" :key="b.id">
                                <tr :class="b.status === 'CANCELLED' ? 'text-[#756f64]' : ''">
                                    <td class="px-4 py-4 font-mono text-xs font-semibold"><template x-tn="b.bookingNumber"></template><template x-if="b.source !== 'WEBSITE'"><div class="mt-1 font-sans text-[10px] font-bold uppercase tracking-wide text-[#8a682d]" x-text="b.sourceLabel"></div></template></td>
                                    <td class="px-4 py-4" x-text="`${b.guest.firstName} ${b.guest.lastName}`"></td>
                                    <td class="px-4 py-4" x-text="formatDate(b.checkIn)"></td>
                                    <td class="px-4 py-4" x-text="formatDate(b.checkOut)"></td>
                                    <td class="px-4 py-4" x-text="b.adults + b.children"></td>
                                    <td class="px-4 py-4">
                                        <template x-for="room in b.rooms" :key="room.id">
                                            <div><template x-tn="roomTypeName(room.roomTypeId)"></template><template x-if="room.roomId"><span class="ml-1 text-xs text-[#315c45]" x-text="`→ Zi. ${roomNumber(room.roomId)}`"></span></template></div>
                                        </template>
                                    </td>
                                    <td class="px-4 py-4"><span :class="statusBadge(b.status)" x-text="STATUS_LABELS[b.status] ?? b.status"></span></td>
                                    <td class="px-4 py-4 text-right font-semibold" x-text="formatMoney(b.totalAmount)"></td>
                                    <td class="px-4 py-4 text-right"><x-admin.button small variant="secondary" x-on:click="openId = openId === b.id ? null : b.id" x-text="openId === b.id ? 'Schließen' : 'Öffnen'"></x-admin.button></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <template x-for="b in opened" :key="b.id">
                    <x-admin.detail-modal titel="`Buchung ${b.bookingNumber}`" unterzeile="`${b.guest.firstName} ${b.guest.lastName} · ${STATUS_LABELS[b.status] ?? b.status}`" close="openId = null">
                        @include('admin.hotel.partials.booking-detail')
                    </x-admin.detail-modal>
                </template>
            </div>
        </template>
    </section>
</div>
@endsection
