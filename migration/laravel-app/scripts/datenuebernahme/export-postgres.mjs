// Etappe 10 - Export der Daten aus PostgreSQL (Quelle A) fuer die Uebernahme
// nach MySQL. NUR LESEND. Wird vom Betreiber bzw. mit dessen Freigabe gegen
// eine freigegebene Kopie ausgefuehrt - NICHT automatisch, NICHT von hier aus
// gegen die Produktion.
//
//   EXPORT_DATABASE_URL=postgres://... node scripts/datenuebernahme/export-postgres.mjs \
//       --bestaetigt-nur-lesend --out export.json
//
// Sicherheit:
// - Die Verbindungsadresse kommt NUR aus EXPORT_DATABASE_URL (nie als
//   Argument, damit sie nicht in der Shell-Historie landet) und wird nie
//   ausgegeben.
// - Ohne --bestaetigt-nur-lesend bricht das Skript ab.
// - Alles laeuft in EINER Transaktion "READ ONLY, ISOLATION LEVEL
//   REPEATABLE READ": ein in sich stimmiger Stand, Schreiben ist technisch
//   ausgeschlossen (PostgreSQL lehnt jeden Schreibbefehl ab).
// - Die Datei enthaelt personenbezogene Daten (Gaeste, Reservierungen) und
//   Kartenreferenzen (keine Kartennummern). Sie gehoert nicht ins Repository
//   und ist nach der Uebernahme zu loeschen.
//
// Format "alter-telegraf-export@1": je Tabelle Zeilen mit den Feldnamen des
// Prisma-Contracts; dazu Pruefwerte (Anzahlen, Summen), die import-Befehl
// und Abgleich auf der MySQL-Seite nachrechnen.
import { createRequire } from 'node:module';
import { writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
// pg aus den node_modules der Quelle (keine neue Abhaengigkeit).
const require = createRequire(path.resolve(HERE, '../../../../package.json'));

const args = process.argv.slice(2);
const flag = (name) => args.includes(name);
const option = (name) => { const i = args.indexOf(name); return i >= 0 ? args[i + 1] : null; };

/** Reihenfolge = Abhaengigkeiten (Eltern vor Kindern). Schema.Tabelle wie in der Quelle. */
export const TABLES = [
    'public.restaurant', 'public.user', 'public.dailyMenu', 'public.menuTemplate', 'public.menuItem', 'public.menuCard', 'public.reservation', 'public.emailLog',
    'hotel.hotel', 'hotel.hotelUser', 'hotel.roomType', 'hotel.room', 'hotel.amenity', 'hotel.roomTypeAmenity', 'hotel.roomTypeImage',
    'hotel.cancellationPolicy', 'hotel.cancellationRule', 'hotel.ratePlan', 'hotel.ratePrice', 'hotel.inventory', 'hotel.promotion',
    'hotel.promotionRoomType', 'hotel.promotionRatePlan', 'hotel.serviceItem', 'hotel.channelMapping', 'hotel.roomBlock', 'hotel.guest',
    'hotel.booking', 'hotel.bookingRoom', 'hotel.bookingRoomNight', 'hotel.bookingRoomGuest', 'hotel.bookingExtra', 'hotel.paymentEvent', 'hotel.syncJob',
];

/** Geldsummen, die beide Seiten nachrechnen (in ganzen Cent, exakt). */
export const SUMS = {
    'hotel.booking': ['totalAmount'],
    'hotel.bookingRoom': ['totalAmount'],
    'hotel.bookingRoomNight': ['amount'],
    'hotel.bookingExtra': ['totalAmount'],
    'hotel.ratePrice': ['amount'],
};

function value(v) {
    if (v === null || v === undefined) return null;
    if (Buffer.isBuffer(v)) return { $base64: v.toString('base64') };
    if (v instanceof Date) return v.toISOString();
    return v;
}

async function main() {
    if (!flag('--bestaetigt-nur-lesend')) {
        console.error('ABBRUCH: Bitte mit --bestaetigt-nur-lesend bestaetigen, dass gegen eine FREIGEGEBENE Datenbank nur gelesen wird.');
        process.exit(2);
    }
    const url = process.env.EXPORT_DATABASE_URL;
    if (!url) {
        console.error('ABBRUCH: EXPORT_DATABASE_URL ist nicht gesetzt.');
        process.exit(2);
    }
    const out = option('--out') ?? 'export.json';

    const { Client, types } = require('pg');
    // Typen als Text bzw. exakt lesen: numeric als String (nie Gleitkomma),
    // date/time als Text ohne Zeitzonenumrechnung. Zeitpunkte ebenfalls als
    // Text (Sitzung in UTC): ein JS-Date kennt nur Millisekunden, PostgreSQL
    // speichert Mikrosekunden - sie gingen sonst still verloren.
    types.setTypeParser(1700, (v) => v); // numeric
    types.setTypeParser(1082, (v) => v); // date
    types.setTypeParser(1083, (v) => v); // time
    types.setTypeParser(1114, (v) => v); // timestamp
    types.setTypeParser(1184, (v) => v); // timestamptz, z. B. "2026-11-01 08:00:00.123456+00"
    types.setTypeParser(20, (v) => v); // int8 als Text

    const client = new Client({ connectionString: url, application_name: 'alter-telegraf-export (nur lesend)' });
    await client.connect();
    const result = { format: 'alter-telegraf-export@1', createdAt: new Date().toISOString(), marker: null, tables: {}, checks: { counts: {}, sums: {} } };
    try {
        await client.query('BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
        await client.query("SET LOCAL statement_timeout = '120s'");
        await client.query("SET LOCAL TIME ZONE 'UTC'");

        // Contract-Marker (welcher Stand laeuft?) - nur lesen, Fehler tolerieren.
        try {
            await client.query('SAVEPOINT marker');
            const m = await client.query('SELECT * FROM prisma_contract.marker');
            result.marker = m.rows.map((r) => Object.fromEntries(Object.entries(r).map(([k, v]) => [k, value(v)])));
        } catch {
            await client.query('ROLLBACK TO SAVEPOINT marker');
            result.marker = null;
        }

        // Vollstaendigkeit (docs/DATENHALTUNG.md, Regel U1): Jede Tabelle der
        // Quelle muss uebernommen werden. Eine unbekannte Tabelle bricht ab,
        // statt still uebersprungen zu werden.
        const present = (await client.query(
            "SELECT table_schema || '.' || table_name AS t FROM information_schema.tables WHERE table_schema IN ('public', 'hotel') AND table_type = 'BASE TABLE' ORDER BY 1",
        )).rows.map((r) => r.t);
        const unknown = present.filter((t) => !TABLES.includes(t));
        const missing = TABLES.filter((t) => !present.includes(t));
        if (unknown.length > 0 || missing.length > 0) {
            throw new Error(`Tabellen der Quelle passen nicht zur Uebernahme. Unbekannt: ${unknown.join(', ') || '-'}; fehlend: ${missing.join(', ') || '-'}. Nichts exportiert.`);
        }

        for (const full of TABLES) {
            const [schema, table] = full.split('.');
            const rows = (await client.query(`SELECT * FROM "${schema}"."${table}" ORDER BY 1`)).rows;
            result.tables[full] = rows.map((r) => Object.fromEntries(Object.entries(r).map(([k, v]) => [k, value(v)])));
            result.checks.counts[full] = rows.length;
            for (const column of SUMS[full] ?? []) {
                // Summe in der Datenbank selbst (exakt, numeric) - nicht in JS.
                const s = await client.query(`SELECT COALESCE(SUM("${column}"), 0)::text AS s FROM "${schema}"."${table}"`);
                result.checks.sums[`${full}.${column}`] = s.rows[0].s;
            }
            console.log(`  ${full.padEnd(28)} ${String(rows.length).padStart(6)} Zeilen`);
        }
        await client.query('ROLLBACK');
    } finally {
        await client.end();
    }

    writeFileSync(out, JSON.stringify(result));
    console.log(`Export geschrieben: ${out} (enthaelt personenbezogene Daten - nicht einchecken, nach der Uebernahme loeschen).`);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main().catch((error) => {
        // Keine Verbindungsadresse ausgeben, nur die Meldung.
        console.error('Export fehlgeschlagen:', String(error?.message ?? error).replace(/postgres(ql)?:\/\/\S+/g, '[entfernt]'));
        process.exit(1);
    });
}
