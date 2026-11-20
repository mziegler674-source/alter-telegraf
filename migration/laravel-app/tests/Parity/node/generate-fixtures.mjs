// Erzeugt Paritaets-Fixtures aus den ORIGINALEN TypeScript-Funktionen der
// Next.js-Anwendung (A). Die PHP-Tests vergleichen jede Ausgabe damit.
//
// Aufruf (aus migration/laravel-app):
//   powershell -File tests/Parity/generate.ps1
//
// - Feste Zufallssaat: gleiche Fixtures bei jedem Lauf.
// - Kein Datenbankzugriff: @/prisma/db ist ein Platzhalter, der abbricht.
// - Bricht ab, wenn lib/ von A nicht exakt dem Referenzcommit entspricht.
import { execSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { A_ROOT } from './loader.mjs';

const REFERENCE = 'acb5aae';
const OUT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../Fixtures/parity');

// ---- Referenzstand pruefen ------------------------------------------------
const head = execSync('git rev-parse --short=7 HEAD', { cwd: A_ROOT }).toString().trim();
const dirty = execSync('git status --porcelain -- lib', { cwd: A_ROOT }).toString().trim();
if (head !== REFERENCE || dirty !== '') {
    console.error(`ABBRUCH: A steht auf ${head}${dirty ? ' mit Aenderungen in lib/' : ''}, erwartet ${REFERENCE} ohne Aenderungen.`);
    process.exit(1);
}

const money = await import('@/lib/money');
const pricing = await import('@/lib/hotel/pricing');
const cityTax = await import('@/lib/hotel/city-tax');
const rc = await import('@/lib/hotel/rate-calendar');
const promo = await import('@/lib/hotel/promotions');
const canc = await import('@/lib/hotel/cancellation');
const alloc = await import('@/lib/hotel/allocation');
const avail = await import('@/lib/hotel/availability');
const consent = await import('@/lib/hotel/consent');
const guest = await import('@/lib/hotel/guest-validation');
const service = await import('@/lib/hotel/booking-service');

// ---- Zufall mit fester Saat (mulberry32) ----------------------------------
let seed = 0x7e1e9a5;
const rnd = () => {
    seed |= 0; seed = (seed + 0x6d2b79f5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
};
const int = (a, b) => a + Math.floor(rnd() * (b - a + 1));
const pick = (arr) => arr[Math.floor(rnd() * arr.length)];
const chance = (p) => rnd() < p;
const addDays = (date, n) => {
    const [y, m, d] = date.split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d + n)).toISOString().slice(0, 10);
};
const randomDate = (from, spanDays) => addDays(from, int(0, spanDays));
const cents = (c) => pricing.fromCents(c);

/** Fuehrt fn aus und haelt Ergebnis ODER Fehler fest. */
const capture = (fn) => {
    try {
        return { ok: true, value: fn() };
    } catch (e) {
        return { ok: false, error: e?.message ?? String(e), status: e?.status ?? null, details: e?.details ?? null };
    }
};

const files = {};
const write = (name, cases) => {
    files[name] = cases.length;
    writeFileSync(path.join(OUT, `${name}.json`), JSON.stringify({
        source: `A @ ${REFERENCE}`,
        note: 'Automatisch erzeugt aus den TypeScript-Funktionen der Next.js-Anwendung. Nicht von Hand aendern.',
        cases,
    }));
};
mkdirSync(OUT, { recursive: true });

const PERCENTS = ['0.00', '5.00', '10.00', '12.35', '12.50', '15.00', '17.77', '20.00', '33.33', '40.00', '66.67', '99.99', '100.00'];
const randomPercent = () => (chance(0.6) ? pick(PERCENTS) : (int(0, 10000) / 100).toFixed(2));

