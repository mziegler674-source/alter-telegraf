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
git clone https://github.com/mziegler674-source/alter-telegraf.git
cd alter-telegraf\migration\laravel-app
powershell -ExecutionPolicy Bypass -File scripts\setup-dev.ps1
```

Das Skript erledigt:

1. Es prüft PHP-Version, Erweiterungen, Composer und Docker und bricht mit einem Hinweis ab, falls etwas fehlt.
2. Es führt `composer install` aus.
3. Es legt `.env` und `.env.testing` aus den Vorlagen an, aber **nur, wenn sie fehlen**.
4. Es startet den MySQL-Container `alter-telegraf-test-mysql` auf `127.0.0.1:3307`. Die Zugangsdaten werden zufällig erzeugt, in `docker/testdb/.env` gespeichert und in `.env` und `.env.testing` eingetragen.
5. Es erzeugt `APP_KEY`, aber nur, wenn er leer ist.
6. Es führt Migrationen und Seeder aus. Dabei entsteht kein Konto.
7. Es baut die Assets, sofern Node.js vorhanden ist.

## 3. Admin-Konto für diesen PC

Das Konto liegt in der Datenbank und ist **nicht an einen PC gebunden**. Jeder PC hat jedoch seine **eigene lokale Testdatenbank**. Deshalb legt man auf jedem Entwicklungs-PC einmalig ein eigenes Testkonto an:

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

Die Tests laufen ausschließlich gegen `alter_telegraf_test_mysql` und prüfen vor jedem Test, mit welcher Datenbank sie tatsächlich verbunden sind. **Die Tests leeren die Datenbank.** Danach also `php artisan db:seed` und `php artisan admin:create` erneut ausführen.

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
| `[DatabaseGuard] APP_ENV=local darf nur die Testdatenbank …` | `.env` zeigt auf eine andere Datenbank. `scripts\testdb-up.ps1` erneut ausführen, es setzt die DB-Zeilen. |
| `could not find driver` | `extension=pdo_mysql` fehlt in der `php.ini`. |
| `SQLSTATE[HY000] [2002]` | Docker Desktop läuft nicht oder der Container ist gestoppt. `scripts\testdb-up.ps1` ausführen. |
| `php -v` zeigt 8.2 | XAMPP steht im PATH vorn, siehe Abschnitt 1. |
| `Vite manifest not found` | `npm run build` ausführen. |
| Port 3307 belegt | In `docker/testdb/.env` `TESTDB_PORT` ändern und `scripts\testdb-up.ps1` erneut ausführen. |

## Testdatenbank zurücksetzen

```powershell
php artisan migrate:fresh --seed
```

Das ist nur gegen `alter_telegraf_test_mysql` möglich, der Schutz verhindert alles andere. Den Container samt Daten vollständig entfernen (danach `testdb-up.ps1` erneut ausführen):

```powershell
docker compose -f docker/testdb/compose.yaml --env-file docker/testdb/.env down -v
```
