# Installation auf einem neuen Windows-PC

Ziel: Projekt klonen, ein Skript ausführen, anmelden, ohne manuelle Fehlersuche.

**Geprüft am 20.11.2026:** Das Setup-Skript lief vollständig und wiederholt auf dem Entwicklungsrechner (Windows 11, PHP 8.4.27, Composer 2.11.2, Docker 29.8, Node 22.19). Dieser Rechner war bereits eingerichtet. **Ein Durchgang auf einem frischen PC steht noch aus.**

> `migration/laravel-app/` ist noch **nicht committet**. In einem frischen Klon erscheint der Ordner erst, nachdem er committet und gepusht wurde.

## 1. Programme installieren (einmalig je PC)

### PHP 8.4

In PowerShell:

```powershell
winget install --id PHP.PHP.NTS.8.4 --source winget
```

Danach das **Terminal schließen und neu öffnen**, damit `php` im PATH ist. Prüfen:

```powershell
php -v        # muss 8.3 oder neuer zeigen
```

> **XAMPP:** Das PHP aus XAMPP (8.2) ist zu alt. XAMPP muss nicht entfernt werden. Wichtig ist nur, dass `php -v` 8.3 oder neuer zeigt. Zeigt es 8.2, steht XAMPP im PATH vor dem neuen PHP. Dann in den Windows-Umgebungsvariablen den Eintrag `C:\xampp\php` entfernen oder nach unten schieben.

#### php.ini anlegen

Das winget-Paket bringt keine aktive `php.ini` mit. Ohne sie fehlen `pdo_mysql`, `mbstring`, `openssl` und weitere Erweiterungen.

```powershell
$dir = Split-Path (Get-Command php).Source
Copy-Item "$dir\php.ini-development" "$dir\php.ini"
notepad "$dir\php.ini"
```

In der Datei bei diesen Zeilen das führende `;` entfernen:

```
extension_dir = "ext"
extension=curl
extension=fileinfo
extension=intl
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=sodium
extension=zip
```

`bcmath`, `ctype`, `tokenizer` und `xml` sind bereits eingebaut. Prüfen mit `php -m`.

Außerdem die Upload-Grenzen anheben (Standard 2M), sonst lassen sich Zimmerbilder über 2 MB nicht hochladen:

```
upload_max_filesize = 8M
post_max_size = 10M
```

### Composer

Den offiziellen Installer von <https://getcomposer.org/download/> ausführen (`Composer-Setup.exe`). Er findet das PHP aus dem PATH. Danach das Terminal neu öffnen:

```powershell
composer -V
```

### Docker Desktop

Docker Desktop installieren und **starten**. Die MySQL-Testdatenbank läuft als Container. Prüfen:

```powershell
docker info
```

### Node.js (nur für den Asset-Build)

Node.js 20 oder neuer, z. B. `winget install OpenJS.NodeJS.LTS`. Es wird nur lokal zum Bauen von CSS/JS gebraucht, nie auf dem Webserver.

## 2. Projekt einrichten

```powershell
git clone -b laravel-migration https://github.com/mziegler674-source/alter-telegraf.git
cd alter-telegraf\migration\laravel-app
powershell -ExecutionPolicy Bypass -File scripts\setup-dev.ps1
```

Der Laravel-Stand liegt im Branch `laravel-migration`, `main` enthält weiterhin nur die Next.js-Anwendung.

Soll die persönliche Datenbank eines anderen PCs übernommen werden, **vor** `setup-dev.ps1` Abschnitt 2a ausführen.

Das Skript erledigt:

1. Es prüft PHP-Version, Erweiterungen, Composer und Docker und bricht mit einem Hinweis ab, falls etwas fehlt.
2. Es führt `composer install` aus.
3. Es legt `.env` und `.env.testing` aus den Vorlagen an, aber **nur, wenn sie fehlen**.
4. Es startet den lokalen MySQL-Container `alter-telegraf-test-mysql` auf `127.0.0.1:3307` und legt dort zwei Datenbanken an (siehe docs/DATENHALTUNG.md):
   - `alter_telegraf_local`: Ihre **persönliche, dauerhafte** Datenbank (`.env`). Sie wird nie zurückgesetzt.
   - `alter_telegraf_test_mysql`: nur für Tests (`.env.testing`, `.env.browsertest`), wird bei jedem Testlauf geleert.

   Die Zugangsdaten werden zufällig erzeugt und in `docker/testdb/.env` gespeichert.
