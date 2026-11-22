<?php

namespace App\Console\Commands;

use App\Support\DatabaseGuard;
use App\Support\Persistence\DatabaseBackup;
use Illuminate\Console\Command;

/** php artisan betrieb:sichern - Sicherung der Anwendungsdatenbank (nur lesend). */
class BackupCommand extends Command
{
    protected $signature = 'betrieb:sichern {--ordner= : Zielordner (Standard storage/app/private/sicherungen)}';

    protected $description = 'Sichert die Datenbank (stimmiger Stand, mit Pruefsummen je Tabelle; liest nur)';

    public function handle(DatabaseBackup $backup): int
    {
        $result = $backup->create($this->option('ordner') ?: null);
        $rows = array_sum(array_column($result['data']['tables'], 'rows'));
        $this->info('Gesichert: '.basename($result['file']).' ('.count($result['data']['tables'])." Tabellen, {$rows} Zeilen)");
        $this->line('Manifest: '.$result['manifest']);
        $this->line('Naechster Schritt: php artisan betrieb:sicherung-pruefen');

        return self::SUCCESS;
    }
}
