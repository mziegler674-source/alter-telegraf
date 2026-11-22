// Browsertest: Reservierungs-Widget von Laravel gegen das ORIGINAL-Widget
// der Quelle (components/ReservationWidget.tsx, A @ acb5aae), beide im
// selben Chrome, Schritt fuer Schritt mit denselben Eingaben.
//
// Zusaetzlich nur Laravel: echtes Absenden an POST /api/reservations
// (Testdatenbank), Cookie erst nach dem Absenden, Google-Karte erst nach
// Klick, keine Anfrage an Google vorher.
//
// Aufruf: powershell -File tests/Browser/run.ps1
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

import { launch } from './cdp.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const APP = path.resolve(HERE, '../..');
const A_ROOT = path.resolve(APP, '../..');
const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8123';
const BUILD = path.join(APP, 'storage/framework/testing/browser');
mkdirSync(BUILD, { recursive: true });

let failures = 0;
const check = (ok, label, detail = '') => {
    console.log(`${ok ? '  ok  ' : '  FEHLER'} ${label}`);
    if (!ok) {
        failures++;
        if (detail) console.log(detail);
    }
};

function diff(a, b) {
    const la = a.split('\n');
    const lb = b.split('\n');
    for (let i = 0; i < Math.max(la.length, lb.length); i++) {
        if (la[i] !== lb[i]) return `    Zeile ${i + 1}\n    A:       ${la[i]}\n    Laravel: ${lb[i]}`;
    }
    return '';
}

// ---- A's Widget fuer den Browser buendeln --------------------------------
const require = createRequire(path.join(A_ROOT, 'package.json'));
const esbuild = require('esbuild');
const entry = path.join(BUILD, 'widget-a-entry.jsx');
writeFileSync(entry, `import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Widget from ${JSON.stringify(path.join(A_ROOT, 'components/ReservationWidget.tsx'))};
// Absenden ohne Server: Antwort wie die Quelle sie bei Erfolg liefert.
window.fetch = async () => new Response(JSON.stringify({ success: true, reservationId: 1, emailSent: true }), { status: 201 });
createRoot(document.getElementById('root')).render(createElement(Widget));
`);
await esbuild.build({
    entryPoints: [entry], outfile: path.join(BUILD, 'widget-a.js'), bundle: true, platform: 'browser', format: 'iife',
    jsx: 'automatic', logLevel: 'error', define: { 'process.env.NODE_ENV': '"production"' },
    nodePaths: [path.join(A_ROOT, '..', 'node_modules')],
});
const manifest = JSON.parse(readFileSync(path.join(APP, 'public/build/manifest.json'), 'utf8'));
const css = pathToFileURL(path.join(APP, 'public/build', manifest['resources/css/app.css'].file)).href;
writeFileSync(path.join(BUILD, 'widget-a.html'), `<!doctype html><html lang="de"><head><meta charset="utf-8">
<link rel="stylesheet" href="${css}"></head><body><div id="root"></div>
<script src="snapshot.js"></script><script src="widget-a.js"></script></body></html>`);
writeFileSync(path.join(BUILD, 'snapshot.js'), readFileSync(path.join(HERE, 'snapshot.js')));