// ===========================================================================
// 1. Geld: Parsen und Darstellung
// ===========================================================================
{
    const inputs = ['18.8', '12', '139', '0', '0.05', '1234.5', '1234567.89', '-3.2', '-0.01', '12,5', '1.234,56',
        '1.234', '  7.50 ', '', 'abc', '1e3', '12.345', null, 139, 0, 18.8, -10, 1234.5, 0.1 + 0.2];
    const cases = inputs.map((v) => ({
        input: v,
        formatMoney: money.formatMoney(v),
        formatAmount: money.formatAmount(v),
        formatMoneyDelta: money.formatMoneyDelta(v),
    }));
    for (const c of [0, 1, 5, 99, 100, 1880, 123456, -250, 100000000]) {
        cases.push({ cents: c, formatMoneyCents: money.formatMoneyCents(c), fromCents: pricing.fromCents(c) });
    }
    for (const p of [0, 10, 12.5, 12.345, 33.333, -10, 100, 0.005, 7.125]) {
        cases.push({ percent: p, formatPercent: money.formatPercent(p) });
    }
    for (const s of ['0', '0.5', '0.05', '12', '12.3', '12.34', '-1.5', '1,5', 139, 18.8, '12.345', 'x', '']) {
        cases.push({ toCentsInput: s, toCents: capture(() => pricing.toCents(s)) });
    }
    write('money', cases);
}

// ===========================================================================
// 2. Datumsrechnung
// ===========================================================================
{
    const cases = [];
    for (let i = 0; i < 200; i++) {
        const a = randomDate('2025-01-01', 1500);
        const b = chance(0.1) ? a : addDays(a, int(-5, 70));
        cases.push({
            a, b,
            nightsBetween: pricing.nightsBetween(a, b),
            daysBetween: canc.daysBetween(a, b),
            stayNights: capture(() => rc.stayNights(a, b)),
            nextDate: rc.nextDate(a),
            weekdayOf: rc.weekdayOf(a),
        });
    }
    // Schaltjahr, Monats- und Jahresgrenzen, Sommer-/Winterzeit
    for (const [a, b] of [['2028-02-28', '2028-03-01'], ['2026-03-28', '2026-03-30'], ['2026-10-24', '2026-10-26'],
        ['2026-12-31', '2027-01-01'], ['2026-12-30', '2027-01-02']]) {
        cases.push({ a, b, nightsBetween: pricing.nightsBetween(a, b), daysBetween: canc.daysBetween(a, b),
            stayNights: capture(() => rc.stayNights(a, b)), nextDate: rc.nextDate(a), weekdayOf: rc.weekdayOf(a) });
    }
    write('dates', cases);
}

// ===========================================================================
// 3. Kurtaxe
// ===========================================================================
{
    const cases = [];
    for (let i = 0; i < 300; i++) {
        const start = chance(0.5) ? randomDate('2026-12-15', 25) : randomDate('2025-06-01', 1200);
        const nights = rc.stayNights(start, addDays(start, int(1, 14)));
        const shuffled = chance(0.2) ? [...nights].reverse() : nights;
        const persons = pick([0, 1, 1, 2, 2, 3, 4, 5, -1, 2.7]);
        cases.push({ input: { nights: shuffled, persons }, output: cityTax.calculateCityTax({ nights: shuffled, persons }) });
    }
    for (const p of [{ adults: 2, children: 0 }, { adults: 2, children: 3 }, { adults: 0, children: 2 }, { adults: -1, children: 0 }]) {
        cases.push({ taxablePersons: p, output: cityTax.taxablePersons(p) });
    }
    for (const d of ['2026-12-31', '2027-01-01', '2020-01-01', '2030-05-05']) {
        cases.push({ rateForNight: d, output: cityTax.rateForNight(d) });
    }
    write('city-tax', cases);
}

