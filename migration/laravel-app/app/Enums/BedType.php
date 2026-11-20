<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum BedType: string
{
    case Einzelbett = 'EINZELBETT';
    case Doppelbett = 'DOPPELBETT';
    case ZweiEinzelbetten = 'ZWEI_EINZELBETTEN';
    case DoppelbettPlusZwei = 'DOPPELBETT_PLUS_ZWEI';
    case DreiBetten = 'DREI_BETTEN';
}
