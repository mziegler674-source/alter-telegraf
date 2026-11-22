# Datenübernahme PostgreSQL → MySQL (Etappe 10)

Stand: 22.11.2026 · Status: **vorbereitet und getestet, nicht ausgeführt.**

Die Übernahme echter Daten ist ein eigener Freigabeschritt (MIGRATION_MASTERPLAN.md, Abschnitt 6). Dieses Dokument beschreibt, wie sie abläuft, sobald der Betreiber sie freigibt.

## 1. Bausteine

| Baustein | Aufgabe | Schreibt? |
|---|---|---|
| `scripts/datenuebernahme/export-postgres.mjs` | Liest alle 34 Tabellen der Quelle in **einer** Transaktion `REPEATABLE READ READ ONLY`. Schreibt eine JSON-Datei mit Zeilen, Contract-Marker und Prüfwerten (Anzahlen und Geldsummen, in PostgreSQL berechnet). | nein. PostgreSQL lehnt in der Transaktion jeden Schreibbefehl ab. |
| `php artisan datenuebernahme:import <datei>` | **Trockenlauf** (Standard). Prüft Format, Tabellen, Spalten, Textlängen, Anzahlen und ob die Zieltabellen leer sind. | nein |
| `php artisan datenuebernahme:import <datei> --ausfuehren` | Übernimmt in die **leere** Zieldatenbank, in einer Transaktion, Eltern vor Kindern, mit den IDs der Quelle. Danach gleicht er Anzahlen, Summen und Fremdschlüssel ab. Bei jeder Abweichung rollt er **alles** zurück. | ja, nur in leere Tabellen |
| `php artisan datenuebernahme:abgleich <datei>` | Vergleicht jede Zeile und jedes Feld. Dezimalwerte exakt, Zeitpunkte in UTC auf Mikrosekunden, JSON inhaltlich, Binärdaten per SHA-256. | nein |

Wohin geschrieben wird, bestimmt allein die Datenbankverbindung von Laravel. Außerhalb der Produktion lässt `DatabaseGuard` nur `alter_telegraf_test_mysql` zu.

## 2. Was übernommen wird

- Alle 34 Tabellen nach `DATABASE_MAPPING.md`, mit unveränderten IDs. Neue Datensätze schließen danach lückenlos an.
- Feldnamen: Contract-Name → `snake_case`. Unbekannte Felder brechen die Prüfung ab, es wird nichts geraten.
- Zeitpunkte (`timestamptz`) → `DATETIME(6)` in UTC.
  - Der Exporter liest sie als **Text** in einer UTC-Sitzung.
  - Ein JS-`Date` kennt nur Millisekunden. PostgreSQL speichert Mikrosekunden, die sonst verloren gingen.
- Geld (`numeric`) als Text, nie als Gleitkommazahl. Die Summen werden auf beiden Seiten exakt verglichen.
- Binärdaten (Zimmerbilder, Karten-PDFs) base64-codiert, byte-gleich.
- Passwort-Hashes (`$2b$12$`) unverändert. Laravel nimmt sie an (Etappe 1).
- Nicht übernommen werden die Prisma-Tabellen `prisma_contract.*`. Der Marker wird nur gelesen und angezeigt.

## 2a. Voraussetzungen vor einer Übernahme echter Daten

| # | Voraussetzung | Wer | Stand 22.11.2026 |
|---|---|---|---|
| V1 | Freigabe des Betreibers: welche Datenbank, Kopie oder Produktion. Empfohlen ist eine **Kopie**. | Betreiber | offen |
| V2 | Zugang zur Quelle nur lesend. Ideal ist ein eigener PostgreSQL-Benutzer mit `SELECT`-Recht, kein Admin-Zugang. | Betreiber, Hoster der Quelle (Prisma Postgres) | offen |
| V3 | Rechner, auf dem der Export läuft: Node.js, das Repository mit `node_modules`, verschlüsselte Ablage für `export.json` | Technik | vorhanden (Entwicklungsrechner) |
| V4 | Contract-Marker der Quelle bekannt (`81680afa…` oder `9d59143b…`), wird beim Trockenlauf angezeigt | Technik | offen, ergibt sich aus V1/V2 |
| V5 | Ziel: leere Test- bzw. Staging-Datenbank für den ersten Lauf, danach die Produktionsdatenbank mit `DB_PRODUCTION_RELEASE` | Hoster | offen (STAGING.md) |
| V6 | Wartungsfenster: Buchungsstrecke und Reservierung von A während Export und Umschaltung abgeschaltet | Betreiber | offen |
| V7 | Fachliche Stichprobe nach der Übernahme (Buchungen je Status, Gäste, Preise, Stornobedingungen) | Betreiber | offen |
| V8 | Löschung von `export.json` nach der Übernahme, mit Nachweis | Technik | Ablauf beschrieben |
| V9 | Datenschutz: Die Übernahme ist eine Verarbeitung echter Gastdaten. Prüfen, ob der Hoster einen Auftragsverarbeitungsvertrag braucht. | Betreiber | offen |

## 3. Ablauf mit echten Daten (erst nach Freigabe)

