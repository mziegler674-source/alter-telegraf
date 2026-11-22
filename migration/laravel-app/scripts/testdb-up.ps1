<#
.SYNOPSIS
  Startet die isolierte MySQL-Testdatenbank alter_telegraf_test_mysql (Docker)
  und traegt die Zugangsdaten in .env und .env.testing ein.

.DESCRIPTION
  - Erzeugt beim ersten Lauf zufaellige Passwoerter in docker/testdb/.env.
    Diese Datei ist gitignored; Passwoerter werden nie ausgegeben.
  - Startet den Container alter-telegraf-test-mysql (nur 127.0.0.1:3307).
  - Setzt in .env und .env.testing ausschliesslich die DB_*-Zeilen fuer die
    Testdatenbank. Andere Zeilen bleiben unveraendert.
  - Beruehrt keine andere Datenbank.
#>
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$envDir = Join-Path $root 'docker\testdb'
$envFile = Join-Path $envDir '.env'
$compose = Join-Path $envDir 'compose.yaml'

function New-Secret([int]$bytes = 24) {
    $b = New-Object byte[] $bytes
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    # nur URL-/Shell-sichere Zeichen
    return ([Convert]::ToBase64String($b) -replace '[+/=]', '')
}

if (-not (Get-Command docker -ErrorAction SilentlyContinue)) {
    throw 'Docker ist nicht installiert oder nicht im PATH. Siehe docs/INSTALLATION.md.'
}

if (-not (Test-Path $envFile)) {
    $lines = @(
        '# Automatisch erzeugt von scripts/testdb-up.ps1 - NICHT einchecken.',
        'TESTDB_PORT=3307',
        'TESTDB_USER=telegraf_test',
        "TESTDB_PASSWORD=$(New-Secret)",
        "TESTDB_ROOT_PASSWORD=$(New-Secret)"
    )
    Set-Content -Path $envFile -Value $lines -Encoding ascii
    Write-Host 'Neue Zugangsdaten fuer die Testdatenbank erzeugt (docker/testdb/.env).'
}

$cfg = @{}
Get-Content $envFile | Where-Object { $_ -match '^[A-Z_]+=' } | ForEach-Object {
    $k, $v = $_ -split '=', 2; $cfg[$k] = $v
}

docker compose -f $compose --env-file $envFile up -d | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'docker compose up ist fehlgeschlagen.' }

Write-Host -NoNewline 'Warte auf MySQL '
$ok = $false
for ($i = 0; $i -lt 60; $i++) {
    $state = docker inspect -f '{{.State.Health.Status}}' alter-telegraf-test-mysql 2>$null
    if ($state -eq 'healthy') { $ok = $true; break }
    Write-Host -NoNewline '.'
    Start-Sleep -Seconds 2
}
Write-Host ''
if (-not $ok) { throw 'MySQL-Testcontainer wurde nicht rechtzeitig bereit.' }

# Datenbanken auf diesem lokalen Server (docs/DATENHALTUNG.md):
#   alter_telegraf_test_mysql                Tests, ruecksetzbar (legt der Container an)
#   alter_telegraf_local                     persoenliche Datenbank, DAUERHAFT
#   *_restore_check                          Probedatenbanken fuer Sicherungen
# Nur CREATE ... IF NOT EXISTS: Vorhandene Datenbanken und Daten bleiben unberuehrt.
$sql = @"
CREATE DATABASE IF NOT EXISTS alter_telegraf_local CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_cs;
CREATE DATABASE IF NOT EXISTS alter_telegraf_local_restore_check CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_cs;
CREATE DATABASE IF NOT EXISTS alter_telegraf_test_mysql_restore_check CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_cs;
GRANT ALL PRIVILEGES ON alter_telegraf_local.* TO '$($cfg['TESTDB_USER'])'@'%';
GRANT ALL PRIVILEGES ON alter_telegraf_local_restore_check.* TO '$($cfg['TESTDB_USER'])'@'%';
GRANT ALL PRIVILEGES ON alter_telegraf_test_mysql_restore_check.* TO '$($cfg['TESTDB_USER'])'@'%';
"@
docker exec -e "MYSQL_PWD=$($cfg['TESTDB_ROOT_PASSWORD'])" alter-telegraf-test-mysql mysql -uroot -e $sql
if ($LASTEXITCODE -ne 0) { throw 'Anlegen der lokalen Datenbanken ist fehlgeschlagen.' }

