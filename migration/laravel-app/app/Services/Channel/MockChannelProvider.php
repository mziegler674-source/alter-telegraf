<?php

namespace App\Services\Channel;

/**
 * Mock-Kanal (CHANNEL_PROVIDER=mock) - nur fuer Tests und lokale
 * Entwicklung. Verschickt nichts, merkt sich die Uebertragungen. Die
 * Signaturpruefung eingehender Nachrichten ist echt.
 */
class MockChannelProvider implements ChannelProvider
{
    /** @var list<array> */
    public static array $pushes = [];

    /** @var list<array> */
    public static array $incoming = [];

    public static bool $fail = false;

    public static bool $retryable = true;

    public function __construct(private readonly string $webhookSecret) {}

    public static function reset(): void
    {
        self::$pushes = [];
        self::$incoming = [];
        self::$fail = false;
        self::$retryable = true;
    }

    public function name(): string
    {
        return 'mock';
    }

    public function pushAvailability(array $push): array
    {
        if (self::$fail) {
            throw new ChannelError('Mock-Kanal: Übertragung absichtlich fehlgeschlagen.', self::$retryable);
        }

        self::$pushes[] = $push;

        return ['accepted' => true, 'reference' => 'mock-'.count(self::$pushes)];
    }

    public function fetchBookings(string $sinceIso): array
    {
        if (self::$fail) {
            throw new ChannelError('Mock-Kanal: Abruf absichtlich fehlgeschlagen.', self::$retryable);
        }

        return self::$incoming;
    }

    public function readWebhook(string $rawBody, ?string $signature): ?array
    {
        if (! ChannelSignature::verify($rawBody, $signature, $this->webhookSecret)['ok']) {
            return null;
        }

        $data = json_decode($rawBody, true);

        if (! is_array($data) || empty($data['externalRef']) || empty($data['externalRoomTypeId'])) {
            return null;
        }

        return $data;
    }
}
