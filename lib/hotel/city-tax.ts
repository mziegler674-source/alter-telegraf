// Naechtigungsabgabe (Ortstaxe) der Steiermark.
//
// Die Abgabe faellt je Person und Nacht an. Der Satz ist NICHT fest, er
// haengt am Datum der jeweiligen Nacht:
//
//   bis 31.12.2026   2,50 EUR
//   ab  01.01.2027   2,80 EUR
//
// Deshalb wird je Nacht gerechnet und nicht pauschal fuer den Aufenthalt:
// Ein Aufenthalt vom 30.12.2026 bis 02.01.2027 faellt in beide Saetze.
//
// Rein: keine Datenbank, keine Umgebung, vollstaendig testbar.
//
// RECHTLICHER HINWEIS: Wer abgabepflichtig ist und welche Befreiungen
// gelten, steht nicht hier. Dieses Modul rechnet nur mit der Personenzahl,
// die ihm uebergeben wird. Die Entscheidung, WER mitzaehlt, trifft der
// Aufrufer (siehe taxablePersons weiter unten).

import { fromCents, toCents } from "@/lib/hotel/pricing";

/** Kennung der Leistung, unter der die Abgabe gefuehrt wird. */
export const CITY_TAX_SERVICE_CODE = "CITY_TAX";

export const CITY_TAX_LABEL = "Nächtigungsabgabe";

/**
 * Die Saetze, aufsteigend nach Gueltigkeitsbeginn. `from` ist der erste Tag,
 * an dem der Satz gilt (YYYY-MM-DD).
 *
 * Aendert der Gesetzgeber den Satz, kommt hier eine Zeile dazu - es ist
 * keine Codeaenderung an der Berechnung noetig und keine Migration.
 */
export const CITY_TAX_RATES: readonly { from: string; amount: string }[] = [
  { from: "0000-01-01", amount: "2.50" },
  { from: "2027-01-01", amount: "2.80" },
];

/** Der Satz, der fuer diese Nacht gilt. */
export function rateForNight(date: string): string {
  let gueltig = CITY_TAX_RATES[0].amount;

  for (const satz of CITY_TAX_RATES) {
    if (date >= satz.from) gueltig = satz.amount;
  }

  return gueltig;
}

/**
 * Wer zahlt. Nach der Entscheidung des Betriebs sind Kinder befreit, es
 * zaehlen also nur die Erwachsenen.
 *
 * Bewusst als eigene Funktion: Aendert sich die Rechtslage oder die
 * Altersgrenze, ist das die eine Stelle, die angepasst wird.
 */
export function taxablePersons(input: { adults: number; children: number }): number {
  return Math.max(0, input.adults);
}

/**
 * Ein Abschnitt des Aufenthalts mit einheitlichem Satz. Mehrere Abschnitte
 * entstehen nur, wenn der Aufenthalt ueber einen Satzwechsel reicht.
 */
export type CityTaxBand = {
  /** Satz je Person und Nacht, als Dezimalzahl. */
  rate: string;
  /** Naechte in diesem Abschnitt. */
  nights: number;
  /** Erste und letzte Nacht des Abschnitts, YYYY-MM-DD. */
  from: string;
  to: string;
  /** Betrag des Abschnitts. */
  amount: string;
};

export type CityTaxResult = {
  /** Abgabepflichtige Personen. */
  persons: number;
  nights: number;
  bands: CityTaxBand[];
  /** Gesamtbetrag der Abgabe. */
  total: string;
  /** True, wenn im Aufenthalt mehr als ein Satz gilt. */
  mixed: boolean;
};

/**
 * Rechnet die Abgabe fuer die angegebenen Naechte.
 *
 * `nights` sind die Uebernachtungen als YYYY-MM-DD - der Abreisetag ist
 * keine Nacht und darf nicht enthalten sein (lib/hotel/rate-calendar.ts
 * liefert genau das mit stayNights).
 */
export function calculateCityTax(input: {
  nights: readonly string[];
  persons: number;
}): CityTaxResult {
  const persons = Math.max(0, Math.trunc(input.persons));
  const naechte = [...input.nights].sort();

  if (persons === 0 || naechte.length === 0) {
    return { persons, nights: naechte.length, bands: [], total: "0.00", mixed: false };
  }

  const bands: CityTaxBand[] = [];

  for (const nacht of naechte) {
    const satz = rateForNight(nacht);
    const letzter = bands[bands.length - 1];

    // Aufeinanderfolgende Naechte mit demselben Satz werden zu einem
    // Abschnitt zusammengefasst - der Gast soll keine Liste aus Einzeltagen
    // lesen muessen.
    if (letzter && letzter.rate === satz) {
      letzter.nights += 1;
      letzter.to = nacht;
      letzter.amount = fromCents(toCents(satz) * persons * letzter.nights);
      continue;
    }

    bands.push({
      rate: satz,
      nights: 1,
      from: nacht,
      to: nacht,
      amount: fromCents(toCents(satz) * persons),
    });
  }

  const summe = bands.reduce((cents, band) => cents + toCents(band.amount), 0);

  return {
    persons,
    nights: naechte.length,
    bands,
    total: fromCents(summe),
    mixed: new Set(bands.map((b) => b.rate)).size > 1,
  };
}
