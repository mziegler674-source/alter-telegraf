// Geldbetraege darstellen - Port von lib/money.ts der Quelle. Nur
// Darstellung, keine Rechnung (gerechnet wird ausschliesslich im Backend).
//   formatMoney("18.8") -> "18,80 €" (geschuetztes Leerzeichen), null -> "–"
export const MONEY_LOCALE = 'de-DE';
export const MONEY_PLACEHOLDER = '–';

const zahl = new Intl.NumberFormat(MONEY_LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const NBSP = ' ';
const waehrung = { format: (wert) => `${zahl.format(wert)}${NBSP}€` };

export function toNumber(value) {
    if (value === null || value === undefined) return null;
    if (typeof value === 'number') return Number.isFinite(value) ? value : null;
    const text = value.trim();
    if (!text) return null;
    const normalisiert = text.includes(',') ? text.replace(/\./g, '').replace(',', '.') : text;
    if (!/^-?\d+(\.\d+)?$/.test(normalisiert)) return null;
    const n = Number(normalisiert);
    return Number.isFinite(n) ? n : null;
}

/** „18,80 €“ */
export function formatMoney(value) {
    const n = toNumber(value);
    return n === null ? MONEY_PLACEHOLDER : waehrung.format(n);
}

/** „18,80“ (ohne Waehrung) - fuer Eingabefelder und Tabellen; formatPrice der Quelle. */
export function formatAmount(value) {
    const n = toNumber(value);
    return n === null ? MONEY_PLACEHOLDER : zahl.format(n);
}

/** Betrag aus ganzen Cent. */
export function formatMoneyCents(cents) {
    if (cents === null || cents === undefined || !Number.isFinite(cents)) return MONEY_PLACEHOLDER;
    return waehrung.format(Math.round(cents) / 100);
}

/** „+20,00 €“ bzw. „−10,00 €“ (typografisches Minus). */
export function formatMoneyDelta(value) {
    const n = toNumber(value);
    if (n === null) return MONEY_PLACEHOLDER;
    if (n === 0) return waehrung.format(0);
    return n > 0 ? `+${waehrung.format(n)}` : `−${waehrung.format(Math.abs(n))}`;
}

/** „15 %“ bzw. „−10 %“ */
export function formatPercent(value) {
    if (value === null || value === undefined || !Number.isFinite(value)) return MONEY_PLACEHOLDER;
    const gerundet = Math.round(value * 100) / 100;
    const text = new Intl.NumberFormat(MONEY_LOCALE, { maximumFractionDigits: 2 }).format(Math.abs(gerundet));
    return gerundet < 0 ? `−${text} %` : `${text} %`;
}
