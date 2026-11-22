# Ende-zu-Ende-Test der Datenuebernahme (Etappe 10) - nur lokal, nur kuenstliche Daten.
#
#   powershell -File tests/Migration/run-e2e.ps1
#
# 1. MySQL-Testdatenbank mit kuenstlichem Bestand fuellen (Fixtures der Browsertests)
# 2. Bestand im Format der Quelle ausgeben
# 3. Wegwerf-Container PostgreSQL 17 (127.0.0.1:5434, Zufallspasswort, wird
#    am Ende entfernt), Schema der Quelle aus migrations/app, Zeilen laden
# 4. Den ECHTEN Exporter scripts/datenuebernahme/export-postgres.mjs laufen lassen
# 5. MySQL leeren, datenuebernahme:import (Trockenlauf, dann --ausfuehren)
# 6. datenuebernahme:abgleich gegen den Export des Exporters
$ErrorActionPreference = 'Stop'
$app = Resolve-Path (Join-Path $PSScriptRoot '..\..')
Set-Location $app
# Ausschliesslich die ruecksetzbare Testdatenbank (.env.browsertest), nie die
# persoenliche Datenbank aus .env (docs/DATENHALTUNG.md).
$env:APP_ENV = 'browsertest'
if (-not (Test-Path (Join-Path $app '.env.browsertest'))) { throw '.env.browsertest fehlt - zuerst scripts/testdb-up.ps1 ausfuehren.' }
$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php) { $php = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" }
$work = Join-Path $app 'storage\framework\testing\migration'
New-Item -ItemType Directory -Force $work | Out-Null
$seedFile = Join-Path $work 'bestand.json'
$exportFile = Join-Path $work 'export-aus-postgres.json'
$container = 'alter-telegraf-test-pg-e2e'
$bytes = New-Object byte[] 18; [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
$pw = ([Convert]::ToBase64String($bytes) -replace '[+/=]', '')

function Step($text) { Write-Host "`n== $text ==" }
function Check($ok, $text) { if (-not $ok) { throw "FEHLGESCHLAGEN: $text" }; Write-Host "  ok  $text" }

try {
    Step 'Kuenstlicher Bestand in der MySQL-Testdatenbank'
    foreach ($f in @('reset', 'admin', 'demo-bookings', 'demo-assign', 'demo-channel', 'room-status')) {
        & $php tests/Browser/fixture.php $f | Out-Null; Check ($LASTEXITCODE -eq 0) "fixture $f"
    }
    & $php tests/Migration/mysql-side.php export $seedFile; Check ($LASTEXITCODE -eq 0) 'Bestand im Format der Quelle'

    Step 'PostgreSQL 17 (Wegwerf-Container) mit dem Schema der Quelle'
    docker rm -f $container 2>$null | Out-Null
    docker run -d --name $container -e "POSTGRES_PASSWORD=$pw" -p 127.0.0.1:5434:5432 postgres:17 | Out-Null
    Check ($LASTEXITCODE -eq 0) 'Container gestartet'
    for ($i = 0; $i -lt 60; $i++) { docker exec $container pg_isready -U postgres 2>$null | Out-Null; if ($LASTEXITCODE -eq 0) { break }; Start-Sleep -Milliseconds 500 }
    Start-Sleep -Seconds 2
    $env:PG_TEST_URL = "postgres://postgres:$pw@127.0.0.1:5434/postgres"
    node tests/Migration/pg-load.mjs $seedFile; Check ($LASTEXITCODE -eq 0) 'Schema und Zeilen in PostgreSQL'

    Step 'Echter Exporter gegen PostgreSQL (nur lesend)'
    $env:EXPORT_DATABASE_URL = $env:PG_TEST_URL
    node scripts/datenuebernahme/export-postgres.mjs --bestaetigt-nur-lesend --out $exportFile; Check ($LASTEXITCODE -eq 0) 'Export geschrieben'
    Remove-Item Env:EXPORT_DATABASE_URL
    $marker = (Get-Content $exportFile -Raw -Encoding utf8 | ConvertFrom-Json).marker
    Check ($marker[0].core_hash -eq 'testmarker-81680afa') 'Contract-Marker der Quelle im Export'

    Step 'Exporter schreibt nicht (READ ONLY)'
    $probe = node -e "const {Client}=require(require('module').createRequire(process.cwd()+'/../../package.json').resolve('pg'));(async()=>{const c=new Client({connectionString:process.env.PG_TEST_URL});await c.connect();await c.query('BEGIN TRANSACTION READ ONLY');try{await c.query('DELETE FROM hotel.guest');console.log('GESCHRIEBEN')}catch(e){console.log(e.code)}await c.end()})()"
    Check ($probe -eq '25006') 'Transaktionsart des Exporters (READ ONLY) lehnt Schreibversuche ab (PostgreSQL 25006 read_only_sql_transaction)'

    Step 'Import in die geleerte MySQL-Testdatenbank'
    & $php tests/Migration/mysql-side.php wipe; Check ($LASTEXITCODE -eq 0) 'MySQL geleert'
    & $php artisan datenuebernahme:import $exportFile; Check ($LASTEXITCODE -eq 0) 'Trockenlauf ohne Probleme'
    & $php artisan datenuebernahme:import $exportFile --ausfuehren; Check ($LASTEXITCODE -eq 0) 'Uebernommen, Anzahlen/Summen/Beziehungen abgeglichen'
    & $php artisan datenuebernahme:abgleich $exportFile; Check ($LASTEXITCODE -eq 0) 'Zeilen- und feldgenauer Abgleich mit dem PostgreSQL-Export'
    & $php artisan datenuebernahme:abgleich $seedFile; Check ($LASTEXITCODE -eq 0) 'Gesamte Kette verlustfrei: MySQL-Bestand = Ergebnis nach PostgreSQL und zurueck'

    Step 'Vollstaendigkeit: unbekannte Tabelle in der Quelle bricht den Export ab'
    docker exec $container psql -U postgres -c 'CREATE TABLE hotel.zusatz_probe (id int)' | Out-Null
    $env:EXPORT_DATABASE_URL = $env:PG_TEST_URL
    # Der Abbruch ist hier erwartet: stderr darf das Skript nicht beenden.
    $ErrorActionPreference = 'Continue'
    $msg = node scripts/datenuebernahme/export-postgres.mjs --bestaetigt-nur-lesend --out (Join-Path $work 'nicht-erwartet.json') 2>&1 | Out-String
    $rc = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    Remove-Item Env:EXPORT_DATABASE_URL
    Check ($rc -ne 0 -and $msg -match 'Unbekannt: hotel.zusatz_probe' -and -not (Test-Path (Join-Path $work 'nicht-erwartet.json'))) 'Export verweigert, keine Datei geschrieben'

    Write-Host "`nDatenuebernahme Ende-zu-Ende: bestanden."
} finally {
    docker rm -f $container 2>$null | Out-Null
    Remove-Item Env:PG_TEST_URL -ErrorAction SilentlyContinue
    Remove-Item $seedFile, $exportFile -ErrorAction SilentlyContinue
}
