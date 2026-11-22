# Browsertests gegen einen lokalen Laravel-Server mit der TESTDATENBANK.
#
#   powershell -File tests/Browser/run.ps1
#
# Voraussetzungen: MySQL-Testcontainer laeuft (scripts/testdb-up.ps1),
# .env zeigt auf alter_telegraf_test_mysql, Chrome oder Edge installiert,
# Node 22+, node_modules der Quelle (A) im uebergeordneten Ordner (esbuild,
# React) fuer den Vergleich mit den Originalseiten.
#
# Setzt die Testdatenbank zurueck (migrate:fresh + ParitySeeder). Keine
# echten E-Mails (MAIL_MAILER=log), keine Zahlungen, keine Anfragen an Google.
$ErrorActionPreference = 'Stop'
$app = Resolve-Path (Join-Path $PSScriptRoot '..\..')
Set-Location $app

$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php) { $php = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" }
$env:PHP_BIN = $php
$env:BASE_URL = 'http://127.0.0.1:8123'
# Ausschliesslich die ruecksetzbare Testdatenbank (.env.browsertest), nie die
# persoenliche Datenbank aus .env (docs/DATENHALTUNG.md).
$env:APP_ENV = 'browsertest'
if (-not (Test-Path (Join-Path $app '.env.browsertest'))) { throw '.env.browsertest fehlt - zuerst scripts/testdb-up.ps1 ausfuehren.' }

# Nie zwei Laeufe gleichzeitig: beide wuerden dieselbe Testdatenbank
# zuruecksetzen (vorgekommen am 22.11.2026). Belegter Port = laufender Test.
if (Get-NetTCPConnection -LocalPort 8123 -State Listen -ErrorAction SilentlyContinue) {
    throw 'Port 8123 ist belegt - laeuft bereits ein Browsertest? Abbruch, die Testdatenbank wird nicht angefasst.'
}

& $php tests/Browser/fixture.php reset
if ($LASTEXITCODE -ne 0) { throw 'Testdatenbank nicht erreichbar oder nicht die Testdatenbank.' }

npm run build | Out-Null

$server = Start-Process -FilePath $php -ArgumentList 'artisan', 'serve', '--host=127.0.0.1', '--port=8123' -PassThru -WindowStyle Hidden
try {
    for ($i = 0; $i -lt 50; $i++) {
        try { Invoke-WebRequest -UseBasicParsing "$env:BASE_URL/up" -TimeoutSec 1 | Out-Null; break } catch { Start-Sleep -Milliseconds 200 }
    }
    $failed = 0
    foreach ($test in 'reservation-widget', 'booking-flow', 'admin-restaurant', 'admin-hotel', 'responsive-vs-a', 'responsive') {
        Write-Host "`n== $test =="
        node "tests/Browser/$test.mjs"
        if ($LASTEXITCODE -ne 0) { $failed++ }
    }
    if ($failed -gt 0) { Write-Host "`n$failed Browsertest(s) mit Abweichungen."; exit 1 }
    Write-Host "`nAlle Browsertests bestanden."
} finally {
    Stop-Process -Id $server.Id -Force -ErrorAction SilentlyContinue
    # artisan serve startet eigene "php -S"-Prozesse; die bleiben sonst auf Port 8123 liegen.
    Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object { $_.CommandLine -match '127\.0\.0\.1:8123' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
}
