// Legt das Verwaltungskonto an - oder setzt sein Passwort neu.
//
// Dieses Skript schreibt in eine Datenbank und kennt ein Passwort. Beides
// war hier einmal fahrlaessig geloest: Das Passwort stand im Klartext in
// dieser Datei, und als Ziel wurde ungefragt DATABASE_URL genommen - also
// im Normalfall die Produktionsdatenbank. Wer das Repository lesen konnte,
// kannte damit das Passwort des Verwaltungskontos.
//
// Deshalb gilt jetzt:
//
//   1. Das Passwort kommt aus der Umgebungsvariablen ADMIN_PASSWORD und
//      steht nirgends im Repository. Es wird auch nicht ausgegeben.
//   2. Eine andere Datenbank als die lokale Testdatenbank verlangt den
//      ausdruecklichen Schalter --produktion. Ohne ihn bricht das Skript
//      ab, bevor es sich verbindet.
//   3. Ein bestehendes Passwort wird nur mit --passwort-neu-setzen
//      ueberschrieben. Ohne den Schalter bleibt ein vorhandenes Konto
//      unberuehrt.
//
// Aufruf gegen die Testdatenbank:
//   ADMIN_PASSWORD=... node scripts/testdb-run.mjs node scripts/create-admin.mjs
//
// Aufruf gegen die Produktionsdatenbank (bewusste Entscheidung):
//   ADMIN_PASSWORD=... node scripts/create-admin.mjs --produktion
//
// Passwort eines bestehenden Kontos wechseln:
//   ADMIN_PASSWORD=... node scripts/create-admin.mjs --produktion --passwort-neu-setzen
//
// Adresse eines bestehenden Kontos aendern (ohne ein zweites anzulegen):
//   node scripts/create-admin.mjs --produktion --email-neu=neu@example.at
//
// Das Passwort darf statt in ADMIN_PASSWORD auch in einer Datei stehen,
// auf die ADMIN_PASSWORD_DATEI zeigt. Das ist der sicherere Weg: Eine
// Umgebungsvariable steht in der Prozessliste und in der Verlaufsdatei der
// Eingabeaufforderung, eine Datei laesst sich danach loeschen.

import { readFileSync } from "node:fs";

import "temporal-polyfill/full/global";
import "dotenv/config";
import bcrypt from "bcryptjs";
import postgres from "@prisma/orm-postgres/runtime";
import contractJson from "../prisma/contract.json" with { type: "json" };

import { merkmale, requireTestDatabase } from "./testdb-guard.mjs";

const argumente = process.argv.slice(2);
const schalter = new Set(argumente.filter((a) => !a.includes("=")));
const nachProduktion = schalter.has("--produktion");
const neuesPasswort = schalter.has("--passwort-neu-setzen");

// --email-neu=<adresse>: benennt das vorhandene Konto um, statt ein
// zweites anzulegen. Ohne diesen Weg bliebe nur ein Eingriff von Hand in
// die Datenbank - und genau den soll dieses Skript ersparen.
const emailNeuRoh = argumente
  .filter((a) => a.startsWith("--email-neu="))
  .map((a) => a.slice("--email-neu=".length).trim().toLowerCase());

if (emailNeuRoh.length > 1) {
  console.error("--email-neu darf nur einmal angegeben werden.");
  process.exit(1);
}

const emailNeu = emailNeuRoh[0] ?? null;

const unbekannt = argumente.filter(
  (s) =>
    !["--produktion", "--passwort-neu-setzen"].includes(s) &&
    !s.startsWith("--email-neu=")
);

if (unbekannt.length > 0) {
  console.error(`Unbekannter Schalter: ${unbekannt.join(", ")}`);
  process.exit(1);
}

// --- Ziel bestimmen, bevor irgendetwas verbunden wird --------------------
const url = process.env.DATABASE_URL;

if (!url) {
  console.error("DATABASE_URL ist nicht gesetzt.");
  process.exit(1);
}

let ziel;

