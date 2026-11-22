# Alter Telegraf – Laravel/MySQL

Neue Fassung der Website und des Hotel-PMS von Alter Telegraf auf Laravel 13, PHP 8.4 und MySQL 8. Sie ist für Managed PHP Hosting gebaut, ohne VPS und ohne Node.js-Server.

> **Stand 22.11.2026:**
> - Etappen 1–2 abgenommen.
> - Etappen 3–9 getestet (Website, Buchung, Verwaltung, Zahlung mit Testanbieter, Kanal mit Mock, E-Mail, Sicherheit).
> - Etappen 10–11 vorbereitet und getestet, aber **nicht** ausgeführt: keine echten Daten übernommen, kein Deployment.
>
> Siehe [docs/FORTSCHRITT.md](docs/FORTSCHRITT.md) und [docs/SESSION_STATE.md](docs/SESSION_STATE.md).
> Die bestehende Next.js-Anwendung im übergeordneten Verzeichnis bleibt unverändert und ist die fachliche Referenz (Commit `acb5aae`).

## Schnellstart (Windows)

Voraussetzungen: PHP ≥ 8.3, Composer, Docker Desktop. Node.js ist nur für den Asset-Build nötig. Einzelheiten stehen in [docs/INSTALLATION.md](docs/INSTALLATION.md).

```powershell
cd migration\laravel-app
powershell -ExecutionPolicy Bypass -File scripts\setup-dev.ps1
php artisan admin:create --email=ihre@adresse.at    # einmalig, Passwort wird verdeckt abgefragt
php artisan serve                                     # http://localhost:8000/login
```

Das Skript ist mehrfach ausführbar und überschreibt weder `.env` noch Schlüssel, Daten oder Konten.

## Wichtigste Regeln

- **Datenbanken bleiben erhalten** ([docs/DATENHALTUNG.md](docs/DATENHALTUNG.md)).
  - Lokal arbeiten Sie in `alter_telegraf_local` (dauerhaft). Tests verwenden ausschließlich `alter_telegraf_test_mysql`, die einzige rücksetzbare Datenbank.
  - `migrate:fresh`, `db:wipe` usw. sind auf jeder anderen Datenbank gesperrt. Schemaänderungen laufen nur über `php artisan betrieb:migrieren`.
- **Keine Secrets im Repository.** `.env`, `.env.testing` und `docker/testdb/.env` sind gitignored. `.env.example` enthält nur Platzhalter.
- **Keine Konten in Seedern.** Admin-Konten entstehen nur über `php artisan admin:create`. Ein vorhandenes Konto wird ohne `--reset-password` nie verändert.
- **Kein echter Versand, keine echten Zahlungen** in der Entwicklung: `MAIL_MAILER=log`, Stripe nur mit Testschlüsseln.

## Häufige Befehle

| Befehl | Zweck |
|---|---|
| `php artisan test` | Alle Tests gegen `alter_telegraf_test_mysql`. Leert **nur** die Testdatenbank. |
| `php artisan betrieb:migrieren` | Schema aktualisieren: nur additive Migrationen, vorher geprüfte Sicherung |
| `php artisan betrieb:sichern` / `betrieb:sicherung-pruefen` | Sicherung anlegen bzw. durch Wiederherstellung prüfen |
| `php artisan db:seed` | Grunddaten (ohne Konten) |
| `php artisan admin:create --email=…` | Konto anlegen |
| `php artisan admin:create --email=… --reset-password` | Passwort neu setzen |
| `php artisan admin:create --email=alt@… --rename-to=neu@…` | Konto umbenennen |
| `npm run build` | CSS/JS nach `public/build` bauen |
| `powershell -File scripts\testdb-up.ps1` | Testdatenbank starten |
| `powershell -File tests\Browser\run.ps1` | Alle Browservergleiche mit A (setzt die Testdatenbank zurück) |
| `php artisan betrieb:pruefen` | Betriebsbereitschaft prüfen (nur lesend) |
| `php artisan datenuebernahme:import <datei>` | Datenübernahme, Standard: Trockenlauf (siehe docs/DATENUEBERNAHME.md) |
| `powershell -File scripts\build-release.ps1` | Deployment-Paket aus einem Commit bauen, ohne Veröffentlichung |

## Dokumentation

| Datei | Inhalt |
|---|---|
| [docs/FORTSCHRITT.md](docs/FORTSCHRITT.md) | Status jeder Funktion (implementiert vs. getestet) |
| [docs/MIGRATION_MASTERPLAN.md](docs/MIGRATION_MASTERPLAN.md) | Ziel, Entscheidungen, Etappen, Freigaben |
| [docs/FEATURE_INVENTORY.md](docs/FEATURE_INVENTORY.md) | Alle Funktionen der Quelle mit Zielumsetzung |
| [docs/DATABASE_MAPPING.md](docs/DATABASE_MAPPING.md) | Tabellen, Typen, Abweichungen PostgreSQL ↔ MySQL |
| [docs/API_MAPPING.md](docs/API_MAPPING.md) | Alle URLs und Endpunkte, Routing-Konzept |
| [docs/BOOKING_CONCURRENCY.md](docs/BOOKING_CONCURRENCY.md) | Doppelbuchungsschutz: Isolationsstufe, Sperre, Transaktionsgrenzen, Paralleltests |
| [docs/INSTALLATION.md](docs/INSTALLATION.md) | Einrichtung auf einem neuen Windows-PC |
| [docs/TESTPLAN.md](docs/TESTPLAN.md) | Alle Tests und Prüfskripte |
| [docs/DATENUEBERNAHME.md](docs/DATENUEBERNAHME.md) | Datenübernahme PostgreSQL → MySQL (Ablauf, Freigaben, Nachweis) |
| [docs/HOSTING.md](docs/HOSTING.md) | Anforderungen, Deployment, Cron, Sicherung, Go-live-Checkliste |
| [docs/SESSION_STATE.md](docs/SESSION_STATE.md) | Aktueller Arbeitsstand und nächste Schritte |
