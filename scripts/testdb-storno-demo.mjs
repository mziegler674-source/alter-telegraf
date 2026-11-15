// Legt Demonstrationsbuchungen fuer die Stornierung an - NUR in der
// Testdatenbank.
//
// Wozu das gebraucht wird: Die Stornierung ist kein getrennter Code und
// kein getrennter Server. Es gibt EINE Anwendung; ob ein Knopf erscheint,
// haengt allein an den Daten der jeweiligen Datenbank. Auf der
// Originaldatenbank laesst sich deshalb nichts vorfuehren, ohne echte
// Buchungen anzufassen - "Stornieren" setzt den Status, das Stornodatum
// und meldet die Naechte wieder frei.
//
// Also wird vorgefuehrt, was echt aussieht, aber nichts Echtes ist:
// Buchungen in der isolierten Testdatenbank, eine je Stufe der Staffel,
// damit der Betrieb Frist, Gebuehr und Schutzmechanismen an einem Stueck
// sehen kann.
//
// Der Riegel laeuft doppelt: ueber die Verbindungszeichenfolge
// (testdb-guard.mjs) und darueber, dass DATABASE_URL tatsaechlich auf die
// Testdatenbank zeigt - also ueber scripts/testdb-run.mjs gestartet wurde.
//
// Aufruf:
//   node scripts/testdb-run.mjs node scripts/testdb-storno-demo.mjs
//   node scripts/testdb-run.mjs node scripts/testdb-storno-demo.mjs --anlegen
//   node scripts/testdb-run.mjs node scripts/testdb-storno-demo.mjs --entfernen

import { createHash } from "node:crypto";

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

const anlegen = process.argv.includes("--anlegen");
const entfernen = process.argv.includes("--entfernen");

/** Kennzeichen, an dem sich jede Demobuchung wiedererkennen laesst. */
const KENNZEICHEN = "DEMO-STORNO";
const DEMO_MAIL = "demo.storno@example.invalid";

/**
 * Die Stufen der Staffel, je eine Buchung.
 *
 * Die Tage sind so gewaehlt, dass jede Stufe eindeutig greift und nicht
 * auf einem Grenztag liegt - bei einer Vorfuehrung soll nicht die Frage
 * aufkommen, ob der Tag noch dazugehoert.
 */
const STUFEN = [
  { name: "kostenfrei", tage: 120, erwartet: "0 %" },
  { name: "40 Prozent", tage: 50, erwartet: "40 %" },
  { name: "70 Prozent", tage: 20, erwartet: "70 %" },
  { name: "90 Prozent", tage: 3, erwartet: "90 %" },
];

const tag = (n) => new Date(Date.now() + n * 86_400_000).toISOString().slice(0, 10);

/** Derselbe Streuwert, den lib/hotel/consent.ts bildet. */
function textHash(zeilen) {
  const normalisiert = zeilen
    .map((z) => z.replace(/\s+/g, " ").trim())
    .filter((z) => z.length > 0)
    .join("\n");

  return createHash("sha256").update(normalisiert, "utf8").digest("hex");
}

async function zeigeStand() {
  const vorhanden = await db.orm.hotel.Booking
    .where({ internalNote: KENNZEICHEN })
    .select("id", "bookingNumber", "checkIn", "status", "paymentMethod")
    .orderBy((b) => b.id.asc())
    .all();

  console.log(`Datenbank: ${ziel.datenbank} (${ziel.host}:${ziel.port})`);
  console.log("");

  if (vorhanden.length === 0) {
    console.log("Keine Demobuchungen vorhanden.");
  } else {
    console.log(`Demobuchungen (${vorhanden.length}):`);

    for (const b of vorhanden) {
      console.log(
        `  ${b.bookingNumber.padEnd(22)} Anreise ${b.checkIn}  ${String(b.status).padEnd(10)} ${b.paymentMethod}`
      );
    }
  }

  console.log("");
  console.log("Mit --anlegen erzeugen, mit --entfernen wieder loeschen.");
}

