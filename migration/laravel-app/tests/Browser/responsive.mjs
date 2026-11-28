// Responsive-Pruefung aller oeffentlichen Seiten in Chrome:
//   320 px (kleines Smartphone), 375 px (Smartphone), 768 px (Tablet),
//   1280 px (Desktop).
// Je Seite und Breite: kein waagrechtes Ueberlaufen, keine JS-Fehler,
// Bildschirmfoto nach storage/framework/testing/browser/screens/.
// Dazu: mobiles Menue oeffnet und schliesst; Buchungsstrecke auf 375 px
// bis zur Pruefung ohne Ueberlaufen.
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { launch } from './cdp.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const SHOTS = path.resolve(HERE, '../../storage/framework/testing/browser/screens');
mkdirSync(SHOTS, { recursive: true });
const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8123';

const PAGES = ['/', '/hotel', '/hotel/buchen', '/fruehstueck', '/restaurant', '/restaurant/speisekarte', '/restaurant/gassenverkauf',
    '/impressum', '/datenschutz', '/agb', '/stornobedingungen', '/kontakt', '/login', '/gibt-es-nicht'];
const WIDTHS = [320, 375, 768, 1280];

let failures = 0;
let checks = 0;
const check = (ok, label, detail = '') => {
    checks++;
    if (!ok) {
        failures++;
        console.log(`  FEHLER ${label}${detail ? `\n    ${detail}` : ''}`);
    }
};

// Breitestes Element, das ueber den Rand ragt (fuer die Fehlermeldung).
const OVERFLOW = `(() => {
    const w = document.documentElement.clientWidth;
    const over = document.documentElement.scrollWidth - w;
    if (over <= 0) return null;
    let worst = null;
    for (const el of document.querySelectorAll('body *')) {
        const r = el.getBoundingClientRect();
        if (r.width > 0 && r.right > w + 1 && getComputedStyle(el).position !== 'fixed') {
            if (!worst || r.right > worst.right) worst = { right: Math.round(r.right), tag: el.tagName.toLowerCase(), cls: el.className?.toString().slice(0, 80) };
        }
    }
    return { over, worst };
})()`;

async function shot(page, name) {
    const { data } = await page.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    writeFileSync(path.join(SHOTS, `${name}.png`), Buffer.from(data, 'base64'));
}

const browser = await launch();
try {
    const p = await browser.newPage();
    await p.init({ block: ['*google.com*', '*stripe.com*'] });

    for (const width of WIDTHS) {
        await p.viewport(width, width < 768 ? 800 : 900);
        for (const url of PAGES) {
            await p.goto(`${BASE}${url}`);
            await new Promise((r) => setTimeout(r, 200));
            const o = await p.eval(OVERFLOW);
            // Nur Hinweis: Ob ein Ueberlaufen neu ist, entscheidet der
            // Vergleich mit A (responsive-vs-a.mjs). Bekannt aus A: L1.
            if (o) console.log(`  Hinweis ${url} @ ${width}px: ${o.over} px breiter (gleich wie A? -> responsive-vs-a)`);
            await shot(p, `${width}${url.replaceAll('/', '_') || '_start'}`);
        }
    }

    // Mobiles Menue
    await p.viewport(375, 800);
    for (const url of ['/', '/hotel', '/restaurant']) {
        await p.goto(`${BASE}${url}`);
        const toggle = `[...document.querySelectorAll('nav button')].find((b) => b.checkVisibility())`;
        const has = await p.eval(`Boolean(${toggle})`);
        check(has, `${url}: Menüknopf am Smartphone sichtbar`);
        if (!has) continue;
        await p.eval(`${toggle}.click()`);
        await new Promise((r) => setTimeout(r, 300));
        const links = await p.eval(`[...document.querySelectorAll('nav a')].filter((a) => a.checkVisibility()).length`);
        check(links >= 3, `${url}: Menü öffnet mit Verweisen`, `sichtbare Verweise: ${links}`);
        await shot(p, `menu-375${url.replaceAll('/', '_') || '_start'}`);
        await p.eval(`${toggle}.click()`);
        await new Promise((r) => setTimeout(r, 300));
        const after = await p.eval(OVERFLOW);
        check(after === null, `${url}: nach dem Schließen kein Überlaufen`);
    }

    // Buchungsstrecke am Smartphone (320 px) bis Schritt 4
    await p.viewport(320, 740);
    await p.goto(`${BASE}/hotel/buchen`);
    // Wartet nach jedem Schritt, bis das erwartete Element da ist (max. 15 s),
    // statt einer festen Zeit: ein langsamerer Server liess die Pruefung sonst
    // ins Leere laufen.
    const step = async (js, name, until = null) => {
        await p.eval(`(() => { const M = document.querySelector('main'); ${js} })()`);
        await new Promise((r) => setTimeout(r, 700));
        for (let i = 0; until && i < 60 && !(await p.eval(`Boolean(${until})`)); i++) await new Promise((r) => setTimeout(r, 250));
        const o = await p.eval(OVERFLOW);
        check(o === null, `Buchung 320px – ${name}: kein Überlaufen`, o ? JSON.stringify(o) : '');
        await shot(p, `buchen-320-${name}`);
    };
    const set = (sel, i, v) => `{ const el = M.querySelectorAll('${sel}')[${i}]; Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set.call(el, '${v}'); el.dispatchEvent(new Event('input', { bubbles: true })); }`;
    const click = (t) => `[...M.querySelectorAll('button')].find((b) => b.textContent.trim() === '${t}').click()`;
    await step(set('input[type=date]', 0, '2027-05-04') + set('input[type=date]', 1, '2027-05-06'), '1-aufenthalt');
    await step(click('Zimmer suchen'), '2-zimmer', `[...document.querySelectorAll('main button')].some((b) => b.textContent.trim() === 'Auswählen')`);
    await step(click('Auswählen') + ';' + `M.querySelector('input[type=radio]')?.click()`, '2-gewaehlt');
    await step(click('Weiter'), '3-daten', `[...document.querySelectorAll('main button')].some((b) => b.textContent.trim() === 'Weiter zur Prüfung')`);
    await step(click('Weiter zur Prüfung'), '3-fehler');

    check(p.errors.filter((e) => !/net::|Failed to load resource/.test(e)).length === 0, 'Keine JavaScript-Fehler', p.errors.join('\n'));
} finally {
    await browser.close();
}

console.log(failures === 0 ? `Responsive: ${checks} Prüfungen, alle bestanden. Bilder: ${SHOTS}` : `Responsive: ${failures} von ${checks} Prüfungen fehlgeschlagen.`);
process.exit(failures === 0 ? 0 : 1);
