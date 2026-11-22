<?php

namespace App\Console\Commands;

use App\Services\Migration\DataImport;
use Illuminate\Console\Command;

/** Etappe 10: zeilengenauer Abgleich eines Exports mit der MySQL-Datenbank (nur lesend). */
class DataCompareCommand extends Command
{
    protected $signature = 'datenuebernahme:abgleich {datei : Export aus scripts/datenuebernahme/export-postgres.mjs}';

    protected $description = 'Vergleicht jede Zeile und jedes Feld des Exports mit MySQL (nur lesend)';

    public function handle(DataImport $import): int
    {
        $export = DataImportCommand::read((string) $this->argument('datei'));
        if ($export === null) {
            $this->error('Datei nicht lesbar oder kein gueltiges JSON.');

            return self::FAILURE;
        }

        $problems = $import->compare($export);
        if ($problems !== []) {
            $this->error(count($problems).' Abweichung(en):');
            foreach ($problems as $p) {
                $this->line("  - {$p}");
            }

            return self::FAILURE;
        }

        $this->info('Alle Zeilen und Felder stimmen mit dem Export ueberein.');

        return self::SUCCESS;
    }
}
