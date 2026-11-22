// Gaeste - Port von app/admin/hotel/gaeste/page.tsx.
import { apiRequest, toFormValue } from './client';
import { badgeClass } from './ui';
import { STATUS_LABELS } from './bookings';
import { formatMoney } from '../money';

const URL = '/api/admin/hotel/gaeste';
const STATUS_TONE = { PENDING: 'amber', INQUIRY: 'amber', CONFIRMED: 'green', CHECKED_IN: 'green', CHECKED_OUT: 'gray', CANCELLED: 'red', NO_SHOW: 'red' };
const SORTS = [{ value: 'name', label: 'Name' }, { value: 'lastStay', label: 'Letzter Aufenthalt' }, { value: 'bookings', label: 'Anzahl Buchungen' }, { value: 'created', label: 'Neu angelegt' }];
const LEER = () => ({ id: null, firstName: '', lastName: '', email: '', phone: '', street: '', postalCode: '', city: '', countryCode: 'AT', birthDate: '', nationality: '', idDocumentType: '', idDocumentNo: '', notes: '' });

const formatDate = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${value.slice(0, 10)}T12:00:00`));

export function guestsPage() {
    return {
        data: null,
        detail: null,
        form: null,
        hotelReady: true,
        loading: true,
        busy: false,
        error: '',
        success: '',
        suche: '',
        sort: 'name',
        seite: 1,
        nurMitBuchung: false,
        nurDubletten: false,
        SORTS, STATUS_LABELS, formatMoney, formatDate, badgeClass,

        init() {
            this.laden();
            for (const key of ['suche', 'sort', 'seite', 'nurMitBuchung', 'nurDubletten']) this.$watch(key, () => this.laden());
        },

        abfragen() {
            const params = new URLSearchParams({ q: this.suche, sort: this.sort, page: String(this.seite) });
            if (this.nurMitBuchung) params.set('withBookings', 'true');
            if (this.nurDubletten) params.set('duplicates', 'true');
            return apiRequest(`${URL}?${params.toString()}`);
        },

        anwenden(result) {
            if (result.ok) {
                this.data = result.data;
                this.error = '';
            } else {
                if (/Hotel-Stammdaten/.test(result.error)) this.hotelReady = false;
                this.error = result.error;
            }
            this.loading = false;
        },

        laden() {
            return this.abfragen().then((r) => this.anwenden(r));
        },

        get gaeste() {
            return this.data?.guests ?? [];
        },

        statusBadge(status) {
            return badgeClass(STATUS_TONE[status] ?? 'neutral');
        },

        async oeffnen(id) {
            this.busy = true;
            this.error = '';
            const result = await apiRequest(`${URL}?id=${id}`);
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.detail = result.data.guest;
            this.form = null;
        },

        neu() {
            this.form = LEER();
            this.detail = null;
        },

        bearbeiten(g) {
            this.form = {
                id: g.id, firstName: g.firstName, lastName: g.lastName, email: toFormValue(g.email), phone: toFormValue(g.phone),
                street: toFormValue(g.street), postalCode: toFormValue(g.postalCode), city: toFormValue(g.city),
                countryCode: toFormValue(g.countryCode) || 'AT', birthDate: toFormValue(g.birthDate), nationality: toFormValue(g.nationality),
                idDocumentType: toFormValue(g.idDocumentType), idDocumentNo: toFormValue(g.idDocumentNo), notes: toFormValue(g.notes),
            };
        },

        bearbeitenAusDetail() {
            const g = this.detail;
            this.detail = null;
            this.bearbeiten(g);
        },

        async speichern(force = false) {
            const form = this.form;
            if (!form) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const koerper = { ...form, force };
            const result = form.id ? await apiRequest(URL, 'PATCH', koerper) : await apiRequest(URL, 'POST', koerper);
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = form.id ? 'Die Stammdaten wurden gespeichert.' : 'Der Gast wurde angelegt.';
            const id = form.id ?? result.data.id;
            this.form = null;
            await this.laden();
            await this.oeffnen(id);
        },

        resetPage(apply) {
            this.seite = 1;
            apply();
        },

        stammdaten(d) {
            return [
                ['E-Mail', d.email ?? '–'],
                ['Telefon', d.phone ?? '–'],
                ['Straße', d.street ?? '–'],
                ['PLZ / Ort', [d.postalCode, d.city].filter(Boolean).join(' ') || '–'],
                ['Land', d.countryCode ?? '–'],
                ['Geburtsdatum', d.birthDate ? formatDate(d.birthDate) : '–'],
                ['Staatsangehörigkeit', d.nationality ?? '–'],
                ['Ausweis', [d.idDocumentType, d.idDocumentNo].filter(Boolean).join(' ') || '–'],
            ];
        },

        kennzahlen(d) {
            return [
                ['Buchungen', String(d.bookings)],
                ['Gezählte Aufenthalte', String(d.stays)],
                ['Storniert', String(d.cancelled)],
                ['Nicht erschienen', String(d.noShows)],
                ['Umsatz', `${formatMoney(d.revenue)}`],
                ['Letzter Aufenthalt', d.lastStay ? formatDate(d.lastStay) : '–'],
            ];
        },
    };
}
