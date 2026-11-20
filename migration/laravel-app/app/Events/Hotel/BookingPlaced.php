<?php

namespace App\Events\Hotel;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Eine Online-Buchung ist festgeschrieben (oder als Wiederholung erkannt).
 *
 * Ausgeloest NACH dem Commit. Hier haengen sich spaeter an:
 *   - Bestaetigungsmail an den Gast (Etappe 8)
 *   - Verfuegbarkeitsmeldung an den Vertriebskanal (Etappe 7)
 * Beides kann die Buchung nicht mehr gefaehrden - wie in der Quelle.
 */
class BookingPlaced
{
    use Dispatchable;

    public function __construct(
        public readonly int $bookingId,
        public readonly bool $duplicate,
    ) {}
}
