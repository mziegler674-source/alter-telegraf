<?php

namespace App\Http\Controllers\Admin\Restaurant;

use App\Domain\Content\MenuTemplates;
use App\Domain\Support\Js;
use App\Http\Admin\ApiRow;
use App\Http\Controllers\Controller;
use App\Models\DailyMenu;
use App\Models\MenuTemplate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /api/admin/tagesmenue - nach app/api/admin/tagesmenue/route.ts.
 * Speichert das Tagesmenue eines Wochentags (upsert je Restaurant und Tag)
 * und legt es als Vorlage ab, falls es sie noch nicht gibt.
 */
class DailyMenuController extends Controller
{
    private const DAY_NUMBERS = ['Dienstag' => 2, 'Mittwoch' => 3, 'Donnerstag' => 4, 'Freitag' => 5, 'Samstag' => 6, 'Sonntag' => 7];

    public function store(Request $request): JsonResponse
    {
        try {
            /** @var User|null $user */
            $user = $request->user();

            if (! $user) {
                return ReservationsController::json(['error' => 'Nicht angemeldet.'], 401);
            }

            if (! in_array($user->role, User::ROLES, true)) {
                return ReservationsController::json(['error' => 'Für diesen Bereich fehlt die Berechtigung.'], 403);
            }

            $body = ReservationsController::body($request);

            $selectedDay = is_string($body['selectedDay'] ?? null) ? $body['selectedDay'] : '';
            $dish = is_string($body['dish'] ?? null) ? Js::trim($body['dish']) : '';
            $description = is_string($body['description'] ?? null) ? Js::trim($body['description']) : '';
            $price = is_string($body['price'] ?? null) ? Js::trim($body['price']) : '';
            $visible = Js::truthy($body['visible'] ?? null);
            $weekday = self::DAY_NUMBERS[$selectedDay] ?? null;

            if (! $weekday) {
                return ReservationsController::json(['error' => 'Ungültiger Wochentag.'], 400);
            }
            if ($dish === '') {
                return ReservationsController::json(['error' => 'Bitte ein Gericht eingeben.'], 400);
            }
            if ($price === '') {
                return ReservationsController::json(['error' => 'Bitte einen Preis eingeben.'], 400);
            }

            $values = ['dish' => $dish, 'description' => $description !== '' ? $description : null, 'price' => $price, 'visible' => $visible];

            // upsert mit conflictOn (restaurant_id, weekday)
            DailyMenu::query()->upsert(
                [$values + ['weekday' => $weekday, 'restaurant_id' => $user->restaurant_id, 'created_at' => now()]],
                ['restaurant_id', 'weekday'],
                ['dish', 'description', 'price', 'visible'],
            );
            $menu = DailyMenu::query()->where('restaurant_id', $user->restaurant_id)->where('weekday', $weekday)->firstOrFail();

            // Ab hier ist das Tagesmenue GESPEICHERT; die Vorlagenliste darf das
            // nicht mehr als gescheitert erscheinen lassen. Verglichen wird in
            // PHP (NULL ist in SQL mit nichts gleich).
            $candidates = MenuTemplate::query()
                ->where('restaurant_id', $user->restaurant_id)
                ->where('dish', $dish)
                ->orderBy('id')
                ->get(['id', 'dish', 'description', 'price'])
                ->map(fn ($t) => ['id' => $t->id, 'dish' => $t->dish, 'description' => $t->description, 'price' => $t->price])
                ->all();

            $existing = MenuTemplates::findMatching($candidates, ['dish' => $dish, 'description' => $values['description'], 'price' => $price]);

            if ($existing) {
                return ReservationsController::json([
                    'success' => true,
                    'templateReused' => true,
                    'templateId' => $existing['id'],
                    'message' => 'Gespeichert. Dieses Menü war bereits als Vorlage vorhanden und wurde wiederverwendet.',
                    'menu' => ApiRow::of($menu),
                ]);
            }

            $template = MenuTemplate::query()->create([
                'dish' => $dish, 'description' => $values['description'], 'price' => $price, 'restaurant_id' => $user->restaurant_id,
            ]);

            return ReservationsController::json(['success' => true, 'templateReused' => false, 'templateId' => $template->id, 'menu' => ApiRow::of($menu)]);
        } catch (Throwable $e) {
            Log::error('Daily menu save error: '.$e->getMessage());

            return ReservationsController::json(['error' => 'Das Tagesmenü konnte nicht gespeichert werden.'], 500);
        }
    }
}
