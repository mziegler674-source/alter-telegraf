<?php

namespace Tests\Feature\Persistence;

use App\Support\Persistence\DatabaseBackup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherung und Wiederherstellungsprobe (docs/DATENHALTUNG.md, S1-S3) mit der
 * Testdatenbank und der Probedatenbank alter_telegraf_test_mysql_restore_check.
 */
class DatabaseBackupTest extends PersistenceTestCase
{
    private const CHECK_DB = 'alter_telegraf_test_mysql_restore_check';

    private string $binary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->binary = random_bytes(512)."\n'\\\0;";
        DB::table('room_type_images')->insert(['room_type_id' => DB::table('room_types')->value('id'), 'sort_order' => 10, 'is_primary' => 1,
            'file_name' => "bild mit 'Hochkomma';\nund Zeile.png", 'content_type' => 'image/png', 'size_bytes' => strlen($this->binary), 'data' => $this->binary,
            'uploaded_at' => '2026-11-01 08:00:00.123456']);
    }

    private function checkDbTables(): int
    {
        return (int) DB::selectOne('SELECT COUNT(*) n FROM information_schema.tables WHERE table_schema = ?', [self::CHECK_DB])->n;
    }

    #[Test]
    public function sicherung_wird_durch_wiederherstellung_geprueft(): void
    {
        $result = app(DatabaseBackup::class)->create();
        $this->assertFileExists($result['file']);
        $m = $result['data'];
        $this->assertSame('alter_telegraf_test_mysql', $m['database']);
        $this->assertSame(1, $m['tables']['room_type_images']['rows']);
        $this->assertSame(DB::table('room_types')->count(), $m['tables']['room_types']['rows']);
        $this->assertSame(DB::table('migrations')->orderBy('id')->pluck('migration')->all(), $m['migrations']);
        $this->assertFalse($m['verified']);

        $sql = gzdecode((string) file_get_contents($result['file']));
        $this->assertDoesNotMatchRegularExpression('/^\s*(DROP|TRUNCATE|DELETE)/mi', $sql, 'Eine Sicherung enthaelt nie Loeschbefehle');

        $verify = app(DatabaseBackup::class)->verify($result['manifest'], self::CHECK_DB);
        $this->assertSame(['ok' => true, 'problems' => []], $verify);
        $after = DatabaseBackup::readManifest($result['manifest']);
        $this->assertTrue($after['verified']);
        $this->assertNotNull($after['verified_at']);
        $this->assertSame(0, $this->checkDbTables(), 'Probedatenbank danach wieder leer');
        $this->assertSame($result['manifest'], DatabaseBackup::latestManifest());

        // Die Anwendungsdatenbank blieb unveraendert
        $this->assertSame($this->binary, DB::table('room_type_images')->value('data'));
    }

    #[Test]
    public function veraenderte_oder_unvollstaendige_sicherung_faellt_auf(): void
    {
        $result = app(DatabaseBackup::class)->create();

        // Datei verfaelscht
        $bytes = gzdecode((string) file_get_contents($result['file']));
        file_put_contents($result['file'], gzencode(str_replace('INSERT INTO `room_types`', '-- entfernt', $bytes)));
        $v = app(DatabaseBackup::class)->verify($result['manifest'], self::CHECK_DB);
        $this->assertFalse($v['ok']);
        $this->assertStringContainsString('Pruefsumme', $v['problems'][0]);
        $this->assertFalse(DatabaseBackup::readManifest($result['manifest'])['verified']);

        // Datei passt zur Pruefsumme, aber Inhalt fehlt: Zeilen weichen ab
        $manifest = DatabaseBackup::readManifest($result['manifest']);
        $manifest['file_sha256'] = hash_file('sha256', $result['file']);
        file_put_contents($result['manifest'], json_encode($manifest));
        $v = app(DatabaseBackup::class)->verify($result['manifest'], self::CHECK_DB);
        $this->assertFalse($v['ok']);
        $this->assertTrue(collect($v['problems'])->contains(fn ($p) => str_starts_with($p, 'room_types:')));
        $this->assertSame(0, $this->checkDbTables());
    }

    #[Test]
    public function probe_nie_in_die_anwendungsdatenbank(): void
    {
        $result = app(DatabaseBackup::class)->create();
        foreach (['alter_telegraf_test_mysql', 'alter_telegraf_local', 'irgendwas'] as $target) {
            try {
                app(DatabaseBackup::class)->verify($result['manifest'], $target);
                $this->fail("Probe in {$target} nicht abgewiesen");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('_restore_check', $e->getMessage());
            }
        }
    }

    #[Test]
    public function versehentlich_eingespielte_sicherung_ersetzt_keine_daten(): void
    {
        $result = app(DatabaseBackup::class)->create();
        $first = collect(explode("\n", (string) gzdecode((string) file_get_contents($result['file']))))->first(fn ($l) => str_starts_with($l, 'CREATE TABLE'));

        try {
            DB::connection()->getPdo()->exec($first);
            $this->fail('CREATE TABLE auf bestehender Tabelle haette scheitern muessen');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('already exists', $e->getMessage());
        }
        $this->assertSame(DB::table('room_types')->count(), $result['data']['tables']['room_types']['rows']);
    }

    #[Test]
    public function befehle_sichern_und_pruefen(): void
    {
        config(['database.backup_verify_database' => self::CHECK_DB]);
        $this->artisan('betrieb:sicherung-pruefen')->expectsOutputToContain('Keine Sicherung gefunden')->assertFailed();
        $this->artisan('betrieb:sichern')->expectsOutputToContain('Gesichert:')->assertSuccessful();
        $this->artisan('betrieb:sicherung-pruefen')->expectsOutputToContain('Als geprueft vermerkt')->assertSuccessful();
        $this->artisan('betrieb:sicherung-pruefen', ['--probedatenbank' => 'alter_telegraf_test_mysql'])->assertFailed();
        $this->assertTrue(DatabaseBackup::readManifest((string) DatabaseBackup::latestManifest())['verified']);
    }
}
