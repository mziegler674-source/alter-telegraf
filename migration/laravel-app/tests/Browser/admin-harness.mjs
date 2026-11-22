// Gemeinsamer Ablauf der Verwaltungs-Browsertests: A's ORIGINAL-Seite (React,
// ueber a-server.mjs gegen die Laravel-API) und die Laravel-Seite fuehren
// dasselbe Szenario aus; nach jedem Schritt muessen sichtbarer Text,
// Elemente, Klassen und Zustaende von <main> gleich sein.
//
// Je Seite: Testdatenbank zuruecksetzen + fixture admin, Szenario auf A,
// erneut zuruecksetzen, Szenario auf Laravel. Beide angemeldet mit dem
// kuenstlichen Konto aus fixture.php (nur Testdatenbank).
import { execFileSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { buildPages, startProxy } from './a-server.mjs';
import { launch } from './cdp.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
export const APP = path.resolve(HERE, '../..');
export const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8123';
const PHP = process.env.PHP_BIN ?? 'php';
const SNAP = readFileSync(path.join(HERE, 'snapshot.js'), 'utf8');
export const LOGIN = { email: 'browsertest-admin@test.invalid', password: 'Browsertest-Passwort-2026' };

export const fixture = (...args) => execFileSync(PHP, ['tests/Browser/fixture.php', ...args], { cwd: APP, encoding: 'utf8' });
export const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
// Ablaufprotokoll fuer die Fehlersuche: DEBUG_HARNESS=1
const dbg = (...args) => { if (process.env.DEBUG_HARNESS) console.log(`    [${new Date().toISOString().slice(11, 23)}]`, ...args); };

/** Kuenstliche Testdateien (kein echter Inhalt). */
export function testFiles() {
    const dir = path.join(APP, 'storage/framework/testing/browser');
    mkdirSync(dir, { recursive: true });
    const pdf = path.join(dir, 'karte-test.pdf');
    writeFileSync(pdf, '%PDF-1.4\n% kuenstliche Testkarte, kein echter Inhalt\n%%EOF\n');
    // Kleinstes gueltiges PNG (1x1, transparent)
    const png = path.join(dir, 'zimmer-test.png');
    writeFileSync(png, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', 'base64'));
    const txt = path.join(dir, 'kein-bild.png');
    writeFileSync(txt, 'Das ist kein Bild, nur Text mit falscher Endung.');
    return { pdf, png, txt };
}

// Hilfen im Seitenkontext. M = <main>. Gleiche Mittel auf beiden Seiten.
const HELPERS = `
window.confirm = () => true;
window.scrollTo = () => {};
window.__h = {
  M: () => document.querySelector('main'),
  btn(text, nth = 0) {
    const hits = [...this.M().querySelectorAll('button')].filter((b) => b.textContent.trim() === text && b.checkVisibility());
    if (!hits[nth]) throw new Error('Kein Knopf ' + text + ' #' + nth);
    hits[nth].click();
  },
  set(el, value) {
    if (!el) throw new Error('Kein Feld fuer ' + value);
    const proto = el.tagName === 'TEXTAREA' ? HTMLTextAreaElement.prototype : el.tagName === 'SELECT' ? HTMLSelectElement.prototype : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(proto, 'value').set.call(el, value);
    el.dispatchEvent(new Event(el.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }));
    if (el.tagName === 'SELECT') el.dispatchEvent(new Event('input', { bubbles: true }));
  },
  input(selector, nth, value) { this.set(this.M().querySelectorAll(selector)[nth], value); },
  /** Feld ueber die Beschriftung (Field-Label) finden */
  field(label, nth = 0) {
    const labels = [...this.M().querySelectorAll('label')].filter((l) => l.querySelector('span')?.textContent.replace(/\\s*\\*$/, '').trim() === label);
    const l = labels[nth];
    if (!l) throw new Error('Kein Feld ' + label);
    return l.querySelector('input, select, textarea');
  },
  fill(label, value, nth = 0) { this.set(this.field(label, nth), value); },
};
`;

export async function harness(pages) {
    await buildPages(pages);

    const browser = await launch();
    const page = await browser.newPage();
    await page.init({ block: ['*google.com*', '*stripe.com*'] });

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

    const reset = (extra = []) => {
        fixture('reset');
        fixture('admin');
        for (const args of extra) fixture(...args);
    };

    async function loginLaravel() {
        await page.goto(`${BASE}/login`);
        await page.eval(`(() => {
            const f = document.querySelector('form[action$="/login"]');
            f.querySelector('[name=email]').value = ${JSON.stringify(LOGIN.email)};
            f.querySelector('[name=password]').value = ${JSON.stringify(LOGIN.password)};
            f.submit();
        })()`);
        await page.waitFor(`location.pathname === '/admin'`, 10000);
    }

    async function idle() {
        await page.waitFor('window.__pending === 0', 10000);
        await page.waitFor(`!/(Wird geladen|werden geladen|wird geladen)/.test(document.querySelector('main')?.innerText ?? '')`, 10000);
        await page.waitFor(`![...document.querySelectorAll('main button')].some((b) => /(\\.\\.\\.|…)$/.test(b.textContent.trim()) && b.disabled)`, 10000);
        await sleep(200);
    }

    // Erst festhalten, wenn sich die Seite nicht mehr aendert.
    async function stableSnap() {
        // Dreimal hintereinander gleich (ca. 0,6 s Ruhe): Ladezustaende ohne
        // Ladetext (leere Liste vor der Antwort) werden so nicht festgehalten.
        let last = null;
        let same = 0;
        for (let i = 0; i < 40; i++) {
            const now = await page.eval(`JSON.stringify(window.__snap(document.querySelector('main')))`);
            same = now === last ? same + 1 : 0;
            if (same >= 2) return JSON.parse(now);
            last = now;
            await sleep(300);
        }
        return JSON.parse(last);
    }

    async function record(url, steps) {
        dbg('goto', url);
        await page.goto(url);
        dbg('geladen');
        await page.eval(SNAP + HELPERS);
        // Erst vergleichen, wenn die Seite initialisiert ist: Vorher steht weder
        // "Wird geladen" im Text noch zaehlt __pending die ersten Anfragen (sie
        // starten vor dem Einspielen von snapshot.js). Ohne diese Wartezeit
        // konnte unter Last ein Zwischenstand verglichen werden (22.11.2026).
        await page.waitFor(`(() => {
            const root = document.getElementById('root');
            if (root) return root.children.length > 0;
            const components = [...document.querySelectorAll('[x-data]')];
            return Boolean(window.Alpine) && components.length > 0 && components.every((el) => el._x_dataStack);
        })()`, 15000);
        await sleep(300);
        await idle();
        const out = [['geladen', await stableSnap()]];
        for (const [label, js] of steps) {
            await idle();
            if (typeof js === 'function') await js(page);
            else await page.eval(`(async () => { const h = window.__h; const M = h.M(); ${js} })()`);
            await sleep(150);
            await idle();
            out.push([label, await stableSnap()]);
        }
        return out;
    }

    async function setFile(selectorJs, file) {
        const { result } = await page.send('Runtime.evaluate', { expression: selectorJs });
        await page.send('DOM.enable');
        await page.send('DOM.setFileInputFiles', { files: [file], objectId: result.objectId });
    }

    /** extra: zusaetzliche fixture-Aufrufe nach dem Zuruecksetzen */
    async function compare(name, aName, lPath, steps, extra = []) {
        try {
            await compareInner(name, aName, lPath, steps, extra);
        } catch (error) {
            // Ein Abbruch ist ein Fehlschlag - nie still uebergehen.
            check(false, `${name}: Abbruch`, `    ${String(error?.stack ?? error).split('\n').slice(0, 4).join('\n    ')}`);
        }
    }

    async function compareInner(name, aName, lPath, steps, extra = []) {
        console.log(`\n== ${name} ==`);
        dbg('reset');
        reset(extra);
        dbg('proxy');
        const proxy = await startProxy({ backend: BASE, login: LOGIN });
        let aRun;
        try {
            aRun = await record(`${proxy.url}/a/${aName}`, steps);
        } finally {
            await proxy.close();
        }

        dbg('reset 2');
        reset(extra);
        dbg('login');
        await loginLaravel();
        const lRun = await record(`${BASE}${lPath}`, steps);

        // Nur die Uhrzeit von Zeitpunkten wie "21.11.2026, 09:41" vereinheitlichen:
        // A und Laravel laufen nacheinander, eine neue Mail entsteht je Lauf.
        // Ebenso zufaellig erzeugte Buchungsnummern NEUER Buchungen; die festen
        // Nummern der Fixture (AT-2026-0001xx) bleiben unveraendert verglichen.
        const norm = (snap) => ({
            text: snap.text.replace(/(\d{2}\.\d{2}\.\d{4}), \d{2}:\d{2}/g, '$1, hh:mm').replace(/AT-\d{4}-(?!0001\d\d)\d{6}/g, 'AT-JJJJ-neu')
                // H1: Laravel nennt seine Konfigurationsdatei .env, A .env.local (gewollte Abweichung).
                .replace(' .env.local,', ' .env,'),
            elements: snap.elements,
        });
        for (let i = 0; i < aRun.length; i++) {
            const label = aRun[i][0];
            const a = norm(aRun[i][1]);
            const l = norm(lRun[i][1]);
            const textOk = a.text === l.text;
            const elOk = a.elements.join('\n') === l.elements.join('\n');
            check(textOk && elOk, `${name}: ${label}`, textOk ? diff(a.elements.join('\n'), l.elements.join('\n')) : diff(a.text, l.text));
        }
    }

    return {
        page,
        compare,
        setFile,
        check,
        async finish(title) {
            check(page.errors.filter((e) => !/net::|Failed to load resource|409|404|400/.test(e)).length === 0, 'Keine JavaScript-Fehler', page.errors.join('\n'));
            await browser.close();
            console.log(failures === 0 ? `\n${title}: ${checks} Prüfungen, alle gleich.` : `\n${title}: ${failures} von ${checks} Prüfungen abweichend.`);
            process.exit(failures === 0 ? 0 : 1);
        },
    };
}
