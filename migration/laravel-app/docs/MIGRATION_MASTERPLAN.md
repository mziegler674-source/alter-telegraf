# Migrations-Masterplan Alter Telegraf: Next.js/PostgreSQL → Laravel/MySQL

Stand: 22.11.2026 · Fortschritt: [FORTSCHRITT.md](FORTSCHRITT.md)

## 1. Verbindliche Entscheidungen

| Thema | Entscheidung |
|---|---|
| Fachliche Referenz | Innerer Klon A `alter-telegraf/` @ `acb5aae` (= `origin/main`), Contract `81680afa` |
| Äußeres Repository B | unverändert, nur Archiv und Vergleichsquelle |
| Funktionen nur in B | optionale Erweiterungen, nicht im Pflichtumfang (siehe FORTSCHRITT.md) |
| Produktionsstand | **nicht verifiziert.** Es wird nicht behauptet, dass A produktiv läuft. |
| Ort der neuen Anwendung | `migration/laravel-app/` im Klon A. Der Next.js-Code bleibt unberührt. |
| Zielplattform | PHP 8.4 (mindestens 8.3), Laravel 13, MySQL 8.0.16+, Blade, Alpine.js, Tailwind (nur lokal gebaut), Stripe-PHP-SDK, Laravel Mail |
| Datenbank in der Entwicklung | ausschließlich `alter_telegraf_test_mysql` (Docker, `127.0.0.1:3307`) |

## 2. Sicherheitsgrenzen während der Entwicklung

- Die Produktionsdatenbank (Prisma Postgres) wird **nicht** angesprochen, auch nicht lesend. Es gibt auf diesem Rechner keine Zugangsdaten dafür.
- Es gibt keine Produktionsmigration, keine Änderungen an echten Buchungen, Gästen, Tarifen, Stornobedingungen oder Admin-Konten.
- Es werden keine echten E-Mails versendet (`MAIL_MAILER=log`/`array`) und keine echten Zahlungen ausgelöst (nur `sk_test_`, Live-Schlüssel abgewiesen).
- Es gibt keinen Push und kein Deployment ohne ausdrücklichen Auftrag.
- **Datenhaltung (verbindlich seit 22.11.2026):** Datenbanken bleiben bei jedem Update erhalten. Nur die Testdatenbank ist rücksetzbar, Migrationen sind additiv, vor jedem produktiven Update gibt es eine geprüfte Sicherung. Siehe DATENHALTUNG.md.
- Seit 22.11.2026 werden abgeschlossene Etappen lokal auf `laravel-migration` committet. Vorher wird der Git-Status geprüft. Aufgenommen werden nur geprüfte Projektdateien, keine Secrets, keine `.env`-Dateien und keine Dateien der Testdatenbank.

Technisch durchgesetzt durch:

| Schutz | Wirkung |
|---|---|
| `App\Support\DatabaseGuard` | Abbruch beim Start, vor jedem Artisan-Befehl und bei jedem Verbindungsaufbau, wenn Treiber ≠ mysql, Host ≠ lokal, Datenbank ≠ `alter_telegraf_test_mysql` oder `DB_URL` gesetzt ist. In Produktion verlangen schemaverändernde Befehle `DB_PRODUCTION_RELEASE=<Datenbankname>`. |
| `phpunit.xml` mit `force="true"` | Tests erzwingen `DB_DATABASE=alter_telegraf_test_mysql`, `MAIL_MAILER=array` und einen leeren Stripe-Schlüssel. |
| `tests/TestCase.php` | `SELECT DATABASE()` vor jedem Test |
| Konfiguration | Nur die Verbindung `mysql` ist definiert. Die Standardwerte zeigen auf die Testdatenbank. |

## 3. Etappen

Stand der Etappen: 22.11.2026. Einzelheiten und Belege stehen in FORTSCHRITT.md, der Arbeitsstand in SESSION_STATE.md.

