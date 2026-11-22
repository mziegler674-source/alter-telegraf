{{--
    ReservationWidget aus components/ReservationWidget.tsx der Quelle.
    Logik in resources/js/reservation.js (Alpine). Gleiche Schritte, Texte,
    Klassen. Die Termine entstehen wie in der Quelle im Browser (Datum des
    Gastes) - dieser Bereich wird deshalb im statischen Seitenvergleich
    ausgenommen (data-parity-skip) und im Browsertest geprueft.
--}}
@php
    $tile = 'border-[#211f1b]/10 bg-white text-[#211f1b] hover:border-[#b08a4a] hover:bg-[#f5f1e8]';
    $tileSelected = 'border-[#211f1b] bg-[#211f1b] text-white shadow-lg';
    $input = 'w-full rounded-xl border px-4 py-4 text-sm text-[#211f1b] outline-none transition focus:ring-2';
    $inputOk = 'border-[#211f1b]/10 focus:border-[#b08a4a] focus:ring-[#b08a4a]/20';
    $inputError = 'border-red-400 focus:border-red-500 focus:ring-red-500/20';
    $fields = [
        ['firstName', 'Vorname', 'text', 'Max', 'given-name', null],
        ['lastName', 'Nachname', 'text', 'Mustermann', 'family-name', null],
        ['email', 'E-Mail', 'email', 'max@beispiel.at', 'email', 'email'],
        ['phone', 'Telefon', 'tel', '+43 664 1234567', 'tel', 'tel'],
    ];
