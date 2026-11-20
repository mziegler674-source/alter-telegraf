<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum PaymentMethod: string
{
    case PayAtHotel = 'PAY_AT_HOTEL';
    case CardGuarantee = 'CARD_GUARANTEE';
}
