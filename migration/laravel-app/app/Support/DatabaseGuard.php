<?php

namespace App\Support;

use RuntimeException;

/**
 * Verbindlicher Datenbank-Schutz (Datenhaltung siehe docs/DATENHALTUNG.md).
 *
 * Grundsatz seit 22.11.2026: Datenbanken bleiben bei jedem Update erhalten.
 * Es gibt genau EINE Datenbank, die zurueckgesetzt werden darf - die Test-
 * datenbank alter_telegraf_test_mysql. Alle anderen sind dauerhaft:
 *
 *   alter_telegraf_test_mysql   Tests (PHPUnit, Browser, Proben)   ruecksetzbar
 *   alter_telegraf_local        persoenliche lokale Datenbank      dauerhaft
 *   <name>_staging              Staging beim Hoster                dauerhaft
 *   <name>                      Produktion                         dauerhaft
 *
 * Regeln:
 *   1. Ruecksetzende Befehle (migrate:fresh, db:wipe, migrate:rollback ...)
 *      laufen ausschliesslich gegen die Testdatenbank. Auf jeder dauerhaften
 *      Datenbank werden sie OHNE Ausnahme abgewiesen - auch mit Freigabe.
 *   2. Schemaaenderungen auf dauerhaften Datenbanken nur ueber den sicheren
 *      Weg `php artisan betrieb:migrieren` (prueft die Migrationen auf
 *      datenveraendernde Befehle und verlangt in Staging/Produktion eine
 *      geprufte Sicherung). Ein direktes `migrate` wird abgewiesen.
 *   3. Staging und Produktion verlangen fuer schreibende Wartungsbefehle die
 *      Freigabe DB_PRODUCTION_RELEASE=<exakter Datenbankname>.
 *   4. Seeder (Testinhalte) laufen nie gegen Staging oder Produktion.
 *
 * Die Pruefung ist eine reine Funktion ueber die Konfiguration und daher
 * ohne Datenbank testbar (tests/Unit/DatabaseGuardTest.php).
 */
final class DatabaseGuard
{
    /** Einzige ruecksetzbare Datenbank. */
    public const TEST_DATABASE = 'alter_telegraf_test_mysql';

    /** Persoenliche lokale Datenbank - dauerhaft. */
    public const LOCAL_DATABASE = 'alter_telegraf_local';

    /** Namensendung der Staging-Datenbank. */
    public const STAGING_SUFFIX = '_staging';

    /** Namensendung der Datenbank fuer die Wiederherstellungsprobe einer Sicherung. */
    public const RESTORE_CHECK_SUFFIX = '_restore_check';

    /** Hosts, die als "dieser Rechner" gelten. */
    public const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    /** Umgebungen, die ausschliesslich die Testdatenbank verwenden. */
    public const TEST_ENVIRONMENTS = ['testing', 'browsertest'];

    /**
     * Befehle, die Daten loeschen bzw. das Schema neu aufbauen. NUR gegen die
     * Testdatenbank, sonst niemals.
     */
    public const RESET_COMMANDS = [
        'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback',
        'db:wipe', 'schema:dump',
    ];

    /** Schemaaenderung: auf dauerhaften Datenbanken nur ueber betrieb:migrieren. */
    public const MIGRATE_COMMAND = 'migrate';

    /** Schreibende Wartungsbefehle: in Staging/Produktion nur mit Freigabe. */
    public const RELEASE_COMMANDS = [
        'migrate', 'betrieb:migrieren', 'admin:create',
        // auch der Trockenlauf, damit eine Uebernahme nie ohne Freigabe beginnt
        'datenuebernahme:import',
    ];

    /** Befehle, die nie gegen Staging oder Produktion laufen (Testinhalte). */
    public const NEVER_IN_DEPLOYMENT = ['db:seed'];

    /** Gesetzt von betrieb:migrieren fuer genau einen migrate-Lauf. */
    private static bool $safeMigration = false;

    /** Nur fuer App\Support\Persistence\SafeMigration. */
    public static function runSafeMigration(callable $migrate): mixed
    {
        self::$safeMigration = true;
        try {
            return $migrate();
        } finally {
            self::$safeMigration = false;
        }
    }

    public static function isResettable(string $database): bool
    {
        return $database === self::TEST_DATABASE;
    }

