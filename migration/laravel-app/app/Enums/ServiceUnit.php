<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum ServiceUnit: string
{
    case PerStay = 'PER_STAY';
    case PerNight = 'PER_NIGHT';
    case PerDay = 'PER_DAY';
    case PerPerson = 'PER_PERSON';
    case PerPersonNight = 'PER_PERSON_NIGHT';
}
