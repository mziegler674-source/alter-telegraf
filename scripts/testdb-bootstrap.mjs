// Legt in der TESTDATENBANK die beiden Datensaetze an, die der eigentliche
// Seed voraussetzt: das Hotel und das Restaurant.
//
// `scripts/seed-hotel.mjs` erwartet ein bereits vorhandenes Hotel (im
// Betrieb entsteht es ueber /admin/hotel/einstellungen). In einer frisch
// migrierten Testdatenbank gibt es keines - dieses Skript schliesst genau
// diese Luecke, damit der Seed anschliessend durchlaeuft.
//
// Mehrfaches Ausfuehren ist unschaedlich: Es wird ueber den fachlichen
// Schluessel gesucht und nur angelegt, was fehlt.
//
// Aufruf (immer ueber den Wrapper, nie direkt):
//   node scripts/testdb-run.mjs node scripts/testdb-bootstrap.mjs

import "temporal-polyfill/full/global";

import postgres from "@prisma/orm-postgres/runtime";
import contractJson from "../prisma/contract.json" with { type: "json" };

import { requireTestDatabase } from "./testdb-guard.mjs";

// Auch hier noch einmal der Riegel: Das Skript darf unter keinen Umstaenden
// in einer anderen Datenbank Stammdaten anlegen.
const ziel = requireTestDatabase();

if (process.env.DATABASE_URL !== ziel.url) {
  console.error(
    "ABBRUCH: DATABASE_URL zeigt nicht auf die Testdatenbank. Bitte ueber scripts/testdb-run.mjs starten."
  );
  process.exit(1);
}

const db = postgres({ contractJson, url: ziel.url });

// Dieselben Werte wie ALTER_TELEGRAF_DEFAULTS in lib/hotel/constants.ts.
const HOTEL = {
  name: "Hotel Alter Telegraf",
  slug: "alter-telegraf",
  street: "Grabenstraße 12",
  postalCode: "8010",
  city: "Graz",
  countryCode: "AT",
  phone: "+43 316 686558",
  email: "hotel@altertelegraf.at",
  timezone: "Europe/Vienna",
  currency: "EUR",
};

const vorhandenesHotel = await db.orm.hotel.Hotel.first({ slug: HOTEL.slug });

if (vorhandenesHotel) {
  console.log(`Hotel vorhanden: ${vorhandenesHotel.name} (id ${vorhandenesHotel.id})`);
} else {
  const hotel = await db.orm.hotel.Hotel.create({
    ...HOTEL,
    checkInFrom: Temporal.PlainTime.from("16:00"),
    checkOutUntil: Temporal.PlainTime.from("12:00"),
    receptionFrom: Temporal.PlainTime.from("08:00"),
    receptionUntil: Temporal.PlainTime.from("22:00"),
  });

  console.log(`Hotel angelegt: ${hotel.name} (id ${hotel.id})`);
}

const vorhandenesRestaurant = await db.orm.public.Restaurant.first({
  slug: "alter-telegraf",
});

if (vorhandenesRestaurant) {
  console.log(
    `Restaurant vorhanden: ${vorhandenesRestaurant.name} (id ${vorhandenesRestaurant.id})`
  );
} else {
  const restaurant = await db.orm.public.Restaurant.create({
    name: "Alter Telegraf",
    slug: "alter-telegraf",
  });

  console.log(`Restaurant angelegt: ${restaurant.name} (id ${restaurant.id})`);
}

console.log("");
console.log("Naechster Schritt:");
console.log("  node scripts/testdb-run.mjs node scripts/seed-hotel.mjs");
