<?php

namespace App\Enums;

/**
 * Werte wie im Contract 81680afa (PostgreSQL: text). In MySQL als VARCHAR
 * gespeichert; die Pruefung erfolgt ueber den Enum-Cast des Models.
 */
enum MenuKind: string
{
    case Speisekarte = 'SPEISEKARTE';
    case Gaesteverkauf = 'GAESTEVERKAUF';
}
