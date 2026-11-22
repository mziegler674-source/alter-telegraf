# Sicherung und Wiederherstellung (Etappe 11) - NUR mit der Testdatenbank.
#
#   powershell -File tests/Migration/backup-restore.ps1
#
# Kuenstlicher Bestand -> Abbild im Exportformat (Referenz) -> mysqldump wie in
# docs/HOSTING.md -> Datenbank verwerfen und neu anlegen -> Sicherung einspielen
# -> zeilen- und feldgenauer Abgleich (inkl. Binaerdaten) mit der Referenz.
$ErrorActionPreference = 'Stop'
$app = Resolve-Path (Join-Path $PSScriptRoot '..\..')
Set-Location $app
# Ausschliesslich die ruecksetzbare Testdatenbank (.env.browsertest), nie die
# persoenliche Datenbank aus .env (docs/DATENHALTUNG.md).
$env:APP_ENV = 'browsertest'
if (-not (Test-Path (Join-Path $app '.env.browsertest'))) { throw '.env.browsertest fehlt - zuerst scripts/testdb-up.ps1 ausfuehren.' }
$php = (Get-Command php -ErrorAction SilentlyContinue).Source
if (-not $php) { $php = "$env:LOCALAPPDATA\Microsoft\WinGet\Packages\PHP.PHP.NTS.8.4_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe" }
$container = 'alter-telegraf-test-mysql'
$db = 'alter_telegraf_test_mysql'
$work = Join-Path $app 'storage\framework\testing\migration'
New-Item -ItemType Directory -Force $work | Out-Null
$reference = Join-Path $work 'vor-der-sicherung.json'

function Check($ok, $text) { if (-not $ok) { throw "FEHLGESCHLAGEN: $text" }; Write-Host "  ok  $text" }

# Zugangsdaten nur aus der lokalen Testdatei (gitignored), nie ausgeben
$envFile = Get-Content (Join-Path $app 'docker\testdb\.env')
$root = (($envFile | Where-Object { $_ -match '^TESTDB_ROOT_PASSWORD=' }) -replace '^TESTDB_ROOT_PASSWORD=', '').Trim()
$user = (($envFile | Where-Object { $_ -match '^TESTDB_USER=' }) -replace '^TESTDB_USER=', '').Trim()
if (-not $root) { throw 'Root-Passwort der Testdatenbank nicht gefunden (docker/testdb/.env).' }

try {
    foreach ($f in @('reset', 'admin', 'demo-bookings', 'demo-assign', 'demo-channel')) {
        & $php tests/Browser/fixture.php $f | Out-Null; Check ($LASTEXITCODE -eq 0) "fixture $f"
    }
    # Ein Bild und eine Karte (Binaerdaten) gehoeren zum Bestand
    & $php -r "require 'vendor/autoload.php'; `$a = require 'bootstrap/app.php'; `$a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); `$t = DB::table('room_types')->value('id'); DB::table('room_type_images')->insert(['room_type_id' => `$t, 'sort_order' => 10, 'is_primary' => 1, 'file_name' => 'x.png', 'content_type' => 'image/png', 'size_bytes' => 256, 'data' => random_bytes(256), 'uploaded_at' => now()]);"
    Check ($LASTEXITCODE -eq 0) 'Binaerdaten im Bestand'
    & $php tests/Migration/mysql-side.php export $reference; Check ($LASTEXITCODE -eq 0) 'Referenzabbild vor der Sicherung'

    # Sicherung wie in docs/HOSTING.md (im Container, Datei bleibt dort)
    docker exec -e MYSQL_PWD=$root $container sh -c "mysqldump -uroot --single-transaction --hex-blob --default-character-set=utf8mb4 --no-tablespaces $db | gzip > /tmp/sicherung.sql.gz"
    Check ($LASTEXITCODE -eq 0) 'mysqldump --single-transaction --hex-blob'

    # Datenbank verwerfen und leer neu anlegen (nur die Testdatenbank)
    docker exec -e MYSQL_PWD=$root $container mysql -uroot -e "DROP DATABASE $db; CREATE DATABASE $db CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_cs; GRANT ALL ON $db.* TO '$user'@'%';"
    Check ($LASTEXITCODE -eq 0) 'Testdatenbank verworfen und leer angelegt'
    $tables = docker exec -e MYSQL_PWD=$root $container mysql -uroot -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'"
    Check ($tables.Trim() -eq '0') 'Datenbank vor dem Einspielen wirklich leer (0 Tabellen)'

    docker exec -e MYSQL_PWD=$root $container sh -c "gunzip -c /tmp/sicherung.sql.gz | mysql -uroot --default-character-set=utf8mb4 $db"
    Check ($LASTEXITCODE -eq 0) 'Sicherung eingespielt'

    & $php artisan datenuebernahme:abgleich $reference; Check ($LASTEXITCODE -eq 0) 'Wiederhergestellter Stand = Stand vor der Sicherung (alle Zeilen und Felder)'
    $coll = docker exec -e MYSQL_PWD=$root $container mysql -uroot -N -e "SELECT default_collation_name FROM information_schema.schemata WHERE schema_name='$db'"
    Check ($coll.Trim() -eq 'utf8mb4_0900_as_cs') 'Kollation erhalten'
    Write-Host "`nSicherung und Wiederherstellung: bestanden."
} finally {
    docker exec $container rm -f /tmp/sicherung.sql.gz 2>$null | Out-Null
    Remove-Item $reference -ErrorAction SilentlyContinue
}
