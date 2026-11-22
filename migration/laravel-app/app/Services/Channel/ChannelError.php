<?php

namespace App\Services\Channel;

use RuntimeException;

/** Fehler im Umgang mit dem Kanal. Unbekanntes gilt als voruebergehend (retryable). */
class ChannelError extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = true)
    {
        parent::__construct($message);
    }
}
