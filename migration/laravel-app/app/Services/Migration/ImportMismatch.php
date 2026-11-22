<?php

namespace App\Services\Migration;

use RuntimeException;

/** Abgleich nach dem Einfuegen fehlgeschlagen - die Transaktion wird zurueckgerollt. */
final class ImportMismatch extends RuntimeException
{
    /** @param list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Abgleich fehlgeschlagen: '.implode(' | ', $problems));
    }
}
