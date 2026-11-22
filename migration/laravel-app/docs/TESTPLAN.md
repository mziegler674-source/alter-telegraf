# Testplan – Laravel-Migration Alter Telegraf

Alle Tests laufen ausschließlich gegen die Testdatenbank `alter_telegraf_test_mysql` (127.0.0.1:3307). Jeder PHPUnit-Test prüft in `tests/TestCase.php` mit `SELECT DATABASE()`, dass er wirklich dort verbunden ist. Der `DatabaseGuard` bricht vorher ab, wenn die Verbindung nicht stimmt. Es werden keine E-Mails versendet (PHPUnit: Mailer `array`, Browsertests: `log`), keine Zahlungen ausgelöst, und es gibt keine Anfragen an Google oder Stripe (im Browser gesperrt).

## 1. Automatische Tests (PHPUnit)

```
php artisan test
```

| Bereich | Dateien | Was belegt wird |
|---|---|---|
| Parität Logik | `tests/Unit/Parity/*` | Preis, Kurtaxe, Rabatte, Storno, No-Show, Gastprüfung u. a. gegen **A's Originalfunktionen** (Node lädt A's TypeScript). Fixtures: `tests/Fixtures/parity` |
| Prozentrechnung D1 | `PercentDeviationTest` | exakt; ganzzahlige Sätze 0 Abweichungen (5,3 Mio. Vergleiche) |
| Buchung | `tests/Feature/Hotel/*` | Ablauf, Fehler, Wiederholung, Storno/No-Show, Kartengarantie, Kartenstart |
| Parallelität | `ConcurrentBookingTest` + `tests/Concurrency/book-worker.php` | echte Prozesse, letztes Zimmer nur einmal (Gegenprobe ohne Sperre: 8 von 8) |
| Seiten | `tests/Feature/Web/PageParityTest.php` | 14 Seiten gegen A: Text, Klassen, Verweise, Metadaten |
| Öffentlich ohne Cookie | `PublicPagesTest` | kein Cookie, kein CSRF-Token im HTML |
| SEO/Dateien | `SeoAndFilesTest` | robots.txt byte-genau, sitemap, PDF- und Bildauslieferung |
| Reservierung | `tests/Feature/Restaurant/ReservationTest.php` | Prüfungen und Meldungen wie A, Grenzen, CSRF Ende-zu-Ende |
| Anmeldung | `tests/Feature/Auth/*` | bcrypt `$2b$`, Rollen, Anmeldegrenzen, CSRF, Sitzung |
| Datenbank | `tests/Feature/Database/*`, `tests/Unit/DatabaseGuardTest.php` | Schema, Beziehungen, Schutz der Verbindung |
| Verwaltung Restaurant | `tests/Feature/Admin/RestaurantAdminApiTest.php` | Reservierungen, Tagesmenü, Vorlagen, Speisekarte, Karten-PDFs |
| Verwaltung Hotel | `tests/Feature/Admin/Hotel*Test.php` | Stammdaten, Buchungen (Erfassung, Zimmer, Storno, No-Show, Belastung), Gäste, Kalender, Kanäle, leere Datenbank |
| Zahlung (Testanbieter) | `tests/Unit/Payment/*`, `tests/Feature/Hotel/CardSetupTest.php` | SetupIntent, Prüfung, Belastung mit Idempotenz, Webhook-Signatur, Live-Schlüssel abgewiesen |
| Kanal (Mock) | `tests/Feature/Hotel/ChannelSyncTest.php` | Aufgaben, Aufträge, Webhook, Scheduler |
| E-Mail | `tests/Feature/Mail/*`, `tests/Unit/Parity/MailParityTest.php` | byte-gleiche Vorlagen, Protokoll, Versandfehler ohne Zugangsdaten |
| Sicherheit | `tests/Feature/Security/*` | Header, HSTS, Secure-Cookie, STARTTLS, Fehler ohne Interna, **Routenschutz aller Endpunkte** |
| Weiterleitungen | `tests/Feature/Web/LegacyRedirectTest.php` | 308 wie `next.config.ts` |
| Datenübernahme | `tests/Feature/Migration/DataImportTest.php` | Rundlauf, Rollback, Fehlererkennung, Befehle |
| Betrieb | `tests/Feature/Operations/OperationsReadinessTest.php` | vertrauenswürdige Proxys, `betrieb:pruefen` ohne Geheimnisse in der Ausgabe, Upload-Grenzen |
| Datenhaltung | `tests/Unit/DatabaseGuardTest.php`, `tests/Feature/Persistence/*` | nur die Testdatenbank rücksetzbar, `betrieb:migrieren` (additiv, Sicherung, Zeilenverlust), Sicherung mit Wiederherstellungsprobe |

