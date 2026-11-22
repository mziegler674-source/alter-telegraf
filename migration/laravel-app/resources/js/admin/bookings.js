// Buchungen - Port von app/admin/hotel/buchungen/page.tsx und
// components/hotel-admin/DetailModal.tsx.
import { apiRequest } from './client';
import { badgeClass } from './ui';
import { formatMoney } from '../money';

const URL = '/api/admin/hotel/buchungen';

export const STATUS_LABELS = { INQUIRY: 'Anfrage', PENDING: 'Offen', CONFIRMED: 'Bestätigt', CHECKED_IN: 'Eingecheckt', CHECKED_OUT: 'Ausgecheckt', CANCELLED: 'Storniert', NO_SHOW: 'Nicht erschienen' };
const STATUS_TONE = { PENDING: 'amber', INQUIRY: 'amber', CONFIRMED: 'green', CHECKED_IN: 'green', CHECKED_OUT: 'gray', CANCELLED: 'red', NO_SHOW: 'red' };
const PAYMENT_LABELS = { NOT_REQUIRED: 'nicht erforderlich', PENDING: 'offen', VERIFIED: 'Karte hinterlegt', AUTHORIZED: 'autorisiert', CHARGED: 'belastet', FAILED: 'fehlgeschlagen', CANCELLED: 'aufgehoben' };
const MAIL_STATUS_LABELS = { SENT: 'gesendet', FAILED: 'fehlgeschlagen', SKIPPED: 'nicht verschickt' };
const SYNC_LABELS = { PENDING: 'Übertragung ausstehend', IN_PROGRESS: 'Übertragung läuft', DONE: 'an den Kanal übertragen', FAILED: 'Übertragung fehlgeschlagen', NEEDS_MAPPING: 'Zuordnung fehlt', ATTENTION: 'Aktion nötig', SKIPPED: 'nicht übertragen' };
const SYNC_TONE = { DONE: 'green', PENDING: 'amber', IN_PROGRESS: 'amber', FAILED: 'red', NEEDS_MAPPING: 'red', ATTENTION: 'red', SKIPPED: 'gray' };
export const BOOKING_SOURCE_LABELS = { WEBSITE: 'Website', PHONE: 'Telefon', EMAIL: 'E-Mail', WALK_IN: 'Spontan vor Ort', MANUAL: 'Manuell erfasst', BOOKING_COM: 'Booking.com', EXPEDIA: 'Expedia', AIRBNB: 'Airbnb', OTHER: 'Sonstige' };
export const OPERATOR_SOURCES = ['PHONE', 'EMAIL', 'WALK_IN', 'MANUAL', 'BOOKING_COM', 'EXPEDIA', 'AIRBNB', 'OTHER'];
export const BED_TYPE_LABELS = { EINZELBETT: '1 Einzelbett', DOPPELBETT: '1 Doppelbett', ZWEI_EINZELBETTEN: '2 Einzelbetten', DOPPELBETT_PLUS_ZWEI: '1 Doppelbett + 2 weitere Betten', DREI_BETTEN: '3 Betten' };

const LEERE_ERFASSUNG = () => ({
    source: 'PHONE', externalRef: '', checkIn: '', checkOut: '', adults: '2', children: '0', breakfast: false, roomTypeId: '', bedType: '',
    totalAmount: '', note: '', allowOverbooking: false, firstName: '', lastName: '', email: '', phone: '', street: '', postalCode: '', city: '', countryCode: 'AT',
});

