<?php

namespace App\Console\Commands;

use App\Support\OperationsCheck;
use Illuminate\Console\Command;

/** Etappe 11: Betriebsbereitschaft pruefen (nur lesend, gibt keine Geheimnisse aus). */
class OperationsCheckCommand extends Command
{
    protected $signature = 'betrieb:pruefen';

    protected $description = 'Prueft Konfiguration, PHP, Datenbank, Mail, Zahlung und Dateien vor dem Go-live (nur lesend)';

    public function handle(OperationsCheck $check): int
    {
        $results = $check->run();
        $this->table(['Stufe', 'Bereich', 'Ergebnis'], $results);

        $fails = count(array_filter($results, fn ($r) => $r[0] === OperationsCheck::FAIL));
        $warns = count(array_filter($results, fn ($r) => $r[0] === OperationsCheck::WARN));

        if ($fails > 0) {
            $this->error("{$fails} Fehler, {$warns} Warnung(en) - nicht betriebsbereit.");

            return self::FAILURE;
        }

        $this->info($warns > 0 ? "Betriebsbereit mit {$warns} Warnung(en) - bitte bewusst entscheiden." : 'Betriebsbereit.');

        return self::SUCCESS;
    }
}
