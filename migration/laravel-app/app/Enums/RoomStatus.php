<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum RoomStatus: string
{
    case Clean = 'CLEAN';
    case Dirty = 'DIRTY';
    case Inspected = 'INSPECTED';
    case OutOfService = 'OUT_OF_SERVICE';
}
