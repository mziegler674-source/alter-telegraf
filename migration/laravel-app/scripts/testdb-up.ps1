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

# DB_*-Zeilen in .env und .env.testing setzen (nur diese Zeilen).
$dbLines = [ordered]@{
    'DB_CONNECTION' = 'mysql'
    'DB_HOST'       = '127.0.0.1'
    'DB_PORT'       = $cfg['TESTDB_PORT']
    'DB_DATABASE'   = 'alter_telegraf_test_mysql'
    'DB_USERNAME'   = $cfg['TESTDB_USER']
    'DB_PASSWORD'   = $cfg['TESTDB_PASSWORD']
}

foreach ($name in '.env', '.env.testing') {
    $target = Join-Path $root $name
    if (-not (Test-Path $target)) {
        $template = if ($name -eq '.env.testing') { '.env.testing.example' } else { '.env.example' }
        Copy-Item (Join-Path $root $template) $target
    }
    $content = Get-Content $target
    foreach ($key in $dbLines.Keys) {
        $line = "$key=$($dbLines[$key])"
        if ($content -match "^#?\s*$key=") {
            $content = $content -replace "^#?\s*$key=.*$", $line
        } else {
            $content += $line
        }
    }
    Set-Content -Path $target -Value $content -Encoding utf8
}

Write-Host 'Testdatenbank bereit: 127.0.0.1:' -NoNewline
Write-Host "$($cfg['TESTDB_PORT']) / alter_telegraf_test_mysql"
Write-Host 'Zugangsdaten stehen in .env und .env.testing (gitignored).'
