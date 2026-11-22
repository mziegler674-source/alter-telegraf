// Belegungskalender - Port von app/admin/hotel/kalender/page.tsx.
// Der Kalender zeigt nur, was die API liefert; dayStatus entspricht
// lib/hotel/allocation.ts (dieselbe Regel wie in App\Domain\Hotel\Allocation).
import { apiRequest } from './client';
import { badgeClass } from './ui';
import { ROOM_STATUS_LABELS } from './crud';
import { formatMoney } from '../money';

const URL = '/api/admin/hotel/kalender';
const NBSP = ' ';

export const DAY_STATUS_LABELS = { FREI: 'Frei', BELEGT: 'Belegt', ANREISE: 'Anreise', ABREISE: 'Abreise', GESPERRT: 'Gesperrt', AUSSER_BETRIEB: 'Außer Betrieb' };

const STATUS_LABELS = { INQUIRY: 'Anfrage', PENDING: 'Offen', CONFIRMED: 'Bestätigt', CHECKED_IN: 'Eingecheckt', CHECKED_OUT: 'Ausgecheckt', CANCELLED: 'Storniert', NO_SHOW: 'Nicht erschienen' };

// Farbe UND Zeichen: Die Farbe allein darf kein Unterscheidungsmerkmal sein.
const ZELLE = {
    FREI: { klasse: 'text-[#756f64]', zeichen: '·' },
    BELEGT: { klasse: 'bg-[#315c45] text-white', zeichen: '●' },
    ANREISE: { klasse: 'bg-[#315c45] text-white', zeichen: '▶' },
    ABREISE: { klasse: 'bg-[#cfe0d6] text-[#264936]', zeichen: '◀' },
    GESPERRT: { klasse: 'bg-[#8a682d] text-white', zeichen: '✕' },
    AUSSER_BETRIEB: { klasse: 'bg-[#d8d3c8] text-[#4a463f]', zeichen: '—' },
};

const ANSICHTEN = [{ value: 1, label: 'Tag' }, { value: 7, label: 'Woche' }, { value: 14, label: '14 Tage' }, { value: 31, label: 'Monat' }];

