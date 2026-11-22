# Datenhaltung – verbindliche Architektur

Festgelegt vom Betreiber am **22.11.2026**. Diese Regeln gelten für jede Weiterentwicklung, jedes Update und jedes Deployment. Sie sind technisch durchgesetzt: Wo eine Regel steht, steht auch, welcher Code sie erzwingt und welcher Test sie belegt.

## Grundsatz

Alter Telegraf funktioniert wie eine klassische Website:
- Eine neue Version wird hochgeladen, **die Datenbank bleibt bestehen**.
- Gäste, Buchungen, Zimmer, Preise und Einstellungen bleiben gespeichert.
- Ein Update löscht oder überschreibt nie automatisch Daten.
- Datenbankänderungen erfolgen ausschließlich über sichere, additive Migrationen.

Eine Architektur, in der die Datenbank bei einem Update neu aufgebaut wird, ist ausgeschlossen.

## 1. Datenbanken

| Datenbank | Zweck | Zurücksetzen | Durchgesetzt durch |
|---|---|---|---|
| `alter_telegraf_test_mysql` (lokal) | automatische Tests: PHPUnit, Browsertests, Proben | **ja, als einzige** | `DatabaseGuard::isResettable` |
| `alter_telegraf_local` (lokal) | Ihre persönliche Arbeitsdatenbank (`.env`) | **nie** | `DatabaseGuard` |
| `<name>_staging` (Hoster) | Staging (`APP_ENV=staging`) | **nie** | `DatabaseGuard` |
| `<name>` (Hoster) | Produktion (`APP_ENV=production`) | **nie** | `DatabaseGuard` |
| `<name>_restore_check` | nur Probe-Wiederherstellung einer Sicherung, danach wieder leer | nur durch die Probe | `DatabaseBackup::verify` |

Zuordnung der Umgebungsdateien (lokal, alle gitignored):

| Datei | Umgebung | Datenbank |
|---|---|---|
| `.env` | `local` | `alter_telegraf_local` (dauerhaft) |
| `.env.testing` | `testing` (PHPUnit) | `alter_telegraf_test_mysql` |
| `.env.browsertest` | `browsertest` (Browsertests, Proben) | `alter_telegraf_test_mysql` |

Die Umgebungen `testing` und `browsertest` dürfen **nur** die Testdatenbank verwenden. Ein Test kann Ihre persönliche Datenbank also nicht erreichen.

## 2. Regeln

