{{-- /admin/hotel/einstellungen - Port von app/admin/hotel/einstellungen/page.tsx. --}}
@extends('layouts.hotel-admin')

@section('hotel')
<div x-data="hotelSettings">
    <x-admin.page-intro eyebrow="Hotel" title="Stammdaten" description="Grunddaten des Hotels. Sie gelten für Zimmer, Buchungen und später die Website-Buchung." />

    <template x-if="!loading && !exists">
        <div class="mt-8">
            <x-admin.alert kind="info">Noch nicht gespeichert. Das Formular ist mit den bekannten Daten des Hotels Alter Telegraf vorausgefüllt. Bitte prüfen und speichern.</x-admin.alert>
        </div>
    </template>

    <div class="mt-8 grid gap-6">
        <x-admin.card>
            <h2 class="font-serif text-2xl">Allgemein</h2>
            <div class="mt-6 grid gap-5 md:grid-cols-2">
                @include('admin.hotel.partials.text', ['key' => 'name', 'label' => 'Name', 'required' => true])
                @include('admin.hotel.partials.text', ['key' => 'slug', 'label' => 'Slug', 'required' => true, 'hint' => 'Kleinbuchstaben, Ziffern und Bindestriche.'])
                @include('admin.hotel.partials.text', ['key' => 'legalName', 'label' => 'Rechtlicher Name'])
                @include('admin.hotel.partials.text', ['key' => 'vatId', 'label' => 'UID/VAT-ID'])
            </div>
            <p class="mt-5 text-xs text-[#756f64]">Beschreibung: Das Hotel-Modell hat derzeit kein Beschreibungsfeld. Dafür ist eine Contract-Erweiterung nötig.</p>
        </x-admin.card>

        <x-admin.card>
            <h2 class="font-serif text-2xl">Adresse &amp; Kontakt</h2>
            <div class="mt-6 grid gap-5 md:grid-cols-6">
                @include('admin.hotel.partials.text', ['key' => 'street', 'label' => 'Adresse', 'required' => true, 'class' => 'md:col-span-6'])
                @include('admin.hotel.partials.text', ['key' => 'postalCode', 'label' => 'PLZ', 'required' => true, 'class' => 'md:col-span-2'])
                @include('admin.hotel.partials.text', ['key' => 'city', 'label' => 'Ort', 'required' => true, 'class' => 'md:col-span-2'])
                @include('admin.hotel.partials.text', ['key' => 'countryCode', 'label' => 'Land', 'required' => true, 'hint' => 'ISO-Code, z. B. AT = Österreich', 'class' => 'md:col-span-2'])
                @include('admin.hotel.partials.text', ['key' => 'phone', 'label' => 'Telefon', 'type' => 'tel', 'class' => 'md:col-span-2'])
                @include('admin.hotel.partials.text', ['key' => 'fax', 'label' => 'Fax', 'type' => 'tel', 'class' => 'md:col-span-2'])
                @include('admin.hotel.partials.text', ['key' => 'email', 'label' => 'E-Mail', 'type' => 'email', 'class' => 'md:col-span-2'])
            </div>
        </x-admin.card>

        <x-admin.card>
            <h2 class="font-serif text-2xl">Betrieb</h2>
            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @include('admin.hotel.partials.text', ['key' => 'timezone', 'label' => 'Zeitzone', 'required' => true, 'placeholder' => 'Europe/Vienna'])
                @include('admin.hotel.partials.text', ['key' => 'currency', 'label' => 'Währung', 'required' => true, 'placeholder' => 'EUR'])
                <div class="hidden lg:block"></div>
                @include('admin.hotel.partials.text', ['key' => 'checkInFrom', 'label' => 'Check-in ab', 'type' => 'time'])
                @include('admin.hotel.partials.text', ['key' => 'checkOutUntil', 'label' => 'Check-out bis', 'type' => 'time'])
                <div class="hidden lg:block"></div>
                @include('admin.hotel.partials.text', ['key' => 'receptionFrom', 'label' => 'Rezeption von', 'type' => 'time'])
                @include('admin.hotel.partials.text', ['key' => 'receptionUntil', 'label' => 'Rezeption bis', 'type' => 'time'])
            </div>
        </x-admin.card>
    </div>

    <div class="mt-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-end">
        <x-admin.button x-on:click="handleSave()" x-bind:disabled="loading || saving" x-text="saving ? 'Speichern...' : exists ? 'Änderungen speichern' : 'Hotel anlegen'">Hotel anlegen</x-admin.button>
    </div>

    <div class="mt-6 space-y-3">
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>
</div>
@endsection
