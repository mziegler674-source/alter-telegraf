<?php

namespace Tests\Feature\Persistence;

use App\Support\Persistence\DatabaseBackup;
use App\Support\Persistence\MigrationSafety;
use App\Support\Persistence\SafeMigration;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

/**
 * Sicherer Migrationsweg (docs/DATENHALTUNG.md, M1-M4): nur additive bzw.
 * gepruefte Migrationen, gepruefte Sicherung, kein Datenverlust.
 * Zusaetzliche Probe-Migrationen liegen in einem eigenen Temp-Ordner.
 */
class SafeMigrationTest extends PersistenceTestCase
{
    private string $dir;

    private string $review;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->dir = $this->tmp.'/migrations';
        $this->review = $this->tmp.'/geprueft.php';
        file_put_contents($this->review, "<?php return [];\n");
    }

    private function migration(?array $review = null): SafeMigration
    {
        if ($review !== null) {
            file_put_contents($this->review, '<?php return '.var_export($review, true).";\n");
        }

        return new SafeMigration(new MigrationSafety(app('migrator'), [database_path('migrations'), $this->dir], $this->review));
    }

    #[Test]
    public function riskante_befehle_werden_erkannt(): void
    {
        foreach ([
            'drop table `x`' => 'DROP TABLE / DROP DATABASE',
            'alter table `rooms` drop `notes`' => 'Spalte entfernen',
            'alter table `rooms` drop column notes' => 'Spalte entfernen',
            'alter table `rooms` modify `notes` int' => 'Spalte umbenennen/aendern',
            'alter table `rooms` rename column `a` to `b`' => 'Spalte umbenennen/aendern',
            'delete from `bookings`' => 'DELETE',
            'truncate table `guests`' => 'TRUNCATE',
            'update `rooms` set `notes` = null' => 'UPDATE bestehender Zeilen',
            'alter table `rooms` drop index `x`' => 'Index/Schluessel entfernen',
            'rename table `a` to `b`' => 'Tabelle umbenennen',
        ] as $sql => $label) {
            $this->assertContains($label, MigrationSafety::classify($sql), $sql);
        }
        foreach (['create table `neu` (`id` int)', 'alter table `rooms` add `wlan_code` varchar(255) null', 'alter table `rooms` add index `i`(`floor`)',
            'insert into `x` values (1)', 'alter table `a` add constraint `c` check (`n` > 0)'] as $sql) {
            $this->assertSame([], MigrationSafety::classify($sql), $sql);
        }
    }

    #[Test]
    public function bestehende_migrationen_der_anwendung_sind_additiv(): void
    {
        DB::table('migrations')->delete();
        $report = (new MigrationSafety(app('migrator')))->inspectPending();
        $this->assertCount(7, $report);
        foreach ($report as $entry) {
            $this->assertSame([], $entry['risky'], $entry['migration'].' enthaelt nicht-additive Befehle');
        }
        $this->assertNotContains('geprueft-datenerhaltend', array_column($report, 'migration'), 'Pruefliste ist keine Migration');
    }

    #[Test]
    public function additive_migration_laeuft_und_daten_bleiben(): void
    {
        $this->migrationFile($this->dir, '2099_01_01_000000_add_probe_spalte', "Schema::table('rooms', fn (Blueprint \$t) => \$t->string('probe_hinweis')->nullable());");
        $rooms = DB::table('rooms')->count();

        $plan = $this->migration()->plan(false);
        $this->assertSame(['2099_01_01_000000_add_probe_spalte'], $plan['pending']);
        $this->assertSame([], $plan['blocked']);

        $result = $this->migration()->run();
        $this->assertSame(['2099_01_01_000000_add_probe_spalte'], $result['ran']);
        $this->assertSame([], $result['shrunk']);
        $this->assertTrue(Schema::hasColumn('rooms', 'probe_hinweis'));
        $this->assertSame($rooms, DB::table('rooms')->count());
    }

    #[Test]
    public function nicht_additive_migration_wird_blockiert_bis_sie_geprueft_ist(): void
    {
        $this->migrationFile($this->dir, '2099_01_01_000001_drop_notes', "Schema::table('rooms', fn (Blueprint \$t) => \$t->dropColumn('notes'));");

        $plan = $this->migration()->plan(false);
        $this->assertCount(1, $plan['blocked']);
        $this->assertStringContainsString('Spalte entfernen', $plan['blocked'][0]);
        $this->assertTrue(Schema::hasColumn('rooms', 'notes'), 'Pruefung hat nichts ausgefuehrt (pretend)');

        $plan = $this->migration(['2099_01_01_000001_drop_notes' => 'Probe: Spalte leer, geprueft im Test'])->plan(false);
        $this->assertSame([], $plan['blocked']);
        $this->assertSame('Probe: Spalte leer, geprueft im Test', $plan['report'][0]['reviewed']);
    }

    #[Test]
    public function datenverlust_wird_nach_dem_lauf_erkannt(): void
    {
        $this->migrationFile($this->dir, '2099_01_01_000002_loescht_zeilen', "DB::table('amenities')->where('code', 'SAFE')->delete();");
        $result = $this->migration(['2099_01_01_000002_loescht_zeilen' => 'absichtlich falsch eingetragen (Test)'])->run();
        $this->assertCount(1, $result['shrunk']);
        $this->assertStringStartsWith('amenities: vorher 6, nachher 5', $result['shrunk'][0]);
    }

    #[Test]
    public function gepruefte_sicherung_ist_pflicht(): void
    {
        $this->migrationFile($this->dir, '2099_01_01_000003_add_probe', "Schema::create('probe_neu', fn (Blueprint \$t) => \$t->id());");
        config(['database.backup_verify_database' => 'alter_telegraf_test_mysql_restore_check']);

        $this->assertStringContainsString('Keine Sicherung', (string) $this->migration()->plan(true)['backup']['problem']);

        $backup = app(DatabaseBackup::class)->create();
        $this->assertStringContainsString('nicht geprueft', (string) $this->migration()->plan(true)['backup']['problem']);

        app(DatabaseBackup::class)->verify($backup['manifest'], 'alter_telegraf_test_mysql_restore_check');
        $plan = $this->migration()->plan(true);
        $this->assertTrue($plan['backup']['ok'], (string) $plan['backup']['problem']);

        // zu alt
        $m = DatabaseBackup::readManifest($backup['manifest']);
        $m['created_at'] = now('UTC')->subMinutes(500)->toIso8601ZuluString();
        file_put_contents($backup['manifest'], json_encode($m));
        $this->assertStringContainsString('Minuten alt', (string) $this->migration()->plan(true)['backup']['problem']);

        // Migrationsstand seit der Sicherung geaendert
        $m['created_at'] = now('UTC')->toIso8601ZuluString();
        file_put_contents($backup['manifest'], json_encode($m));
        DB::table('migrations')->insert(['migration' => '2099_00_00_000000_dazwischen', 'batch' => 99]);
        $this->assertStringContainsString('Migrationsstand', (string) $this->migration()->plan(true)['backup']['problem']);
    }

    #[Test]
    public function befehl_ohne_offene_migrationen_und_ohne_sicherung_nur_lokal(): void
    {
        $this->artisan('betrieb:migrieren', ['--nur-pruefen' => true])->expectsOutputToContain('Keine offenen Migrationen')->assertSuccessful();
        $this->artisan('betrieb:migrieren', ['--ohne-sicherung' => true])->expectsOutputToContain('nur fuer die persoenliche lokale Datenbank')->assertFailed();
    }
}
