<?php

namespace Tests\Unit;

use App\Support\DatabaseGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class DatabaseGuardTest extends TestCase
{
    private const SAFE = [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'database' => 'alter_telegraf_test_mysql',
        'url' => null,
    ];

    #[Test]
    public function lokale_testdatenbank_ist_erlaubt(): void
    {
        foreach (['local', 'testing'] as $env) {
            DatabaseGuard::assertSafe(self::SAFE, $env, 'migrate:fresh');
            DatabaseGuard::assertSafe([...self::SAFE, 'host' => 'localhost'], $env);
        }
        $this->addToAssertionCount(1);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function unsichereVerbindungen(): array
    {
        return [
            'PostgreSQL-Treiber' => [[...self::SAFE, 'driver' => 'pgsql'], 'nicht zulaessig'],
            'SQLite-Treiber' => [[...self::SAFE, 'driver' => 'sqlite'], 'nicht zulaessig'],
            'andere Datenbank' => [[...self::SAFE, 'database' => 'alter_telegraf_dev'], 'nur die Testdatenbank'],
            'leere Datenbank' => [[...self::SAFE, 'database' => ''], 'leer'],
            'entfernter Host' => [[...self::SAFE, 'host' => 'pooled.db.prisma.io'], 'lokal laufen'],
            'DB_URL gesetzt' => [[...self::SAFE, 'url' => 'mysql://u@127.0.0.1/alter_telegraf_test_mysql'], 'DB_URL'],
            'Name nur aehnlich' => [[...self::SAFE, 'database' => 'alter_telegraf_test_mysql_copy'], 'nur die Testdatenbank'],
        ];
    }

    #[Test]
    #[DataProvider('unsichereVerbindungen')]
    public function unsichere_verbindung_bricht_ab(array $connection, string $expected): void
    {
        foreach (['local', 'testing', 'staging'] as $env) {
            try {
                DatabaseGuard::assertSafe($connection, $env);
                $this->fail("Kein Abbruch fuer APP_ENV={$env}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }

    #[Test]
    public function produktion_erlaubt_normalen_betrieb(): void
    {
        DatabaseGuard::assertSafe([...self::SAFE, 'database' => 'telegraf_prod', 'host' => 'db.hoster.example'], 'production');
        DatabaseGuard::assertSafe([...self::SAFE, 'database' => 'telegraf_prod', 'host' => 'db.hoster.example'], 'production', 'route:list');
        $this->addToAssertionCount(1);
    }

    #[Test]
    public function produktion_verlangt_freigabe_fuer_schemaaenderungen(): void
    {
        $prod = [...self::SAFE, 'database' => 'telegraf_prod', 'host' => 'db.hoster.example'];

        foreach (['migrate', 'migrate:fresh', 'db:wipe', 'db:seed', 'admin:create', 'datenuebernahme:import'] as $command) {
            foreach ([null, '', 'falscher_name'] as $release) {
                try {
                    DatabaseGuard::assertSafe($prod, 'production', $command, $release);
                    $this->fail("Kein Abbruch fuer {$command} ohne gueltige Freigabe");
                } catch (RuntimeException $e) {
                    $this->assertStringContainsString('DB_PRODUCTION_RELEASE', $e->getMessage());
                }
            }

            DatabaseGuard::assertSafe($prod, 'production', $command, 'telegraf_prod');
        }
    }

    #[Test]
    public function produktion_auf_testdatenbank_bricht_ab(): void
    {
        $this->expectException(RuntimeException::class);
        DatabaseGuard::assertSafe(self::SAFE, 'production');
    }
}
