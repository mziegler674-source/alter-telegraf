// Lade-Hook, damit Node die TypeScript-Module der Next.js-Anwendung (A)
// unveraendert ausfuehren kann:
//   - "@/..."             -> Wurzel von A
//   - Importe ohne Endung -> ".ts", ".tsx" bzw. "/index.ts"
// Nur fuer den Paritaetsvergleich in der Entwicklung. Nicht Teil der
// Anwendung, laeuft nie auf dem Webhosting.
import { existsSync, statSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

// .../A/migration/laravel-app/tests/Parity/node -> 5 Ebenen hoch = A
export const A_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../../../');

function resolveFile(file) {
    if (existsSync(file) && statSync(file).isFile()) return file;

    for (const candidate of [`${file}.ts`, `${file}.tsx`, path.join(file, 'index.ts')]) {
        if (existsSync(candidate)) return candidate;
    }

    return null;
}

// Platzhalter fuer Module, die der reine Rechenteil nicht braucht.
// Die Datenbank ist absichtlich ein Objekt, das bei JEDEM Zugriff abbricht:
// Der Paritaetsvergleich darf niemals eine Datenbank beruehren.
const STUBS = {
    'server-only': 'export {};',
    '@/prisma/db': `
        const fail = () => { throw new Error('Paritaetsvergleich: Datenbankzugriff ist verboten.'); };
        export const db = new Proxy({}, { get: fail, apply: fail });
    `,
    'next/headers': `export const cookies = () => { throw new Error('Paritaetsvergleich: keine Anfrage.'); };`,
    'next/server': `export const NextResponse = { json: () => { throw new Error('Paritaetsvergleich: keine Antwort.'); } };`,
};

export async function resolve(specifier, context, nextResolve) {
    if (Object.hasOwn(STUBS, specifier)) {
        return { url: `data:text/javascript,${encodeURIComponent(STUBS[specifier])}`, shortCircuit: true };
    }

    let file = null;

    if (specifier.startsWith('@/')) {
        file = resolveFile(path.join(A_ROOT, specifier.slice(2)));
    } else if ((specifier.startsWith('./') || specifier.startsWith('../')) && context.parentURL?.startsWith('file:')) {
        file = resolveFile(path.resolve(path.dirname(fileURLToPath(context.parentURL)), specifier));
    }

    return file ? { url: pathToFileURL(file).href, shortCircuit: true } : nextResolve(specifier, context);
}
