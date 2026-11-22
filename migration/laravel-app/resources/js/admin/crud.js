// Gemeinsames Muster der Hotelseiten der Quelle: Liste laden (applyResult),
// Aktion ausfuehren (run) mit Meldung und Neuladen. Jede Seite ergaenzt
// ihre Felder und Aktionen.
import { apiRequest } from './client';

export function crud(url, apply) {
    return {
        loading: true,
        busy: false,
        error: '',
        success: '',

        init() {
            apiRequest(url).then((r) => this.applyResult(r));
        },

        applyResult(result) {
            if (result.ok) apply.call(this, result.data);
            else this.error = result.error;
            this.loading = false;
        },

        async load() {
            this.applyResult(await apiRequest(url));
        },

        async run(action, message) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await action();
            this.busy = false;
            if (!result.ok) {
                this.error = result.error ?? 'Die Aktion ist fehlgeschlagen.';
                return false;
            }
            this.success = typeof message === 'function' ? message(result) : message;
            await this.load();
            return true;
        },
    };
}

/** slugify aus lib/hotel/constants.ts */
export function slugify(value) {
    return value
        .toLowerCase()
        .replace(/ä/g, 'ae')
        .replace(/ö/g, 'oe')
        .replace(/ü/g, 'ue')
        .replace(/ß/g, 'ss')
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}

export const PRICING_MODES = ['PER_ROOM', 'PER_PERSON'];
export const PRICING_MODE_LABELS = { PER_ROOM: 'Pro Zimmer', PER_PERSON: 'Pro Person' };
export const ROOM_STATUSES = ['CLEAN', 'DIRTY', 'INSPECTED', 'OUT_OF_SERVICE'];
export const ROOM_STATUS_LABELS = { CLEAN: 'Sauber', DIRTY: 'Zu reinigen', INSPECTED: 'Kontrolliert', OUT_OF_SERVICE: 'Außer Betrieb' };
