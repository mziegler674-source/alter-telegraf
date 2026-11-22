# Hosting und Deployment (Etappe 11)

Stand: 22.11.2026 · Status: **vorbereitet, nicht deployt.**

Deployment, DNS-Umstellung, Go-live und die Übernahme echter Daten sind jeweils eigene, ausdrückliche Freigaben des Betreibers (MIGRATION_MASTERPLAN.md, Abschnitt 6). Bis dahin läuft A unverändert weiter.

## 1. Anforderungen an den Hoster

| Bereich | Anforderung | Prüfung |
|---|---|---|
| PHP | 8.3 oder neuer (entwickelt mit 8.4), FPM | `betrieb:pruefen` |
| PHP-Erweiterungen | bcmath, intl (Sortierung wie `localeCompare`), pdo_mysql, mbstring, openssl, fileinfo, ctype, tokenizer, xml, curl | `betrieb:pruefen` |
| MySQL | 8.0.16 oder neuer (CHECK-Constraints), Kollation `utf8mb4_0900_as_cs`, `max_allowed_packet` ≥ 8 MB | `betrieb:pruefen` |
| | MariaDB ist **nicht** geprüft. Dort gäbe es `utf8mb4_bin` statt `…_0900_as_cs`, was eigene Tests verlangt. | – |
| Webserver | Document-Root = `public/`, HTTPS mit gültigem Zertifikat, Weiterleitung http → https | manuell |
| Cron | ein Eintrag pro Minute (siehe 4) | manuell |
| Node.js | **nicht** nötig. Die Assets werden lokal gebaut und mitgeliefert. | – |
| Hintergrundprozesse | keine. Es gibt keine Queue-Jobs, nur den Scheduler. | – |
| E-Mail | SMTP-Postfach mit STARTTLS (587) oder SMTPS (465) | `betrieb:pruefen` |

## 2. Paket bauen (lokal, ohne Veröffentlichung)

```
npm run build
powershell -File scripts/build-release.ps1            # Stand: HEAD
powershell -File scripts/build-release.ps1 -Ref <commit> -Out C:\Pfad
```

- Quelle ist immer ein **Commit** (`git archive`). Arbeitskopie, `.env`-Dateien, Testdatenbank-Zugänge und Exporte können so nicht ins Paket geraten.
- `composer install --no-dev`, ohne `tests/`, `docker/` und das Exportwerkzeug.
- Das Skript prüft das Ergebnis (keine `.env`, kein `vendor/phpunit`, Assets vorhanden) und schreibt eine SHA-256-Prüfsumme.
- Das Skript lädt nichts hoch.

## 3. Erstinstallation auf dem Server (erst nach Freigabe)

1. Paket entpacken, Prüfsumme vergleichen.
2. `.env` aus `.env.production.example` anlegen (Rechte 600) und ausfüllen. Die Werte stehen nie im Repository.
3. Schreibrechte für `storage/` und `bootstrap/cache/`.
4. `php artisan key:generate`. Nur einmal, ein Wechsel beendet alle Sitzungen.
5. Schema anlegen: in `.env` `DB_PRODUCTION_RELEASE=<Datenbankname>` setzen, `php artisan migrate --force`, die Zeile wieder entfernen.
   - `DatabaseGuard` verweigert schemaverändernde Befehle in Produktion ohne diese Freigabe.
6. Daten übernehmen: nach `DATENUEBERNAHME.md` (eigene Freigabe).
   - Ohne Übernahme pflegt der Betrieb Stammdaten, Zimmer, Preise und Stornobedingungen in der Verwaltung.
   - Der `HotelSeeder` ist ein Testwerkzeug für die Testdatenbank. Seine Preise und Regeln sind für die Produktion nicht freigegeben.
7. Admin-Konten: `php artisan admin:create`. Passwörter kommen nie ins Repository.
8. `php artisan package:discover && php artisan optimize` (Konfiguration, Routen, Views cachen).
9. `php artisan betrieb:pruefen`: Es darf **kein FEHLER** bleiben, jede WARNUNG wird bewusst entschieden.
10. Cron einrichten (4), Webhooks eintragen (5), Rauchtest (7).

### Aktualisierung (spätere Versionen)

1. `php artisan down`
2. Neues Paket entpacken, `.env` und `storage/` behalten.
3. Bei neuen Migrationen: Freigabe wie in 3.5.
4. `php artisan optimize`
5. `php artisan up`

## 4. Cron

```
* * * * * cd /pfad/zur/anwendung && php artisan schedule:run >> /dev/null 2>&1
```

