<?php

/**
 * Ein einzelner Buchungsversuch in einem EIGENEN PHP-Prozess mit EIGENER
 * Datenbankverbindung - fuer die Nebenlaeufigkeitstests
 * (tests/Feature/Hotel/ConcurrentBookingTest.php).
 *
 * Aufruf: php book-worker.php <payload.json> <startsignal-datei>
 *
 * Wartet, bis die Startsignal-Datei existiert (alle Prozesse starten im
 * selben Moment), bucht ueber den echten BookingService und schreibt das
 * Ergebnis als JSON auf STDOUT.
 *
 * Laeuft mit APP_ENV=testing gegen alter_telegraf_test_mysql; der
 * DatabaseGuard bricht bei jeder anderen Datenbank ab.
 */

use App\Exceptions\HttpError;
use App\Services\Hotel\BookingService;
use Illuminate\Contracts\Console\Kernel;

[$script, $payloadFile, $startSignal] = $argv + [null, null, null];

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$payload = json_decode((string) file_get_contents($payloadFile), true);

// Verbindung VOR dem Start aufbauen, damit alle Prozesse wirklich
// gleichzeitig an der Sperre ankommen.
Illuminate\Support\Facades\DB::select('SELECT 1');
touch($payloadFile.'.ready');

$deadline = microtime(true) + 30;
while (! file_exists($startSignal)) {
    if (microtime(true) > $deadline) {
        fwrite(STDOUT, json_encode(['ok' => false, 'status' => 0, 'error' => 'Startsignal fehlt']));
        exit(2);
    }
    usleep(500);
}

$started = microtime(true);

try {
    $result = $app->make(BookingService::class)->create($payload);
    $out = ['ok' => true, 'status' => 201, 'bookingNumber' => $result['bookingNumber'], 'duplicate' => $result['duplicate']];
} catch (HttpError $e) {
    $out = ['ok' => false, 'status' => $e->status, 'error' => $e->getMessage()];
} catch (Throwable $e) {
    $out = ['ok' => false, 'status' => 500, 'error' => get_class($e).': '.$e->getMessage()];
}

$out['seconds'] = round(microtime(true) - $started, 3);
fwrite(STDOUT, json_encode($out, JSON_UNESCAPED_UNICODE));
