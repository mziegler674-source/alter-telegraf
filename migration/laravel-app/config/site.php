<?php

/*
| Stammdaten des Betriebs an EINER Stelle - uebertragen aus lib/site.ts und
| components/DeliveryLinks.tsx der Quelle (A @ acb5aae). Werte unveraendert;
| die Herkunft jeder Angabe ist in der Quelle dokumentiert. Was nicht belegt
| ist, steht hier nicht.
*/

return [
    'name' => 'Alter Telegraf',
    'long_name' => 'Alter Telegraf · Hendl-Eck Graz',
    'description' => 'Alter Telegraf – Hendl-Eck in Graz. Traditionelle österreichische Küche, gemütlicher Gastgarten und Zimmer mitten in der Stadt.',
    'og_description' => 'Traditionelle österreichische Küche, gemütlicher Gastgarten und Zimmer mitten in Graz.',
    'locale' => 'de_AT',

    // Fachliche Zeitzone. Gespeichert wird in UTC.
    'timezone' => env('HOTEL_TIMEZONE', 'Europe/Vienna'),

    'betrieb' => [
        'name' => 'Alter Telegraf',
        'zusatz' => 'Hendl-Eck',
        'ort' => 'Graz',
        'langName' => 'Alter Telegraf · Hendl-Eck Graz',
    ],

    'anschrift' => [
        'strasse' => 'Grabenstraße 12',
        'plz' => '8010',
        'stadt' => 'Graz',
        'land' => 'Österreich',
    ],

    'kontakt' => [
        'telefon' => '+43 316 686558',
        'telefonRoh' => '+43316686558',
        'fax' => '+43 316 686558-10',
        'email' => 'hotel@altertelegraf.at',
    ],

    'zeiten' => [
        'rezeption' => 'täglich 08:00 – 22:00 Uhr',
        'restaurant' => '10:00 – 22:00 Uhr, durchgehend warme Küche',
        'ruhetag' => 'Montag ist Ruhetag',
    ],

    'medieninhaber' => [
        'firma' => 'WFH Hotel-Gastronomie GmbH',
        'rechtsform' => 'Gesellschaft mit beschränkter Haftung',
        'inhaber' => 'Almir Causevic',
        'firmenbuch' => 'FN 333746 d',
        'firmenbuchgericht' => null,
        'uid' => 'ATU65173377',
        'uidBestaetigt' => true,
    ],

    'quellen' => [
        'website' => 'https://www.altertelegraf.at',
        'impressum' => 'https://www.altertelegraf.at/impressum/',
        'agbSeite' => 'https://www.altertelegraf.at/agb-stornierung/',
        'agbPdf' => 'https://www.altertelegraf.at/wp-content/uploads/2025/05/AGB-Storno-Hotellerie.pdf',
        'agbPdfEnglisch' => 'https://www.altertelegraf.at/wp-content/uploads/2025/05/agbh-englisch.pdf',
        'uidPruefung' => 'https://ec.europa.eu/taxation_customs/vies/',
    ],

    'stellen' => [
        'datenschutzbehoerde' => ['name' => 'Österreichische Datenschutzbehörde', 'anschrift' => 'Barichgasse 40–42, 1030 Wien', 'web' => 'https://www.dsb.gv.at'],
        'onlineStreitbeilegung' => ['name' => 'Internet Ombudsstelle', 'web' => 'https://www.ombudsstelle.at'],
    ],

    'dienstleister' => [
        'stripe' => ['name' => 'Stripe Payments Europe, Ltd.', 'sitz' => 'Dublin, Irland', 'zweck' => 'Zahlung und Kartengarantie', 'datenschutz' => 'https://stripe.com/at/privacy'],
        'google' => ['name' => 'Google Ireland Limited', 'sitz' => 'Dublin, Irland', 'zweck' => 'Kartenausschnitt auf der Restaurantseite (nur nach Klick)', 'datenschutz' => 'https://policies.google.com/privacy'],
    ],

    // Oeffentliche Seiten fuer Fussbereich und Sitemap.
    'seiten' => [
        ['href' => '/', 'titel' => 'Startseite'],
        ['href' => '/hotel', 'titel' => 'Zimmer'],
        ['href' => '/fruehstueck', 'titel' => 'Frühstück'],
        ['href' => '/restaurant', 'titel' => 'Restaurant'],
        ['href' => '/restaurant/speisekarte', 'titel' => 'Speisekarte'],
        ['href' => '/restaurant/gassenverkauf', 'titel' => 'Gassenverkauf'],
        ['href' => '/hotel/buchen', 'titel' => 'Zimmer buchen'],
    ],

    'rechtliches' => [
        ['href' => '/impressum', 'titel' => 'Impressum'],
        ['href' => '/datenschutz', 'titel' => 'Datenschutz'],
        ['href' => '/agb', 'titel' => 'AGB'],
        ['href' => '/stornobedingungen', 'titel' => 'Stornobedingungen'],
        ['href' => '/kontakt', 'titel' => 'Kontakt'],
    ],

    // Geprueft in der Quelle am 24.09.2026 (components/DeliveryLinks.tsx).
    'lieferdienste' => [
        ['name' => 'foodora', 'href' => 'https://www.foodora.at/restaurant/h2vj/restaurant-hendl-eck', 'color' => '#D61F62'],
        ['name' => 'Lieferando', 'href' => 'https://www.lieferando.at/speisekarte/restaurant-hendl-eck', 'color' => '#FF8000'],
        ['name' => 'Wolt', 'href' => 'https://wolt.com/en/aut/graz/restaurant/restaurant-hendl-eck', 'color' => '#00C2E8'],
    ],
];
