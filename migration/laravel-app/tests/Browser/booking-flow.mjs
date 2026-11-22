// Browsertest: Buchungsstrecke /hotel/buchen von Laravel gegen das ORIGINAL
// (app/hotel/buchen/page.tsx, A @ acb5aae). Beide Seiten laufen im selben
// Chrome gegen DENSELBEN Laravel-Testserver und dieselbe Testdatenbank
// (A ueber tests/Browser/a-server.mjs). Nach jedem Schritt: sichtbarer
// Text, Elemente, Klassen und Zustaende von <main> identisch?
//
// Durchgaenge:
//   1. Hauptablauf: Suche, Fruehstueck, Zimmerdetails und Galerie,
//      Bettwahl, Gastdaten mit Fehlern, Aktionscode, Preisaenderung vor dem
//      Absenden (409, keine Buchung), Absenden, Bestaetigung.
//   2. 8 Naechte, 2 Erwachsene + 1 Kind: Langzeitrabatt, Kurtaxe, Kinder.
//   3. Rate mit Kartengarantie ohne Zahlungsanbieter: Meldung, keine Buchung.
//
// Aufruf: powershell -File tests/Browser/run.ps1
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildPages, startProxy } from './a-server.mjs';
import { launch } from './cdp.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const APP = path.resolve(HERE, '../..');
const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8123';
const PHP = process.env.PHP_BIN ?? 'php';
const SNAP = readFileSync(path.join(HERE, 'snapshot.js'), 'utf8');

const fixture = (...args) => execFileSync(PHP, ['tests/Browser/fixture.php', ...args], { cwd: APP, encoding: 'utf8' });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

let failures = 0;
let checks = 0;
const check = (ok, label, detail = '') => {
    checks++;
    console.log(`${ok ? '  ok  ' : '  FEHLER'} ${label}`);
    if (!ok) {
        failures++;
        if (detail) console.log(detail);
    }
};
const diff = (a, b) => {
    const la = a.split('\n');
    const lb = b.split('\n');
    for (let i = 0; i < Math.max(la.length, lb.length); i++) {
        if (la[i] !== lb[i]) return `    Zeile ${i + 1}\n    A:       ${la[i]}\n    Laravel: ${lb[i]}`;
    }
    return '';
};

fixture('reset');
await buildPages({ buchen: 'app/hotel/buchen/page.tsx' });
const proxy = await startProxy({ backend: BASE });
const browser = await launch();

