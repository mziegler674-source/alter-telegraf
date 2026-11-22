<?php

namespace App\Domain\Content;

use App\Domain\Support\Js;
use App\Domain\Support\Money;

/**
 * Menuevorlagen und Preiseingaben - nach lib/menu/constants.ts der Quelle.
 */
final class MenuTemplates
{
    public const MENU_KINDS = ['SPEISEKARTE', 'GAESTEVERKAUF'];

    public const MENU_LABELS = ['SPEISEKARTE' => 'Speisekarte', 'GAESTEVERKAUF' => 'Gassenverkauf'];

    private static function comparable(mixed $value): string
    {
        return $value === null ? '' : Js::trim(Js::toJsString($value));
    }

    private static function priceComparable(mixed $value): string
    {
        // Number(String(wert).replace(",", ".")) - nur das erste Komma
        $number = Js::toNumber(preg_replace('/,/', '.', Js::toJsString($value), 1));

        return is_finite((float) $number) ? Money::toFixed2((float) $number) : Js::trim(Js::toJsString($value));
    }

    /**
     * findMatchingTemplate: Leerraum am Rand zaehlt nicht, fehlende
     * Beschreibung = "", Preis als Zahl mit zwei Stellen ("17.5" == "17.50").
     *
     * @param  list<array{id: int, dish: string, description: ?string, price: string|int|float}>  $templates
     */
    public static function findMatching(array $templates, array $wanted): ?array
    {
        $dish = self::comparable($wanted['dish']);
        $description = self::comparable($wanted['description']);
        $price = self::priceComparable($wanted['price']);

        foreach ($templates as $t) {
            if (self::comparable($t['dish']) === $dish
                && self::comparable($t['description']) === $description
                && self::priceComparable($t['price']) === $price) {
                return $t;
            }
        }

        return null;
    }

    /** "16,90" -> "16.90": trim, Leerraum entfernen, erstes Komma -> Punkt. */
    public static function parsePriceInput(string $value): string
    {
        return (string) preg_replace('/,/', '.', (string) preg_replace('/['.Js::WS.']/u', '', Js::trim($value)), 1);
    }
}
