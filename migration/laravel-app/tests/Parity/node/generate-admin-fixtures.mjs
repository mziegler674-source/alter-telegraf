// Paritaets-Fixtures fuer die reine Logik der Verwaltung aus A's ORIGINALEN
// Funktionen: Preiskalender (planPriceChange, summarisePlan) und
// Menuevorlagen (findMatchingTemplate, parsePriceInput).
// Aufruf: powershell -File tests/Parity/generate.ps1. Kein Datenbankzugriff.
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { assertReference } from './reference.mjs';

const OUT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../Fixtures/parity');
assertReference(['lib']);

const rc = await import('@/lib/hotel/rate-calendar');
const menu = await import('@/lib/menu/constants');

let seed = 0xad417;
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
const amount = () => `${int(0, 400)}.${String(int(0, 99)).padStart(2, '0')}`;

const cases = { plans: [], templates: [], prices: [] };

for (let i = 0; i < 400; i++) {
    const from = addDays('2026-11-01', int(0, 500));
    const to = addDays(from, int(-2, 40));
    const roomTypeId = int(1, 3);
    const occupancy = int(1, 3);
    const rows = [];
    for (let r = 0; r < int(0, 25); r++) {
        rows.push({
            roomTypeId: int(1, 3),
            occupancy: int(1, 3),
            date: chance(0.3) ? null : addDays(from, int(-5, 45)),
            amount: amount(),
        });
    }
    const mode = pick(['SET', 'PERCENT', 'DELTA', 'RESET']);
    const value = mode === 'SET' ? pick([0, 99, 139.5, 0.005, 89.995, -5, 100000, 12.345]) : mode === 'PERCENT' ? pick([-100, -12.5, 0, 7, 33.333, 500, 2.5]) : pick([-50, -0.01, 0, 10, 19.995, -100000]);
    const weekdays = chance(0.5) ? [] : [...new Set(Array.from({ length: int(1, 4) }, () => int(0, 6)))];
    const input = { mode, value, from, to, weekdays, occupancy, roomTypeId, rows };
    let output;
    let summary = null;
    try {
        output = rc.planPriceChange(input);
        summary = rc.summarisePlan(output);
    } catch (e) {
        output = { error: e.message };
    }
    cases.plans.push({ input, output, summary });
}

const DISHES = ['Schnitzel', ' Schnitzel ', 'Gulasch', 'Backhendl'];
for (let i = 0; i < 200; i++) {
    const templates = Array.from({ length: int(0, 6) }, (_, k) => ({
        id: k + 1,
        dish: pick(DISHES),
        description: pick([null, '', 'mit Salat', ' mit Salat']),
        price: pick(['17.5', '17.50', '17,5', 17.5, 'abc', '', '0', '1e2', '100']),
    }));
    const wanted = { dish: pick(DISHES).trim(), description: pick([null, 'mit Salat']), price: pick(['17.50', '17,5', '100', 'abc', '']) };
    cases.templates.push({ input: { templates, wanted }, output: menu.findMatchingTemplate(templates, wanted)?.id ?? null });
}

for (const v of ['16,90', ' 16.9 ', '1 234,5', '12,3,4', '', ' 12,00 ', 'abc', '7']) {
    cases.prices.push({ input: v, output: menu.parsePriceInput(v) });
}

mkdirSync(OUT, { recursive: true });
writeFileSync(path.join(OUT, 'admin.json'), JSON.stringify({ source: 'A @ acb5aae', cases }, null, 1));
console.log(`admin.json: ${cases.plans.length} Preisänderungen, ${cases.templates.length} Vorlagenvergleiche, ${cases.prices.length} Preiseingaben`);