// ===========================================================================
// 4. Preis je Nacht (Grundpreis / Tagespreis)
// ===========================================================================
{
    const cases = [];
    for (let i = 0; i < 300; i++) {
        const checkIn = randomDate('2026-11-01', 400);
        const nights = rc.stayNights(checkIn, addDays(checkIn, int(1, 12)));
        const rows = [];
        for (const rt of [1, 2, 3]) {
            for (const occ of [1, 2, 3, 4]) {
                if (chance(0.7)) rows.push({ roomTypeId: rt, occupancy: occ, date: null, amount: cents(int(5000, 25000)) });
                for (const n of nights) {
                    if (chance(0.25)) rows.push({ roomTypeId: rt, occupancy: occ, date: n, amount: cents(int(5000, 30000)) });
                }
            }
        }
        const roomTypeId = int(1, 3);
        const occupancy = int(1, 4);
        const resolved = rc.resolveNightPrices({ nights, rows, roomTypeId, occupancy });
        cases.push({
            input: { nights, rows, roomTypeId, occupancy },
            output: resolved,
            span: resolved ? rc.priceSpan(resolved) : null,
            totalCents: resolved ? rc.nightsTotalCents(resolved) : null,
        });
    }
    cases.push({ input: { nights: [], rows: [], roomTypeId: 1, occupancy: 1 }, output: rc.resolveNightPrices({ nights: [], rows: [], roomTypeId: 1, occupancy: 1 }), span: rc.priceSpan([]), totalCents: 0 });
    write('rate-calendar', cases);
}

// ===========================================================================
// 5. Aktionen
// ===========================================================================
const randomPromotion = (id) => {
    const type = pick(promo.PROMOTION_TYPES);
    const longStay = chance(0.15);
    const usesAmount = chance(0.3);
    const window = (base, span) => (chance(0.3) ? randomDate(base, span) : null);
    return {
        id,
        code: longStay ? `LONGSTAY_${int(2, 7)}` : pick(['SOMMER', 'WINTER', 'Herbst24', 'FRUEH', 'LAST', 'STAMM', 'X']) + id,
        name: `Aktion ${id}`,
        type,
        channel: chance(0.85) ? 'PUBLIC' : 'MOBILE',
        active: chance(0.85),
        discountPercent: usesAmount ? '0.00' : randomPercent(),
        discountAmount: usesAmount ? cents(int(0, 20000)) : (chance(0.1) ? cents(int(0, 5000)) : null),
        bookingFrom: window('2026-09-01', 120),
        bookingTo: window('2026-11-01', 200),
        stayFrom: window('2026-10-01', 200),
        arrivalTo: window('2027-01-01', 200),
        departureFrom: window('2026-11-01', 200),
        stayTo: window('2027-01-01', 300),
        minStayNights: chance(0.3) ? int(1, 7) : null,
        maxStayNights: chance(0.2) ? int(2, 14) : null,
        earlyBookerDays: type === 'EARLY_BOOKER' || chance(0.1) ? int(1, 90) : null,
        lastMinuteDays: type === 'LAST_MINUTE' || chance(0.1) ? int(1, 14) : null,
        requiresCode: chance(0.3),
        roomTypeIds: chance(0.3) ? [int(1, 3)] : [],
        ratePlanIds: chance(0.2) ? [int(1, 2)] : [],
    };
};
const randomContext = () => {
    const checkIn = randomDate('2026-11-01', 300);
    const nights = int(1, 14);
    return {
        checkIn, checkOut: addDays(checkIn, nights), nights,
        bookedOn: addDays(checkIn, -int(0, 120)),
        roomTypeId: int(1, 3), ratePlanId: int(1, 2),
        ...(chance(0.1) ? { channel: 'MOBILE' } : {}),
    };
};
{
    const cases = [];
    for (let i = 0; i < 600; i++) {
        const promotions = Array.from({ length: int(0, 6) }, (_, k) => randomPromotion(k + 1 + i * 10));
        const context = randomContext();
        const roomsTotalCents = pick([0, int(1000, 300000), int(1, 99)]);
        const codePool = [null, '', '  ', 'UNBEKANNT', ...promotions.map((p) => p.code), ...promotions.map((p) => ` ${p.code.toLowerCase()} `)];
        const rawCode = pick(codePool);
        cases.push({
            input: { promotions, context, roomsTotalCents, rawCode },
            verdicts: promotions.map((p) => promo.checkPromotion(p, context)),
            discountCents: promotions.map((p) => promo.discountCentsFor(p, roomsTotalCents)),
            resolveDiscount: promo.resolveDiscount(promotions, context, roomsTotalCents),
            withCode: promo.resolveDiscountWithCode(promotions, context, roomsTotalCents, rawCode),
            evaluate: promo.evaluatePromotions(promotions, context, roomsTotalCents, rawCode),
            describe: promotions.map((p) => promo.describePromotion(p)),
        });
    }
    for (let i = 0; i < 200; i++) {
        const p = randomPromotion(i);
        const input = {
            type: p.type,
            discountPercent: pick([0, 10, 12.5, -1, 101, 50]),
            discountAmount: pick([null, 0, 15, -5]),
            bookingFrom: p.bookingFrom, bookingTo: p.bookingTo, stayFrom: p.stayFrom, arrivalTo: p.arrivalTo,
            departureFrom: p.departureFrom, stayTo: p.stayTo,
            minStayNights: pick([null, 0, 1, 3, 10]), maxStayNights: pick([null, 0, 2, 7]),
            earlyBookerDays: p.earlyBookerDays, lastMinuteDays: p.lastMinuteDays,
        };
        cases.push({ validateInput: input, validate: promo.validatePromotion(input) });
    }
    write('promotions', cases);
}

