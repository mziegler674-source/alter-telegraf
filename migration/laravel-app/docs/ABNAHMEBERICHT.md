# Technischer Abnahmebericht – Laravel/MySQL-Migration Alter Telegraf

Stand: **22.11.2026** · Branch `laravel-migration` · Referenz: Next.js-Anwendung (A) @ `acb5aae`

Dieser Bericht hält den geprüften technischen Stand fest. Die **Abnahme** selbst erteilt nur der Betreiber. Es wurden keine produktiven Aktionen ausgeführt:
- keine Produktionsdatenbank,
- keine echten Mails,
- keine Zahlungen,
- kein Push,
- kein Deployment,
- kein DNS.

## Begriffe (strikt getrennt)

| Stufe | Bedeutung |
|---|---|
| **I – implementiert** | Code vorhanden. Allein noch kein Nachweis. |
| **A – automatisch getestet** | Durch automatische Tests belegt: lokal, gegen die Testdatenbank (MySQL 8.4), mit künstlichen Daten, mit Testanbietern statt echter Dienste |
| **E – gegen echten externen Anbieter getestet** | gegen den echten Dienst bzw. das echte System des Anbieters |
| **P – produktiv im Einsatz** | läuft für echte Gäste |

**Kurzfassung:**
- Alle Funktionen sind **I** und **A**.
- **E** gilt nur für Dinge, die lokal echt vorhanden sind: die Datenbankmaschinen MySQL 8.4 und PostgreSQL 17 sowie Chrome.
- Kein externer Dienst (Stripe, SMTP-Postfach, Vertriebskanal, Hoster, Prisma Postgres) wurde angesprochen.
- **Nichts aus Laravel ist P.** Ob A produktiv läuft, ist von diesem Rechner aus nicht überprüft.

## 1. Prüfergebnisse

### 1.1 Git

| Prüfung | Ergebnis |
|---|---|
| Branch | `laravel-migration`, ohne Upstream: **nie gepusht** |
| Commits seit `acb5aae` | `3ac8400` (Etappen 1–2), `7e9105c` (3–4), `aa76007` (9, L1, Weiterleitungen), `cd90c87` (10), `b7b2bad` (11), `8238e1d` (Doku), dazu der Abnahme-Commit mit diesem Bericht, F1, F6–F8 und den Entscheidungsunterlagen |
| Alles committet? | ja. Nicht verfolgt sind nur `migration/laravel-app/AGENTS.md` und `CLAUDE.md`, automatisch erzeugte Werkzeugdateien, bewusst nicht eingecheckt. |
| Lokale, ignorierte Dateien | `.env`, `.env.testing`, `.env.testing.example`, `docker/testdb/.env`, `.phpunit.result.cache`, `bootstrap/cache/*`. Alle korrekt ignoriert, keine im Repository. |

### 1.2 Next.js-Referenz unverändert

| Prüfung | Ergebnis |
|---|---|
| `git diff acb5aae HEAD` außerhalb von `migration/` | **leer**. Alle Commits ändern ausschließlich `migration/laravel-app/`. |
| Arbeitsbaum außerhalb von `migration/` | keine Änderungen |
| Paritätswerkzeuge | brechen ab, wenn `app/`, `components/` oder `lib/` von A nicht exakt `acb5aae` entsprechen |

Das äußere Archiv-Repository (B) wurde nicht berührt.

### 1.3 Release-Paket

| Prüfung | Ergebnis |
|---|---|
| Reproduzierbar? | **ja, inhaltlich.** Zwei Builds aus demselben Commit (`8238e1d`) ergaben **8.139 Dateien, 0 Abweichungen** (SHA-256 je Datei). Die ZIP-Dateien selbst unterscheiden sich nur durch die Zeitstempel im Archiv. |
| Einschränkung | `public/build` (CSS/JS) stammt aus dem lokalen `npm run build`, nicht aus dem Commit. Der Build ist deterministisch (Dateinamen mit Inhalts-Hash). Er muss aber aus demselben Stand laufen. Das Skript prüft nur, ob ein Build vorhanden ist. |
| Secrets und `.env` | **keine.** Einzige `.env`-artige Datei ist `.env.production.example` ohne Werte. Keine Muster für Stripe-Schlüssel oder private Schlüssel gefunden. Die tatsächlichen lokalen Passwörter (Testdatenbank, Root, `APP_KEY`) kommen **0-mal** vor. |
| Lokale Testdaten | keine Datenbank-, Export- oder Protokolldateien, keine `tests/`, kein `vendor/phpunit` |
| Befunde | (a) `database/seeders/ParitySeeder.php` und `UserFactory.php` (künstliche Testinhalte) liegen im Paket. Sie sind in Produktion durch `DatabaseGuard` gesperrt (`db:seed` braucht die Freigabe), gehören aber nicht hinein. (b) `docs/INSTALLATION.md` nennt in einer `git clone`-Zeile die GitHub-Adresse mit einem persönlichen Kontonamen. Das ist kein Geheimnis, aber ein persönliches Merkmal. Empfehlung: `docs/` und die Test-Seeder aus dem Paket nehmen bzw. die Zeile neutralisieren. |

