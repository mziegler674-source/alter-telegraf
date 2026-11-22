<?php

namespace Tests\Unit;

use App\Support\DatabaseGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Datenhaltung (docs/DATENHALTUNG.md): Nur die Testdatenbank ist
 * ruecksetzbar. Lokal, Staging und Produktion sind dauerhaft.
 */
class DatabaseGuardTest extends TestCase
{
    private const TEST = ['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'alter_telegraf_test_mysql', 'url' => null];

    private const LOCAL = [...self::TEST, 'database' => 'alter_telegraf_local'];

    private const PROD = [...self::TEST, 'database' => 'telegraf_prod', 'host' => 'db.hoster.example'];

    private const STAGING = [...self::TEST, 'database' => 'telegraf_staging', 'host' => 'db.hoster.example'];

    private function assertRefused(callable $fn, string $expected): void
    {
        try {
            $fn();
            $this->fail('Kein Abbruch, erwartet: '.$expected);
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($expected, $e->getMessage());
        }
    }

    #[Test]
    public function testdatenbank_darf_zurueckgesetzt_werden(): void
    {
        foreach (['local', 'testing', 'browsertest'] as $env) {
            foreach ([...DatabaseGuard::RESET_COMMANDS, 'migrate', 'db:seed', null] as $command) {
                DatabaseGuard::assertSafe(self::TEST, $env, $command);
            }
            DatabaseGuard::assertSafe([...self::TEST, 'host' => 'localhost'], $env);
        }
        $this->assertTrue(DatabaseGuard::isResettable('alter_telegraf_test_mysql'));
        $this->assertFalse(DatabaseGuard::isResettable('alter_telegraf_local'));
    }

    #[Test]
    public function persoenliche_lokale_datenbank_ist_dauerhaft(): void
    {
        DatabaseGuard::assertSafe(self::LOCAL, 'local');
        DatabaseGuard::assertSafe(self::LOCAL, 'local', 'admin:create');
        DatabaseGuard::assertSafe(self::LOCAL, 'local', 'db:seed');
        DatabaseGuard::assertSafe(self::LOCAL, 'local', 'betrieb:migrieren');

        foreach (DatabaseGuard::RESET_COMMANDS as $command) {
            $this->assertRefused(fn () => DatabaseGuard::assertSafe(self::LOCAL, 'local', $command), 'NIE zulaessig');
        }
        $this->assertRefused(fn () => DatabaseGuard::assertSafe(self::LOCAL, 'local', 'migrate'), 'betrieb:migrieren');
        // Tests duerfen sie nie sehen
        foreach (['testing', 'browsertest'] as $env) {
            $this->assertRefused(fn () => DatabaseGuard::assertSafe(self::LOCAL, $env), "nur 'alter_telegraf_test_mysql'");
        }
    }

    #[Test]
    public function migrate_auf_dauerhafter_datenbank_nur_ueber_den_sicheren_weg(): void
    {
        DatabaseGuard::runSafeMigration(fn () => DatabaseGuard::assertSafe(self::LOCAL, 'local', 'migrate'));
        DatabaseGuard::runSafeMigration(fn () => DatabaseGuard::assertSafe(self::PROD, 'production', 'migrate', 'telegraf_prod'));
        // nach dem sicheren Lauf wieder gesperrt
        $this->assertRefused(fn () => DatabaseGuard::assertSafe(self::LOCAL, 'local', 'migrate'), 'betrieb:migrieren');
        // der sichere Weg oeffnet keine Ruecksetzbefehle
        $this->assertRefused(fn () => DatabaseGuard::runSafeMigration(fn () => DatabaseGuard::assertSafe(self::PROD, 'production', 'migrate:fresh', 'telegraf_prod')), 'NIE zulaessig');
    }

    #[Test]
    public function produktion_und_staging_nie_zuruecksetzen_auch_nicht_mit_freigabe(): void
    {
        foreach ([[self::PROD, 'production', 'telegraf_prod'], [self::STAGING, 'staging', 'telegraf_staging']] as [$conn, $env, $release]) {
            foreach (DatabaseGuard::RESET_COMMANDS as $command) {
                foreach ([null, $release] as $r) {
                    $this->assertRefused(fn () => DatabaseGuard::assertSafe($conn, $env, $command, $r), 'NIE zulaessig');
                }
            }
            foreach ([null, $release] as $r) {
                $this->assertRefused(fn () => DatabaseGuard::assertSafe($conn, $env, 'db:seed', $r), 'nie gegen');
            }
        }
    }

    #[Test]
    public function produktion_und_staging_verlangen_freigabe_fuer_wartung(): void
    {
        foreach ([[self::PROD, 'production', 'telegraf_prod'], [self::STAGING, 'staging', 'telegraf_staging']] as [$conn, $env, $release]) {
            DatabaseGuard::assertSafe($conn, $env);
            DatabaseGuard::assertSafe($conn, $env, 'route:list');
            DatabaseGuard::assertSafe($conn, $env, 'betrieb:sichern');
            DatabaseGuard::assertSafe($conn, $env, 'betrieb:sicherung-pruefen');
            foreach (['betrieb:migrieren', 'admin:create', 'datenuebernahme:import'] as $command) {
                foreach ([null, '', 'falscher_name'] as $r) {
                    $this->assertRefused(fn () => DatabaseGuard::assertSafe($conn, $env, $command, $r), 'DB_PRODUCTION_RELEASE');
                }
                DatabaseGuard::assertSafe($conn, $env, $command, $release);
            }
            // migrate direkt: auch mit Freigabe nur ueber betrieb:migrieren
            $this->assertRefused(fn () => DatabaseGuard::assertSafe($conn, $env, 'migrate', $release), 'betrieb:migrieren');
        }
    }

    /** @return array<string, array{array<string, mixed>, string, string}> */
    public static function unzulaessig(): array
    {
        return [
            'PostgreSQL-Treiber' => [[...self::TEST, 'driver' => 'pgsql'], 'local', 'nicht zulaessig'],
            'SQLite-Treiber' => [[...self::TEST, 'driver' => 'sqlite'], 'local', 'nicht zulaessig'],
            'fremde lokale Datenbank' => [[...self::TEST, 'database' => 'alter_telegraf_dev'], 'local', 'darf nur'],
            'Name nur aehnlich' => [[...self::TEST, 'database' => 'alter_telegraf_test_mysql_copy'], 'local', 'darf nur'],
            'leere Datenbank' => [[...self::TEST, 'database' => ''], 'local', 'leer'],
            'entfernter Host lokal' => [[...self::TEST, 'host' => 'pooled.db.prisma.io'], 'local', 'lokal laufen'],
            'DB_URL gesetzt' => [[...self::TEST, 'url' => 'mysql://u@127.0.0.1/alter_telegraf_test_mysql'], 'local', 'DB_URL'],
            'Probedatenbank als Anwendungsdatenbank' => [[...self::TEST, 'database' => 'telegraf_restore_check'], 'production', 'Wiederherstellungsproben'],
            'Produktion auf Testdatenbank' => [self::TEST, 'production', 'lokale Datenbank'],
            'Produktion auf persoenlicher Datenbank' => [self::LOCAL, 'production', 'lokale Datenbank'],
            'Produktion auf Staging-Datenbank' => [self::STAGING, 'production', 'Staging-Datenbank'],
            'Staging ohne Endung _staging' => [self::PROD, 'staging', "Endung '_staging'"],
            'Staging auf Testdatenbank' => [self::TEST, 'staging', 'lokale Datenbank'],
        ];
    }

    #[Test]
    #[DataProvider('unzulaessig')]
    public function unzulaessige_verbindung_bricht_ab(array $connection, string $environment, string $expected): void
    {
        $this->assertRefused(fn () => DatabaseGuard::assertSafe($connection, $environment), $expected);
    }
}
