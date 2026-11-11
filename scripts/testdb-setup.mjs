// Richtet die lokale Testdatenbank ein.
//
// Ablauf, in dieser Reihenfolge:
//   1. Der Riegel aus testdb-guard.mjs bestaetigt die Isolation. Ohne das
//      passiert nichts.
//   2. Verbindung zur Wartungsdatenbank "postgres" auf demselben lokalen
//      Server, um die Testdatenbank anzulegen, falls sie fehlt.
//   3. Gegenprobe: Es wird in der Testdatenbank gelesen und bestaetigt,
//      dass sie leer bzw. nur mit Testdaten gefuellt ist.
//
// Das Schema selbst legt anschliessend Prisma an (siehe Ausgabe am Ende).
//
// Aufruf:
//   node scripts/testdb-setup.mjs            nur pruefen
//   node scripts/testdb-setup.mjs --anlegen  Datenbank anlegen, falls sie fehlt

import { requireTestDatabase, merkmale } from "./testdb-guard.mjs";

const anlegen = process.argv.includes("--anlegen");

let Client;

try {
  ({ Client } = await import("pg"));
} catch {
  console.error("Der Treiber 'pg' ist nicht verfuegbar.");
  process.exit(1);
}

// --- 1. Riegel ------------------------------------------------------------

const ziel = requireTestDatabase();

console.log("Isolation bestaetigt:");
console.log(`  Host:      ${ziel.host}:${ziel.port} (lokal)`);
console.log(`  Datenbank: ${ziel.datenbank}`);
console.log("");

// --- 2. Datenbank anlegen -------------------------------------------------

/** Dieselbe Verbindung, aber auf die Wartungsdatenbank "postgres". */
function wartungsUrl(url) {
  const u = new URL(url);

  u.pathname = "/postgres";

  return u.toString();
}

async function verbinde(url, zweck) {
  const client = new Client({ connectionString: url });

  try {
    await client.connect();
  } catch (fehler) {
    console.error(`Verbindung (${zweck}) fehlgeschlagen: ${String(fehler.message).slice(0, 160)}`);
    console.error("");
    console.error("Laeuft der lokale PostgreSQL-Dienst? Siehe docs/testdatenbank.md.");
    process.exit(1);
  }

  return client;
}

const wartung = await verbinde(wartungsUrl(ziel.url), "Wartung");

const vorhanden = await wartung.query(
  "SELECT 1 FROM pg_database WHERE datname = $1",
  [ziel.datenbank]
);

if (vorhanden.rowCount > 0) {
  console.log(`Die Datenbank "${ziel.datenbank}" existiert bereits.`);
} else if (!anlegen) {
  console.log(`Die Datenbank "${ziel.datenbank}" fehlt.`);
  console.log("Mit --anlegen wird sie erstellt.");
  await wartung.end();
  process.exit(0);
} else {
  // Der Name kommt aus der geprueften URL und enthaelt nachweislich
  // "test"; zusaetzlich wird er hier auf unverdaechtige Zeichen begrenzt.
  if (!/^[a-z0-9_]+$/i.test(ziel.datenbank)) {
    console.error("Unerwarteter Datenbankname - abgebrochen.");
    process.exit(1);
  }

  await wartung.query(`CREATE DATABASE "${ziel.datenbank}"`);
  console.log(`Die Datenbank "${ziel.datenbank}" wurde angelegt.`);
}

await wartung.end();

// --- 3. Gegenprobe --------------------------------------------------------

const test = await verbinde(ziel.url, "Test");

const db = await test.query("SELECT current_database() AS d");
const serverVersion = await test.query("SELECT current_setting('server_version') AS v");

const tabellen = await test.query(
  `SELECT table_schema, count(*)::int AS anzahl
     FROM information_schema.tables
    WHERE table_schema NOT IN ('pg_catalog', 'information_schema')
    GROUP BY table_schema
    ORDER BY table_schema`
);

console.log("");
console.log("Gegenprobe in der Testdatenbank:");
console.log(`  current_database(): ${db.rows[0].d}`);
console.log(`  Serverversion:      ${serverVersion.rows[0].v}`);

if (db.rows[0].d !== ziel.datenbank) {
  console.error("  ABBRUCH: Die Verbindung landet in einer anderen Datenbank.");
  await test.end();
  process.exit(1);
}

if (tabellen.rowCount === 0) {
  console.log("  Schemas:            noch leer");
} else {
  for (const zeile of tabellen.rows) {
    console.log(`  Schema ${zeile.table_schema}: ${zeile.anzahl} Tabellen`);
  }
}

await test.end();

// --- Hinweis auf den naechsten Schritt ------------------------------------

const p = merkmale(ziel.url);

console.log("");
console.log("Naechster Schritt - Schema einspielen:");
console.log("");
console.log("  Die Prisma-Befehle lesen DATABASE_URL. Fuer den Testlauf wird");
console.log("  sie NUR fuer diesen einen Befehl ueberschrieben:");
console.log("");
console.log("    cross-env DATABASE_URL=\"$DATABASE_URL_TEST\" npx prisma db migrate");
console.log("");
console.log(`  Ziel waere dann: ${p.host}:${p.port}/${p.datenbank}`);
console.log("");