try {
    const a = await browser.newPage();
    const l = await browser.newPage();
    await a.init();
    await l.init();

    async function open() {
        await Promise.all([a.goto(`${proxy.url}/a/buchen`), l.goto(`${BASE}/hotel/buchen`)]);
        await Promise.all([a.eval(SNAP + ";window.__seite='a'"), l.eval(SNAP + ";window.__seite='l'")]);
        await a.waitFor(`document.querySelector('main button')`);
        await l.waitFor(`document.querySelector('main button')`);
    }

    // Warten, bis beide Seiten nicht mehr arbeiten (kein "…"/"..." im Knopf).
    const idle = async () => {
        for (const p of [a, l]) {
            await p.waitFor('window.__pending === 0', 10000);
            await p.waitFor(`![...document.querySelectorAll('main button')].some((b) => /(läuft|gesendet|Prüfen …)/.test(b.textContent))`, 10000);
        }
        await sleep(150);
    };

    // Beide Seiten gleich behandeln. "M" ist <main>.
    const both = async (js, wait = 120) => {
        await idle();
        const code = `(() => { const M = document.querySelector('main'); ${js} })()`;
        await Promise.all([a.eval(code), l.eval(code)]);
        await sleep(wait);
    };
    let n = 0;
    const same = async (label, prep = '') => {
        n++;
        await idle();
        const code = `(() => { const M = document.querySelector('main'); ${prep}; return __snap(M); })()`;
        const [ra, rl] = await Promise.all([a.eval(code), l.eval(code)]);
        const norm = (r) => ({ text: unify(r.text), elements: r.elements.map(unify) });
        const [sa, sl] = [norm(ra), norm(rl)];
        const id = String(n).padStart(2, '0');
        check(sa.text === sl.text, `${id} ${label}: Text`, diff(sa.text, sl.text));
        check(sa.elements.join('\n') === sl.elements.join('\n'), `${id} ${label}: Elemente/Klassen/Zustand`, diff(sa.elements.join('\n'), sl.elements.join('\n')));
    };

    const btn = (text, nth = 0) => `{ const b = [...M.querySelectorAll('button')].filter((x) => x.textContent.trim() === ${JSON.stringify(text)})[${nth}]; if (!b) throw new Error('Knopf ' + ${JSON.stringify(text)} + ' fehlt | ' + M.innerText.slice(0, 600)); b.click(); }`;
    const fill = (id, value) => `{ const el = document.getElementById(${JSON.stringify(id)}); __act.set(el, ${JSON.stringify(value)}.replace('{seite}', window.__seite)); __act.blur(el); }`;
    // Je Seite eine eigene E-Mail ("{seite}" = a bzw. l) - im Vergleich vereinheitlicht.
    const unify = (t) => t.replace(/\.(a|l)@example\.invalid/g, '.x@example.invalid');
    const dates = (checkIn, checkOut) => `{ const d = M.querySelectorAll('input[type=date]'); __act.set(d[0], ${JSON.stringify(checkIn)}); __act.set(d[1], ${JSON.stringify(checkOut)}); }`;
    const selects = (adults, children) => `{ const s = M.querySelectorAll('select'); __act.set(s[0], ${JSON.stringify(adults)}); __act.set(s[1], ${JSON.stringify(children)}); }`;
    const guest = (g) => Object.entries(g).map(([k, v]) => fill(k, v)).join('');
    const maskNumber = `{ const p = [...M.querySelectorAll('p')].find((x) => x.previousElementSibling?.innerText?.trim().toUpperCase() === 'BUCHUNGSNUMMER'); if (p) p.textContent = 'AT-XXXX'; }`;

    // ===== Durchgang 1 ======================================================
    console.log('Durchgang 1: Hauptablauf');
    await open();
    check((await l.cookies()).length === 0, 'Buchungsseite setzt beim Laden kein Cookie');
    await same('Schritt 1, leer');
    await both(dates('2027-03-10', '2027-03-12'));
    await same('Daten eingetragen');
    await both(btn('Zimmer suchen'), 300);
    await same('Schritt 2, Ergebnis');
    await both(`M.querySelector('input[type=checkbox]').click()`, 300);
    await same('Frühstück dazu');
    await both(btn('Zimmer ansehen'));
    await same('Zimmerdetails offen');
    await both(`M.querySelector('[aria-label="Nächstes Bild"]').click()`);
    await same('Galerie: nächstes Bild');
    await both(`M.querySelector('[aria-label="Bild 3 anzeigen"]').click()`);
    await same('Galerie: Vorschaubild 3');
    await both(`document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))`);
    await same('Escape schließt');
    await both(btn('Zimmer ansehen'));
    await both(btn('Zimmer auswählen'));
    await same('Auswahl aus dem Dialog, Bett fehlt');
    await both(btn('Weiter'));
    await same('Weiter ohne Bett bleibt in Schritt 2');
    await both(`M.querySelectorAll('input[type=radio]')[1].click()`);
    await same('Bett gewählt');
    await both(btn('Weiter'));
    await same('Schritt 3, leer');
    await both(btn('Weiter zur Prüfung'));
    await same('Alle Fehler angezeigt');
    await both(guest({ firstName: 'Anna1', email: 'anna@', phone: '0664 12', postalCode: '801' }));
    await same('Fehler einzelner Felder');
    await both(guest({ countryCode: 'DE' }));
    await same('Land gewechselt: PLZ-Regel von DE');
    await both(guest({
        firstName: 'Anna', lastName: "O'Brien-Müller", email: 'anna.{seite}@example.invalid', phone: '0664 1234567',
        street: 'Teststraße 1', countryCode: 'AT', postalCode: '8010', city: 'Graz', message: 'Browsertest – bitte ignorieren',
    }));
    await same('Gastdaten gültig');
    await both(btn('Weiter zur Prüfung'));
    await same('Schritt 4, Übersicht');
    await both(`__act.set(document.getElementById('aktionscode'), 'falsch')`);
    await both(btn('Anwenden'), 300);
    // Eigenheit der Quelle: search() setzt immer Schritt 2 - "Anwenden"
    // fuehrt zur Zimmerwahl zurueck, die Auswahl bleibt erhalten (U1).
    await same('Anwenden: zurück in Schritt 2, Auswahl bleibt');
    await both(btn('Weiter'));
    await both(btn('Weiter zur Prüfung'));
    await same('Unbekannter Aktionscode in Schritt 4');
    await both(btn('Entfernen'), 300);
    await same('Entfernen: wieder Schritt 2');
    await both(btn('Weiter'));
    await both(btn('Weiter zur Prüfung'));
    await same('Code entfernt, Schritt 4');
    await both(`M.querySelectorAll('input[type=checkbox]')[0].click()`);
    await same('AGB bestätigt, Datenschutz fehlt (Absenden gesperrt)');
    await both(`M.querySelectorAll('input[type=checkbox]')[1].click()`);
    await same('Beides bestätigt');

    // Preis aendert sich zwischen Uebersicht und Absenden
    const before = JSON.parse(fixture('bookings')).length;
    fixture('dz-price', '149.00');
    await both(btn('Buchung absenden'), 600);
    await same('Preis geändert: Hinweis, nichts gebucht');
    check(JSON.parse(fixture('bookings')).length === before, 'Bei geändertem Preis entsteht keine Buchung');

    // Absenden: zuerst A, dann Laravel (gleicher Bestand vorher)
    await a.eval(`(() => { const M = document.querySelector('main'); ${btn('Buchung absenden')} })()`);
    await a.waitFor(`document.querySelector('main').innerText.includes('Vielen Dank für Ihre Buchung')`, 10000);
    await l.eval(`(() => { const M = document.querySelector('main'); ${btn('Buchung absenden')} })()`);
    await l.waitFor(`document.querySelector('main').innerText.includes('Vielen Dank für Ihre Buchung')`, 10000);
    await same('Bestätigung (Buchungsnummer ausgeblendet)', maskNumber);
    const booked = JSON.parse(fixture('bookings'));
    check(booked.length === before + 2, 'Je eine Buchung von A und Laravel in der Testdatenbank', JSON.stringify(booked));
    check(booked.slice(-2).every((b) => b.total_amount === booked.at(-1).total_amount), 'Beide Buchungen mit demselben Gesamtbetrag', JSON.stringify(booked.slice(-2)));
    check((await l.cookies()).some((c) => c.name.endsWith('session')), 'Sitzung erst nach der ersten Anfrage');
    fixture('dz-price', '139.00');

    // ===== Durchgang 2 ======================================================
    console.log('Durchgang 2: 8 Nächte, Kind, Langzeitrabatt, Kurtaxe');
    await open();
    await both(dates('2027-03-10', '2027-03-18') + selects('2', '1'));
    await same('Schritt 1 mit Kind');
    await both(btn('Zimmer suchen'), 300);
    await same('Schritt 2, Rabatt auf der Karte');
    await both(btn('Auswählen'));
    await both(`M.querySelectorAll('input[type=radio]')[0].click()`);
    await both(btn('Weiter'));
    await both(guest({ firstName: 'Ben', lastName: 'Test', email: 'ben.{seite}@example.invalid', phone: '+49 30 1234567', street: 'Weg 2', countryCode: 'DE', postalCode: '10115', city: 'Berlin' }));
    await both(btn('Weiter zur Prüfung'));
    await same('Schritt 4 mit Rabatt und Kurtaxe');
    await both(`M.querySelector('details summary').click()`);
    await same('Preis je Nacht aufgeklappt');
    await both(btn('Zurück'));
    await same('Zurück zu Schritt 3 (Daten bleiben)');

    // ===== Durchgang 3 ======================================================
    console.log('Durchgang 3: Kartengarantie ohne Zahlungsanbieter');
    fixture('guarantee', 'on');
    await open();
    await both(dates('2027-04-06', '2027-04-07') + selects('1', '0'));
    await both(btn('Zimmer suchen'), 300);
    await both(btn('Auswählen'));
    await both(btn('Weiter'));
    await both(guest({ firstName: 'Cora', lastName: 'Test', email: 'cora.{seite}@example.invalid', phone: '+43 316 123456', street: 'Gasse 3', postalCode: '8020', city: 'Graz' }));
    await both(btn('Weiter zur Prüfung'), 600);
    await same('Schritt 4: Kartenfeld nicht verfügbar');
    const vorher = JSON.parse(fixture('bookings')).length;
    await both(`M.querySelectorAll('input[type=checkbox]')[0].click(); M.querySelectorAll('input[type=checkbox]')[1].click()`);
    await both(btn('Buchung absenden'), 400);
    await same('Absenden ohne Karte: Meldung');
    check(JSON.parse(fixture('bookings')).length === vorher, 'Ohne Kartenhinterlegung keine Buchung');
    fixture('guarantee', 'off');

    const jsErrors = (p) => p.errors.filter((e) => !/Failed to load resource|net::|503|409|Service Unavailable|Conflict/.test(e));
    check(jsErrors(l).length === 0, 'Keine JavaScript-Fehler (Laravel)', jsErrors(l).join('\n'));
    check(jsErrors(a).length === 0, 'Keine JavaScript-Fehler (A)', jsErrors(a).join('\n'));
} finally {
    await browser.close();
    await proxy.close();
}

console.log(failures === 0 ? `\nBuchungsstrecke: ${checks} Prüfungen, alles gleich.` : `\nBuchungsstrecke: ${failures} von ${checks} Prüfungen weichen ab.`);
process.exit(failures === 0 ? 0 : 1);