5. Es erzeugt `APP_KEY`, aber nur, wenn er leer ist.
6. Es bringt das Schema Ihrer persönlichen Datenbank auf den neuesten Stand, ausschließlich über `php artisan betrieb:migrieren`. Ist die Datenbank nicht leer, sichert es vorher und prüft die Sicherung. Danach ergänzt es fehlende Grunddaten. Es löscht nichts, und es entsteht kein Konto.
7. Es baut die Assets, sofern Node.js vorhanden ist.

## 2a. Datenbank von einem anderen PC übernehmen (optional)

Voraussetzung: ein Dump der Datenbank `alter_telegraf_local` des anderen PCs, z. B. erzeugt mit `mysqldump --single-transaction --routines --triggers --events --hex-blob --set-gtid-purged=OFF --no-tablespaces --default-character-set=utf8mb4 alter_telegraf_local`. Der Dump enthält Konten und Gästedaten. Er wird per USB-Stick o. Ä. übertragen, **nie** über GitHub, und nie im Projektordner abgelegt.

Alle Befehle im Ordner `migration\laravel-app`, Docker Desktop muss laufen:

```powershell
# 1. Container und leere Datenbanken anlegen (ueberschreibt nichts Vorhandenes)
powershell -ExecutionPolicy Bypass -File scripts\testdb-up.ps1

# 2. Pruefsumme mit dem Wert vom anderen PC vergleichen
$dump = 'D:\sicherung\alter_telegraf_local.sql'
(Get-FileHash $dump -Algorithm SHA256).Hash

# 3. Pruefen, dass alter_telegraf_local auf diesem PC noch leer ist - Ergebnis muss 0 sein
$pw = ((Get-Content docker\testdb\.env) -match '^TESTDB_ROOT_PASSWORD=') -replace '^TESTDB_ROOT_PASSWORD=',''
docker exec -e "MYSQL_PWD=$pw" alter-telegraf-test-mysql mysql -uroot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='alter_telegraf_local'"

# 4. Importieren
docker cp $dump alter-telegraf-test-mysql:/tmp/import.sql
docker exec -e "MYSQL_PWD=$pw" alter-telegraf-test-mysql sh -c "mysql -uroot --default-character-set=utf8mb4 alter_telegraf_local < /tmp/import.sql"
docker exec alter-telegraf-test-mysql rm /tmp/import.sql

# 5. Kontrolle: Tabellen und angewendete Migrationen
docker exec -e "MYSQL_PWD=$pw" alter-telegraf-test-mysql mysql -uroot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='alter_telegraf_local'; SELECT COUNT(*) FROM alter_telegraf_local.migrations"
```

Ist das Ergebnis in Schritt 3 nicht 0, abbrechen: Der Dump ersetzt vorhandene Tabellen gleichen Namens (`DROP TABLE IF EXISTS`). Vorher `php artisan betrieb:sichern` ausführen oder klären, ob die Daten auf diesem PC noch gebraucht werden.

Danach `scripts\setup-dev.ps1` ausführen. Es erkennt die befüllte Datenbank, sichert sie, wendet nur noch fehlende Migrationen an und ergänzt fehlende Grunddaten, ohne Vorhandenes zu ändern. Das übernommene Admin-Konto funktioniert mit dem bisherigen Passwort; Abschnitt 3 entfällt dann. Angemeldete Sitzungen des anderen PCs sind ungültig, weil dieser PC einen eigenen `APP_KEY` erhält.

## 3. Admin-Konto für diesen PC

Das Konto liegt in Ihrer persönlichen Datenbank `alter_telegraf_local` und bleibt dort dauerhaft erhalten, auch über Updates und Testläufe hinweg. Jeder PC hat seine eigene lokale Datenbank. Deshalb legt man auf jedem Entwicklungs-PC einmalig ein Konto an:

