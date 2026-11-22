// Rendert Seiten der Next.js-Anwendung (A) statisch zu HTML, damit die
// Blade-Seiten Wort fuer Wort und Klasse fuer Klasse damit verglichen werden
// koennen (tests/Feature/Web/PageParityTest.php).
//
// - Bundelt die ORIGINALEN Seiten aus app/ mit esbuild (aus den
//   node_modules des uebergeordneten Arbeitsverzeichnisses).
// - next/link, next/image, next/font, next/navigation werden durch einfache
//   Gegenstuecke ersetzt; die Datenbank durch einen Platzhalter, der abbricht.
// - Seiten, die Daten aus der Datenbank brauchen, erhalten die in
//   PAGES[...].props angegebenen Werte bzw. werden nicht automatisch
//   verglichen (siehe docs/FORTSCHRITT.md).
//
// Aufruf: powershell -File tests/Parity/render.ps1
import { execSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

import { A_ROOT } from './loader.mjs';

const REFERENCE = 'acb5aae';
const HERE = path.dirname(fileURLToPath(import.meta.url));
const OUT = path.resolve(HERE, '../../Fixtures/pages');
const BUILD = path.resolve(HERE, '../../../storage/framework/testing/page-render');

const head = execSync('git rev-parse --short=7 HEAD~0', { cwd: A_ROOT }).toString().trim();
const committed = execSync('git rev-parse --short=7 acb5aae', { cwd: A_ROOT }).toString().trim();
const dirty = execSync('git status --porcelain -- app components lib', { cwd: A_ROOT }).toString().trim();
if (dirty !== '') {
    console.error('ABBRUCH: app/, components/ oder lib/ von A haben lokale Aenderungen.');
    process.exit(1);
}
const diff = execSync(`git diff --stat ${REFERENCE} -- app components lib`, { cwd: A_ROOT }).toString().trim();
if (diff !== '') {
    console.error(`ABBRUCH: app/, components/, lib/ weichen von ${REFERENCE} ab (HEAD ${head}).`);
    process.exit(1);
}

const require = createRequire(path.join(A_ROOT, 'package.json'));
const esbuild = require('esbuild');

const STUBS = {
    'next/link': `import { jsx } from 'react/jsx-runtime';
        export default function Link({ href, children, prefetch, scroll, replace, ...rest }) {
            return jsx('a', { href: typeof href === 'string' ? href : String(href?.pathname ?? ''), ...rest, children });
        }`,
    'next/image': `import { jsx } from 'react/jsx-runtime';
        export default function Image({ src, alt, fill, priority, quality, placeholder, sizes, ...rest }) {
            return jsx('img', { src: typeof src === 'string' ? src : src?.src, alt, sizes, ...rest });
        }`,
    'next/font/google': `const f = () => ({ className: '', variable: '', style: {} });
        export const Geist = f; export const Geist_Mono = f; export default f;`,
    'next/navigation': `export const usePathname = () => '/'; export const useRouter = () => ({ push() {}, replace() {}, refresh() {} });
        export const useSearchParams = () => new URLSearchParams(); export const notFound = () => { throw new Error('notFound'); };
        export const redirect = () => { throw new Error('redirect'); };`,
    'next/headers': `export const cookies = async () => ({ get: () => undefined }); export const headers = async () => new Map();`,
    'next/server': `export const NextResponse = { json: () => null };`,
    'server-only': `export {};`,
    // Das Widget erzeugt die Termine ab "heute" im Browser. Im statischen
    // Vergleich ausgenommen (gleiche Markierung wie in Blade), geprueft im
    // Browsertest.
    '@/components/ReservationWidget': `import { jsx } from 'react/jsx-runtime';
        export default function ReservationWidget() { return jsx('div', { 'data-parity-skip': 'reservation-widget' }); }`,
    // Nachbildung der Prisma-Abfragen mit festen Testdaten je Seite
    // (globalThis.__FAKE_DB). Nicht hinterlegte Modelle brechen ab.
    '@/prisma/db': `
        const matches = (row, cond) => Object.entries(cond).every(([k, v]) => row[k] === v);
        const builder = (name, rows) => {
            let current = rows;
            const api = {
                where(cond) { if (cond && typeof cond === 'object') current = current.filter((r) => matches(r, cond)); return api; },
                select() { return api; }, orderBy() { return api; }, include() { return api; }, take() { return api; }, skip() { return api; },
                async first(cond) { const list = cond ? current.filter((r) => matches(r, cond)) : current; return list[0] ?? null; },
                async all() { return current; },
            };
            return api;
        };
        const model = (ns, name) => {
            const rows = globalThis.__FAKE_DB?.[name];
            if (!rows) throw new Error('Seitenvergleich: keine Testdaten fuer ' + ns + '.' + name);
            return builder(name, rows);
        };
        const nsProxy = (ns) => new Proxy({}, { get: (_, name) => (typeof name === 'string' ? model(ns, name) : undefined) });
        export const db = { orm: new Proxy({}, { get: (_, ns) => nsProxy(String(ns)) }),
            transaction() { throw new Error('Seitenvergleich: Schreibzugriff ist verboten.'); } };`,
};

const stubPlugin = {
    name: 'stubs',
    setup(build) {
        build.onResolve({ filter: /.*/ }, (args) => (Object.hasOwn(STUBS, args.path) ? { path: args.path, namespace: 'stub' } : undefined));
        build.onLoad({ filter: /.*/, namespace: 'stub' }, (args) => ({ contents: STUBS[args.path], loader: 'js', resolveDir: A_ROOT }));
        build.onResolve({ filter: /^@\// }, (args) => build.resolve(`./${args.path.slice(2)}`, { kind: args.kind, resolveDir: A_ROOT }));
    },
};

// Seiten ohne Datenbankbezug. name -> Datei relativ zu A, URL der Laravel-Seite.
const PAGES = [
    { name: 'home', file: 'app/page.tsx', url: '/' },
    { name: 'impressum', file: 'app/impressum/page.tsx', url: '/impressum' },
    { name: 'datenschutz', file: 'app/datenschutz/page.tsx', url: '/datenschutz' },
    { name: 'kontakt', file: 'app/kontakt/page.tsx', url: '/kontakt' },
    { name: 'fruehstueck', file: 'app/fruehstueck/page.tsx', url: '/fruehstueck' },
    { name: 'not-found', file: 'app/not-found.tsx', url: '/gibt-es-nicht' },
    { name: 'login', file: 'app/login/page.tsx', url: '/login' },
    // Werte wie database/seeders/HotelSeeder.php (Laravel-Testdatenbank).
    { name: 'agb', file: 'app/agb/page.tsx', url: '/agb', db: { Hotel: [{ id: 1, checkInFrom: '16:00:00', checkOutUntil: '12:00:00', currency: 'EUR' }] } },
    { name: 'stornobedingungen', file: 'app/stornobedingungen/page.tsx', url: '/stornobedingungen', db: {
        RatePlan: [
            { id: 1, name: 'Standard ohne Fruehstueck', cancellationPolicyId: 1, active: true },
            { id: 2, name: 'Standard mit Fruehstueck', cancellationPolicyId: 1, active: true },
        ],
        CancellationPolicy: [{
            id: 1, name: 'Standard-Stornierungsbedingungen', description: 'Kostenlose Stornierung bis 3 Tage vor Anreise.',
            noShowFeePercent: '100.00', active: true,
            rules: [{ appliesFromDaysBefore: 3, basis: 'PERCENT_OF_TOTAL', feePercent: '100.00', feeAmount: null }],
        }],
    } },
    // Daten aus tests/Fixtures/pages/_seed-db.json (export-seed-db.php, ParitySeeder)
    { name: 'hotel', file: 'app/hotel/page.tsx', url: '/hotel', db: 'seed' },
    { name: 'gassenverkauf', file: 'app/restaurant/gassenverkauf/page.tsx', url: '/restaurant/gassenverkauf', db: 'seed' },
    { name: 'restaurant', file: 'app/restaurant/page.tsx', url: '/restaurant', db: 'seed' },
    // Reine Client-Seite: <main> entsteht im Browser und wird im Browsertest
    // verglichen (tests/Browser/booking-flow.mjs); hier Navigation, Fuss und
    // Metadaten (aus layout.tsx).
    { name: 'buchen', file: 'app/hotel/buchen/page.tsx', url: '/hotel/buchen', skipMain: 'booking', metaFile: 'app/hotel/buchen/layout.tsx' },
    { name: 'speisekarte', file: 'app/restaurant/speisekarte/page.tsx', url: '/restaurant/speisekarte', db: 'seed' },
];

const SEED = (() => {
    try {
        return JSON.parse(readFileSync(path.join(OUT, '_seed-db.json'), 'utf8')).tables;
    } catch {
        return null;
    }
})();

const only = process.argv.slice(2);
mkdirSync(OUT, { recursive: true });
mkdirSync(BUILD, { recursive: true });

const React = require('react');
const { prerenderToNodeStream } = require('react-dom/static');

/** Wartet auf alle (auch asynchronen) Komponenten und liefert reines HTML. */
async function renderToHtml(element) {
    const { prelude } = await prerenderToNodeStream(element);
    let html = '';
    for await (const chunk of prelude) html += chunk;
    // Hilfskommentare und Platzhalter von React fuer den Vergleich entfernen
    return html.replace(/<!--\/?\$\??-->|<!-- -->/g, '').replace(/<template[^>]*><\/template>/g, '');
}

// robots.txt und sitemap.xml mit den Serialisierern von Next.js selbst.
// Basisadresse wie APP_URL der Laravel-Testumgebung.
if (only.length === 0 || only.includes('seo')) {
    process.env.NEXT_PUBLIC_SITE_URL = 'http://localhost';
    const { resolveRobots, resolveSitemap } = require('next/dist/build/webpack/loaders/metadata/resolve-route-data.js');
    for (const [name, file, serialize] of [['robots', 'app/robots.ts', resolveRobots], ['sitemap', 'app/sitemap.ts', resolveSitemap]]) {
        const outfile = path.join(BUILD, `${name}.mjs`);
        await esbuild.build({ entryPoints: [path.join(A_ROOT, file)], outfile, bundle: true, platform: 'node', format: 'esm', logLevel: 'error', plugins: [stubPlugin] });
        const mod = await import(pathToFileURL(outfile).href + `?t=${Date.now()}`);
        writeFileSync(path.join(OUT, `_route-${name}.json`), JSON.stringify({ source: `A @ ${REFERENCE}`, file, body: serialize(await mod.default()) }));
        console.log(`  ${name.padEnd(12)} Route`);
    }
}

for (const page of PAGES.filter((p) => only.length === 0 || only.includes(p.name))) {
    const outfile = path.join(BUILD, `${page.name}.mjs`);
    await esbuild.build({
        entryPoints: [path.join(A_ROOT, page.file)],
        outfile,
        bundle: true,
        platform: 'node',
        format: 'esm',
        jsx: 'automatic',
        logLevel: 'error',
        plugins: [stubPlugin],
        external: ['react', 'react-dom', 'react/jsx-runtime'],
        nodePaths: [path.join(A_ROOT, '..', 'node_modules')],
        banner: { js: `import { createRequire as __cr } from 'module'; const require = __cr(${JSON.stringify(path.join(A_ROOT, 'package.json'))});` },
    });

    if (page.db === 'seed' && !SEED) throw new Error('Zuerst php tests/Parity/export-seed-db.php ausfuehren.');
    globalThis.__FAKE_DB = page.db === 'seed' ? SEED : (page.db ?? {});
    const mod = await import(pathToFileURL(outfile).href + `?t=${Date.now()}`);
    const Page = mod.default;
    // Asynchrone Server-Seiten: Ergebnis vorab aufloesen.
    const isAsync = Page.constructor?.name === 'AsyncFunction';
    const element = isAsync ? await Page(page.props ?? {}) : React.createElement(Page, page.props ?? {});
    let html = await renderToHtml(element);
    if (page.skipMain) html = html.replace('<main ', `<main data-parity-skip="${page.skipMain}" `);
    let metadata = mod.metadata ?? null;
    if (page.metaFile) {
        const metaOut = path.join(BUILD, `${page.name}-meta.mjs`);
        await esbuild.build({ entryPoints: [path.join(A_ROOT, page.metaFile)], outfile: metaOut, bundle: true, platform: 'node', format: 'esm', jsx: 'automatic', logLevel: 'error', plugins: [stubPlugin], external: ['react', 'react-dom', 'react/jsx-runtime'] });
        metadata = (await import(pathToFileURL(metaOut).href + `?t=${Date.now()}`)).metadata;
    }

    writeFileSync(path.join(OUT, `${page.name}.json`), JSON.stringify({
        source: `A @ ${REFERENCE}`,
        file: page.file,
        url: page.url,
        metadata,
        html,
    }));
    console.log(`  ${page.name.padEnd(12)} ${html.length} Zeichen HTML`);
}