### 1.4 Tests (Abnahmelauf vom 22.11.2026)

Alle Läufe nacheinander, nur gegen `alter_telegraf_test_mysql`, Stand Commit `8238e1d` plus die Korrekturen aus 1.7. Der Abnahme-Commit enthält sie.

| Lauf | Ergebnis |
|---|---|
| PHPUnit `php artisan test` (13:41) | **305 Tests, 37.996 Zusicherungen, alle bestanden**. Das sind 228 Testmethoden in 37 Dateien, teils mit mehreren Datensätzen. |
| Browservergleich mit A `tests/Browser/run.ps1`, erster Lauf (13:59) | Widget gleich, Buchungsstrecke 72/72, Restaurant 38/38, **Hotel 143/146**, Responsive 15/15, kein Überlaufen. Die 3 Abweichungen waren Zwischenstände des Testwerkzeugs (F6), kein Fehler der Anwendung. |
| Browservergleich nach Korrektur F6–F8, **drei Läufe in Folge** (20:29, 20:45, 21:01) | jeweils **alle bestanden**: Widget gleich, Buchungsstrecke 72/72, Restaurant 38/38, Hotel 146/146, Responsive 15/15, Laravel bei keiner Breite übergelaufen. Exit-Code 0. |
| Datenübernahme `tests/Migration/run-e2e.ps1` (14:00) | **bestanden**: Schema aus A's 16 Migrationen, Marker erkannt, READ ONLY, Import, feldgenauer Abgleich gegen Export und Ausgangsbestand |
| Sicherung/Wiederherstellung `tests/Migration/backup-restore.ps1` (14:00) | **bestanden**: Datenbank verworfen (0 Tabellen), eingespielt, feldgenauer Abgleich inklusive Binärdaten, Kollation erhalten |

Zwischen 14:02 und 18:46 Uhr war der Rechner im Standby. Ein dabei begonnener Browserlauf hing, und ein zweiter lief versehentlich parallel dazu. Beide Läufe sind verworfen. Das Ergebnis oben stammt aus den drei sauberen Läufen danach.

Wo dokumentiert:
- Testarten und Dateien: `docs/TESTPLAN.md`.
- Belege je Funktion: `docs/FORTSCHRITT.md`.
- Ablauf und Befehle: `docs/SESSION_STATE.md`.
- Die Läufe sind jederzeit mit den dort genannten Befehlen wiederholbar.
- Die Rohprotokolle des Abnahmelaufs liegen nur lokal (temporär) und sind nicht im Repository.

### 1.5 Datenübernahme (isolierte Testkopie)

**Reproduzierbar.** `run-e2e.ps1` baut bei jedem Lauf neu auf:
- einen Wegwerf-Container PostgreSQL 17,
- darin das Schema exakt aus A's 16 Migrationen,
- dazu den künstlichen Bestand.

Dann folgen der echte Exporter (nur lesend), der Import und der Abgleich mit dem Export und mit dem Ausgangsbestand. Der Container wird danach entfernt. Ablauf und Voraussetzungen für echte Daten stehen in `docs/DATENUEBERNAHME.md` (Abschnitt 2a, Voraussetzungen V1–V9).

### 1.6 Hosting-Anleitung

`docs/HOSTING.md` reicht für einen Managed-PHP-Hoster **mit SSH, Cron, frei wählbarem Document-Root, PHP 8.3+ und MySQL 8**. Bei der Prüfung ergänzt (Abschnitte 1 und 7a):
- Upload-Grenzen,
- SSH als Pflicht,
- SPF/DKIM/DMARC,
- nginx statt Apache,
- Cron-Takt,
- MariaDB (nicht geprüft),
- nicht setzbarer Document-Root.

