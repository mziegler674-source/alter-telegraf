// PostgreSQL-Seite des Ende-zu-Ende-Tests der Datenuebernahme (Etappe 10).
// NUR gegen den lokalen Wegwerf-Container (127.0.0.1), nie gegen eine andere
// Datenbank:
//   1. Schema der Quelle exakt aufbauen: die SQL-Schritte aller Migrationen
//      von A (migrations/app/*/ops.json) in Reihenfolge.
//   2. Kuenstliche Zeilen aus einer Exportdatei (Format der Quelle) einfuegen.
//
//   PG_TEST_URL=postgres://...@127.0.0.1:5434/postgres node tests/Migration/pg-load.mjs <export.json>
import { createRequire } from 'node:module';
import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const A_ROOT = path.resolve(HERE, '../../../..');
const require = createRequire(path.join(A_ROOT, 'package.json'));
const { Client } = require('pg');

const url = process.env.PG_TEST_URL ?? '';
if (!/@127\.0\.0\.1:\d+\//.test(url)) {
    console.error('ABBRUCH: PG_TEST_URL muss auf den lokalen Testcontainer (127.0.0.1) zeigen.');
    process.exit(2);
}
const file = process.argv[2];
const data = JSON.parse(readFileSync(file, 'utf8'));

const client = new Client({ connectionString: url });
await client.connect();
try {
    // 1. Schema wie in der Quelle
    const dirs = readdirSync(path.join(A_ROOT, 'migrations/app')).filter((d) => /^\d{8}T\d{4}_/.test(d)).sort();
    let steps = 0;
    for (const dir of dirs) {
        const ops = JSON.parse(readFileSync(path.join(A_ROOT, 'migrations/app', dir, 'ops.json'), 'utf8'));
        for (const op of ops) {
            for (const step of op.execute ?? []) {
                await client.query(step.sql, step.params ?? []);
                steps++;
            }
        }
    }
    console.log(`  Schema der Quelle: ${dirs.length} Migrationen, ${steps} SQL-Schritte`);

    // Contract-Marker wie Prisma Next (prisma_contract.marker), kuenstlicher Wert -
    // der Exporter muss ihn melden, damit vor der Uebernahme feststeht, welcher Stand laeuft.
    await client.query('CREATE SCHEMA IF NOT EXISTS prisma_contract');
    await client.query('CREATE TABLE IF NOT EXISTS prisma_contract.marker (space text PRIMARY KEY, core_hash text, updated_at timestamptz)');
    await client.query("INSERT INTO prisma_contract.marker VALUES ('app', 'testmarker-81680afa', now())");

    // 2. Zeilen einfuegen (Reihenfolge der Datei = Eltern vor Kindern)
    await client.query('BEGIN');
    for (const [full, rows] of Object.entries(data.tables)) {
        if (rows.length === 0) continue;
        const [schema, table] = full.split('.');
        const types = Object.fromEntries((await client.query(
            'SELECT column_name, data_type FROM information_schema.columns WHERE table_schema = $1 AND table_name = $2', [schema, table],
        )).rows.map((r) => [r.column_name, r.data_type]));
        for (const row of rows) {
            const cols = Object.keys(row);
            const missing = cols.filter((c) => !(c in types));
            if (missing.length) throw new Error(`${full}: Spalten fehlen in der Quelle: ${missing.join(', ')}`);
            const values = cols.map((c) => {
                const v = row[c];
                if (v === null) return null;
                if (typeof v === 'object' && v.$base64 !== undefined) return Buffer.from(v.$base64, 'base64');
                if (types[c] === 'json' || types[c] === 'jsonb') return JSON.stringify(v);
                return v;
            });
            await client.query(`INSERT INTO "${schema}"."${table}" (${cols.map((c) => `"${c}"`).join(', ')}) VALUES (${cols.map((_, i) => `$${i + 1}`).join(', ')})`, values);
        }
        console.log(`  ${full.padEnd(28)} ${String(rows.length).padStart(5)} Zeilen`);
    }
    await client.query('COMMIT');
} finally {
    await client.end();
}
