<?php

/*
|--------------------------------------------------------------------------
| Geprüfte, datenerhaltende Migrationen (docs/DATENHALTUNG.md, Regel M2)
|--------------------------------------------------------------------------
| `php artisan betrieb:migrieren` führt eine Migration, die nicht rein additiv
| ist (z. B. UPDATE, Spalte ändern, Index entfernen), nur aus, wenn sie hier
| mit Begründung eingetragen ist. Der Eintrag bestätigt: Die Änderung wurde
| geprüft, sie löscht keine bestehenden Daten, und sie wurde gegen eine Kopie
| bzw. die Testdatenbank ausprobiert.
|
|   'JJJJ_MM_TT_HHMMSS_name' => 'Was sie tut, warum datenerhaltend, geprüft am/von',
|
| Diese Datei ist keine Migration (kein Datumspräfix) und wird von Laravel
| nicht ausgeführt. Leer = es gibt keine nicht-additiven Migrationen.
*/

return [
];
