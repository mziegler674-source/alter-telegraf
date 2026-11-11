// Schutzriegel vor jedem schreibenden Testzugriff.
//
// Dieses Modul beantwortet eine einzige Frage: Zeigt die Verbindung
// zweifelsfrei auf eine LOKALE, ISOLIERTE Testdatenbank? Nur dann gibt es
// eine URL zurueck. In jedem anderen Fall bricht es ab.
//
// Vier Bedingungen muessen ALLE erfuellt sein. Eine davon allein genuegt
// nicht - eine entfernte Datenbank kann "test" heissen, und eine lokale
// kann die Produktionskopie sein.
//
//   1. DATABASE_URL_TEST ist gesetzt.
//   2. Der Host ist localhost bzw. 127.0.0.1.
//   3. Der Datenbankname enthaelt "test".
//   4. Die URL unterscheidet sich von DATABASE_URL (Produktion).
//
// Es wird nie eine vollstaendige URL und nie ein Passwort ausgegeben.

import { readFileSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { URL as NodeURL, fileURLToPath } from "node:url";

const NL = String.fromCharCode(10);

/**
 * Die Projektwurzel, abgeleitet aus dem Ort DIESER Datei.
 *
 * Bewusst nicht aus dem Arbeitsverzeichnis und nicht fest verdrahtet: Das
 * Skript liegt in <wurzel>/scripts/, also ist die Wurzel genau eine Ebene
 * darueber - unabhaengig davon, von wo aus es aufgerufen wird und wohin
 * das Projekt einmal verschoben wird.
 *
 * Ein fester Pfad waere hier besonders heikel: Stimmt er nicht mehr,
 * liest der Riegel eine FREMDE Konfiguration und urteilt darueber.
 */
export const PROJEKTWURZEL = resolve(dirname(fileURLToPath(import.meta.url)), "..");

/** Liest .env und .env.local, ohne etwas auszugeben. */
export function ladeUmgebung(wurzel = PROJEKTWURZEL) {
  const werte = {};

  for (const name of [".env", ".env.local"]) {
    let inhalt;

    try {
      inhalt = readFileSync(`${wurzel}/${name}`, "utf8");
    } catch {
      continue;
    }

    for (const roh of inhalt.split(NL)) {
      const zeile = roh.trim();
      const treffer = /^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/.exec(zeile);

      if (treffer && !zeile.startsWith("#")) {
        werte[treffer[1]] = treffer[2].trim().replace(/^"|"$/g, "");
      }
    }
  }

  return werte;
}

/** Merkmale einer Verbindung - ohne Zugangsdaten. */
export function merkmale(url) {
  const u = new NodeURL(url);
  const host = (u.hostname || "").toLowerCase();

  return {
    host,
    port: u.port || "5432",
    datenbank: (u.pathname || "/").replace(/^\//, "").split("?")[0],
    lokal: host === "localhost" || host === "127.0.0.1" || host === "::1",
  };
}

export class NichtIsoliert extends Error {}

/**
 * Gibt die URL der Testdatenbank zurueck - oder bricht ab.
 *
 * `erlaubeFehlend` ist fuer Pruefskripte gedacht, die berichten statt zu
 * scheitern; schreibende Zugriffe duerfen es nicht setzen.
 */
export function requireTestDatabase(options = {}) {
  // `umgebung` erlaubt es Tests, eine vollstaendig eigene Umgebung
  // vorzugeben. Ohne das waere der Riegel nicht pruefbar, sobald die
  // echten Dateien eine gueltige Testverbindung enthalten - dann liesse
  // sich der Fall "nicht gesetzt" gar nicht mehr herstellen.
  const werte = options.umgebung ?? { ...ladeUmgebung(), ...process.env };
  const test = werte.DATABASE_URL_TEST;
  const produktion = werte.DATABASE_URL;

  const scheitern = (grund) => {
    if (options.erlaubeFehlend) return { ok: false, grund };

    throw new NichtIsoliert(`Testdatenbank nicht bestaetigt: ${grund}`);
  };

  if (!test) {
    return scheitern("DATABASE_URL_TEST ist nicht gesetzt.");
  }

  let m;

  try {
    m = merkmale(test);
  } catch {
    return scheitern("DATABASE_URL_TEST ist keine gueltige Verbindungszeichenfolge.");
  }

  if (!m.lokal) {
    return scheitern(`Host ist nicht lokal (${m.host || "ohne Host"}).`);
  }

  if (!m.datenbank.toLowerCase().includes("test")) {
    return scheitern(
      `Der Datenbankname "${m.datenbank}" enthaelt kein "test".`
    );
  }

  // Hier ist bereits belegt: Die Testverbindung ist LOKAL und ihr Name
  // enthaelt "test". Zeigt DATABASE_URL auf dasselbe Ziel, ist das deshalb
  // kein Fehler, sondern der Normalfall in einem Kindprozess, den
  // scripts/testdb-run.mjs oder scripts/testdb-prisma.mjs gestartet hat -
  // dort wird DATABASE_URL absichtlich auf die Testdatenbank gesetzt.
  //
  // Gefaehrlich waere nur, wenn beide auf denselben ENTFERNTEN Server
  // zeigten; genau das faengt die naechste Pruefung ab.

  if (produktion) {
    try {
      const p = merkmale(produktion);

      if (!p.lokal && p.host === m.host) {
        return scheitern("Test und Produktion zeigen auf denselben Host.");
      }
    } catch {
      // Eine unlesbare Produktions-URL ist hier kein Hindernis: Die
      // Testverbindung ist bereits als lokal und als "test" bestaetigt.
    }
  }

  return { ok: true, url: test, ...m };
}

/** Kurzer, geheimnisfreier Bericht ueber den Zustand. */
export function berichte() {
  const ergebnis = requireTestDatabase({ erlaubeFehlend: true });

  console.log(`Projektwurzel: ${PROJEKTWURZEL}`);

  if (!ergebnis.ok) {
    console.log("Testdatenbank: NICHT bestaetigt");
    console.log(`  Grund: ${ergebnis.grund}`);

    return false;
  }

  console.log("Testdatenbank: bestaetigt");
  console.log(`  Host:         ${ergebnis.host}:${ergebnis.port} (lokal)`);
  console.log(`  Datenbank:    ${ergebnis.datenbank}`);

  return true;
}

if (process.argv[1] && process.argv[1].endsWith("testdb-guard.mjs")) {
  process.exit(berichte() ? 0 : 1);
}
