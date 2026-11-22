<?php

namespace App\Services\Channel;

/**
 * Signatur eingehender Kanalnachrichten - nach lib/hotel/channel/signature.ts.
 *   X-Channel-Signature: t=<unix-sekunden>,v1=<hmac_sha256(t.body)>
 */
final class ChannelSignature
{
    public const HEADER = 'x-channel-signature';

    public const REASONS = [
        'MISSING' => 'Signatur fehlt.',
        'MALFORMED' => 'Signatur ist unlesbar.',
        'EXPIRED' => 'Signatur ist zu alt.',
        'INVALID' => 'Signatur stimmt nicht.',
    ];

    public static function sign(string $body, string $secret, int $timestamp): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    /** @return array{ok: true}|array{ok: false, reason: string} */
    public static function verify(string $body, ?string $header, string $secret, int $toleranceSeconds = 300, ?int $nowSeconds = null): array
    {
        if (! $header || $secret === '') {
            return ['ok' => false, 'reason' => 'MISSING'];
        }

        $timestamp = null;
        $signature = null;
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', $part, 2);
            $key = trim($kv[0]);
            if ($key === 't') {
                // Number(wert) wie in der Quelle: "" -> 0, fehlend -> NaN
                $timestamp = isset($kv[1]) ? (float) \App\Domain\Support\Js::toNumber($kv[1]) : NAN;
            }
            if ($key === 'v1') {
                $signature = isset($kv[1]) ? trim($kv[1]) : null;
            }
        }

        if (! $signature || $timestamp === null || ! is_finite($timestamp)) {
            return ['ok' => false, 'reason' => 'MALFORMED'];
        }

        $now = $nowSeconds ?? time();
        if (abs($now - $timestamp) > $toleranceSeconds) {
            return ['ok' => false, 'reason' => 'EXPIRED'];
        }

        $ts = \App\Domain\Support\Js::numberToString(floor($timestamp) === $timestamp ? (int) $timestamp : $timestamp);
        $expected = hash_hmac('sha256', "{$ts}.{$body}", $secret);

        return strlen($expected) === strlen($signature) && hash_equals($expected, $signature) ? ['ok' => true] : ['ok' => false, 'reason' => 'INVALID'];
    }
}
