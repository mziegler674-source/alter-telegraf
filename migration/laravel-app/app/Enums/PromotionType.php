<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum PromotionType: string
{
    case Basic = 'BASIC';
    case EarlyBooker = 'EARLY_BOOKER';
    case LastMinute = 'LAST_MINUTE';
}
