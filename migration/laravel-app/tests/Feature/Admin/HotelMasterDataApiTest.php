<?php

namespace Tests\Feature\Admin;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\TestCase;

/**
 * Stammdaten der Hotelverwaltung wie die Endpunkte der Quelle:
 * einstellungen, zimmerarten, zimmer, ausstattung (+ zuordnung), zimmerbilder.
 * Bisher nur ueber den Browservergleich belegt; hier je Endpunkt mit
 * Pruefungen, Konflikten und Schutz abhaengiger Daten.
 */
class HotelMasterDataApiTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        $this->admin = User::factory()->create();
    }

    private function api(string $method, string $path, array $body = [])
    {
        return $this->actingAs($this->admin)->json($method, "/api/admin/hotel/{$path}", $body);
    }

    private function settings(array $over = []): array
    {
        return ['name' => 'Hotel Alter Telegraf', 'slug' => 'alter-telegraf', 'street' => 'Grabenstraße 12', 'postalCode' => '8010', 'city' => 'Graz',
            'countryCode' => 'at', 'currency' => 'eur', 'timezone' => 'Europe/Vienna', 'email' => 'hotel@test.invalid', 'checkInFrom' => '15:30', ...$over];
    }

    private function roomType(array $over = []): array
    {
        return ['code' => 'tz', 'name' => 'Turmzimmer', 'slug' => 'turmzimmer', 'standardOccupancy' => 2, 'maxOccupancy' => 3, 'pricingMode' => 'PER_ROOM', 'active' => true, ...$over];
    }

    #[Test]
    public function alle_stammdaten_nur_fuer_admin(): void
    {
        $employee = User::factory()->employee()->create();
        $paths = ['einstellungen', 'zimmerarten', 'zimmer', 'ausstattung', 'zimmerbilder'];
        foreach ($paths as $path) {
            $this->getJson("/api/admin/hotel/{$path}")->assertStatus(401);
        }
        foreach ($paths as $path) {
            $this->actingAs($employee)->getJson("/api/admin/hotel/{$path}")->assertStatus(403);
        }
        $this->actingAs($employee)->putJson('/api/admin/hotel/ausstattung/zuordnung', [])->assertStatus(403);
    }

    #[Test]
    public function einstellungen_pruefen_und_speichern(): void
    {
        $this->api('PUT', 'einstellungen', $this->settings(['email' => 'kein-at']))->assertStatus(400)->assertExactJson(['error' => 'E-Mail ist ungültig.']);
        $this->api('PUT', 'einstellungen', $this->settings(['timezone' => 'Mars/Olymp']))->assertStatus(400)->assertExactJson(['error' => 'Zeitzone ist ungültig (z. B. Europe/Vienna).']);
        $this->api('PUT', 'einstellungen', $this->settings(['countryCode' => 'A']))->assertStatus(400)->assertExactJson(['error' => 'Land muss ein zweistelliger ISO-Code sein (z. B. AT).']);
        $this->api('PUT', 'einstellungen', $this->settings(['currency' => 'E1R']))->assertStatus(400)->assertExactJson(['error' => 'Währung muss ein dreistelliger ISO-Code sein (z. B. EUR).']);
        $this->api('PUT', 'einstellungen', $this->settings(['city' => '  ']))->assertStatus(400)->assertExactJson(['error' => 'Ort ist erforderlich.']);
        $this->api('PUT', 'einstellungen', $this->settings(['checkInFrom' => '25:00']))->assertStatus(400)->assertExactJson(['error' => 'Check-in ab muss im Format HH:MM angegeben werden.']);
        $this->api('PUT', 'einstellungen', $this->settings(['slug' => 'Alter Telegraf']))->assertStatus(400)->assertExactJson(['error' => 'Slug darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten.']);

        $hotel = $this->api('PUT', 'einstellungen', $this->settings(['timezone' => 'europe/vienna']))->assertOk()->assertJsonPath('created', false)->json('hotel');
        $this->assertSame(['AT', 'EUR', '15:30:00', 'europe/vienna'], [$hotel['countryCode'], $hotel['currency'], $hotel['checkInFrom'], $hotel['timezone']]);
        $this->assertNotNull($hotel['updatedAt']);
        $this->assertSame(1, DB::table('hotels')->count());
        $this->assertSame('Hotel Alter Telegraf', $this->api('GET', 'einstellungen')->json('hotel.name'));
    }

    #[Test]
    public function zimmerarten_anlegen_aendern_und_schuetzen(): void
    {
        $this->api('POST', 'zimmerarten', $this->roomType(['maxOccupancy' => 1]))->assertStatus(400)
            ->assertExactJson(['error' => 'Maximalbelegung darf nicht kleiner als die Standardbelegung sein.']);
        $this->api('POST', 'zimmerarten', $this->roomType(['maxAdults' => 4]))->assertStatus(400)->assertExactJson(['error' => 'Maximale Erwachsene darf höchstens 3 sein.']);
        $this->api('POST', 'zimmerarten', $this->roomType(['pricingMode' => 'PRO_TAG']))->assertStatus(400)->assertExactJson(['error' => 'Preisart ist ungültig.']);
        $this->api('POST', 'zimmerarten', $this->roomType(['code' => 'a b']))->assertStatus(400)->assertExactJson(['error' => 'Code darf nur Buchstaben, Ziffern, _ und - enthalten.']);

        $created = $this->api('POST', 'zimmerarten', $this->roomType(['sizeSqm' => 28]))->assertCreated()->json('roomType');
        $this->assertSame(['TZ', 28, true, false, 0], [$created['code'], $created['sizeSqm'], $created['active'], $created['breakfastIncluded'], $created['sortOrder']]);
        $this->api('POST', 'zimmerarten', $this->roomType(['slug' => 'anders']))->assertStatus(409)->assertExactJson(['error' => 'Der Code „TZ“ wird bereits verwendet.']);
        $this->api('POST', 'zimmerarten', $this->roomType(['code' => 'TZ2']))->assertStatus(409)->assertExactJson(['error' => 'Der Slug „turmzimmer“ wird bereits verwendet.']);

        $this->api('PATCH', 'zimmerarten', $this->roomType(['id' => $created['id'], 'pricingMode' => 'PER_PERSON']))->assertOk()->assertJsonPath('roomType.pricingMode', 'PER_PERSON');
        $this->api('PATCH', 'zimmerarten', ['id' => $created['id'], 'action' => 'setActive', 'active' => false])->assertOk()->assertJsonPath('roomType.active', false);
        $this->api('PATCH', 'zimmerarten', $this->roomType(['id' => 999999]))->assertStatus(404)->assertExactJson(['error' => 'Zimmerart nicht gefunden.']);

        $row = collect($this->api('GET', 'zimmerarten')->assertJsonPath('hotelReady', true)->json('roomTypes'))->firstWhere('code', 'DZ');
        $this->assertGreaterThan(0, $row['rooms']);
        $dz = $this->type('DZ');
        $message = $this->api('DELETE', 'zimmerarten', ['id' => $dz->id])->assertStatus(409)->json('error');
        $this->assertStringStartsWith('Die Zimmerart kann nicht gelöscht werden, da noch abhängige Daten existieren: ', $message);
        $this->assertStringEndsWith('. Setzen Sie sie stattdessen auf inaktiv.', $message);
        $this->assertStringContainsString(Room::query()->where('room_type_id', $dz->id)->count().' Zimmer', $message);

        $this->api('DELETE', 'zimmerarten', ['id' => $created['id']])->assertOk()->assertExactJson(['success' => true]);
        $this->api('DELETE', 'zimmerarten', ['id' => $created['id']])->assertStatus(404);
    }

    #[Test]
    public function zimmer_anlegen_mit_fester_beschaffenheit(): void
    {
        $dz = $this->type('DZ');
        $base = ['number' => '99', 'roomTypeId' => $dz->id, 'status' => 'CLEAN', 'active' => true, 'bedType' => 'DOPPELBETT', 'maxOccupancy' => 2];

        $this->api('POST', 'zimmer', [...$base, 'roomTypeId' => 999999])->assertStatus(400)->assertExactJson(['error' => 'Bitte eine gültige Zimmerart wählen.']);
        $this->api('POST', 'zimmer', [...$base, 'bedType' => 'WASSERBETT'])->assertStatus(400)->assertExactJson(['error' => 'Bettart ist ungültig.']);
        $this->api('POST', 'zimmer', [...$base, 'status' => 'KAPUTT'])->assertStatus(400)->assertExactJson(['error' => 'Status ist ungültig.']);
        $this->api('POST', 'zimmer', [...$base, 'maxOccupancy' => 11])->assertStatus(400)->assertExactJson(['error' => 'Maximale Belegung darf höchstens 10 sein.']);

        $room = $this->api('POST', 'zimmer', [...$base, 'floor' => 3, 'notes' => 'Hofseite'])->assertCreated()->json('room');
        $this->assertSame(['99', 3, 'DOPPELBETT', 2, '1 Doppelbett'], [$room['number'], $room['floor'], $room['bedType'], $room['maxOccupancy'], $room['bedConfiguration']]);
        $existing = Room::query()->where('id', '!=', $room['id'])->orderBy('id')->first();
        $this->api('POST', 'zimmer', [...$base, 'number' => $existing->number])->assertStatus(409)
            ->assertExactJson(['error' => "Die Zimmernummer „{$existing->number}“ ist in diesem Hotel bereits vergeben."]);

        // Aenderung: Bettart und Belegung bleiben fest
        $this->api('PATCH', 'zimmer', [...$base, 'id' => $room['id'], 'bedType' => 'ZWEI_EINZELBETTEN', 'maxOccupancy' => 9, 'floor' => 4])->assertOk()
            ->assertJsonPath('room.bedType', 'DOPPELBETT')->assertJsonPath('room.maxOccupancy', 2)->assertJsonPath('room.floor', 4);
        $this->api('PATCH', 'zimmer', ['id' => $room['id'], 'action' => 'setStatus', 'status' => 'DIRTY'])->assertOk()->assertJsonPath('room.status', 'DIRTY');
        $this->api('PATCH', 'zimmer', ['id' => $room['id'], 'action' => 'setActive', 'active' => false])->assertOk()->assertJsonPath('room.active', false);

        $numbers = array_column($this->api('GET', 'zimmer')->json('rooms'), 'number');
        $sorted = $numbers;
        natsort($sorted);
        $this->assertSame(array_values($sorted), $numbers);

        $this->api('DELETE', 'zimmer', ['id' => $room['id']])->assertOk();
        $this->api('DELETE', 'zimmer', ['id' => $room['id']])->assertStatus(404)->assertExactJson(['error' => 'Zimmer nicht gefunden.']);
    }

    #[Test]
    public function zimmer_mit_buchung_wird_nicht_geloescht(): void
    {
        [$in, $out] = self::sameYearRange(10, 2);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest()]))->assertCreated();
        $room = Room::query()->where('room_type_id', $this->type('DZ')->id)->orderBy('id')->first();
        DB::table('booking_rooms')->update(['room_id' => $room->id]);

        $this->api('DELETE', 'zimmer', ['id' => $room->id])->assertStatus(409)
            ->assertExactJson(['error' => 'Das Zimmer ist 1 Buchungsposition(en) zugeordnet und kann nicht gelöscht werden. Setzen Sie es stattdessen auf inaktiv.']);
    }

    #[Test]
    public function ausstattung_und_zuordnung(): void
    {
        $confirmed = ['WLAN', 'SAT_TV', 'KLIMA', 'BAD_WC', 'FOEHN', 'SAFE'];
        $present = DB::table('amenities')->whereIn('code', $confirmed)->count();
        $this->api('POST', 'ausstattung', ['action' => 'createExamples'])->assertCreated()->assertExactJson(['created' => 6 - $present]);
        $this->assertSame($confirmed, DB::table('amenities')->whereIn('code', $confirmed)->orderBy('sort_order')->pluck('code')->all());
        $this->api('POST', 'ausstattung', ['action' => 'createExamples'])->assertCreated()->assertExactJson(['created' => 0]);

        $balkon = $this->api('POST', 'ausstattung', ['code' => 'balkon', 'name' => 'Balkon'])->assertCreated()->json('amenity');
        $this->assertSame(['BALKON', 0, null], [$balkon['code'], $balkon['sortOrder'], $balkon['icon']]);
        $this->api('POST', 'ausstattung', ['code' => 'BALKON', 'name' => 'Noch einer'])->assertStatus(409)->assertExactJson(['error' => 'Der Code „BALKON“ wird bereits verwendet.']);
        $this->api('PATCH', 'ausstattung', ['id' => $balkon['id'], 'code' => 'BALKON', 'name' => 'Balkon', 'sortOrder' => 5])->assertOk()->assertJsonPath('amenity.sortOrder', 5);
        $this->api('PATCH', 'ausstattung', ['id' => 999999, 'code' => 'X', 'name' => 'X'])->assertStatus(404)->assertExactJson(['error' => 'Ausstattung nicht gefunden.']);

        $dz = $this->type('DZ');
        $wlan = DB::table('amenities')->where('code', 'WLAN')->value('id');
        $this->api('PUT', 'ausstattung/zuordnung', ['roomTypeId' => $dz->id, 'amenityIds' => 'WLAN'])->assertStatus(400)->assertExactJson(['error' => 'Ungültige Ausstattungsauswahl.']);
        $this->api('PUT', 'ausstattung/zuordnung', ['roomTypeId' => $dz->id, 'amenityIds' => [0]])->assertStatus(400)->assertExactJson(['error' => 'Ungültige Ausstattungsauswahl.']);
        $this->api('PUT', 'ausstattung/zuordnung', ['roomTypeId' => $dz->id, 'amenityIds' => [999999]])->assertStatus(400)->assertExactJson(['error' => 'Mindestens eine Ausstattung gehört nicht zu diesem Hotel.']);
        $this->api('PUT', 'ausstattung/zuordnung', ['roomTypeId' => 999999, 'amenityIds' => []])->assertStatus(404)->assertExactJson(['error' => 'Zimmerart nicht gefunden.']);
        $this->api('PUT', 'ausstattung/zuordnung', ['roomTypeId' => $dz->id, 'amenityIds' => [(string) $wlan, $balkon['id'], $wlan]])->assertOk()
            ->assertExactJson(['roomTypeId' => $dz->id, 'amenityIds' => [(int) $wlan, $balkon['id']]]);

        $listed = collect($this->api('GET', 'ausstattung')->json('roomTypes'))->firstWhere('id', $dz->id);
        $this->assertSame([(int) $wlan, $balkon['id']], $listed['amenityIds']);
        $this->api('DELETE', 'ausstattung', ['id' => $balkon['id']])->assertStatus(409)
            ->assertExactJson(['error' => 'Die Ausstattung ist noch 1 Zimmerart(en) zugeordnet. Bitte zuerst die Zuordnungen entfernen.']);
        $this->api('PUT', 'ausstattung/zuordnung', ['roomTypeId' => $dz->id, 'amenityIds' => []])->assertOk();
        $this->api('DELETE', 'ausstattung', ['id' => $balkon['id']])->assertOk()->assertExactJson(['success' => true]);
    }

    #[Test]
    public function zimmerbilder_hochladen_reihenfolge_und_hauptbild(): void
    {
        $dz = $this->type('DZ');
        $png = UploadedFile::fake()->createWithContent('zimmer.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $upload = fn (array $data) => $this->actingAs($this->admin)->post('/api/admin/hotel/zimmerbilder', $data, ['Accept' => 'application/json']);

        $upload(['file' => $png])->assertStatus(400)->assertExactJson(['error' => 'Bitte eine Zimmerart wählen.']);
        $upload(['roomTypeId' => 999999, 'file' => $png])->assertStatus(404)->assertExactJson(['error' => 'Zimmerart nicht gefunden.']);
        $upload(['roomTypeId' => $dz->id])->assertStatus(400)->assertExactJson(['error' => 'Bitte eine Bilddatei auswählen.']);
        $upload(['roomTypeId' => $dz->id, 'file' => UploadedFile::fake()->createWithContent('kein-bild.png', 'Das ist nur Text mit falscher Endung.')])->assertStatus(400)
            ->assertExactJson(['error' => 'Die Datei ist kein Bild im Format JPEG, PNG oder WebP.']);
        $upload(['roomTypeId' => $dz->id, 'file' => UploadedFile::fake()->create('gross.png', 7 * 1024)])->assertStatus(400)
            ->assertExactJson(['error' => 'Das Bild ist zu groß (maximal 6 MB).']);

        $first = $upload(['roomTypeId' => $dz->id, 'file' => $png, 'alt' => ' Blick '])->assertCreated()->assertJsonPath('contentType', 'image/png')->json('id');
        $second = $upload(['roomTypeId' => $dz->id, 'file' => $png])->assertCreated()->json('id');

        $images = collect($this->api('GET', 'zimmerbilder')->json('images'))->where('roomTypeId', $dz->id)->values();
        $this->assertSame([$first, $second], $images->pluck('id')->all());
        $this->assertSame([true, false], $images->pluck('isPrimary')->all());
        $this->assertSame(['Blick', true, 'zimmer.png'], [$images[0]['alt'], $images[0]['hasFile'], $images[0]['fileName']]);
        $this->assertStringNotContainsString('"data"', $this->api('GET', 'zimmerbilder')->getContent());

        $this->api('PATCH', 'zimmerbilder', ['id' => $second, 'action' => 'makePrimary'])->assertOk();
        $this->api('PATCH', 'zimmerbilder', ['id' => $second, 'action' => 'move', 'direction' => 'up'])->assertOk()->assertJsonPath('moved', true);
        $this->api('PATCH', 'zimmerbilder', ['id' => $second, 'action' => 'move', 'direction' => 'up'])->assertOk()->assertJsonPath('moved', false);
        $this->api('PATCH', 'zimmerbilder', ['id' => $first, 'alt' => 'Neuer Text'])->assertOk();
        $images = collect($this->api('GET', 'zimmerbilder')->json('images'))->where('roomTypeId', $dz->id)->values();
        $this->assertSame([[$second, true], [$first, false]], $images->map(fn ($i) => [$i['id'], $i['isPrimary']])->all());
        $this->assertSame('Neuer Text', $images[1]['alt']);

        // Hauptbild loeschen: das naechste uebernimmt
        $this->api('DELETE', 'zimmerbilder', ['id' => $second])->assertOk();
        $this->assertTrue(collect($this->api('GET', 'zimmerbilder')->json('images'))->firstWhere('id', $first)['isPrimary']);
        $this->api('DELETE', 'zimmerbilder', ['id' => 999999])->assertStatus(404)->assertExactJson(['error' => 'Bild nicht gefunden.']);
    }
}
