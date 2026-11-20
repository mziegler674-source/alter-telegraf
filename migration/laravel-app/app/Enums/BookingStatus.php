<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum BookingStatus: string
{
    case Inquiry = 'INQUIRY';
    case Pending = 'PENDING';
    case Confirmed = 'CONFIRMED';
    case CheckedIn = 'CHECKED_IN';
    case CheckedOut = 'CHECKED_OUT';
    case Cancelled = 'CANCELLED';
    case NoShow = 'NO_SHOW';
}