const wochentag = (iso) => new Intl.DateTimeFormat('de-AT', { weekday: 'short', timeZone: 'UTC' }).format(new Date(`${iso}T12:00:00Z`));
const monatKurz = (iso) => new Intl.DateTimeFormat('de-AT', { month: 'short', timeZone: 'UTC' }).format(new Date(`${iso}T12:00:00Z`));
const tagesZahl = (iso) => iso.slice(8, 10);
const istWochenende = (iso) => {
    const tag = new Date(`${iso}T12:00:00Z`).getUTCDay();
    return tag === 0 || tag === 6;
};
const formatDate = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${value.slice(0, 10)}T12:00:00`));

function plusTage(iso, tage) {
    const datum = new Date(`${iso}T12:00:00Z`);
    datum.setUTCDate(datum.getUTCDate() + tage);
    return datum.toISOString().slice(0, 10);
}

/** dayStatus aus lib/hotel/allocation.ts */
export function dayStatus(room, tag, demands, blocks) {
    if (!(room.active && room.status !== 'OUT_OF_SERVICE')) return 'AUSSER_BETRIEB';
    const eigene = demands.filter((d) => d.roomId === room.id);
    if (eigene.some((d) => d.checkIn === tag)) return 'ANREISE';
    if (eigene.some((d) => d.checkIn < tag && d.checkOut > tag)) return 'BELEGT';
    if (blocks.some((b) => b.roomId === room.id && b.startDate <= tag && b.endDate > tag)) return 'GESPERRT';
    if (eigene.some((d) => d.checkOut === tag)) return 'ABREISE';
    return 'FREI';
}

export function calendarPage() {
    return {
        data: null,
        hotelReady: true,
        loading: true,
        busy: false,
        error: '',
        success: '',
        from: '',
        days: 14,
        ansicht: 'ZIMMER',
        filterTyp: '',
        filterStatus: '',
        suche: '',
        auswahl: null,
        sperre: null,
        ANSICHTEN, ZELLE, DAY_STATUS_LABELS, ROOM_STATUS_LABELS, STATUS_LABELS,
        formatDate, formatMoney, badgeClass, NBSP,

        init() {
            this.laden();
            this.$watch('from', () => this.laden());
            this.$watch('days', () => this.laden());
        },

        abfragen() {
            const params = new URLSearchParams({ days: String(this.days) });
            if (this.from) params.set('from', this.from);
            return apiRequest(`${URL}?${params.toString()}`);
        },

        anwenden(result) {
            if (result.ok) {
                this.data = result.data;
                if (!this.from) this.from = result.data.range.from;
                this.error = '';
            } else {
                if (/Hotel-Stammdaten/.test(result.error)) this.hotelReady = false;
                this.error = result.error;
            }
            this.loading = false;
        },

        async laden() {
            this.anwenden(await this.abfragen());
        },

        get dates() {
            return this.data?.range.dates ?? [];
        },
        get heute() {
            return this.data?.today ?? '';
        },
        get zugewiesen() {
            return (this.data?.bookings ?? []).filter((e) => e.roomId !== null);
        },
        get offen() {
            return (this.data?.bookings ?? []).filter((e) => e.roomId === null);
        },
        get spaltenBreite() {
            return this.days <= 7 ? 'min-w-[76px]' : this.days <= 14 ? 'min-w-[60px]' : 'min-w-[46px]';
        },

        zurueck() {
            this.from = plusTage(this.from || this.heute, -this.days);
        },
        weiter() {
            this.from = plusTage(this.from || this.heute, this.days);
        },

        kopf(tag) {
            const klasse = tag === this.heute ? 'bg-[#f4ead5] font-bold text-[#8a682d]' : istWochenende(tag) ? 'bg-[#e3dbca]' : 'bg-[#e9e2d5]';
            return {
                tag,
                titel: formatDate(tag),
                klasse: `${this.spaltenBreite} sticky top-0 z-30 border-b-2 border-l border-[#211f1b]/15 px-1 py-2 text-center ${klasse}`,
                wochentag: wochentag(tag),
                zahl: tagesZahl(tag),
                monat: tagesZahl(tag) === '01' || tag === this.dates[0] ? monatKurz(tag) : NBSP,
            };
        },

        get kopfzeile() {
            return this.dates.map((tag) => this.kopf(tag));
        },

        get zimmer() {
            const gesucht = this.suche.trim().toLowerCase();
            const zugewiesen = this.zugewiesen;
            return (this.data?.rooms ?? []).filter((raum) => {
                if (this.filterTyp && String(raum.roomTypeId) !== this.filterTyp) return false;
                if (this.filterStatus && raum.status !== this.filterStatus) return false;
                if (!gesucht) return true;
                if (raum.number.toLowerCase().includes(gesucht)) return true;
                return zugewiesen.some((e) => e.roomId === raum.id && (e.bookingNumber ?? '').toLowerCase().includes(gesucht));
            });
        },

        belegungAn(roomId, tag) {
            return this.zugewiesen.find((e) => e.roomId === roomId && e.checkIn <= tag && e.checkOut > tag);
        },
        blockAn(roomId, tag) {
            return (this.data?.blocks ?? []).find((b) => b.roomId === roomId && b.startDate <= tag && b.endDate > tag);
        },
        gleicheBelegung(roomId, tag, index) {
            if (index === 0) return false;
            const davor = this.belegungAn(roomId, this.dates[index - 1]);
            const jetzt = this.belegungAn(roomId, tag);
            return Boolean(davor && jetzt && davor.bookingRoomId === jetzt.bookingRoomId);
        },

        zeilenFarbe(index) {
            return index % 2 === 0 ? 'bg-white' : 'bg-[#faf7f0]';
        },

        /** Zellen einer Zimmerzeile, Regeln wie in der Quelle. */
        zellen(raum) {
            const demands = this.zugewiesen.map((e) => ({ key: String(e.bookingRoomId), roomTypeId: e.roomTypeId, persons: e.persons, bedType: null, roomId: e.roomId, checkIn: e.checkIn, checkOut: e.checkOut }));
            const blocks = (this.data?.blocks ?? []).map((b) => ({ roomId: b.roomId, startDate: b.startDate, endDate: b.endDate }));
            const dates = this.dates;

            return dates.map((tag, index) => {
                const status = dayStatus(raum, tag, demands, blocks);
                const stil = ZELLE[status];
                const belegung = this.belegungAn(raum.id, tag);
                const block = this.blockAn(raum.id, tag);
                const belegt = status === 'BELEGT' || status === 'ANREISE';
                const fortsetzung = belegt && this.gleicheBelegung(raum.id, tag, index);
                const endetHier = belegt && !(index + 1 < dates.length && this.gleicheBelegung(raum.id, dates[index + 1], index + 1));

                const titel = belegung
                    ? `${belegung.bookingNumber ?? ''} · ${belegung.guestName ?? ''} · ${formatDate(belegung.checkIn)} bis ${formatDate(belegung.checkOut)} · ${DAY_STATUS_LABELS[status]} am ${formatDate(tag)}`
                    : block
                        ? `Gesperrt (${this.data?.blockReasons.find((g) => g.code === block.reason)?.label ?? block.reason}) · ${formatDate(block.startDate)} bis ${formatDate(block.endDate)} · zum Aufheben klicken`
                        : `Zimmer ${raum.number} · ${formatDate(tag)} · ${DAY_STATUS_LABELS[status]}`;

                const farbe = status === 'FREI' ? (istWochenende(tag) ? 'bg-[#efe9dc] text-[#756f64]' : 'text-[#756f64]') : stil.klasse;

                return {
                    tag,
                    tdKlasse: `${this.spaltenBreite} p-0 text-center align-middle ${fortsetzung ? '' : 'border-l border-[#211f1b]/10'}`,
                    knopfKlasse: `h-14 w-full px-1 text-xs font-bold ${farbe} ${fortsetzung ? '' : belegt ? 'rounded-l-md' : ''} ${endetHier ? 'rounded-r-md' : ''} ${belegung || block ? 'cursor-pointer' : 'cursor-default'}`,
                    titel,
                    anreiseName: status === 'ANREISE' && belegung ? `${stil.zeichen} ${belegung.guestName?.split(' ').pop() ?? ''}` : null,
                    zeichen: stil.zeichen,
                    belegung,
                    block,
                };
            });
        },

        zelleKlick(raum, zelle) {
            if (zelle.belegung) this.auswahl = zelle.belegung;
            else if (zelle.block) this.sperreEntfernen(zelle.block, raum.number);
        },

        sperreOeffnen(raum) {
            const start = this.from || this.heute;
            this.sperre = { roomId: raum.id, roomNumber: raum.number, startDate: start, endDate: plusTage(start, 1), reason: 'MAINTENANCE', note: '' };
        },

        async sperreSpeichern() {
            const sperre = this.sperre;
            if (!sperre) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'POST', sperre);
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = `Zimmer ${sperre.roomNumber} ist gesperrt. Die Verfügbarkeit berücksichtigt das.`;
            this.sperre = null;
            await this.laden();
        },

        async sperreEntfernen(block, roomNumber) {
            if (!window.confirm(`Sperre für Zimmer ${roomNumber} aufheben?`)) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'DELETE', { id: block.id });
            this.busy = false;
            if (!result.ok) {
                this.error = result.error;
                return;
            }
            this.success = `Die Sperre für Zimmer ${roomNumber} wurde aufgehoben.`;
            await this.laden();
        },

        get kategorien() {
            return (this.data?.categoryDays ?? []).filter((z) => !this.filterTyp || String(z.roomTypeId) === this.filterTyp);
        },

        typ(id) {
            return this.data?.roomTypes.find((t) => t.id === id);
        },

        kategorieZelle(tag) {
            const belegt = tag.assigned + tag.unassigned;
            const voll = tag.free === 0;
            const farbe = voll ? 'bg-[#315c45] text-white' : belegt > 0 ? 'bg-[#cfe0d6] text-[#264936]' : istWochenende(tag.date) ? 'bg-[#efe9dc] text-[#756f64]' : 'text-[#756f64]';
            return {
                titel: `${formatDate(tag.date)}: ${belegt} belegt (davon ${tag.unassigned} ohne Zimmer), ${tag.blocked} gesperrt, ${tag.free} frei, ${tag.arrivals} Anreisen, ${tag.departures} Abreisen`,
                klasse: `flex h-14 flex-col items-center justify-center text-xs font-bold ${farbe}`,
                free: tag.free,
                wort: voll ? 'voll' : 'frei',
            };
        },

        auswahlZeilen(a) {
            return [
                ['Anreise', formatDate(a.checkIn)],
                ['Abreise', formatDate(a.checkOut)],
                ['Gäste', a.adults !== null ? `${a.adults} Erwachsene, ${a.children ?? 0} Kinder` : `${a.persons} Person(en)`],
                ['Zimmerkategorie', this.typ(a.roomTypeId)?.name ?? '–'],
                ['Zugewiesenes Zimmer', a.roomId ? `Zimmer ${this.data?.rooms.find((r) => r.id === a.roomId)?.number ?? '?'}` : 'noch nicht zugewiesen'],
                ['Bettvariante', a.bedTypeLabel ?? '–'],
                ['Frühstück', a.breakfast ? 'ja' : 'nein'],
                ['Gesamtpreis', a.totalAmount ? formatMoney(a.totalAmount) : '–'],
                ['Zahlung', a.paymentMethod === 'CARD_GUARANTEE' ? 'Kreditkarte als Garantie' : 'vor Ort im Hotel'],
            ];
        },
    };
}
