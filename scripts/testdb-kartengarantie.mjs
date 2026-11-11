// Schaltet die Kartengarantie in der TESTDATENBANK ein oder aus.
//
// Ob die Buchungsstrecke eine Karte verlangt, entscheidet allein das Feld
// `cardGuaranteeRequired` am Rate Plan (siehe guaranteeRequirement in
// lib/hotel/payment/guarantee.ts). Es braucht dafuer keine Codeaenderung -
// nur dieses Datenfeld.
//
// Dieses Skript aendert es ausschliesslich in der lokalen Testdatenbank.
// Der Riegel laeuft doppelt: ueber die Verbindungszeichenfolge und ueber
// die Rueckfrage beim Server. In der Produktion bleibt die Garantie
// unberuehrt.
//
// Aufruf (immer ueber den Wrapper):
//   node scripts/testdb-run.mjs node scripts/testdb-kartengarantie.mjs
//   node scripts/testdb-run.mjs node scripts/testdb-kartengarantie.mjs --ein
//   node scripts/testdb-run.mjs node scripts/testdb-kartengarantie.mjs --aus

import "temporal-polyfill/full/global";

import postgres from "@prisma/orm-postgres/runtime";
import contractJson from "../prisma/contract.json" with { type: "json" };

import { requireTestDatabase } from "./testdb-guard.mjs";

const ziel = requireTestDatabase();

if (process.env.DATABASE_URL !== ziel.url) {
  console.error(
    "ABBRUCH: DATABASE_URL zeigt nicht auf die Testdatenbank. Bitte ueber scripts/testdb-run.mjs starten."
  );
  process.exit(1);
}

const db = postgres({ contractJson, url: ziel.url });

const ein = process.argv.includes("--ein");
const aus = process.argv.includes("--aus");

const plaene = await db.orm.hotel.RatePlan
  .select("id", "code", "name", "cardGuaranteeRequired", "active")
  .orderBy((p) => p.id.asc())
  .all();

if (!ein && !aus) {
  console.log(`Datenbank: ${ziel.datenbank} (${ziel.host}:${ziel.port})`);
  console.log("");
  console.log("Aktueller Stand:");

  for (const p of plaene) {
    console.log(
      `  id=${p.id} | ${p.code.padEnd(26)} | Karte verlangt: ${p.cardGuaranteeRequired}`
    );
  }

  console.log("");
  console.log("Mit --ein einschalten, mit --aus wieder abschalten.");
  process.exit(0);
}

const neu = ein;

for (const p of plaene) {
  if (p.cardGuaranteeRequired === neu) {
    console.log(`unveraendert: ${p.code} (bereits ${neu})`);
    continue;
  }

  // RatePlan fuehrt kein updatedAt - nur das eine Feld wird gesetzt.
  await db.orm.hotel.RatePlan.where({ id: p.id }).update({
    cardGuaranteeRequired: neu,
  });

  console.log(`${neu ? "eingeschaltet" : "abgeschaltet"}: ${p.code}`);
}

console.log("");
console.log(`Kartengarantie in ${ziel.datenbank}: ${neu ? "EIN" : "AUS"}`);

if (neu) {
  console.log("");
  console.log("Der Entwicklungsserver muss NICHT neu gestartet werden -");
  console.log("die Buchungsstrecke liest den Stand bei jeder Suche neu.");
}
