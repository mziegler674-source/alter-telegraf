<?php

/**
 * Exportiert den Stand der TESTDATENBANK nach ParitySeeder in der Form,
 * die die Prisma-Abfragen der Quelle liefern (Modellname, camelCase).
 * render-pages.mjs speist damit die Seiten der Quelle - beide Seiten
 * rendern so aus exakt denselben Daten.
 *
 * Aufruf: php tests/Parity/export-seed-db.php   (aus migration/laravel-app)
 * Schreibt nur in alter_telegraf_test_mysql (DatabaseGuard, APP_ENV=testing).
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
putenv('DB_DATABASE=alter_telegraf_test_mysql');

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

Artisan::call('migrate:fresh', ['--force' => true]);
Artisan::call('db:seed', ['--class' => \Database\Seeders\ParitySeeder::class, '--force' => true]);

$tables = [
    'hotels' => 'Hotel', 'room_types' => 'RoomType', 'rooms' => 'Room', 'room_type_images' => 'RoomTypeImage',
    'room_type_amenities' => 'RoomTypeAmenity', 'amenities' => 'Amenity', 'rate_plans' => 'RatePlan', 'rate_prices' => 'RatePrice',
    'service_items' => 'ServiceItem', 'promotions' => 'Promotion', 'restaurants' => 'Restaurant', 'daily_menus' => 'DailyMenu',
    'menu_items' => 'MenuItem', 'menu_cards' => 'MenuCard', 'cancellation_policies' => 'CancellationPolicy',
];

$bool = ['active', 'visible', 'is_primary', 'mandatory', 'breakfast_included', 'card_guarantee_required', 'requires_code'];

$out = [];
foreach ($tables as $table => $model) {
    $cols = DB::getSchemaBuilder()->getColumnListing($table);
    $query = DB::table($table);
    if (in_array('sort_order', $cols, true)) {
        $query->orderBy('sort_order');
    }
    $rows = $query->orderBy('id')->get()->map(function ($row) use ($bool) {
        $r = [];
        foreach ((array) $row as $k => $v) {
            if (in_array($k, ['data', 'date_key'], true)) {
                continue;
            }
            $r[Str::camel($k)] = in_array($k, $bool, true) ? (bool) $v : $v;
        }

        return $r;
    })->all();
    $out[$model] = $rows;
}

// Stornoregeln wie .include("rules") der Quelle
foreach ($out['CancellationPolicy'] as &$p) {
    $p['rules'] = DB::table('cancellation_rules')->where('policy_id', $p['id'])->orderBy('id')->get()
        ->map(fn ($r) => ['appliesFromDaysBefore' => $r->applies_from_days_before, 'basis' => $r->basis, 'feePercent' => $r->fee_percent, 'feeAmount' => $r->fee_amount])->all();
}

file_put_contents(__DIR__.'/../Fixtures/pages/_seed-db.json', json_encode(['source' => 'ParitySeeder (Testdatenbank)', 'tables' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "Exportiert: ".implode(', ', array_map(fn ($m) => $m.'='.count($out[$m]), array_keys($out)))."\n";