1. **Freigaben einholen** (Betreiber):
   - Gegen welche Datenbank wird exportiert? Bevorzugt eine **Kopie**, nicht die laufende Produktion.
   - Wer führt den Export aus?
   - Wohin wird übernommen? Zuerst immer in eine Testdatenbank.
2. **Export** auf einem Rechner mit Zugang zur freigegebenen Kopie:
   ```
   EXPORT_DATABASE_URL=postgres://… node scripts/datenuebernahme/export-postgres.mjs --bestaetigt-nur-lesend --out export.json
   ```
   - Die Adresse steht nur in der Umgebungsvariable, nie als Argument (Shell-Historie).
   - Der Exporter gibt sie nie aus.
3. **Marker prüfen.** Der Import zeigt `core_hash` an.
   - `81680afa…`: Stand wie die Referenz A.
   - `9d59143b…`: Die Spalten `card_brand`/`card_last4` fehlen in der Quelle und bleiben NULL.
4. **Trockenlauf** gegen die leere Testdatenbank: `php artisan migrate:fresh --env=browsertest` (nur die Testdatenbank ist rücksetzbar), dann `php artisan datenuebernahme:import export.json --env=browsertest`. Jedes gemeldete Problem klären. Es wird nichts geändert oder gekürzt.
5. **Übernahme** in die Testdatenbank: `--ausfuehren`, danach `datenuebernahme:abgleich export.json`.
6. Fachliche Stichprobe durch den Betrieb in der Laravel-Verwaltung:
   - Buchungen, Gäste, Preise, Stornobedingungen.
   - Mindestens eine Buchung je Status prüfen.
7. Übernahme in die **Produktions**-MySQL nur mit eigener, ausdrücklicher Freigabe. Die Produktionsdatenbank ist dauerhaft und wird nie zurückgesetzt (docs/DATENHALTUNG.md):
   - Sie ist leer, das Schema wird mit `betrieb:migrieren` angelegt.
   - Der Importer schreibt nur in leere Tabellen.
   - Danach folgen der Abgleich und eine Sicherung mit Wiederherstellungsprobe (`betrieb:sichern`, `betrieb:sicherung-pruefen`).
   - `DatabaseGuard` verlangt in Produktion für `migrate`, `db:seed`, `admin:create` **und `datenuebernahme:import`** (seit 22.11.2026, auch für den Trockenlauf) die Freigabe `DB_PRODUCTION_RELEASE=<Datenbankname>`.
   - Der Abgleich `datenuebernahme:abgleich` ist nur lesend und bleibt ohne Freigabe möglich.
8. `export.json` **löschen**. Die Datei enthält personenbezogene Daten (Gäste, Reservierungen) und Kartenreferenzen, aber keine Kartennummern. Sie gehört nicht ins Repository.

### Zeitpunkt

Während des Exports darf die alte Anwendung keine Buchungen mehr annehmen, sonst fehlen sie in MySQL.
- Empfohlen: Wartungsfenster, Buchungsstrecke von A abschalten, Export, Übernahme, Umschalten.
- Den Zeitpunkt und die Abschaltung entscheidet der Betreiber.

## 4. Nachweis (nur künstliche Daten)

| Test | Inhalt | Ergebnis 22.11.2026 |
|---|---|---|
| `tests/Feature/Migration/DataImportTest.php` (PHPUnit, 4 Tests) | Rundlauf Testbestand → Export im Format der Quelle → leere Datenbank → Import → feldgenauer Abgleich. Dazu: nie überschreiben, Rollback bei falscher Summe, Erkennen fehlerhafter Dateien (unbekannte Tabelle oder Spalte, fehlende Tabelle, zu lange Texte, falsche Anzahl), Befehle | bestanden |
| Gegenproben | Absichtlich eingebaute Fehler im Importer (Mikrosekunden verworfen, ein Byte der Binärdaten verloren) wurden jeweils erkannt | erkannt |
| `tests/Migration/run-e2e.ps1` (Ende-zu-Ende) | Wegwerf-Container **PostgreSQL 17** (127.0.0.1:5434, Zufallspasswort, wird entfernt). Schema **exakt aus A's Migrationen** (`migrations/app/*/ops.json`, 16 Migrationen). Künstlicher Bestand der Browser-Fixtures. **Echter Exporter**, READ-ONLY-Probe, Import, Abgleich mit dem PostgreSQL-Export **und** mit dem ursprünglichen MySQL-Bestand | bestanden. 34 Tabellen, 5 Summen, Marker erkannt, Kette verlustfrei. |

## 5. Grenzen

- Echte Daten wurden **nie** gelesen oder geschrieben. Die Produktion ist unberührt.
- Wie groß die echten Daten sind, ist unbekannt. Der Exporter lädt alles in den Speicher.
  - Bei ca. 10 Buchungen (Stand der Quelle laut `docs/freigaben.md`) und wenigen Bildern ist das unkritisch.
  - Bei sehr großen Beständen müsste der Export in Teilen erfolgen.
- `max_allowed_packet` des MySQL-Servers muss ≥ 8 MB sein (Bilder ≤ 6 MB). Das ist Teil der Hosting-Checkliste (Etappe 11).
