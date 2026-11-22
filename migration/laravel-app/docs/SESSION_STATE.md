# Sitzungsstand (zur Wiederaufnahme nach Abbruch)

Diese Datei hält fest, wo die Arbeit gerade steht. Sie wird während der Arbeit laufend aktualisiert.
Gesamtstand je Funktion: [FORTSCHRITT.md](FORTSCHRITT.md) · Inventar: [FEATURE_INVENTORY.md](FEATURE_INVENTORY.md) · Etappen: [MIGRATION_MASTERPLAN.md](MIGRATION_MASTERPLAN.md)

Letzte Aktualisierung: **22.11.2026**

## Arbeitsweise

- Seit 21.11.2026: Alle Etappen werden ohne Zwischenfreigabe abgearbeitet.
- Seit 22.11.2026: Abgeschlossene Etappen dürfen **lokal** auf dem Branch `laravel-migration` committet werden. Vorher wird der Git-Status geprüft. Aufgenommen werden nur geprüfte Projektdateien, keine Secrets, keine `.env`-Dateien und keine Dateien der Testdatenbank. **Kein Push.**
- Die Sicherheitsgrenzen bleiben unverändert (MIGRATION_MASTERPLAN.md, Abschnitt 2): Die Produktionsdatenbank wird nicht berührt. Es gibt keine echten Buchungen, Gäste, Zahlungen oder E-Mails, keine Stripe-Live-Schlüssel, kein DNS und kein Deployment.
- Fachliche Entscheidungen werden nicht erfunden. Sie stehen in FORTSCHRITT.md unter „Offene Entscheidungen“.

## Umgebung

- PHP: `C:/Users/mzieg/AppData/Local/Microsoft/WinGet/Packages/PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe/php.exe`, in Bash `~/bin/php84`
- Testdatenbank: Docker-Container `alter-telegraf-test-mysql`, `127.0.0.1:3307`, Datenbank `alter_telegraf_test_mysql`.
  - Vorher Docker Desktop starten.
  - Dann `powershell -File scripts/testdb-up.ps1`.
- Tests:
  - `php artisan test` (PHPUnit)
  - `powershell -File tests/Browser/run.ps1` (alle Browservergleiche)
  - Einzeln: `ONLY=<Bereich>` setzen, `php artisan serve --port=8123` starten, dann `node tests/Browser/admin-hotel.mjs`.
- **Nie** PHPUnit und Browsertests gleichzeitig laufen lassen. Beide setzen dieselbe Testdatenbank zurück.
- Laravel Boost: Die `CLAUDE.md`/`AGENTS.md` im App-Ordner sind automatisch erzeugte Bootstrap-Dateien. Sie werden nicht eingecheckt. Boost wird nicht installiert, weil keine neue Abhängigkeit nötig ist.

## Stand

| Etappe | Inhalt | Status |
|---|---|---|
| 1–2 | Grundstruktur, Buchungskern | abgenommen, committet (`3ac8400`) |
| 3 | Öffentliche Website, Reservierung, Buchungsstrecke | GETESTET. Endgültige Abnahme durch den Betreiber nach dem vollständigen Regressionstest. |
| 4 | Verwaltung: Restaurant und Hotel (alle 13 Bereiche) | **GETESTET (22.11.)** |
| 5 | Kartengarantie, Stripe (Testmodus) | GETESTET mit Testanbieter. Probe gegen das echte Stripe-Testkonto BLOCKIERT, weil die Schlüssel fehlen. |
| 6 | Hotel-Verwaltung | in Etappe 4 enthalten (siehe MIGRATION_MASTERPLAN.md) |
| 7 | Vertriebskanal | GETESTET mit Mock-Kanal, Verwaltung `/admin/hotel/kanaele` fertig. Echter Kanal BLOCKIERT (A hat keinen). |
| 8 | E-Mail | GETESTET (byte-gleiche Vorlagen, Protokoll). STARTTLS-Pflicht folgt mit Etappe 9. |
| 9 | Sicherheit | **GETESTET (22.11.)** |
| 10 | Datenübernahme (nur vorbereiten) | **vorbereitet und GETESTET (künstliche Daten), nicht ausgeführt** |
| 11 | Hosting, Deployment (nur vorbereiten) | OFFEN |

## Letzter vollständiger Testlauf (22.11.2026, nach Etappe 9 und L1)

- PHPUnit: **295 Tests, 37.793 Zusicherungen, alle bestanden.**
- Browser (`tests/Browser/run.ps1`): **alle bestanden.**
  - Reservierungs-Widget: alles gleich.
  - Buchungsstrecke: 72/72.
  - Verwaltung Restaurant: 38/38.
  - Verwaltung Hotel: 146/146.
  - Responsive: 15/15.
  - Responsive gegen A: Laravel läuft bei keiner Breite über (L1 behoben).

## Erledigt am 22.11.2026 (Etappe 4 abgeschlossen)

Gäste `/admin/hotel/gaeste`:
- `GuestsController`, `resources/js/admin/guests.js`, `admin/hotel/gaeste.blade.php`
- `tests/Feature/Admin/HotelGuestsApiTest.php` (11 Tests), Browser 13/13

Kalender `/admin/hotel/kalender`:
- `CalendarController`, `resources/js/admin/calendar.js`, `admin/hotel/kalender.blade.php`
- `HotelCalendarApiTest` (8 Tests), Browser 24/24
- Gegenprobe: zwei absichtlich eingebaute Fehler wurden erkannt.
- Fixture `demo-assign` weist zwei Demo-Buchungen ein Zimmer zu.

