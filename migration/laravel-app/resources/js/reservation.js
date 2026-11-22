// Reservierungs-Widget - uebertragen aus components/ReservationWidget.tsx
// der Quelle (A @ acb5aae). Gleiche Schritte, Pruefungen und Meldungen.
// Die verbindliche Pruefung macht der Server (POST /api/reservations).
import { postJson } from './http';

export const TIMES = [
    '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30',
    '17:00', '17:30', '18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30',
];

// Oesterreichische gesetzliche Feiertage; bewegliche ueber den Ostersonntag.
function getEasterSunday(year) {
    const a = year % 19;
    const b = Math.floor(year / 100);
    const c = year % 100;
    const d = Math.floor(b / 4);
    const e = b % 4;
    const f = Math.floor((b + 8) / 25);
    const g = Math.floor((b - f + 1) / 3);
    const h = (19 * a + b - d - g + 15) % 30;
    const i = Math.floor(c / 4);
    const k = c % 4;
    const l = (32 + 2 * e + 2 * i - h - k) % 7;
    const m = Math.floor((a + 11 * h + 22 * l) / 451);
    const month = Math.floor((h + l - 7 * m + 114) / 31);
    const day = ((h + l - 7 * m + 114) % 31) + 1;
    return new Date(year, month - 1, day);
}

function addDays(date, days) {
    const result = new Date(date);
    result.setDate(result.getDate() + days);
    return result;
}

export function formatDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export function getAustrianPublicHolidays(year) {
    const holidays = new Set();
    const fixed = [[1, 1], [1, 6], [5, 1], [8, 15], [10, 26], [11, 1], [12, 8], [12, 25], [12, 26]];
    for (const [month, day] of fixed) holidays.add(formatDate(new Date(year, month - 1, day)));
    const easter = getEasterSunday(year);
    // Ostermontag, Christi Himmelfahrt, Pfingstmontag, Fronleichnam
    for (const offset of [1, 39, 50, 60]) holidays.add(formatDate(addDays(easter, offset)));
    return holidays;
}

function isAustrianPublicHoliday(date) {
    return getAustrianPublicHolidays(date.getFullYear()).has(formatDate(date));
}

// Montag geschlossen - ausser an einem gesetzlichen Feiertag (nur im
// Formular; der Server der Quelle lehnt jeden Montag ab, siehe R1).
function isRestaurantClosed(date) {
    return date.getDay() === 1 && !isAustrianPublicHoliday(date);
}

const validateEmail = (email) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/i.test(email.trim());
const validatePhone = (phone) => /^\+?[0-9]{7,15}$/.test(phone.replace(/[\s\-()/]/g, ''));
const validateName = (name) => /^[A-Za-zÀ-ÖØ-öø-ÿÄÖÜäöüß' -]{2,50}$/.test(name.trim());

const fmt = (options, date) => new Intl.DateTimeFormat('de-AT', options).format(date);

const MESSAGES = {
    firstName: ['Bitte geben Sie Ihren Vornamen ein.', 'Bitte geben Sie einen gültigen Vornamen ein.', validateName],
    lastName: ['Bitte geben Sie Ihren Nachnamen ein.', 'Bitte geben Sie einen gültigen Nachnamen ein.', validateName],
    email: ['Bitte geben Sie Ihre E-Mail-Adresse ein.', 'Bitte geben Sie eine gültige E-Mail-Adresse ein.', validateEmail],
    phone: ['Bitte geben Sie Ihre Telefonnummer ein.', 'Bitte geben Sie eine gültige Telefonnummer ein.', validatePhone],
};

export function reservationWidget() {
    return {
        step: 1,
        form: { date: '', time: '', guests: 2, firstName: '', lastName: '', email: '', phone: '', message: '' },
        submitted: false,
        submitting: false,
        submitError: '',
        showFieldErrors: false,
        times: TIMES,
        dates: [],

        init() {
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            const dates = [];
            for (let i = 0; i < 30; i++) {
                const date = new Date(today);
                date.setDate(today.getDate() + i);
                dates.push(date);
            }
            // Fuer die Anzeige vorbereitet; nur die ersten 15 werden gezeigt.
            this.dates = dates.slice(0, 15).map((date) => ({
                value: formatDate(date),
                closed: isRestaurantClosed(date),
                holiday: isAustrianPublicHoliday(date),
                dayName: fmt({ weekday: 'short' }, date),
                dayNumber: fmt({ day: '2-digit' }, date),
                monthName: fmt({ month: 'short' }, date),
            }));
        },

        update(key, value) {
            this.form[key] = value;
            if (['firstName', 'lastName', 'email', 'phone'].includes(key)) this.submitError = '';
        },

        isDateValid(date) {
            if (!date) return false;
            const selected = new Date(`${date}T00:00:00`);
            if (Number.isNaN(selected.getTime())) return false;
            const today = new Date();
            today.setHours(0, 0, 0, 0);
            if (selected < today) return false;
            return !isRestaurantClosed(selected);
        },

        canContinue() {
            const f = this.form;
            if (this.step === 1) return this.isDateValid(f.date);
            if (this.step === 2) return TIMES.includes(f.time);
            if (this.step === 3) return Number.isInteger(f.guests) && f.guests >= 1 && f.guests <= 20;
            if (this.step === 4) {
                return validateName(f.firstName) && validateName(f.lastName) && validateEmail(f.email) && validatePhone(f.phone);
            }
            return true;
        },

        fieldError(field) {
            const [empty, invalid, valid] = MESSAGES[field];
            const value = this.form[field];
            if (!value.trim()) return empty;
            if (!valid(value)) return invalid;
            return '';
        },

        /** Fehler eines Feldes anzeigen? Wie in der Quelle: nach "Weiter" oder sobald etwas eingegeben ist. */
        showError(field) {
            return Boolean((this.showFieldErrors || this.form[field]) && this.fieldError(field));
        },

        nextStep() {
            if (this.step === 4) this.showFieldErrors = true;
            if (!this.canContinue()) return;
            this.showFieldErrors = false;
            if (this.step < 5) this.step += 1;
        },

        previousStep() {
            this.showFieldErrors = false;
            this.submitError = '';
            if (this.step > 1) this.step -= 1;
        },

        guestsLabel() {
            return this.form.guests === 1 ? 'Person' : 'Personen';
        },

        dateShort() {
            return new Date(`${this.form.date}T00:00:00`).toLocaleDateString('de-AT');
        },

        dateLong() {
            return new Date(`${this.form.date}T00:00:00`).toLocaleDateString('de-AT', {
                weekday: 'long', day: '2-digit', month: 'long', year: 'numeric',
            });
        },

        async submit() {
            this.showFieldErrors = true;
            if (!this.canContinue()) {
                this.step = 4;
                return;
            }
            this.submitting = true;
            this.submitError = '';
            try {
                const response = await postJson('/api/reservations', this.form);
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.error || 'Reservierung konnte nicht gespeichert werden.');
                }
                this.submitted = true;
            } catch (error) {
                console.error('Reservation submission error:', error);
                this.submitError = error instanceof Error
                    ? error.message
                    : 'Leider ist ein Fehler aufgetreten. Bitte versuchen Sie es erneut.';
            } finally {
                this.submitting = false;
            }
        },
    };
}
