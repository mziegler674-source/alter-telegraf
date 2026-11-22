<?php

namespace App\Services\Migration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Etappe 10 - Uebernahme eines Exports aus PostgreSQL (Format
 * "alter-telegraf-export@1", scripts/datenuebernahme/export-postgres.mjs)
 * in die MySQL-Datenbank.
 *
 * - Prueft zuerst ALLES (Format, Tabellen, Spalten, Pflichtangaben), bevor
 *   geschrieben wird. Ohne $execute wird nichts geschrieben.
 * - Schreibt in EINER Transaktion, Eltern vor Kindern, mit den IDs der
 *   Quelle; die Fremdschluessel bleiben dabei eingeschaltet.
 * - Gleicht danach Anzahlen, Geldsummen und Beziehungen ab. Jede Abweichung
 *   rollt die gesamte Uebernahme zurueck.
 * - Die Zieltabellen muessen leer sein. Es wird nie etwas ueberschrieben.
 *
 * Welche Datenbank beschrieben wird, entscheidet allein die Verbindung - und
 * die schuetzt App\Support\DatabaseGuard (ausserhalb der Produktion nur
 * alter_telegraf_test_mysql).
 */
final class DataImport
{
    public const FORMAT = 'alter-telegraf-export@1';

    /** Tabelle der Quelle => Tabelle in MySQL (docs/DATABASE_MAPPING.md, Abschnitt 1). */
    public const TABLES = [
        'public.restaurant' => 'restaurants', 'public.user' => 'users', 'public.dailyMenu' => 'daily_menus', 'public.menuTemplate' => 'menu_templates',
        'public.menuItem' => 'menu_items', 'public.menuCard' => 'menu_cards', 'public.reservation' => 'reservations', 'public.emailLog' => 'email_logs',
        'hotel.hotel' => 'hotels', 'hotel.hotelUser' => 'hotel_users', 'hotel.roomType' => 'room_types', 'hotel.room' => 'rooms', 'hotel.amenity' => 'amenities',
        'hotel.roomTypeAmenity' => 'room_type_amenities', 'hotel.roomTypeImage' => 'room_type_images', 'hotel.cancellationPolicy' => 'cancellation_policies',
        'hotel.cancellationRule' => 'cancellation_rules', 'hotel.ratePlan' => 'rate_plans', 'hotel.ratePrice' => 'rate_prices', 'hotel.inventory' => 'inventories',
        'hotel.promotion' => 'promotions', 'hotel.promotionRoomType' => 'promotion_room_types', 'hotel.promotionRatePlan' => 'promotion_rate_plans',
        'hotel.serviceItem' => 'service_items', 'hotel.channelMapping' => 'channel_mappings', 'hotel.roomBlock' => 'room_blocks', 'hotel.guest' => 'guests',
        'hotel.booking' => 'bookings', 'hotel.bookingRoom' => 'booking_rooms', 'hotel.bookingRoomNight' => 'booking_room_nights',
        'hotel.bookingRoomGuest' => 'booking_room_guests', 'hotel.bookingExtra' => 'booking_extras', 'hotel.paymentEvent' => 'payment_events', 'hotel.syncJob' => 'sync_jobs',
    ];

    /** Geldsummen, die der Export in der Quelle berechnet hat (exakt). */
    public const SUMS = [
        'hotel.booking' => ['totalAmount'], 'hotel.bookingRoom' => ['totalAmount'], 'hotel.bookingRoomNight' => ['amount'],
        'hotel.bookingExtra' => ['totalAmount'], 'hotel.ratePrice' => ['amount'],
    ];

    /** Tabellen mit grossen Binaerdaten. */
    public const BINARY_TABLES = ['room_type_images', 'menu_cards'];

    /** Spalten, die MySQL selbst berechnet (A1 in DATABASE_MAPPING.md). */
    private const GENERATED = ['rate_prices' => ['date_key']];

    /**
     * @return array{ok: bool, executed: bool, problems: list<string>, report: array<string, array{rows: int, expected: ?int}>, sums: array<string, array{source: string, target: ?string}>}
     */
    public function run(array $export, bool $execute): array
    {
        $problems = [];
        $plan = $this->validate($export, $problems);
        $report = [];
        foreach ($plan as $source => $rows) {
            $report[$source] = ['rows' => count($rows), 'expected' => $export['checks']['counts'][$source] ?? null];
            if ($report[$source]['expected'] !== null && $report[$source]['expected'] !== count($rows)) {
                $problems[] = "{$source}: Datei enthaelt ".count($rows)." Zeilen, der Export meldet {$report[$source]['expected']}.";
            }
        }

        $sums = [];
        foreach ($export['checks']['sums'] ?? [] as $key => $value) {
            $sums[$key] = ['source' => self::normaliseDecimal((string) $value), 'target' => null];
        }

        if ($problems !== [] || ! $execute) {
            return ['ok' => $problems === [], 'executed' => false, 'problems' => $problems, 'report' => $report, 'sums' => $sums];
        }

        DB::transaction(function () use ($plan, &$problems, &$sums) {
            foreach ($plan as $source => $rows) {
                // Tabellen mit Binaerdaten (Bilder bis 6 MB, PDFs bis 4 MB) zeilenweise,
                // damit kein Befehl max_allowed_packet ueberschreitet.
                $size = in_array(self::TABLES[$source], self::BINARY_TABLES, true) ? 1 : 200;
                foreach (array_chunk($rows, $size) as $chunk) {
                    DB::table(self::TABLES[$source])->insert($chunk);
                }
            }

            $problems = array_merge($problems, $this->verify($plan, $sums));
            if ($problems !== []) {
                // Rollback der gesamten Uebernahme.
                throw new ImportMismatch($problems);
            }
        });

        return ['ok' => true, 'executed' => true, 'problems' => [], 'report' => $report, 'sums' => $sums];
    }

