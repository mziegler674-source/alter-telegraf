<?php

namespace App\Services\Channel;

/**
 * Einrichtung des Vertriebskanals - nach lib/hotel/channel/index.ts.
 * Welcher Anbieter verwendet wird, steht nur in Umgebungsvariablen
 * (CHANNEL_PROVIDER, CHANNEL_PROPERTY_ID, CHANNEL_API_TOKEN,
 * CHANNEL_WEBHOOK_SECRET). Fehlt etwas, ist der Kanal NICHT eingerichtet:
 * Die Anwendung laeuft weiter, es wird nichts als synchronisiert ausgegeben.
 */
final class ChannelConfig
{
    private const REQUIRED = [
        'CHANNEL_PROVIDER' => 'provider',
        'CHANNEL_PROPERTY_ID' => 'property_id',
        'CHANNEL_API_TOKEN' => 'token',
        'CHANNEL_WEBHOOK_SECRET' => 'webhook_secret',
    ];

    /** Welche Pflichtwerte fehlen? Nur Namen, niemals Werte. */
    public static function missing(): array
    {
        $cfg = (array) config('services.channel');
        $missing = [];
        foreach (self::REQUIRED as $env => $key) {
            if (trim((string) ($cfg[$key] ?? '')) === '') {
                $missing[] = $env;
            }
        }

        return $missing;
    }

    /** @return array{provider: string, propertyId: string, token: string, webhookSecret: string}|null */
    public static function get(): ?array
    {
        if (self::missing() !== []) {
            return null;
        }

        $cfg = (array) config('services.channel');

        return [
            'provider' => strtolower(trim((string) $cfg['provider'])),
            'propertyId' => trim((string) $cfg['property_id']),
            'token' => (string) $cfg['token'],
            'webhookSecret' => (string) $cfg['webhook_secret'],
        ];
    }

    public static function configured(): bool
    {
        return self::get() !== null;
    }

    /**
     * Der eingerichtete Anbieter oder null. Ein unbekannter Name ist ein
     * Fehler statt stiller Untaetigkeit.
     */
    public static function provider(): ?ChannelProvider
    {
        $config = self::get();

        if (! $config) {
            return null;
        }

        if ($config['provider'] === 'mock') {
            return new MockChannelProvider($config['webhookSecret']);
        }

        throw new ChannelError("Für den Kanal „{$config['provider']}“ ist keine Anbindung implementiert. Siehe docs/booking-com-integration.md.", false);
    }

    /** Zugangsdaten aus einer Meldung entfernen. */
    public static function redact(string $text): string
    {
        $config = self::get();

        if (! $config) {
            return $text;
        }

        foreach ([$config['token'], $config['webhookSecret']] as $secret) {
            if ($secret !== '' && strlen($secret) >= 6) {
                $text = str_replace($secret, '[entfernt]', $text);
            }
        }

        return $text;
    }
}
