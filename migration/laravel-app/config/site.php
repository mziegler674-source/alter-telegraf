<?php

/*
| Angaben zum Betrieb fuer Seitentitel, Metadaten und Open Graph.
| Uebertragen aus lib/site.ts (BETRIEB) und app/layout.tsx der Quelle.
| Rechtliche Angaben (Impressum) werden mit den Rechtsseiten uebertragen
| und hier nicht veraendert.
*/

return [
    'name' => 'Alter Telegraf',
    'long_name' => 'Alter Telegraf · Hendl-Eck Graz',
    'description' => 'Alter Telegraf – Hendl-Eck in Graz. Traditionelle österreichische Küche, gemütlicher Gastgarten und Zimmer mitten in der Stadt.',
    'og_description' => 'Traditionelle österreichische Küche, gemütlicher Gastgarten und Zimmer mitten in Graz.',
    'locale' => 'de_AT',

    // Fachliche Zeitzone. Gespeichert wird in UTC.
    'timezone' => env('HOTEL_TIMEZONE', 'Europe/Vienna'),
];