Stand 22.11.2026: siehe FORTSCHRITT.md, „Letzter vollständiger Testlauf“.

## 2. Browsertests (Chrome, ohne Zusatzpakete)

```
powershell -File tests/Browser/run.ps1
```

Das Skript setzt die Testdatenbank zurück, baut die Assets, startet `php artisan serve` auf Port 8123 und führt aus:

| Test | Inhalt | Stand |
|---|---|---|
| `reservation-widget.mjs` | A's Original-Widget (React) gegen Laravel, 20 Schritte; Absenden in die Testdatenbank; Cookie erst nach dem Absenden; Google-Karte erst nach Klick | alles gleich |
| `booking-flow.mjs` | A's Original-Buchungsseite über einen Proxy (`a-server.mjs`) gegen denselben Laravel-Server; 3 Durchgänge, 72 Prüfungen (siehe Kopf der Datei) | alles gleich |
| `admin-restaurant.mjs` | Verwaltung Restaurant gegen A's Originalseiten | 38/38 gleich |
| `admin-hotel.mjs` | Verwaltung Hotel (13 Bereiche, Übersicht als vorgerenderte Server-Seite) gegen A | 146/146 gleich |
| `responsive-vs-a.mjs` | Überlaufen je Seite und Breite (320/375/768/1280) im Vergleich mit A | Laravel 0 px überall (L1 behoben) |
| `responsive.mjs` | mobiles Menü, Buchungsstrecke bei 320 px, JS-Fehler, Bildschirmfotos | bestanden |

Bildschirmfotos: `storage/framework/testing/browser/screens/` (nicht in Git).

Robustheit (seit 22.11.2026):
- Jeder Vergleich wartet, bis die Seite initialisiert ist (React bzw. Alpine), und verlangt drei gleiche Snapshots.
- Seitenladen 30 s, CDP-Aufrufe 60 s, danach gilt der Schritt als Fehlschlag.
- `run.ps1` bricht ab, wenn Port 8123 belegt ist, und räumt die `php -S`-Prozesse auf.

## 3. Seitenvergleich neu erzeugen (nur bei Änderungen an A oder am Seeder)

```
php tests/Parity/export-seed-db.php
cd tests/Parity/node
AUTH_SECRET=nur-paritaetstest-kein-geheimnis TZ=Europe/Vienna node --no-warnings render-pages.mjs
```

Das Skript bricht ab, wenn `app/`, `components/` oder `lib/` von A nicht exakt `acb5aae` entsprechen.

## 4. Weitere Prüfskripte (Docker, nur lokal und mit künstlichen Daten)

| Skript | Inhalt |
|---|---|
| `tests/Migration/run-e2e.ps1` | Datenübernahme Ende-zu-Ende: PostgreSQL-17-Wegwerfcontainer mit A's Schema, echter Exporter, Import, feldgenauer Abgleich |
| `tests/Migration/backup-restore.ps1` | Sicherung (`mysqldump`), Testdatenbank verwerfen, Einspielen, feldgenauer Abgleich |

## 5. Bewusst nicht abgedeckt (braucht Zugangsdaten oder Freigaben)

- Echtes Stripe-**Test**konto. Es fehlen die Schlüssel `sk_test_`, `pk_test_` und `whsec_`.
- Echter Vertriebskanal. A hat keinen.
- Echter SMTP-Versand.
- Echte Daten und der Server des Hosters.
