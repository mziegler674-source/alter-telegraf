// Hotel-Stammdaten - Port von app/admin/hotel/einstellungen/page.tsx.
import { api } from '../http';
import { apiRequest, toFormValue, toTimeValue } from './client';

export const ALTER_TELEGRAF_DEFAULTS = {
    name: 'Hotel Alter Telegraf',
    slug: 'alter-telegraf',
    legalName: '',
    vatId: '',
    street: 'Grabenstraße 12',
    postalCode: '8010',
    city: 'Graz',
    countryCode: 'AT',
    phone: '+43 316 686558',
    fax: '',
    email: 'hotel@altertelegraf.at',
    timezone: 'Europe/Vienna',
    currency: 'EUR',
    checkInFrom: '16:00',
    checkOutUntil: '12:00',
    receptionFrom: '08:00',
    receptionUntil: '22:00',
};

const TIME_KEYS = ['checkInFrom', 'checkOutUntil', 'receptionFrom', 'receptionUntil'];

function toForm(hotel) {
    const form = { ...ALTER_TELEGRAF_DEFAULTS };
    for (const key of Object.keys(form)) {
        form[key] = TIME_KEYS.includes(key) ? toTimeValue(hotel[key]) : toFormValue(hotel[key]);
    }
    return form;
}

export function hotelSettings() {
    return {
        form: { ...ALTER_TELEGRAF_DEFAULTS },
        exists: false,
        loading: true,
        saving: false,
        error: '',
        success: '',

        init() {
            apiRequest('/api/admin/hotel/einstellungen').then((result) => {
                if (!result.ok) this.error = result.error;
                else if (result.data.hotel) {
                    this.form = toForm(result.data.hotel);
                    this.exists = true;
                }
                this.loading = false;
            });
        },

        async handleSave() {
            this.saving = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest('/api/admin/hotel/einstellungen', 'PUT', { ...this.form });
            this.saving = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            if (result.data.hotel) this.form = toForm(result.data.hotel);
            this.exists = true;
            this.success = result.data.created ? 'Hotel-Stammdaten wurden angelegt.' : 'Änderungen wurden gespeichert.';
        },
    };
}

/** components/LogoutButton.tsx */
export function logoutButton() {
    return {
        loading: false,
        async logout() {
            this.loading = true;
            await api('/api/auth/logout', { method: 'POST' });
            window.location.href = '/login';
        },
    };
}
