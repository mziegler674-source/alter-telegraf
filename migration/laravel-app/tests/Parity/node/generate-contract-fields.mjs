// Erzeugt app/Http/Admin/contract_fields.php aus A's prisma/contract.json
// (Contract 81680afa): je Tabelle die Felder in der Reihenfolge des Contracts
// mit ihrem Codec. ApiRow gibt NUR diese Felder aus - Hilfsspalten, die es
// nur in MySQL gibt (z. B. rate_prices.date_key), erscheinen nie im JSON.
//
//   node tests/Parity/node/generate-contract-fields.mjs
import { readFileSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import { assertReference } from './reference.mjs';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const A_ROOT = path.resolve(HERE, '../../../../../');
const OUT = path.resolve(HERE, '../../../app/Http/Admin/contract_fields.php');

assertReference(['prisma']);

const contract = JSON.parse(readFileSync(path.join(A_ROOT, 'prisma/contract.json'), 'utf8'));
const models = [];
const walk = (o) => {
    if (!o || typeof o !== 'object') return;
    if (o.fields && o.storage?.table) models.push(o);
    for (const k of Object.keys(o)) walk(o[k]);
};
walk(contract);

const snake = (s) => s.replace(/([a-z0-9])([A-Z])/g, '$1_$2').toLowerCase();
const plural = (s) => (s.endsWith('y') && !/[aeiou]y$/.test(s) ? `${s.slice(0, -1)}ies` : `${s}s`);

const tables = {};
for (const m of models) {
    const table = plural(snake(m.storage.table));
    tables[table] = Object.fromEntries(
        Object.entries(m.fields).map(([field, def]) => [field, { codec: def.type?.codecId ?? 'unknown', nullable: Boolean(def.nullable) }]),
    );
}

// Feldreihenfolge des Contracts; id zuerst (wie die ORM-Zeile).
const php = [
    '<?php',
    '',
    '// ERZEUGT von tests/Parity/node/generate-contract-fields.mjs aus',
    '// prisma/contract.json der Quelle (A @ acb5aae). Nicht von Hand aendern.',
    '// Tabelle (MySQL) => [Feld (camelCase) => Codec]',
    '',
    'return [',
    ...Object.keys(tables).sort().map((t) => {
        const fields = Object.entries(tables[t]).sort(([a], [b]) => (a === 'id' ? -1 : b === 'id' ? 1 : 0));
        return `    '${t}' => [\n${fields.map(([f, d]) => `        '${f}' => '${d.codec}',`).join('\n')}\n    ],`;
    }),
    '];',
    '',
];
writeFileSync(OUT, php.join('\n'));
console.log(`contract_fields.php: ${Object.keys(tables).length} Tabellen`);