    /**
     * @param  array<string, mixed>  $connection  Eintrag aus config('database.connections.x')
     * @param  string  $environment  APP_ENV
     * @param  string|null  $command  laufender Artisan-Befehl oder null
     * @param  string|null  $productionRelease  Wert von DB_PRODUCTION_RELEASE
     *
     * @throws RuntimeException wenn die Verbindung oder der Befehl nicht zulaessig ist
     */
    public static function assertSafe(
        array $connection,
        string $environment,
        ?string $command = null,
        ?string $productionRelease = null,
    ): void {
        $driver = (string) ($connection['driver'] ?? '');
        $database = (string) ($connection['database'] ?? '');
        $host = strtolower(trim((string) ($connection['host'] ?? '')));
        $url = trim((string) ($connection['url'] ?? ''));

        if ($driver !== 'mysql') {
            self::fail("Datenbanktreiber '{$driver}' ist nicht zulaessig. Erlaubt ist ausschliesslich mysql.");
        }

        // Eine DB_URL wuerde Host und Datenbank stillschweigend ueberschreiben.
        if ($url !== '') {
            self::fail('DB_URL ist gesetzt. Bitte DB_HOST/DB_DATABASE einzeln angeben, DB_URL leer lassen.');
        }

        if ($database === '') {
            self::fail('DB_DATABASE ist leer. Unklare Konfiguration - Abbruch.');
        }

        if (str_ends_with($database, self::RESTORE_CHECK_SUFFIX)) {
            self::fail("'{$database}' ist die Datenbank fuer Wiederherstellungsproben und nie die Datenbank der Anwendung.");
        }

        $deployed = in_array($environment, ['production', 'staging'], true);

        if (! $deployed) {
            self::assertLocal($environment, $database, $host);
        } else {
            self::assertDeployed($environment, $database);
        }

        if ($command === null) {
            return;
        }

        // ---- Regel 1: Zuruecksetzen nur auf der Testdatenbank ---------------
        if (in_array($command, self::RESET_COMMANDS, true) && ! self::isResettable($database)) {
            self::fail(sprintf(
                "'%s' loescht bzw. baut die Datenbank neu auf und ist auf der dauerhaften Datenbank '%s' NIE zulaessig - auch nicht mit Freigabe. "
                .'Ruecksetzbar ist ausschliesslich %s.',
                $command, $database, self::TEST_DATABASE,
            ));
        }

        // ---- Regel 4: keine Testinhalte in Staging/Produktion ---------------
        if ($deployed && in_array($command, self::NEVER_IN_DEPLOYMENT, true)) {
            self::fail("'{$command}' (Testinhalte) laeuft nie gegen {$environment}.");
        }

        // ---- Regel 3: Freigabe in Staging/Produktion ------------------------
        if ($deployed && in_array($command, self::RELEASE_COMMANDS, true)
            && ($productionRelease === null || $productionRelease !== $database)) {
            self::fail(sprintf(
                "'%s' gegen die Datenbank von %s verlangt die ausdrueckliche Freigabe DB_PRODUCTION_RELEASE=%s.",
                $command, $environment, $database,
            ));
        }

        // ---- Regel 2: migrate nur ueber den sicheren Weg ---------------------
        if ($command === self::MIGRATE_COMMAND && ! self::isResettable($database) && ! self::$safeMigration) {
            self::fail(sprintf(
                "Direktes 'migrate' auf der dauerhaften Datenbank '%s' ist nicht zulaessig. "
                .'Bitte php artisan betrieb:migrieren verwenden (prueft die Migrationen und die Sicherung).',
                $database,
            ));
        }
    }

    private static function assertLocal(string $environment, string $database, string $host): void
    {
        $allowed = in_array($environment, self::TEST_ENVIRONMENTS, true)
            ? [self::TEST_DATABASE]
            : [self::TEST_DATABASE, self::LOCAL_DATABASE];

        if (! in_array($database, $allowed, true)) {
            self::fail(sprintf(
                "APP_ENV=%s darf nur %s verwenden, konfiguriert ist '%s'.",
                $environment, implode(' oder ', array_map(fn ($d) => "'{$d}'", $allowed)), $database,
            ));
        }

        if (! in_array($host, self::LOCAL_HOSTS, true)) {
            self::fail("Ausserhalb von Staging/Produktion muss die Datenbank lokal laufen (127.0.0.1/localhost), konfiguriert ist '{$host}'.");
        }
    }

    private static function assertDeployed(string $environment, string $database): void
    {
        if ($database === self::TEST_DATABASE || $database === self::LOCAL_DATABASE) {
            self::fail("APP_ENV={$environment} zeigt auf die lokale Datenbank '{$database}'. Unklare Konfiguration - Abbruch.");
        }

        $isStagingName = str_ends_with($database, self::STAGING_SUFFIX);
        if ($environment === 'staging' && ! $isStagingName) {
            self::fail("APP_ENV=staging verlangt eine Datenbank mit der Endung '".self::STAGING_SUFFIX."', konfiguriert ist '{$database}'.");
        }
        if ($environment === 'production' && $isStagingName) {
            self::fail("APP_ENV=production zeigt auf die Staging-Datenbank '{$database}'. Unklare Konfiguration - Abbruch.");
        }
    }

    private static function fail(string $message): never
    {
        throw new RuntimeException('[DatabaseGuard] '.$message);
    }
}