Nicht geeignet ist sie für Hoster ohne SSH oder ohne Möglichkeit, den Document-Root auf `public/` zu setzen.

### 1.7 Bei der Abnahme gefunden

| # | Befund | Schwere | Stand |
|---|---|---|---|
| F1 | `datenuebernahme:import` fehlte in der Liste der Befehle, die in Produktion `DB_PRODUCTION_RELEASE` verlangen. Die Übernahme hätte in Produktion ohne ausdrückliche Freigabe schreiben können, allerdings nur in leere Tabellen. | mittel | **behoben** (`DatabaseGuard`, `DatabaseGuardTest`) |
| F2 | PHP-Standard `upload_max_filesize=2M` (auch lokal) < erlaubte 6 MB Bilder bzw. 4 MB PDFs. Die Tests nutzen kleine bzw. künstliche Dateien. Beim Hoster würden größere Uploads mit irreführender Meldung abgewiesen. | mittel | dokumentiert (HOSTING.md, STAGING.md S5), Prüfung in `betrieb:pruefen` offen |
| F3 | Laravel setzt beim ersten Absenden **zwei** Cookies (`alter-telegraf-session`, `XSRF-TOKEN`, 7 Tage) und speichert IP-Adresse und Browserkennung zur Sitzung. Die Datenschutzerklärung sagt „kein Cookie für Gäste“. | mittel (Recht) | zur Entscheidung: `docs/entscheidungen/D8_COOKIES.md` |
| F4 | Kein Staging-Modus, keine Suchmaschinensperre für ein Staging | mittel | dokumentiert: `docs/STAGING.md` S1–S4 |
| F5 | Test-Seeder und eine persönliche Adresse im Release-Paket | gering | siehe 1.3 |
| F6 | Testwerkzeug: Der Browservergleich konnte unter Last einen Zwischenstand festhalten. Die Seite war noch nicht initialisiert, die ersten Anfragen liefen schon vor dem Anfragezähler. | gering (nur Testwerkzeug) | **behoben**: Initialisierung (React bzw. Alpine) abwarten, drei gleiche Snapshots in Folge (`admin-harness.mjs`) |
| F7 | Testwerkzeug: `run.ps1` ließ die `php -S`-Prozesse von `artisan serve` auf Port 8123 liegen. Zwei gleichzeitige Läufe konnten dieselbe Testdatenbank zurücksetzen. | gering (nur Testwerkzeug) | **behoben**: Aufräumen der Prozesse, Sperre bei belegtem Port |
| F8 | Testwerkzeug: Aufrufe an Chrome (CDP) hatten kein Zeitlimit. Ein hängender Browser ließ den Lauf endlos warten. | gering (nur Testwerkzeug) | **behoben**: 60 s je Aufruf, 30 s je Seitenladen |

## 2. Ergebnislisten

### 2.1 Vollständig technisch abgenommen (Stufe I + A; Abnahme durch den Betreiber offen)

„Technisch abgenommen“ heißt hier: implementiert, automatisch getestet, Übereinstimmung mit A belegt.
- Etappen 1–2 hat der Betreiber am 20.11. abgenommen.
- Etappen 3–11 warten auf seine Abnahme.