// ===========================================================================
// 6. Angebotspreis (quoteOffer aus booking-service.ts) - Zusammenspiel von
//    Naechten, Rabatt, Fruehstueck und Kurtaxe
// ===========================================================================
{
    const cases = [];
    for (let i = 0; i < 600; i++) {
        const checkIn = chance(0.3) ? randomDate('2026-12-20', 15) : randomDate('2026-11-20', 400);
        const nights = int(1, 14);
        const checkOut = addDays(checkIn, nights);
        const nightDates = rc.stayNights(checkIn, checkOut);
        const constant = chance(0.2);
        const nightPrices = constant ? undefined : nightDates.map((d) => ({ date: d, amount: cents(int(5000, 30000)), source: chance(0.3) ? 'DATE' : 'BASE' }));
        const adults = int(1, 4);
        const children = int(0, 3);
        const input = {
            nights,
            ...(constant ? { pricePerNight: cents(int(5000, 25000)) } : { nightPrices }),
            persons: adults + children, adults, children,
            breakfast: chance(0.5),
            breakfastPrice: pick(['15.00', '15.00', '12.50', null]),
            promotions: Array.from({ length: int(0, 5) }, (_, k) => randomPromotion(k + 1)),
            roomTypeId: int(1, 3), ratePlanId: 1,
            checkIn, checkOut,
            bookedOn: addDays(checkIn, -int(0, 100)),
            promotionCode: chance(0.4) ? pick(['SOMMER1', 'winter2', 'X3', 'NIX', 'LONGSTAY_3']) : null,
        };
        cases.push({ input, output: service.quoteOffer(input) });
    }
    write('quote', cases);
}

