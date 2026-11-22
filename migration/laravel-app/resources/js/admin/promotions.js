// Promotions - Port von app/admin/hotel/promotions/page.tsx.
// Die Vorschau rechnet nicht selbst: der Server nutzt dieselbe Funktion wie die Buchung.
import { apiRequest, toFormValue } from './client';
import { badgeClass } from './ui';
import { formatMoney, formatMoneyCents } from '../money';

const URL = '/api/admin/hotel/promotions';

export const PROMOTION_TYPES = ['BASIC', 'EARLY_BOOKER', 'LAST_MINUTE'];
export const PROMOTION_TYPE_LABELS = { BASIC: 'Standard', EARLY_BOOKER: 'Frühbucher', LAST_MINUTE: 'Last Minute' };
export const PROMOTION_CHANNELS = ['PUBLIC', 'MOBILE'];
export const PROMOTION_CHANNEL_LABELS = { PUBLIC: 'Website', MOBILE: 'Mobil' };

const LEER = () => ({
    id: null, code: '', name: '', description: '', type: 'BASIC', channel: 'PUBLIC', active: true, requiresCode: false,
    discountKind: 'PERCENT', discountPercent: '10', discountAmount: '', bookingFrom: '', bookingTo: '', stayFrom: '', arrivalTo: '',
    departureFrom: '', stayTo: '', minStayNights: '', maxStayNights: '', earlyBookerDays: '', lastMinuteDays: '', roomTypeIds: [], ratePlanIds: [],
});

const formatDate = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${value}T12:00:00`));

function plusTage(iso, tage) {
    const d = new Date(`${iso}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + tage);
    return d.toISOString().slice(0, 10);
}

export function promotionsPage() {
    return {
        data: null,
        form: null,
        preview: null,
        hotelReady: true,
        loading: true,
        busy: false,
        error: '',
        success: '',
        probe: { checkIn: '', checkOut: '', adults: '2', children: '0', breakfast: false, bookedOn: '', promotionCode: '' },
        PROMOTION_TYPES,
        PROMOTION_TYPE_LABELS,
        PROMOTION_CHANNEL_LABELS,
        formatMoney,
        formatMoneyCents,
        formatDate,
        badgeClass,

        init() {
            this.abfragen().then((r) => this.anwenden(r));
        },

        abfragen() {
            return apiRequest(URL);
        },

        anwenden(result) {
            if (result.ok) {
                this.data = result.data;
                if (!this.probe.checkIn) {
                    this.probe = { ...this.probe, checkIn: plusTage(result.data.today, 30), checkOut: plusTage(result.data.today, 33), bookedOn: result.data.today };
                }
            } else {
                if (/Hotel-Stammdaten/.test(result.error)) this.hotelReady = false;
                this.error = result.error;
            }
            this.loading = false;
        },

        async neuLaden() {
            this.anwenden(await this.abfragen());
        },

        get promotions() {
            return this.data?.promotions ?? [];
        },

        typLabel(code) {
            return PROMOTION_TYPE_LABELS[code] ?? code;
        },

        neu() {
            this.form = LEER();
        },

        bearbeiten(p) {
            const hatBetrag = Number(p.discountPercent) === 0 && p.discountAmount;
            this.form = {
                id: p.id, code: p.code, name: p.name, description: toFormValue(p.description), type: p.type, channel: p.channel,
                active: p.active, requiresCode: p.requiresCode, discountKind: hatBetrag ? 'AMOUNT' : 'PERCENT',
                discountPercent: hatBetrag ? '' : String(Number(p.discountPercent)),
                discountAmount: hatBetrag ? String(Number(p.discountAmount)) : '',
                bookingFrom: toFormValue(p.bookingFrom), bookingTo: toFormValue(p.bookingTo), stayFrom: toFormValue(p.stayFrom),
                arrivalTo: toFormValue(p.arrivalTo), departureFrom: toFormValue(p.departureFrom), stayTo: toFormValue(p.stayTo),
                minStayNights: toFormValue(p.minStayNights), maxStayNights: toFormValue(p.maxStayNights),
                earlyBookerDays: toFormValue(p.earlyBookerDays), lastMinuteDays: toFormValue(p.lastMinuteDays),
                roomTypeIds: [...p.roomTypeIds], ratePlanIds: [...p.ratePlanIds],
            };
        },

        toggleId(key, id, checked) {
            this.form = { ...this.form, [key]: checked ? [...this.form[key], id] : this.form[key].filter((x) => x !== id) };
        },

        async speichern() {
            const form = this.form;
            if (!form) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const koerper = {
                ...form, roomTypeIds: [...form.roomTypeIds], ratePlanIds: [...form.ratePlanIds],
                discountPercent: form.discountKind === 'PERCENT' ? form.discountPercent : '0',
                discountAmount: form.discountKind === 'AMOUNT' ? form.discountAmount : '',
            };
            const result = form.id ? await apiRequest(URL, 'PATCH', koerper) : await apiRequest(URL, 'POST', koerper);
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = form.id ? 'Die Aktion wurde gespeichert.' : 'Die Aktion wurde angelegt.';
            this.form = null;
            await this.neuLaden();
            await this.vorschauLaden();
        },

        async umschalten(p) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'PATCH', { id: p.id, action: 'toggle', active: !p.active });
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = `„${p.name}“ ist jetzt ${p.active ? 'deaktiviert' : 'aktiv'}.`;
            await this.neuLaden();
            await this.vorschauLaden();
        },

        async entfernen(p) {
            if (!window.confirm(`Aktion „${p.name}“ wirklich löschen?`)) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'DELETE', { id: p.id });
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = 'Die Aktion wurde gelöscht. Bestätigte Buchungen behalten ihren Preis.';
            await this.neuLaden();
            await this.vorschauLaden();
        },

        async vorschauLaden() {
            const probe = { ...this.probe };
            if (!probe.checkIn || !probe.checkOut) return;
            const result = await apiRequest(URL, 'POST', { action: 'preview', ...probe, adults: Number(probe.adults), children: Number(probe.children) });
            if (result.ok) {
                this.preview = result.data;
            } else {
                this.preview = null;
                this.error = result.error;
            }
        },

        get stayLine() {
            const s = this.preview.stay;
            return `${s.nights} Nächte · ${s.persons} Person(en) · ${s.breakfast ? 'mit' : 'ohne'} Frühstück · Rate Plan ${this.preview.ratePlan.name} · gebucht am ${formatDate(s.bookedOn)}`;
        },

        discountLabel(z) {
            return `Rabatt${z.totals.discountName ? ` – ${z.totals.discountName}` : ''}${z.totals.discountPercent > 0 ? ` (${z.totals.discountPercent} %)` : ''}`;
        },

        codeClass(z) {
            const s = z.promotionCode.status;
            return s === 'APPLIED' ? 'font-semibold text-[#315c45]' : s === 'OUTPERFORMED' ? 'text-[#8a682d]' : 'text-red-700';
        },

        codeText(z) {
            return `Code „${z.promotionCode.code}“: ${z.promotionCode.status === 'APPLIED' ? 'angewendet' : z.promotionCode.reason}`;
        },
    };
}
