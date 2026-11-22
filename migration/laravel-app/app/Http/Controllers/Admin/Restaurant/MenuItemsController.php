<?php

namespace App\Http\Controllers\Admin\Restaurant;

use App\Domain\Content\MenuTemplates;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/admin/speisekarte - Gerichte der Speisekarte und des Gassenverkaufs
 * (app/api/admin/speisekarte/route.ts). Fehler ueber HttpError wie handle().
 */
class MenuItemsController extends Controller
{
    private static function price(array $body): string
    {
        $value = MenuTemplates::parsePriceInput(In::requiredText($body, 'price', 'Preis', 20));

        if (! preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value)) {
            throw new HttpError(400, 'Bitte einen gültigen Preis eingeben, z. B. 16,90.');
        }

        return $value;
    }

    private static function parse(array $body): array
    {
        return [
            'menu' => In::enum($body, 'menu', 'Karte', MenuTemplates::MENU_KINDS),
            'name' => In::requiredText($body, 'name', 'Name', 120),
            'description' => In::text($body, 'description', 'Beschreibung', false, 300),
            'price' => self::price($body),
            'active' => In::bool($body, 'active'),
            'sort_order' => In::int($body, 'sortOrder', 'Sortierung', false, -9999, 9999) ?? 0,
        ];
    }

    private static function find(int $restaurantId, int $id): MenuItem
    {
        $item = MenuItem::query()->where('id', $id)->where('restaurant_id', $restaurantId)->first();

        if (! $item) {
            throw new HttpError(404, 'Gericht nicht gefunden.');
        }

        return $item;
    }

    public function index(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);
        $menu = $request->query('menu', 'SPEISEKARTE');

        if (! is_string($menu) || ! in_array($menu, MenuTemplates::MENU_KINDS, true)) {
            throw new HttpError(400, 'Unbekannte Karte.');
        }

        $items = MenuItem::query()
            ->where('restaurant_id', $user->restaurant_id)
            ->where('menu', $menu)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return ReservationsController::json(['items' => ApiRow::list($items)]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);
        $data = self::parse(In::body($request));

        $item = MenuItem::query()->create($data + ['restaurant_id' => $user->restaurant_id]);

        return ReservationsController::json(['item' => ApiRow::of($item->fresh())], 201);
    }

    public function update(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);
        $body = In::body($request);
        $item = self::find($user->restaurant_id, In::id($body));
        $scope = MenuItem::query()->where('id', $item->id)->where('restaurant_id', $user->restaurant_id)->toBase();

        // Wie in der Quelle ohne updatedAt (wird dort bei Gerichten nie gesetzt).
        if (($body['action'] ?? null) === 'setActive') {
            $scope->update(['active' => In::bool($body, 'active')]);
        } else {
            $scope->update(self::parse($body));
        }

        return ReservationsController::json(['item' => ApiRow::of(self::find($user->restaurant_id, $item->id))]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = AdminAuth::require($request);
        $id = In::id(In::body($request));
        self::find($user->restaurant_id, $id);
        MenuItem::query()->where('id', $id)->where('restaurant_id', $user->restaurant_id)->toBase()->delete();

        return ReservationsController::json(['success' => true]);
    }
}