```powershell
php artisan admin:create --email=ihre@adresse.at
```

Das Passwort wird verdeckt abgefragt. Es braucht mindestens 12 Zeichen mit Groß- und Kleinbuchstaben und einer Ziffer. Alternativ geht es ohne Abfrage:

```powershell
$env:ADMIN_PASSWORD = "…"; php artisan admin:create --email=ihre@adresse.at; Remove-Item Env:ADMIN_PASSWORD
```

Wird der Befehl erneut ausgeführt, bleibt das Konto unverändert. Passwort wechseln: `--reset-password`.

> Für lokale Testkonten nie das Produktionspasswort verwenden.

## 4. Starten

```powershell
php artisan serve
```

Danach <http://localhost:8000/login> öffnen.

## 5. Tests

```powershell
php artisan test
```

Die Tests laufen ausschließlich gegen `alter_telegraf_test_mysql` und prüfen vor jedem Test, mit welcher Datenbank sie tatsächlich verbunden sind. Sie leeren **nur** diese Testdatenbank. Ihre persönliche Datenbank und Ihr Konto bleiben unberührt.

Browsertests und Proben laufen mit `APP_ENV=browsertest` (`.env.browsertest`, ebenfalls nur die Testdatenbank).

### Vergleich mit der Next.js-Anwendung (nur bei Bedarf)

Die Tests in `tests/Unit/Parity` vergleichen die PHP-Fachlogik mit den Ausgaben der **originalen** TypeScript-Funktionen von A. Die Ausgaben liegen fertig in `tests/Fixtures/parity`. Für `php artisan test` braucht man deshalb weder Node.js noch die Next.js-Anwendung.

Neu erzeugen muss man sie nur, wenn sich die Referenz ändert. Dafür braucht es Node.js 22.18 oder neuer und die `node_modules` der Next.js-Anwendung (`npm install` im Repo-Wurzelverzeichnis):

```powershell
powershell -ExecutionPolicy Bypass -File tests\Parity\generate.ps1
```

Der Generator bricht ab, wenn `lib/` nicht exakt dem Referenzcommit `acb5aae` entspricht. Er berührt keine Datenbank.

## Fehlerbehebung

| Meldung | Ursache und Lösung |
|---|---|
| `[DatabaseGuard] APP_ENV=local darf nur …` | `.env` zeigt auf eine unbekannte Datenbank. `scripts\testdb-up.ps1` erneut ausführen, es setzt die DB-Zeilen. |
| `[DatabaseGuard] Direktes 'migrate' … nicht zulaessig` | gewollt. `php artisan betrieb:migrieren` verwenden. |
| `[DatabaseGuard] 'migrate:fresh' … NIE zulaessig` | gewollt. Ihre persönliche Datenbank wird nie zurückgesetzt. Zurücksetzen geht nur bei der Testdatenbank (siehe unten). |
| `could not find driver` | `extension=pdo_mysql` fehlt in der `php.ini`. |
| `SQLSTATE[HY000] [2002]` | Docker Desktop läuft nicht oder der Container ist gestoppt. `scripts\testdb-up.ps1` ausführen. |
| `php -v` zeigt 8.2 | XAMPP steht im PATH vorn, siehe Abschnitt 1. |
| `Vite manifest not found` | `npm run build` ausführen. |
| Port 3307 belegt | In `docker/testdb/.env` `TESTDB_PORT` ändern und `scripts\testdb-up.ps1` erneut ausführen. |

## Testdatenbank zurücksetzen

```powershell
php artisan migrate:fresh --seed --env=browsertest
```

Das ist nur gegen `alter_telegraf_test_mysql` möglich, der Schutz verhindert es bei jeder anderen Datenbank.

> **Achtung:** `docker compose … down -v` löscht das Volume des Containers und damit **auch Ihre persönliche Datenbank** `alter_telegraf_local`. Diesen Befehl nur nach einer Sicherung verwenden (`php artisan betrieb:sichern`, die Datei liegt außerhalb des Containers unter `storage/app/private/sicherungen`).