export const formatDate = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${value}T12:00:00`));
const formatDateTime = (value) => new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(new Date(value));

function withMailHint(response, message) {
    const mail = response.mail;
    if (!mail || mail.status === 'SENT') return message;
    if (mail.status === 'SKIPPED') return `${message} Hinweis: Es ist kein Mailversand eingerichtet, daher ging keine E-Mail hinaus.`;
    return `${message} Achtung: Die E-Mail konnte nicht verschickt werden${mail.error ? ` (${mail.error})` : ''}. Die Buchung ist davon unberührt.`;
}

/** Verhalten von DetailModal: Escape, Fokusfalle, Rueckgabe des Fokus, Seite sperrt das Scrollen. */
export function detailModal() {
    return {
        herkunft: null,
        vorher: '',
        init() {
            this.herkunft = document.activeElement;
            this.$nextTick(() => this.$refs.rahmen?.focus());
            this.vorher = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
        },
        destroy() {
            document.body.style.overflow = this.vorher;
            this.herkunft?.focus?.();
        },
        taste(event, close) {
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
                return;
            }
            if (event.key !== 'Tab') return;
            const ziele = this.$refs.rahmen?.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
            if (!ziele || ziele.length === 0) return;
            const erstes = ziele[0];
            const letztes = ziele[ziele.length - 1];
            if (event.shiftKey && document.activeElement === erstes) {
                event.preventDefault();
                letztes.focus();
            } else if (!event.shiftKey && document.activeElement === letztes) {
                event.preventDefault();
                erstes.focus();
            }
        },
    };
}

export function bookingsPage() {
    return {
        data: null,
        hotelReady: true,
        loading: true,
        openId: null,
        busy: false,
        error: '',
        success: '',
        erfassung: null,
        STATUS_LABELS, PAYMENT_LABELS, MAIL_STATUS_LABELS, SYNC_LABELS, BOOKING_SOURCE_LABELS, OPERATOR_SOURCES, BED_TYPE_LABELS,
        formatMoney, formatDate, formatDateTime, badgeClass,

        init() {
            apiRequest(URL).then((r) => this.applyResult(r));
        },

        applyResult(result) {
            if (result.ok) this.data = result.data;
            else {
                if (/Hotel-Stammdaten/.test(result.error)) this.hotelReady = false;
                this.error = result.error;
            }
            this.loading = false;
        },

        async run(body, message) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'PATCH', body);
            if (!result.ok) {
                this.busy = false;
                this.error = result.error;
                return;
            }
            this.applyResult(await apiRequest(URL));
            this.busy = false;
            this.success = typeof message === 'string' ? message : message(result.data);
        },

        get bookings() {
            return this.data?.bookings ?? [];
        },
        get opened() {
            return this.bookings.filter((b) => b.id === this.openId);
        },
        statusBadge(status) {
            return badgeClass(STATUS_TONE[status] ?? 'neutral');
        },
        syncBadge(status) {
            return badgeClass(SYNC_TONE[status] ?? 'neutral');
        },
        roomTypeName(id) {
            return this.data?.roomTypes.find((t) => t.id === id)?.name ?? '–';
        },
        roomNumber(id) {
            return id ? (this.data?.rooms.find((r) => r.id === id)?.number ?? '–') : null;
        },
        assignableRooms(room) {
            return (this.data?.rooms ?? []).filter((c) => room.assignableRoomIds.includes(c.id));
        },

        overview(b) {
            return [
                ['Gast', `${b.guest.firstName} ${b.guest.lastName}`],
                ['E-Mail', b.guest.email],
                ['Telefon', b.guest.phone],
                ['Quelle', b.source],
                ['Zahlung', b.paymentMethod === 'PAY_AT_HOTEL' ? 'vor Ort im Hotel' : b.paymentMethod],
                ['Zimmer', `${formatMoney(b.roomsTotal)}`],
                ['Rabatt', `− ${formatMoney(b.discountTotal)}`],
                ['Frühstück', `${formatMoney(b.extrasTotal)}`],
                ['Gesamt', `${formatMoney(b.totalAmount)}`],
            ];
        },

        paymentRows(b) {
            const p = b.payment;
            return [
                ['Zahlungsart', 'Kreditkarte als Garantie'],
                ['Status', PAYMENT_LABELS[b.paymentStatus] ?? b.paymentStatus],
                ['Anbieter', p?.provider ?? '–'],
                ['Kundenreferenz', p?.customerRef ?? '–'],
                ['Kartenreferenz', p?.methodRef ?? '–'],
                ['Karte', p?.cardBrand && p?.cardLast4 ? `${p.cardBrand.toUpperCase()} ···· ${p.cardLast4}` : '–'],
                ['Karte hinterlegt', p?.authorizedAt ? formatDate(p.authorizedAt.slice(0, 10)) : '–'],
                ['Belastet', p?.chargedAt ? formatDate(p.chargedAt.slice(0, 10)) : 'nein'],
            ];
        },

        mailLine(b) {
            const m = b.confirmationMail;
            return `${m.recipient} · ${formatDateTime(m.createdAt)}${m.attempt > 1 ? ` · ${m.attempt}. Versuch` : ''}`;
        },

        roomLine(room) {
            const n = room.adults + room.children;
            return `${n} ${n === 1 ? 'Person' : 'Personen'}${room.bedTypeLabel ? ` · ${room.bedTypeLabel}` : ''}`;
        },

        assign(b, room, value) {
            this.run({ id: b.id, action: 'assignRoom', bookingRoomId: room.id, roomId: value === '' ? null : Number(value) }, value === '' ? 'Zimmerzuweisung entfernt.' : 'Zimmer wurde zugewiesen.');
        },

        confirm(b) {
            this.run({ id: b.id, action: 'confirm' }, (r) => withMailHint(r, `Buchung ${b.bookingNumber} ist bestätigt.`));
        },
        resend(b) {
            this.run({ id: b.id, action: 'resendConfirmation' }, (r) => withMailHint(r, `Bestätigung zu ${b.bookingNumber} wurde erneut an ${b.guest.email} geschickt.`));
        },
        cancel(b) {
            if (!window.confirm(`Buchung ${b.bookingNumber} wirklich stornieren?`)) return;
            this.run({ id: b.id, action: 'cancel' }, `Buchung ${b.bookingNumber} wurde storniert.`);
        },
        noShow(b) {
            if (!window.confirm(`Buchung ${b.bookingNumber} als Nichtanreise vermerken? Das Zimmer wird wieder freigegeben. Eine Gebühr wird dadurch NICHT eingezogen.`)) return;
            this.run({ id: b.id, action: 'markNoShow' }, `Buchung ${b.bookingNumber} ist als Nichtanreise vermerkt.`);
        },
        release(b) {
            if (!window.confirm(`Kartengarantie für ${b.bookingNumber} freigeben? Die Karte wird beim Zahlungsdienstleister gelöst und steht danach nicht mehr zur Verfügung.`)) return;
            this.run({ id: b.id, action: 'releaseGuarantee' }, `Die Kartengarantie zu ${b.bookingNumber} wurde freigegeben.`);
        },

        /** Belastung in zwei Schritten: Vorschau vom Server, dann genau diesen Betrag bestaetigen. */
        async belastungVorbereiten(b) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const vorschau = await apiRequest(URL, 'PATCH', { id: b.id, action: 'chargePreview' });
            this.busy = false;
            if (!vorschau.ok) {
                this.error = vorschau.error;
                return;
            }
            const basis = vorschau.data.result?.basis;
            const entscheidung = vorschau.data.result?.decision;
            if (!basis?.ok) {
                this.error = `Es wird nichts belastet: ${basis?.grund ?? 'Die Vertragsgrundlage ist nicht nachgewiesen.'}`;
                return;
            }
            if (!entscheidung?.allowed) {
                this.error = `Es wird nichts belastet: ${entscheidung?.reason ?? 'Eine Belastung ist nicht zulässig.'}`;
                return;
            }
            const betrag = entscheidung.amount;
            const bestaetigt = window.confirm(
                [
                    `Buchung ${b.bookingNumber}`, '',
                    `Zu belastender Betrag: ${formatMoney(betrag)}`,
                    `Grund: ${entscheidung.reason}`, '',
                    'Vertragsgrundlage:',
                    `  Stornobedingungen: ${basis.policyName ?? '–'}`,
                    `  Zustimmung des Gastes: ${basis.consentAt ? new Date(basis.consentAt).toLocaleString('de-AT') : '–'}`,
                    vorschau.data.result?.noShow ? '  Grundlage: Nichtanreise' : '', '',
                    'Diese Karte jetzt belasten?',
                ].filter((z) => z !== '').join(String.fromCharCode(10)),
            );
            if (!bestaetigt) return;
            await this.run({ id: b.id, action: 'chargeFee', confirm: true, confirmedAmount: betrag }, (antwort) => {
                if (antwort.result?.outcome === 'SUCCEEDED') return `${formatMoney(betrag)} wurden für ${b.bookingNumber} eingezogen.`;
                return antwort.result?.nextStep ?? `Die Belastung von ${b.bookingNumber} war nicht erfolgreich.`;
            });
        },

        neueErfassung() {
            this.erfassung = LEERE_ERFASSUNG();
        },

        async erfassen() {
            const e = this.erfassung;
            if (!e) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'POST', {
                action: 'create', ...e, adults: Number(e.adults), children: Number(e.children), roomTypeId: Number(e.roomTypeId),
                guest: { firstName: e.firstName, lastName: e.lastName, email: e.email, phone: e.phone, street: e.street, postalCode: e.postalCode, city: e.city, countryCode: e.countryCode },
            });
            if (!result.ok) {
                this.busy = false;
                this.error = result.error;
                return;
            }
            this.applyResult(await apiRequest(URL));
            this.busy = false;
            this.erfassung = null;
            const neu = result.data.booking;
            this.success = `Buchung ${neu.bookingNumber} erfasst (${formatMoney(neu.totalAmount)}).${neu.warning ? ` ${neu.warning}` : ''}`;
        },
    };
}
