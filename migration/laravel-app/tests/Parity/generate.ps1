<#
.SYNOPSIS
  Erzeugt die Paritaets-Fixtures aus den TypeScript-Funktionen der
  Next.js-Anwendung (A @ acb5aae) neu.

.DESCRIPTION
  Nur fuer die Entwicklung. Braucht Node.js >= 22.18 und die node_modules
  des uebergeordneten Arbeitsverzeichnisses (temporal-polyfill).
  Beruehrt keine Datenbank: @/prisma/db ist ein Platzhalter, der abbricht.
  AUTH_SECRET wird nur gesetzt, weil lib/auth.ts beim Laden einen Wert
  verlangt; signiert wird damit nichts.
#>
$ErrorActionPreference = 'Stop'
$dir = Join-Path $PSScriptRoot 'node'
$env:AUTH_SECRET = 'nur-paritaetstest-kein-geheimnis'
try {
    Push-Location $dir
    node --no-warnings --experimental-transform-types --import ./register.mjs ./generate-fixtures.mjs
    if ($LASTEXITCODE -ne 0) { throw "Fixture-Erzeugung fehlgeschlagen ($LASTEXITCODE)." }
    node --no-warnings --experimental-transform-types --import ./register.mjs ./generate-mail-fixtures.mjs
    if ($LASTEXITCODE -ne 0) { throw "Mail-Fixtures fehlgeschlagen ($LASTEXITCODE)." }
    node --no-warnings --experimental-transform-types --import ./register.mjs ./generate-admin-fixtures.mjs
    if ($LASTEXITCODE -ne 0) { throw "Admin-Fixtures fehlgeschlagen ($LASTEXITCODE)." }
} finally {
    Pop-Location
    Remove-Item Env:AUTH_SECRET -ErrorAction SilentlyContinue
}
