# Sitzungsstand (zur Wiederaufnahme nach Abbruch)

Diese Datei hält fest, wo die Arbeit gerade steht. Sie wird während der Arbeit laufend aktualisiert.
Gesamtstand je Funktion: [FORTSCHRITT.md](FORTSCHRITT.md) · Inventar: [FEATURE_INVENTORY.md](FEATURE_INVENTORY.md) · Etappen: [MIGRATION_MASTERPLAN.md](MIGRATION_MASTERPLAN.md) · Tests: [TESTPLAN.md](TESTPLAN.md)

Letzte Aktualisierung: **22.11.2026**

## Arbeitsweise

- Seit 21.11.2026: Alle Etappen werden ohne Zwischenfreigabe abgearbeitet.
- Seit 22.11.2026: Abgeschlossene Etappen dürfen **lokal** auf dem Branch `laravel-migration` committet werden. Vorher wird der Git-Status geprüft. Aufgenommen werden nur geprüfte Projektdateien, keine Secrets, keine `.env`-Dateien und keine Dateien der Testdatenbank. **Kein Push.**
- Die Sicherheitsgrenzen bleiben unverändert (MIGRATION_MASTERPLAN.md, Abschnitt 2): Die Produktionsdatenbank wird nicht berührt. Es gibt keine echten Buchungen, Gäste, Zahlungen oder E-Mails, keine Stripe-Live-Schlüssel, kein DNS und kein Deployment.
- Fachliche Entscheidungen werden nicht erfunden. Sie stehen in FORTSCHRITT.md unter „Offene Entscheidungen des Betreibers“.

## Datenhaltung (verbindlich seit 22.11.2026)

Datenbanken bleiben bei jedem Update erhalten. Regeln, Durchsetzung und Update-Ablauf: [DATENHALTUNG.md](DATENHALTUNG.md).

| Datenbank | Datei | rücksetzbar |
|---|---|---|
| `alter_telegraf_local` (persönlich) | `.env` | **nie** |
| `alter_telegraf_test_mysql` (Tests) | `.env.testing`, `.env.browsertest` | ja, als einzige |

- Testskripte laufen mit `APP_ENV=browsertest`.
- Eigene Probe-Skripte **immer** mit `APP_ENV=browsertest` starten (bzw. `--env=browsertest`).
- Schemaänderungen nur mit `php artisan betrieb:migrieren`.

## Umgebung

- PHP: `C:/Users/mzieg/AppData/Local/Microsoft/WinGet/Packages/PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe/php.exe`, in Bash `~/bin/php84`. Composer: `~/bin/composer.phar`.
- Testdatenbank: Docker-Container `alter-telegraf-test-mysql`, `127.0.0.1:3307`, Datenbank `alter_telegraf_test_mysql`.
  - Vorher Docker Desktop starten.
  - Dann `powershell -File scripts/testdb-up.ps1`.
- Tests:
  - `php artisan test` (PHPUnit)
  - `powershell -File tests/Browser/run.ps1` (alle Browservergleiche)
  - `powershell -File tests/Migration/run-e2e.ps1` (Datenübernahme mit PostgreSQL-17-Wegwerfcontainer)
  - `powershell -File tests/Migration/backup-restore.ps1` (Sicherung und Wiederherstellung)
  - Einzelner Browserbereich: `ONLY=<Bereich>` setzen, `php artisan serve --port=8123` starten, dann `node tests/Browser/admin-hotel.mjs`. `DEBUG_HARNESS=1` gibt ein Ablaufprotokoll aus.
- **Nie** zwei dieser Läufe gleichzeitig starten. Alle setzen dieselbe Testdatenbank zurück. `run.ps1` bricht seit 22.11. selbst ab, wenn Port 8123 belegt ist. Wird ein Hintergrundlauf abgebrochen, auch die aufrufende Schleife beenden.
- Laravel Boost: Die `CLAUDE.md`/`AGENTS.md` im App-Ordner sind automatisch erzeugte Bootstrap-Dateien. Sie werden nicht eingecheckt, Boost wird nicht installiert.

## Stand

