// Buchungsstrecke /hotel/buchen - uebertragen aus app/hotel/buchen/page.tsx
// der Quelle (A @ acb5aae). Fuenf Schritte: Aufenthalt, Zimmer, Ihre Daten,
// Pruefen, Bestaetigung.
//
// Der Browser RECHNET NICHTS: Preise, Verfuegbarkeit, Rabatte, Kurtaxe und
// Stornovorschau kommen aus POST /api/hotel/verfuegbarkeit. Beim Absenden
// prueft der Server alles erneut; expectedTotal und acceptedPolicyHash
// dienen dort nur dem Vergleich.
import { postJson } from './http';
import { formatMoney } from './money';
import { FIELD_ORDER, MAX, setCountries, validateGuest } from './guest-validation';

const formatDate = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' })
    .format(new Date(`${value}T12:00:00`));

const today = () => new Date().toISOString().slice(0, 10);

const emptyGuest = () => ({
    firstName: '', lastName: '', email: '', phone: '', street: '', postalCode: '', city: '', countryCode: 'AT', message: '',
});

const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;

/** Das Angebot des Servers in die Darstellung der Zimmerkarte uebersetzen. */
const toShowcase = (offer) => ({
    roomTypeId: offer.roomTypeId,
    name: offer.name,
    shortDescription: offer.description,
    description: offer.longDescription,
    sizeSqm: offer.sizeSqm,
    persons: offer.persons,
    maxOccupancy: offer.maxOccupancy,
    images: offer.images,
    amenities: offer.amenities,
    bedTypes: offer.bedTypes.map(({ bedType, label }) => ({ bedType, label })),
    price: offer.pricePerNight,
    priceIsFrom: offer.priceVaries,
    roomsAvailable: offer.roomsAvailable,
});

// ---- Kartengarantie (components/hotel/CardGuarantee.tsx) -----------------
const STRIPE_SCRIPT = 'https://js.stripe.com/v3/';

function ladeStripe() {
    if (window.Stripe) return Promise.resolve();
    return new Promise((resolve, reject) => {
        const vorhanden = document.querySelector(`script[src="${STRIPE_SCRIPT}"]`);
        if (vorhanden) {
            vorhanden.addEventListener('load', () => resolve());
            vorhanden.addEventListener('error', () => reject(new Error('Stripe nicht erreichbar')));
            return;
        }
        const script = document.createElement('script');
        script.src = STRIPE_SCRIPT;
        script.async = true;
        script.onload = () => resolve();
        script.onerror = () => reject(new Error('Stripe nicht erreichbar'));
        document.head.appendChild(script);
    });
}

async function vorbereiten(email, name) {
    const response = await postJson('/api/hotel/zahlung/setup', { email, name });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.error ?? 'Die Kartenerfassung konnte nicht gestartet werden.');
    await ladeStripe();
    if (!window.Stripe) throw new Error('Stripe konnte nicht geladen werden.');
    const stripe = window.Stripe(data.publishableKey);
    const elements = stripe.elements({ clientSecret: data.clientSecret, paymentMethodOrder: ['card'] });
    return { stripe, elements, feld: elements.create('payment') };
}

