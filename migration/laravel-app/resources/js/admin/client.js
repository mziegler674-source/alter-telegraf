// apiRequest aus lib/hotel/client.ts der Quelle - gleiche Ergebnisform
// { ok, data } | { ok: false, error }, gleiche Meldungen. Zusaetzlich das
// CSRF-Token der Sitzung (die Quelle kennt keins).
import { api } from '../http';

export async function apiRequest(url, method = 'GET', body) {
    try {
        const response = await api(url, { method, body });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            return { ok: false, error: data.error || 'Die Aktion konnte nicht ausgeführt werden.' };
        }
        return { ok: true, data };
    } catch {
        return { ok: false, error: 'Die Verbindung zum Server ist fehlgeschlagen.' };
    }
}

export function toFormValue(value) {
    return value === null || value === undefined ? '' : String(value);
}

/** Temporal.PlainTime wird als "16:00:00" serialisiert. */
export function toTimeValue(value) {
    return value ? value.slice(0, 5) : '';
}
