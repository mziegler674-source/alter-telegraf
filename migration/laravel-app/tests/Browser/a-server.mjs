// Liefert ORIGINAL-Seiten der Quelle (A @ acb5aae) fuer den Browservergleich
// aus und leitet deren API-Aufrufe an den Laravel-Testserver weiter.
//
//   GET  /a/<name>   -> HTML mit dem gebuendelten Original (React)
//   alles andere     -> unveraendert an Laravel (Bilder, /api/...)
//
// Die Quelle kennt kein CSRF-Token. Der Proxy holt deshalb einmal ein Token
// mit Sitzung bei Laravel und setzt es bei jedem POST ein - so laufen A und
// Laravel gegen DIESELBE Testdatenbank und dieselben Endpunkte.
import http from 'node:http';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const APP = path.resolve(HERE, '../..');
export const A_ROOT = path.resolve(APP, '../..');
const BUILD = path.join(APP, 'storage/framework/testing/browser');

const STUBS = {
    'next/link': `import { jsx } from 'react/jsx-runtime';
        export default function Link({ href, children, prefetch, scroll, replace, ...rest }) {
            return jsx('a', { href: typeof href === 'string' ? href : String(href?.pathname ?? ''), ...rest, children });
        }`,
    'next/image': `import { jsx } from 'react/jsx-runtime';
        export default function Image({ src, alt, fill, priority, quality, placeholder, ...rest }) {
            return jsx('img', { src: typeof src === 'string' ? src : src?.src, alt, ...rest });
        }`,
    'next/navigation': `export const usePathname = () => window.__A_PATH ?? window.location.pathname.replace(/^\\/a/, '');
        export const useRouter = () => ({ push() {}, replace() {}, refresh() {} });
        export const useSearchParams = () => new URLSearchParams(window.location.search);`,
};

