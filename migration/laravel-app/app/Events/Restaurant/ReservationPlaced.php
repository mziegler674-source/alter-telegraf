<?php

namespace App\Events\Restaurant;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Eine Tischreservierung ist gespeichert.
 *
 * Hier haengen sich in Etappe 8 an (wie in der Quelle, nach dem Speichern):
 *   - sendRestaurantReservationMail(id, "RECEIVED") an den Gast
 *   - sendRestaurantOperatorNotice(id) an den Betrieb
 * Ein Mailfehler darf die gespeicherte Reservierung nicht gefaehrden.
 */
class ReservationPlaced
{
    use Dispatchable;

    public function __construct(public readonly int $reservationId) {}
}
