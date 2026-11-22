<#
.SYNOPSIS
  Baut ein Deployment-Paket (ZIP) der Laravel-Anwendung - OHNE es zu
  veroeffentlichen. Etappe 11: nur Vorbereitung, kein Deployment.

.DESCRIPTION
  - Quelle ist ausschliesslich ein COMMIT (git archive), nie der Arbeitsordner:
    .env-Dateien, Testdatenbank-Zugaenge, Exporte und nicht eingecheckte
    Dateien koennen dadurch nicht ins Paket geraten.
  - composer install --no-dev (optimierter Autoloader), Assets aus einem
    lokalen Build (public/build), da Node.js auf dem Server nicht noetig ist.
  - Ohne tests/, docker/, scripts/datenuebernahme-Exporte, node_modules.
  - Prueft das Ergebnis (keine .env, kein vendor/phpunit, Manifest vorhanden)
    und schreibt eine SHA-256-Pruefsumme daneben.

  powershell -File scripts/build-release.ps1 [-Ref HEAD] [-Out <Ordner>]
#>
param([string]$Ref = 'HEAD', [string]$Out = (Join-Path $env:TEMP 'alter-telegraf-release'))
$ErrorActionPreference = 'Stop'
$app = Resolve-Path (Join-Path $PSScriptRoot '..')
$repo = (git -C $app rev-parse --show-toplevel).Trim()
$prefix = (git -C $app rev-parse --show-prefix).Trim().TrimEnd('/')
$commit = (git -C $repo rev-parse --short=10 $Ref).Trim()
$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php) { $php = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" }
$composer = Join-Path $HOME 'bin\composer.phar'

New-Item -ItemType Directory -Force $Out | Out-Null
$stage = Join-Path $Out "stage-$commit"
if (Test-Path $stage) { Remove-Item -Recurse -Force $stage }
New-Item -ItemType Directory -Force $stage | Out-Null

Write-Host "Quelle: Commit $commit ($prefix)"
$tar = Join-Path $Out "src-$commit.tar"
git -C $repo archive --format=tar -o $tar "${Ref}:$prefix"
tar -xf $tar -C $stage
Remove-Item $tar

# Nicht ausliefern: Tests, Entwicklungs-Docker, Paritaets-Fixtures, Exportwerkzeug (laeuft beim Betreiber, nicht auf dem Server)
foreach ($p in 'tests', 'docker', 'phpunit.xml', 'scripts\datenuebernahme', 'scripts\testdb-up.ps1', 'scripts\setup-dev.ps1', 'AGENTS.md', 'CLAUDE.md', '.env.example') {
    $full = Join-Path $stage $p
    if (Test-Path $full) { Remove-Item -Recurse -Force $full }
}

Write-Host 'composer install --no-dev ...'
Push-Location $stage
try {
    & $php $composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
    if ($LASTEXITCODE -ne 0) { throw 'composer install fehlgeschlagen.' }
} finally { Pop-Location }

# Assets: lokaler Build aus demselben Stand (vorher npm run build ausfuehren)
$build = Join-Path $app 'public\build'
if (-not (Test-Path (Join-Path $build 'manifest.json'))) { throw 'public/build fehlt - zuerst npm run build.' }
Copy-Item -Recurse -Force $build (Join-Path $stage 'public\build')

# Vorlage der Produktionskonfiguration liegt bei (ohne Werte)
Copy-Item (Join-Path $app '.env.production.example') (Join-Path $stage '.env.production.example') -ErrorAction SilentlyContinue

# Pruefungen des Ergebnisses
$problems = @()
if (Get-ChildItem $stage -Recurse -Force -File | Where-Object { $_.Name -match '^\.env($|\.)' -and $_.Name -ne '.env.production.example' }) { $problems += '.env-Datei im Paket' }
if (Test-Path (Join-Path $stage 'vendor\phpunit')) { $problems += 'Entwicklungspakete im Paket (vendor/phpunit)' }
if (-not (Test-Path (Join-Path $stage 'public\build\manifest.json'))) { $problems += 'Assets fehlen' }
if (Test-Path (Join-Path $stage 'tests')) { $problems += 'tests/ im Paket' }
if ($problems) { throw ('Paket ungueltig: ' + ($problems -join ', ')) }

$zip = Join-Path $Out "alter-telegraf-laravel-$commit.zip"
if (Test-Path $zip) { Remove-Item $zip }
Compress-Archive -Path (Join-Path $stage '*') -DestinationPath $zip
$hash = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLower()
Set-Content -Path "$zip.sha256" -Value "$hash  $(Split-Path $zip -Leaf)" -Encoding ascii
Remove-Item -Recurse -Force $stage

Write-Host "Paket: $zip"
Write-Host "SHA-256: $hash"
Write-Host 'Nicht veroeffentlicht. Deployment nur nach ausdruecklicher Freigabe (docs/HOSTING.md).'
