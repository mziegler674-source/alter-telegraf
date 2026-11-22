// Vertriebskanaele - Port von app/admin/hotel/kanaele/page.tsx.
// Die Seite zeigt den Zustand so, wie die API ihn meldet; gruen nur bei "OK".
import { apiRequest, toFormValue } from './client';
import { badgeClass } from './ui';

const URL = '/api/admin/hotel/kanaele';

const ZUSTAND = {
    NOT_CONFIGURED: { kind: 'info', titel: 'Noch nicht eingerichtet', text: 'Es ist kein Vertriebskanal verbunden. Buchungen, Kalender und Verfügbarkeit arbeiten vollständig weiter – es wird nur nichts nach außen gemeldet.' },
    NO_MAPPING: { kind: 'info', titel: 'Zuordnung fehlt', text: 'Ein Kanal ist konfiguriert, aber keine Zimmerart ist bestätigt zugeordnet. Ohne bestätigte Zuordnung wird bewusst nichts übertragen und nichts übernommen.' },
    ERROR: { kind: 'error', titel: 'Fehler – Aktion nötig', text: 'Mindestens ein Auftrag ist fehlgeschlagen oder braucht eine Entscheidung. Bis dahin gilt: Der Kanal kennt den aktuellen Stand nicht.' },
    PENDING: { kind: 'info', titel: 'Übertragung ausstehend', text: 'Es warten Aufträge auf die Übertragung. Die Buchungen selbst sind gespeichert.' },
    OK: { kind: 'success', titel: 'Synchronisiert', text: 'Alle Aufträge sind bestätigt übertragen.' },
};

const JOB_TONE = { DONE: 'green', PENDING: 'amber', IN_PROGRESS: 'amber', FAILED: 'red', NEEDS_MAPPING: 'red', ATTENTION: 'red', SKIPPED: 'gray' };
const MAPPING_TONE = { CONFIRMED: 'green', UNVERIFIED: 'amber', DISABLED: 'gray' };
const MAPPING_LABEL = { CONFIRMED: 'Bestätigt', UNVERIFIED: 'Nicht bestätigt', DISABLED: 'Abgeschaltet' };

const formatDate = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${value.slice(0, 10)}T12:00:00`));
const formatDateTime = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(value));

export function channelsPage() {
    return {
        data: null,
        form: null,
        hotelReady: true,
        loading: true,
        busy: false,
        error: '',
        success: '',
        formatDate, formatDateTime, badgeClass,

        init() {
            this.laden();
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

        async laden() {
            this.anwenden(await apiRequest(URL));
        },

        get status() {
            return this.data?.status ?? null;
        },
        get zustand() {
            return this.status ? ZUSTAND[this.status.state] : null;
        },
        get punktKlasse() {
            const s = this.status?.state;
            return `inline-block h-3 w-3 rounded-full ${s === 'OK' ? 'bg-green-600' : s === 'ERROR' ? 'bg-red-600' : s === 'PENDING' ? 'bg-[#b08a4a]' : 'bg-gray-400'}`;
        },
        get kennzahlen() {
            const s = this.status;
            return [
                ['Anbieter', s.provider ?? 'keiner'],
                ['Bestätigte Zuordnungen', String(s.confirmedMappings)],
                ['Letzte Bestätigung', s.lastSuccessAt ? formatDateTime(s.lastSuccessAt) : 'keine'],
                ['Offene Aufträge', String(s.counts.pending + s.counts.inProgress)],
                ['Fehlgeschlagen', String(s.counts.failed)],
                ['Zuordnung fehlt', String(s.counts.needsMapping)],
                ['Aktion nötig', String(s.counts.attention)],
                ['Buchungen ohne Bestätigung', String(this.data?.counts.unsyncedBookings ?? 0)],
            ];
        },
        get aufgaben() {
            return this.data?.manualTasks ?? [];
        },
        get gruppen() {
            return [
                { titel: 'Über ein Portal', liste: this.data?.externalBookings ?? [], extern: true },
                { titel: 'Selbst erfasst', liste: this.data?.manualBookings ?? [], extern: false },
            ];
        },

        jobBadge(status) {
            return badgeClass(JOB_TONE[status] ?? 'neutral');
        },
        mappingBadge(status) {
            return badgeClass(MAPPING_TONE[status] ?? 'neutral');
        },
        mappingLabel(status) {
            return MAPPING_LABEL[status] ?? status;
        },
        tagKlasse(tag) {
            return `inline-flex min-w-[64px] flex-col items-center rounded-lg border px-2 py-1 text-center ${tag.free === 0 ? 'border-red-300 bg-white text-red-700' : 'border-[#211f1b]/10 bg-white'}`;
        },
        kannErneut(job) {
            return ['FAILED', 'NEEDS_MAPPING', 'ATTENTION'].includes(job.status);
        },

        async aktion(body, meldung) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'POST', body);
            if (!result.ok) {
                this.busy = false;
                this.error = result.error;
                return;
            }
            this.anwenden(await apiRequest(URL));
            this.busy = false;
            const lauf = result.data.run;
            this.success = lauf ? `${meldung} ${lauf.done} bestätigt, ${lauf.retrying} erneut eingeplant, ${lauf.failed} fehlgeschlagen.` : meldung;
        },

        neueZuordnung() {
            this.form = { id: null, provider: this.status?.provider ?? '', roomTypeId: '', ratePlanId: '', externalPropertyId: '', externalRoomTypeId: '', externalRatePlanId: '', syncStatus: 'UNVERIFIED', note: '' };
        },

        bearbeiten(m) {
            this.form = {
                id: m.id, provider: m.provider, roomTypeId: String(m.roomTypeId), ratePlanId: toFormValue(m.ratePlanId),
                externalPropertyId: m.externalPropertyId, externalRoomTypeId: m.externalRoomTypeId, externalRatePlanId: toFormValue(m.externalRatePlanId),
                syncStatus: m.syncStatus, note: toFormValue(m.note),
            };
        },

        // Wie die Quelle: Das Formular schliesst nach dem Versuch, auch bei einem Fehler.
        speichern() {
            return this.aktion({ action: 'saveMapping', ...this.form }, 'Die Zuordnung wurde gespeichert.').then(() => { this.form = null; });
        },

        entfernen(m) {
            if (!window.confirm('Zuordnung wirklich entfernen?')) return;
            this.aktion({ action: 'deleteMapping', mappingId: m.id }, 'Die Zuordnung wurde entfernt.');
        },
    };
}
