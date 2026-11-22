<?php

namespace Tests\Feature\Admin;

use App\Models\DailyMenu;
use App\Models\EmailLog;
use App\Models\MenuCard;
use App\Models\MenuItem;
use App\Models\MenuTemplate;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * JSON-Endpunkte der Restaurantverwaltung gegen das Verhalten der Quelle
 * (app/api/admin/{reservations,tagesmenue,menue-vorlagen,speisekarte,karten}).
 */
class RestaurantAdminApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['restaurant_id' => Restaurant::factory()->create(['slug' => 'alter-telegraf'])->id]);
    }

    private function reservation(array $over = [], ?int $restaurantId = null): Reservation
    {
        return Reservation::query()->create($over + [
            'restaurant_id' => $restaurantId ?? $this->admin->restaurant_id,
            'first_name' => 'Anna', 'last_name' => 'Gast', 'email' => 'anna@example.invalid', 'phone' => '+43 660 1',
            'reservation_date' => '2026-12-02 00:00:00', 'reservation_time' => '18:00', 'guests' => 2, 'status' => 'NEW',
        ]);
    }

    private function as(?User $user = null): static
    {
        return $this->actingAs($user ?? $this->admin);
    }

    // ------------------------------------------------------------- Zugriff

    #[Test]
    public function ohne_anmeldung_und_mit_fremder_rolle_wie_die_quelle(): void
    {
        foreach ([['getJson', '/api/admin/reservations'], ['getJson', '/api/admin/menue-vorlagen'], ['postJson', '/api/admin/tagesmenue'],
            ['getJson', '/api/admin/speisekarte'], ['getJson', '/api/admin/karten'], ['patchJson', '/api/admin/reservations']] as [$m, $url]) {
            $this->{$m}($url)->assertStatus(401)->assertExactJson(['error' => 'Nicht angemeldet.']);
        }

        $stranger = User::factory()->role('gast')->create();
        // Aeltere Endpunkte: unbekannte Rolle -> 401 (getAuthenticatedUser liefert null)
        $this->as($stranger)->getJson('/api/admin/reservations')->assertStatus(401);
        $this->as($stranger)->getJson('/api/admin/menue-vorlagen')->assertStatus(401);
        // requireAdmin bzw. Tagesmenue: 403
        $this->as($stranger)->postJson('/api/admin/tagesmenue', [])->assertStatus(403)->assertExactJson(['error' => 'Für diesen Bereich fehlt die Berechtigung.']);
        $this->as($stranger)->getJson('/api/admin/speisekarte')->assertStatus(403);

        // Mitarbeiter duerfen den Restaurantbereich verwalten.
        $this->as(User::factory()->employee()->create())->getJson('/api/admin/speisekarte')->assertOk();
    }

    // ------------------------------------------------------- Reservierungen

    #[Test]
    public function reservierungen_eigenes_restaurant_sortiert_im_format_der_quelle(): void
    {
        $b = $this->reservation(['reservation_date' => '2026-12-03 00:00:00', 'reservation_time' => '12:00']);
        $a2 = $this->reservation(['reservation_time' => '19:00']);
        $a1 = $this->reservation(['reservation_time' => '11:30', 'message' => 'Hallo']);
        $this->reservation([], Restaurant::factory()->create()->id);

        $res = $this->as()->getJson('/api/admin/reservations')->assertOk();

        $this->assertTrue($res->json('success'));
        $this->assertSame([$a1->id, $a2->id, $b->id], array_column($res->json('reservations'), 'id'));

        $row = $res->json('reservations.0');
        $keys = array_keys($row);
        sort($keys);
        $this->assertSame(['createdAt', 'email', 'firstName', 'guests', 'id', 'lastName', 'message', 'phone', 'reservationDate', 'reservationTime', 'restaurantId', 'status'], $keys, 'genau die Felder des Contracts');
        $this->assertSame('2026-12-02T00:00:00Z', $row['reservationDate'], 'Temporal.Instant');
        $this->assertSame(2, $row['guests']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$/', $row['createdAt']);
    }

    #[Test]
    public function bestaetigen_schickt_zusage_einmal_und_erneut_senden(): void
    {
        $r = $this->reservation();

        $res = $this->as()->patchJson('/api/admin/reservations', ['id' => (string) $r->id, 'status' => 'CONFIRMED'])->assertOk();
        $this->assertSame('CONFIRMED', $res->json('reservation.status'));
        $this->assertSame(['status' => 'SENT', 'error' => null, 'attempt' => 1], $res->json('mail'));
        $this->assertSame('CONFIRMED', $r->fresh()->status);

        // Erneut bestaetigen: keine zweite Zusage
        $this->assertNull($this->as()->patchJson('/api/admin/reservations', ['id' => $r->id, 'status' => 'CONFIRMED'])->json('mail'));

        // Erneut senden: Variante passend zum Status, Status bleibt
        $res = $this->as()->patchJson('/api/admin/reservations', ['id' => $r->id, 'resend' => true])->assertOk();
        $this->assertSame(2, $res->json('mail.attempt'));
        $this->assertSame(2, EmailLog::query()->where('type', 'RESTAURANT_RESERVATION_CONFIRMED')->count());

        $n = $this->reservation();
        $this->as()->patchJson('/api/admin/reservations', ['id' => $n->id, 'resend' => true]);
        $this->assertSame(1, EmailLog::query()->where('type', 'RESTAURANT_RESERVATION_RECEIVED')->count());

        $this->as()->patchJson('/api/admin/reservations', ['id' => $n->id, 'status' => 'REJECTED'])->assertJson(['mail' => null]);
    }

    #[Test]
    public function reservierung_aendern_fehlerfaelle(): void
    {
        $fremd = $this->reservation([], Restaurant::factory()->create()->id);
        $r = $this->reservation();

        $this->as()->patchJson('/api/admin/reservations', ['id' => 0, 'status' => 'NEW'])->assertStatus(400)->assertExactJson(['error' => 'Ungültige Reservierungs-ID.']);
        $this->as()->patchJson('/api/admin/reservations', ['id' => 1.5, 'status' => 'NEW'])->assertStatus(400);
        $this->as()->patchJson('/api/admin/reservations', ['id' => $r->id, 'status' => 'new'])->assertStatus(400)->assertExactJson(['error' => 'Ungültiger Reservierungsstatus.']);
        $this->as()->patchJson('/api/admin/reservations', ['id' => $fremd->id, 'status' => 'NEW'])->assertStatus(404)->assertExactJson(['error' => 'Reservierung nicht gefunden.']);
        $this->as()->call('PATCH', '/api/admin/reservations', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '{kaputt')
            ->assertStatus(500)->assertExactJson(['error' => 'Der Reservierungsstatus konnte nicht geändert werden.']);

        $this->as()->deleteJson('/api/admin/reservations', ['id' => $fremd->id])->assertStatus(404);
        $this->as()->deleteJson('/api/admin/reservations', ['id' => 'x'])->assertStatus(400);
        $this->as()->deleteJson('/api/admin/reservations', ['id' => $r->id])->assertOk()->assertExactJson(['success' => true]);
        $this->assertNull($r->fresh());
        $this->assertNotNull($fremd->fresh());
    }

    // ------------------------------------------------- Tagesmenue / Vorlagen

    #[Test]
    public function tagesmenue_upsert_und_vorlage_wird_wiederverwendet(): void
    {
        $body = ['selectedDay' => 'Mittwoch', 'dish' => '  Schnitzel ', 'description' => '', 'price' => '17.5', 'visible' => 1];

        $first = $this->as()->postJson('/api/admin/tagesmenue', $body)->assertOk();
        $this->assertFalse($first->json('templateReused'));
        $menu = array_intersect_key($first->json('menu'), array_flip(['weekday', 'dish', 'description', 'price', 'visible']));
        ksort($menu);
        $this->assertSame(['description' => null, 'dish' => 'Schnitzel', 'price' => '17.5', 'visible' => true, 'weekday' => 3], $menu);

        // Gleiches Menue mit "17.50" und Leerraum: Vorlage wird wiederverwendet, Menue aktualisiert
        $second = $this->as()->postJson('/api/admin/tagesmenue', ['price' => '17.50', 'visible' => false] + $body)->assertOk();
        $this->assertTrue($second->json('templateReused'));
        $this->assertSame($first->json('templateId'), $second->json('templateId'));
        $this->assertSame('Gespeichert. Dieses Menü war bereits als Vorlage vorhanden und wurde wiederverwendet.', $second->json('message'));
        $this->assertSame(1, DailyMenu::query()->count());
        $this->assertSame(1, MenuTemplate::query()->count());
        $this->assertFalse(DailyMenu::query()->sole()->visible);
        $this->assertSame($first->json('menu.id'), $second->json('menu.id'));
        $this->assertSame($first->json('menu.createdAt'), $second->json('menu.createdAt'));

        $this->as()->postJson('/api/admin/tagesmenue', ['selectedDay' => 'Montag'] + $body)->assertStatus(400)->assertExactJson(['error' => 'Ungültiger Wochentag.']);
        $this->as()->postJson('/api/admin/tagesmenue', ['dish' => ' '] + $body)->assertStatus(400)->assertExactJson(['error' => 'Bitte ein Gericht eingeben.']);
        $this->as()->postJson('/api/admin/tagesmenue', ['price' => 5] + $body)->assertStatus(400)->assertExactJson(['error' => 'Bitte einen Preis eingeben.']);
    }

    #[Test]
    public function vorlagen_liste_und_loeschen_nur_eigene(): void
    {
        $own = MenuTemplate::query()->create(['dish' => 'Gulasch', 'description' => null, 'price' => '12', 'restaurant_id' => $this->admin->restaurant_id]);
        $other = MenuTemplate::query()->create(['dish' => 'X', 'price' => '1', 'restaurant_id' => Restaurant::factory()->create()->id]);

        $this->as()->getJson('/api/admin/menue-vorlagen')->assertOk()
            ->assertExactJson(['templates' => [['id' => $own->id, 'dish' => 'Gulasch', 'description' => null, 'price' => '12']]]);

        $this->as()->deleteJson('/api/admin/menue-vorlagen', ['id' => $other->id])->assertStatus(404)->assertExactJson(['error' => 'Menüvorlage nicht gefunden.']);
        $this->as()->deleteJson('/api/admin/menue-vorlagen', ['id' => -1])->assertStatus(400)->assertExactJson(['error' => 'Ungültige Menü-ID.']);
        $this->as()->deleteJson('/api/admin/menue-vorlagen', ['id' => $own->id])->assertOk();
        $this->assertSame(1, MenuTemplate::query()->count());
    }

    // ----------------------------------------------------------- Speisekarte

    #[Test]
    public function speisekarte_anlegen_aendern_loeschen(): void
    {
        $res = $this->as()->postJson('/api/admin/speisekarte', ['menu' => 'GAESTEVERKAUF', 'name' => ' Hendl ', 'price' => ' 16,9 ', 'active' => true])->assertCreated();
        $item = $res->json('item');
        $this->assertSame(['GAESTEVERKAUF', 'Hendl', null, '16.90', true, 0, null], [$item['menu'], $item['name'], $item['description'], $item['price'], $item['active'], $item['sortOrder'], $item['updatedAt']]);

        $this->as()->postJson('/api/admin/speisekarte', ['menu' => 'GAESTEVERKAUF', 'name' => 'A', 'price' => '9', 'sortOrder' => -5]);
        $this->assertSame(['A', 'Hendl'], array_column($this->as()->getJson('/api/admin/speisekarte?menu=GAESTEVERKAUF')->json('items'), 'name'));
        $this->assertSame([], $this->as()->getJson('/api/admin/speisekarte')->json('items'), 'Standard: SPEISEKARTE');
        $this->as()->getJson('/api/admin/speisekarte?menu=WEIN')->assertStatus(400)->assertExactJson(['error' => 'Unbekannte Karte.']);

        $this->as()->patchJson('/api/admin/speisekarte', ['id' => $item['id'], 'action' => 'setActive', 'active' => 'ja'])
            ->assertOk()->assertJsonPath('item.active', false);
        $patched = $this->as()->patchJson('/api/admin/speisekarte', ['id' => $item['id'], 'menu' => 'SPEISEKARTE', 'name' => 'Halbes Hendl', 'description' => 'knusprig', 'price' => '12', 'active' => true, 'sortOrder' => '3'])->assertOk();
        $this->assertSame(['SPEISEKARTE', 'Halbes Hendl', 'knusprig', '12.00', 3], [$patched->json('item.menu'), $patched->json('item.name'), $patched->json('item.description'), $patched->json('item.price'), $patched->json('item.sortOrder')]);
        $this->assertNull(MenuItem::query()->find($item['id'])->updated_at, 'Quelle setzt updatedAt bei Gerichten nie');

        $this->as()->deleteJson('/api/admin/speisekarte', ['id' => $item['id']])->assertOk()->assertExactJson(['success' => true]);
        $this->as()->deleteJson('/api/admin/speisekarte', ['id' => $item['id']])->assertStatus(404)->assertExactJson(['error' => 'Gericht nicht gefunden.']);
    }

    #[Test]
    public function speisekarte_pruefungen_mit_meldungen_der_quelle(): void
    {
        $ok = ['menu' => 'SPEISEKARTE', 'name' => 'X', 'price' => '1'];
        $cases = [
            [['menu' => 'X'], 'Karte ist ungültig.'],
            [['name' => ''], 'Name ist erforderlich.'],
            [['name' => str_repeat('ä', 121)], 'Name darf höchstens 120 Zeichen haben.'],
            [['description' => str_repeat('b', 301)], 'Beschreibung darf höchstens 300 Zeichen haben.'],
            [['price' => ''], 'Preis ist erforderlich.'],
            [['price' => '1.234'], 'Bitte einen gültigen Preis eingeben, z. B. 16,90.'],
            [['price' => '-1'], 'Bitte einen gültigen Preis eingeben, z. B. 16,90.'],
            [['price' => '1234567'], 'Bitte einen gültigen Preis eingeben, z. B. 16,90.'],
            [['sortOrder' => 1.5], 'Sortierung muss eine ganze Zahl sein.'],
            [['sortOrder' => 10000], 'Sortierung darf höchstens 9999 sein.'],
            [['sortOrder' => -10000], 'Sortierung muss mindestens -9999 sein.'],
        ];

        foreach ($cases as [$over, $message]) {
            $this->as()->postJson('/api/admin/speisekarte', $over + $ok)->assertStatus(400)->assertExactJson(['error' => $message]);
        }

        $this->as()->call('POST', '/api/admin/speisekarte', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '[1]')
            ->assertStatus(400)->assertExactJson(['error' => 'Ungültige Anfrage.']);
        $this->as()->patchJson('/api/admin/speisekarte', ['id' => 'abc'])->assertStatus(400)->assertExactJson(['error' => 'Ungültige ID.']);
        $this->assertSame(0, MenuItem::query()->count());
    }

    // ------------------------------------------------------------------ Karten

    #[Test]
    public function karten_werden_angelegt_hochgeladen_und_entfernt(): void
    {
        $cards = $this->as()->getJson('/api/admin/karten')->assertOk()->json('cards');
        $this->assertCount(8, $cards);
        $this->assertSame([10, 20, 30, 40, 50, 60, 70, 80], array_column($cards, 'sortOrder'));
        $this->assertEqualsCanonicalizing(['id', 'slug', 'title', 'sortOrder', 'fileName', 'sizeBytes', 'uploadedAt'], array_keys($cards[0]));
        $this->as()->getJson('/api/admin/karten');
        $this->assertSame(8, MenuCard::query()->count(), 'nicht doppelt angelegt');

        $pdf = UploadedFile::fake()->createWithContent('Wein Karte 2026.pdf', "%PDF-1.4\nkuenstlicher Inhalt");
        $this->as()->post('/api/admin/karten', ['slug' => 'weinkarte', 'file' => $pdf], ['Accept' => 'application/json'])
            ->assertOk()->assertExactJson(['slug' => 'weinkarte', 'fileName' => 'Wein Karte 2026.pdf', 'sizeBytes' => 28]);

        $wein = collect($this->as()->getJson('/api/admin/karten')->json('cards'))->firstWhere('slug', 'weinkarte');
        $this->assertSame(['Wein Karte 2026.pdf', 28], [$wein['fileName'], $wein['sizeBytes']]);
        $this->assertNotNull($wein['uploadedAt']);
        $this->assertStringNotContainsString('kuenstlicher', $this->as()->getJson('/api/admin/karten')->getContent(), 'Dateiinhalt nie im JSON');

        $this->get('/karten/weinkarte')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->as()->delete('/api/admin/karten?slug=weinkarte', [], ['Accept' => 'application/json'])->assertOk()->assertExactJson(['success' => true]);
        $this->assertNull(MenuCard::query()->where('slug', 'weinkarte')->value('file_name'));
        $this->get('/karten/weinkarte')->assertNotFound();
    }

    #[Test]
    public function karten_upload_pruefungen(): void
    {
        $post = fn (array $data) => $this->as()->post('/api/admin/karten', $data, ['Accept' => 'application/json']);

        $post(['slug' => 'unbekannt', 'file' => UploadedFile::fake()->createWithContent('a.pdf', '%PDF-x')])->assertStatus(400)->assertExactJson(['error' => 'Unbekannte Karte.']);
        $post(['slug' => 'weinkarte'])->assertStatus(400)->assertExactJson(['error' => 'Bitte eine PDF-Datei auswählen.']);
        $post(['slug' => 'weinkarte', 'file' => UploadedFile::fake()->createWithContent('a.pdf', '')])->assertStatus(400)->assertExactJson(['error' => 'Bitte eine PDF-Datei auswählen.']);
        $post(['slug' => 'weinkarte', 'file' => UploadedFile::fake()->createWithContent('a.pdf', '<html>kein pdf')])->assertStatus(400)->assertExactJson(['error' => 'Die Datei ist keine PDF.']);
        $post(['slug' => 'weinkarte', 'file' => UploadedFile::fake()->createWithContent('a.pdf', '%PDF-'.str_repeat('x', 4 * 1024 * 1024))])
            ->assertStatus(400)->assertExactJson(['error' => 'Die Datei ist zu groß (maximal 4 MB).']);
        $this->as()->delete('/api/admin/karten?slug=', [], ['Accept' => 'application/json'])->assertStatus(400);

        $this->assertSame(0, MenuCard::query()->whereNotNull('file_name')->count());
    }

    #[Test]
    public function abmelden_per_json(): void
    {
        $this->as()->postJson('/api/auth/logout')->assertOk()->assertExactJson(['success' => true]);
        $this->assertGuest();
        $this->postJson('/api/auth/logout')->assertOk();
    }
}