const stubPlugin = {
    name: 'stubs',
    setup(build) {
        build.onResolve({ filter: /.*/ }, (args) => (Object.hasOwn(STUBS, args.path) ? { path: args.path, namespace: 'stub' } : undefined));
        build.onLoad({ filter: /.*/, namespace: 'stub' }, (args) => ({ contents: STUBS[args.path], loader: 'js', resolveDir: A_ROOT }));
        build.onResolve({ filter: /^@\// }, (args) => build.resolve(`./${args.path.slice(2)}`, { kind: args.kind, resolveDir: A_ROOT }));
    },
};

/** Buendelt eine Seite von A fuer den Browser. pages: { name: 'app/.../page.tsx' } */
export async function buildPages(pages) {
    mkdirSync(BUILD, { recursive: true });
    const require = createRequire(path.join(A_ROOT, 'package.json'));
    const esbuild = require('esbuild');
    const manifest = JSON.parse(readFileSync(path.join(APP, 'public/build/manifest.json'), 'utf8'));
    const css = manifest['resources/css/app.css'].file;

    for (const [name, spec] of Object.entries(pages)) {
        // spec: 'app/.../page.tsx' oder { file, shell, path } - shell umhuellt
        // die Seite wie ein layout.tsx (z. B. HotelAdminShell), path ist der
        // Pfad, den usePathname() melden soll.
        const { file, shell, path: aPath } = typeof spec === 'string' ? { file: spec } : spec;
        const entry = path.join(BUILD, `a-${name}-entry.jsx`);
        writeFileSync(entry, `import { createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Page from ${JSON.stringify(path.join(A_ROOT, file))};
${shell ? `import Shell from ${JSON.stringify(path.join(A_ROOT, shell))};` : ''}
${aPath ? `window.__A_PATH = ${JSON.stringify(aPath)};` : ''}
createRoot(document.getElementById('root')).render(${shell ? 'createElement(Shell, null, createElement(Page))' : 'createElement(Page)'});
`);
        await esbuild.build({
            entryPoints: [entry], outfile: path.join(BUILD, `a-${name}.js`), bundle: true, platform: 'browser', format: 'iife',
            jsx: 'automatic', logLevel: 'error', plugins: [stubPlugin], define: { 'process.env.NODE_ENV': '"production"' },
            nodePaths: [path.join(A_ROOT, '..', 'node_modules')],
        });
        writeFileSync(path.join(BUILD, `a-${name}.html`), `<!doctype html><html lang="de"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${css}"></head>
<body><div id="root"></div><script src="/a/${name}.js"></script></body></html>`);
    }
}

/**
 * Server-Seite von A (async, liest aus der Datenbank) in Node vorrendern.
 * Die Datenbank ersetzt ein Platzhalter mit den uebergebenen Zeilen
 * (data: { Modell: [...] }, aus derselben Testdatenbank wie Laravel);
 * Schreibzugriffe brechen ab. Ergebnis: a-<name>.html wie bei buildPages.
 */
export async function buildServerPage(name, { file, shell, path: aPath }, data) {
    mkdirSync(BUILD, { recursive: true });
    const require = createRequire(path.join(A_ROOT, 'package.json'));
    const esbuild = require('esbuild');
    const manifest = JSON.parse(readFileSync(path.join(APP, 'public/build/manifest.json'), 'utf8'));
    const css = manifest['resources/css/app.css'].file;

    const serverStubs = {
        ...STUBS,
        'next/navigation': `export const usePathname = () => ${JSON.stringify(aPath ?? '/')};
            export const useRouter = () => ({ push() {}, replace() {}, refresh() {} });
            export const redirect = () => { throw new Error('redirect'); };`,
        'server-only': 'export {};',
        'next/server': 'export const NextResponse = { json: () => null };',
        'next/headers': 'export const cookies = async () => ({ get: () => undefined }); export const headers = async () => new Map();',
        '@/prisma/db': `
            const matches = (row, cond) => Object.entries(cond).every(([k, v]) => row[k] === v);
            const builder = (rows) => {
                let current = rows;
                const api = {
                    where(cond) { if (cond && typeof cond === 'object') current = current.filter((r) => matches(r, cond)); return api; },
                    select() { return api; }, orderBy() { return api; }, include() { return api; },
                    async first(cond) { const list = cond ? current.filter((r) => matches(r, cond)) : current; return list[0] ?? null; },
                    async all() { return current; },
                    async aggregate(fn) { return fn({ count: () => current.length }); },
                };
                return api;
            };
            const DATA = globalThis.__A_SERVER_DB;
            const model = (name) => { if (!DATA[name]) throw new Error('keine Testdaten fuer ' + name); return builder(DATA[name]); };
            export const db = { orm: new Proxy({}, { get: () => new Proxy({}, { get: (_, n) => (typeof n === 'string' ? model(n) : undefined) }) }),
                transaction() { throw new Error('Schreibzugriff verboten'); } };`,
    };
    const plugin = {
        name: 'server-stubs',
        setup(build) {
            build.onResolve({ filter: /.*/ }, (args) => (Object.hasOwn(serverStubs, args.path) ? { path: args.path, namespace: 'stub' } : undefined));
            build.onLoad({ filter: /.*/, namespace: 'stub' }, (args) => ({ contents: serverStubs[args.path], loader: 'js', resolveDir: A_ROOT }));
            build.onResolve({ filter: /^@\// }, (args) => build.resolve(`./${args.path.slice(2)}`, { kind: args.kind, resolveDir: A_ROOT }));
        },
    };

    const entry = path.join(BUILD, `a-${name}-server.jsx`);
    writeFileSync(entry, `import Page from ${JSON.stringify(path.join(A_ROOT, file))};
${shell ? `import Shell from ${JSON.stringify(path.join(A_ROOT, shell))};` : ''}
export { Page${shell ? ', Shell' : ''} };
`);
    const outfile = path.join(BUILD, `a-${name}-server.mjs`);
    await esbuild.build({
        entryPoints: [entry], outfile, bundle: true, platform: 'node', format: 'esm', jsx: 'automatic', logLevel: 'error', plugins: [plugin],
        external: ['react', 'react-dom', 'react/jsx-runtime'], nodePaths: [path.join(A_ROOT, '..', 'node_modules')],
        banner: { js: `import { createRequire as __cr } from 'module'; const require = __cr(${JSON.stringify(path.join(A_ROOT, 'package.json'))});` },
    });

    globalThis.__A_SERVER_DB = data;
    // lib/auth.ts verlangt beim Laden einen Wert; es wird nichts signiert.
    process.env.AUTH_SECRET ??= 'nur-paritaetstest-kein-geheimnis';
    const mod = await import(pathToFileURL(outfile).href + `?t=${Date.now()}`);
    const React = require('react');
    const { prerenderToNodeStream } = require('react-dom/static');
    const page = await mod.Page();
    const element = shell ? React.createElement(mod.Shell, null, page) : page;
    const { prelude } = await prerenderToNodeStream(element);
    let html = '';
    for await (const chunk of prelude) html += chunk;
    html = html.replace(/<!--\/?\$\??-->|<!-- -->/g, '').replace(/<template[^>]*><\/template>/g, '');

    writeFileSync(path.join(BUILD, `a-${name}.html`), `<!doctype html><html lang="de"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/build/${css}"></head>
<body><div id="root">${html}</div></body></html>`);
}

/**
 * Sitzung bei Laravel holen. Mit login {email, password} wird ueber das
 * Anmeldeformular angemeldet (Verwaltungsseiten); das Cookie geht dann mit
 * JEDER Anfrage mit, das CSRF-Token mit jeder schreibenden.
 */
async function session(backend, login) {
    const jar = new Map();
    const take = (res) => {
        for (const c of res.headers.getSetCookie()) {
            const [pair] = c.split(';');
            const i = pair.indexOf('=');
            jar.set(pair.slice(0, i), pair.slice(i + 1));
        }
    };
    const cookie = () => [...jar].map(([k, v]) => `${k}=${v}`).join('; ');

    if (login) {
        const page = await fetch(`${backend}/login`);
        take(page);
        const formToken = (await page.text()).match(/name="_token" value="([^"]+)"/)?.[1];
        const res = await fetch(`${backend}/login`, {
            method: 'POST',
            redirect: 'manual',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: cookie() },
            body: new URLSearchParams({ _token: formToken, email: login.email, password: login.password }),
        });
        take(res);
        if (res.status !== 302 || !String(res.headers.get('location')).endsWith('/admin')) {
            throw new Error(`Anmeldung fuer den Vergleich fehlgeschlagen (${res.status} ${res.headers.get('location')})`);
        }
    }

    const res = await fetch(`${backend}/api/csrf-token`, { headers: { Accept: 'application/json', Cookie: cookie() } });
    take(res);
    const token = (await res.json()).token;

    return { token, cookie, take, all: Boolean(login) };
}

export async function startProxy({ port = 8124, backend = 'http://127.0.0.1:8123', login = null } = {}) {
    const s = await session(backend, login);

    const server = http.createServer(async (req, out) => {
        try {
            const match = req.url.match(/^\/a\/([a-z-]+)(\.js)?(\?.*)?$/);
            if (match) {
                const file = path.join(BUILD, `a-${match[1]}.${match[2] ? 'js' : 'html'}`);
                out.writeHead(200, { 'Content-Type': match[2] ? 'text/javascript' : 'text/html; charset=utf-8' });
                out.end(readFileSync(file));
                return;
            }
            const body = await new Promise((resolve) => {
                const chunks = [];
                req.on('data', (c) => chunks.push(c));
                req.on('end', () => resolve(Buffer.concat(chunks)));
            });
            const write = req.method !== 'GET' && req.method !== 'HEAD';
            const headers = { Accept: req.headers.accept ?? '*/*' };
            if (req.headers['content-type']) headers['Content-Type'] = req.headers['content-type'];
            else if (write) headers['Content-Type'] = 'application/json';
            if (write) headers['X-CSRF-TOKEN'] = s.token;
            if (write || s.all) headers.Cookie = s.cookie();
            const upstream = await fetch(`${backend}${req.url}`, { method: req.method, headers, body: write ? body : undefined, redirect: 'manual' });
            if (s.all) s.take(upstream);
            out.writeHead(upstream.status, { 'Content-Type': upstream.headers.get('content-type') ?? 'application/octet-stream' });
            out.end(Buffer.from(await upstream.arrayBuffer()));
        } catch (error) {
            out.writeHead(502);
            out.end(String(error));
        }
    });
    await new Promise((resolve) => server.listen(port, '127.0.0.1', resolve));
    // Offene Keep-Alive-Verbindungen des Browsers sofort schliessen, sonst
    // wartet server.close() bis zu deren Zeitablauf (Minuten).
    return { url: `http://127.0.0.1:${port}`, close: () => new Promise((r) => { server.close(r); server.closeAllConnections(); }) };
}
