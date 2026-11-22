<?php

namespace App\Http\Controllers\Web;

use App\Domain\Content\MenuCards;
use App\Http\Controllers\Controller;
use App\Models\DailyMenu;
use App\Models\MenuCard;
use App\Models\Restaurant;
use Illuminate\View\View;

/** /restaurant - uebertragen aus app/restaurant/page.tsx der Quelle. Rein lesend. */
class RestaurantPageController extends Controller
{
    private const DAY_NAMES = [2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag'];

    public function __invoke(): View
    {
        $restaurant = Restaurant::query()->where('slug', 'alter-telegraf')->first();

        // Tagesmenue: nur sichtbare Eintraege; je Wochentag der erste.
        $menus = $restaurant
            ? DailyMenu::query()->where('restaurant_id', $restaurant->id)->where('visible', true)->orderBy('id')->get()
            : collect();
        $days = [];
        foreach (self::DAY_NAMES as $weekday => $name) {
            $days[] = ['name' => $name, 'menu' => $menus->firstWhere('weekday', $weekday)];
        }

        // Kacheln der sieben Karten; verlinkt nur mit hinterlegter PDF.
        $withFile = $restaurant
            ? MenuCard::query()->where('restaurant_id', $restaurant->id)->whereNotNull('file_name')->where('file_name', '!=', '')->pluck('slug')->all()
            : [];
        $cards = [];
        foreach (MenuCards::forScope('SPEISEKARTE') as $i => $card) {
            $cards[] = [
                'number' => str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                'title' => $card['title'],
                'text' => $card['teaser'],
                'href' => in_array($card['slug'], $withFile, true) ? "/karten/{$card['slug']}" : null,
            ];
        }

        return view('public.restaurant', ['days' => $days, 'cards' => $cards]);
    }
}
