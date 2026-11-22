// Browsertest: Hotelverwaltung von Laravel gegen die ORIGINALE (A @ acb5aae),
// jeweils im Rahmen HotelAdminShell (app/admin/hotel/layout.tsx).
// Ablauf siehe admin-harness.mjs.
import { fixture, harness, testFiles } from './admin-harness.mjs';
import { buildServerPage } from './a-server.mjs';

const files = testFiles();
const SHELL = 'components/hotel-admin/HotelAdminShell.tsx';
const p = (file, path) => ({ file, shell: SHELL, path });

const t = await harness({
    'hotel-einstellungen': p('app/admin/hotel/einstellungen/page.tsx', '/admin/hotel/einstellungen'),
    'hotel-zimmerarten': p('app/admin/hotel/zimmerarten/page.tsx', '/admin/hotel/zimmerarten'),
    'hotel-zimmer': p('app/admin/hotel/zimmer/page.tsx', '/admin/hotel/zimmer'),
    'hotel-ausstattung': p('app/admin/hotel/ausstattung/page.tsx', '/admin/hotel/ausstattung'),
    'hotel-bilder': p('app/admin/hotel/zimmerarten/bilder/page.tsx', '/admin/hotel/zimmerarten/bilder'),
    'hotel-preise': p('app/admin/hotel/preise/page.tsx', '/admin/hotel/preise'),
    'hotel-preiskalender': p('app/admin/hotel/preiskalender/page.tsx', '/admin/hotel/preiskalender'),
    'hotel-storno': p('app/admin/hotel/stornobedingungen/page.tsx', '/admin/hotel/stornobedingungen'),
    'hotel-promotions': p('app/admin/hotel/promotions/page.tsx', '/admin/hotel/promotions'),
    'hotel-buchungen': p('app/admin/hotel/buchungen/page.tsx', '/admin/hotel/buchungen'),
    'hotel-gaeste': p('app/admin/hotel/gaeste/page.tsx', '/admin/hotel/gaeste'),
    'hotel-kalender': p('app/admin/hotel/kalender/page.tsx', '/admin/hotel/kalender'),
    'hotel-kanaele': p('app/admin/hotel/kanaele/page.tsx', '/admin/hotel/kanaele'),
});

const ONLY = process.env.ONLY ? process.env.ONLY.split(',') : null;
const want = (name) => !ONLY || ONLY.includes(name);

