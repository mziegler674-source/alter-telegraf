<?php

namespace App\Support;

use RuntimeException;

/**
 * Verbindlicher Datenbank-Schutz.
 *
 * Grundregel: Ausserhalb von APP_ENV=production darf die Anwendung
 * AUSSCHLIESSLICH mit der lokalen Testdatenbank alter_telegraf_test_mysql
 * sprechen. Alles andere bricht sofort ab - bevor eine Verbindung aufgebaut
 * wird.
 *
 * In APP_ENV=production laeuft die Anwendung normal, schemaveraendernde
 * Befehle (migrate, db:wipe, db:seed ...) verlangen dort zusaetzlich die
 * ausdrueckliche Freigabe DB_PRODUCTION_RELEASE=<exakter Datenbankname>.
 *
 * Die Pruefung ist eine reine Funktion ueber die Konfiguration und daher
 * ohne Datenbank testbar (tests/Unit/DatabaseGuardTest.php).
 */
final class DatabaseGuard
{
    public const TEST_DATABASE = 'alter_telegraf_test_mysql';

    /** Hosts, die als "dieser Rechner" gelten. */
    public const LOCAL_HOSTS = ['127.0.0.1', 'localhost', '::1'];

    /**
     * Befehle, die Schema oder Daten veraendern. Fuer sie gilt in Produktion
     * die zusaetzliche Freigabe.
     */
    public const DESTRUCTIVE_COMMANDS = [
        'migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset',
        'migrate:rollback', 'migrate:install', 'db:wipe', 'db:seed',
        // datenuebernahme:import: auch der Trockenlauf, damit eine Uebernahme
        // in die Produktion nie ohne ausdrueckliche Freigabe beginnt.
        'schema:dump', 'admin:create', 'datenuebernahme:import',
    ];

    /**
     * @param  array<string, mixed>  $connection  Eintrag aus config('database.connections.x')
     * @param  string  $environment  APP_ENV
     * @param  string|null  $command  laufender Artisan-Befehl oder null
     * @param  string|null  $productionRelease  Wert von DB_PRODUCTION_RELEASE
     *
     * @throws RuntimeException wenn die Verbindung nicht zulaessig ist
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

        if ($environment !== 'production') {
            if ($database !== self::TEST_DATABASE) {
                self::fail(sprintf(
                    "APP_ENV=%s darf nur die Testdatenbank '%s' verwenden, konfiguriert ist '%s'.",
                    $environment, self::TEST_DATABASE, $database,
                ));
            }

            if (! in_array($host, self::LOCAL_HOSTS, true)) {
                self::fail("Die Testdatenbank muss lokal laufen (127.0.0.1/localhost), konfiguriert ist '{$host}'.");
            }

            return;
        }

        // ---- Produktion ----------------------------------------------------
        if ($database === self::TEST_DATABASE) {
            self::fail('APP_ENV=production zeigt auf die Testdatenbank. Unklare Konfiguration - Abbruch.');
        }

        if ($command !== null && in_array($command, self::DESTRUCTIVE_COMMANDS, true)) {
            if ($productionRelease === null || $productionRelease !== $database) {
                self::fail(sprintf(
                    "'%s' gegen die Produktionsdatenbank verlangt die ausdrueckliche Freigabe DB_PRODUCTION_RELEASE=%s.",
                    $command, $database,
                ));
            }
        }
    }

    private static function fail(string $message): never
    {
        throw new RuntimeException('[DatabaseGuard] '.$message);
    }
}