Kanäle `/admin/hotel/kanaele`:
- Neu: `ChannelsController`, `resources/js/admin/channels.js`, `admin/hotel/kanaele.blade.php`
- `HotelChannelsApiTest` (9 Tests), Browser 12/12
- Fixture `demo-channel`: künstliche Aufträge des Kanals „mock“ in allen Zuständen.

Übersicht `/admin/hotel`:
- `DashboardController::hotel`, `admin/hotel/index.blade.php` (Server-Seite wie A)
- Browser 3/3, Gegenprobe erkannt.
- Neu im Harness: `buildServerPage()` in `tests/Browser/a-server.mjs`. Es rendert A's Server-Komponenten mit Zeilen aus der Testdatenbank vor (Fixtures `overview-db`, `room-status`).

Hotel-Stammdaten:
- `HotelMasterDataApiTest` (7 Tests): einstellungen, zimmerarten, zimmer, ausstattung und zuordnung, zimmerbilder
- `HotelWithoutMasterDataTest` (1 Test): leere Datenbank

Harness robuster:
- `cdp.mjs goto()` bricht nach 30 s ab, statt endlos zu warten.
- Der Proxy schließt Keep-Alive-Verbindungen sofort. Vorher wartete er bis zu 3,5 Minuten.
- Abbrüche außerhalb von `compare()` zählen als Fehlschlag.
- `DEBUG_HARNESS=1` gibt ein Ablaufprotokoll aus.

## Aktueller Arbeitsschritt

Lokaler Commit von Etappe 3 und 4 (mit den vorgezogenen Teilen aus 5, 7 und 8), danach Etappe 9.

### Nächste Schritte (in dieser Reihenfolge)

1. [x] Commit Etappe 3 und 4 lokal: **`7e9105c`** auf `laravel-migration` (296 Dateien, kein Push). Nicht enthalten: `AGENTS.md`, `CLAUDE.md`, `.env*`, `docker/testdb/.env`, `SecurityHeaders.php` (Etappe 9).
2. [x] **L1 behoben** (Entscheidung 22.11.).
   - Navigation `gap-4 lg:gap-7`.
   - Rechtsseiten `break-words hyphens-auto`.
   - Gassenverkauf: Die Überschrift „Wirtshausküche,“ war 2 px zu breit. Gelöst mit `&shy;`, weil `hyphens-auto` im Test-Chrome kein deutsches Wörterbuch hat.
   - `responsive-vs-a.mjs` verlangt jetzt 0 px. `PageParity::APPROVED_CLASS_CHANGES` und die Normalisierung von U+00AD im Textvergleich lassen genau diese Änderungen zu.
3. [x] **Weiterleitungen** aus `next.config.ts`: 308 wie Next.js, Query bleibt (`routes/public.php`, `LegacyRedirectTest`).
4. [x] **Etappe 9**:
   - `SecurityHeaders` global registriert.
   - STARTTLS-Pflicht mit 25 s Zeitlimit.
   - Sitzungscookie in Produktion immer Secure.
   - `storage/{path}` abgeschaltet.
   - `RouteProtectionTest` und `SecurityHardeningTest` (10 Tests).
   - Regression: PHPUnit 295/295, alle Browsertests grün.
5. [x] Commit L1, Weiterleitungen und Etappe 9: **`aa76007`** (lokal, kein Push).
6. [x] **Etappe 10 vorbereitet und getestet, nicht ausgeführt** (siehe `docs/DATENUEBERNAHME.md`):
   - Exporter `scripts/datenuebernahme/export-postgres.mjs`
   - `app/Services/Migration/DataImport.php`, `ImportMismatch.php`
   - Befehle `datenuebernahme:import` (Standard: Trockenlauf) und `datenuebernahme:abgleich`
   - `DataImportTest` (4 Tests). Gegenproben Mikrosekunden und Binärdaten erkannt.
   - `tests/Migration/run-e2e.ps1`: PostgreSQL-17-Wegwerfcontainer mit A's Schema aus `migrations/app`, echter Exporter, Import, Abgleich, alles bestanden.
   - Gefunden und behoben:
     - Ein JS-`Date` hätte die Mikrosekunden abgeschnitten. Zeitpunkte werden jetzt als Text gelesen.
     - Binärtabellen werden zeilenweise eingefügt (`max_allowed_packet`).
     - Textlängen werden vor dem Schreiben geprüft.
   - Commit Etappe 10: siehe unten.
7. [ ] Etappe 11 vorbereiten, **nicht deployen**: TrustProxies, Cron `schedule:run`, Deployment-Paket, Anleitung, Checkliste. Hinweistext „.env.local“ auf der Kanalseite (stammt aus A) für Laravel auf „.env“ umstellen, mit Normalisierung im Browsertest.

## Hinweise für die Fortsetzung

- Die Stornovorschau in der Buchungsliste bleibt wie in A (Gesamtbetrag als „erste Nacht“). Das ist Entscheidung 2 vom 22.11. Dokumentiert in FORTSCHRITT.md (E1). Nicht ändern.
- Admin-APIs geben in 500er-Antworten kein `error.message` aus (D14).
- Schreibzugriffe per `->toBase()->update()`. `updated_at` wird nur gesetzt, wo A es tut.
