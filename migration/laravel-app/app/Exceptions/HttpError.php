<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Fachlicher Fehler mit HTTP-Status - entspricht HttpError aus
 * lib/admin-api.ts der Quelle. Antwortformat unveraendert:
 *   { "error": "...", "details"?: ... }
 * Bei 429 zusaetzlich die Kopfzeile Retry-After.
 *
 * details gehen unveraendert an den Aufrufer und duerfen deshalb keine
 * internen Angaben enthalten.
 */
class HttpError extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly mixed $details = null,
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        $body = ['error' => $this->getMessage()];

        if ($this->details !== null) {
            $body['details'] = $this->details;
        }

        $headers = [];

        if ($this->status === 429 && is_array($this->details) && is_int($this->details['retryAfterSeconds'] ?? null)) {
            $headers['Retry-After'] = (string) $this->details['retryAfterSeconds'];
        }

        return response()->json($body, $this->status, $headers, JSON_UNESCAPED_UNICODE);
    }
}
