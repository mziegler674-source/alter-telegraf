// Vergleicht das waagrechte Ueberlaufen der Laravel-Seiten mit den
// ORIGINAL-Seiten der Quelle (statisch gerendert, tests/Fixtures/pages),
// beide mit demselben CSS im selben Chrome. Zeigt, ob ein Ueberlaufen aus
// der Quelle stammt oder durch die Uebertragung entstanden ist.
//
// Seit der L1-Korrektur (Entscheidung 22.11.2026) gilt strenger: Laravel darf
// bei KEINER Breite waagrecht ueberlaufen, auch wenn A es tut.
import { readFileSync, writeFileSync, mkdirSync, readdirSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { launch } from './cdp.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const APP = path.resolve(HERE, '../..');
const BUILD = path.join(APP, 'storage/framework/testing/browser');
const BASE = process.env.BASE_URL ?? 'http://127.0.0.1:8123';
mkdirSync(BUILD, { recursive: true });
const manifest = JSON.parse(readFileSync(path.join(APP, 'public/build/manifest.json'), 'utf8'));
const css = pathToFileURL(path.join(APP, 'public/build', manifest['resources/css/app.css'].file)).href;
const pub = pathToFileURL(path.join(APP, 'public')).href;

const fixtures = readdirSync(path.join(APP, 'tests/Fixtures/pages')).filter((f) => /^[^_].*\.json$/.test(f))
    .map((f) => JSON.parse(readFileSync(path.join(APP, 'tests/Fixtures/pages', f), 'utf8')));
const OVER = `document.documentElement.scrollWidth - document.documentElement.clientWidth`;

const browser = await launch();
let regress = 0;
try {
    const p = await browser.newPage();
    await p.init({ block: ['*google.com*'] });
    for (const width of [320, 375, 768, 1280]) {
        await p.viewport(width, 800);
        for (const f of fixtures) {
            // Bildpfade auf public/ umbiegen, damit Bilder wie bei Laravel laden
            const html = f.html.replace(/(src|href)="\/(images|build)\//g, `$1="${pub}/$2/`);
            const file = path.join(BUILD, `a-static-${path.basename(f.file).replace(/\W/g, '_')}-${f.url.replace(/\W/g, '_')}.html`);
            writeFileSync(file, `<!doctype html><html lang="de" class="h-full antialiased"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="${css}"></head><body class="min-h-full flex flex-col">${html}</body></html>`);
            await p.goto(pathToFileURL(file).href);
            await new Promise((r) => setTimeout(r, 150));
            const oa = await p.eval(OVER);
            await p.goto(`${BASE}${f.url}`);
            await new Promise((r) => setTimeout(r, 150));
            const ol = await p.eval(OVER);
            if (oa > 0 || ol > 0) {
                const flag = ol > oa ? 'NEU DURCH LARAVEL' : ol > 0 ? 'Laravel ueberlaeuft (L1)' : 'nur in A, in Laravel behoben (L1)';
                if (ol > 0) regress++;
                console.log(`  ${String(width).padStart(4)}px ${f.url.padEnd(28)} A: ${String(oa).padStart(3)} px  Laravel: ${String(ol).padStart(3)} px  -> ${flag}`);
            }
        }
    }
} finally {
    await browser.close();
}
console.log(regress === 0 ? 'Laravel laeuft bei keiner Breite waagrecht ueber.' : `${regress} Faelle, in denen Laravel waagrecht ueberlaeuft.`);
process.exit(regress === 0 ? 0 : 1);
