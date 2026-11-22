# Geschützte HTTPS-Staging-Umgebung: Voraussetzungen

Stand: 22.11.2026 · Status: **nicht eingerichtet.** Dieses Dokument listet, was dafür fehlt.

Zweck: Der Betreiber nimmt die Laravel-Fassung auf einem echten Hoster unter HTTPS ab, bevor die öffentliche Domain umgestellt wird. Gäste dürfen sie nicht finden, Suchmaschinen nicht erfassen. Echte Gäste dürfen keine Mails bekommen.

## 1. Technische Lücken in der Anwendung (vor dem Staging zu schließen)

| # | Lücke | Warum | Vorschlag |
|---|---|---|---|
| S1 | **Erledigt 22.11.2026:** `APP_ENV=staging` mit denselben Schutzregeln wie Produktion (dauerhaft, nie zurücksetzbar, Freigabe für Wartung), Datenbankname muss auf `_staging` enden (docs/DATENHALTUNG.md). Vorher: kein Staging-Modus. `DatabaseGuard` erlaubt außerhalb von `APP_ENV=production` nur die lokale Testdatenbank. Ein Staging beim Hoster muss heute deshalb als `production` laufen. | Das ist sicher, aber Staging und Produktion sind dann für die Anwendung nicht unterscheidbar. | Eigener Wert, z. B. `APP_ENV=staging`, mit denselben Schutzregeln wie Produktion (Freigabe für Schemaänderungen). Dazu die Pflicht, dass der Datenbankname auf `_staging` endet. |
| S2 | **Keine Sperre für Suchmaschinen.** `robots.txt` erlaubt alles, die Seiten tragen `index, follow`. | Ein öffentlich erreichbares Staging würde indexiert, mit doppeltem Inhalt neben der echten Domain. | Im Staging-Modus: `robots.txt` mit `Disallow: /`, Header `X-Robots-Tag: noindex, nofollow`, Sitemap leer. Zusätzlich immer ein Zugangsschutz (siehe 2). |
| S3 | **Kein eingebauter Zugangsschutz** für die ganze Website | Gäste und Dritte dürfen das Staging nicht nutzen. | Bevorzugt beim Hoster: HTTP-Basic-Auth bzw. Verzeichnisschutz oder eine IP-Freigabe. Alternativ eine kleine Laravel-Middleware für den Staging-Modus. |
| S4 | **Mailversand** | Mit kopierten oder echten Daten könnten Bestätigungen und Erinnerungen an echte Gäste gehen. | Im Staging nur ein Test-Postfach bzw. ein Mail-Fänger des Hosters. Es werden nur künstliche oder anonymisierte Daten verwendet. `betrieb:pruefen` warnt im Staging-Modus, wenn ein echter SMTP-Server eingetragen ist. |
| S5 | **Erledigt 22.11.2026:** `betrieb:pruefen` meldet zu kleine Upload-Grenzen als FEHLER. Vorher: Upload-Grenzen von PHP nicht geprüft. | Viele Hoster stehen auf 2 MB `upload_max_filesize`. Die Verwaltung erlaubt aber Bilder bis 6 MB und PDFs bis 4 MB. Größere Dateien würden dann mit der irreführenden Meldung „maximal 6 MB“ abgewiesen. | Anforderung an den Hoster: `upload_max_filesize ≥ 8M`, `post_max_size ≥ 10M`. Zusätzlich eine Prüfung in `betrieb:pruefen` und eine Meldung mit der tatsächlichen Grenze. |

S1 und S5 sind umgesetzt, im Zuge der verbindlichen Datenhaltung. S2, S3 und S4 sind kleine Änderungen von je etwa 1–3 Stunden mit Tests und noch offen.

## 2. Was vom Betreiber bzw. Hoster nötig ist

| Voraussetzung | Wer |
|---|---|
| Hoster und Tarif mit PHP 8.3+, MySQL 8.0.16+, SSH-Zugang, Cron, freiem Document-Root (Anforderungen in HOSTING.md, Abschnitt 1) | Betreiber |
| Eine Subdomain, z. B. `staging.<domain>`. Dafür ist ein DNS-Eintrag **für die Subdomain** nötig, nicht für die Hauptdomain. | Betreiber (DNS-Freigabe) |
| TLS-Zertifikat für die Subdomain (Let's Encrypt beim Hoster) | Hoster |
| Zugangsschutz: Basic-Auth oder IP-Freigabe | Hoster bzw. Betreiber |
| Eigene, leere MySQL-Datenbank `<name>_staging` (nie die künftige Produktionsdatenbank) und eine leere `<name>_staging_restore_check` für Sicherungsproben | Hoster |
| Daten: künstlich (Hausstruktur von Hand oder Testseeder) **oder** eine anonymisierte Kopie. Echte Gastdaten nur mit eigener Freigabe. | Betreiber |
| Stripe **Test**schlüssel mit eigenem Webhook auf die Staging-Adresse | Betreiber |
| Test-Postfach oder Mail-Fänger | Betreiber bzw. Hoster |
| Vertriebskanal: aus (manueller Abgleich) | – |
| Angaben zum Proxy des Hosters für `TRUSTED_PROXIES` | Hoster |

## 3. Ablauf, sobald 1 und 2 erfüllt sind

1. Paket aus dem freigegebenen Commit bauen (`scripts/build-release.ps1`).
2. Installation nach HOSTING.md, Abschnitt 3, mit eigener `.env` für Staging.
3. `php artisan betrieb:pruefen`: Es darf kein FEHLER bleiben.
4. Rauchtest nach HOSTING.md, Abschnitt 7. Dazu kommt eine Testbuchung mit Stripe-Testkarte, nur im Staging.
5. Abnahme durch den Betreiber anhand der Liste im Abnahmebericht.
6. Staging bleibt für spätere Versionen bestehen oder wird abgebaut, nach Entscheidung des Betreibers.