| # | Regel | Durchgesetzt durch | Belegt durch |
|---|---|---|---|
| D1 | Automatische Tests verwenden ausschließlich `alter_telegraf_test_mysql`. | `phpunit.xml` (erzwungen), `APP_ENV=browsertest` in allen Testskripten, `DatabaseGuard` (Testumgebungen nur Testdatenbank), `fixture.php` prüft `DATABASE()` | `DatabaseGuardTest`, `TestCase::SELECT DATABASE()` je Test |
| D2 | `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, `schema:dump` laufen **nur** gegen die Testdatenbank. Gegen jede dauerhafte Datenbank werden sie abgewiesen, **ohne Ausnahme und auch mit Freigabe**. | `DatabaseGuard::RESET_COMMANDS` (vor jedem Artisan-Befehl) | `DatabaseGuardTest` (lokal, Staging, Produktion, mit und ohne Freigabe), Probe am echten Befehl |
| D3 | Ein direktes `php artisan migrate` auf einer dauerhaften Datenbank wird abgewiesen. Schemaänderungen nur über `php artisan betrieb:migrieren`. | `DatabaseGuard` (migrate nur über `runSafeMigration`) | `DatabaseGuardTest`, Probe am echten Befehl |
| D4 | Seeder (Testinhalte) laufen nie gegen Staging oder Produktion. Künstliche Inhalte (`ParitySeeder`) nur gegen die Testdatenbank. | `DatabaseGuard::NEVER_IN_DEPLOYMENT`, Sperre im `ParitySeeder` | `DatabaseGuardTest` |
| D5 | Staging und Produktion verlangen für schreibende Wartung (`betrieb:migrieren`, `admin:create`, `datenuebernahme:import`) die Freigabe `DB_PRODUCTION_RELEASE=<Datenbankname>`. | `DatabaseGuard::RELEASE_COMMANDS` | `DatabaseGuardTest` |
| D6 | Verwechslungsschutz: Produktion nie auf Test-, persönlicher oder `_staging`-Datenbank, Staging nur auf `*_staging`, keine Anwendung auf `*_restore_check` | `DatabaseGuard` | `DatabaseGuardTest` |

### Migrationen

| # | Regel | Durchgesetzt durch | Belegt durch |
|---|---|---|---|
| M1 | Migrationen ändern nur additiv: neue Tabellen, Spalten (nullable oder mit Vorgabewert), Indizes und Constraints. | `MigrationSafety`: jede offene Migration wird **vor** der Ausführung im pretend-Modus durchgespielt, das SQL wird klassifiziert. | `SafeMigrationTest` |
| M2 | Nicht additive Befehle (`DROP`, `DELETE`, `UPDATE`, `TRUNCATE`, Spalte ändern, umbenennen oder entfernen, Index entfernen) blockieren die Migration, bis sie mit Begründung in `database/migrations/geprueft-datenerhaltend.php` eingetragen ist. Der Eintrag bestätigt: geprüft, datenerhaltend, gegen Testdatenbank bzw. Kopie ausprobiert. | `SafeMigration::plan` | `SafeMigrationTest` |
| M3 | Nach dem Lauf darf keine Tabelle weniger Zeilen haben als vorher und keine Tabelle fehlen. Sonst endet der Befehl mit Fehler und nennt die Sicherung. | `SafeMigration::run` | `SafeMigrationTest::datenverlust_wird_nach_dem_lauf_erkannt` |
| M4 | Die vorhandenen 7 Migrationen der Anwendung sind rein additiv (nur `CREATE TABLE`, Indizes, Constraints). Die `down()`-Methoden werden nie ausgeführt, weil `migrate:rollback` gesperrt ist (D2). | Prüfung aller Migrationen | `SafeMigrationTest::bestehende_migrationen_der_anwendung_sind_additiv` |

Hinweis für neue Migrationen:
- Spalten werden nicht entfernt oder umbenannt. Stattdessen kommt eine neue Spalte hinzu, die Daten werden umkopiert (geprüft nach M2) und die alte Spalte bleibt ungenutzt stehen.
- Neue Pflichtspalten bekommen einen Vorgabewert.

### Sicherung

| # | Regel | Durchgesetzt durch | Belegt durch |
|---|---|---|---|
| S1 | Vor jedem Datenbankupdate einer nicht leeren Datenbank gibt es eine Sicherung (`betrieb:sichern`). | `SafeMigration::checkBackup` | `SafeMigrationTest::gepruefte_sicherung_ist_pflicht` |
| S2 | Die Sicherung ist **durch Wiederherstellung geprüft** (`betrieb:sicherung-pruefen`). Sie wird in eine eigene Probedatenbank `*_restore_check` eingespielt. Zeilenzahl und SHA-256 jeder Tabelle werden mit dem Manifest verglichen, danach wird die Probedatenbank wieder geleert. | `DatabaseBackup::verify` | `DatabaseBackupTest` (gleich, Datei verfälscht, Inhalt unvollständig) |
| S3 | Die geprüfte Sicherung ist frisch (Standard höchstens 120 Minuten) und gehört genau zum aktuellen Migrationsstand. | `SafeMigration::checkBackup` | `SafeMigrationTest` |
| S4 | Eine Sicherung enthält nie `DROP TABLE`, `DELETE` oder `TRUNCATE`. Versehentlich in eine bestehende Datenbank eingespielt, bricht sie ab, statt Daten zu ersetzen. | `DatabaseBackup::create` | `DatabaseBackupTest` |
| S5 | Sicherungen liegen außerhalb von `public/` (`storage/app/private/sicherungen`, Rechte 600), nie in Git und nie im Release-Paket. Zusätzlich gehört regelmäßig eine verschlüsselte Kopie außerhalb des Servers abgelegt. | Ablageort, `.gitignore`, `build-release.ps1` (nur Commit-Inhalt) | Paketprüfung |

Ausnahme: Eine **leere** Datenbank (Erstinstallation) braucht keine Sicherung, weil nichts verloren gehen kann. Lokal kann `--ohne-sicherung` angegeben werden, nur für `alter_telegraf_local`.

### Deployment

| # | Regel | Durchgesetzt durch |
|---|---|---|
| U1 | Das Release-Paket enthält nur Code aus einem Commit (`git archive`), keine Datenbank, keine `.env`, keine Sicherung. Hochladen ersetzt nur Programmdateien. | `scripts/build-release.ps1` mit Selbstprüfung |
| U2 | Kein Skript, kein Composer-Hook und kein Schritt der Anleitung führt `migrate:fresh`, `db:wipe` oder `DROP` aus. `composer setup` nutzt `betrieb:migrieren`. | geprüft am 22.11.2026 (siehe 4), zusätzlich D2 |
| U3 | `.env` und `storage/` bleiben bei einem Update auf dem Server erhalten. | HOSTING.md, Abschnitt 3 |
| U4 | Die Datenübernahme aus PostgreSQL ist vollständig: Der Exporter bricht ab, wenn die Quelle eine unbekannte oder fehlende Tabelle hat. Der Importer bricht bei unbekannten Spalten ab, schreibt nur in leere Tabellen und gleicht jede Zeile und jedes Feld ab. | `export-postgres.mjs`, `DataImport` | `run-e2e.ps1`, `DataImportTest` |

## 3. Ablauf eines normalen Updates (Staging bzw. Produktion)

```
php artisan down                                   # Wartungsseite
(neues Paket entpacken – .env und storage/ bleiben)
php artisan betrieb:migrieren --nur-pruefen        # gibt es offene Migrationen? sind sie additiv?
php artisan betrieb:sichern                        # nur wenn Migrationen offen sind
php artisan betrieb:sicherung-pruefen              # Wiederherstellungsprobe
DB_PRODUCTION_RELEASE=<db> php artisan betrieb:migrieren
php artisan optimize
php artisan up
```

Ohne offene Migrationen ändert ein Update die Datenbank überhaupt nicht: Es ersetzt nur Programmdateien.

## 4. Prüfung der vorhandenen Skripte (22.11.2026)

| Stelle | Befund | Stand |
|---|---|---|
| `scripts/build-release.ps1` | Fasst keine Datenbank an, Paket nur aus dem Commit | in Ordnung |
| `composer.json` `setup` | führte `migrate --force` aus | **geändert:** `betrieb:migrieren` |
| `composer.json` `post-create-project-cmd` | Laravel-Vorgabe: SQLite-Datei und `migrate --graceful` | **geändert:** nur `key:generate` |
| `scripts/setup-dev.ps1` | `migrate` und `db:seed` gegen die Datenbank aus `.env` | **geändert:** sichern, prüfen, `betrieb:migrieren`. `db:seed` legt nur Fehlendes an. |
| `scripts/testdb-up.ps1` | schrieb die Testdatenbank in `.env` | **geändert:** `.env` → `alter_telegraf_local`. Legt nur mit `CREATE … IF NOT EXISTS` an. |
| `tests/Browser/fixture.php` | `migrate:fresh` | in Ordnung: prüft `DATABASE() = alter_telegraf_test_mysql`, zusätzlich D2 |
| `tests/Browser/run.ps1`, `tests/Migration/*.ps1` | liefen über `.env` | **geändert:** `APP_ENV=browsertest` (nur Testdatenbank) |
| `tests/Migration/backup-restore.ps1` | `DROP DATABASE` | in Ordnung: fester Name der Testdatenbank |
| HOSTING.md (Erstinstallation, Update) | `migrate --force` | **geändert** auf den Ablauf in Abschnitt 3 |
| DatabaseGuard (vorher) | `migrate:fresh`/`db:wipe` in Produktion **mit** Freigabe möglich | **geändert:** nie |
| Exporter (vorher) | feste Tabellenliste, zusätzliche Tabellen wären still übergangen worden | **geändert:** Abbruch |

## 5. Was trotzdem in menschlicher Verantwortung bleibt

- Wer eine Migration in `geprueft-datenerhaltend.php` einträgt, bestätigt mit Namen und Datum, dass sie datenerhaltend ist.
- Werkzeuge außerhalb der Anwendung (phpMyAdmin des Hosters, direkte SQL-Konsole, `docker compose down -v` lokal) unterliegen nicht `DatabaseGuard`.
  - Ihre persönliche Datenbank liegt im Docker-Volume `alter-telegraf-test-mysql-data`.
  - `docker compose down -v` oder das Löschen des Volumes würde sie mitlöschen.
- Sicherungen auf dem Server schützen nicht vor einem Ausfall des Servers. Zusätzlich braucht es die Sicherung des Hosters und eine Kopie außerhalb des Servers.
