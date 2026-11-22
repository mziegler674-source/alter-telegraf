<?php

namespace Tests\Feature\Persistence;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Gemeinsame Grundlage der Datenhaltungs-Tests. Sie arbeiten bewusst OHNE
 * RefreshDatabase: Sicherung und Migration brauchen echte, festgeschriebene
 * Transaktionen. Deshalb wird die (ruecksetzbare) Testdatenbank vor und nach
 * jedem Test neu aufgebaut, damit nachfolgende Tests leer beginnen.
 */
abstract class PersistenceTestCase extends TestCase
{
    protected string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->tmp = storage_path('framework/testing/persistence-'.bin2hex(random_bytes(4)));
        mkdir($this->tmp, 0777, true);
        config(['database.backup_directory' => $this->tmp.'/sicherungen']);
    }

    protected function tearDown(): void
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->removeDir($this->tmp);
        parent::tearDown();
    }

    protected function migrationFile(string $dir, string $name, string $up): void
    {
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents("{$dir}/{$name}.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\DB;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        {$up}\n    }\n};\n");
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
