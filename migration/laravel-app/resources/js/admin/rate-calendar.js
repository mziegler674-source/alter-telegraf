// Preiskalender - Port von app/admin/hotel/preiskalender/page.tsx.
// Geaendert wird nie direkt: erst Vorschau (serverseitig berechnet), dann Speichern.
import { apiRequest } from './client';
import { badgeClass } from './ui';
import { formatAmount, formatMoney } from '../money';

const URL = '/api/admin/hotel/preiskalender';

export const PRICE_SOURCE_LABELS = { BASE: 'Grundpreis', DATE: 'Individuell' };
export const WEEKDAYS = [
    { value: 1, short: 'Mo', label: 'Montag' },
    { value: 2, short: 'Di', label: 'Dienstag' },
    { value: 3, short: 'Mi', label: 'Mittwoch' },
    { value: 4, short: 'Do', label: 'Donnerstag' },
    { value: 5, short: 'Fr', label: 'Freitag' },
    { value: 6, short: 'Sa', label: 'Samstag' },
    { value: 0, short: 'So', label: 'Sonntag' },
];
const MODE_LABELS = { SET: 'Festen Preis setzen', PERCENT: 'Prozentual ändern', DELTA: 'Festen Betrag ändern', RESET: 'Grundpreis wiederherstellen' };
const MODE_HINTS = {
    SET: 'Dieser Preis gilt dann für jede ausgewählte Nacht.',
    PERCENT: 'Zum Beispiel 15 für +15 % oder −10 für einen Abschlag.',
    DELTA: 'Zum Beispiel 20 für +20,00 € oder −10 für 10,00 € weniger.',
    RESET: 'Entfernt den individuellen Tagespreis. Danach gilt wieder der Grundpreis.',
};
const ANSICHTEN = [{ value: 1, label: 'Tag' }, { value: 7, label: 'Woche' }, { value: 14, label: '14 Tage' }, { value: 31, label: 'Monat' }];

export const formatDay = (iso) => new Intl.DateTimeFormat('de-AT', { weekday: 'short', day: '2-digit', month: '2-digit', timeZone: 'UTC' }).format(new Date(`${iso}T12:00:00Z`));
export const formatDateLong = (iso) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${iso}T12:00:00Z`));
export function plusTage(iso, tage) {
    const d = new Date(`${iso}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + tage);
    return d.toISOString().slice(0, 10);
}
const istWochenende = (iso) => {
    const t = new Date(`${iso}T12:00:00Z`).getUTCDay();
    return t === 0 || t === 6;
};

