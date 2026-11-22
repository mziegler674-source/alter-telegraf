<?php

namespace App\Http\Admin;

use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use Illuminate\Http\Request;

/**
 * Eingabeleser der Verwaltung - 1:1 nach lib/admin-api.ts der Quelle
 * (readBody, readId, readText, readInt, readBool, readEnum, readSlug,
 * readCode, readTime). Meldungen und Grenzen unveraendert; Laengen in
 * UTF-16-Einheiten wie String.prototype.length.
 */
final class AdminInput
{
    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** readBody: ein JSON-Objekt, sonst 400. */
    public static function body(Request $request): array
    {
        $decoded = json_decode($request->getContent());

        if (! is_object($decoded)) {
            throw new HttpError(400, 'Ungültige Anfrage.');
        }

        return (array) json_decode($request->getContent(), true);
    }

    public static function id(array $body, string $key = 'id'): int
    {
        $id = Js::toNumber($body[$key] ?? null);

        if (! Js::isInteger($id) || $id <= 0) {
            throw new HttpError(400, 'Ungültige ID.');
        }

        return (int) $id;
    }

    /** readText: getrimmter Text oder null; Pflicht und Hoechstlaenge. */
    public static function text(array $body, string $key, string $label, bool $required = false, int $max = 200): ?string
    {
        $raw = $body[$key] ?? null;
        $value = is_string($raw) ? Js::trim($raw) : '';

        if ($value === '') {
            if ($required) {
                throw new HttpError(400, "{$label} ist erforderlich.");
            }

            return null;
        }

        if (Js::length($value) > $max) {
            throw new HttpError(400, "{$label} darf höchstens {$max} Zeichen haben.");
        }

        return $value;
    }

    public static function requiredText(array $body, string $key, string $label, int $max = 200): string
    {
        return (string) self::text($body, $key, $label, true, $max);
    }

    public static function int(array $body, string $key, string $label, bool $required = false, ?int $min = null, ?int $max = null): ?int
    {
        $raw = $body[$key] ?? null;

        if (! array_key_exists($key, $body) || $raw === null || $raw === '') {
            if ($required) {
                throw new HttpError(400, "{$label} ist erforderlich.");
            }

            return null;
        }

        $value = Js::toNumber($raw);

        if (! Js::isInteger($value)) {
            throw new HttpError(400, "{$label} muss eine ganze Zahl sein.");
        }

        if ($min !== null && $value < $min) {
            throw new HttpError(400, "{$label} muss mindestens {$min} sein.");
        }

        if ($max !== null && $value > $max) {
            throw new HttpError(400, "{$label} darf höchstens {$max} sein.");
        }

        return (int) $value;
    }

    public static function requiredInt(array $body, string $key, string $label, ?int $min = null, ?int $max = null): int
    {
        return (int) self::int($body, $key, $label, true, $min, $max);
    }

    public static function bool(array $body, string $key): bool
    {
        return ($body[$key] ?? null) === true;
    }

    /** @param list<string> $values */
    public static function enum(array $body, string $key, string $label, array $values): string
    {
        $raw = $body[$key] ?? null;

        if (! is_string($raw) || ! in_array($raw, $values, true)) {
            throw new HttpError(400, "{$label} ist ungültig.");
        }

        return $raw;
    }

    public static function slug(array $body, string $key, string $label): string
    {
        $value = self::requiredText($body, $key, $label, 80);

        if (! preg_match(self::SLUG_PATTERN, $value)) {
            throw new HttpError(400, "{$label} darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten.");
        }

        return $value;
    }

    public static function code(array $body, string $key, string $label): string
    {
        $value = Js::upper(self::requiredText($body, $key, $label, 30));

        if (! preg_match('/^[A-Z0-9_-]+$/', $value)) {
            throw new HttpError(400, "{$label} darf nur Buchstaben, Ziffern, _ und - enthalten.");
        }

        return $value;
    }

    /** readTime: "HH:MM" oder "HH:MM:SS" -> "HH:MM:SS" (wie Temporal.PlainTime), sonst null. */
    public static function time(array $body, string $key, string $label): ?string
    {
        $value = self::text($body, $key, $label, false, 8);

        if ($value === null) {
            return null;
        }

        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $value)) {
            throw new HttpError(400, "{$label} muss im Format HH:MM angegeben werden.");
        }

        return strlen($value) === 5 ? $value.':00' : $value;
    }
}
