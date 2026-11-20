<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum BookingSource: string
{
    case Website = 'WEBSITE';
    case Phone = 'PHONE';
    case Email = 'EMAIL';
    case WalkIn = 'WALK_IN';
    case Manual = 'MANUAL';
    case BookingCom = 'BOOKING_COM';
    case Expedia = 'EXPEDIA';
    case Airbnb = 'AIRBNB';
    case Other = 'OTHER';
}