// ===========================================================================
// 7. Storno, Stornogebuehr, Nichtanreise
// ===========================================================================
const randomPolicy = () => {
    const rules = [];
    const used = new Set();
    for (let k = 0; k < int(0, 4); k++) {
        const days = pick([1, 2, 3, 7, 14, 28, 30, 89]);
        if (used.has(days)) continue;
        used.add(days);
        const basis = pick(canc.CANCELLATION_BASES);
        rules.push({
            appliesFromDaysBefore: days,
            basis,
            feePercent: basis === 'FIXED_AMOUNT' ? null : (chance(0.1) ? null : randomPercent()),
            feeAmount: basis === 'FIXED_AMOUNT' ? (chance(0.1) ? null : cents(int(0, 50000))) : null,
        });
    }
    return {
        code: 'STANDARD', name: 'Standard-Stornierungsbedingungen',
        description: chance(0.5) ? 'Kostenlose Stornierung bis 3 Tage vor Anreise.' : null,
        noShowFeePercent: chance(0.2) ? null : randomPercent(),
        rules,
    };
};
{
    const cases = [];
    const seedPolicy = { code: 'STANDARD', name: 'Standard-Stornierungsbedingungen', description: 'Kostenlose Stornierung bis 3 Tage vor Anreise.',
        noShowFeePercent: '100.00', rules: [{ appliesFromDaysBefore: 3, basis: 'PERCENT_OF_TOTAL', feePercent: '100.00', feeAmount: null }] };
    for (let i = 0; i < 700; i++) {
        const policy = i < 50 ? seedPolicy : randomPolicy();
        const checkIn = randomDate('2026-11-20', 300);
        const input = {
            policy,
            totalAmount: cents(int(0, 400000)),
            firstNightAmount: cents(int(0, 30000)),
            checkIn,
            cancelledOn: addDays(checkIn, -int(-3, 100)),
            noShow: chance(0.15),
        };
        cases.push({
            input,
            fee: canc.calculateCancellationFee(input),
            preview: canc.previewCancellation({ policy, totalAmount: input.totalAmount, firstNightAmount: chance(0.2) ? null : input.firstNightAmount, checkIn }),
            previewNullNight: canc.previewCancellation({ policy, totalAmount: input.totalAmount, firstNightAmount: null, checkIn }),
            describe: canc.describePolicy(policy),
            freeUntilDate: canc.freeUntilDate(policy.rules, checkIn),
            freeUntilDaysBefore: canc.freeUntilDaysBefore(policy.rules),
            applicableRule: canc.applicableRule(policy.rules, canc.daysBetween(input.cancelledOn, checkIn)),
            snapshot: canc.buildPolicySnapshot(policy, { checkIn, frozenAt: '2026-11-20T10:00:00.000Z' }),
        });
    }
    write('cancellation', cases);
}

