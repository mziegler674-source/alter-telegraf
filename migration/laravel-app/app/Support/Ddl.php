<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Kleine DDL-Helfer fuer das, was Laravels Blueprint auf MySQL nicht direkt
 * abbildet. Ausschliesslich in Migrationen verwenden.
 */
final class Ddl
{
    /**
     * CHECK-Constraint anlegen. MySQL >= 8.0.16 setzt sie durch.
     * Der Name entspricht dem Constraint-Namen der PostgreSQL-Datenbank,
     * damit beide Schemata vergleichbar bleiben (docs/DATABASE_MAPPING.md).
     */
    public static function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE `%s` ADD CONSTRAINT `%s` CHECK (%s)', $table, $name, $expression));
    }

    /**
     * Binaerspalte fuer Dateien in der Datenbank (bytea in PostgreSQL).
     * MEDIUMBLOB fasst bis 16 MB; die Anwendung begrenzt Bilder auf 6 MB und
     * PDFs auf 4 MB.
     */
    public static function mediumBlob(string $table, string $column, string $after): void
    {
        DB::statement(sprintf('ALTER TABLE `%s` ADD `%s` MEDIUMBLOB NULL AFTER `%s`', $table, $column, $after));
    }
}