export function bookingPage(countries) {
    setCountries(countries);

    return {
        steps: ['Aufenthalt', 'Zimmer', 'Ihre Daten', 'Prüfen', 'Bestätigung'],
        step: 1,
        stay: { checkIn: '', checkOut: '', adults: '2', children: '0' },
        breakfast: false,
        promoCode: '',
        result: null,
        roomTypeId: null,
        bedType: '',
        guest: emptyGuest(),
        terms: false,
        privacy: false,
        confirmation: null,
        detailId: null,
        galleryIndex: 0,
        busy: false,
        error: '',
        touched: {},
        showAllErrors: false,
        // Fehler je Feld aus der Antwort des Servers (details.fieldErrors).
        // Gilt, bis das Feld geaendert wird.
        serverErrors: {},
        priceNotice: '',
        // Kartengarantie: Zustand "laden" | "bereit" | "fehler"
        card: { status: 'laden', meldung: '', identitaet: null, lauf: 0 },
        karte: null,

        MAX,
        FIELD_ORDER,
        formatMoney,
        formatDate,
        today,
        plural,

        get selected() {
            return this.result?.offers.find((offer) => offer.roomTypeId === this.roomTypeId) ?? null;
        },
        get detailOffer() {
            return this.detailId === null ? null : (this.result?.offers.find((o) => o.roomTypeId === this.detailId) ?? null);
        },
        get guestErrors() {
            return validateGuest(this.guest);
        },
        get guestComplete() {
            return Object.keys(this.guestErrors).length === 0;
        },

        stepClass(index) {
            if (this.step === index + 1) return 'font-bold text-[#211f1b]';
            return this.step > index + 1 ? 'text-[#b08a4a]' : 'text-[#756f64]/50';
        },

        fehlerFuer(feld) {
            const errors = this.guestErrors;
            if ((this.showAllErrors || this.touched[feld]) && errors[feld]) return errors[feld];
            return this.serverErrors[feld] ?? null;
        },
        edit(feld, value) {
            this.guest = { ...this.guest, [feld]: value };
            if (this.serverErrors[feld]) {
                const { [feld]: _, ...rest } = this.serverErrors;
                this.serverErrors = rest;
            }
        },
        markiere(feld) {
            this.touched = { ...this.touched, [feld]: true };
        },
        fieldClass(feld) {
            return this.fehlerFuer(feld) ? 'border-red-400 focus:border-red-500' : 'border-[#211f1b]/15 focus:border-[#b08a4a]';
        },
        zeigeFehler() {
            this.showAllErrors = true;
            const erstes = FIELD_ORDER.find((feld) => this.guestErrors[feld]);
            if (!erstes) return;
            this.$nextTick(() => {
                const element = document.getElementById(erstes);
                if (element) {
                    element.scrollIntoView({ block: 'center' });
                    element.focus();
                }
            });
        },
        weiterZurPruefung() {
            if (!this.guestComplete) {
                this.zeigeFehler();
                return;
            }
            this.step = 4;
        },

        async search(withBreakfast = this.breakfast, keepSelection = false, code = this.promoCode) {
            this.busy = true;
            this.error = '';
            let response;
            let data;
            try {
                response = await postJson('/api/hotel/verfuegbarkeit', {
                    checkIn: this.stay.checkIn,
                    checkOut: this.stay.checkOut,
                    adults: Number(this.stay.adults),
                    children: Number(this.stay.children),
                    breakfast: withBreakfast,
                    promotionCode: code,
                });
                data = await response.json().catch(() => ({}));
            } catch {
                // Netzfehler: in der Quelle unbehandelt; hier eine Meldung statt Stillstand.
                this.busy = false;
                this.error = 'Die Suche ist fehlgeschlagen.';
                return;
            }
            this.busy = false;
            if (!response.ok) {
                this.error = data.error || 'Die Suche ist fehlgeschlagen.';
                return;
            }
            for (const offer of data.offers) offer.room = toShowcase(offer);
            this.result = data;
            if (!keepSelection) {
                this.roomTypeId = null;
                this.bedType = '';
            }
            this.step = 2;
        },

        chooseOffer(offer) {
            this.roomTypeId = offer.roomTypeId;
            this.bedType = offer.bedTypes.length === 1 ? offer.bedTypes[0].bedType : '';
        },
        selectOffer(offer) {
            if (offer.roomTypeId !== this.roomTypeId) {
                this.chooseOffer(offer);
                return;
            }
            if (this.bedType) this.step = 3;
        },
        openDetail(id) {
            this.detailId = id;
            this.galleryIndex = 0;
        },
        galleryStep(delta) {
            const total = this.detailOffer?.room.images.length ?? 0;
            this.galleryIndex = (this.galleryIndex + delta + total) % Math.max(total, 1);
        },
        toggleBreakfast(checked) {
            this.breakfast = checked;
            this.search(checked, true);
        },
        removeCode() {
            this.promoCode = '';
            this.search(this.breakfast, true, '');
        },

        // ---- Kartengarantie ----
        async cardInit() {
            const identitaet = this.guest.email.trim().toLowerCase();
            const name = `${this.guest.firstName} ${this.guest.lastName}`.trim();
            const lauf = ++this.card.lauf;
            this.card.status = 'laden';
            this.card.meldung = '';
            this.karte = null;
            try {
                const ergebnis = await vorbereiten(identitaet, name);
                if (lauf !== this.card.lauf) return;
                const ziel = document.querySelector('[data-karten-feld]');
                if (ziel) ergebnis.feld.mount(ziel);
                this.card.status = 'bereit';
                this.karte = {
                    confirm: async () => {
                        const abgeschickt = await ergebnis.elements.submit();
                        if (abgeschickt.error) throw new Error(abgeschickt.error.message ?? 'Bitte prüfen Sie Ihre Kartendaten.');
                        const r = await ergebnis.stripe.confirmSetup({ elements: ergebnis.elements, redirect: 'if_required' });
                        if (r.error) throw new Error(r.error.message ?? 'Die Karte konnte nicht hinterlegt werden.');
                        if (!r.setupIntent || r.setupIntent.status !== 'succeeded') {
                            throw new Error('Die Karte wurde nicht bestätigt. Bitte versuchen Sie es erneut.');
                        }
                        return r.setupIntent.id;
                    },
                };
            } catch (error) {
                if (lauf !== this.card.lauf) return;
                this.card.status = 'fehler';
                this.card.meldung = error instanceof Error ? error.message : 'Unbekannter Fehler.';
            }
        },
        cardDestroy() {
            this.card.lauf++;
            this.karte = null;
        },

        async submit() {
            this.busy = true;
            this.error = '';

            // Verlangt die Rate eine Garantie, wird die Karte zuerst
            // hinterlegt. Schlaegt das fehl, entsteht keine Buchung.
            let cardSetupRef = null;
            if (this.result?.guarantee.required) {
                if (!this.karte) {
                    this.busy = false;
                    this.error = 'Bitte warten Sie, bis das Kartenfeld geladen ist.';
                    return;
                }
                try {
                    cardSetupRef = await this.karte.confirm();
                } catch (fehler) {
                    this.busy = false;
                    this.error = fehler instanceof Error ? fehler.message : 'Die Karte wurde nicht akzeptiert.';
                    return;
                }
            }

            let response;
            let data;
            try {
                response = await postJson('/api/hotel/buchung', {
                    checkIn: this.stay.checkIn,
                    checkOut: this.stay.checkOut,
                    adults: Number(this.stay.adults),
                    children: Number(this.stay.children),
                    breakfast: this.breakfast,
                    roomTypeId: this.roomTypeId,
                    bedType: this.bedType,
                    guest: this.guest,
                    acceptedTerms: this.terms,
                    acceptedPrivacy: this.privacy,
                    cardSetupRef,
                    promotionCode: this.promoCode,
                    expectedTotal: this.selected?.totals.total ?? null,
                    acceptedPolicyHash: this.result?.cancellation?.hash ?? null,
                });
                data = await response.json().catch(() => ({}));
            } catch {
                this.busy = false;
                this.error = 'Die Buchung konnte nicht abgeschlossen werden.';
                return;
            }
            this.busy = false;

            if (!response.ok) {
                // Preis geaendert: KEINE Buchung; der Gast sieht den neuen Betrag.
                if (response.status === 409 && data?.details?.priceChanged) {
                    this.priceNotice = `Der Gesamtbetrag hat sich von ${formatMoney(data.details.expectedTotal)} auf ${formatMoney(data.details.actualTotal)} geändert. Es wurde noch nichts gebucht – bitte prüfen Sie die Übersicht und senden Sie dann erneut ab.`;
                    await this.search(this.breakfast, true);
                    this.step = 4;
                    return;
                }
                // Stornobedingungen geaendert: neu bestaetigen lassen.
                if (response.status === 409 && data?.details?.policyChanged) {
                    this.priceNotice = 'Die Stornobedingungen wurden geändert, seit sie Ihnen angezeigt wurden. Es wurde noch nichts gebucht – bitte lesen Sie den neuen Stand unten und senden Sie dann erneut ab.';
                    this.terms = false;
                    await this.search(this.breakfast, true);
                    this.step = 4;
                    return;
                }
                this.error = data.error || 'Die Buchung konnte nicht abgeschlossen werden.';
                // Abweichung (Auftrag 5.5): Beanstandet der Server ein Feld
                // (details.fieldErrors), steht die Meldung direkt am Feld -
                // dazu zurueck zu "Ihre Daten". Die Quelle zeigt nur die
                // Sammelmeldung oben.
                const fieldErrors = data?.details?.fieldErrors;
                if (fieldErrors && typeof fieldErrors === 'object' && Object.keys(fieldErrors).length > 0) {
                    this.serverErrors = fieldErrors;
                    this.step = 3;
                    const erstes = FIELD_ORDER.find((feld) => fieldErrors[feld]);
                    this.$nextTick(() => document.getElementById(erstes)?.focus());
                }
                return;
            }

            this.priceNotice = '';
            this.confirmation = data.booking;
            this.step = 5;
        },

        // ---- Anzeige-Hilfen (Texte wie in der Quelle) ----
        stayLine() {
            const r = this.result;
            return `${formatDate(r.checkIn)} bis ${formatDate(r.checkOut)} · ${plural(r.nights, 'Nacht', 'Nächte')} · ${plural(r.persons, 'Person', 'Personen')}`;
        },
        summaryRows() {
            const r = this.result;
            const s = this.selected;
            return [
                ['Anreise', formatDate(r.checkIn)],
                ['Abreise', formatDate(r.checkOut)],
                ['Nächte', String(s.totals.nights)],
                ['Gäste', `${r.adults} ${r.adults === 1 ? 'Erwachsener' : 'Erwachsene'}${r.children > 0 ? `, ${r.children} Kind(er)` : ''}`],
                ['Zimmer', s.name],
                ['Bettart', s.bedTypes.find((b) => b.bedType === this.bedType)?.label ?? '–'],
                ['Frühstück', this.breakfast ? 'ja' : 'nein'],
                ['Gast', `${this.guest.firstName} ${this.guest.lastName}`],
                ['E-Mail', this.guest.email],
            ];
        },
        nightPriceSummary() {
            const s = this.selected;
            return s.priceVaries
                ? `Preis je Übernachtung (${formatMoney(s.pricePerNight)} bis ${formatMoney(s.pricePerNightMax)})`
                : `Preis je Übernachtung (${formatMoney(s.pricePerNight)} pro Nacht)`;
        },
        discountLabel() {
            const s = this.selected;
            return `Rabatt${s.totals.discountName ? ` – ${s.totals.discountName}` : ''}${s.totals.discountPercent > 0 ? ` (${s.totals.discountPercent} %)` : ''}${s.promotion?.source === 'CODE' ? ' · Aktionscode' : ''}`;
        },
        cityTaxLine() {
            const c = this.selected.cityTax;
            return c.mixed
                ? c.bands.map((band) => `${formatMoney(band.rate)} pro Person und Nacht für ${plural(band.nights, 'Nacht', 'Nächte')}`).join(' · ')
                : `${formatMoney(c.bands[0]?.rate ?? '0')} pro Person und Nacht · ${plural(c.persons, 'Person', 'Personen')} · ${plural(c.nights, 'Nacht', 'Nächte')}`;
        },
        confirmationRows() {
            const c = this.confirmation;
            return [
                ['Gast', `${c.guest.firstName} ${c.guest.lastName}`],
                ['Aufenthalt', `${formatDate(c.checkIn)} – ${formatDate(c.checkOut)} (${plural(c.nights, 'Nacht', 'Nächte')})`],
                ['Zimmer', c.roomTypeName],
                ['Bettart', c.bedTypeLabel],
                ['Frühstück', c.breakfast ? 'ja' : 'nein'],
                ['Gesamtpreis', formatMoney(c.totals.total)],
                ['Zahlung', 'vor Ort im Hotel'],
                ['Status', c.status === 'PENDING' ? 'in Prüfung' : c.status],
            ];
        },
    };
}
