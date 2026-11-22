<?php

namespace App\Support\Persistence;

use App\Support\DatabaseGuard;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Sicherung und Wiederherstellungsprobe der Anwendungsdatenbank
 * (docs/DATENHALTUNG.md, Regel S1-S3). Reines PHP, braucht kein mysqldump.
 *
 * Sicherung (create):
 *   - ein in sich stimmiger Stand (START TRANSACTION WITH CONSISTENT SNAPSHOT)
 *   - je Tabelle CREATE TABLE und INSERTs, Binaerdaten hexadezimal
 *   - enthaelt bewusst KEIN "DROP TABLE": Versehentlich in eine bestehende
 *     Datenbank eingespielt, bricht sie ab, statt Daten zu ersetzen
 *   - daneben ein Manifest: je Tabelle Zeilenzahl und SHA-256 ueber alle
 *     Zeilen (nach Primaerschluessel), Stand der Migrationen, Pruefsumme der Datei
 *
 * Probe (verify):
 *   - spielt die Sicherung in eine EIGENE Datenbank <name>_restore_check ein
 *     (nie in die Anwendungsdatenbank), rechnet Zeilenzahlen und SHA-256 dort
 *     nach und vergleicht mit dem Manifest
 *   - raeumt die Probedatenbank danach wieder leer (keine zweite Kopie
 *     personenbezogener Daten)
 *   - vermerkt das Ergebnis im Manifest; erst dann gilt die Sicherung als
 *     geprueft und erlaubt `betrieb:migrieren`
 */
final class DatabaseBackup
{
    public const FORMAT = 'alter-telegraf-sicherung@1';

    public static function directory(): string
    {
        return (string) (config('database.backup_directory') ?: storage_path('app/private/sicherungen'));
    }

    /** @return array{file: string, manifest: string, data: array} */
    public function create(?string $directory = null): array
    {
        $directory ??= self::directory();
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException("Sicherungsordner nicht anlegbar: {$directory}");
        }

        $pdo = DB::connection()->getPdo();
        $database = (string) DB::connection()->getDatabaseName();
        $stamp = now('UTC')->format('Ymd\THis\Z');
        $file = "{$directory}/sicherung-{$database}-{$stamp}.sql.gz";
        $tmp = $file.'.tmp';

        $gz = gzopen($tmp, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("Sicherungsdatei nicht schreibbar: {$tmp}");
        }

        $tables = [];
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            gzwrite($gz, '-- '.self::FORMAT." {$database} {$stamp} (enthaelt keine Loeschbefehle)\n");
            gzwrite($gz, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET time_zone='+00:00';\n");
            foreach (self::tableNames($pdo) as $table) {
                $create = (string) $pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM)[1];
                gzwrite($gz, str_replace(["\r\n", "\n"], ' ', $create).";\n");
                $tables[$table] = $this->dumpRows($pdo, $table, $gz);
            }
            gzwrite($gz, "SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
            $migrations = in_array('migrations', array_keys($tables), true)
                ? $pdo->query('SELECT migration FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)
                : [];
        } finally {
            $pdo->exec('COMMIT');
            gzclose($gz);
        }
        rename($tmp, $file);
        @chmod($file, 0600);

        $data = [
            'format' => self::FORMAT,
            'database' => $database,
            'created_at' => now('UTC')->toIso8601ZuluString(),
            'file' => basename($file),
            'file_sha256' => hash_file('sha256', $file),
            'migrations' => array_values($migrations),
            'tables' => $tables,
            'verified' => false,
            'verified_at' => null,
            'verify_database' => null,
        ];
        $manifest = self::manifestPath($file);
        self::writeManifest($manifest, $data);

        return ['file' => $file, 'manifest' => $manifest, 'data' => $data];
    }