# Zeilen in den Umgebungsdateien setzen (nur diese Zeilen, sonst nichts).
function Set-EnvLines([string]$target, [System.Collections.IDictionary]$lines) {
    $content = @(Get-Content $target)
    foreach ($key in $lines.Keys) {
        $line = "$key=$($lines[$key])"
        if ($content -match "^#?\s*$key=") {
            $content = $content -replace "^#?\s*$key=.*$", $line
        } else {
            $content += $line
        }
    }
    Set-Content -Path $target -Value $content -Encoding utf8
}

function Merge-Lines($a, $b) { $m = [ordered]@{}; foreach ($k in $a.Keys) { $m[$k] = $a[$k] }; foreach ($k in $b.Keys) { $m[$k] = $b[$k] }; return $m }

$common = [ordered]@{
    'DB_CONNECTION' = 'mysql'
    'DB_HOST'       = '127.0.0.1'
    'DB_PORT'       = $cfg['TESTDB_PORT']
    'DB_USERNAME'   = $cfg['TESTDB_USER']
    'DB_PASSWORD'   = $cfg['TESTDB_PASSWORD']
}

# .env: die persoenliche, DAUERHAFTE Datenbank (php artisan serve, Ihre Arbeit).
# Ein bewusst anderer Eintrag als die Testdatenbank wird nicht ueberschrieben.
$envPath = Join-Path $root '.env'
if (-not (Test-Path $envPath)) { Copy-Item (Join-Path $root '.env.example') $envPath }
$current = ((Get-Content $envPath) | Where-Object { $_ -match '^DB_DATABASE=' }) -replace '^DB_DATABASE=', ''
$localDb = if ($current -and $current -ne 'alter_telegraf_test_mysql') { $current } else { 'alter_telegraf_local' }
Set-EnvLines $envPath (Merge-Lines $common ([ordered]@{ 'DB_DATABASE' = $localDb; 'BACKUP_VERIFY_DATABASE' = "${localDb}_restore_check" }))

# .env.testing: PHPUnit, ausschliesslich die Testdatenbank.
$testingPath = Join-Path $root '.env.testing'
if (-not (Test-Path $testingPath)) { Copy-Item (Join-Path $root '.env.testing.example') $testingPath }
Set-EnvLines $testingPath (Merge-Lines $common ([ordered]@{ 'DB_DATABASE' = 'alter_telegraf_test_mysql'; 'BACKUP_VERIFY_DATABASE' = 'alter_telegraf_test_mysql_restore_check' }))

# .env.browsertest: Browsertests und Proben (APP_ENV=browsertest), ausschliesslich
# die Testdatenbank. Wird bei jedem Lauf aus .env neu erzeugt.
$browserPath = Join-Path $root '.env.browsertest'
Copy-Item $envPath $browserPath -Force
Set-EnvLines $browserPath (Merge-Lines $common ([ordered]@{
    'APP_ENV' = 'browsertest'; 'DB_DATABASE' = 'alter_telegraf_test_mysql'
    'BACKUP_VERIFY_DATABASE' = 'alter_telegraf_test_mysql_restore_check'; 'MAIL_MAILER' = 'log'
}))

Write-Host "Lokaler MySQL-Server bereit: 127.0.0.1:$($cfg['TESTDB_PORT'])"
Write-Host "  .env              -> $localDb (dauerhaft, wird nie zurueckgesetzt)"
Write-Host '  .env.testing      -> alter_telegraf_test_mysql (PHPUnit, ruecksetzbar)'
Write-Host '  .env.browsertest  -> alter_telegraf_test_mysql (Browsertests/Proben, ruecksetzbar)'
Write-Host 'Zugangsdaten stehen in diesen Dateien (gitignored).'
