// Erzeugt Paritaets-Fixtures fuer die E-Mail-Vorlagen aus den ORIGINALEN
// TypeScript-Vorlagen von A (lib/mail/layout.ts, lib/mail/templates/*).
// Die PHP-Tests (MailParityTest) muessen Betreff, HTML und Text Byte fuer
// Byte gleich erzeugen.
//
// Aufruf: powershell -File tests/Parity/generate.ps1
// Kein Datenbankzugriff, kein Versand.
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { assertReference } from './reference.mjs';

const OUT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../Fixtures/parity');
assertReference(['lib']);

const layout = await import('@/lib/mail/layout');
const hotel = await import('@/lib/mail/templates/hotel-booking');
const restaurant = await import('@/lib/mail/templates/restaurant-reservation');

let seed = 0x51a7e;
const rnd = () => {
    seed |= 0; seed = (seed + 0x6d2b79f5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};
const int = (a, b) => a + Math.floor(rnd() * (b - a + 1));
const pick = (arr) => arr[Math.floor(rnd() * arr.length)];
const chance = (p) => rnd() < p;
const amount = () => `${int(0, 4000)}.${String(int(0, 99)).padStart(2, '0')}`;
const date = () => {
    const d = new Date(Date.UTC(2026, 0, 1 + int(0, 800)));
    return d.toISOString().slice(0, 10);
};

const NAMES = ['Anna', 'Jörg', 'Zoë', 'O\'Brien', 'Ľudmila', 'Max <b>Muster</b>', 'A & B', '"Quote"', 'Ÿvonne', 'Straße'];
const TEXTS = [null, '', 'Bitte ruhiges Zimmer.', 'Ankunft spät <script>alert(1)</script>', 'Mehrzeilig\nzweite Zeile', 'Emoji 🎉 & Umlaute äöü ß', '0'];

const cases = { dates: [], hotel: [], restaurant: [], operator: [] };

for (const d of ['2026-01-01', '2026-02-28', '2026-03-01', '2026-10-24', '2026-12-31', '2027-05-04', '2024-02-29', '2026-02-30', 'kein-datum', '', '2026-1-5']) {
    cases.dates.push({ input: d, output: layout.formatDateLong(d) });
}
for (let i = 0; i < 40; i++) {
    const d = date();
    cases.dates.push({ input: d, output: layout.formatDateLong(d) });
}

for (let i = 0; i < 60; i++) {
    const rates = pick([[], ['2.50'], ['2.50', '2.80'], undefined]);
    const data = {
        hotel: {
            name: pick(['Hotel Alter Telegraf', 'Haus & Hof', 'Telegraf <Graz>']),
            street: pick(['Grabenstraße 12', null, '   ', ' Gasse 1 ']),
            postalCode: pick(['8010', null, '']),
            city: pick(['Graz', null, '']),
            phone: pick(['+43 316 686558', null, '']),
            email: pick(['hotel@example.invalid', null, '']),
            checkInFrom: pick(['15:00', null, '']),
            checkOutUntil: pick(['11:00', null]),
        },
        bookingNumber: `AT-2026-${String(int(1, 9999)).padStart(5, '0')}`,
        guest: { firstName: pick(NAMES), lastName: pick(NAMES), email: pick(['gast@example.invalid', null]) },
        checkIn: date(),
        checkOut: date(),
        nights: int(1, 14),
        adults: int(1, 4),
        children: int(0, 3),
        roomTypeName: pick(['Doppelzimmer', 'Einzelzimmer', 'Suite "Telegraf"']),
        bedTypeLabel: pick(['Doppelbett', 'Zwei Einzelbetten', null, '']),
        breakfast: chance(0.5),
        currency: pick(['EUR', 'EUR', 'CHF', '']),
        roomsTotal: amount(),
        breakfastTotal: amount(),
        ...(chance(0.8) ? { cityTaxTotal: amount() } : {}),
        ...(rates !== undefined ? { cityTaxRates: rates } : {}),
        discountTotal: pick(['0.00', amount()]),
        totalAmount: amount(),
        cancellation: chance(0.7) ? { name: pick(['Flexibel', 'Nicht stornierbar & fix']), text: ['Bis 7 Tage vorher kostenlos.', 'Danach 100 %.'] } : null,
        cardGuarantee: chance(0.4),
        guestMessage: pick(TEXTS),
    };
    cases.hotel.push({ input: data, output: hotel.renderHotelBookingConfirmation(data) });
}

for (let i = 0; i < 40; i++) {
    const data = {
        restaurantName: pick(['Alter Telegraf', 'Hendl-Eck & Co']),
        firstName: pick(NAMES),
        lastName: pick(NAMES),
        email: pick(['gast@example.invalid', 'x@y.at']),
        phone: pick(['+43 660 1234567', '0316 123']),
        date: date(),
        time: pick(['11:30', '18:00', '21:30']),
        guests: int(1, 20),
        message: pick(TEXTS),
    };
    cases.restaurant.push({ input: { data, variant: 'RECEIVED' }, output: restaurant.renderRestaurantReservation(data, 'RECEIVED') });
    cases.restaurant.push({ input: { data, variant: 'CONFIRMED' }, output: restaurant.renderRestaurantReservation(data, 'CONFIRMED') });
    cases.operator.push({ input: data, output: restaurant.renderRestaurantOperatorNotice(data) });
}

mkdirSync(OUT, { recursive: true });
writeFileSync(path.join(OUT, 'mail.json'), JSON.stringify({ source: 'A @ acb5aae', cases }, null, 1));
console.log(`mail.json: ${cases.dates.length} Datumsangaben, ${cases.hotel.length} Hotel-, ${cases.restaurant.length} Gast-, ${cases.operator.length} Betriebsmails`);