// ---- Ablauf ----------------------------------------------------------------
const browser = await launch();
try {
    const a = await browser.newPage();
    await a.init();
    await a.goto(pathToFileURL(path.join(BUILD, 'widget-a.html')).href);
    await a.waitFor(`document.querySelector('#root button')`);

    const l = await browser.newPage();
    // Google gesperrt: Der Test darf keine Verbindung zu Google aufbauen.
    await l.init({ block: ['*google.com*', '*gstatic.com*', '*googleapis.com*'] });
    await l.goto(`${BASE}/restaurant`);
    await l.eval(readFileSync(path.join(HERE, 'snapshot.js'), 'utf8'));
    await l.waitFor(`document.querySelector('[data-parity-skip] .grid button')`);

    const ROOT_A = `document.getElementById('root')`;
    const ROOT_L = `document.querySelector('[data-parity-skip="reservation-widget"]')`;

    let n = 0;
    const same = async (label) => {
        n++;
        const [sa, sl] = await Promise.all([a.eval(`__snap(${ROOT_A})`), l.eval(`__snap(${ROOT_L})`)]);
        check(sa.text === sl.text, `${String(n).padStart(2, '0')} ${label}: Text`, diff(sa.text, sl.text));
        check(sa.elements.join('\n') === sl.elements.join('\n'), `${String(n).padStart(2, '0')} ${label}: Elemente/Klassen`, diff(sa.elements.join('\n'), sl.elements.join('\n')));
    };
    const both = async (js) => {
        await Promise.all([a.eval(js.replaceAll('ROOT', ROOT_A)), l.eval(js.replaceAll('ROOT', ROOT_L))]);
        await new Promise((r) => setTimeout(r, 60));
    };

    // Cookie-Pruefung zuerst: Seite geladen, nichts abgeschickt.
    check((await l.cookies()).length === 0, 'Restaurantseite setzt beim Laden kein Cookie');

    await same('Schritt 1, Anfang');
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await same('Weiter ohne Datum bleibt gesperrt');
    await both(`__act.clickClosedDate(ROOT)`);
    await same('Klick auf geschlossenen Tag');
    await both(`__act.clickDate(ROOT, 1)`);
    await same('Datum gewaehlt');
    await both(`__act.clickDate(ROOT, 0)`);
    await same('anderes Datum');
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await same('Schritt 2');
    await both(`__act.clickText(ROOT, '18:30')`);
    await same('Uhrzeit gewaehlt');
    await both(`__act.clickText(ROOT, 'Zurück')`);
    await same('zurueck zu Schritt 1 (Auswahl bleibt)');
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await same('Schritt 3');
    for (let i = 0; i < 3; i++) await both(`__act.clickLabel(ROOT, 'Eine Person mehr')`);
    await both(`__act.clickLabel(ROOT, 'Eine Person weniger')`);
    await same('4 Personen');
    for (let i = 0; i < 6; i++) await both(`__act.clickLabel(ROOT, 'Eine Person weniger')`);
    await same('Untergrenze 1 Person');
    for (let i = 0; i < 25; i++) await both(`__act.clickLabel(ROOT, 'Eine Person mehr')`);
    await same('Obergrenze 20 Personen');
    for (let i = 0; i < 17; i++) await both(`__act.clickLabel(ROOT, 'Eine Person weniger')`);
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await same('Schritt 4, leer');
    await both(`__act.type(ROOT, 'Max', 'A1')`);
    await both(`__act.type(ROOT, 'max@beispiel.at', 'anna@')`);
    await both(`__act.type(ROOT, '+43 664 1234567', '12')`);
    await same('Fehlermeldungen bei Eingabe');
    await both(`__act.type(ROOT, 'Max', '')`);
    await same('Vorname geleert');
    await both(`__act.type(ROOT, 'Max', 'Anna')`);
    await both(`__act.type(ROOT, 'Mustermann', "O'Brien-Müller")`);
    await both(`__act.type(ROOT, 'max@beispiel.at', 'anna.browsertest@example.invalid')`);
    await both(`__act.type(ROOT, '+43 664 1234567', '+43 664 1234567')`);
    await both(`__act.type(ROOT, 'Besondere Wünsche oder Hinweise ...', 'Browsertest – bitte ignorieren')`);
    await same('Schritt 4, gueltig');
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await same('Schritt 5, Uebersicht');
    await both(`__act.clickText(ROOT, 'Ändern', 2)`);
    await same('Aendern -> Schritt 3');
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await both(`__act.clickText(ROOT, 'Weiter →')`);
    await same('wieder Schritt 5');

    check((await l.cookies()).length === 0, 'Vor dem Absenden noch kein Cookie');

    await both(`__act.clickText(ROOT, 'Anfrage senden')`);
    await l.waitFor(`document.querySelector('${'[data-parity-skip]'}').innerText.includes('Vielen Dank')`, 8000);
    await a.waitFor(`document.getElementById('root').innerText.includes('Vielen Dank')`);
    await same('Bestaetigung');

    const names = (await l.cookies()).map((c) => c.name);
    check(names.some((n) => n.endsWith('session')), 'Nach dem Absenden besteht eine Sitzung', `    Cookies: ${names.join(', ')}`);
    check(l.requests.some((u) => u.endsWith('/api/csrf-token')), 'Token wurde erst beim Absenden geholt');

    // Google-Karte: vorher keine Anfrage an Google, kein iframe.
    check(!l.requests.some((u) => /google/.test(u)), 'Keine Anfrage an Google vor dem Klick');
    check(await l.eval(`document.querySelectorAll('iframe').length === 0`), 'Kein Karten-iframe vor dem Klick');
    await l.eval(`[...document.querySelectorAll('button')].find((b) => b.innerText.trim().toLowerCase() === 'karte laden').click()`);
    await l.waitFor(`document.querySelector('iframe[src^="https://www.google.com/maps/embed"]')`);
    check(true, 'Karte wird nach Klick eingebunden');
    const hidden = `[...document.querySelectorAll('button')].every((b) => !b.checkVisibility() || b.innerText.trim().toLowerCase() !== 'karte laden')`;
    check(await l.waitFor(hidden, 2000).then(() => true, () => false), 'Hinweisflaeche verschwindet nach Klick');

    check(l.errors.filter((e) => !/ERR_BLOCKED_BY_CLIENT|net::/.test(e)).length === 0, 'Keine JavaScript-Fehler (Laravel)', l.errors.join('\n'));
    check(a.errors.length === 0, 'Keine JavaScript-Fehler (A)', a.errors.join('\n'));
} finally {
    await browser.close();
}

console.log(failures === 0 ? '\nWidget-Browsertest: alles gleich.' : `\nWidget-Browsertest: ${failures} Abweichung(en).`);
process.exit(failures === 0 ? 0 : 1);
