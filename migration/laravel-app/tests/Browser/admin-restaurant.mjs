// Browsertest: Restaurantverwaltung von Laravel gegen die ORIGINALE (A @ acb5aae).
//
//   /admin                         app/admin/page.tsx
//   /admin/reservations            app/admin/reservations/page.tsx
//   /admin/tagesmenue              app/admin/tagesmenue/page.tsx
//   /admin/karten                  app/admin/karten/page.tsx
//   /admin/gassenverkauf           app/admin/gassenverkauf/page.tsx (+ CardUpload)
//   /admin/gassenverkauf/gerichte  MenuEditor
//
// Ablauf siehe admin-harness.mjs. Keine E-Mail verlaesst den Rechner
// (MAIL_MAILER=log), keine echten Daten.
import { harness, testFiles } from './admin-harness.mjs';

const files = testFiles();
const t = await harness({
    dashboard: 'app/admin/page.tsx',
    reservations: 'app/admin/reservations/page.tsx',
    tagesmenue: 'app/admin/tagesmenue/page.tsx',
    karten: 'app/admin/karten/page.tsx',
    gassenverkauf: 'app/admin/gassenverkauf/page.tsx',
    gerichte: 'app/admin/gassenverkauf/gerichte/page.tsx',
});

try {
    await t.compare('Dashboard', 'dashboard', '/admin', []);

    await t.compare('Reservierungen', 'reservations', '/admin/reservations', [
        ['Filter Morgen', `h.btn('Morgen')`],
        ['Filter Diese Woche', `h.btn('Diese Woche')`],
        ['Filter Alle', `h.btn('Alle')`],
        ['Status bestätigen (Mail)', `h.set(M.querySelectorAll('select')[1], 'CONFIRMED')`],
        ['Status ablehnen', `h.set(M.querySelectorAll('select')[2], 'REJECTED')`],
        ['Bestätigung erneut senden', `h.btn('Bestätigung erneut senden', 0)`],
        ['Reservierung löschen', `h.btn('Reservierung löschen', 3)`],
        ['Aktualisieren', `h.btn('Aktualisieren')`],
        ['Filter Heute', `h.btn('Heute')`],
    ]);

    await t.compare('Tagesmenü', 'tagesmenue', '/admin/tagesmenue', [
        ['ohne Gericht speichern', `h.btn('Menü speichern')`],
        ['Vorlage übernehmen', `h.btn('Übernehmen', 1)`],
        ['Wochentag Freitag, unsichtbar', `h.set(M.querySelector('select'), 'Freitag'); M.querySelector('input[type=checkbox]').click()`],
        ['speichern (Vorlage wiederverwendet)', `h.btn('Menü speichern')`],
        ['neues Gericht eingeben', `h.input('input[type=text]', 0, 'Schweinsbraten'); h.input('textarea', 0, 'mit Knödel <b>&</b> Kraut'); h.input('input[type=number]', 0, '13.9')`],
        ['speichern (neue Vorlage)', `h.btn('Menü speichern')`],
        ['Vorlage löschen', `h.btn('Löschen', 0)`],
    ]);

    await t.compare('Karten', 'karten', '/admin/karten', [
        ['Hochladen ohne Datei', `h.btn('Hochladen', 0)`],
        ['PDF hochladen', async (page) => {
            await t.setFile(`document.querySelectorAll('main input[type=file]')[6]`, files.pdf);
            await page.eval(`window.__h.btn('Hochladen', 6)`);
        }],
        ['PDF entfernen', `h.btn('Entfernen', 0)`],
    ]);

    await t.compare('Gassenverkauf', 'gassenverkauf', '/admin/gassenverkauf', [
        ['ohne Datei', `h.btn('PDF hochladen')`],
        ['PDF hochladen', async (page) => {
            await t.setFile(`document.querySelector('main input[type=file]')`, files.pdf);
            await page.eval(`window.__h.btn('PDF hochladen')`);
        }],
        ['PDF ersetzen', async (page) => {
            await t.setFile(`document.querySelector('main input[type=file]')`, files.pdf);
            await page.eval(`window.__h.btn('PDF ersetzen')`);
        }],
        ['PDF entfernen', `h.btn('PDF entfernen')`],
    ]);

    await t.compare('Einzelne Gerichte', 'gerichte', '/admin/gassenverkauf/gerichte', [
        ['Formular öffnen', `h.btn('+ Gericht hinzufügen')`],
        ['ungültiger Preis', `h.input('input', 0, 'Halbes Hendl'); h.input('input', 2, '12,345'); h.btn('Speichern')`],
        ['gültig speichern', `h.input('input', 1, 'knusprig'); h.input('input', 2, '9,8'); h.btn('Speichern')`],
        ['zweites Gericht', `h.btn('+ Gericht hinzufügen'); await new Promise((r) => setTimeout(r, 100)); h.input('input', 0, 'Pommes'); h.input('input', 2, '4'); h.btn('Speichern')`],
        ['ausblenden', `h.btn('Ausblenden', 1)`],
        ['bearbeiten öffnen', `h.btn('Bearbeiten', 0)`],
        ['abbrechen', `h.btn('Abbrechen')`],
        ['löschen', `h.btn('Löschen', 0)`],
    ]);
} finally {
    await t.finish('Verwaltung Restaurant');
}
