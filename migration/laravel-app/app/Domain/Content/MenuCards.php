<?php

namespace App\Domain\Content;

/**
 * Die Karten des Hauses (je eine PDF) - uebertragen aus lib/menu/cards.ts.
 * Reihenfolge und Titel fix; der Betrieb tauscht nur die PDF aus. Die PDFs
 * selbst liegen in der Datenbank (menu_cards.data) und werden NICHT
 * mitgeliefert - sie kommen mit der Datenuebernahme.
 */
final class MenuCards
{
    public const MAX_PDF_BYTES = 4 * 1024 * 1024;

    public const LIST = [
        ['scope' => 'SPEISEKARTE', 'slug' => 'hendl-spezialitaeten', 'title' => 'Hendl-Spezialitäten', 'teaser' => 'Knuspriges Hendl und ausgewählte Geflügelgerichte – das Herzstück unseres Hendl-Ecks.'],
        ['scope' => 'SPEISEKARTE', 'slug' => 'suppen-salate-beilagen', 'title' => 'Suppen, hausgemachte Salate & Beilagen', 'teaser' => 'Frische Vorspeisen, hausgemachte Salate und Beilagen zu unseren Hauptgerichten.'],
        ['scope' => 'SPEISEKARTE', 'slug' => 'fisch-vegetarisch', 'title' => 'Fischgerichte & Vegetarisch', 'teaser' => 'Fischgerichte und vegetarische Speisen aus unserer Küche.'],
        ['scope' => 'SPEISEKARTE', 'slug' => 'gourmet', 'title' => 'Gourmet', 'teaser' => 'Unsere Gourmet-Karte.'],
        ['scope' => 'SPEISEKARTE', 'slug' => 'nachspeisen', 'title' => 'Nachspeisen', 'teaser' => 'Süße Klassiker und hausgemachte Strudel runden den Besuch bei uns ab.'],
        ['scope' => 'SPEISEKARTE', 'slug' => 'getraenkekarte', 'title' => 'Getränkekarte', 'teaser' => 'Vom erfrischenden Getränk bis zum gemütlichen Ausklang – passend zu Ihrem Besuch.'],
        ['scope' => 'SPEISEKARTE', 'slug' => 'weinkarte', 'title' => 'Weinkarte', 'teaser' => 'Unsere Weinauswahl.'],
        ['scope' => 'GASSENVERKAUF', 'slug' => 'gassenkarte', 'title' => 'Gassenkarte', 'teaser' => 'Unsere gesamte Auswahl zum Mitnehmen - alles in einer Karte, zum Ansehen und Ausdrucken.'],
    ];

    public static function forScope(string $scope): array
    {
        return array_values(array_filter(self::LIST, fn ($c) => $c['scope'] === $scope));
    }

    public static function slugs(): array
    {
        return array_column(self::LIST, 'slug');
    }

    public static function gassenkarte(): array
    {
        return self::forScope('GASSENVERKAUF')[0];
    }

    public static function formatBytes(int $bytes): string
    {
        return match (true) {
            $bytes < 1024 => "{$bytes} B",
            $bytes < 1024 * 1024 => \App\Domain\Support\Js::round($bytes / 1024).' KB',
            default => number_format($bytes / 1024 / 1024, 1, '.', '').' MB',
        };
    }
}