@endphp
<div data-parity-skip="reservation-widget" x-data="reservationWidget">
    {{-- Bestaetigung --}}
    <template x-if="submitted">
        <div class="flex min-h-[520px] flex-col items-center justify-center px-6 py-12 text-center text-[#211f1b]">
            <div class="flex h-20 w-20 items-center justify-center rounded-full bg-[#211f1b] text-3xl text-white">✓</div>
            <p class="mt-8 text-xs font-bold uppercase tracking-[0.3em] text-[#b08a4a]">Anfrage erhalten</p>
            <h3 class="mt-3 text-3xl font-semibold tracking-tight text-[#211f1b] sm:text-4xl" x-text="`Vielen Dank, ${form.firstName}!`"></h3>
            <p class="mt-5 max-w-md text-base leading-7 text-[#756f64]">Ihre Reservierungsanfrage wurde erfolgreich übermittelt. Wir melden uns schnellstmöglich bei Ihnen zur Bestätigung.</p>
            <div class="mt-8 rounded-2xl bg-[#f5f1e8] px-6 py-5 text-left">
                <p class="text-sm text-[#756f64]" x-effect="$el.lastChild.nodeValue = ' ' + dateShort()"><strong class="text-[#211f1b]">Datum:</strong> </p>
                <p class="mt-2 text-sm text-[#756f64]" x-effect="$el.lastChild.nodeValue = ' ' + form.time + ' Uhr'"><strong class="text-[#211f1b]">Uhrzeit:</strong> </p>
                <p class="mt-2 text-sm text-[#756f64]" x-effect="$el.lastChild.nodeValue = ' ' + form.guests"><strong class="text-[#211f1b]">Personen:</strong> </p>
            </div>
        </div>
    </template>

    <template x-if="!submitted">
        <div class="overflow-hidden rounded-2xl bg-white text-[#211f1b]">
            {{-- Kopf --}}
            <div class="border-b border-[#211f1b]/10 px-6 pb-5 pt-6 sm:px-8">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.25em] text-[#b08a4a]">Reservierung</p>
                        <p class="mt-1 text-sm text-[#756f64]" x-text="`Schritt ${step} von 5`"></p>
                    </div>
                    <div class="text-sm font-semibold text-[#211f1b]" x-text="Math.round((step / 5) * 100) + '%'"></div>
                </div>
                <div class="mt-5 h-1 overflow-hidden rounded-full bg-[#e9e2d5]">
                    <div class="h-full rounded-full bg-[#b08a4a] transition-all duration-500" :style="{ width: `${(step / 5) * 100}%` }"></div>
                </div>
            </div>

            <div class="px-6 py-8 sm:px-8 sm:py-10">
                {{-- Schritt 1: Datum --}}
                <template x-if="step === 1">
                    <div>
                        <h3 class="text-2xl font-semibold tracking-tight text-[#211f1b] sm:text-3xl">Wann dürfen wir Sie begrüßen?</h3>
                        <p class="mt-2 text-sm leading-6 text-[#756f64]">Wählen Sie Ihren Wunschtermin.</p>
                        <div class="mt-8 grid grid-cols-3 gap-2 sm:grid-cols-5">
                            <template x-for="d in dates" :key="d.value">
                                <button type="button" :disabled="d.closed" @click="update('date', d.value)"
                                        class="rounded-xl border px-2 py-4 text-center transition-all"
                                        :class="d.closed ? 'cursor-not-allowed border-[#211f1b]/5 bg-[#f5f1e8] text-[#756f64]/40' : (form.date === d.value ? '{{ $tileSelected }}' : '{{ $tile }}')">
                                    <span class="block text-xs font-semibold uppercase" x-text="d.dayName"></span>
                                    <span class="mt-1 block text-2xl font-semibold" x-text="d.dayNumber"></span>
                                    <span class="mt-1 block text-[10px] uppercase"
                                          :class="form.date === d.value ? 'text-white/60' : (d.closed ? 'text-[#756f64]/40' : 'text-[#756f64]')"
                                          x-text="d.closed ? 'geschlossen' : (d.holiday ? 'Feiertag' : d.monthName)"></span>
                                </button>
                            </template>
                        </div>
                        <p class="mt-5 text-xs text-[#756f64]">Montags ist unser Restaurant grundsätzlich geschlossen. An gesetzlichen Feiertagen ist eine Reservierung auch montags möglich.</p>
                        <p x-show="form.date && !isDateValid(form.date)" class="mt-3 text-sm font-medium text-red-600">Bitte wählen Sie einen gültigen Öffnungstag.</p>
                    </div>
                </template>

                {{-- Schritt 2: Uhrzeit --}}
                <template x-if="step === 2">
                    <div>
                        <h3 class="text-2xl font-semibold tracking-tight text-[#211f1b] sm:text-3xl">Welche Uhrzeit passt Ihnen?</h3>
                        <p class="mt-2 text-sm leading-6 text-[#756f64]">Wählen Sie Ihre gewünschte Ankunftszeit.</p>
                        @foreach (['Mittag' => [0, 5], 'Abend' => [5, null]] as $label => [$from, $len])
                            <div class="mt-8">
                                <p class="mb-3 text-xs font-bold uppercase tracking-[0.2em] text-[#756f64]">{{ $label }}</p>
                                <div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
                                    @foreach (array_slice(\App\Domain\Restaurant\ReservationRules::TIMES, $from, $len) as $time)
                                        <button type="button" @click="update('time', '{{ $time }}')"
                                                class="rounded-xl border px-4 py-4 text-sm font-semibold transition-all"
                                                :class="form.time === '{{ $time }}' ? '{{ $tileSelected }}' : '{{ $tile }}'">{{ $time }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </template>

                {{-- Schritt 3: Personen --}}
                <template x-if="step === 3">
                    <div>
                        <h3 class="text-2xl font-semibold tracking-tight text-[#211f1b] sm:text-3xl">Für wie viele Personen?</h3>
                        <p class="mt-2 text-sm leading-6 text-[#756f64]">Teilen Sie uns mit, wie viele Gäste Sie erwarten.</p>
                        <div class="mt-10 flex items-center justify-center gap-6">
                            <button type="button" @click="update('guests', Math.max(1, form.guests - 1))"
                                    class="flex h-14 w-14 items-center justify-center rounded-full border border-[#211f1b]/10 text-2xl text-[#211f1b] transition hover:border-[#b08a4a] hover:bg-[#f5f1e8]"
                                    aria-label="Eine Person weniger">−</button>
                            <div class="w-24 text-center">
                                <div class="text-6xl font-semibold tracking-tight text-[#211f1b]" x-text="form.guests"></div>
                                <div class="mt-1 text-xs uppercase tracking-[0.2em] text-[#756f64]" x-text="guestsLabel()"></div>
                            </div>
                            <button type="button" @click="update('guests', Math.min(20, form.guests + 1))"
                                    class="flex h-14 w-14 items-center justify-center rounded-full border border-[#211f1b]/10 text-2xl text-[#211f1b] transition hover:border-[#b08a4a] hover:bg-[#f5f1e8]"
                                    aria-label="Eine Person mehr">+</button>
                        </div>
                        <p class="mt-10 text-center text-xs leading-5 text-[#756f64]">Für größere Gruppen kontaktieren Sie uns bitte telefonisch.</p>
                    </div>
                </template>

                {{-- Schritt 4: Kontakt --}}
                <template x-if="step === 4">
                    <div>
                        <h3 class="text-2xl font-semibold tracking-tight text-[#211f1b] sm:text-3xl">Wie dürfen wir Sie erreichen?</h3>
                        <p class="mt-2 text-sm leading-6 text-[#756f64]">Wir benötigen Ihre Kontaktdaten für die Reservierungsbestätigung.</p>
                        <div class="mt-8 grid gap-4 sm:grid-cols-2">
                            @foreach ($fields as [$key, $label, $type, $placeholder, $autocomplete, $inputmode])
                                <div>
                                    <label class="mb-2 block text-xs font-bold uppercase tracking-[0.15em] text-[#756f64]">{{ $label }}</label>
                                    <input type="{{ $type }}" :value="form.{{ $key }}" @input="update('{{ $key }}', $event.target.value)"
                                           placeholder="{{ $placeholder }}" autocomplete="{{ $autocomplete }}" @if ($inputmode) inputmode="{{ $inputmode }}" @endif
                                           class="{{ $input }}" :class="showError('{{ $key }}') ? '{{ $inputError }}' : '{{ $inputOk }}'">
                                    <p x-show="showError('{{ $key }}')" class="mt-2 text-xs text-red-600" x-text="fieldError('{{ $key }}')"></p>
                                </div>
                            @endforeach
                            <div class="sm:col-span-2">
                                <label class="mb-2 block text-xs font-bold uppercase tracking-[0.15em] text-[#756f64]">Nachricht<span class="ml-2 font-normal normal-case tracking-normal">optional</span></label>
                                <textarea :value="form.message" @input="update('message', $event.target.value.slice(0, 500))"
                                          placeholder="Besondere Wünsche oder Hinweise ..." rows="3" maxlength="500"
                                          class="w-full resize-none rounded-xl border border-[#211f1b]/10 px-4 py-4 text-sm text-[#211f1b] outline-none transition focus:border-[#b08a4a] focus:ring-2 focus:ring-[#b08a4a]/20"></textarea>
                                <p class="mt-1 text-right text-[11px] text-[#756f64]" x-text="form.message.length + '/500'"></p>
                            </div>
                        </div>
                    </div>
                </template>

                {{-- Schritt 5: Uebersicht --}}
                <template x-if="step === 5">
                    <div>
                        <h3 class="text-2xl font-semibold tracking-tight text-[#211f1b] sm:text-3xl">Fast geschafft.</h3>
                        <p class="mt-2 text-sm leading-6 text-[#756f64]">Überprüfen Sie Ihre Angaben und senden Sie anschließend Ihre Reservierungsanfrage.</p>
                        <div class="mt-8 divide-y divide-[#211f1b]/10 rounded-2xl border border-[#211f1b]/10">
                            @foreach ([[1, 'Datum', 'dateLong()'], [2, 'Uhrzeit', "form.time + ' Uhr'"], [3, 'Gäste', "form.guests + ' ' + guestsLabel()"]] as [$target, $label, $expr])
                                <div class="flex items-center justify-between gap-4 px-5 py-5">
                                    <div>
                                        <p class="text-xs uppercase tracking-[0.15em] text-[#756f64]">{{ $label }}</p>
                                        <p class="mt-1 font-semibold text-[#211f1b]" x-text="{{ $expr }}"></p>
                                    </div>
                                    <button type="button" @click="step = {{ $target }}" class="text-xs font-semibold text-[#b08a4a] hover:underline">Ändern</button>
                                </div>
                            @endforeach
                            <div class="flex items-center justify-between gap-4 px-5 py-5">
                                <div>
                                    <p class="text-xs uppercase tracking-[0.15em] text-[#756f64]">Gast</p>
                                    <p class="mt-1 font-semibold text-[#211f1b]" x-text="form.firstName + ' ' + form.lastName"></p>
                                    <p class="mt-1 text-sm text-[#756f64]" x-text="form.email"></p>
                                    <p class="text-sm text-[#756f64]" x-text="form.phone"></p>
                                    <p x-show="form.message" class="mt-2 max-w-md text-sm text-[#756f64]" x-text="form.message"></p>
                                </div>
                                <button type="button" @click="step = 4" class="text-xs font-semibold text-[#b08a4a] hover:underline">Ändern</button>
                            </div>
                        </div>
                        <div class="mt-5 rounded-xl bg-[#f5f1e8] px-5 py-4 text-xs leading-5 text-[#756f64]">Ihre Anfrage wird zunächst an den Alten Telegraf übermittelt. Die Reservierung gilt erst nach Bestätigung durch unser Team als verbindlich.</div>
                        <div x-show="submitError" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-700" role="alert" x-text="submitError"></div>
                    </div>
                </template>
            </div>

            {{-- Fuss --}}
            <div class="flex items-center justify-between gap-4 border-t border-[#211f1b]/10 bg-[#faf9f6] px-6 py-5 sm:px-8">
                <button type="button" @click="previousStep()" :disabled="step === 1 || submitting"
                        class="rounded-xl px-5 py-3 text-sm font-semibold transition"
                        :class="step === 1 || submitting ? 'cursor-not-allowed text-[#756f64]/30' : 'text-[#211f1b] hover:bg-[#e9e2d5]'">Zurück</button>
                <template x-if="step < 5">
                    <button type="button" @click="nextStep()" :disabled="!canContinue()"
                            class="rounded-xl px-6 py-3 text-sm font-semibold transition"
                            :class="canContinue() ? 'bg-[#211f1b] text-white shadow-lg hover:-translate-y-0.5 hover:bg-[#302d28]' : 'cursor-not-allowed bg-[#e9e2d5] text-[#756f64]/50'">Weiter →</button>
                </template>
                <template x-if="step === 5">
                    <button type="button" @click="submit()" :disabled="submitting"
                            class="rounded-xl bg-[#211f1b] px-6 py-3 text-sm font-semibold text-white shadow-lg transition hover:-translate-y-0.5 hover:bg-[#302d28] disabled:cursor-not-allowed disabled:opacity-50"
                            x-text="submitting ? 'Wird gesendet …' : 'Anfrage senden'"></button>
                </template>
            </div>

            {{-- Hinweis statt Haekchen (wie in der Quelle) --}}
            <p class="mt-5 text-xs leading-relaxed text-[#756f64]">Ihre Angaben verwenden wir ausschließlich für diese Reservierung. Einzelheiten stehen in der
                <a href="/datenschutz#reservierung" target="_blank" rel="noreferrer" class="underline underline-offset-4 hover:text-[#315c45]">Datenschutzerklärung</a>.</p>
        </div>
    </template>
</div>