export function rateCalendarPage() {
    return {
        data: null,
        preview: null,
        hotelReady: true,
        loading: true,
        busy: false,
        error: '',
        success: '',
        from: '',
        days: 31,
        roomTypeId: null,
        occupancy: null,
        form: null,
        MODE_LABELS,
        MODE_HINTS,
        ANSICHTEN,
        WEEKDAYS,
        PRICE_SOURCE_LABELS,
        formatMoney,
        formatDay,
        formatDateLong,
        badgeClass,
        plusTage,

        init() {
            this.abfragen().then((r) => this.anwenden(r));
            // Wie useEffect([from, days]): jede Aenderung laedt neu.
            this.$watch('from', () => this.neuLaden());
            this.$watch('days', () => this.neuLaden());
        },

        anwenden(result) {
            if (result.ok) {
                this.data = result.data;
                this.from = this.from || result.data.range.from;
                const bisher = this.roomTypeId;
                this.roomTypeId = bisher !== null && result.data.rows.some((z) => z.roomTypeId === bisher)
                    ? bisher
                    : (result.data.rows.find((z) => z.active)?.roomTypeId ?? null);
                this.error = '';
            } else {
                if (/Hotel-Stammdaten|Rate Plan/.test(result.error)) this.hotelReady = false;
                this.error = result.error;
            }
            this.loading = false;
        },

        abfragen() {
            const params = new URLSearchParams({ days: String(this.days) });
            if (this.from) params.set('from', this.from);
            return apiRequest(`${URL}?${params.toString()}`);
        },

        async neuLaden() {
            this.anwenden(await this.abfragen());
        },

        get zeile() {
            return this.data?.rows.find((e) => e.roomTypeId === this.roomTypeId) ?? null;
        },

        get occupancyGewaehlt() {
            const z = this.zeile;
            if (this.occupancy !== null && z?.occupancies.some((e) => e.occupancy === this.occupancy)) return this.occupancy;
            return z?.occupancies.find((e) => e.occupancy === z.standardOccupancy)?.occupancy ?? z?.occupancies[0]?.occupancy ?? null;
        },

        get belegung() {
            return this.zeile?.occupancies.find((e) => e.occupancy === this.occupancyGewaehlt) ?? null;
        },

        get legendText() {
            const b = this.belegung;
            return `Rate Plan: ${this.data.ratePlan.name}${b?.basePrice ? ` · Grundpreis ${formatMoney(b.basePrice)}` : ' · kein Grundpreis hinterlegt'}`;
        },

        verfuegbar(date) {
            return this.zeile.availability.find((e) => e.date === date);
        },

        tagLabel(tag) {
            const v = this.verfuegbar(tag.date);
            return `${formatDateLong(tag.date)}: ${tag.price ? formatMoney(tag.price) : 'kein Preis'}, ${tag.source ? PRICE_SOURCE_LABELS[tag.source] : 'nicht bepreist'}${v?.soldOut ? ', ausgebucht' : ''}`;
        },

        tagClass(tag) {
            const individuell = tag.source === 'DATE';
            const heute = tag.date === this.data?.today;
            return `${individuell ? 'border-2 border-[#b08a4a] bg-[#f4ead5]' : istWochenende(tag.date) ? 'border-[#211f1b]/15 bg-[#f5f1e8]' : 'border-[#211f1b]/10 bg-white'} ${heute ? 'ring-2 ring-[#315c45]/40' : ''}`;
        },

        async vorschau(naechster) {
            if (this.roomTypeId === null || this.occupancyGewaehlt === null) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'POST', {
                action: 'preview', ...naechster, weekdays: [...naechster.weekdays], value: naechster.value.replace(',', '.'),
                roomTypeId: this.roomTypeId, occupancy: this.occupancyGewaehlt,
            });
            this.busy = false;
            if (!result.ok) {
                this.preview = null;
                this.error = result.error;
                return;
            }
            this.preview = result.data;
        },

        async speichern() {
            const form = this.form;
            if (!form || this.roomTypeId === null || this.occupancyGewaehlt === null) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'POST', {
                action: 'apply', ...form, weekdays: [...form.weekdays], value: form.value.replace(',', '.'),
                roomTypeId: this.roomTypeId, occupancy: this.occupancyGewaehlt,
            });
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = result.data.note ?? `${result.data.applied} ${result.data.applied === 1 ? 'Tag' : 'Tage'} gespeichert.`;
            this.preview = null;
            this.form = null;
            await this.neuLaden();
        },

        tagBearbeiten(tag) {
            const naechster = {
                mode: 'SET',
                value: tag.price ? formatAmount(tag.price).replace(/\./g, '').replace(',', '.') : '',
                from: tag.date,
                to: tag.date,
                weekdays: [],
            };
            this.form = naechster;
            this.vorschau(naechster);
        },

        formSetzen(teil) {
            const basis = this.form ?? { mode: 'SET', value: '', from: this.data?.range.from ?? '', to: this.data?.range.to ?? '', weekdays: [] };
            this.form = { ...basis, ...teil };
            this.preview = null;
        },

        toggleWeekday(value) {
            const current = this.form?.weekdays ?? [];
            this.formSetzen({ weekdays: current.includes(value) ? current.filter((w) => w !== value) : [...current, value] });
        },

        get valueLabel() {
            return this.form?.mode === 'PERCENT' ? 'Prozent' : this.form?.mode === 'DELTA' ? 'Betrag in Euro' : 'Preis in Euro';
        },

        get previewStats() {
            const p = this.preview;
            const s = p.summary;
            return [
                ['Zimmerart', `${p.roomTypeName}, ${p.occupancy} Pers.`],
                ['Betroffene Tage', String(s.days)],
                ['Davon geändert', String(s.changedDays)],
                ['Neuer Preis', s.min === null ? '–' : s.min === s.max ? formatMoney(s.min) : `${formatMoney(s.min)} bis ${formatMoney(s.max)}`],
            ];
        },
    };
}