    /**
     * @return array{ok: bool, problems: list<string>}
     */
    public function verify(string $manifestPath, string $restoreDatabase): array
    {
        $manifest = self::readManifest($manifestPath);
        $file = dirname($manifestPath).'/'.$manifest['file'];
        $live = (string) DB::connection()->getDatabaseName();

        if (! str_ends_with($restoreDatabase, DatabaseGuard::RESTORE_CHECK_SUFFIX) || $restoreDatabase === $live) {
            throw new RuntimeException("Probedatenbank muss auf '".DatabaseGuard::RESTORE_CHECK_SUFFIX."' enden und darf nicht die Anwendungsdatenbank sein (angegeben: '{$restoreDatabase}').");
        }
        if (! is_file($file) || hash_file('sha256', $file) !== $manifest['file_sha256']) {
            return ['ok' => false, 'problems' => ['Sicherungsdatei fehlt oder ihre Pruefsumme stimmt nicht.']];
        }

        $pdo = self::connectTo($restoreDatabase);
        $problems = [];
        try {
            self::emptyDatabase($pdo, $restoreDatabase);
            $gz = gzopen($file, 'rb');
            $line = 0;
            while (($statement = gzgets($gz)) !== false) {
                $line++;
                $statement = rtrim($statement, "\r\n");
                if ($statement === '' || str_starts_with($statement, '--')) {
                    continue;
                }
                $pdo->exec($statement);
            }
            gzclose($gz);

            foreach ($manifest['tables'] as $table => $expected) {
                $got = self::tableDigest($pdo, $table);
                if ($got['rows'] !== $expected['rows']) {
                    $problems[] = "{$table}: {$got['rows']} Zeilen wiederhergestellt, gesichert {$expected['rows']}.";
                } elseif ($got['sha256'] !== $expected['sha256']) {
                    $problems[] = "{$table}: Inhalt weicht ab (SHA-256).";
                }
            }
            $extra = array_diff(self::tableNames($pdo), array_keys($manifest['tables']));
            foreach ($extra as $table) {
                $problems[] = "{$table}: nach der Wiederherstellung vorhanden, aber nicht im Manifest.";
            }
        } catch (\Throwable $e) {
            $problems[] = 'Wiederherstellung fehlgeschlagen: '.$e->getMessage();
        } finally {
            // Keine zweite Kopie personenbezogener Daten liegen lassen.
            try {
                self::emptyDatabase($pdo, $restoreDatabase);
            } catch (\Throwable) {
                $problems[] = "Probedatenbank {$restoreDatabase} konnte nicht geleert werden - bitte von Hand leeren.";
            }
        }

        $manifest['verified'] = $problems === [];
        $manifest['verified_at'] = $problems === [] ? now('UTC')->toIso8601ZuluString() : null;
        $manifest['verify_database'] = $restoreDatabase;
        $manifest['verify_problems'] = $problems;
        self::writeManifest($manifestPath, $manifest);

        return ['ok' => $problems === [], 'problems' => $problems];
    }

    /** Neueste Sicherung der aktuellen Datenbank (Manifestpfad) oder null. */
    public static function latestManifest(?string $directory = null): ?string
    {
        $database = (string) DB::connection()->getDatabaseName();
        $files = glob(($directory ?? self::directory())."/sicherung-{$database}-*.json") ?: [];
        sort($files);

        return $files === [] ? null : end($files);
    }

    public static function readManifest(string $path): array
    {
        $data = json_decode((string) @file_get_contents($path), true);
        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            throw new RuntimeException("Kein gueltiges Sicherungs-Manifest: {$path}");
        }

