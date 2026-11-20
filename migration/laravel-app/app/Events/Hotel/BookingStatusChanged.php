<?php

namespace App\Events\Hotel;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Status einer Buchung wurde geaendert (bestaetigt, storniert, No-Show).
 * Nach dem Speichern ausgeloest; die Kanalmeldung (Etappe 7) und ggf. die
 * Bestaetigungsmail (Etappe 8) haengen sich hier an.
 */
class BookingStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingId,
        public readonly string $from,
        public readonly string $to,
    ) {}
}
