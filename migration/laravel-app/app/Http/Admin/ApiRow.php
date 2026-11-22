<?php

namespace App\Http\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Gibt eine Datenbankzeile so aus, wie die Quelle sie als JSON liefert
 * (Prisma Next ORM-Zeile -> JSON.stringify):
 *
 *   Feldnamen         camelCase wie im Contract (restaurant_id -> restaurantId)
 *   int               Zahl, tinyint(1) -> true/false
 *   numeric/decimal   Text in der Schreibweise der Spalte ("16.90")
 *   date              "2026-11-21"                 (Temporal.PlainDate)
 *   timestamptz       "2026-11-21T09:30:00.12Z"    (Temporal.Instant.toString:
 *                     Nachkommastellen nur, soweit vorhanden)
 *   time              "09:30:00"                   (Temporal.PlainTime)
 *   json              der gespeicherte Wert
 *   Binaerdaten       nie (die Quelle waehlt sie jeweils ab)
 *
 * Ausgegeben werden NUR die Felder aus A's Contract (contract_fields.php,
 * erzeugt aus prisma/contract.json). Der Typ kommt aus dem Codec der Quelle.
 *
 * Die Werte kommen roh aus der Datenbank. Nach dem Schreiben deshalb immer
 * neu laden (fresh/refresh), damit Standardwerte und Zeitstempel stimmen.
 */
final class ApiRow
{
    /** @var array<string, array<string, string>>|null Tabelle -> Feld -> Codec (aus A's Contract) */
    private static ?array $contract = null;

    /** Nie ausgeben, auch wenn ausgewaehlt: Passwort-Hashes. */
    private const NEVER = ['passwordHash'];

    /**
     * @param  list<string>|null  $only  Felder (camelCase) wie .select(...) der Quelle
     */
    public static function of(?Model $model, ?array $only = null): ?array
    {
        if ($model === null) {
            return null;
        }

        return self::fromArray($model->getTable(), $model->getAttributes(), $only);
    }

    /** Wie of(), fuer rohe Zeilen (Query Builder, stdClass oder Array). */
    public static function fromArray(string $table, array|object $raw, ?array $only = null): array
    {
        $raw = (array) $raw;
        $fields = self::fields($table);
        $row = [];

        foreach ($only ?? array_keys($fields) as $field) {
            $codec = $fields[$field] ?? null;
            $column = Str::snake($field);

            if ($codec === null || $codec === 'pg/bytea@1' || in_array($field, self::NEVER, true) || ! array_key_exists($column, $raw)) {
                continue;
            }

            $row[$field] = self::value($raw[$column], $codec);
        }

        return $row;
    }

    /** @return list<array> */
    public static function list(iterable $models, ?array $only = null): array
    {
        $out = [];
        foreach ($models as $model) {
            $out[] = self::of($model, $only);
        }

        return $out;
    }

    public static function value(mixed $value, string $codec): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($codec) {
            'pg/bool@1' => (bool) $value,
            'pg/int4@1' => (int) $value,
            'pg/numeric@1' => (string) $value,
            'pg/date-temporal@1' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : substr((string) $value, 0, 10),
            'pg/timestamptz-temporal@1' => self::instant($value),
            'pg/time-temporal@1' => self::plainTime((string) $value),
            'pg/json@1' => is_string($value) ? json_decode($value, true) : $value,
            default => is_scalar($value) ? (string) $value : $value,
        };
    }

    /** @return array<string, string> */
    public static function fields(string $table): array
    {
        self::$contract ??= require __DIR__.'/contract_fields.php';

        return self::$contract[$table] ?? throw new \LogicException("Tabelle {$table} ist nicht im Contract der Quelle.");
    }

    /** Temporal.Instant#toString() fuer einen UTC-Zeitstempel aus MySQL. */
    public static function instant(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            $value = (new \DateTimeImmutable('@'.$value->format('U.u')))->format('Y-m-d H:i:s.u');
        }

        [$date, $time] = explode(' ', (string) $value) + [1 => '00:00:00'];

        return $date.'T'.self::fraction($time).'Z';
    }

    /** Temporal.PlainTime#toString(): "09:30:00", Bruchteile nur wenn vorhanden. */
    public static function plainTime(string $value): string
    {
        return self::fraction(strlen($value) === 5 ? $value.':00' : $value);
    }

    private static function fraction(string $time): string
    {
        if (! str_contains($time, '.')) {
            return $time;
        }

        [$whole, $frac] = explode('.', $time, 2);
        $frac = rtrim($frac, '0');

        return $frac === '' ? $whole : $whole.'.'.$frac;
    }

}