| Etappe | Inhalt | Status |
|---|---|---|
| 1–2 | Grundstruktur, Buchungskern | abgenommen, committet (`3ac8400`) |
| 3 | Öffentliche Website, Reservierung, Buchungsstrecke | GETESTET (`7e9105c`). Abnahme durch den Betreiber nach dem Regressionstest. |
| 4 | Verwaltung Restaurant und Hotel (alle 13 Bereiche, enthält die frühere Etappe 6) | GETESTET (`7e9105c`) |
| 5 | Kartengarantie, Stripe (Testmodus) | GETESTET mit Testanbieter. Echtes Testkonto BLOCKIERT (Schlüssel fehlen). |
| 7 | Vertriebskanal | GETESTET mit Mock-Kanal. Echter Kanal BLOCKIERT (A hat keinen). |
| 8 | E-Mail | GETESTET |
| 9 | Sicherheit, dazu L1 und Weiterleitungen | GETESTET (`aa76007`) |
| 10 | Datenübernahme | **vorbereitet und GETESTET** mit künstlichen Daten (`cd90c87`). **Nicht ausgeführt.** |
| 11 | Hosting und Deployment | **vorbereitet und GETESTET** (`b7b2bad`). **Nicht deployt.** |

## Letzter vollständiger Testlauf (22.11.2026, nach Etappe 11)

- PHPUnit: **305 Tests, 37.897 Zusicherungen, alle bestanden.**
- Browser (`tests/Browser/run.ps1`): **alle bestanden.**
  - Widget: alles gleich.
  - Buchungsstrecke: 72/72.
  - Verwaltung Restaurant: 38/38.
  - Verwaltung Hotel: 146/146.
  - Responsive: 15/15.
  - Responsive gegen A: Laravel läuft bei keiner Breite über.
