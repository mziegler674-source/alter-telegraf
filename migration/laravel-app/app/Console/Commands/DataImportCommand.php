<?php

namespace App\Console\Commands;

use App\Services\Migration\DataImport;
use App\Services\Migration\ImportMismatch;
use Illuminate\Console\Command;

/**
 * Etappe 10: Uebernahme eines PostgreSQL-Exports nach MySQL.
 *
 *   php artisan datenuebernahme:import export.json              Trockenlauf (Standard, schreibt nichts)
 *   php artisan datenuebernahme:import export.json --ausfuehren  in die leere Zieldatenbank uebernehmen
 *   php artisan datenuebernahme:abgleich export.json            zeilengenauer Abgleich danach
 *
 * Die Zieldatenbank bestimmt allein die Verbindung (DatabaseGuard: ausserhalb
 * der Produktion nur die Testdatenbank). Eine Uebernahme in die Produktion
 * ist ein eigener, ausdruecklich freizugebender Schritt.
 */
class DataImportCommand extends Command
{
    protected $signature = 'datenuebernahme:import {datei : Export aus scripts/datenuebernahme/export-postgres.mjs} {--ausfuehren : wirklich schreiben (sonst Trockenlauf)}';

    protected $description = 'Datenuebernahme PostgreSQL -> MySQL (Standard: Trockenlauf)';

    public function handle(DataImport $import): int
    {
        $export = self::read((string) $this->argument('datei'));
        if ($export === null) {
            $this->error('Datei nicht lesbar oder kein gueltiges JSON.');

            return self::FAILURE;
        }

        $execute = (bool) $this->option('ausfuehren');
        $database = config('database.connections.'.config('database.default').'.database');
        $this->line("Ziel: Datenbank {$database}".($execute ? ' - SCHREIBEN' : ' - Trockenlauf, es wird nichts geschrieben'));
        $this->line('Contract-Marker der Quelle: '.json_encode($export['marker'] ?? null, JSON_UNESCAPED_SLASHES));

        try {
            $result = $import->run($export, $execute);
        } catch (ImportMismatch $e) {
            $this->error('Abgleich fehlgeschlagen - nichts uebernommen (Rollback):');
            foreach ($e->problems as $p) {
                $this->line("  - {$p}");
            }

            return self::FAILURE;
        }

        $this->table(['Tabelle der Quelle', 'Zeilen', 'laut Export'], collect($result['report'])->map(fn ($r, $t) => [$t, $r['rows'], $r['expected'] ?? '–'])->values()->all());
        if ($result['sums'] !== []) {
            $this->table(['Summe', 'Quelle', 'MySQL'], collect($result['sums'])->map(fn ($s, $k) => [$k, $s['source'] ?? '–', $s['target'] ?? '(Trockenlauf)'])->values()->all());
        }

        if (! $result['ok']) {
            $this->error('Probleme gefunden - nichts geschrieben:');
            foreach ($result['problems'] as $p) {
                $this->line("  - {$p}");
            }

            return self::FAILURE;
        }

        $this->info($result['executed'] ? 'Uebernommen und abgeglichen (Anzahlen, Summen, Beziehungen).' : 'Trockenlauf ohne Probleme. Zum Schreiben --ausfuehren angeben.');

        return self::SUCCESS;
    }

    public static function read(string $file): ?array
    {
        if (! is_file($file) || ! is_readable($file)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }
}
