<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum CancellationBasis: string
{
    case PercentOfTotal = 'PERCENT_OF_TOTAL';
    case FirstNight = 'FIRST_NIGHT';
    case FixedAmount = 'FIXED_AMOUNT';
}