| Bereich | Funktionen | Nachweis |
|---|---|---|
| Grundlage | Anmeldung, Missbrauchsgrenzen, Rollen, Sitzung, Admin-Konten per Befehl, Schutz der Datenbankverbindung | PHPUnit |
| Buchungskern | Verfügbarkeit, Zimmerzuteilung, Preise, Kurtaxe, Aktionen, Storno- und No-Show-Gebühren, Doppelbuchungsschutz | Vergleich mit A's Originalfunktionen (42.001 Einzelvergleiche), Paralleltests mit echten Prozessen |
| Öffentliche Website | 14 Seiten (Text, Klassen, Verweise, Metadaten wie A), Rechtstexte wörtlich, Sitemap, robots, Karten-PDFs, Zimmerbilder, 404/500 | Seitenvergleich, Browser |
| Buchungsstrecke | Suche bis Bestätigung, Preisänderungsschutz, Wiederholungserkennung | Browser 72 Prüfungen |
| Tischreservierung | Formular und Server wie A | Browser, PHPUnit |
| Verwaltung Restaurant | Reservierungen, Tagesmenü, Vorlagen, Speisekarte, Gassenverkauf, Karten | Browser 38, PHPUnit |
| Verwaltung Hotel | alle 13 Bereiche plus Übersicht | Browser 146, PHPUnit |
| E-Mail | Vorlagen byte-gleich, Protokoll, Verhalten ohne SMTP, STARTTLS-Pflicht | PHPUnit (Versand an einen Test-Transport) |
| Sicherheit | Header, HSTS, Secure-Cookie, Routenschutz aller Endpunkte, Upload-Prüfung am Inhalt | PHPUnit |
| Darstellung | kein seitliches Überlaufen (L1) bei 320/375/768/1280 px | Browser |
| Weiterleitungen | 308 wie `next.config.ts` | PHPUnit |
| Datenübernahme (Werkzeug) | Export, Import, Abgleich | PHPUnit, E2E mit PostgreSQL 17 |
| Betrieb (Werkzeug) | Proxy-Einstellung, Betriebsprüfung, Release-Paket, Sicherung/Wiederherstellung | PHPUnit, echter HTTP-Server, Skripte |

### 2.2 Noch nicht real getestet

| Funktion | Stufe heute | Was für E bzw. P fehlt |
|---|---|---|
| Kartengarantie, Stripe-Webhook, Belastung, Freigabe | I + A (Testanbieter, simulierter HTTP-Client des Stripe-SDK) | Stripe-**Test**schlüssel, Probe mit Testkarten inklusive 3-D Secure, Webhook über eine erreichbare Adresse (Staging) |
| Mailversand über ein echtes Postfach (Zustellung, TLS, SPF/DKIM) | I + A (Test-Transport) | SMTP-Zugang, Test-Postfach, Staging |
| Vertriebskanal | I + A (Mock-Kanal) | Anbieterwahl, Adapter, Sandbox (`entscheidungen/VERTRIEBSKANAL.md`) |
| Datenübernahme mit echten Daten | I + A + E (Datenbankmaschine PostgreSQL 17 lokal) | Freigabe, lesender Zugang zu einer Kopie von Prisma Postgres |
| Betrieb beim Hoster (PHP-FPM, Webserver, Cron, Proxy, Upload-Grenzen, HTTPS) | I + A (lokal, `artisan serve`) | Hoster, Staging |
| Google-Karte nach Klick | I + A (in Tests gesperrt, nur „kein Aufruf vor dem Klick“ geprüft) | Sichtprüfung im Staging |
| Stripe-Cookies auf der Buchungsseite | nicht gemessen | Stripe-Testschlüssel |
| Leistung unter Last, Verhalten mit großen Datenmengen | nicht getestet | Staging, ggf. echte Datenmenge |
| Bestimmte Browser außer Chrome (Safari, Firefox) | nicht getestet | Sichtprüfung im Staging |

**Produktiv im Einsatz (P): nichts aus Laravel.**

### 2.3 Notwendige Zugangsdaten

| # | Zugang | Wofür | Hinweis |
|---|---|---|---|
| Z1 | Stripe **Test**schlüssel `sk_test_`, `pk_test_` sowie `whsec_` für die Staging-Adresse | Probe der Kartengarantie | nie Live-Schlüssel |
| Z2 | Hoster-Zugang (SSH, Datenbank, Cron, Document-Root) | Staging, später Produktion | |
| Z3 | SMTP-Zugang für ein **Test**-Postfach (Staging) bzw. später das echte Postfach | Mailprobe | |
| Z4 | Lesender Zugang zu einer **Kopie** der Prisma-Postgres-Datenbank | Probe der Datenübernahme mit echten Daten | erst nach Freigabe (DATENUEBERNAHME.md V1/V2) |
| Z5 | DNS-Zugang bzw. Eintrag für die Staging-**Subdomain** | Staging | nicht die Hauptdomain |
| Z6 | Später: Zugang zum gewählten Channel Manager (Sandbox) | Kanal-Adapter | nach Anbieterwahl |

### 2.4 Notwendige Entscheidungen

