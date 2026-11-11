// Fuehrt einen Prisma-Befehl GEGEN DIE TESTDATENBANK aus.
//
// Warum ein eigenes Skript und nicht `DATABASE_URL=... npx prisma ...`?
//
//   - Unter Windows verhaelt sich die Voranstellung einer Variablen je nach
//     Shell verschieden; in PowerShell setzt `$env:DATABASE_URL = ...` sie
//     sogar DAUERHAFT fuer die Sitzung. Ein spaeterer Befehl im selben
//     Fenster traefe dann unbemerkt die Testdatenbank - oder, nach einem
//     Neustart der Shell, die Produktion.
//   - Hier wird die Variable ausschliesslich in der Umgebung des
//     KINDPROZESSES gesetzt. Die eigene Umgebung bleibt unberuehrt.
//   - Vor dem Start laufen zwei unabhaengige Pruefungen: der Riegel auf der
//     Verbindungszeichenfolge und eine Rueckfrage beim Server selbst.
//
// Aufruf:
//   node scripts/testdb-prisma.mjs db migrate
//   node scripts/testdb-prisma.mjs db verify
//   node scripts/testdb-prisma.mjs migration plan --name beispiel

import { spawn } from "node:child_process";

import { PROJEKTWURZEL, requireTestDatabase } from "./testdb-guard.mjs";

const befehl = process.argv.slice(2);

if (befehl.length === 0) {
  console.error("Kein Prisma-Befehl angegeben.");
  console.error("Beispiel: node scripts/testdb-prisma.mjs db migrate");
  process.exit(1);
}

// --- Pruefung 1: der Riegel auf der Zeichenfolge -------------------------

const ziel = requireTestDatabase();

console.log("Ziel der Pruefung 1 (Verbindungszeichenfolge):");
console.log(`  Host:      ${ziel.host}:${ziel.port} (lokal)`);
console.log(`  Datenbank: ${ziel.datenbank}`);

// --- Pruefung 2: der Server selbst ---------------------------------------
//
// Die Zeichenfolge kann stimmen und trotzdem woanders landen - etwa ueber
// einen Eintrag in der hosts-Datei oder einen Tunnel. Deshalb wird der
// Server gefragt, wer er ist.

const { Client } = await import("pg");
const client = new Client({ connectionString: ziel.url });

try {
  await client.connect();
} catch (fehler) {
  console.error(`Verbindung fehlgeschlagen: ${String(fehler.message).slice(0, 160)}`);
  process.exit(1);
}

const { rows } = await client.query(
  "SELECT current_database() AS db, inet_server_addr() AS addr, inet_server_port() AS port"
);

await client.end();

const { db, addr, port } = rows[0];
const serverLokal = addr === null || ["127.0.0.1", "::1"].includes(String(addr));

console.log("Ziel der Pruefung 2 (Auskunft des Servers):");
console.log(`  current_database(): ${db}`);
console.log(`  inet_server_addr(): ${addr ?? "(null, lokaler Socket)"}`);
console.log(`  inet_server_port(): ${port}`);

if (db !== ziel.datenbank) {
  console.error(`ABBRUCH: Der Server meldet "${db}", erwartet war "${ziel.datenbank}".`);
  process.exit(1);
}

if (!serverLokal) {
  console.error(`ABBRUCH: Der Server ist nicht lokal (${addr}).`);
  process.exit(1);
}

if (!db.toLowerCase().includes("test")) {
  console.error(`ABBRUCH: Der Datenbankname "${db}" enthaelt kein "test".`);
  process.exit(1);
}

console.log("");
console.log(`Beide Pruefungen bestanden. Starte: prisma ${befehl.join(" ")}`);
console.log("");

// --- Ausfuehrung ----------------------------------------------------------
//
// DATABASE_URL wird NUR fuer diesen Kindprozess gesetzt.

const kind = spawn(
  process.platform === "win32" ? "npx.cmd" : "npx",
  ["prisma", ...befehl],
  {
    cwd: PROJEKTWURZEL,
    env: { ...process.env, DATABASE_URL: ziel.url },
    stdio: "inherit",
    shell: process.platform === "win32",
  }
);

kind.on("exit", (code) => process.exit(code ?? 1));