    /** @return array<string, list<array<string, mixed>>> Zeilen je Quelltabelle in MySQL-Form, in Einfuegereihenfolge */
    private function validate(array $export, array &$problems): array
    {
        if (($export['format'] ?? null) !== self::FORMAT) {
            $problems[] = 'Unbekanntes Format (erwartet '.self::FORMAT.').';

            return [];
        }

        $tables = $export['tables'] ?? [];
        foreach (array_keys($tables) as $source) {
            if (! isset(self::TABLES[$source])) {
                $problems[] = "Unbekannte Tabelle der Quelle: {$source}.";
            }
        }

        $plan = [];
        foreach (self::TABLES as $source => $target) {
            if (! array_key_exists($source, $tables)) {
                $problems[] = "Tabelle fehlt im Export: {$source}.";

                continue;
            }
            if (DB::table($target)->exists()) {
                $problems[] = "Zieltabelle {$target} ist nicht leer - es wird nichts ueberschrieben.";
            }

            $columns = array_flip(Schema::getColumnListing($target));
            $types = collect(Schema::getColumns($target))->mapWithKeys(fn ($c) => [$c['name'] => strtolower($c['type_name'])])->all();
            // Laengengrenzen (Quelle: text ohne Grenze, Ziel teils VARCHAR(n)):
            // zu lange Werte VOR dem Schreiben melden, nie still kuerzen.
            $limits = collect(Schema::getColumns($target))
                ->filter(fn ($c) => preg_match('/^varchar\((\d+)\)/i', $c['type']))
                ->mapWithKeys(fn ($c) => [$c['name'] => (int) preg_replace('/\D/', '', $c['type'])])->all();
            $generated = array_flip(self::GENERATED[$target] ?? []);
            $rows = [];

            foreach ($tables[$source] as $i => $row) {
                $out = [];
                foreach ($row as $field => $value) {
                    $column = Str::snake($field);
                    if (! isset($columns[$column]) || isset($generated[$column])) {
                        $problems[] = "{$source}.{$field}: keine passende Spalte {$target}.{$column}.";

                        continue;
                    }
                    if (isset($limits[$column]) && is_string($value) && mb_strlen($value) > $limits[$column]) {
                        $problems[] = "{$source}#".($row['id'] ?? $i).".{$field}: ".mb_strlen($value)." Zeichen, {$target}.{$column} erlaubt {$limits[$column]}.";
                    }
                    $out[$column] = self::convert($value, $types[$column] ?? '');
                }
                $rows[] = $out;
                if (count($problems) > 50) {
                    $problems[] = 'Abbruch der Pruefung nach 50 Problemen.';

                    return $plan;
                }
            }
            $plan[$source] = $rows;
        }

        return $plan;
    }

    private static function convert(mixed $value, string $type): mixed
    {
        if ($value === null) {
            return null;
        }
        if (is_array($value) && array_key_exists('$base64', $value)) {
            $bytes = base64_decode((string) $value['$base64'], true);
            if ($bytes === false) {
                throw new RuntimeException('Ungueltige Binaerdaten (base64).');
            }

            return $bytes;
        }
        if ($type === 'json') {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        // timestamptz der Quelle ("2026-11-01 08:00:00.123456+00" oder ISO mit Z)
        // -> DATETIME(6) in UTC, Mikrosekunden bleiben erhalten.
        if ($type === 'datetime' && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value)) {
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        }

        return $value;
    }

