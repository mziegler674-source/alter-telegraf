<?php

namespace Database\Seeders;

use App\Models\DailyMenu;
use App\Models\MenuCard;
use App\Models\MenuItem;
use App\Models\Restaurant;
use App\Models\RoomType;
use App\Models\RoomTypeImage;
use Illuminate\Database\Seeder;

/**
 * NUR FUER DEN SEITENVERGLEICH (tests/Feature/Web/PageParityTest.php).
 *
 * Ergaenzt die Testdatenbank um KUENSTLICHE Inhalte, damit Zimmertexte,
 * Bilder, Tagesmenue und Speisekarte nicht nur im leeren Zustand
 * verglichen werden. Es sind Platzhaltertexte - keine Angaben des Betriebs,
 * nichts davon gelangt auf eine echte Seite.
 */
class ParitySeeder extends Seeder
{
    public function run(): void
    {
        // Kuenstliche Inhalte nur in der ruecksetzbaren Testdatenbank - nie in
        // der persoenlichen, Staging- oder Produktionsdatenbank.
        $database = (string) \Illuminate\Support\Facades\DB::connection()->getDatabaseName();
        if (! \App\Support\DatabaseGuard::isResettable($database)) {
            throw new \RuntimeException("ParitySeeder laeuft nur gegen ".\App\Support\DatabaseGuard::TEST_DATABASE.", nicht gegen '{$database}'.");
        }

        $this->call(HotelSeeder::class);

        $texts = [
            'EZ' => ['Testtext Einzelzimmer kurz.', "Testtext Einzelzimmer lang.\nZweite Zeile.", 14],
            'DZ' => ['Testtext Doppelzimmer kurz.', 'Testtext Doppelzimmer lang.', 20],
            'DZS' => [null, 'Testtext Schlafsofa lang.', null],
        ];

        foreach ($texts as $code => [$short, $long, $size]) {
            RoomType::query()->where('code', $code)->update(['short_description' => $short, 'description' => $long, 'size_sqm' => $size]);
        }

        $dz = RoomType::query()->where('code', 'DZ')->sole();
        foreach ([[2, false, 'Testbild B'], [1, true, 'Testbild A'], [3, false, null]] as $i => [$sort, $primary, $alt]) {
            RoomTypeImage::query()->firstOrCreate(
                ['room_type_id' => $dz->id, 'url' => "https://example.invalid/zimmer-{$i}.jpg"],
                ['sort_order' => $sort, 'is_primary' => $primary, 'alt' => $alt],
            );
        }

        $restaurant = Restaurant::query()->firstOrCreate(['slug' => 'alter-telegraf'], ['name' => 'Alter Telegraf']);

        foreach ([1 => ['Testgericht Dienstag', 'mit Beilage', '9,90'], 2 => ['Testgericht Mittwoch', null, '10,50'], 5 => ['Verborgenes Gericht', null, '1,00']] as $weekday => [$dish, $desc, $price]) {
            DailyMenu::query()->firstOrCreate(['restaurant_id' => $restaurant->id, 'weekday' => $weekday], [
                'dish' => $dish, 'description' => $desc, 'price' => $price, 'visible' => $weekday !== 5,
            ]);
        }

        foreach ([
            ['SPEISEKARTE', 'Testspeise A', 'Beschreibung A', '12.50', 10, true],
            ['SPEISEKARTE', 'Testspeise B', null, '8.00', 20, true],
            ['SPEISEKARTE', 'Inaktive Speise', null, '1.00', 30, false],
            ['GAESTEVERKAUF', 'Testgericht zum Mitnehmen', 'ganz', '14.90', 10, true],
        ] as [$menu, $name, $desc, $price, $sort, $active]) {
            MenuItem::query()->firstOrCreate(['restaurant_id' => $restaurant->id, 'menu' => $menu, 'name' => $name], [
                'description' => $desc, 'price' => $price, 'sort_order' => $sort, 'active' => $active,
            ]);
        }

        // Eine Karte mit kuenstlicher PDF (Kachel verlinkt), eine ohne Datei
        // (Kachel nicht klickbar) - die uebrigen fehlen ganz.
        $pdf = "%PDF-1.4
% kuenstliche Testdatei
";
        MenuCard::query()->firstOrCreate(['restaurant_id' => $restaurant->id, 'slug' => 'gourmet'], [
            'title' => 'Gourmet', 'file_name' => 'gourmet-test.pdf', 'data' => $pdf, 'size_bytes' => strlen($pdf),
        ]);
        MenuCard::query()->firstOrCreate(['restaurant_id' => $restaurant->id, 'slug' => 'nachspeisen'], ['title' => 'Nachspeisen']);
    }
}
