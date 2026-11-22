{{-- /admin/reservations - Port von app/admin/reservations/page.tsx. --}}
@extends('layouts.admin')

@section('content')
<main class="min-h-screen bg-[#f5f1e8] px-6 py-10 text-[#211f1b]" x-data="adminReservations">
    <div class="mx-auto max-w-6xl">
        <div class="mb-8 flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
            <div>
                <a href="/admin" class="mb-4 inline-block text-sm font-semibold text-[#756f64] transition hover:text-[#b08a4a]">← Zurück zum Dashboard</a>
                <h1 class="text-4xl font-bold tracking-tight">Reservierungen</h1>
                <p class="mt-2 text-[#756f64]">Eingegangene Tischreservierungen ansehen und verwalten.</p>
            </div>

            <div class="flex items-center gap-3">
                <div class="rounded-2xl border border-[#211f1b]/10 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">Neue Reservierungen</p>
                    <p class="mt-1 text-2xl font-bold text-[#b08a4a]" x-text="newCount">0</p>
                </div>

                <button type="button" @click="load()" :disabled="loading" class="rounded-full border border-[#211f1b]/15 bg-white px-5 py-3 text-sm font-bold transition hover:border-[#b08a4a] hover:text-[#b08a4a] disabled:cursor-not-allowed disabled:opacity-50" x-text="loading ? 'Laden...' : 'Aktualisieren'">Laden...</button>
            </div>
        </div>

        <template x-if="error">
            <div class="mb-6 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700" x-text="error"></div>
        </template>

        <template x-if="notice">
            <div class="mb-6 rounded-2xl border border-[#315c45]/20 bg-[#315c45]/5 px-5 py-4 text-sm text-[#264936]" x-text="notice"></div>
        </template>

        <div class="mb-8 flex flex-wrap gap-2">
            <template x-for="item in filters" :key="item.value">
                <button type="button" @click="filter = item.value" class="rounded-full px-5 py-2.5 text-sm font-bold transition"
                    :class="filter === item.value ? 'bg-[#211f1b] text-white' : 'border border-[#211f1b]/10 bg-white text-[#211f1b] hover:border-[#b08a4a] hover:text-[#b08a4a]'"
                    x-text="item.label"></button>
            </template>
        </div>

        <template x-if="loading">
            <div class="rounded-2xl border border-[#211f1b]/10 bg-white p-10 text-center shadow-sm">
                <p class="text-sm text-[#756f64]">Reservierungen werden geladen...</p>
            </div>
        </template>

        <template x-if="!loading && filtered.length === 0">
            <div class="rounded-2xl border border-[#211f1b]/10 bg-white p-12 text-center shadow-sm">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[#e9e2d5] text-2xl">📅</div>
                <h2 class="mt-5 text-2xl font-bold">Keine Reservierungen</h2>
                <p class="mt-2 text-sm text-[#756f64]">Für den ausgewählten Zeitraum wurden keine Reservierungen gefunden.</p>
            </div>
        </template>

        <template x-if="!loading && filtered.length > 0">
            <div class="space-y-5">
                <template x-for="reservation in filtered" :key="reservation.id">
                    <article class="rounded-2xl border border-[#211f1b]/10 bg-white p-6 shadow-sm">
                        <div class="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-3">
                                    <div><h2 class="text-2xl font-bold" x-text="`${reservation.firstName} ${reservation.lastName}`"></h2></div>
                                    <span class="rounded-full px-3 py-1 text-xs font-bold" :class="statusClass(reservation.status)" x-text="statusLabels[reservation.status]"></span>
                                </div>

                                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                                    <div class="rounded-xl bg-[#f5f1e8] p-4">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">Datum</p>
                                        <p class="mt-1 font-bold capitalize" x-text="formatDate(reservation.reservationDate)"></p>
                                    </div>
                                    <div class="rounded-xl bg-[#f5f1e8] p-4">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">Uhrzeit</p>
                                        <p class="mt-1 text-lg font-bold" x-text="`${reservation.reservationTime} Uhr`"></p>
                                    </div>
                                    <div class="rounded-xl bg-[#f5f1e8] p-4">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">Personen</p>
                                        <p class="mt-1 text-lg font-bold" x-text="`${reservation.guests} ${reservation.guests === 1 ? 'Person' : 'Personen'}`"></p>
                                    </div>
                                </div>

                                <div class="mt-5 grid gap-3 sm:grid-cols-2">
                                    <a :href="`tel:${reservation.phone}`" class="rounded-xl border border-[#211f1b]/10 px-4 py-3 transition hover:border-[#b08a4a] hover:bg-[#f5f1e8]">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">Telefon</p>
                                        <p class="mt-1 font-semibold" x-text="reservation.phone"></p>
                                    </a>
                                    <a :href="`mailto:${reservation.email}`" class="rounded-xl border border-[#211f1b]/10 px-4 py-3 transition hover:border-[#b08a4a] hover:bg-[#f5f1e8]">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">E-Mail</p>
                                        <p class="mt-1 break-all font-semibold" x-text="reservation.email"></p>
                                    </a>
                                </div>

                                <template x-if="reservation.message">
                                    <div class="mt-5 rounded-xl bg-[#f5f1e8] p-4">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#756f64]">Nachricht</p>
                                        <p class="mt-2 whitespace-pre-wrap text-sm leading-6" x-text="reservation.message"></p>
                                    </div>
                                </template>
                            </div>

                            <div class="flex w-full flex-col gap-3 lg:w-56">
                                <div>
                                    <label :for="`status-${reservation.id}`" class="mb-2 block text-xs font-semibold uppercase tracking-wide text-[#756f64]">Status</label>
                                    <select :id="`status-${reservation.id}`" x-effect="$el.value = reservation.status"
                                        @change="updateStatus(reservation.id, $event.target.value)"
                                        :disabled="updatingId === reservation.id || deletingId === reservation.id"
                                        class="w-full rounded-xl border border-[#211f1b]/15 bg-white px-4 py-3 text-sm font-semibold outline-none transition focus:border-[#b08a4a] disabled:cursor-not-allowed disabled:opacity-50">
                                        <option value="NEW">Neu</option>
                                        <option value="CONFIRMED">Bestätigt</option>
                                        <option value="REJECTED">Abgelehnt</option>
                                        <option value="COMPLETED">Erledigt</option>
                                    </select>
                                    <template x-if="updatingId === reservation.id">
                                        <p class="mt-2 text-xs text-[#756f64]">Status wird gespeichert...</p>
                                    </template>
                                </div>

                                <div class="h-px bg-[#211f1b]/10"></div>

                                <button type="button" @click="resendConfirmation(reservation.id)"
                                    :disabled="resendingId === reservation.id || updatingId === reservation.id || deletingId === reservation.id"
                                    class="rounded-xl border border-[#211f1b]/15 px-4 py-3 text-sm font-bold text-[#211f1b] transition hover:bg-[#f5f1e8] disabled:cursor-not-allowed disabled:opacity-50"
                                    x-text="resendingId === reservation.id ? 'Wird gesendet...' : 'Bestätigung erneut senden'"></button>

                                <button type="button" @click="deleteReservation(reservation.id)"
                                    :disabled="deletingId === reservation.id || updatingId === reservation.id"
                                    class="rounded-xl border border-red-200 px-4 py-3 text-sm font-bold text-red-700 transition hover:bg-red-600 hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
                                    x-text="deletingId === reservation.id ? 'Löschen...' : 'Reservierung löschen'"></button>
                            </div>
                        </div>
                    </article>
                </template>
            </div>
        </template>
    </div>
</main>
@endsection