try {
  ziel = merkmale(url);
} catch {
  console.error("DATABASE_URL ist keine gueltige Verbindungszeichenfolge.");
  process.exit(1);
}

// Ist das Ziel die bestaetigte, lokale Testdatenbank? Dann ist kein
// Schalter noetig. Der Riegel beantwortet genau diese Frage und gibt dabei
// keine Zugangsdaten aus.
const test = requireTestDatabase({ erlaubeFehlend: true });
const istTestdatenbank =
  test.ok && ziel.lokal && ziel.datenbank === test.datenbank && ziel.port === test.port;

console.log(`Ziel: ${ziel.host}:${ziel.port}/${ziel.datenbank}`);
console.log(`Eingeordnet als: ${istTestdatenbank ? "lokale Testdatenbank" : "FREMDE bzw. PRODUKTIVE Datenbank"}`);

if (!istTestdatenbank && !nachProduktion) {
  console.error("");
  console.error("ABBRUCH: Dieses Ziel ist nicht die lokale Testdatenbank.");
  console.error("Es wurde nichts verbunden und nichts geschrieben.");
  console.error("");
  console.error("Gegen die Testdatenbank:");
  console.error("  node scripts/testdb-run.mjs node scripts/create-admin.mjs");
  console.error("Wenn die Produktionsdatenbank wirklich gemeint ist:");
  console.error("  node scripts/create-admin.mjs --produktion");
  process.exit(1);
}

if (istTestdatenbank && nachProduktion) {
  console.error("ABBRUCH: --produktion angegeben, Ziel ist aber die Testdatenbank.");
  process.exit(1);
}

// --- Zugangsdaten aus der Umgebung --------------------------------------
const email = (process.env.ADMIN_EMAIL ?? "admin@altertelegraf.at").trim().toLowerCase();

// Aus der Datei gelesen wird nur, wenn ADMIN_PASSWORD leer ist. Der
// abschliessende Zeilenumbruch gehoert nicht zum Passwort - fast jeder
// Editor schreibt ihn, und ohne diesen Schnitt waere das gesetzte Passwort
// ein anderes als das gemeinte.
let passwort = process.env.ADMIN_PASSWORD ?? "";

const passwortDatei = process.env.ADMIN_PASSWORD_DATEI?.trim();

if (!passwort && passwortDatei) {
  try {
    passwort = readFileSync(passwortDatei, "utf8").replace(/[\r\n]+$/, "");
  } catch {
    console.error("ADMIN_PASSWORD_DATEI konnte nicht gelesen werden.");
    process.exit(1);
  }
}

const gueltigeAdresse = (wert) => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(wert);

if (!gueltigeAdresse(email)) {
  console.error("ADMIN_EMAIL ist keine gueltige E-Mail-Adresse.");
  process.exit(1);
}

if (emailNeu !== null && !gueltigeAdresse(emailNeu)) {
  console.error("--email-neu ist keine gueltige E-Mail-Adresse.");
  process.exit(1);
}

// Beim reinen Umbenennen wird kein Passwort gebraucht - und soll auch
// keines verlangt werden, damit niemand dafuer eines durch die Gegend
// traegt.
const setztPasswort = emailNeu === null || neuesPasswort;

if (setztPasswort && passwort.length === 0) {
  console.error("");
  console.error("ABBRUCH: ADMIN_PASSWORD ist nicht gesetzt.");
  console.error("Das Passwort steht absichtlich nicht mehr in diesem Skript.");
  console.error("");
  console.error("Beispiel (PowerShell):");
  console.error('  $env:ADMIN_PASSWORD = "..."; node scripts/create-admin.mjs --produktion');
  process.exit(1);
}

// Mindestanforderungen. Ein kurzes Passwort an einem Konto, das Buchungen,
// Preise und Gastdaten verwaltet, ist kein Randfall.
const schwach = [];

