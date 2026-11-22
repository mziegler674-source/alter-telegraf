<#
.SYNOPSIS
  Richtet die Laravel-Anwendung Alter Telegraf auf einem Windows-Entwicklungsrechner ein.

.DESCRIPTION
  Reihenfolge:
    1. PHP >= 8.3, Composer und Docker pruefen
    2. composer install
    3. .env und .env.testing anlegen - NUR wenn sie fehlen (nie ueberschreiben)
    4. MySQL-Testdatenbank starten (scripts/testdb-up.ps1)
    5. APP_KEY erzeugen - NUR wenn leer
    6. Migrationen und Seeder gegen alter_telegraf_test_mysql
    7. Frontend-Assets bauen (optional, wenn Node.js vorhanden)

  Legt KEIN Admin-Konto an. Danach einmalig:
      php artisan admin:create --email=<adresse>

  Mehrfach ausfuehrbar: Vorhandene Dateien, Schluessel, Daten und Konten
  bleiben unveraendert.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File scripts\setup-dev.ps1
#>
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

function Step([string]$text) { Write-Host "`n==> $text" -ForegroundColor Cyan }
function Fail([string]$text) { Write-Host "ABBRUCH: $text" -ForegroundColor Red; exit 1 }

function Invoke-Checked([scriptblock]$block, [string]$what) {
    & $block
    if ($LASTEXITCODE -ne 0) { Fail "$what ist fehlgeschlagen (Exit-Code $LASTEXITCODE)." }
}

# ---------------------------------------------------------------- 1
Step 'Voraussetzungen pruefen'
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    Fail 'PHP nicht gefunden. Installation: winget install --id PHP.PHP.NTS.8.4  (danach Terminal neu oeffnen, siehe docs/INSTALLATION.md)'
}
$phpVersion = (& php -r 'echo PHP_VERSION;')
if ([version]($phpVersion -replace '[^0-9.].*$', '') -lt [version]'8.3.0') {
    Fail "PHP $phpVersion ist zu alt. Erforderlich: 8.3 oder neuer. (XAMPP bringt 8.2 mit - siehe docs/INSTALLATION.md)"
}
Write-Host "PHP $phpVersion"

$required = 'bcmath','ctype','curl','fileinfo','mbstring','openssl','pdo_mysql','tokenizer','xml','intl'
$loaded = (& php -m) -split "`r?`n" | ForEach-Object { $_.Trim().ToLower() }
$missing = $required | Where-Object { $loaded -notcontains $_ }
if ($missing) { Fail "PHP-Erweiterungen fehlen: $($missing -join ', '). In php.ini aktivieren (docs/INSTALLATION.md)." }

if (-not (Get-Command composer -ErrorAction SilentlyContinue)) {
    Fail 'Composer nicht gefunden. Siehe docs/INSTALLATION.md, Abschnitt Composer.'
}
if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    Fail 'Docker nicht gefunden. Docker Desktop installieren und starten.'
}
docker info *> $null
if ($LASTEXITCODE -ne 0) { Fail 'Docker laeuft nicht. Docker Desktop starten und erneut ausfuehren.' }

# ---------------------------------------------------------------- 2
Step 'PHP-Abhaengigkeiten installieren (composer install)'
Invoke-Checked { composer install --no-interaction } 'composer install'

# ---------------------------------------------------------------- 3
Step '.env-Dateien pruefen'
foreach ($pair in @(@('.env', '.env.example'), @('.env.testing', '.env.testing.example'))) {
    if (Test-Path $pair[0]) {
        Write-Host "$($pair[0]) vorhanden - bleibt unveraendert."
    } else {
        Copy-Item $pair[1] $pair[0]
        Write-Host "$($pair[0]) aus $($pair[1]) angelegt."
    }
}

# ---------------------------------------------------------------- 4
Step 'MySQL-Testdatenbank starten'
& powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'testdb-up.ps1')
if ($LASTEXITCODE -ne 0) { Fail 'Testdatenbank konnte nicht gestartet werden.' }

# ---------------------------------------------------------------- 5
Step 'Anwendungsschluessel'
foreach ($envFile in '.env', '.env.testing') {
    $hasKey = Select-String -Path $envFile -Pattern '^APP_KEY=base64:' -Quiet
    if ($hasKey) {
        Write-Host "$envFile hat bereits einen APP_KEY - bleibt unveraendert."
    } else {
        $envName = if ($envFile -eq '.env.testing') { 'testing' } else { $null }
        if ($envName) { Invoke-Checked { php artisan key:generate --env=testing --no-interaction } 'key:generate (testing)' }
        else { Invoke-Checked { php artisan key:generate --no-interaction } 'key:generate' }
    }
}

# ---------------------------------------------------------------- 6
Step 'Persoenliche Datenbank alter_telegraf_local (DAUERHAFT, siehe docs/DATENHALTUNG.md)'
# .env.browsertest erhaelt jetzt auch den APP_KEY (testdb-up ist mehrfach ausfuehrbar).
& powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'testdb-up.ps1')
if ($LASTEXITCODE -ne 0) { throw 'testdb-up.ps1 ist fehlgeschlagen.' }
# Nie migrate:fresh, nie Daten loeschen: Vor einer Schemaaenderung wird die
# vorhandene Datenbank gesichert und die Sicherung durch Wiederherstellung
# geprueft; eine leere Datenbank (Ersteinrichtung) braucht keine Sicherung.
$pending = php artisan betrieb:migrieren --nur-pruefen --no-interaction 2>&1 | Out-String
if ($pending -match 'Keine offenen Migrationen') {
    Write-Host 'Schema aktuell - nichts zu tun.'
} else {
    if ($pending -notmatch 'Leere Datenbank') {
        Invoke-Checked { php artisan betrieb:sichern --no-interaction } 'betrieb:sichern'
        Invoke-Checked { php artisan betrieb:sicherung-pruefen --no-interaction } 'betrieb:sicherung-pruefen'
    }
    Invoke-Checked { php artisan betrieb:migrieren --no-interaction } 'betrieb:migrieren'
}
# Grunddaten: legt nur Fehlendes an, aendert und loescht nichts.
Invoke-Checked { php artisan db:seed --no-interaction } 'db:seed (nur Fehlendes)'

# ---------------------------------------------------------------- 7
Step 'Frontend-Assets'
if (Get-Command npm -ErrorAction SilentlyContinue) {
    Invoke-Checked { npm ci --no-audit --no-fund } 'npm ci'
    Invoke-Checked { npm run build } 'npm run build'
} else {
    Write-Host 'Node.js nicht gefunden - Assets werden nicht gebaut. (Nur fuer die Oberflaeche noetig, nicht fuer Tests.)' -ForegroundColor Yellow
}

Write-Host "`nFertig." -ForegroundColor Green
Write-Host 'Naechste Schritte:'
Write-Host '  Tests:          php artisan test'
Write-Host '  Server:         php artisan serve      -> http://localhost:8000'
Write-Host '  Admin-Konto:    php artisan admin:create --email=<adresse>   (einmalig, Passwort wird verdeckt abgefragt)'
