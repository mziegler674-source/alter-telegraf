<?php

namespace Tests\Support;

use App\Services\Migration\DataImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Nur fuer Tests: erzeugt aus der MySQL-TESTdatenbank eine Datei im Format
 * von scripts/datenuebernahme/export-postgres.mjs ("alter-telegraf-export@1"):
 * Tabellen- und Feldnamen der Quelle, Zeitpunkte als ISO in UTC, Binaerdaten
 * base64, JSON als Wert, Wahrheitswerte als bool, Pruefwerte wie der Export.
 * Damit laesst sich der Importer ohne PostgreSQL vollstaendig pruefen.
 */
final class ExportFromMysql
{
    public static function build(): array
    {
        $export = ['format' => DataImport::FORMAT, 'createdAt' => now('UTC')->toIso8601ZuluString(), 'marker' => [['contract' => 'test-81680afa']], 'tables' => [], 'checks' => ['counts' => [], 'sums' => []]];

        foreach (DataImport::TABLES as $source => $table) {
            $columns = collect(Schema::getColumns($table))->reject(fn ($c) => $c['generation'] !== null)->mapWithKeys(fn ($c) => [$c['name'] => strtolower($c['type_name'])])->all();
            $rows = DB::table($table)->orderBy(array_key_first($columns))->get(array_keys($columns));

            $export['tables'][$source] = $rows->map(function ($row) use ($columns) {
                $out = [];
                foreach ($columns as $column => $type) {
                    $v = $row->{$column};
                    $out[Str::camel($column)] = match (true) {
                        $v === null => null,
                        in_array($type, ['blob', 'mediumblob', 'longblob'], true) => ['$base64' => base64_encode($v)],
                        $type === 'json' => json_decode($v, true),
                        $type === 'tinyint' => (bool) $v,
                        in_array($type, ['int', 'bigint', 'smallint'], true) => (int) $v,
                        // wie PostgreSQL in einer UTC-Sitzung: Mikrosekunden, Offset +00
                        $type === 'datetime' => (new \DateTimeImmutable($v, new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u').'+00',
                        default => $v,
                    };
                }

                return $out;
            })->all();

            $export['checks']['counts'][$source] = $rows->count();
            foreach (DataImport::SUMS[$source] ?? [] as $field) {
                $export['checks']['sums']["{$source}.{$field}"] = (string) DB::table($table)->selectRaw('COALESCE(SUM(`'.Str::snake($field).'`), 0) AS s')->value('s');
            }
        }

        return $export;
    }

    /** Alle Fachdaten loeschen (Kinder vor Eltern), Schema bleibt. */
    public static function wipe(): void
    {
        foreach (array_reverse(DataImport::TABLES) as $table) {
            DB::table($table)->delete();
        }
    }
}
