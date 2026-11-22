{{--
    Buchungsstrecke - uebertragen aus app/hotel/buchen/page.tsx und
    layout.tsx der Quelle. Logik in resources/js/booking.js (Alpine).
    In der Quelle eine reine Client-Seite: Ausser Navigation und Fuss
    entsteht alles im Browser. Geprueft im Browsertest gegen das Original
    (tests/Browser/booking-flow.mjs).
--}}
@extends('layouts.base')

@section('title', 'Zimmer buchen')
@section('description', 'Zimmer im Alter Telegraf in Graz direkt online buchen: freie Termine prüfen, Preis sehen, verbindlich buchen.')
@section('canonical', '/hotel/buchen')
@section('robots', 'noindex, follow')

@php
    $input = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-white px-4 py-3 text-[#211f1b] outline-none transition focus:border-[#b08a4a]';
    $field = 'mt-2 w-full rounded-xl border bg-white px-4 py-3.5 text-base outline-none transition focus:ring-2 focus:ring-[#b08a4a]/40';
    $countries = \App\Domain\Hotel\Countries::LIST;
    // GuestField der Quelle: id, Beschriftung, Typ, autocomplete, inputmode, maxLength-Schluessel, Platzhalter, Zusatzklasse
    $text = fn ($id, $label, $type, $auto, $mode, $max, $ph = null, $extra = '') => compact('id', 'label', 'type', 'auto', 'mode', 'max', 'ph', 'extra');
@endphp

@section('body')
<div class="min-h-screen bg-[#f5f1e8] text-[#211f1b]">
    <x-navbar section="hotel" tone="dunkel" />

    <main class="mx-auto max-w-3xl px-6 pb-24 pt-32 lg:pt-40" x-data="bookingPage(@js($countries))" data-parity-skip="booking">
        <div class="flex items-center gap-4">
            <span class="h-px w-12 bg-[#b08a4a]"></span>
            <p class="text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Hotel Alter Telegraf</p>
        </div>

        <h1 class="mt-6 font-serif text-4xl leading-tight sm:text-5xl">Zimmer<br><span class="italic text-[#b08a4a]">buchen.</span></h1>

        <ol class="mt-10 flex flex-wrap gap-x-5 gap-y-2 border-b border-[#211f1b]/10 pb-4 text-xs uppercase tracking-[0.14em]">
            <template x-for="(label, index) in steps" :key="label">
                <li :class="stepClass(index)" x-text="`${index + 1}. ${label}`"></li>
            </template>
        </ol>

        <template x-if="error">
            <div class="mt-8 rounded-xl border border-red-200 bg-red-50 p-4 text-sm font-semibold text-red-800" x-text="error"></div>
        </template>

        {{-- ===== SCHRITT 1: Aufenthalt ===== --}}
        <template x-if="step === 1">
            <section class="mt-10">
                <div class="grid gap-5 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-sm font-bold">Anreise</span>
                        <input type="date" :min="today()" x-model="stay.checkIn" class="{{ $input }}">
                    </label>
                    <label class="block">
                        <span class="text-sm font-bold">Abreise</span>
                        <input type="date" :min="stay.checkIn || today()" x-model="stay.checkOut" class="{{ $input }}">
                    </label>
                    <label class="block">
                        <span class="text-sm font-bold">Erwachsene</span>
                        <select x-model="stay.adults" class="{{ $input }}">
                            @foreach ([1, 2, 3, 4] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
                        </select>
                    </label>
                    <label class="block">
                        <span class="text-sm font-bold">Kinder</span>
                        <select x-model="stay.children" class="{{ $input }}">
                            @foreach ([0, 1, 2, 3] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach
                        </select>
                    </label>
                </div>
                <button type="button" @click="search()" :disabled="busy || !stay.checkIn || !stay.checkOut"
                        class="mt-8 rounded-full bg-[#211f1b] px-8 py-4 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630] disabled:cursor-not-allowed disabled:opacity-50"
                        x-text="busy ? 'Suche läuft...' : 'Zimmer suchen'"></button>
            </section>
        </template>

        {{-- ===== SCHRITT 2: Zimmer ===== --}}
        <template x-if="step === 2 && result">
            <section class="mt-10">
                <p class="text-sm text-[#756f64]" x-text="stayLine()"></p>

                <template x-if="result.breakfastPricePerPersonNight">
                    <label class="mt-6 flex cursor-pointer items-start gap-3 rounded-xl border border-[#211f1b]/10 bg-white p-4">
                        <input type="checkbox" :checked="breakfast" @change="toggleBreakfast($event.target.checked)" class="mt-0.5 h-5 w-5 accent-[#b08a4a]">
                        <span>
                            <span class="block font-semibold">Frühstück hinzufügen</span>
                            <span class="mt-1 block text-sm text-[#756f64]" x-text="`${formatMoney(result.breakfastPricePerPersonNight)} pro Person und Nacht`"></span>
                        </span>
                    </label>
                </template>

                <template x-if="result.offers.length === 0">
                    <div class="mt-8 rounded-xl border border-[#211f1b]/10 bg-white p-8 text-center">
                        <p class="font-serif text-2xl">Keine Verfügbarkeit</p>
                        <p class="mt-2 text-sm text-[#756f64]">Für diesen Zeitraum und diese Personenzahl haben wir derzeit kein Zimmer frei. Rufen Sie uns gerne an: <a href="tel:+43316686558" class="underline">+43 316 686558</a>.</p>
                    </div>
                </template>

                <template x-if="result.offers.length > 0">
                    <div class="mt-8 grid gap-6 lg:grid-cols-2">
                        <template x-for="offer in result.offers" :key="offer.roomTypeId">
                            {{-- RoomCard der Quelle, mit Bettwahl und Gesamtpreis als Kinder --}}
                            <article class="flex flex-col overflow-hidden rounded-2xl border bg-white transition"
                                     :class="offer.roomTypeId === roomTypeId ? 'border-[#b08a4a] shadow-md' : 'border-[#211f1b]/10'">
                                <button type="button" @click="openDetail(offer.roomTypeId)" :aria-label="`${offer.room.name} ansehen`" class="relative aspect-[4/3] w-full overflow-hidden">
                                    <template x-if="offer.room.images[0]">
                                        <img :src="offer.room.images[0].src" :alt="offer.room.images[0].alt" class="h-full w-full object-cover transition duration-500 hover:scale-[1.03]" loading="lazy">
                                    </template>
                                    <template x-if="!offer.room.images[0]">
                                        <div class="flex h-full w-full items-center justify-center bg-[#e9e2d5]"><span class="px-6 text-center text-xs uppercase tracking-[0.3em] text-[#756f64]" x-text="offer.room.name"></span></div>
                                    </template>
                                    <template x-if="offer.room.images.length > 1">
                                        <span class="absolute bottom-3 right-3 rounded-full bg-[#211f1b]/70 px-3 py-1 text-xs text-white" x-text="`${offer.room.images.length} Fotos`"></span>
                                    </template>
                                </button>

                                <div class="flex flex-1 flex-col p-6">
                                    <h3 class="font-serif text-2xl" x-text="offer.room.name"></h3>
                                    <template x-if="offer.room.shortDescription">
                                        <p class="mt-2 text-sm leading-6 text-[#756f64]" x-text="offer.room.shortDescription"></p>
                                    </template>

                                    <div class="mt-4">@include('public.hotel.partials.js-room-facts')</div>

                                    <template x-if="offer.room.amenities.length > 0">
                                        <div class="mt-4 border-t border-[#211f1b]/10 pt-4">@include('public.hotel.partials.js-amenity-list', ['limit' => 4])</div>
                                    </template>

                                    {{-- Bettkonfiguration direkt auf der Karte --}}
                                    <template x-if="offer.bedTypes.length > 1">
                                        <fieldset class="mt-5 border-t border-[#211f1b]/10 pt-5">
                                            <legend class="text-sm font-bold">Bettkonfiguration</legend>
                                            <template x-if="offer.bedTypes.some((o) => o.bedType === 'ZWEI_EINZELBETTEN')">
                                                <p class="mt-1 text-sm text-[#315c45]">Sie bevorzugen getrennte Betten? Das ist hier möglich.</p>
                                            </template>
                                            <div class="mt-3 grid gap-2">
                                                <template x-for="option in offer.bedTypes" :key="option.bedType">
                                                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl px-4 py-3 transition"
                                                           :class="offer.roomTypeId === roomTypeId && bedType === option.bedType ? 'bg-[#e9e2d5]' : 'bg-[#f5f1e8]'">
                                                        <span class="flex items-center gap-3">
                                                            <input type="radio" :name="`bedType-${offer.roomTypeId}`" :checked="offer.roomTypeId === roomTypeId && bedType === option.bedType"
                                                                   @change="roomTypeId = offer.roomTypeId; bedType = option.bedType" class="h-4 w-4 accent-[#b08a4a]">
                                                            <span class="text-sm font-semibold" x-text="option.label"></span>
                                                        </span>
                                                        <span class="text-xs text-[#756f64]" x-text="option.roomsAvailable === 1 ? '1 Zimmer' : `${option.roomsAvailable} Zimmer`"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </fieldset>
                                    </template>
                                    <template x-if="offer.bedTypes.length === 1">
                                        <p class="mt-5 border-t border-[#211f1b]/10 pt-5 text-sm text-[#756f64]" x-text="`Bettkonfiguration: ${offer.bedTypes[0].label}`"></p>
                                    </template>

                                    <p class="mt-5 text-sm text-[#756f64]"><template x-tn="`Gesamt für ${plural(offer.totals.nights, 'Nacht', 'Nächte')}: `"></template><span class="font-bold text-[#211f1b]" x-text="formatMoney(offer.totals.total)"></span><template x-if="Number(offer.totals.discountTotal) > 0"><span class="ml-2 text-[#b08a4a]" x-text="`inkl. ${formatMoney(offer.totals.discountTotal)} Rabatt${offer.totals.discountName ? ` (${offer.totals.discountName})` : ''}`"></span></template></p>

                                    <template x-if="offer.roomTypeId === roomTypeId && !bedType">
                                        <p class="mt-2 text-sm text-[#315c45]">Bitte noch die Bettkonfiguration wählen.</p>
                                    </template>

                                    <div class="mt-auto flex flex-wrap items-end justify-between gap-4 border-t border-[#211f1b]/10 pt-5">
                                        <div>
                                            @include('public.hotel.partials.js-price')
                                            <template x-if="typeof offer.room.roomsAvailable === 'number'">
                                                <p class="mt-1 text-xs text-[#756f64]" x-text="offer.room.roomsAvailable === 1 ? 'Noch 1 Zimmer frei' : `${offer.room.roomsAvailable} Zimmer frei`"></p>
                                            </template>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" @click="openDetail(offer.roomTypeId)" class="rounded-full border border-[#211f1b]/20 px-5 py-3 text-sm font-bold uppercase tracking-wider transition hover:border-[#b08a4a]">Zimmer ansehen</button>
                                            <button type="button" @click="selectOffer(offer)" class="rounded-full bg-[#211f1b] px-5 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630]"
                                                    x-text="offer.roomTypeId === roomTypeId ? 'Weiter' : 'Auswählen'"></button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>
                </template>

                <template x-if="detailOffer">
                    @include('public.hotel.partials.js-room-detail')
                </template>

                <button type="button" @click="step = 1" class="mt-8 text-sm font-semibold text-[#756f64] hover:text-[#211f1b]">← Zeitraum ändern</button>
            </section>
        </template>

        {{-- ===== SCHRITT 3: Ihre Daten ===== --}}
        <template x-if="step === 3">
            <section class="mt-10">
                <h2 class="font-serif text-2xl">Ihre Daten</h2>
                <p class="mt-2 max-w-xl text-[#756f64]">Diese Angaben brauchen wir für Ihre Buchungsbestätigung. Mit<span aria-hidden="true"> * </span><span class="sr-only"> Sternchen </span>gekennzeichnete Felder sind erforderlich.</p>

                <template x-if="showAllErrors && !guestComplete">
                    <div role="alert" class="mt-6 rounded-xl border border-red-300 bg-red-50 p-5 text-sm text-red-800">
                        <p class="font-bold">Bitte prüfen Sie Ihre Angaben:</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            <template x-for="feld in FIELD_ORDER.filter((f) => guestErrors[f])" :key="feld">
                                <li x-text="guestErrors[feld]"></li>
                            </template>
                        </ul>
                    </div>
                </template>

                <div class="mt-6 grid gap-6 sm:grid-cols-2">
                    @include('public.hotel.partials.guest-field', $text('firstName', 'Vorname', 'text', 'given-name', null, 'name'))
                    @include('public.hotel.partials.guest-field', $text('lastName', 'Nachname', 'text', 'family-name', null, 'name'))
                    @include('public.hotel.partials.guest-field', $text('email', 'E-Mail', 'email', 'email', 'email', 'email', 'name@beispiel.at'))
                    @include('public.hotel.partials.guest-field', $text('phone', 'Telefon', 'tel', 'tel', 'tel', 'phone', '+43 664 1234567'))
                    @include('public.hotel.partials.guest-field', $text('street', 'Straße und Hausnummer', 'text', 'street-address', null, 'street', null, 'sm:col-span-2'))

                    {{-- Land --}}
                    <label class="block " for="countryCode">
                        <span class="text-sm font-bold">Land<span class="ml-1 text-[#b08a4a]" aria-hidden="true">*</span></span>
                        <select id="countryCode" name="countryCode" :value="guest.countryCode" @change="edit('countryCode', $event.target.value)" @blur="markiere('countryCode')"
                                autocomplete="country" aria-required="true" :aria-invalid="fehlerFuer('countryCode') ? 'true' : null"
                                :aria-describedby="fehlerFuer('countryCode') ? 'countryCode-fehler' : null"
                                class="{{ $field }}" :class="fieldClass('countryCode')">
                            @foreach ($countries as $land)
                                <option value="{{ $land['code'] }}" @selected($land['code'] === 'AT')>{{ $land['name'] }}</option>
                            @endforeach
                        </select>
                        <template x-if="fehlerFuer('countryCode')">
                            <span id="countryCode-fehler" role="alert" class="mt-2 block text-sm font-semibold text-red-700"><span aria-hidden="true">⚠ </span><template x-tn="fehlerFuer('countryCode')"></template></span>
                        </template>
                    </label>

                    <div class="grid gap-6 sm:grid-cols-2">
                        @include('public.hotel.partials.guest-field', $text('postalCode', 'PLZ', 'text', 'postal-code', null, 'postalCode'))
                        @include('public.hotel.partials.guest-field', $text('city', 'Ort', 'text', 'address-level2', null, 'city'))
                    </div>

                    {{-- Bemerkung (optional) --}}
                    <label class="block sm:col-span-2" for="message">
                        <span class="text-sm font-bold">Bemerkung<span class="ml-2 font-normal text-[#756f64]">optional</span></span>
                        <textarea id="message" name="message" rows="3" :value="guest.message" @input="edit('message', $event.target.value)" @blur="markiere('message')"
                                  maxlength="{{ 1000 }}" :aria-invalid="fehlerFuer('message') ? 'true' : null" :aria-describedby="fehlerFuer('message') ? 'message-fehler' : null"
                                  placeholder="Späte Anreise, Allergien, Wünsche …"
                                  class="mt-2 w-full resize-y rounded-xl border bg-white px-4 py-3.5 text-base outline-none transition focus:ring-2 focus:ring-[#b08a4a]/40" :class="fieldClass('message')"></textarea>
                        <template x-if="fehlerFuer('message')">
                            <span id="message-fehler" role="alert" class="mt-2 block text-sm font-semibold text-red-700"><span aria-hidden="true">⚠ </span><template x-tn="fehlerFuer('message')"></template></span>
                        </template>
                    </label>
                </div>

                <div class="mt-8 flex flex-wrap gap-3">
                    <button type="button" @click="step = 2" class="rounded-full border border-[#211f1b]/20 px-6 py-3 text-sm font-bold uppercase tracking-wider">Zurück</button>
                    <button type="button" @click="weiterZurPruefung()" class="rounded-full bg-[#211f1b] px-8 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#3a3630]">Weiter zur Prüfung</button>
                </div>
            </section>
        </template>

        {{-- ===== SCHRITT 4: Pruefen ===== --}}
        <template x-if="step === 4 && selected && result">
            <section class="mt-10">
                <h2 class="font-serif text-2xl">Bitte prüfen</h2>

                <dl class="mt-6 divide-y divide-[#211f1b]/10 rounded-2xl border border-[#211f1b]/10 bg-white">
                    <template x-for="[label, value] in summaryRows()" :key="label">
                        <div class="flex justify-between gap-6 px-5 py-3.5 text-sm">
                            <dt class="text-[#756f64]" x-text="label"></dt>
                            <dd class="text-right font-semibold" x-text="value"></dd>
                        </div>
                    </template>
                </dl>

                {{-- Aktionscode: vor der Preisuebersicht, damit die Wirkung direkt darunter steht --}}
                <div class="mt-6 rounded-2xl border border-[#211f1b]/10 bg-white p-5">
                    <label class="block text-sm font-semibold" for="aktionscode">Aktionscode / Rabattcode<span class="ml-2 font-normal text-[#756f64]">optional</span></label>
                    <div class="mt-3 flex flex-wrap gap-3">
                        <input id="aktionscode" :value="promoCode" @input="promoCode = $event.target.value.toUpperCase(); $event.target.value = promoCode" placeholder="z. B. HERBST2027"
                               class="min-w-0 flex-1 rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 uppercase outline-none transition focus:border-[#b08a4a]">
                        <button type="button" :disabled="busy" @click="search(breakfast, true)" class="rounded-full bg-[#211f1b] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#3a3630] disabled:opacity-50"
                                x-text="busy ? 'Prüfen …' : 'Anwenden'"></button>
                        <template x-if="promoCode">
                            <button type="button" :disabled="busy" @click="removeCode()" class="rounded-full px-4 py-3 text-sm font-bold text-[#756f64] transition hover:text-[#211f1b] disabled:opacity-50">Entfernen</button>
                        </template>
                    </div>
                    <template x-if="selected.promotionCode.status === 'APPLIED'">
                        <p class="mt-3 text-sm font-semibold text-[#315c45]" x-text="`✓ Code „${selected.promotionCode.code}“ angewendet: ${selected.totals.discountName} – Sie sparen ${formatMoney(selected.totals.discountTotal)}.`"></p>
                    </template>
                    <template x-if="selected.promotionCode.status === 'OUTPERFORMED'">
                        <p class="mt-3 text-sm text-[#8a682d]" x-text="selected.promotionCode.reason"></p>
                    </template>
                    <template x-if="selected.promotionCode.status === 'UNKNOWN' || selected.promotionCode.status === 'NOT_APPLICABLE'">
                        <p class="mt-3 text-sm text-red-700" x-text="selected.promotionCode.reason"></p>
                    </template>
                </div>

                <template x-if="priceNotice">
                    <div role="alert" class="mt-6 rounded-xl border border-[#b08a4a]/40 bg-[#f4ead5] p-5 text-sm font-semibold text-[#6b5125]" x-text="priceNotice"></div>
                </template>

                {{-- Preisuebersicht: alle Betraege vom Server --}}
                <div class="mt-6 rounded-2xl border border-[#211f1b]/10 bg-white">
                    <div class="flex justify-between px-5 py-3.5 text-sm">
                        <span class="text-[#756f64]">Zimmer<span class="ml-1 text-xs" x-text="`(${plural(selected.totals.nights, 'Nacht', 'Nächte')})`"></span></span>
                        <span class="font-semibold" x-text="formatMoney(selected.totals.roomsTotal)"></span>
                    </div>

                    <details class="border-t border-[#211f1b]/10 px-5 py-3" :open="selected.priceVaries">
                        <summary class="cursor-pointer text-sm text-[#756f64]" x-text="nightPriceSummary()"></summary>
                        <ul class="mt-3 space-y-1">
                            <template x-for="nacht in selected.nightPrices" :key="nacht.date">
                                <li class="flex justify-between text-sm">
                                    <span class="text-[#756f64]" x-text="formatDate(nacht.date)"></span>
                                    <span class="font-semibold" x-text="formatMoney(nacht.amount)"></span>
                                </li>
                            </template>
                        </ul>
                    </details>

                    <template x-if="Number(selected.totals.discountTotal) > 0">
                        <div class="flex justify-between px-5 py-3.5 text-sm text-[#b08a4a]">
                            <span x-text="discountLabel()"></span>
                            <span class="font-semibold" x-text="`− ${formatMoney(selected.totals.discountTotal)}`"></span>
                        </div>
                    </template>

                    <template x-if="breakfast">
                        <div class="flex justify-between px-5 py-3.5 text-sm">
                            <span class="text-[#756f64]">Frühstück</span>
                            <span class="font-semibold" x-text="formatMoney(selected.totals.breakfastTotal)"></span>
                        </div>
                    </template>

                    {{-- Naechtigungsabgabe: eigene Position, nie im Zimmerpreis --}}
                    <template x-if="Number(selected.totals.cityTaxTotal) > 0">
                        <div class="px-5 py-3.5 text-sm">
                            <div class="flex justify-between">
                                <span class="text-[#756f64]">Nächtigungsabgabe</span>
                                <span class="font-semibold" x-text="formatMoney(selected.totals.cityTaxTotal)"></span>
                            </div>
                            <p class="mt-1 text-xs text-[#756f64]" x-text="cityTaxLine()"></p>
                        </div>
                    </template>

                    <div class="flex justify-between border-t border-[#211f1b]/10 px-5 py-4">
                        <span class="font-bold">Gesamt</span>
                        <span class="font-serif text-xl" x-text="formatMoney(selected.totals.total)"></span>
                    </div>
                </div>

                <div class="mt-6 rounded-xl bg-[#e9e2d5] p-5 text-sm leading-6">
                    <p class="font-semibold">Zahlung vor Ort im Hotel.</p>
                    <p class="mt-1 text-[#756f64]">Ihre Buchung wird vom Hotel geprüft und anschließend bestätigt.</p>
                </div>

                {{-- Kartengarantie (CardGuarantee der Quelle) --}}
                <template x-if="result.guarantee.required">
                    <div class="mt-6 rounded-2xl border border-[#211f1b]/10 bg-white p-5" x-data="{ init() { this.cardInit() }, destroy() { this.cardDestroy() } }">
                        <p class="font-semibold">Kreditkarte als Garantie</p>
                        <p class="mt-1 text-sm leading-6 text-[#756f64]">Für diese Rate hinterlegen wir Ihre Kreditkarte als Sicherheit. Es wird jetzt nichts abgebucht. Eine Belastung erfolgt nur, wenn die oben genannten Stornobedingungen es vorsehen.</p>
                        <div data-karten-feld class="mt-4 min-h-[48px]"></div>
                        <template x-if="card.status === 'laden'">
                            <p class="mt-2 text-sm text-[#756f64]">Kartenfeld wird geladen …</p>
                        </template>
                        <template x-if="card.status === 'fehler'">
                            <p class="mt-2 text-sm text-red-700"><template x-tn="`${card.meldung} Bitte wenden Sie sich an das Hotel: `"></template><a href="tel:+43316686558" class="underline">+43 316 686558</a>.</p>
                        </template>
                        <p class="mt-3 text-xs leading-5 text-[#756f64]">Die Eingabe erfolgt in einem Feld, das Stripe Payments Europe, Ltd. bereitstellt; Ihre Kartendaten gehen direkt dorthin. Das Hotel speichert davon nur Kartenmarke und die letzten vier Ziffern – weder die vollständige Nummer noch die Prüfziffer oder das Ablaufdatum. Die Garantie endet, sobald der Aufenthalt abgewickelt ist und keine Stornogebühr mehr offen ist; Sie können die Beendigung jederzeit beim Hotel verlangen. Einzelheiten stehen in der <a href="/datenschutz" class="underline">Datenschutzerklärung</a>.</p>
                    </div>
                </template>

                <template x-if="result.cancellation">
                    <div class="mt-4 rounded-xl border border-[#b08a4a]/40 bg-white p-5 text-sm leading-6">
                        <p class="font-semibold">Stornierungsbedingungen</p>
                        {{-- Datum und Betrag kommen gerechnet vom Server --}}
                        <template x-if="selected?.cancellationPreview?.freeUntilDate">
                            <p class="mt-2 font-semibold text-[#315c45]" x-text="`Kostenfrei stornierbar bis einschließlich ${formatDate(selected.cancellationPreview.freeUntilDate)}.`"></p>
                        </template>
                        <template x-if="selected?.cancellationPreview?.feeAmount">
                            <p class="mt-1 text-[#756f64]">Bei einer Stornierung danach berechnen wir <span class="font-semibold text-[#211f1b]" x-text="formatMoney(selected.cancellationPreview.feeAmount)"></span>.</p>
                        </template>
                        <template x-if="selected?.cancellationPreview?.noShowAmount">
                            <p class="mt-1 text-[#756f64]">Bei Nichtanreise berechnen wir <span class="font-semibold text-[#211f1b]" x-text="formatMoney(selected.cancellationPreview.noShowAmount)"></span>.</p>
                        </template>
                        <ul class="mt-2 space-y-1 text-[#756f64]">
                            <template x-for="zeile in result.cancellation.text" :key="zeile">
                                <li x-text="zeile"></li>
                            </template>
                        </ul>
                    </div>
                </template>

                <div class="mt-6 grid gap-3">
                    <label class="flex cursor-pointer items-start gap-3 text-sm">
                        <input type="checkbox" x-model="terms" class="mt-0.5 h-5 w-5 accent-[#b08a4a]">
                        <span>Ich akzeptiere die <a href="/agb" target="_blank" rel="noreferrer" class="text-[#315c45] underline underline-offset-4">Allgemeinen Geschäftsbedingungen</a> und die oben genannten <a href="/stornobedingungen" target="_blank" rel="noreferrer" class="text-[#315c45] underline underline-offset-4">Stornierungsbedingungen</a>.</span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 text-sm">
                        <input type="checkbox" x-model="privacy" class="mt-0.5 h-5 w-5 accent-[#b08a4a]">
                        <span>Ich habe die <a href="/datenschutz" target="_blank" rel="noreferrer" class="text-[#315c45] underline underline-offset-4">Datenschutzerklärung</a> gelesen.</span>
                    </label>
                </div>

                <div class="mt-8 flex flex-wrap gap-3">
                    <button type="button" @click="step = 3" class="rounded-full border border-[#211f1b]/20 px-6 py-3 text-sm font-bold uppercase tracking-wider">Zurück</button>
                    <button type="button" @click="submit()" :disabled="busy || !terms || !privacy"
                            class="rounded-full bg-[#315c45] px-8 py-3 text-sm font-bold uppercase tracking-wider text-white transition hover:bg-[#264936] disabled:cursor-not-allowed disabled:opacity-50"
                            x-text="busy ? 'Wird gesendet...' : 'Buchung absenden'"></button>
                </div>
            </section>
        </template>

        {{-- ===== SCHRITT 5: Bestaetigung ===== --}}
        <template x-if="step === 5 && confirmation">
            <section class="mt-10">
                <h2 class="font-serif text-3xl">Vielen Dank für Ihre Buchung.</h2>
                <template x-if="confirmation.duplicate">
                    <p class="mt-3 text-[#756f64]">Diese Buchung bestand bereits – wir haben sie nicht doppelt angelegt. Es gilt die unten genannte Buchungsnummer.</p>
                </template>
                <template x-if="!confirmation.duplicate">
                    <p class="mt-3 text-[#756f64]">Ihre Buchung ist verbindlich bestätigt und gespeichert.</p>
                </template>
                {{-- Nur versprechen, was tatsaechlich passiert ist --}}
                <template x-if="confirmation.confirmationMail === 'SENT'">
                    <p class="mt-2 text-[#756f64]" x-text="`Die Bestätigung ist an ${confirmation.guest.email} unterwegs.`"></p>
                </template>
                <template x-if="confirmation.confirmationMail !== 'SENT'">
                    <p class="mt-2 text-[#756f64]">Bitte notieren Sie Ihre Buchungsnummer: Eine Bestätigung per E-Mail konnten wir gerade nicht verschicken. Ihre Buchung ist davon unberührt.</p>
                </template>

                <p class="mt-8 text-xs font-bold uppercase tracking-[0.25em] text-[#b08a4a]">Buchungsnummer</p>
                <p class="font-serif text-4xl" x-text="confirmation.bookingNumber" data-testid="booking-number"></p>

                <dl class="mt-8 divide-y divide-[#211f1b]/10 rounded-2xl border border-[#211f1b]/10 bg-white">
                    <template x-for="[label, value] in confirmationRows()" :key="label">
                        <div class="flex justify-between gap-6 px-5 py-3.5 text-sm">
                            <dt class="text-[#756f64]" x-text="label"></dt>
                            <dd class="text-right font-semibold" x-text="value"></dd>
                        </div>
                    </template>
                </dl>

                <template x-if="confirmation.cancellation">
                    <div class="mt-6 rounded-2xl border border-[#211f1b]/10 bg-white p-5 text-sm leading-6">
                        <p class="font-semibold">Stornierungsbedingungen für diese Buchung</p>
                        <ul class="mt-2 space-y-1 text-[#756f64]">
                            <template x-for="zeile in confirmation.cancellation.text" :key="zeile">
                                <li x-text="zeile"></li>
                            </template>
                        </ul>
                        <p class="mt-3 text-xs text-[#756f64]">Diese Bedingungen gelten unverändert für Ihre Buchung, auch wenn das Hotel seine Bedingungen später ändert.</p>
                    </div>
                </template>

                <a href="/hotel" class="mt-8 inline-block text-sm font-bold text-[#315c45] hover:underline">← Zurück zum Hotel</a>
            </section>
        </template>
    </main>

    <x-site-footer />
</div>
@endsection
