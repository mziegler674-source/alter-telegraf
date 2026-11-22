<?php

namespace App\Services\Payment;

/**
 * Reine Pruefung eingehender Stripe-Ereignisse - nach
 * lib/hotel/payment/stripe-webhook.ts. Ohne Netzwerk, ohne Zustand.
 */
final class StripeWebhook
{
    /**
     * Header `t=<Zeit>,v1=<HMAC>`; signiert wird `<Zeit>.<Rohtext>` mit SHA-256.
     * Alte Signaturen (Toleranz 300 s) werden zurueckgewiesen.
     */
    public static function verifySignature(string $rawBody, ?string $header, string $secret, int $toleranceSeconds = 300, ?int $nowSeconds = null): bool
    {
        if (! $header || $secret === '') {
            return false;
        }

        $parts = [];
        foreach (explode(',', $header) as $part) {
            $kv = explode('=', $part, 2);
            if (count($kv) === 2) {
                $parts[trim($kv[0])] = trim($kv[1]);
            }
        }

        $time = $parts['t'] ?? null;
        $signature = $parts['v1'] ?? null;

        if ($time === null || ! is_numeric($time) || ! $signature) {
            return false;
        }

        $now = $nowSeconds ?? time();
        if (abs($now - (int) $time) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', ((int) $time).'.'.$rawBody, $secret);

        return strlen($expected) === strlen($signature) && hash_equals($expected, $signature);
    }

    /** Nur die unkritischen Felder eines Ereignisses. */
    public static function readEvent(array $event): ?array
    {
        $id = is_string($event['id'] ?? null) ? $event['id'] : null;
        $type = is_string($event['type'] ?? null) ? $event['type'] : null;

        if (! $id || ! $type) {
            return null;
        }

        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];

        return [
            'id' => $id,
            'type' => $type,
            'reference' => is_string($metadata['reference'] ?? null) ? $metadata['reference'] : null,
            'data' => [
                'customerRef' => is_string($object['customer'] ?? null) ? $object['customer'] : null,
                'methodRef' => is_string($object['payment_method'] ?? null) ? $object['payment_method'] : null,
                'status' => is_string($object['status'] ?? null) ? $object['status'] : null,
            ],
        ];
    }
}
