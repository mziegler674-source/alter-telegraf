<?php

namespace App\Console\Commands;

use App\Support\DatabaseGuard;
use App\Support\Persistence\DatabaseBackup;
use Illuminate\Console\Command;

/**
 * php artisan betrieb:sicherung-pruefen [manifest]
 *
 * Spielt die (neueste) Sicherung in die Probedatenbank BACKUP_VERIFY_DATABASE
 * (Endung _restore_check) ein und vergleicht Zeilen und Pruefsummen. Die
 * Anwendungsdatenbank wird dabei nur gelesen, nie veraendert.
 */
class BackupVerifyCommand extends Command
{
    protected $signature = 'betrieb:sicherung-pruefen {manifest? : Manifest der Sicherung (Standard: neueste)} {--probedatenbank= : Standard BACKUP_VERIFY_DATABASE}';

    protected $description = 'Prueft eine Sicherung durch Wiederherstellung in eine eigene Probedatenbank';

    public function handle(DatabaseBackup $backup): int
    {
        $manifest = $this->argument('manifest') ?: DatabaseBackup::latestManifest();
        if ($manifest === null || ! is_file($manifest)) {
            $this->error('Keine Sicherung gefunden. Zuerst php artisan betrieb:sichern.');

            return self::FAILURE;
        }
        $target = (string) ($this->option('probedatenbank') ?: config('database.backup_verify_database'));
        if ($target === '' || ! str_ends_with($target, DatabaseGuard::RESTORE_CHECK_SUFFIX)) {
            $this->error('Probedatenbank fehlt oder endet nicht auf '.DatabaseGuard::RESTORE_CHECK_SUFFIX.' (BACKUP_VERIFY_DATABASE).');

            return self::FAILURE;
        }

        $result = $backup->verify($manifest, $target);
        if (! $result['ok']) {
            foreach ($result['problems'] as $p) {
                $this->error($p);
            }
            $this->error('Sicherung NICHT wiederherstellbar - nicht als geprueft vermerkt.');

            return self::FAILURE;
        }

        $this->info('Sicherung wiederhergestellt und gleich (alle Tabellen, Zeilen und Pruefsummen). Als geprueft vermerkt: '.basename($manifest));
        $this->line("Probedatenbank {$target} wurde wieder geleert.");

        return self::SUCCESS;
    }
}