    /** Abgleich nach dem Einfuegen (innerhalb der Transaktion). @return list<string> */
    private function verify(array $plan, array &$sums): array
    {
        $problems = [];
        foreach ($plan as $source => $rows) {
            $n = DB::table(self::TABLES[$source])->count();
            if ($n !== count($rows)) {
                $problems[] = "{$source}: {$n} Zeilen in MySQL, erwartet ".count($rows).'.';
            }
        }

        foreach (self::SUMS as $source => $fields) {
            foreach ($fields as $field) {
                $key = "{$source}.{$field}";
                $target = self::normaliseDecimal((string) (DB::table(self::TABLES[$source])->selectRaw('COALESCE(SUM(`'.Str::snake($field).'`), 0) AS s')->value('s')));
                $sums[$key] = ['source' => $sums[$key]['source'] ?? null, 'target' => $target];
                if (isset($sums[$key]['source']) && $sums[$key]['source'] !== $target) {
                    $problems[] = "Summe {$key}: Quelle {$sums[$key]['source']}, MySQL {$target}.";
                }
            }
        }

        // Beziehungen: jede Fremdschluessel-Spalte zeigt auf eine vorhandene Zeile.
        foreach (self::foreignKeys() as [$table, $column, $parent]) {
            $orphans = DB::table($table)->whereNotNull($column)->whereNotIn($column, DB::table($parent)->select('id'))->count();
            if ($orphans > 0) {
                $problems[] = "{$table}.{$column}: {$orphans} Verweise ohne Zeile in {$parent}.";
            }
        }

        return $problems;
    }

    /**
     * Zeilengenauer Abgleich Export <-> MySQL (nach der Uebernahme): jede
     * Zeile ueber ihre ID, jedes Feld nach Typ normalisiert (Dezimal exakt,
     * Zeitpunkte in UTC auf Mikrosekunden, JSON semantisch, Binaerdaten per
     * SHA-256). @return list<string> Abweichungen (hoechstens 50)
     */
    public function compare(array $export): array
    {
        $problems = [];
        foreach (self::TABLES as $source => $target) {
            $types = collect(Schema::getColumns($target))->mapWithKeys(fn ($c) => [$c['name'] => strtolower($c['type_name'])])->all();
            $hasId = isset($types['id']);
            $db = $hasId ? DB::table($target)->get()->keyBy('id') : DB::table($target)->get()->values();
            $rows = $export['tables'][$source] ?? [];
            if (count($rows) !== $db->count()) {
                $problems[] = "{$source}: Export ".count($rows).' Zeilen, MySQL '.$db->count().'.';
            }
            foreach (array_values($rows) as $i => $row) {
                $actual = $hasId ? ($db[$row['id'] ?? -1] ?? null) : ($db[$i] ?? null);
                if ($actual === null) {
                    $problems[] = "{$source}: Zeile ".($row['id'] ?? $i).' fehlt in MySQL.';

                    continue;
                }
                foreach ($row as $field => $value) {
                    $column = Str::snake($field);
                    $type = $types[$column] ?? '';
                    // Bewusst NICHT ueber convert(): Ein Fehler im Import darf
                    // sich nicht im Abgleich wiederholen.
                    $expected = self::comparableExport($value, $type);
                    $got = self::comparable($actual->{$column} ?? null, $type);
                    if ($expected !== $got) {
                        $problems[] = "{$source}#".($row['id'] ?? $i).".{$field}: Export {$expected}, MySQL {$got}.";
                    }
                }
                if (count($problems) >= 50) {
                    return $problems;
                }
            }
        }

        return $problems;
    }

    private static function comparable(mixed $value, string $type): string
    {
        if ($value === null) {
            return 'NULL';
        }

        return match (true) {
            in_array($type, ['blob', 'mediumblob', 'longblob', 'binary', 'varbinary'], true) => 'sha256:'.hash('sha256', (string) $value),
            $type === 'json' => (string) json_encode(self::sortKeys(json_decode((string) $value, true)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $type === 'decimal' => self::normaliseDecimal((string) $value),
            $type === 'datetime' || $type === 'timestamp' => (new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            in_array($type, ['tinyint', 'int', 'bigint', 'smallint', 'mediumint'], true) => (string) (int) $value,
            default => (string) $value,
        };
    }

    /** Vergleichswert direkt aus dem Exportwert (unabhaengig von convert()). */
    private static function comparableExport(mixed $value, string $type): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_array($value) && isset($value['$base64'])) {
            return 'sha256:'.hash('sha256', (string) base64_decode((string) $value['$base64'], true));
        }
        if ($type === 'json') {
            return (string) json_encode(self::sortKeys($value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (($type === 'datetime' || $type === 'timestamp') && is_string($value)) {
            // "2026-11-01 08:00:00.123456+00" bzw. ISO; Mikrosekunden zaehlen.
            $date = date_create_immutable($value);

            return $date ? $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u') : 'UNGUELTIG:'.$value;
        }

        return self::comparable($value, $type);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sortKeys(...), $value);
    }

    /** @return list<array{string, string, string}> [Tabelle, Spalte, Elterntabelle] aus dem Schema */
    public static function foreignKeys(): array
    {
        $out = [];
        foreach (self::TABLES as $table) {
            foreach (Schema::getForeignKeys($table) as $fk) {
                $out[] = [$table, $fk['columns'][0], $fk['foreign_table']];
            }
        }

        return $out;
    }

    /** Exakter Vergleichswert fuer Dezimalsummen ("1234.5" == "1234.500000"), ohne Gleitkomma. */
    public static function normaliseDecimal(string $value): string
    {
        $value = trim($value);

        return preg_match('/^-?\d+(\.\d+)?$/', $value) ? bcadd($value, '0', 6) : $value;
    }
}
