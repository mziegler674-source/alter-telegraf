{{-- /admin - Port von app/admin/page.tsx (Dashboard der Verwaltung). --}}
@extends('layouts.admin')

@section('content')
<main class="min-h-screen bg-[#f3eee4] text-[#211f1b]" x-data="adminDashboard">
    <header class="border-b border-[#211f1b]/10 bg-[#211f1b] text-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between px-6 py-5 lg:px-10">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-[0.35em] text-[#d8c39a]">Alter Telegraf</p>
                <h1 class="mt-1 font-serif text-2xl">Verwaltungsportal</h1>
            </div>

            <a href="/" class="rounded-full border border-white/20 px-5 py-2.5 text-xs font-semibold uppercase tracking-[0.14em] text-white/80 transition hover:border-[#d8c39a] hover:text-[#d8c39a]">Website ansehen →</a>
        </div>
    </header>

    <div class="mx-auto max-w-7xl px-6 py-10 lg:px-10 lg:py-14">
        <div class="mb-10">
            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#315c45]">Dashboard</p>
            <h2 class="mt-3 font-serif text-5xl leading-none sm:text-6xl">Willkommen zurück.</h2>
            <p class="mt-5 max-w-2xl text-base leading-7 text-[#756f64]">Verwalten Sie Reservierungen und die Inhalte des Alten Telegraf zentral über dieses Portal.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="border border-[#211f1b]/10 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#756f64]">Heute</p>
                <p class="mt-4 font-serif text-5xl" x-text="loading ? '–' : todayReservations.length">–</p>
                <p class="mt-2 text-sm text-[#756f64]">Reservierungen</p>
            </div>

            <div class="border border-[#211f1b]/10 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#756f64]">Offen</p>
                <p class="mt-4 font-serif text-5xl text-[#315c45]" x-text="loading ? '–' : newReservations.length">–</p>
                <p class="mt-2 text-sm text-[#756f64]">Neue Anfragen</p>
            </div>

            <div class="border border-[#211f1b]/10 bg-white p-6 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#756f64]">Gesamt</p>
                <p class="mt-4 font-serif text-5xl" x-text="loading ? '–' : reservations.length">–</p>
                <p class="mt-2 text-sm text-[#756f64]">Reservierungen</p>
            </div>

            <div class="border border-[#211f1b]/10 bg-[#315c45] p-6 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-[0.18em] text-[#d8c39a]">Status</p>
                <p class="mt-4 font-serif text-3xl">Alles bereit</p>
                <p class="mt-2 text-sm text-white/65">Verwaltungssystem aktiv</p>
            </div>
        </div>

        <div class="mt-10">
            <div class="mb-5">
                <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#756f64]">Verwaltung</p>
                <h3 class="mt-2 font-serif text-3xl">Inhalte &amp; Reservierungen</h3>
            </div>

            <div class="grid gap-5 lg:grid-cols-2">
                <a href="/admin/reservations" class="group relative overflow-hidden border border-[#211f1b]/10 bg-white p-8 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                    <div class="absolute right-0 top-0 h-32 w-32 translate-x-10 -translate-y-10 rounded-full bg-[#315c45]/10 transition duration-500 group-hover:scale-150"></div>
                    <div class="relative">
                        <div class="flex items-start justify-between">
                            <div class="flex h-14 w-14 items-center justify-center bg-[#315c45] text-2xl text-white">📅</div>
                            <span class="text-xl text-[#315c45] transition group-hover:translate-x-1">→</span>
                        </div>
                        <p class="mt-10 text-xs font-bold uppercase tracking-[0.25em] text-[#315c45]">Restaurant</p>
                        <h4 class="mt-2 font-serif text-4xl">Reservierungen</h4>
                        <p class="mt-4 max-w-md text-sm leading-7 text-[#756f64]">Tischreservierungen ansehen, bestätigen, ablehnen oder erledigen.</p>
                        <div class="mt-7 flex items-center gap-3">
                            <span class="rounded-full bg-[#f4ead5] px-3 py-1 text-xs font-bold text-[#8a682d]" x-text="loading ? '…' : `${newReservations.length} neu`">…</span>
                            <span class="text-sm font-semibold text-[#315c45]">Verwaltung öffnen</span>
                        </div>
                    </div>
                </a>

                <a href="/admin/tagesmenue" class="group relative overflow-hidden border border-[#211f1b]/10 bg-[#e9e2d5] p-8 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                    <div class="absolute -bottom-16 -right-16 h-48 w-48 rounded-full border border-[#315c45]/10 transition duration-500 group-hover:scale-125"></div>
                    <div class="relative">
                        <div class="flex items-start justify-between">
                            <div class="flex h-14 w-14 items-center justify-center bg-[#211f1b] text-2xl text-white">🍽️</div>
                            <span class="text-xl text-[#315c45] transition group-hover:translate-x-1">→</span>
                        </div>
                        <p class="mt-10 text-xs font-bold uppercase tracking-[0.25em] text-[#315c45]">Restaurant</p>
                        <h4 class="mt-2 font-serif text-4xl">Tagesempfehlung</h4>
                        <p class="mt-4 max-w-md text-sm leading-7 text-[#756f64]">Tagesgerichte für die einzelnen Wochentage bearbeiten, Preise festlegen und die Anzeige auf der Website steuern.</p>
                        <div class="mt-7"><span class="text-sm font-semibold text-[#315c45]">Tagesempfehlung verwalten →</span></div>
                    </div>
                </a>

                <a href="/admin/karten" class="group border border-[#211f1b]/10 bg-white p-8 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                    <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#315c45]">Restaurant</p>
                    <h4 class="mt-2 font-serif text-4xl">Unsere Karten</h4>
                    <p class="mt-4 max-w-md text-sm leading-7 text-[#756f64]">Die sieben Speisekarten als PDF austauschen. Die neue Datei ist sofort auf der Website sichtbar.</p>
                    <div class="mt-7"><span class="text-sm font-semibold text-[#315c45]">Karten verwalten →</span></div>
                </a>

                <a href="/admin/gassenverkauf" class="group border border-[#211f1b]/10 bg-white p-8 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                    <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#315c45]">Restaurant</p>
                    <h4 class="mt-2 font-serif text-4xl">Gassenverkauf</h4>
                    <p class="mt-4 max-w-md text-sm leading-7 text-[#756f64]">Eigene Karte für Speisen zum Mitnehmen. Getrennt von der Speisekarte, mit eigenen Preisen.</p>
                    <div class="mt-7"><span class="text-sm font-semibold text-[#315c45]">Gassenverkauf verwalten →</span></div>
                </a>

                <a href="/admin/hotel" class="group border border-[#211f1b]/10 bg-white p-8 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
                    <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#315c45]">Hotel</p>
                    <h4 class="mt-2 font-serif text-4xl">Hotel-PMS</h4>
                    <p class="mt-4 max-w-md text-sm leading-7 text-[#756f64]">Zimmer, Zimmerarten, Preise und künftig Buchungen und Kalender.</p>
                    <div class="mt-7"><span class="text-sm font-semibold text-[#315c45]">Hotel verwalten →</span></div>
                </a>

                <a href="/restaurant" class="group border border-[#211f1b]/10 bg-[#211f1b] p-8 text-white shadow-sm transition duration-300 hover:-translate-y-1 hover:bg-[#292721] lg:col-span-2">
                    <div class="flex flex-col gap-8 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#d8c39a]">Vorschau</p>
                            <h4 class="mt-2 font-serif text-4xl">Restaurant-Website</h4>
                            <p class="mt-4 max-w-xl text-sm leading-7 text-white/55">Öffentliche Restaurantseite ansehen und Änderungen kontrollieren.</p>
                        </div>
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full border border-[#d8c39a]/40 text-xl text-[#d8c39a] transition group-hover:translate-x-1">→</span>
                    </div>
                </a>
            </div>
        </div>

        <section class="mt-14 border-t border-[#211f1b]/10 pt-10">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.25em] text-[#756f64]">Heute</p>
                    <h3 class="mt-2 font-serif text-3xl">Kommende Reservierungen</h3>
                </div>
                <a href="/admin/reservations" class="text-sm font-bold text-[#315c45] hover:underline">Alle Reservierungen →</a>
            </div>

            <div class="mt-6 overflow-hidden border border-[#211f1b]/10 bg-white shadow-sm">
                <template x-if="loading">
                    <div class="p-8 text-center text-sm text-[#756f64]">Reservierungen werden geladen...</div>
                </template>
                <template x-if="!loading && todayReservations.length === 0">
                    <div class="p-8 text-center">
                        <p class="font-serif text-2xl">Heute keine Reservierungen</p>
                        <p class="mt-2 text-sm text-[#756f64]">Für heute sind aktuell keine Tischreservierungen eingegangen.</p>
                    </div>
                </template>
                <template x-if="!loading && todayReservations.length > 0">
                    <div class="divide-y divide-[#211f1b]/10">
                        <template x-for="reservation in upcoming" :key="reservation.id">
                            <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="flex items-center gap-5">
                                    <div class="min-w-[70px]"><p class="font-serif text-2xl" x-text="reservation.reservationTime"></p></div>
                                    <div>
                                        <p class="font-semibold" x-text="`${reservation.firstName} ${reservation.lastName}`"></p>
                                        <p class="mt-1 text-sm text-[#756f64]" x-text="`${reservation.guests} ${reservation.guests === 1 ? 'Person' : 'Personen'}`"></p>
                                    </div>
                                </div>
                                <span class="w-fit rounded-full px-3 py-1 text-xs font-bold" :class="statusClass(reservation.status)" x-text="statusLabel(reservation.status)"></span>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </section>
    </div>
</main>
@endsection