- Der Scheduler startet `channel:run` täglich um 04:00 UTC, wie `vercel.json` der Quelle.
- Ohne eingerichteten Kanal tut der Lauf nichts.
- Nur falls der Hoster keinen Cron erlaubt: `GET https://<domain>/api/cron/channel` mit `Authorization: Bearer <CRON_SECRET>` von außen anstoßen.

## 5. Webhooks und Proxy

| Dienst | Ziel | Geheimnis |
|---|---|---|
| Stripe | `https://<domain>/api/zahlung/webhook` | `STRIPE_WEBHOOK_SECRET` (Signatur wird geprüft, jedes Ereignis genau einmal verarbeitet) |
| Vertriebskanal (wenn vorhanden) | `https://<domain>/api/channel/webhook` | `CHANNEL_WEBHOOK_SECRET` |

**Proxy:** Steht der Server hinter einem Proxy oder Load-Balancer des Hosters, dessen Adressen in `TRUSTED_PROXIES` eintragen.
- Sonst teilen sich alle Gäste die Missbrauchsgrenzen („8 Buchungen je Aufrufer in 15 min“), und HTTPS wird nicht erkannt.
- Gefälschte `X-Forwarded-*`-Header anderer Absender werden ignoriert. Das ist geprüft mit einem echten HTTP-Server und in `OperationsReadinessTest`.
- `*` nur, wenn der Server ausschließlich über den Proxy erreichbar ist.

## 6. Sicherung und Wiederherstellung

- Täglich, mit Aufbewahrung nach Vorgabe des Betriebs:
  ```
  mysqldump --single-transaction --hex-blob --default-character-set=utf8mb4 --no-tablespaces <db> | gzip > sicherung-$(date +%F).sql.gz
  ```
- `--hex-blob`: Bilder und PDFs liegen in der Datenbank.
- `--single-transaction`: in sich stimmiger Stand ohne Sperre.
- Die Sicherung enthält personenbezogene Daten. Sie gehört verschlüsselt außerhalb des Webservers abgelegt.
- Die Wiederherstellung ist mit der Testdatenbank geprüft (`tests/Migration/backup-restore.ps1`):
  - Sicherung, Datenbank verwerfen, Einspielen.
  - Danach zeilen- und feldgenauer Abgleich inklusive Binärdaten.

## 7. Rauchtest nach dem Deployment (ohne echte Buchung)

1. Startseite, Hotel, Restaurant, Speisekarte, Rechtsseiten laden. Dabei kein Cookie beim reinen Ansehen.
2. `/robots.txt`, `/sitemap.xml` mit der richtigen Domain.
3. Antwort-Header: `Strict-Transport-Security`, `X-Content-Type-Options`, kein `X-Powered-By`.
4. Anmeldung `/login`, Verwaltung `/admin`, `/admin/hotel/kanaele` (Zustand ehrlich: „Noch nicht eingerichtet“).
5. Verfügbarkeitssuche in `/hotel/buchen` **ohne Absenden**.
6. Testmail: Reservierung oder Buchung nur nach Absprache mit dem Betrieb. Echte Gäste dürfen keine Testmails bekommen.

## 8. Go-live-Checkliste (jede Zeile braucht eine Entscheidung oder Freigabe)

| # | Punkt | Wer |
|---|---|---|
| 1 | Hoster und Tarif gewählt, Anforderungen (1) bestätigt | Betreiber |
| 2 | Deployment freigegeben | Betreiber |
| 3 | `.env` ausgefüllt, `betrieb:pruefen` ohne Fehler | Technik |
| 4 | Datenübernahme freigegeben und durchgeführt, Abgleich ohne Abweichung (`DATENUEBERNAHME.md`) | Betreiber + Technik |
| 5 | Buchungsstrecke von A während der Übernahme abgeschaltet | Betreiber |
| 6 | Stripe: Test- oder Live-Schlüssel, Webhook eingetragen. Live nur mit `STRIPE_ALLOW_LIVE`. | Betreiber |
| 7 | Offene fachliche Entscheidungen (FORTSCHRITT.md): D8 Datenschutztext zum Cookie, R1 Montags-Feiertage | Betreiber |
| 8 | Abnahme Etappen 3–11 | Betreiber |
| 9 | DNS-Umstellung | Betreiber |
| 10 | Rauchtest (7) bestanden, Sicherung (6) läuft | Technik |
| 11 | A erst abschalten, wenn 1–10 erledigt sind. Rückweg: DNS zurück auf A. | Betreiber |
