<?php

namespace App\Domain\Content;

/**
 * Die Fruehstuecksfotos des Hauses - uebertragen aus lib/fruehstueck.ts.
 * Beschreibungen nennen, was tatsaechlich zu sehen ist. Drei Aufnahmen mit
 * erkennbaren Mitarbeitern sind wie in der Quelle NICHT enthalten
 * (Einwilligung nach § 78 UrhG nicht dokumentiert).
 */
final class Fruehstueck
{
    public const TITELBILD = [
        'datei' => 'fruehstuecksraum-tische',
        'beschreibung' => 'Der Frühstücksraum mit eingedeckten Tischen, hellen Stühlen und Bankpolstern entlang der Fensterseite.',
    ];

    public const FOTOS = [
        self::TITELBILD,
        ['datei' => 'fruehstuecksraum-weit', 'beschreibung' => 'Blick durch den Frühstücksraum: eingedeckte Tische, helle Stühle und gerahmte Bilder an den Wänden.'],
        ['datei' => 'fruehstuecksraum-glaeser', 'beschreibung' => 'Der Frühstücksraum von der Buffetseite aus, im Vordergrund gestapelte Gläser und eine Warmhaltestation.'],
        ['datei' => 'gedeckter-tisch', 'beschreibung' => 'Ein eingedeckter Tisch mit Salz, Pfeffer und Serviettenhalter auf heller Steinplatte.'],
        ['datei' => 'zeitungen', 'beschreibung' => 'Mehrere Tageszeitungen liegen für die Gäste auf einer Ablage bereit.'],
        ['datei' => 'buffet-gebaeck', 'beschreibung' => 'Das Buffet mit Körben voll Semmeln und Gebäck, daneben Teller und Besteck.'],
        ['datei' => 'buffet-koerbe', 'beschreibung' => 'Gebäckkörbe mit Semmeln und dunklem Gebäck auf der Buffetablage.'],
        ['datei' => 'gebaeck-weckerl', 'beschreibung' => 'Ein Korb mit Sesam- und Mohnweckerln.'],
        ['datei' => 'brotkorb', 'beschreibung' => 'Dunkles Brot in Scheiben in einem Weidenkorb.'],
        ['datei' => 'buffet-uebersicht', 'beschreibung' => 'Das Buffet mit Tellerstapeln, Aufstrichen in Portionspackungen und Körben auf einer Steinablage.'],
        ['datei' => 'aufschnitt', 'beschreibung' => 'Eine Platte mit Schinken, Salami und Käse, daneben eine Servierzange.'],
        ['datei' => 'lachs', 'beschreibung' => 'Geräucherter Lachs auf einer Platte mit Vorlegegabel, daneben Weichkäse.'],
        ['datei' => 'kaese-schnittkaese', 'beschreibung' => 'Schnittkäse in Scheiben auf einer Platte, daneben Salami.'],
        ['datei' => 'kaese-weichkaese', 'beschreibung' => 'Weichkäse und Blauschimmelkäse auf einer Käseplatte.'],
        ['datei' => 'eier', 'beschreibung' => 'Mehrere braune Eier in einem weißen Tuch.'],
        ['datei' => 'muesli-spender', 'beschreibung' => 'Zwei Spender mit Cornflakes und Müsli, daneben stehen Schälchen bereit.'],
        ['datei' => 'obst-zitrusfruechte', 'beschreibung' => 'Eine Schale mit Zitronen, daneben Kiwis und dunkle Früchte.'],
        ['datei' => 'obst-aepfel', 'beschreibung' => 'Äpfel in einem Drahtkorb.'],
        ['datei' => 'espresso', 'beschreibung' => 'Frisch gebrühter Kaffee läuft aus der Siebträgermaschine in eine Tasse.'],
        ['datei' => 'kaffeetassen', 'beschreibung' => 'Zwei Tassen stehen unter der Kaffeemaschine bereit.'],
        ['datei' => 'milchschaum', 'beschreibung' => 'Milchschaum wird mit einem Löffel auf einen Kaffee gesetzt.'],
        ['datei' => 'kaffee-und-tee', 'beschreibung' => 'Eine Thermoskanne, gestapelte Tassen und eine Auswahl an Teesorten.'],
        ['datei' => 'luster', 'beschreibung' => 'Ein Kristallluster im Gastbereich aus der Nähe.'],
    ];

    /** Auswahl der Slideshow (ohne Titelbild). */
    public const SLIDESHOW_DATEIEN = ['buffet-gebaeck', 'gebaeck-weckerl', 'espresso', 'lachs', 'eier', 'brotkorb', 'aufschnitt', 'obst-zitrusfruechte', 'fruehstuecksraum-weit', 'muesli-spender'];

    public static function pfad(string $datei, int $breite): string
    {
        return "/images/fruehstueck/{$datei}-{$breite}.webp";
    }

    public static function satz(string $datei): string
    {
        return self::pfad($datei, 800).' 800w, '.self::pfad($datei, 1600).' 1600w';
    }

    /** @return list<array{datei: string, beschreibung: string}> */
    public static function slideshow(): array
    {
        return array_map(function (string $datei) {
            foreach (self::FOTOS as $foto) {
                if ($foto['datei'] === $datei) {
                    return $foto;
                }
            }
            throw new \LogicException("Unbekanntes Frühstücksfoto: {$datei}");
        }, self::SLIDESHOW_DATEIEN);
    }
}
