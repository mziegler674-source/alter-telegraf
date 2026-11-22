<?php

namespace App\Console\Commands;

use App\Support\DatabaseGuard;
use App\Support\Persistence\SafeMigration;
use Illuminate\Console\Command;

/**
 * Einziger Weg fuer Schemaaenderungen an dauerhaften Datenbanken
 * (lokal, Staging, Produktion). Siehe docs/DATENHALTUNG.md.
 *
 *   php artisan betrieb:migrieren --nur-pruefen     zeigt Plan, aendert nichts
 *   php artisan betrieb:migrieren                   fuehrt aus (nach allen Pruefungen)
 *   php artisan betrieb:migrieren --ohne-sicherung  nur lokal (alter_telegraf_local)
 */
class SafeMigrateCommand extends Command
{
    protected $signature = 'betrieb:migrieren
        {--nur-pruefen : Nur pruefen und anzeigen, nichts aendern}
        {--ohne-sicherung : Nur fuer die persoenliche lokale Datenbank: ohne gepruefte Sicherung}
        {--sicherung-max-minuten= : Hoechstalter der geprueften Sicherung (Standard 120)}';

    protected $description = 'Schemaaenderung einer dauerhaften Datenbank: nur additive bzw. gepruefte Migrationen, mit geprufter Sicherung';

    public function handle(SafeMigration $migration): int
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        $deployed = app()->environment(['production', 'staging']);

        if ($this->option('ohne-sicherung') && ($deployed || $database !== DatabaseGuard::LOCAL_DATABASE)) {
            $this->error('--ohne-sicherung ist nur fuer die persoenliche lokale Datenbank '.DatabaseGuard::LOCAL_DATABASE.' erlaubt.');

            return self::FAILURE;
        }

        $requireBackup = ! DatabaseGuard::isResettable($database) && ! $this->option('ohne-sicherung');
        $maxAge = (int) ($this->option('sicherung-max-minuten') ?: SafeMigration::DEFAULT_MAX_BACKUP_AGE_MINUTES);
        $plan = $migration->plan($requireBackup, $maxAge);

        $this->line("Datenbank: {$database} (".app()->environment().')');
        if ($plan['pending'] === []) {
            $this->info('Keine offenen Migrationen - nichts zu tun.');

            return self::SUCCESS;
        }

        $this->table(['Offene Migration', 'Pruefung'], array_map(fn ($e) => [
            $e['migration'],
            $e['risky'] === [] ? 'rein additiv' : ($e['reviewed'] !== null ? 'geprueft: '.$e['reviewed'] : 'NICHT ADDITIV - blockiert'),
        ], $plan['report']));

        $ok = true;
        foreach ($plan['blocked'] as $reason) {
            $this->error($reason);
            $ok = false;
        }
        if ($plan['backup']['required']) {
            if ($plan['backup']['ok']) {
                $this->info('Gepruefte Sicherung: '.basename((string) $plan['backup']['manifest']));
            } else {
                $this->error((string) $plan['backup']['problem']);
                $ok = false;
            }
        } elseif (! DatabaseGuard::isResettable($database)) {
            $this->warn(SafeMigration::databaseIsEmpty() ? 'Leere Datenbank (Erstinstallation): keine Sicherung noetig.' : 'Ohne Sicherung (nur lokal erlaubt).');
        }

        if (! $ok) {
            $this->error('Abbruch - es wurde nichts geaendert.');

            return self::FAILURE;
        }
        if ($this->option('nur-pruefen')) {
            $this->info('Pruefung bestanden. Nichts geaendert (--nur-pruefen).');

            return self::SUCCESS;
        }

        $result = $migration->run();
        $this->line(trim($result['output']));
        if ($result['shrunk'] !== []) {
            foreach ($result['shrunk'] as $s) {
                $this->error("Datenverlust erkannt: {$s}");
            }
            $this->error('Bitte sofort die gepruefte Sicherung pruefen bzw. einspielen: '.basename((string) $plan['backup']['manifest']));

            return self::FAILURE;
        }

        $this->info(count($result['ran']).' Migration(en) ausgefuehrt. Keine Tabelle hat Zeilen verloren.');

        return self::SUCCESS;
    }
}