async function loesche() {
  const vorhanden = await db.orm.hotel.Booking
    .where({ internalNote: KENNZEICHEN })
    .select("id")
    .all();

  for (const b of vorhanden) {
    // Reihenfolge wie bei jedem Loeschen einer Buchung: erst alles, was
    // auf sie zeigt, dann sie selbst.
    await db.orm.hotel.PaymentEvent.where({ bookingId: b.id }).delete();
    await db.orm.hotel.BookingExtra.where({ bookingId: b.id }).delete();

    const zimmer = await db.orm.hotel.BookingRoom
      .where({ bookingId: b.id })
      .select("id")
      .all();

    for (const z of zimmer) {
      await db.orm.hotel.BookingRoomGuest.where({ bookingRoomId: z.id }).delete();
    }

    await db.orm.hotel.BookingRoom.where({ bookingId: b.id }).delete();
    await db.orm.hotel.SyncJob.where({ bookingId: b.id }).delete();
    await db.orm.hotel.Booking.where({ id: b.id }).delete();
  }

  // Der Demogast verschwindet nur, wenn keine Buchung mehr an ihm haengt.
  const gast = await db.orm.hotel.Guest.first({ email: DEMO_MAIL });

  if (gast) {
    const uebrig = await db.orm.hotel.Booking.where({ guestId: gast.id }).select("id").all();

    if (uebrig.length === 0) {
      await db.orm.hotel.Guest.where({ id: gast.id }).delete();
    }
  }

  return vorhanden.length;
}