        return $data;
    }

    public static function manifestPath(string $file): string
    {
        return preg_replace('/\.sql\.gz$/', '.json', $file);
    }

    /** Zeilenzahl und SHA-256 je Tabelle der aktuellen Datenbank (fuer den Vergleich nach einer Migration). */
    public static function liveDigest(string $table): array
    {
        return self::tableDigest(DB::connection()->getPdo(), $table);
    }

    // ---------------------------------------------------------------------

    /** @return list<string> */
    private static function tableNames(PDO $pdo): array
    {
        $rows = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
        $names = array_map(fn ($r) => (string) $r[0], $rows);
        sort($names);

        return $names;
    }

    /** @return array<string, string> Spalte => Datentyp, ohne berechnete Spalten */
    private static function columns(PDO $pdo, string $table): array
    {
        $stmt = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
        $stmt->execute([$table]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            if (stripos((string) $c['EXTRA'], 'GENERATED') === false) {
                $out[(string) $c['COLUMN_NAME']] = strtolower((string) $c['DATA_TYPE']);
            }
        }

        return $out;
    }

    private static function orderBy(PDO $pdo, string $table, array $columns): string
    {
        $stmt = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION");
        $stmt->execute([$table]);
        $keys = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: array_keys($columns);

        return implode(', ', array_map(fn ($c) => "`{$c}`", $keys));
    }

    private static function isBinary(string $type): bool
    {
        return in_array($type, ['blob', 'tinyblob', 'mediumblob', 'longblob', 'binary', 'varbinary'], true);
    }

    /** @return array{rows: int, sha256: string} */
    private function dumpRows(PDO $pdo, string $table, $gz): array
    {
        $columns = self::columns($pdo, $table);
        $list = implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($columns)));
        $hash = hash_init('sha256');
        $rows = 0;

        $stmt = $pdo->query("SELECT {$list} FROM `{$table}` ORDER BY ".self::orderBy($pdo, $table, $columns));
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $values = [];
            foreach ($columns as $column => $type) {
                $v = $row[$column];
                $values[] = $v === null ? 'NULL' : (self::isBinary($type) ? ($v === '' ? "''" : '0x'.bin2hex($v)) : $pdo->quote((string) $v));
            }
            gzwrite($gz, "INSERT INTO `{$table}` ({$list}) VALUES (".implode(', ', $values).");\n");
            hash_update($hash, self::rowFingerprint($row, $columns));
            $rows++;
        }

        return ['rows' => $rows, 'sha256' => hash_final($hash)];
    }

    /** @return array{rows: int, sha256: string} */
    private static function tableDigest(PDO $pdo, string $table): array
    {
        $columns = self::columns($pdo, $table);
        $list = implode(', ', array_map(fn ($c) => "`{$c}`", array_keys($columns)));
        $hash = hash_init('sha256');
        $rows = 0;
        $stmt = $pdo->query("SELECT {$list} FROM `{$table}` ORDER BY ".self::orderBy($pdo, $table, $columns));
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            hash_update($hash, self::rowFingerprint($row, $columns));
            $rows++;
        }

        return ['rows' => $rows, 'sha256' => hash_final($hash)];
    }

    private static function rowFingerprint(array $row, array $columns): string
    {
        $parts = [];
        foreach ($columns as $column => $type) {
            $v = $row[$column];
            $parts[] = $v === null ? null : (self::isBinary($type) ? bin2hex($v) : (string) $v);
        }

        return json_encode($parts, JSON_UNESCAPED_UNICODE)."\n";
    }

    private static function connectTo(string $database): PDO
    {
        $c = (array) config('database.connections.'.config('database.default'));
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'] ?? 3306, $database);
        $pdo = new PDO($dsn, (string) $c['username'], (string) $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET NAMES utf8mb4 COLLATE ".($c['collation'] ?? 'utf8mb4_0900_as_cs'));

        return $pdo;
    }

    /** Leert AUSSCHLIESSLICH eine Probedatenbank (*_restore_check). */
    private static function emptyDatabase(PDO $pdo, string $database): void
    {
        if (! str_ends_with($database, DatabaseGuard::RESTORE_CHECK_SUFFIX)) {
            throw new RuntimeException("Schutz: {$database} ist keine Probedatenbank.");
        }
        if ((string) $pdo->query('SELECT DATABASE()')->fetchColumn() !== $database) {
            throw new RuntimeException('Schutz: Verbindung zeigt nicht auf die Probedatenbank.');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::tableNames($pdo) as $table) {
            $pdo->exec("DROP TABLE `{$table}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    }

    private static function writeManifest(string $path, array $data): void
    {
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($path, 0600);
    }
}
