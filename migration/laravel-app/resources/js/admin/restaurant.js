// Restaurantverwaltung: Dashboard und Reservierungen.
// Port von app/admin/page.tsx und app/admin/reservations/page.tsx der Quelle
// (gleiche Abfragen, gleiche Meldungen, gleiche Filterlogik im Browser).
import { api } from '../http';
import { formatMoney } from '../money';

export const STATUS_LABELS = { NEW: 'Neu', CONFIRMED: 'Bestätigt', REJECTED: 'Abgelehnt', COMPLETED: 'Erledigt' };

export function statusClass(status) {
    return status === 'NEW'
        ? 'bg-[#f4ead5] text-[#8a682d]'
        : status === 'CONFIRMED'
            ? 'bg-green-100 text-green-700'
            : status === 'REJECTED'
                ? 'bg-red-100 text-red-700'
                : 'bg-gray-100 text-gray-600';
}

function getDateString(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function getReservationDateString(value) {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : getDateString(date);
}

function formatDate(value) {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return value;
    return new Intl.DateTimeFormat('de-AT', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
}

function getStartOfWeek(date) {
    const result = new Date(date);
    const day = result.getDay();
    const mondayOffset = day === 0 ? -6 : 1 - day;
    result.setDate(result.getDate() + mondayOffset);
    result.setHours(0, 0, 0, 0);
    return result;
}

function getEndOfWeek(date) {
    const result = getStartOfWeek(date);
    result.setDate(result.getDate() + 6);
    result.setHours(23, 59, 59, 999);
    return result;
}

async function readJson(response) {
    return response.json();
}

export function adminDashboard() {
    return {
        reservations: [],
        loading: true,

        init() {
            void Promise.resolve().then(() => this.load());
        },

        async load() {
            try {
                this.loading = true;
                const response = await api('/api/admin/reservations');
                if (!response.ok) throw new Error('Reservierungen konnten nicht geladen werden.');
                const data = await readJson(response);
                this.reservations = data.reservations || [];
            } catch (error) {
                console.error(error);
            } finally {
                this.loading = false;
            }
        },

        get today() {
            return getDateString(new Date());
        },
        get todayReservations() {
            return this.reservations.filter((r) => getReservationDateString(r.reservationDate) === this.today);
        },
        get newReservations() {
            return this.reservations.filter((r) => r.status === 'NEW');
        },
        get upcoming() {
            return [...this.todayReservations].sort((a, b) => a.reservationTime.localeCompare(b.reservationTime)).slice(0, 5);
        },
        statusClass,
        statusLabel(status) {
            return status === 'NEW' ? 'Neu' : status === 'CONFIRMED' ? 'Bestätigt' : status === 'REJECTED' ? 'Abgelehnt' : 'Erledigt';
        },
    };
}

export function adminReservations() {
    return {
        reservations: [],
        filter: 'TODAY',
        loading: true,
        error: '',
        updatingId: null,
        deletingId: null,
        resendingId: null,
        notice: '',
        filters: [
            { value: 'TODAY', label: 'Heute' },
            { value: 'TOMORROW', label: 'Morgen' },
            { value: 'WEEK', label: 'Diese Woche' },
            { value: 'ALL', label: 'Alle' },
        ],
        statusLabels: STATUS_LABELS,
        statusClass,
        formatDate,

        init() {
            void Promise.resolve().then(() => this.load());
        },

        async load() {
            try {
                this.loading = true;
                this.error = '';
                const response = await api('/api/admin/reservations');
                const data = await readJson(response);
                if (!response.ok) throw new Error(data.error || 'Die Reservierungen konnten nicht geladen werden.');
                this.reservations = data.reservations || [];
            } catch (err) {
                console.error(err);
                this.error = err instanceof Error ? err.message : 'Die Reservierungen konnten nicht geladen werden.';
            } finally {
                this.loading = false;
            }
        },

        async updateStatus(id, status) {
            try {
                this.updatingId = id;
                this.error = '';
                this.notice = '';
                const response = await api('/api/admin/reservations', { method: 'PATCH', body: { id, status } });
                const data = await readJson(response);
                if (!response.ok) throw new Error(data.error || 'Der Status konnte nicht geändert werden.');

                this.reservations = this.reservations.map((r) => (r.id === id ? { ...r, status } : r));

                if (data.mail?.status === 'SENT') {
                    this.notice = 'Die Reservierung ist bestätigt, der Gast hat die E-Mail erhalten.';
                } else if (data.mail?.status === 'SKIPPED') {
                    this.notice = 'Die Reservierung ist bestätigt. Es ist kein Mailversand eingerichtet, daher ging keine E-Mail hinaus.';
                } else if (data.mail) {
                    this.error = `Die Reservierung ist bestätigt, aber die E-Mail konnte nicht verschickt werden${data.mail.error ? ` (${data.mail.error})` : ''}. Sie können den Versand hier wiederholen.`;
                }
            } catch (err) {
                console.error(err);
                this.error = err instanceof Error ? err.message : 'Der Status konnte nicht geändert werden.';
            } finally {
                this.updatingId = null;
            }
        },

        async resendConfirmation(id) {
            try {
                this.resendingId = id;
                this.error = '';
                this.notice = '';
                const response = await api('/api/admin/reservations', { method: 'PATCH', body: { id, resend: true } });
                const data = await readJson(response);
                if (!response.ok) throw new Error(data.error || 'Die E-Mail konnte nicht verschickt werden.');

                if (data.mail?.status === 'SENT') {
                    this.notice = 'Die E-Mail wurde erneut verschickt.';
                } else if (data.mail?.status === 'SKIPPED') {
                    this.notice = 'Es ist kein Mailversand eingerichtet, daher ging keine E-Mail hinaus.';
                } else {
                    throw new Error(data.mail?.error || 'Die E-Mail konnte nicht verschickt werden.');
                }
            } catch (err) {
                console.error(err);
                this.error = err instanceof Error ? err.message : 'Die E-Mail konnte nicht verschickt werden.';
            } finally {
                this.resendingId = null;
            }
        },

        async deleteReservation(id) {
            const reservation = this.reservations.find((item) => item.id === id);
            const name = reservation ? `${reservation.firstName} ${reservation.lastName}` : 'diese Reservierung';
            const confirmed = window.confirm(
                `Möchten Sie die Reservierung von ${name} wirklich löschen?\n\n` + 'Die Reservierung wird dauerhaft aus der Datenbank entfernt.',
            );
            if (!confirmed) return;

            try {
                this.deletingId = id;
                this.error = '';
                const response = await api('/api/admin/reservations', { method: 'DELETE', body: { id } });
                const data = await readJson(response);
                if (!response.ok) throw new Error(data.error || 'Die Reservierung konnte nicht gelöscht werden.');
                this.reservations = this.reservations.filter((r) => r.id !== id);
            } catch (err) {
                console.error(err);
                this.error = err instanceof Error ? err.message : 'Die Reservierung konnte nicht gelöscht werden.';
            } finally {
                this.deletingId = null;
            }
        },

        get filtered() {
            const now = new Date();
            const today = getDateString(now);
            const t = new Date(now);
            t.setDate(t.getDate() + 1);
            const tomorrow = getDateString(t);
            const weekStart = getStartOfWeek(now);
            const weekEnd = getEndOfWeek(now);

            return this.reservations
                .filter((r) => {
                    const d = getReservationDateString(r.reservationDate);
                    if (this.filter === 'TODAY') return d === today;
                    if (this.filter === 'TOMORROW') return d === tomorrow;
                    if (this.filter === 'WEEK') {
                        const date = new Date(`${d}T12:00:00`);
                        return date >= weekStart && date <= weekEnd;
                    }
                    return true;
                })
                .sort((a, b) => {
                    const da = getReservationDateString(a.reservationDate);
                    const db = getReservationDateString(b.reservationDate);
                    if (da !== db) return da.localeCompare(db);
                    return a.reservationTime.localeCompare(b.reservationTime);
                });
        },

        get newCount() {
            return this.reservations.filter((r) => r.status === 'NEW').length;
        },
    };
}

// ---------------------------------------------------------------------------
// Tagesmenue - Port von app/admin/tagesmenue/page.tsx
// ---------------------------------------------------------------------------
export function adminDailyMenu() {
    return {
        days: ['Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'],
        selectedDay: 'Dienstag',
        dish: '',
        description: '',
        price: '',
        visible: true,
        templates: [],
        loadingTemplates: true,
        deletingId: null,
        saved: false,
        saving: false,
        error: '',
        notice: '',
        formatMoney,

        init() {
            void Promise.resolve().then(() => this.loadTemplates());
        },

        async loadTemplates() {
            try {
                this.loadingTemplates = true;
                const response = await api('/api/admin/menue-vorlagen');
                const data = await response.json();
                if (!response.ok) {
                    this.error = data.error || 'Die gespeicherten Menüs konnten nicht geladen werden.';
                    return;
                }
                this.templates = data.templates || [];
            } catch {
                this.error = 'Die gespeicherten Menüs konnten nicht geladen werden.';
            } finally {
                this.loadingTemplates = false;
            }
        },

        vorlageUebernehmen(template) {
            this.dish = template.dish;
            this.description = template.description || '';
            this.price = template.price;
            this.saved = false;
            this.error = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        async deleteTemplate(id) {
            const confirmed = window.confirm(
                'Möchten Sie dieses gespeicherte Menü wirklich löschen?\n\n' + 'Das Menü kann danach nicht mehr als Vorlage verwendet werden.',
            );
            if (!confirmed) return;

            this.deletingId = id;
            this.error = '';
            try {
                const response = await api('/api/admin/menue-vorlagen', { method: 'DELETE', body: { id } });
                const data = await response.json();
                if (!response.ok) {
                    this.error = data.error || 'Das gespeicherte Menü konnte nicht gelöscht werden.';
                    return;
                }
                this.templates = this.templates.filter((t) => t.id !== id);
            } catch {
                this.error = 'Die Verbindung zum Server ist fehlgeschlagen.';
            } finally {
                this.deletingId = null;
            }
        },

        async handleSave() {
            this.saved = false;
            this.error = '';
            this.notice = '';
            this.saving = true;
            try {
                const response = await api('/api/admin/tagesmenue', {
                    method: 'POST',
                    body: { selectedDay: this.selectedDay, dish: this.dish, description: this.description, price: this.price, visible: this.visible },
                });
                const data = await response.json();
                if (!response.ok) {
                    this.error = data.error || 'Das Tagesmenü konnte nicht gespeichert werden.';
                    return;
                }
                this.saved = true;
                this.notice = data.templateReused ? data.message ?? '' : '';
                await this.loadTemplates();
                setTimeout(() => {
                    this.saved = false;
                    this.notice = '';
                }, 4000);
            } catch {
                this.error = 'Die Verbindung zum Server ist fehlgeschlagen.';
            } finally {
                this.saving = false;
            }
        },
    };
}
