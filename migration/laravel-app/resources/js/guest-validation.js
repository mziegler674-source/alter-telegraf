// Pruefung der Gastangaben im Browser - uebertragen aus
// lib/hotel/guest-validation.ts der Quelle (oeffentliche Strecke: alle
// Kontakt- und Adressfelder Pflicht). Dient nur der direkten Fuehrung des
// Gastes. VERBINDLICH ist die Pruefung auf dem Server
// (App\Domain\Hotel\GuestValidation).
//
// Die Laenderliste (mit PLZ-Mustern) kommt aus App\Domain\Hotel\Countries,
// damit Browser und Server dieselbe Liste verwenden.

export const MAX = { name: 80, email: 160, phone: 40, street: 160, postalCode: 16, city: 80, message: 1000 };

export const FIELD_ORDER = ['firstName', 'lastName', 'email', 'phone', 'street', 'postalCode', 'city', 'countryCode', 'message'];

let countries = new Map();

/** Liste aus PHP: [{code, name, postalPattern?: "/^...$/", postalExample?, withoutPostalCode?}] */
export function setCountries(list) {
    countries = new Map(list.map((c) => {
        const body = c.postalPattern ? c.postalPattern.replace(/^\/|\/$/g, '') : null;
        return [c.code, { ...c, postalPattern: body ? new RegExp(body) : undefined }];
    }));
}

export function findCountry(code) {
    if (!code) return null;
    return countries.get(code.trim().toUpperCase()) ?? null;
}

const isCountryCode = (code) => typeof code === 'string' && /^[A-Za-z]{2}$/.test(code.trim());

export const squash = (value) => (value ?? '').replace(/\s+/g, ' ').trim();

const NAME_ERLAUBT = /^[\p{L}\p{M}][\p{L}\p{M} '’\-.]*$/u;
const ZIFFER = /\d/u;

function checkName(value, label) {
    const text = squash(value);
    if (!text) return `${label} ist erforderlich.`;
    if (text.length > MAX.name) return `${label} darf höchstens ${MAX.name} Zeichen haben.`;
    if (ZIFFER.test(text)) return `${label} darf keine Zahlen enthalten.`;
    if (!NAME_ERLAUBT.test(text)) return `${label} enthält unerlaubte Zeichen. Erlaubt sind Buchstaben, Bindestrich und Apostroph.`;
    if (!/\p{L}/u.test(text)) return `Bitte ${label} angeben.`;
    return null;
}

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

function checkEmail(value) {
    const text = (value ?? '').trim();
    if (!text) return 'Die E-Mail-Adresse ist erforderlich.';
    if (text.length > MAX.email) return `Die E-Mail-Adresse darf höchstens ${MAX.email} Zeichen haben.`;
    if (/\s/.test(text)) return 'Die E-Mail-Adresse darf keine Leerzeichen enthalten.';
    if (!EMAIL.test(text)) return 'Bitte eine gültige E-Mail-Adresse angeben, z. B. name@beispiel.at.';
    return null;
}

const VORWAHLEN = { AT: '43', DE: '49', CH: '41', IT: '39', LI: '423' };

export function normalisePhone(value, countryCode) {
    const roh = (value ?? '').trim();
    if (!roh) return '';
    const ziffern = roh.replace(/^00/, '+').replace(/[^\d+]/g, '');
    if (ziffern.startsWith('+')) return `+${ziffern.slice(1).replace(/\D/g, '')}`;
    const vorwahl = VORWAHLEN[(countryCode ?? '').trim().toUpperCase()];
    if (vorwahl && ziffern.startsWith('0')) return `+${vorwahl}${ziffern.slice(1)}`;
    return ziffern;
}

function checkPhone(value, countryCode) {
    const roh = (value ?? '').trim();
    if (!roh) return 'Die Telefonnummer ist erforderlich.';
    if (roh.length > MAX.phone) return `Die Telefonnummer darf höchstens ${MAX.phone} Zeichen haben.`;
    if (!/^[+0-9 ()/.-]+$/.test(roh)) return 'Die Telefonnummer darf nur Ziffern, Leerzeichen und die Zeichen + ( ) / - . enthalten.';
    const normalisiert = normalisePhone(roh, countryCode);
    const ziffern = normalisiert.replace(/\D/g, '');
    if (ziffern.length < 6) return 'Die Telefonnummer ist zu kurz.';
    if (ziffern.length > 15) return 'Die Telefonnummer ist zu lang.';
    if (!normalisiert.startsWith('+')) return 'Bitte die Nummer mit Ländervorwahl angeben, z. B. +43 664 1234567.';
    return null;
}

const STRASSE_VERBOTEN = /[<>{}[\]\\|~^`]/;

function checkStreet(value) {
    const text = squash(value);
    if (!text) return 'Straße und Hausnummer sind erforderlich.';
    if (text.length < 3) return 'Bitte Straße und Hausnummer vollständig angeben.';
    if (text.length > MAX.street) return `Die Angabe darf höchstens ${MAX.street} Zeichen haben.`;
    if (STRASSE_VERBOTEN.test(text)) return 'Die Adresse enthält unerlaubte Zeichen.';
    if (!/\p{L}/u.test(text)) return 'Bitte eine Straße angeben.';
    return null;
}

function checkCity(value) {
    const text = squash(value);
    if (!text) return 'Der Ort ist erforderlich.';
    if (text.length > MAX.city) return `Der Ort darf höchstens ${MAX.city} Zeichen haben.`;
    if (!/\p{L}/u.test(text)) return 'Bitte einen Ortsnamen angeben.';
    return null;
}

function checkCountry(value) {
    const text = (value ?? '').trim();
    if (!text) return 'Bitte ein Land auswählen.';
    if (!isCountryCode(text)) return 'Das Land muss ein zweistelliger Ländercode sein, z. B. AT.';
    return null;
}

function checkPostalCode(value, countryCode) {
    const text = squash(value);
    const land = findCountry(countryCode);
    if (!text) return land?.withoutPostalCode ? null : 'Die Postleitzahl ist erforderlich.';
    if (text.length > MAX.postalCode) return `Die Postleitzahl darf höchstens ${MAX.postalCode} Zeichen haben.`;
    if (!/^[A-Za-z0-9 -]+$/.test(text)) return 'Die Postleitzahl darf nur Ziffern, Buchstaben, Leerzeichen und Bindestriche enthalten.';
    if (land?.postalPattern && !land.postalPattern.test(text)) {
        return land.postalExample
            ? `Für ${land.name} wird eine Postleitzahl wie ${land.postalExample} erwartet.`
            : `Die Postleitzahl passt nicht zum Format von ${land.name}.`;
    }
    return null;
}

function checkMessage(value) {
    const text = (value ?? '').trim();
    return text.length > MAX.message ? `Die Bemerkung darf höchstens ${MAX.message} Zeichen haben.` : null;
}

/** validateGuest(input) mit GUEST_REQUIRED_PUBLIC: Fehler je Feld. */
export function validateGuest(input) {
    const fehler = {};
    const set = (feld, meldung) => { if (meldung) fehler[feld] = meldung; };
    set('firstName', checkName(input.firstName, 'Der Vorname'));
    set('lastName', checkName(input.lastName, 'Der Nachname'));
    set('email', checkEmail(input.email));
    set('countryCode', checkCountry(input.countryCode));
    set('phone', checkPhone(input.phone, input.countryCode));
    set('street', checkStreet(input.street));
    set('postalCode', checkPostalCode(input.postalCode, input.countryCode));
    set('city', checkCity(input.city));
    set('message', checkMessage(input.message));
    return fehler;
}
