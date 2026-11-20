<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum PaymentStatus: string
{
    case NotRequired = 'NOT_REQUIRED';
    case Pending = 'PENDING';
    case Verified = 'VERIFIED';
    case Authorized = 'AUTHORIZED';
    case Charged = 'CHARGED';
    case Failed = 'FAILED';
    case Cancelled = 'CANCELLED';
}