try {
    if (want('Stammdaten')) await t.compare('Stammdaten', 'hotel-einstellungen', '/admin/hotel/einstellungen', [
        ['ungültige E-Mail', `h.fill('E-Mail', 'kein-at'); h.btn('Änderungen speichern')`],
        ['ungültige Zeitzone', `h.fill('E-Mail', 'hotel@test.invalid'); h.fill('Zeitzone', 'Mars/Olymp'); h.btn('Änderungen speichern')`],
        ['Land klein, speichern', `h.fill('Zeitzone', 'Europe/Vienna'); h.fill('Land', 'at'); h.fill('Name', 'Hotel Test & Co'); h.fill('Check-in ab', '15:30'); h.btn('Änderungen speichern')`],
        ['Pflichtfeld leer', `h.fill('Ort', '  '); h.btn('Änderungen speichern')`],
    ]);

    if (want('Zimmerarten')) await t.compare('Zimmerarten', 'hotel-zimmerarten', '/admin/hotel/zimmerarten', [
        ['neu öffnen', `h.btn('+ Neue Zimmerart')`],
        ['Name schlägt Slug vor', `h.fill('Code', 'tz'); h.fill('Name', 'Turmzimmer Süd')`],
        ['Maximalbelegung zu klein', `h.fill('Standardbelegung', '3'); h.fill('Maximalbelegung', '2'); h.btn('Speichern')`],
        ['speichern', `h.fill('Maximalbelegung', '4'); h.fill('Größe (m²)', '28'); h.btn('Speichern')`],
        ['doppelter Code', `h.btn('+ Neue Zimmerart'); await new Promise((r) => setTimeout(r, 100)); h.fill('Code', 'TZ'); h.fill('Name', 'Andere'); h.btn('Speichern')`],
        ['abbrechen', `h.btn('Abbrechen')`],
        ['bearbeiten', `h.btn('Bearbeiten', 0)`],
        ['Preisart ändern und speichern', `h.fill('Preisart', 'PER_PERSON'); h.btn('Speichern')`],
        ['deaktivieren', `h.btn('Deaktivieren', 0)`],
        ['löschen mit Zimmern (409)', `h.btn('Löschen', 0)`],
    ]);

    if (want('Zimmer')) await t.compare('Zimmer', 'hotel-zimmer', '/admin/hotel/zimmer', [
        ['neu öffnen', `h.M().querySelectorAll('button').length; [...h.M().querySelectorAll('button')].find((b) => b.textContent.trim() === 'Bearbeiten').click(); await new Promise((r) => setTimeout(r, 100)); h.btn('Abbrechen')`],
        ['bearbeiten', `h.btn('Bearbeiten', 1)`],
        ['Etage und Notiz speichern', `h.fill('Etage', '3'); h.fill('Notizen', 'Fenster zum Hof'); h.btn('Speichern')`],
        ['Nummer doppelt', `h.btn('Bearbeiten', 1); await new Promise((r) => setTimeout(r, 100)); h.fill('Zimmernummer', h.M().querySelector('tbody td').textContent.trim()); h.btn('Speichern')`],
        ['Status per Liste', `h.btn('Abbrechen'); await new Promise((r) => setTimeout(r, 100)); h.set(h.M().querySelectorAll('tbody select')[0], 'DIRTY')`],
        ['deaktivieren', `h.btn('Deaktivieren', 2)`],
    ]);

    if (want('Ausstattung')) await t.compare('Ausstattung', 'hotel-ausstattung', '/admin/hotel/ausstattung', [
        ['Standardausstattung anlegen', `h.btn('Standardausstattung anlegen')`],
        ['neue Ausstattung', `h.btn('+ Neue Ausstattung'); await new Promise((r) => setTimeout(r, 100)); h.fill('Code', 'balkon'); h.fill('Name', 'Balkon'); h.btn('Speichern')`],
        ['bearbeiten', `h.btn('Bearbeiten', 0); await new Promise((r) => setTimeout(r, 100)); h.fill('Sortierung', '5'); h.btn('Speichern')`],
        ['Zuordnung ändern', `[...h.M().querySelectorAll('section')[1].querySelectorAll('input[type=checkbox]')].slice(0, 2).forEach((c) => c.click())`],
        ['Zuordnung speichern', `h.btn('Zuordnung speichern')`],
        ['andere Zimmerart', `h.set(h.M().querySelectorAll('section')[1].querySelector('select'), h.M().querySelectorAll('section')[1].querySelectorAll('option')[1].value)`],
        ['zugeordnete löschen (409)', `h.btn('Löschen', 0)`],
    ]);

    if (want('Bilder')) await t.compare('Bilder', 'hotel-bilder', '/admin/hotel/zimmerarten/bilder', [
        ['andere Zimmerart', `[...h.M().querySelectorAll('button')].filter((b) => b.className.includes('rounded-full border px-5'))[1].click()`],
        ['kein Bild (Text)', async (page) => {
            await t.setFile(`document.querySelector('main input[type=file]')`, files.txt);
            await page.eval(`document.querySelector('main input[type=file]').dispatchEvent(new Event('change', { bubbles: true }))`);
        }],
        ['Bild hochladen', async (page) => {
            await t.setFile(`document.querySelector('main input[type=file]')`, files.png);
            await page.eval(`document.querySelector('main input[type=file]').dispatchEvent(new Event('change', { bubbles: true }))`);
        }],
        ['zweites Bild', async (page) => {
            await t.setFile(`document.querySelector('main input[type=file]')`, files.png);
            await page.eval(`document.querySelector('main input[type=file]').dispatchEvent(new Event('change', { bubbles: true }))`);
        }],
        ['als Hauptbild', `h.btn('Als Hauptbild', 0)`],
        ['nach vorn', `h.btn('← Nach vorn', 1)`],
        ['löschen', `h.btn('Löschen', 0)`],
    ]);
    if (want('Preise')) await t.compare('Preise', 'hotel-preise', '/admin/hotel/preise', [
        ['ungültiger Betrag', `h.set(h.M().querySelectorAll('input')[0], '12,345'); h.btn('Speichern')`],
        ['Belegung hinzufügen', `h.set(h.M().querySelectorAll('input')[0], '129,50'); h.btn('+ Belegung hinzufügen', 0)`],
        ['Preis eintragen, Stufe dazu', `const inputs = h.M().querySelectorAll('input'); h.set(inputs[1], '149'); h.btn('+ Stufe hinzufügen')`],
        ['Rabatt über 100', `const i = [...h.M().querySelectorAll('input')]; h.set(i[i.length - 2], '30'); h.set(i[i.length - 1], '120'); h.btn('Speichern')`],
        ['gültig speichern', `const i = [...h.M().querySelectorAll('input')]; h.set(i[i.length - 1], '12,5'); h.btn('Speichern')`],
        ['Belegung entfernen und speichern', `h.btn('Entfernen', 0); await new Promise((r) => setTimeout(r, 100)); h.btn('Speichern')`],
    ]);

    if (want('Preiskalender')) await t.compare('Preiskalender', 'hotel-preiskalender', '/admin/hotel/preiskalender', [
        ['Woche', `h.set(h.field('Ansicht'), '7')`],
        ['Weiter', `h.btn('Weiter →')`],
        ['Tag anklicken (Vorschau)', `[...h.M().querySelectorAll('button[aria-label]')][2].click()`],
        ['Preis ändern, Vorschau', `h.set(h.field('Preis in Euro'), '199,90'); h.btn('Vorschau berechnen')`],
        ['speichern', `[...h.M().querySelectorAll('button')].find((b) => /speichern$/.test(b.textContent.trim()) && /Tag/.test(b.textContent)).click()`],
        ['Prozent, Wochentage Sa/So', `h.set(h.field('Art der Änderung'), 'PERCENT'); await new Promise((r) => setTimeout(r, 150)); h.set(h.field('Prozent'), '15'); h.btn('Sa'); await new Promise((r) => setTimeout(r, 150)); h.btn('So'); await new Promise((r) => setTimeout(r, 150)); h.btn('Vorschau berechnen')`],
        ['Prozent speichern', `[...h.M().querySelectorAll('button')].find((b) => /Tage? speichern$/.test(b.textContent.trim())).click()`],
        ['Grundpreis wiederherstellen', `h.set(h.field('Art der Änderung'), 'RESET'); await new Promise((r) => setTimeout(r, 150)); h.btn('Vorschau berechnen')`],
        ['Ende vor Beginn', `h.set(h.field('Bis'), '2020-01-01'); h.btn('Vorschau berechnen')`],
        ['Zurücksetzen', `h.btn('Zurücksetzen')`],
        ['Belegung wechseln', `h.set(h.field('Belegung'), h.field('Belegung').options[h.field('Belegung').options.length - 1].value)`],
        ['Heute', `h.btn('Heute')`],
    ]);
    const wait = 'await new Promise((r) => setTimeout(r, 150));';
    if (want('Storno')) await t.compare('Stornobedingungen', 'hotel-storno', '/admin/hotel/stornobedingungen', [
        ['bearbeiten', `h.btn('Bearbeiten', 0)`],
        ['No-Show ungültig', `h.fill('Gebühr bei Nichtanreise (%)', '150'); ${wait} h.btn('Speichern', 0)`],
        ['speichern', `h.btn('Bearbeiten', 0); ${wait} h.fill('Name', 'Standard flexibel'); h.fill('Gebühr bei Nichtanreise (%)', '80,5'); ${wait} h.btn('Speichern', 0)`],
        ['Frist doppelt', `h.btn('+ Frist', 0)`],
        ['Frist fester Betrag', `h.fill('Ab weniger als … Tagen', '14', 0); h.fill('Grundlage', 'FIXED_AMOUNT', 0); ${wait} h.fill('Betrag (€)', '25,5', 0); ${wait} h.btn('+ Frist', 0)`],
        ['Frist löschen', `h.btn('Löschen', 0)`],
        ['Zuordnung lösen', `h.set(h.M().querySelectorAll('select')[h.M().querySelectorAll('select').length - 1], '')`],
        ['Kartengarantie an', `[...h.M().querySelectorAll('input[type=checkbox]')].pop().click()`],
        ['Kartengarantie aus', `[...h.M().querySelectorAll('input[type=checkbox]')].pop().click()`],
    ]);
    if (want('Promotions')) await t.compare('Promotions', 'hotel-promotions', '/admin/hotel/promotions', [
        ['Vorschau', `h.btn('Vorschau berechnen')`],
        ['neue Aktion öffnen', `h.btn('Aktion anlegen')`],
        ['Widerspruch Prozent und leer', `h.fill('Code', 'herbst27'); h.fill('Name', 'Herbst & Genuss'); h.fill('Prozentsatz', ''); ${wait} h.btn('Anlegen')`],
        ['Frühbucher ohne Vorlauf', `h.fill('Prozentsatz', '12,5'); h.fill('Art', 'EARLY_BOOKER'); ${wait} h.btn('Anlegen')`],
        ['Frühbucher anlegen', `h.fill('Vorlauf in Tagen', '20'); h.M().querySelectorAll('input[type=checkbox]')[0].click(); ${wait} h.btn('Anlegen')`],
        ['Codeaktion Festbetrag', `h.btn('Aktion anlegen'); ${wait} h.fill('Code', 'gutschein'); h.fill('Name', 'Gutschein'); h.fill('Rabattart', 'AMOUNT'); ${wait} h.fill('Betrag in Euro', '40'); [...h.M().querySelectorAll('input[type=checkbox]')].pop().click(); ${wait} h.btn('Anlegen')`],
        ['Vorschau mit Code', `h.fill('Aktionscode', 'gutschein'); h.fill('Buchungstag', h.field('Anreise').value.slice(0, 8) + '01'); ${wait} h.btn('Vorschau berechnen')`],
        ['bearbeiten', `h.btn('Bearbeiten', 0)`],
        ['speichern', `h.fill('Name', 'Gutschein 40'); ${wait} h.btn('Speichern')`],
        ['deaktivieren', `h.btn('Deaktivieren', 0)`],
        ['löschen', `h.btn('Löschen', 0)`],
    ]);
    if (want('Buchungen')) await t.compare('Buchungen', 'hotel-buchungen', '/admin/hotel/buchungen', [
        ['Buchung öffnen', `h.btn('Öffnen', 0)`],
        ['Zimmer zuweisen', `const s = document.querySelector('[role=dialog] select'); h.set(s, s.options[1].value)`],
        ['Zuweisung entfernen', `h.set(document.querySelector('[role=dialog] select'), '')`],
        ['Bestätigung erneut senden', `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Bestätigung erneut senden').click()`],
        ['Escape schließt', `document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))`],
        ['Kartenbuchung öffnen', `h.btn('Öffnen', 3)`],
        ['Stornogebühr ohne Anbieter', `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.includes('Stornogebühr einziehen')).click()`],
        ['Nichtanreise', `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Nichtanreise vermerken').click()`],
        ['Kartengarantie freigeben', `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Kartengarantie freigeben').click()`],
        ['schließen', `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Schließen').click()`],
        ['Portalbuchung stornieren', `h.btn('Öffnen', 1); await new Promise((r) => setTimeout(r, 200)); [...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Stornieren').click()`],
        ['schließen 2', `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Schließen').click()`],
        ['Erfassen öffnen', `h.btn('Buchung erfassen')`],
        ['Erfassen ohne Angaben', `h.btn('Buchung anlegen')`],
        ['Erfassen gültig', `h.fill('Zimmerart', h.field('Zimmerart').options[1].value); h.fill('Anreise', '2027-02-10'); h.fill('Abreise', '2027-02-12'); h.fill('Erwachsene', '1'); h.fill('Vorname', 'Erna'); h.fill('Nachname', 'Erfasst'); h.fill('Externe Referenz', 'X-1'); await new Promise((r) => setTimeout(r, 150)); h.btn('Buchung anlegen')`],
    ], [['demo-bookings']]);
    const dlg = (text) => `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === '${text}').click()`;
    if (want('Gaeste')) await t.compare('Gäste', 'hotel-gaeste', '/admin/hotel/gaeste', [
        ['Suche', `h.fill('Suche', 'portal')`],
        ['Suche leeren, nur mit Buchung', `h.fill('Suche', ''); ${wait} M.querySelectorAll('input[type=checkbox]')[0].click()`],
        ['Sortierung Buchungen', `h.fill('Sortierung', 'bookings')`],
        ['Gast öffnen', `h.btn('Öffnen', 0)`],
        ['bearbeiten', dlg('Bearbeiten')],
        ['ungültige E-Mail', `const i = document.querySelector('[role=dialog] input[type=email]'); h.set(i, 'kaputt'); ${wait} ${dlg('Speichern')}`],
        ['speichern', `const i = document.querySelector('[role=dialog] input[type=email]'); h.set(i, 'neu@test.invalid'); ${wait} ${dlg('Speichern')}`],
        ['schließen', dlg('Schließen')],
        ['anlegen mit Dublette', `h.btn('Gast anlegen'); ${wait} const ins = document.querySelectorAll('[role=dialog] input'); h.set(ins[0], 'Doppel'); h.set(ins[1], 'Gänger'); h.set(ins[2], 'web@test.invalid'); ${wait} ${dlg('Anlegen')}`],
        ['trotz Dublette', dlg('Trotz Dublette anlegen')],
        ['nur Dubletten', `${dlg('Schließen')}; ${wait} M.querySelectorAll('input[type=checkbox]')[1].click()`],
    ], [['demo-bookings']]);
    // Zellen der Zimmerzeilen: Knoepfe mit aria-label in tbody.
    const cell = (re, nth = 0) => `[...h.M().querySelectorAll('tbody button[aria-label]')].filter((b) => ${re}.test(b.getAttribute('aria-label')))[${nth}].click()`;
    if (want('Kalender')) await t.compare('Kalender', 'hotel-kalender', '/admin/hotel/kalender', [
        ['Woche', `h.fill('Zeitraum', '7')`],
        ['Monat', `h.fill('Zeitraum', '31')`],
        ['Anreise anklicken', cell('/· Anreise am /')],
        ['schließen', `h.btn('Schließen')`],
        ['ohne Zimmer anklicken', `[...h.M().querySelectorAll('button')].find((b) => b.textContent.includes('Zimmer offen')).click()`],
        ['schließen 2', `h.btn('Schließen')`],
        ['Sperren öffnen', `[...h.M().querySelectorAll('tbody th button')][2].click()`],
        ['Ende vor Beginn', `h.fill('Bis', h.field('Von').value.slice(0, 8) + '01'); ${wait} h.btn('Sperre eintragen')`],
        ['zu lang', `h.fill('Bis', '2099-01-01'); ${wait} h.btn('Sperre eintragen')`],
        ['Sperre eintragen', `h.fill('Bis', h.field('Von').value); ${wait} const v = h.field('Von').value; const d = new Date(v + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + 3); h.fill('Bis', d.toISOString().slice(0, 10)); h.fill('Grund', 'RENOVATION'); h.fill('Notiz', 'Bad neu'); ${wait} h.btn('Sperre eintragen')`],
        ['doppelte Sperre', `[...h.M().querySelectorAll('tbody th button')][2].click(); ${wait} h.btn('Sperre eintragen')`],
        ['Sperre auf belegtes Zimmer', `h.btn('Abbrechen'); ${wait} const zeile = [...h.M().querySelectorAll('tbody tr')].find((tr) => tr.querySelector('button[aria-label*="Anreise am"]')); zeile.querySelector('th button').click(); ${wait} const a = zeile.querySelector('button[aria-label*="Anreise am"]').getAttribute('aria-label').match(/(\\d{2})\\.(\\d{2})\\.(\\d{4}) bis/); h.fill('Von', a[3] + '-' + a[2] + '-' + a[1]); ${wait} h.btn('Sperre eintragen')`],
        ['Sperre aufheben', `h.btn('Abbrechen'); ${wait} ${cell('/^Gesperrt/')}`],
        ['Kategorien', `h.fill('Ansicht', 'KATEGORIE')`],
        ['Kategorie filtern', `h.fill('Kategorie', h.field('Kategorie').options[1].value)`],
        ['Zimmer, gefiltert', `h.fill('Ansicht', 'ZIMMER')`],
        ['Filter zurück, Suche Buchung', `h.fill('Kategorie', ''); ${wait} h.fill('Suche', '000103')`],
        ['Suche ohne Treffer', `h.fill('Suche', 'zzz')`],
        ['Status Zu reinigen', `h.fill('Suche', ''); ${wait} h.fill('Zimmerstatus', 'DIRTY')`],
        ['Status alle, Weiter', `h.fill('Zimmerstatus', ''); ${wait} h.btn('Weiter →')`],
        ['Zurück', `h.btn('← Zurück')`],
        ['Tag, Heute', `h.fill('Zeitraum', '1'); ${wait} h.btn('Heute')`],
    ], [['demo-bookings'], ['demo-assign']]);
    if (want('Kanaele')) await t.compare('Kanäle', 'hotel-kanaele', '/admin/hotel/kanaele', [
        ['Zuordnung anlegen öffnen', `h.btn('Zuordnung anlegen')`],
        ['ohne Angaben speichern', `h.btn('Speichern')`],
        ['anlegen', `h.btn('Zuordnung anlegen'); ${wait} h.fill('Anbieter', 'Mock'); h.fill('Eigene Zimmerart', h.field('Eigene Zimmerart').options[1].value); h.fill('Eigener Rate Plan', h.field('Eigener Rate Plan').options[1].value); h.fill('Externe Unterkunft-ID', 'PROP-1'); h.fill('Externe Zimmerart-ID', 'EXT-EZ'); h.fill('Externe Tarifplan-ID', 'RATE-1'); h.fill('Status', 'CONFIRMED'); h.fill('Notiz', 'geprüft'); ${wait} h.btn('Speichern')`],
        ['bearbeiten', `h.btn('Bearbeiten', 0)`],
        ['abbrechen', `h.btn('Abbrechen')`],
        ['bestehende überschreiben', `h.btn('Bearbeiten', 0); ${wait} h.fill('Status', 'DISABLED'); h.fill('Notiz', ''); ${wait} h.btn('Speichern')`],
        ['entfernen', `h.btn('Entfernen', 1)`],
        ['erneut versuchen', `h.btn('Erneut versuchen', 0)`],
        ['Aufgabe abhaken', `h.btn('Im Portal erledigt', 0)`],
    ], [['demo-bookings'], ['demo-channel']]);
    if (want('Kanaele')) await t.compare('Kanäle leer', 'hotel-kanaele', '/admin/hotel/kanaele', []);

    // Uebersicht: Server-Seite von A, mit denselben Zeilen der Testdatenbank
    // vorgerendert (buildServerPage), dann wie jede Seite verglichen.
    const overview = async (label, extra) => {
        fixture('reset');
        fixture('admin');
        for (const args of extra) fixture(...args);
        await buildServerPage('hotel-uebersicht', { file: 'app/admin/hotel/page.tsx', shell: SHELL, path: '/admin/hotel' }, JSON.parse(fixture('overview-db')));
        await t.compare(label, 'hotel-uebersicht', '/admin/hotel', [], extra);
    };
    if (want('Uebersicht')) {
        await overview('Übersicht', []);
        await overview('Übersicht mit Buchungen und Zimmerstatus', [['demo-bookings'], ['room-status']]);
    }
} catch (error) {
    // Ein Abbruch ausserhalb von compare() ist ein Fehlschlag - nie still.
    t.check(false, 'Abbruch', `    ${String(error?.stack ?? error).split('\n').slice(0, 6).join('\n    ')}`);
} finally {
    await t.finish('Verwaltung Hotel');
}