if (!setztPasswort) {
  // nichts zu pruefen
} else if (passwort.length < 12) schwach.push("kuerzer als 12 Zeichen");
if (setztPasswort) {
  if (!/[a-z]/.test(passwort)) schwach.push("kein Kleinbuchstabe");
  if (!/[A-Z]/.test(passwort)) schwach.push("kein Grossbuchstabe");
  if (!/[0-9]/.test(passwort)) schwach.push("keine Ziffer");
}

// Das frueher hier eingetragene Passwort ist durch die Versionsgeschichte
// dauerhaft bekannt und darf nie wieder gesetzt werden.
if (setztPasswort && passwort === "Admin123!") {
  schwach.push("das frueher im Repository eingetragene Passwort - oeffentlich bekannt");
}

if (schwach.length > 0) {
  console.error("");
  console.error("ABBRUCH: ADMIN_PASSWORD genuegt den Anforderungen nicht:");

  for (const grund of schwach) console.error(`  - ${grund}`);

  process.exit(1);
}

// --- Schreiben ----------------------------------------------------------
const db = postgres({ contractJson, url });

try {
  const vorhandenesRestaurant = await db.orm.public.Restaurant.first({
    slug: "alter-telegraf",
  });

  const restaurant =
    vorhandenesRestaurant ??
    (await db.orm.public.Restaurant.create({
      name: "Alter Telegraf",
      slug: "alter-telegraf",
    }));

  const vorhandenerBenutzer = await db.orm.public.User.first({ email });

  if (emailNeu !== null) {
    // Umbenennen statt Anlegen. Faende das Skript das Konto nicht und
    // legte eines unter der neuen Adresse an, gaebe es hinterher zwei
    // Verwaltungskonten - das alte mit seinem alten Passwort weiterhin
    // gueltig. Deshalb bricht es hier ab, statt zu raten.
    if (!vorhandenerBenutzer) {
      console.error("");
      console.error(`ABBRUCH: Unter ${email} gibt es kein Konto.`);
      console.error("Gib die derzeitige Adresse in ADMIN_EMAIL an.");
      process.exit(1);
    }

    const belegt = await db.orm.public.User.first({ email: emailNeu });

    if (belegt && belegt.id !== vorhandenerBenutzer.id) {
      console.error("");
      console.error(`ABBRUCH: ${emailNeu} gehoert bereits zu einem anderen Konto.`);
      process.exit(1);
    }

    const aenderung = { email: emailNeu };

    if (neuesPasswort) aenderung.passwordHash = await bcrypt.hash(passwort, 12);

    await db.orm.public.User.where({ id: vorhandenerBenutzer.id }).update(aenderung);

    console.log("");
    console.log(`Adresse geaendert: ${email} -> ${emailNeu}`);

    if (neuesPasswort) {
      console.log("Das Passwort wurde im selben Vorgang neu gesetzt.");
      console.log("Bestehende Anmeldungen bleiben bis zum Ablauf ihres Sitzungstokens gueltig (7 Tage).");
    } else {
      console.log("Das Passwort blieb unveraendert.");
    }
  } else if (vorhandenerBenutzer && !neuesPasswort) {
    console.log("");
    console.log("Das Konto existiert bereits - es wurde nichts geaendert.");
    console.log("Zum Wechseln des Passworts: --passwort-neu-setzen");
  } else if (vorhandenerBenutzer) {
    await db.orm.public.User.where({ id: vorhandenerBenutzer.id }).update({
      passwordHash: await bcrypt.hash(passwort, 12),
    });

    console.log("");
    console.log(`Passwort gewechselt fuer ${email}.`);
    console.log("Bestehende Anmeldungen bleiben bis zum Ablauf ihres Sitzungstokens gueltig (7 Tage).");
  } else {
    await db.orm.public.User.create({
      email,
      passwordHash: await bcrypt.hash(passwort, 12),
      role: "admin",
      restaurantId: restaurant.id,
    });

    console.log("");
    console.log(`Verwaltungskonto angelegt: ${email}`);
  }

  // Das Passwort wird nicht ausgegeben - es ist dem Aufrufer bekannt.
} finally {
  await db.close();
}
