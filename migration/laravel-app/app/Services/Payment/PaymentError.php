<?php

namespace App\Services\Payment;

use RuntimeException;

/** Stoerfall beim Zahlungsanbieter (PaymentError der Quelle). Nie Kartendaten in der Meldung. */
class PaymentError extends RuntimeException
{
    public function __construct(string $message, public readonly int $statusCode = 502)
    {
        parent::__construct($message);
    }
}