try {
  if (!anlegen && !entfernen) {
    await zeigeStand();
    process.exit(0);
  }

  if (entfernen) {
    const anzahl = await loesche();

    console.log(`${anzahl} Demobuchung(en) entfernt.`);
    process.exit(0);
  }

  // --- Anlegen -----------------------------------------------------------
  // Erst aufraeumen, damit ein zweiter Aufruf nicht die doppelte Menge
  // erzeugt.
  const alt = await loesche();

  if (alt > 0) console.log(`${alt} aeltere Demobuchung(en) entfernt.`);

  const hotel = await db.orm.hotel.Hotel.orderBy((h) => h.id.asc()).first();
  const zimmerart = await db.orm.hotel.RoomType.orderBy((r) => r.id.asc()).first();
  const tarif = await db.orm.hotel.RatePlan.orderBy((p) => p.id.asc()).first();

  const richtlinie = await db.orm.hotel.CancellationPolicy
    .where({ id: tarif?.cancellationPolicyId ?? 1 })
    .include("rules", (r) =>
      r.select("appliesFromDaysBefore", "basis", "feePercent", "feeAmount")
    )
    .first();

  if (!hotel || !zimmerart || !tarif || !richtlinie) {
    console.error("ABBRUCH: In der Testdatenbank fehlen Hotel, Zimmerart, Tarif oder Richtlinie.");
    process.exit(1);
  }

  const regeln = [...richtlinie.rules].sort(
    (a, b) => b.appliesFromDaysBefore - a.appliesFromDaysBefore
  );

  const groesste = Math.max(...regeln.map((r) => r.appliesFromDaysBefore));

  const gast =
    (await db.orm.hotel.Guest.first({ email: DEMO_MAIL })) ??
    (await db.orm.hotel.Guest.create({
      firstName: "Demo",
      lastName: "Gast",
      email: DEMO_MAIL,
      phone: "+43 664 0000000",
      street: "Musterweg 1",
      postalCode: "8010",
      city: "Graz",
      countryCode: "AT",
    }));

  console.log("");
  console.log("Angelegt:");

  for (const [nummer, stufe] of STUFEN.entries()) {
    const checkInText = tag(stufe.tage);
    const checkOutText = tag(stufe.tage + 2);

    // Datumsspalten erwarten ein Temporal.PlainDate, keine Zeichenkette -
    // der Buchungsdienst wandelt an derselben Stelle genauso um.
    const checkIn = Temporal.PlainDate.from(checkInText);
    const checkOut = Temporal.PlainDate.from(checkOutText);

    const betrag = "200.00";

    const text = [`Kostenlose Stornierung bis ${groesste} Tage vor Anreise.`];

    // Die letzte Stufe bekommt KEINEN Zustimmungsnachweis. So laesst sich
    // vorfuehren, dass eine Belastung ohne belegte Zustimmung abgelehnt
    // wird - der wichtigste Schutz der ganzen Strecke.
    const mitZustimmung = nummer < STUFEN.length - 1;

    const snapshot = {
      version: 1,
      code: richtlinie.code,
      name: richtlinie.name,
      description: richtlinie.description,
      noShowFeePercent: String(richtlinie.noShowFeePercent ?? "0"),
      rules: regeln.map((r) => ({
        appliesFromDaysBefore: r.appliesFromDaysBefore,
        basis: r.basis,
        feePercent: r.feePercent === null ? null : String(r.feePercent),
        feeAmount: r.feeAmount === null ? null : String(r.feeAmount),
      })),
      frozenAt: new Date().toISOString(),
      freeUntilDate: new Date(
        Date.parse(`${checkInText}T00:00:00Z`) - groesste * 86_400_000
      )
        .toISOString()
        .slice(0, 10),
      text,
      ...(mitZustimmung
        ? {
            consent: {
              version: 1,
              at: new Date().toISOString(),
              terms: true,
              privacy: true,
              cancellation: {
                policyCode: richtlinie.code,
                snapshotVersion: 1,
                textHash: textHash(text),
                lineCount: text.length,
                displayConfirmed: true,
              },
            },
          }
        : {}),
    };

    const buchung = await db.orm.hotel.Booking.create({
      hotelId: hotel.id,
      guestId: gast.id,
      bookingNumber: `DEMO-${String(nummer + 1).padStart(2, "0")}-${stufe.tage}T`,
      checkIn,
      checkOut,
      adults: 2,
      children: 0,
      status: "CONFIRMED",
      source: "WEBSITE",
      currency: hotel.currency ?? "EUR",
      roomsTotal: betrag,
      extrasTotal: "0.00",
      discountTotal: "0.00",
      totalAmount: betrag,
      // Eine erfundene Kartenreferenz. Sie genuegt, damit die Oberflaeche
      // die Stornoknoepfe zeigt; eine echte Belastung wuerde Stripe
      // zurueckweisen, weil es diesen Kunden nicht gibt. Genau so soll es
      // bei einer Vorfuehrung auch sein.
      paymentMethod: "CARD_GUARANTEE",
      paymentStatus: "VERIFIED",
      paymentProvider: "stripe",
      paymentCustomerRef: "cus_DEMO_NICHT_ECHT",
      paymentMethodRef: "pm_DEMO_NICHT_ECHT",
      cardBrand: "visa",
      cardLast4: "4242",
      cancellationPolicySnapshot: snapshot,
      internalNote: KENNZEICHEN,
    });

    await db.orm.hotel.BookingRoom.create({
      bookingId: buchung.id,
      roomTypeId: zimmerart.id,
      ratePlanId: tarif.id,
      checkIn,
      checkOut,
      adults: 2,
      children: 0,
      pricingModeSnapshot: zimmerart.pricingMode,
      mealPlanSnapshot: tarif.mealPlan,
      totalAmount: betrag,
    });

    console.log(
      `  ${buchung.bookingNumber.padEnd(22)} Anreise in ${String(stufe.tage).padStart(3)} Tagen` +
        `  erwartete Gebuehr ${stufe.erwartet.padEnd(5)}` +
        (mitZustimmung ? "" : "  OHNE Zustimmungsnachweis")
    );
  }

  console.log("");
  console.log(`Kennzeichen aller Demobuchungen: internalNote = "${KENNZEICHEN}"`);
  console.log("Entfernen mit:");
  console.log("  node scripts/testdb-run.mjs node scripts/testdb-storno-demo.mjs --entfernen");
} finally {
  await db.close();
}