- `run-e2e.ps1` (Datenübernahme gegen PostgreSQL 17 mit A's Schema): bestanden.
- `backup-restore.ps1`: bestanden.

## Erledigt am 22.11.2026

1. **Etappe 4 abgeschlossen** (`7e9105c`, zusammen mit Etappe 3):
   - Gäste, Kalender, Kanäle, Übersicht `/admin/hotel` (Server-Seite, Vergleich über `buildServerPage`).
   - PHPUnit für alle Hotel-Stammdaten.
   - Harness robuster: `goto`-Zeitlimit, Keep-Alive-Verbindungen des Proxys, Abbrüche zählen als Fehlschlag.
2. **Etappe 9, L1, Weiterleitungen** (`aa76007`):
   - `SecurityHeaders`, HSTS, Secure-Cookie in Produktion, STARTTLS-Pflicht.
   - `storage/{path}` abgeschaltet.
   - `RouteProtectionTest` über alle Routen.
   - L1: 0 px Überlaufen.
   - 308-Weiterleitungen aus `next.config.ts`.
3. **Etappe 10** (`cd90c87`):
   - Exporter (READ ONLY, Mikrosekunden), `datenuebernahme:import`/`abgleich`.
   - `DataImportTest` mit Gegenproben.
   - `run-e2e.ps1` mit echtem PostgreSQL 17 und A's Schema.
   - Ablauf für den Betreiber: `docs/DATENUEBERNAHME.md`.
4. **Etappe 11**:
   - `config/trustedproxy.php` (`TRUSTED_PROXIES`), mit echtem HTTP-Server geprüft.
   - `php artisan betrieb:pruefen`, ohne Geheimnisse in der Ausgabe.
   - `.env.production.example`.
   - `scripts/build-release.ps1`: Paket aus einem Commit.
   - `backup-restore.ps1`.
   - H1: Hinweis „.env“ auf der Kanalseite.
   - `docs/HOSTING.md` mit Go-live-Checkliste.
   - `.env.example` bereinigt: `GOOGLE_MAPS_API_KEY` entfällt, weil A ihn nicht nutzt.
   - README und TESTPLAN aktualisiert.

## Aktueller Arbeitsschritt

**Verbindliche Datenhaltung umgesetzt (22.11.2026, abends):**
- `DatabaseGuard` neu.
- `betrieb:migrieren`, `betrieb:sichern`, `betrieb:sicherung-pruefen`.
- Exporter mit Vollständigkeitsprüfung.
- Skripte und Composer-Hooks umgestellt.
- `alter_telegraf_local` angelegt (Schema, keine Konten).
- Doku: DATENHALTUNG.md, HOSTING.md, INSTALLATION.md, DATENUEBERNAHME.md, STAGING.md (S1, S5 erledigt).

Danach voller Regressionslauf, Fingerabdruck der persönlichen Datenbank vorher und nachher, Commit.

### Davor: Abnahme- und Go-live-Vorbereitung

**Abnahme- und Go-live-Vorbereitung (Auftrag 22.11.2026, nachmittags).** Keine produktiven Aktionen.

Erledigt:
- Technischer Abnahmebericht: [ABNAHMEBERICHT.md](ABNAHMEBERICHT.md).
- Ausarbeitungen zur Entscheidung: `docs/entscheidungen/D8_COOKIES.md`, `R1_FEIERTAGE.md`, `VERTRIEBSKANAL.md` sowie `docs/STAGING.md`.
- `DATENUEBERNAHME.md` um die Voraussetzungen V1–V9 ergänzt, `HOSTING.md` um die Prüfung auf Managed-PHP-Eignung (Abschnitt 7a).
- Befund F1 behoben: `datenuebernahme:import` in den Sperrbefehlen von `DatabaseGuard`.
- Testwerkzeug F6–F8 behoben:
  - Zeitrennen im Harness.
  - `run.ps1` ließ `php -S` auf Port 8123 liegen. Jetzt sperrt es parallele Läufe.
  - CDP-Zeitlimits.
  - Abnahmelauf: PHPUnit 305/305, Browser dreimal in Folge grün, E2E und Sicherung bestanden.
- Reproduzierbarkeit des Pakets geprüft: zwei Builds, 8.139 Dateien, 0 Abweichungen.

Nicht geändert (Vorgabe): Rechtstext (D8), Reservierungsregel (R1), Kanal, Staging-Lücken S1–S5.

Nächster Schritt: siehe ABNAHMEBERICHT.md, Abschnitt 3. Er braucht E3/E4 und Z1/Z2 vom Betreiber.

### Vorheriger Stand

Etappe 11 ist committet (`b7b2bad`).

Probelauf `scripts/build-release.ps1` gegen `b7b2bad`:
- Paket 15,1 MB, SHA-256 stimmt.
- Enthalten: `artisan`, `public/build`, `vendor`, `.env.production.example`, `docs/HOSTING.md`.
- **Nicht** enthalten: `.env`, `.env.example`, `tests/`, `docker/`, `vendor/phpunit`, `node_modules`, Exportwerkzeug, Protokolle.
- Startprobe aus dem Paket:
  - Ohne `.env` mit `APP_ENV=production` verweigert `DatabaseGuard` den Start (gewollt).
  - Mit `APP_ENV=local` starten alle Befehle.
- Das Paket wurde nicht veröffentlicht.

Damit ist alles technisch Mögliche ohne Zugangsdaten und Freigaben erledigt (siehe nächster Abschnitt).

## Was danach noch offen ist (alles braucht Zugangsdaten oder Entscheidungen des Betreibers)

| Punkt | Was fehlt |
|---|---|
| Stripe gegen das echte **Test**konto | `sk_test_`, `pk_test_` und `whsec_` vom Betreiber |
| Echter Vertriebskanal | Wahl und Vertrag eines Anbieters (A hat keinen) |
| D8 Datenschutztext (Sitzungscookie ab dem ersten Absenden) | Entscheidung bzw. Rechtstext des Betreibers |
| R1 Reservierung an Feiertagen am Montag | Geschäftsregel des Betreibers |
| Datenübernahme echter Daten | Freigabe: welche Kopie, wer exportiert, Zeitpunkt (DATENUEBERNAHME.md) |
| Hosting, Deployment, DNS, Go-live | Hosterwahl und Freigaben (HOSTING.md, Abschnitt 8) |
| Abnahme Etappen 3–11 | Betreiber |
| Push | ausdrücklicher Auftrag |

Technisch ist darüber hinaus nichts offen, was ohne diese Punkte umsetzbar wäre.

## Hinweise für die Fortsetzung

- Stornovorschau in der Buchungsliste: Wie in A wird der Gesamtbetrag als „erste Nacht“ genommen. Das ist Entscheidung 2 vom 22.11. Dokumentiert als E1 in FORTSCHRITT.md. Nicht ändern.
- Admin-APIs geben in 500er-Antworten kein `error.message` aus (D14).
- Schreibzugriffe per `->toBase()->update()`. `updated_at` wird nur gesetzt, wo A es tut.
- Genehmigte Gestaltungsabweichungen stehen in `tests/Feature/Web/PageParity.php` (`APPROVED_CLASS_CHANGES`) und in `admin-harness.mjs` (H1). Alles andere muss mit A übereinstimmen.
