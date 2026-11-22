<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Leere Datenbank ohne Hotel: Listen melden hotelReady=false, schreibende
 * Endpunkte verlangen zuerst die Stammdaten (409 wie requireHotel der
 * Quelle), die Einstellungen legen das Haus an.
 */
class HotelWithoutMasterDataTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function ohne_hotel_erst_stammdaten_anlegen(): void
    {
        $admin = User::factory()->create();
        $api = fn (string $method, string $path, array $body = []) => $this->actingAs($admin)->json($method, "/api/admin/hotel/{$path}", $body);

        $this->assertNull($api('GET', 'einstellungen')->assertOk()->json('hotel'));
        $api('GET', 'zimmerarten')->assertOk()->assertExactJson(['hotelReady' => false, 'roomTypes' => []]);
        $api('GET', 'zimmer')->assertOk()->assertExactJson(['hotelReady' => false, 'rooms' => [], 'roomTypes' => []]);
        $api('GET', 'ausstattung')->assertOk()->assertExactJson(['hotelReady' => false, 'amenities' => [], 'roomTypes' => []]);
        $api('GET', 'zimmerbilder')->assertOk()->assertExactJson(['hotelReady' => false, 'roomTypes' => [], 'images' => []]);
        foreach (['gaeste', 'kalender', 'kanaele', 'buchungen'] as $path) {
            $api('GET', $path)->assertStatus(409)->assertExactJson(['error' => 'Bitte zuerst die Hotel-Stammdaten unter „Hotel“ speichern.']);
        }
        $api('POST', 'zimmerarten', ['code' => 'X'])->assertStatus(409);

        $created = $api('PUT', 'einstellungen', ['name' => 'Testhaus', 'slug' => 'testhaus', 'street' => 'Weg 1', 'postalCode' => '8010', 'city' => 'Graz',
            'countryCode' => 'AT', 'currency' => 'EUR', 'timezone' => 'Europe/Vienna'])->assertOk()->assertJsonPath('created', true)->json('hotel');
        $this->assertSame(['Testhaus', null, null], [$created['name'], $created['email'], $created['updatedAt']]);
        $this->assertSame(1, DB::table('hotels')->count());
        $api('GET', 'zimmerarten')->assertOk()->assertJsonPath('hotelReady', true);

        // Uebersichtsseite ohne Hotel wie in A: Hinweis und Nullwerte
        DB::table('hotels')->delete();
        $this->actingAs($admin)->get('/admin/hotel')->assertOk()->assertSee('Hotel-PMS')->assertSee('Es sind noch keine Hotel-Stammdaten gespeichert.');
    }
}
