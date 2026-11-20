<?php

namespace App\Domain\Hotel;

use App\Domain\Support\Js;

/**
 * Nachweis der Zustimmung des Gastes - uebertragen aus lib/hotel/consent.ts.
 * Festgehalten wird WAS gezeigt wurde (SHA-256 des Textes), DASS
 * zugestimmt wurde und WANN. Entsteht serverseitig aus dem eingefrorenen
 * Text, nie aus einer Behauptung des Browsers.
 */
final class Consent
{
    public const VERSION = 1;

    /** Leerraum normalisieren, leere Zeilen weglassen, mit \n verbinden, SHA-256 hex. */
    public static function hashPolicyText(array $lines): string
    {
        $normalised = array_values(array_filter(
            array_map(fn (string $l) => Js::squash($l), $lines),
            fn (string $l) => $l !== '',
        ));

        return hash('sha256', implode("\n", $normalised));
    }

    public static function buildRecord(bool $acceptedTerms, bool $acceptedPrivacy, string $policyCode, int $snapshotVersion, array $shownText, ?string $clientHash, string $at): ?array
    {
        if (! $acceptedTerms || ! $acceptedPrivacy) {
            return null;
        }

        $textHash = self::hashPolicyText($shownText);

        return [
            'version' => self::VERSION,
            'at' => $at,
            'terms' => true,
            'privacy' => true,
            'cancellation' => [
                'policyCode' => $policyCode,
                'snapshotVersion' => $snapshotVersion,
                'textHash' => $textHash,
                'lineCount' => count(array_filter($shownText, fn (string $l) => Js::length(Js::trim($l)) > 0)),
                'displayConfirmed' => is_string($clientHash) && Js::lower($clientHash) === $textHash,
            ],
        ];
    }

    public static function readRecord(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }
        if (($value['terms'] ?? null) !== true || ($value['privacy'] ?? null) !== true) {
            return null;
        }
        if (! is_string($value['at'] ?? null) || $value['at'] === '') {
            return null;
        }
        if (! is_array($value['cancellation'] ?? null) || ! is_string($value['cancellation']['textHash'] ?? null)) {
            return null;
        }

        return $value;
    }

    public static function matchesText(array $record, array $lines): bool
    {
        return self::hashPolicyText($lines) === $record['cancellation']['textHash'];
    }
}
