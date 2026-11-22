<?php

/**
 * MySQL-Seite des Ende-zu-Ende-Tests der Datenuebernahme (Etappe 10) -
 * NUR Testdatenbank, nur kuenstliche Daten.
 *
 *   php tests/Migration/mysql-side.php export <datei>   Testbestand im Exportformat der Quelle
 *   php tests/Migration/mysql-side.php wipe            alle Fachdaten loeschen (Schema bleibt)
 *
 * Import und Abgleich laufen ueber die echten Befehle
 * (datenuebernahme:import / datenuebernahme:abgleich).
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\Support\ExportFromMysql;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::selectOne('select database() as d')->d !== 'alter_telegraf_test_mysql') {
    fwrite(STDERR, "ABBRUCH: nicht die Testdatenbank.\n");
    exit(1);
}

switch ($argv[1] ?? '') {
    case 'export':
        file_put_contents($argv[2], json_encode(ExportFromMysql::build(), JSON_UNESCAPED_UNICODE));
        break;
    case 'wipe':
        ExportFromMysql::wipe();
        break;
    default:
        fwrite(STDERR, "Unbekannter Befehl.\n");
        exit(1);
}
