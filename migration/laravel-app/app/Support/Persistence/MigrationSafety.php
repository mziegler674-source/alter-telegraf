<?php

namespace App\Support\Persistence;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;

/**
 * Prueft offene Migrationen VOR der Ausfuehrung auf Befehle, die bestehende
 * Daten loeschen oder veraendern koennen (docs/DATENHALTUNG.md, Regel M2).
 *
 * Jede offene Migration wird im "pretend"-Modus von Laravel durchgespielt -
 * dabei wird nichts ausgefuehrt, nur das SQL aufgezeichnet. Erlaubt ohne
 * weitere Pruefung sind rein additive Befehle (CREATE TABLE, ADD COLUMN,
 * ADD INDEX/CONSTRAINT ...). Alles andere braucht einen Eintrag in
 * database/migrations/geprueft-datenerhaltend.php mit Begruendung.
 */
final class MigrationSafety
{
    public const REVIEW_FILE = 'migrations/geprueft-datenerhaltend.php';

    /**
     * Muster fuer moeglicherweise datenveraendernde Befehle.
     * Bewusst streng: lieber einmal zu viel pruefen.
     */
    public const RISKY_PATTERNS = [
        'DROP TABLE / DROP DATABASE' => '/\bdrop\s+(table|database|schema)\b/i',
        'TRUNCATE' => '/\btruncate\b/i',
        'DELETE' => '/\bdelete\s+from\b/i',
        'UPDATE bestehender Zeilen' => '/^\s*update\s+/i',
        'Spalte entfernen' => '/\bdrop\s+(column\b|`)/i',
        'Spalte umbenennen/aendern' => '/\b(rename\s+column|change\s+(column\s+)?`|modify\s+(column\s+)?`)/i',
        'Tabelle umbenennen' => '/\brename\s+(table|to)\b/i',
        'Index/Schluessel entfernen' => '/\bdrop\s+(index|key|primary|foreign|constraint|check)\b/i',
        'REPLACE' => '/^\s*replace\s+/i',
    ];

    /** @param list<string>|null $paths Migrationsordner (Standard database/migrations) */
    public function __construct(private readonly Migrator $migrator, private ?array $paths = null, private ?string $reviewFile = null)
    {
        $this->paths ??= [database_path('migrations')];
        $this->reviewFile ??= database_path(self::REVIEW_FILE);
    }

    /** @return list<string> */
    public function paths(): array
    {
        return $this->paths;
    }

    /** @return list<string> Namen der offenen Migrationen in Ausfuehrungsreihenfolge */
    public function pending(): array
    {
        $files = $this->migrator->getMigrationFiles($this->paths);
        $ran = $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];

        return array_values(array_diff(array_keys($files), $ran));
    }

    /** @return array<string, string> Name => Begruendung der Pruefung */
    public function reviewed(): array
    {
        return is_file($this->reviewFile) ? (array) require $this->reviewFile : [];
    }

    /**
     * SQL einer Migration, ohne sie auszufuehren.
     *
     * @return list<string>
     */
    public function pretendSql(string $name): array
    {
        $files = $this->migrator->getMigrationFiles($this->paths);
        $migration = require $files[$name];

        $queries = DB::connection()->pretend(fn () => $migration->up());

        return array_map(fn ($q) => trim((string) $q['query']), $queries);
    }

    /** @return list<string> Gruende, warum ein Befehl riskant ist */
    public static function classify(string $sql): array
    {
        $found = [];
        foreach (self::RISKY_PATTERNS as $label => $pattern) {
            if (preg_match($pattern, $sql)) {
                $found[] = $label;
            }
        }

        return $found;
    }

    /**
     * @return list<array{migration: string, reviewed: ?string, risky: list<array{sql: string, reasons: list<string>}>}>
     */
    public function inspectPending(): array
    {
        $reviewed = $this->reviewed();
        $report = [];
        foreach ($this->pending() as $name) {
            $risky = [];
            foreach ($this->pretendSql($name) as $sql) {
                $reasons = self::classify($sql);
                if ($reasons !== []) {
                    $risky[] = ['sql' => $sql, 'reasons' => $reasons];
                }
            }
            $report[] = ['migration' => $name, 'reviewed' => $reviewed[$name] ?? null, 'risky' => $risky];
        }

        return $report;
    }
}