| Etappe | Inhalt | Status |
|---|---|---|
| **1** | Grundstruktur, Testdatenbank, Schema, Models, Authentifizierung, Routing-Konzept, Blade-Gerüst, Dokumentation | **abgenommen** (20.11.), committet |
| **2** | Buchungskern: Geld, Zeit, Verfügbarkeit, Zuteilung, Preise inkl. Kurtaxe, Aktionen, Buchungsstrecke, Doppelbuchungsschutz mit Nebenläufigkeitstest, Storno, No-Show, Seeder aus `seed-hotel.mjs` (nur Testdaten) | **abgenommen** (20.11.), committet |
| 3 | Öffentliche Website: alle Seiten, Bilder, Rechtsseiten wörtlich, Sitemap, robots, SEO, Reservierung, Buchungsstrecke | GETESTET, Abnahme nach dem Regressionstest |
| 4 | Verwaltung Restaurant **und Hotel** (alle 13 Bereiche, damit auch die frühere Etappe 6) | GETESTET (22.11.) |
| 5 | Kartengarantie: Stripe-SetupIntent, Webhook, Idempotenz (nur Testmodus) | GETESTET mit Testanbieter. Echtes Testkonto blockiert, weil Schlüssel fehlen. |
| 6 | Hotel-Verwaltung | in Etappe 4 enthalten |
| 7 | Vertriebskanal: Zuordnung, Sync-Aufträge, Webhook, Scheduler, Verwaltung | GETESTET mit Mock-Kanal. Echter Kanal blockiert (A hat keinen). |
| 8 | E-Mail: Vorlagen, Versandprotokoll, kein Versand ohne SMTP | GETESTET (STARTTLS-Pflicht mit Etappe 9) |
| 9 | Sicherheit: Header, Fehlerseiten, Upload-Prüfung, Log-Hygiene, Sicherheitsreview | GETESTET (22.11.) |
| 10 | Datenübernahme: Skript PostgreSQL → MySQL, nur gegen eine freigegebene Kopie bzw. anonymisierte Daten, Abgleich von Anzahlen, Summen und Beziehungen | **vorbereitet und GETESTET** (künstliche Daten, PostgreSQL 17 mit A's Schema). Ausführung mit echten Daten braucht eine **Freigabe**, siehe DATENUEBERNAHME.md. |
| 11 | Hosting: Checkliste, Deployment-Paket, Anleitung, Cronjobs | **vorbereitet und GETESTET** (Paket, Betriebsprüfung, Proxy, Sicherung). **Kein Deployment**, siehe HOSTING.md. |

Die Reihenfolge stellt den Buchungskern (2) vor die Website (3), weil Website, Verwaltung und Zahlung darauf aufbauen. Teile von 5, 7 und 8 wurden vorgezogen, weil die Verwaltung sie braucht.

## 4. Zuordnung der Umgebungsvariablen

| Next.js | Laravel | Bemerkung |
|---|---|---|
| `DATABASE_URL` | `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `DB_URL` wird bewusst abgewiesen |
| `DATABASE_URL_TEST` | `.env.testing` | |
| `AUTH_SECRET` | `APP_KEY` | Ein Wechsel beendet alle Sitzungen, wie in der Quelle |
| `NEXT_PUBLIC_SITE_URL` | `APP_URL` | wirkt sofort, kein neuer Build nötig |
| `SMTP_HOST/PORT/USER/PASSWORD/FROM` | `MAIL_HOST/PORT/USERNAME/PASSWORD/FROM_ADDRESS` | |
| `SMTP_SECURE` | `MAIL_SCHEME` (`smtps` bei 465) | |
| `SMTP_REPLY_TO` | `MAIL_REPLY_TO_ADDRESS` | |
| `MAIL_TRANSPORT=mock` | `MAIL_MAILER=log` bzw. `array` | |
| `RESERVATION_NOTIFICATION_EMAIL` | gleich | |
| `STRIPE_SECRET_KEY`, `STRIPE_PUBLISHABLE_KEY`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_ALLOW_LIVE` | gleich | |
| `CHANNEL_PROVIDER`, `CHANNEL_PROPERTY_ID`, `CHANNEL_API_TOKEN`, `CHANNEL_WEBHOOK_SECRET` | gleich | |
| `CRON_SECRET` | gleich | Auf Managed Hosting bevorzugt `schedule:run` per Cron |
| `NEXT_PUBLIC_GOOGLE_MAPS_API_KEY` | – (entfällt) | Steht nur in A's `.env.example`, der Code nutzt ihn nicht: Die Karte ist eine Einbettung ohne Schlüssel (`components/GoogleMap.tsx`). Laravel übernimmt das unverändert. |
| – | `TRUSTED_PROXIES` | neu, Etappe 11: Proxy des Hosters, siehe `config/trustedproxy.php` |
| – | `MAIL_REQUIRE_TLS` | neu, Etappe 9: Standard „STARTTLS Pflicht“ wie A, nur für einen lokalen Testserver abschaltbar |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_PASSWORD_DATEI` | gleich (+ `ADMIN_PASSWORD_FILE`) | nur für `admin:create` |

## 5. Bekannte Verhaltensunterschiede (bewusst)

| Thema | Quelle | Laravel | Grund |
|---|---|---|---|
| Login-Zähler | je Server-Instanz im Speicher | global im Cache (Datenbank) | strenger; die Quelle nennt die Instanzbindung selbst als Schwäche |
| Sitzung | signiertes JWT im Cookie, nicht widerrufbar | serverseitig in der DB, verschlüsselt, beim Logout ungültig | Vorgabe „serverseitige Sitzungen“ |
| Login-Antwort | JSON | Formular-POST mit Weiterleitung | Blade statt React; die Anmeldeseite war der einzige Aufrufer |
| Passwort-Hash | bcryptjs `$2b$12$` | neue Hashes `$2y$12$`, alte werden angenommen, **kein** Rehash beim Login | Bestandskonten bleiben unverändert |
| Sperre bei Buchung | schreibt `hotel.updatedAt` | `SELECT … FOR UPDATE` ohne Schreibzugriff | gleiche Serialisierung, keine fachlich bedeutungslose Änderung |
| Webfonts | Geist als Variable geladen, aber nicht genutzt (Body: Arial/Georgia) | keine Webfonts | gleiche Darstellung, ein Drittanbieter weniger |

## 6. Freigaben, die der Betreiber erteilen muss

1. **Prüfung des Produktionsmarkers** (`9d59143b` oder `81680afa`): lesend, durch den Betreiber oder mit einem nur lesenden Zugang.
2. **Datenkopie für den Übernahmetest**: welche Kopie, anonymisiert oder nicht, und wer sie erzeugt.
3. Optionale Erweiterungen aus B: jeweils einzeln.
4. Offene Entscheidungen aus FORTSCHRITT.md (Abschnitt „Offene Entscheidungen des Betreibers“). Sperrkennzeichen und Sitzungsdauer sind am 20.11. entschieden, L1, E1, Commits und Stripe am 22.11.
5. Stripe-Testschlüssel (`sk_test_`, `pk_test_`, `whsec_`) für die Probe gegen das echte Testkonto.
6. Produktionsmigration, Go-live und DNS-Umstellung, jeweils einzeln und ausdrücklich.
