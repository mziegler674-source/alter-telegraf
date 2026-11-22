<?php

namespace App\Support\Persistence;

use App\Support\DatabaseGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Der einzige Weg, das Schema einer dauerhaften Datenbank zu aendern
 * (`php artisan betrieb:migrieren`, docs/DATENHALTUNG.md).
 *
 * Ablauf:
 *   1. offene Migrationen ermitteln; keine -> nichts zu tun
 *   2. jede offene Migration im pretend-Modus pruefen: nur additive Befehle,
 *      alles andere nur mit Eintrag in geprueft-datenerhaltend.php
 *   3. Sicherung: in Staging/Produktion (und lokal ohne --ohne-sicherung)
 *      eine GEPRUEFTE Sicherung derselben Datenbank, nicht aelter als die
 *      erlaubte Frist und mit genau dem aktuellen Migrationsstand
 *      (leere Datenbank bei der Erstinstallation: keine Sicherung noetig)
 *   4. migrate --force ueber DatabaseGuard::runSafeMigration
 *   5. danach: keine Tabelle darf weniger Zeilen haben als vorher
 */
final class SafeMigration
{
    public const DEFAULT_MAX_BACKUP_AGE_MINUTES = 120;

    public function __construct(private readonly MigrationSafety $safety) {}

    /**
     * @return array{pending: list<string>, blocked: list<string>, report: array, backup: array{required: bool, ok: bool, manifest: ?string, problem: ?string}}
     */
    public function plan(bool $requireBackup, int $maxAgeMinutes = self::DEFAULT_MAX_BACKUP_AGE_MINUTES): array
    {
        $report = $this->safety->inspectPending();
        $blocked = [];
        foreach ($report as $entry) {
            if ($entry['risky'] !== [] && $entry['reviewed'] === null) {
                $reasons = array_unique(array_merge(...array_column($entry['risky'], 'reasons')));
                $blocked[] = "{$entry['migration']}: ".implode(', ', $reasons)
                    .' - nicht rein additiv. Erst pruefen und in database/'.MigrationSafety::REVIEW_FILE.' eintragen.';
            }
        }

        $empty = self::databaseIsEmpty();
        $backup = ['required' => $requireBackup && ! $empty && $report !== [], 'ok' => true, 'manifest' => null, 'problem' => null];
        if ($backup['required']) {
            [$backup['ok'], $backup['manifest'], $backup['problem']] = self::checkBackup($maxAgeMinutes);
        }

        return ['pending' => array_column($report, 'migration'), 'blocked' => $blocked, 'report' => $report, 'backup' => $backup];
    }

    /** @return array{0: bool, 1: ?string, 2: ?string} */
    public static function checkBackup(int $maxAgeMinutes): array
    {
        $path = DatabaseBackup::latestManifest();
        if ($path === null) {
            return [false, null, 'Keine Sicherung dieser Datenbank gefunden (php artisan betrieb:sichern).'];
        }
        $m = DatabaseBackup::readManifest($path);
        if (! $m['verified']) {
            return [false, $path, 'Die neueste Sicherung ist nicht geprueft (php artisan betrieb:sicherung-pruefen).'];
        }
        // Richtung beachten: Carbon 3 rechnet vorzeichenbehaftet.
        $age = \Carbon\CarbonImmutable::parse($m['created_at'])->diffInMinutes(now('UTC'));
        if ($age > $maxAgeMinutes) {
            return [false, $path, sprintf('Die neueste gepruefte Sicherung ist %d Minuten alt (erlaubt: %d). Bitte neu sichern und pruefen.', (int) $age, $maxAgeMinutes)];
        }
        $ran = Schema::hasTable('migrations') ? DB::table('migrations')->orderBy('id')->pluck('migration')->all() : [];
        if ($ran !== $m['migrations']) {
            return [false, $path, 'Seit der Sicherung hat sich der Migrationsstand geaendert. Bitte neu sichern und pruefen.'];
        }

        return [true, $path, null];
    }

    public static function databaseIsEmpty(): bool
    {
        return DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") === [];
    }

    /**
     * @return array{ran: list<string>, shrunk: list<string>, output: string}
     */
    public function run(): array
    {
        $before = self::rowCounts();
        $pendingBefore = $this->safety->pending();

        DatabaseGuard::runSafeMigration(fn () => Artisan::call('migrate', ['--force' => true, '--path' => $this->safety->paths(), '--realpath' => true]));
        $output = Artisan::output();

        $shrunk = [];
        foreach (self::rowCounts() as $table => $rows) {
            if (isset($before[$table]) && $rows < $before[$table]) {
                $shrunk[] = "{$table}: vorher {$before[$table]}, nachher {$rows} Zeilen";
            }
        }
        foreach (array_diff(array_keys($before), array_keys(self::rowCounts())) as $gone) {
            $shrunk[] = "{$gone}: Tabelle fehlt nach der Migration";
        }

        return ['ran' => array_values(array_diff($pendingBefore, $this->safety->pending())), 'shrunk' => $shrunk, 'output' => $output];
    }

    /** @return array<string, int> */
    public static function rowCounts(): array
    {
        $counts = [];
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            $counts[$table] = (int) DB::table($table)->count();
        }

        return $counts;
    }
}
