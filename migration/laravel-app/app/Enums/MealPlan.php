<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum MealPlan: string
{
    case RoomOnly = 'ROOM_ONLY';
    case Breakfast = 'BREAKFAST';
    case HalfBoard = 'HALF_BOARD';
    case FullBoard = 'FULL_BOARD';
}