// ===========================================================================
// 8. Verfuegbarkeit und Zimmerzuteilung (physische Zimmer)
// ===========================================================================
// Die 17 Zimmer aus scripts/seed-hotel.mjs: EZ=1, DZ=2, DZS=3
const SEED_ROOMS = [
    ['11', 1, 'EINZELBETT', 1], ['12', 1, 'EINZELBETT', 1], ['14', 1, 'EINZELBETT', 1], ['15', 2, 'DOPPELBETT', 2],
    ['16', 2, 'DOPPELBETT', 2], ['17', 1, 'EINZELBETT', 1], ['18', 1, 'EINZELBETT', 1], ['19', 1, 'EINZELBETT', 1],
    ['20', 1, 'EINZELBETT', 1], ['21', 3, 'DOPPELBETT_PLUS_ZWEI', 4], ['22', 3, 'DOPPELBETT_PLUS_ZWEI', 4],
    ['23', 2, 'DOPPELBETT', 2], ['24', 3, 'DOPPELBETT_PLUS_ZWEI', 4], ['25', 2, 'DOPPELBETT', 2],
    ['26', 3, 'DREI_BETTEN', 3], ['27', 2, 'ZWEI_EINZELBETTEN', 2], ['28', 2, 'ZWEI_EINZELBETTEN', 2],
].map(([number, roomTypeId, bedType, maxOccupancy], i) => ({ id: i + 1, number, roomTypeId, bedType, maxOccupancy, active: true, status: 'CLEAN' }));
{
    const cases = [];
    for (let i = 0; i < 400; i++) {
        const rooms = SEED_ROOMS.map((r) => ({
            ...r,
            active: chance(0.95),
            status: chance(0.07) ? 'OUT_OF_SERVICE' : pick(['CLEAN', 'DIRTY', 'INSPECTED']),
            // gelegentlich eine Kategorie mit gemischter Belegung (wie DZ mit Einzelbett)
            ...(chance(0.05) ? { maxOccupancy: 1, bedType: 'EINZELBETT' } : {}),
        }));
        const base = '2026-12-01';
        const demands = Array.from({ length: int(0, 22) }, (_, k) => {
            const ci = randomDate(base, 20);
            const rt = int(1, 3);
            return {
                key: String(k + 1),
                roomTypeId: rt,
                persons: rt === 1 ? 1 : rt === 2 ? int(1, 2) : int(1, 4),
                bedType: chance(0.5) ? null : pick(avail.BED_TYPES),
                roomId: chance(0.5) ? int(1, 17) : null,
                checkIn: ci,
                checkOut: addDays(ci, int(1, 6)),
            };
        });
        const blocks = Array.from({ length: int(0, 3) }, () => {
            const s = randomDate(base, 20);
            return { roomId: int(1, 17), startDate: s, endDate: addDays(s, int(1, 5)) };
        });
        const ci = randomDate(base, 20);
        const rt = int(1, 3);
        const request = { roomTypeId: rt, persons: rt === 3 ? int(1, 4) : int(1, 2), bedType: chance(0.5) ? null : pick(avail.BED_TYPES), checkIn: ci, checkOut: addDays(ci, int(1, 7)) };
        const demand = demands[0];
        const day = randomDate(base, 25);
        cases.push({
            input: { rooms, demands, blocks, request },
            available: alloc.availableForRequest({ rooms, demands, blocks, request }),
            availableLimited: alloc.availableForRequest({ rooms, demands, blocks, request, limit: 2 }),
            assignment: demand ? rooms.map((room) => alloc.assignmentProblem(room, demand, demands, blocks)) : null,
            assignable: demand ? alloc.assignableRooms(rooms, demand, demands, blocks).map((r) => r.id) : null,
            day,
            dayStatus: rooms.map((room) => alloc.dayStatus(room, day, demands, blocks)),
        });
    }
    // Angebote je Personenzahl (availability.ts)
    for (let i = 0; i < 80; i++) {
        const roomTypes = [1, 2, 3].map((id) => ({ id, code: ['EZ', 'DZ', 'DZS'][id - 1], name: ['Einzelzimmer', 'Doppelzimmer', 'Doppelzimmer mit Schlafsofa'][id - 1], active: chance(0.9) }));
        const rooms = SEED_ROOMS.map((r) => ({ ...r, active: chance(0.9) }));
        const prices = [];
        for (const rt of [1, 2, 3]) for (const occ of [1, 2, 3, 4]) if (chance(0.6)) prices.push({ roomTypeId: rt, occupancy: occ, amount: cents(int(5000, 20000)) });
        const persons = pick([0, 1, 2, 3, 4, 5, 2.5]);
        cases.push({
            offersInput: { roomTypes, rooms, prices, persons },
            offers: avail.offersForOccupancy(roomTypes, rooms, prices, persons),
            bedTypeOptions: [1, 2, 3].map((rt) => avail.bedTypeOptions(rooms, rt, Math.max(1, Math.floor(persons) || 1))),
        });
    }
    write('allocation', cases);
}

// ===========================================================================
// 9. Zustimmungsnachweis
// ===========================================================================
{
    const cases = [];
    const texts = [
        [], [''], ['Kostenlose Stornierung bis 3 Tage vor Anreise.'],
        ['  Kostenlose   Stornierung\tbis 3 Tage ', '', 'Ab weniger als 3 Tagen vor Anreise berechnen wir 100 % des Buchungsbetrags.'],
        ['Zeile mit geschütztem Leerzeichen', 'Umlaute äöüß – „Anführung“', ' Geviert '],
    ];
    for (const shownText of texts) {
        const h = consent.hashPolicyText(shownText);
        for (const clientHash of [null, h, h.toUpperCase(), 'falsch']) {
            for (const [t, p] of [[true, true], [true, false], [false, true]]) {
                cases.push({
                    shownText, clientHash, acceptedTerms: t, acceptedPrivacy: p, hash: h,
                    record: consent.buildConsentRecord({ acceptedTerms: t, acceptedPrivacy: p, policyCode: 'STANDARD', snapshotVersion: 1, shownText, clientHash, at: '2026-11-20T10:00:00.000Z' }),
                });
            }
        }
    }
    write('consent', cases);
}