| # | Entscheidung | Grundlage |
|---|---|---|
| E1 | **D8:** Option A, B oder C und Wortlaut der Datenschutzerklärung. Soll die Sitzungslaufzeit für Gäste kürzer sein? | `docs/entscheidungen/D8_COOKIES.md` |
| E2 | **R1:** Weg 1 (Regel) oder Weg 2 (pflegbare Schließtage)? Alle 13 Feiertage geöffnet? Texte, Tagesmenü am Feiertagsmontag | `docs/entscheidungen/R1_FEIERTAGE.md` |
| E3 | Hoster und Tarif, Kriterien in HOSTING.md, Abschnitte 1 und 7a | HOSTING.md |
| E4 | Staging einrichten? Mit welcher Subdomain, welchem Zugangsschutz, welchen Daten (künstlich oder anonymisiert)? Freigabe der vier kleinen Code-Ergänzungen S1, S2, S4, S5 | `docs/STAGING.md` |
| E5 | Vertriebskanal: weiter manuell oder Anfrage bei Beds24 bzw. einem anderen Anbieter | `docs/entscheidungen/VERTRIEBSKANAL.md` |
| E6 | Datenübernahme: welche Kopie, wer exportiert, Wartungsfenster | DATENUEBERNAHME.md, 2a |
| E7 | Release-Paket ohne `docs/` und Test-Seeder? | 1.3 |
| E8 | Abnahme der Etappen 3–11 | dieser Bericht |
| E9 | Push des Branches (z. B. als eigener Branch im Repository) | – |

### 2.5 Risiken vor dem Go-live

| # | Risiko | Wirkung | Gegenmaßnahme |
|---|---|---|---|
| R-1 | Datenschutztext passt nicht zum Cookie-Verhalten (F3) | rechtlich | E1 vor dem Go-live |
| R-2 | Upload-Grenze des Hosters (F2) | Bilder bzw. PDFs nicht hochladbar | Hosteranforderung, Prüfung in `betrieb:pruefen` |
| R-3 | Stripe nie gegen den echten Dienst geprüft | Kartengarantie könnte im Echtbetrieb scheitern. Ohne Garantie-Tarife ist sie nicht nötig. | Probe mit Testschlüsseln im Staging |
| R-4 | Mailzustellung nicht geprüft | Bestätigungen kommen nicht an oder landen im Spam | SMTP-Probe, SPF/DKIM/DMARC |
| R-5 | Datenübernahme nie mit echten Daten | unerwartete Werte, z. B. zu lange Texte oder Marker `9d59143b` | Trockenlauf gegen eine Kopie. Der Importer meldet Probleme vor dem Schreiben. |
| R-6 | Buchungen während der Umschaltung gehen verloren | Doppel- oder Fehlbuchungen | Wartungsfenster, A's Buchung abschalten (V6) |
| R-7 | Hoster mit MariaDB oder ohne SSH | Anwendung nicht sicher betreibbar | Hosterwahl nach HOSTING.md |
| R-8 | Proxy des Hosters nicht eingetragen | Alle Gäste teilen sich die Missbrauchsgrenzen, HTTPS wird nicht erkannt | `TRUSTED_PROXIES`, `betrieb:pruefen` warnt |
| R-9 | Staging indexiert oder für Dritte erreichbar (F4) | doppelter Inhalt, Testbuchungen durch Dritte | S2/S3 vor dem Staging |
| R-10 | Manueller Kanal-Abgleich | Überbuchung bei Versäumnis | Aufgabenliste in `/admin/hotel/kanaele`, später Channel Manager |
| R-11 | R1 offen | Gäste wählen Feiertagsmontage und erhalten eine Fehlermeldung (wie heute in A) | E2 |

## 3. Konkreter nächster Schritt

**Staging vorbereiten, ohne Produktivbezug:**
1. Sie entscheiden **E3** (Hoster) und **E4** (Staging mit Subdomain und Zugangsschutz, nur künstliche Daten) und stellen **Z1** (Stripe-Testschlüssel) und **Z2** (Hosterzugang) bereit.
2. Ich setze danach die kleinen Ergänzungen S1, S2, S4 und S5 um: Staging-Modus, Suchmaschinensperre, Mailschutz, Upload-Prüfung. Dazu kommt E7 (schlankeres Paket), jeweils mit Tests und vollem Regressionslauf.
3. Paket bauen, Staging nach HOSTING.md einrichten, `betrieb:pruefen`, Rauchtest, Stripe-Probe mit Testkarten.

D8 (E1) und R1 (E2) können parallel entschieden werden. Ihre Umsetzung ist klein und folgt dann mit Tests.
