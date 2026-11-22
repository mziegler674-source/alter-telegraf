// Gemeinsame Pruefung: Die Vergleichsquelle muss exakt A @ acb5aae sein.
// Der Migrations-Branch liegt auf acb5aae; geprueft wird deshalb, dass die
// genannten Ordner weder gegenueber acb5aae geaendert noch uncommittet sind.
import { execSync } from 'node:child_process';

import { A_ROOT } from './loader.mjs';

export const REFERENCE = 'acb5aae';

export function assertReference(dirs = ['app', 'components', 'lib']) {
    const list = dirs.join(' ');
    const dirty = execSync(`git status --porcelain -- ${list}`, { cwd: A_ROOT }).toString().trim();
    const diff = execSync(`git diff --stat ${REFERENCE} -- ${list}`, { cwd: A_ROOT }).toString().trim();

    if (dirty !== '' || diff !== '') {
        console.error(`ABBRUCH: ${list} weichen von ${REFERENCE} ab.\n${dirty}\n${diff}`);
        process.exit(1);
    }
}