// ===========================================================================
// 10. Gastangaben
// ===========================================================================
{
    const NAMES = ['Anna', 'Müller', "O'Brien", 'Jean-Luc', 'José', 'Łukasz', '李', 'Anna2', '--', "''", '  Anna   Maria ', '', 'A'.repeat(80), 'A'.repeat(81),
        'Dr. Hans', '<script>', 'Ægir', 'Zoë', 'Ana Maria', 'Ｍａｒｉａ', 'Name 😀', "D’Angelo", '.Anna'];
    const EMAILS = ['gast@beispiel.at', ' Gast@Beispiel.AT ', 'gast@beispiel', 'gast beispiel@x.at', '', 'a@b.cc', 'x'.repeat(150) + '@beispiel.at', 'ÄÖ@umlaut.at', 'gast@@x.at'];
    const PHONES = ['0664 1234567', '+43 664 1234567', '0043 316 686558', '123', 'abc', '+1 (212) 555-0100', '06641234567890123', '', '030 1234567', '0316/686558', '+43 (0) 316 686558', '0 664 123', '+4312345678901234'];
    const COUNTRIES = ['AT', 'DE', 'CH', 'IT', 'LI', 'NL', 'AE', 'GB', 'us', 'XX', 'A', '', 'Österreich'];
    const POSTALS = ['8010', '80331', '1012 AB', '1012ab', '', '123', '00-001', 'SW1A 1AA', '8010-1', '<1>', 'A'.repeat(17), ' 8010 '];
    const STREETS = ['Grabenstraße 12', '12', 'Weg', 'Hauptplatz 3/5', '', 'Ring{1}', 'a'.repeat(161), '  Lange   Gasse  7a '];
    const CITIES = ['Graz', '8010', '', 'Sankt Pölten', 'x'.repeat(81), 'Wien 1'];
    const MESSAGES = [null, '', 'Bitte ruhiges Zimmer.', 'x'.repeat(1001), '   '];
    const cases = [];
    for (let i = 0; i < 700; i++) {
        const input = {
            firstName: pick(NAMES), lastName: pick(NAMES), email: pick(EMAILS), phone: pick(PHONES),
            street: pick(STREETS), postalCode: pick(POSTALS), city: pick(CITIES), countryCode: pick(COUNTRIES),
            message: pick(MESSAGES),
        };
        const publicErrors = guest.validateGuest(input);
        cases.push({
            input,
            public: publicErrors,
            operator: guest.validateGuest(input, guest.GUEST_REQUIRED_OPERATOR),
            first: guest.firstError(publicErrors),
            clean: guest.cleanGuest(input),
            phone: guest.normalisePhone(input.phone, input.countryCode),
        });
    }
    write('guest', cases);
}

// ===========================================================================
// 11. Suchanfrage (parseStayQuery)
// ===========================================================================
{
    const raws = [];
    for (let i = 0; i < 200; i++) {
        const checkIn = chance(0.9) ? randomDate('2026-11-20', 300) : pick(['', '2026-13-01', '20.12.2026', '2026-12-1']);
        raws.push({
            checkIn,
            checkOut: chance(0.9) ? addDays(/^\d{4}-\d{2}-\d{2}$/.test(checkIn) && !checkIn.includes('-13-') ? checkIn : '2026-12-01', int(-2, 70)) : '',
            adults: pick([1, 2, 3, 0, -1, '2', 1.5, null, 'zwei']),
            children: pick([0, 1, 6, 7, -1, undefined, '1', 0.5]),
            breakfast: pick([true, false, 'true', 1]),
            promotionCode: pick([null, 'sommer', '  Winter ', 'X'.repeat(41), 42]),
        });
    }
    write('stay-query', raws.map((raw) => ({ raw, result: capture(() => service.parseStayQuery(raw)) })));
}

console.log('Fixtures erzeugt in', OUT);
for (const [name, count] of Object.entries(files)) console.log(`  ${name.padEnd(14)} ${count} Faelle`);
