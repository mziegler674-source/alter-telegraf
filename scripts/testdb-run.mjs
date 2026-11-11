// Startet einen beliebigen Befehl GEGEN DIE TESTDATENBANK.
//
// Gedacht fuer den Entwicklungsserver und fuer Seed-Skripte, wenn gegen die
// Testdatenbank gearbeitet werden soll - etwa fuer den Browsertest der
// Kartengarantie.
//
// Wie testdb-prisma.mjs wird DATABASE_URL ausschliesslich in der Umgebung
// des Kindprozesses gesetzt; die eigene Shell bleibt unberuehrt. Vorher
// laufen dieselben zwei Pruefungen.
//
// Aufruf:
//   node scripts/testdb-run.mjs npm run dev
//   node scripts/testdb-run.mjs node scripts/seed-hotel.mjs
//
// Hinweis: Unter Windows laeuft der Befehl ueber die Shell, damit `npm`
// gefunden wird. Anfuehrungszeichen in Argumenten ueberleben das nicht
// zuverlaessig - fuer eigenen Code deshalb eine Skriptdatei verwenden
// statt `node -e "..."`.

import { spawn } from "node:child_process";
import { createRequire } from "node:module";

import { PROJEKTWURZEL, requireTestDatabase } from "./testdb-guard.mjs";

const befehl = process.argv.slice(2);

if (befehl.length === 0) {
  console.error("Kein Befehl angegeben.");
  console.error("Beispiel: node scripts/testdb-run.mjs npm run dev");
  process.exit(1);
}

const ziel = requireTestDatabase();

console.log(`Pruefung 1: ${ziel.host}:${ziel.port}/${ziel.datenbank} (lokal)`);

const benoetige = createRequire(`${PROJEKTWURZEL}/package.json`);
const { Client } = benoetige("pg");
const client = new Client({ connectionString: ziel.url });

try {
  await client.connect();
} catch (fehler) {
  console.error(`Verbindung fehlgeschlagen: ${String(fehler.message).slice(0, 160)}`);
  process.exit(1);
}

const { rows } = await client.query(
  "SELECT current_database() AS db, inet_server_addr() AS addr"
);

await client.end();

const { db, addr } = rows[0];

if (db !== ziel.datenbank || !(addr === null || ["127.0.0.1", "::1"].includes(String(addr)))) {
  console.error(`ABBRUCH: Server meldet "${db}" auf ${addr}.`);
  process.exit(1);
}

console.log(`Pruefung 2: current_database()=${db}, addr=${addr}`);
console.log("");
console.log(`Starte gegen die Testdatenbank: ${befehl.join(" ")}`);
console.log("");

const kind = spawn(befehl[0], befehl.slice(1), {
  cwd: PROJEKTWURZEL,
  env: { ...process.env, DATABASE_URL: ziel.url },
  stdio: "inherit",
  shell: process.platform === "win32",
});

kind.on("exit", (code) => process.exit(code ?? 1));
