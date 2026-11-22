<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\TestCase;

/**
 * /api/admin/hotel/gaeste wie app/api/admin/hotel/gaeste/route.ts:
 * Liste mit Kennzahlen, Suche, Filter, Sortierung, Dubletten, Detail,
 * Anlage und Aenderung der Stammdaten. Buchungen bleiben dabei unberuehrt.
 */
class HotelGuestsApiTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private const URL = '/api/admin/hotel/gaeste';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        $this->admin = User::factory()->create();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function api(string $method, array $body = [], string $query = '')
    {
        return $this->actingAs($this->admin)->json($method, self::URL.$query, $body);
    }

    private function book(int $offset, string $email, array $guest = []): Booking
    {
        [$in, $out] = self::sameYearRange($offset, 2);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest($email, $guest)]))->assertCreated();

        return Booking::query()->orderByDesc('id')->first();
    }

    private static function newGuest(array $override = []): array
    {
        return ['firstName' => 'Hans', 'lastName' => 'Gruber', 'email' => 'hans@test.invalid', 'phone' => '+43 316 123456', 'countryCode' => 'at', ...$override];
    }

    #[Test]
    public function nur_rolle_admin(): void
    {
        $this->getJson(self::URL)->assertStatus(401);
        $this->actingAs(User::factory()->employee()->create())->getJson(self::URL)->assertStatus(403)
            ->assertExactJson(['error' => 'Für diesen Bereich fehlt die Berechtigung.']);
    }

    #[Test]
    public function kennzahlen_zaehlen_umsatz_nur_aus_gueltigen_aufenthalten(): void
    {
        $a = $this->book(10, 'stamm@test.invalid');
        $b = $this->book(20, 'stamm@test.invalid');
        Booking::query()->whereKey($b->id)->toBase()->update(['status' => 'CANCELLED']);

        $data = $this->api('GET')->assertOk()->json();
        $this->assertSame([1, 1, 25, 1, 0], [$data['total'], $data['totalAll'], $data['perPage'], $data['pages'], $data['duplicates']]);
        $row = $data['guests'][0];
        $this->assertSame([2, 1, 1, 0], [$row['bookings'], $row['stays'], $row['cancelled'], $row['noShows']]);
        $this->assertSame((string) $a->total_amount, $row['revenue']);
        $this->assertNull($row['lastStay']);
        $this->assertSame(substr((string) $a->getRawOriginal('check_in'), 0, 10), $row['nextStay']);
        $this->assertEqualsCanonicalizing([$a->booking_number, $b->booking_number], $row['bookingNumbers']);
        $this->assertFalse($row['hasNotes']);
        $this->assertArrayNotHasKey('idDocumentNo', $row);
    }

    #[Test]
    public function suche_nach_buchungsnummer_telefonziffern_und_name(): void
    {
        $a = $this->book(10, 'eins@test.invalid', ['lastName' => 'Huber', 'phone' => '+43 (664) 55-44-33']);
        $this->book(20, 'zwei@test.invalid', ['lastName' => 'Maier']);

        $this->assertSame(['Huber'], array_column($this->api('GET', [], '?q='.urlencode($a->booking_number))->json('guests'), 'lastName'));
        $this->assertSame(['Huber'], array_column($this->api('GET', [], '?q=6645544')->json('guests'), 'lastName'));
        $this->assertSame(['Maier'], array_column($this->api('GET', [], '?q=MAIER')->json('guests'), 'lastName'));
        $this->assertSame(0, $this->api('GET', [], '?q=niemand')->json('total'));
    }

    #[Test]
    public function dubletten_ueber_email_oder_nachname_und_telefon(): void
    {
        $this->api('POST', self::newGuest())->assertCreated();
        $second = $this->api('POST', self::newGuest(['firstName' => 'Johann', 'email' => null, 'phone' => '0316/123456']))->assertCreated()->json('id');
        $this->api('POST', self::newGuest(['lastName' => 'Andere', 'email' => 'x@test.invalid']))->assertCreated();

        $data = $this->api('GET', [], '?duplicates=true')->json();
        $this->assertSame(2, $data['duplicates']);
        $this->assertSame(2, $data['total']);
        $this->assertSame(3, $data['totalAll']);

        $detail = $this->api('GET', [], "?id={$second}")->assertOk()->json('guest');
        $this->assertCount(1, $detail['duplicateOf']);
        $this->assertSame([], $detail['stayList']);
    }

    #[Test]
    public function sortierung_und_filter_mit_buchung(): void
    {
        $this->book(10, 'b@test.invalid', ['lastName' => 'Berger']);
        $this->book(20, 'b@test.invalid', ['lastName' => 'Berger']);
        $this->api('POST', self::newGuest(['lastName' => 'Ärger', 'email' => 'ae@test.invalid']))->assertCreated();
        $zach = $this->api('POST', self::newGuest(['lastName' => 'Zach', 'email' => 'z@test.invalid']))->assertCreated()->json('id');
        Guest::query()->whereKey($zach)->toBase()->update(['created_at' => now()->addMinute()]);

        $this->assertSame(['Ärger', 'Berger', 'Zach'], array_column($this->api('GET')->json('guests'), 'lastName'));
        $this->assertSame('Berger', $this->api('GET', [], '?sort=bookings')->json('guests.0.lastName'));
        $this->assertSame('Zach', $this->api('GET', [], '?sort=created')->json('guests.0.lastName'));
        $this->assertSame(['Berger'], array_column($this->api('GET', [], '?withBookings=true')->json('guests'), 'lastName'));
    }

    #[Test]
    public function seiten_werden_auf_die_letzte_begrenzt(): void
    {
        for ($i = 1; $i <= 27; $i++) {
            $this->api('POST', self::newGuest(['lastName' => sprintf('Gast%02d', $i), 'email' => "g{$i}@test.invalid", 'phone' => null]))->assertCreated();
        }
        $data = $this->api('GET', [], '?page=9')->json();
        $this->assertSame([2, 2, 27], [$data['page'], $data['pages'], $data['total']]);
        $this->assertSame(['Gast26', 'Gast27'], array_column($data['guests'], 'lastName'));
    }

    #[Test]
    public function detail_mit_aufenthalten_und_404(): void
    {
        $a = $this->book(10, 'd@test.invalid');
        $guest = $this->api('GET', [], "?id={$a->guest_id}")->assertOk()->json('guest');

        $this->assertSame('d@test.invalid', $guest['email']);
        $this->assertSame($a->booking_number, $guest['stayList'][0]['bookingNumber']);
        $this->assertSame(2, $guest['stayList'][0]['nights']);
        $this->assertSame('Doppelzimmer', $guest['stayList'][0]['roomTypeName']);
        $this->assertArrayHasKey('idDocumentNo', $guest);

        $this->api('GET', [], '?id=999999')->assertStatus(404)->assertExactJson(['error' => 'Gast nicht gefunden.']);
    }

    #[Test]
    public function anlegen_prueft_felder(): void
    {
        $this->api('POST', self::newGuest(['firstName' => ' ']))->assertStatus(400)->assertExactJson(['error' => 'Vorname ist erforderlich.']);
        $this->api('POST', self::newGuest(['email' => 'kaputt']))->assertStatus(400)->assertExactJson(['error' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        $this->api('POST', self::newGuest(['countryCode' => 'A1']))->assertStatus(400)->assertExactJson(['error' => 'Das Land muss ein zweistelliger Ländercode sein, z. B. AT.']);
        $this->api('POST', self::newGuest(['birthDate' => '1.2.1990']))->assertStatus(400)->assertExactJson(['error' => 'Geburtsdatum muss im Format JJJJ-MM-TT angegeben werden.']);
        $this->api('POST', self::newGuest(['birthDate' => '1990-02-30']))->assertStatus(400)->assertExactJson(['error' => 'Geburtsdatum ist kein gültiges Datum.']);
        $this->assertSame(0, Guest::query()->count());

        $id = $this->api('POST', self::newGuest(['email' => 'Hans@Test.Invalid', 'birthDate' => '1990-02-28']))->assertCreated()->json('id');
        $g = Guest::query()->find($id);
        $this->assertSame(['hans@test.invalid', 'AT', '1990-02-28'], [$g->email, $g->country_code, $g->getRawOriginal('birth_date')]);
    }

    #[Test]
    public function anlegen_mit_vorhandener_email_braucht_force(): void
    {
        $this->api('POST', self::newGuest())->assertCreated();
        $this->api('POST', self::newGuest(['firstName' => 'Zweit']))->assertStatus(409)
            ->assertExactJson(['error' => 'Zu dieser E-Mail gibt es bereits den Gast Hans Gruber.']);
        $this->api('POST', self::newGuest(['firstName' => 'Zweit', 'force' => 'true']))->assertStatus(409);
        $this->api('POST', self::newGuest(['firstName' => 'Zweit', 'force' => true]))->assertCreated();
        $this->assertSame(2, Guest::query()->where('email', 'hans@test.invalid')->count());
    }

    #[Test]
    public function aendern_beruehrt_keine_buchung(): void
    {
        $a = $this->book(10, 'alt@test.invalid');
        $before = DB::table('bookings')->where('id', $a->id)->first();

        $this->api('PATCH', self::newGuest(['id' => $a->guest_id, 'email' => 'neu@test.invalid', 'notes' => 'Allergie']))->assertOk()->assertExactJson(['success' => true]);

        $this->assertEquals($before, DB::table('bookings')->where('id', $a->id)->first());
        $after = DB::table('guests')->where('id', $a->guest_id)->first();
        $this->assertSame(['neu@test.invalid', 'Gruber', 'Allergie'], [$after->email, $after->last_name, $after->notes]);
        $this->assertTrue($this->api('GET')->json('guests.0.hasNotes'));
    }

    #[Test]
    public function aendern_mit_fremder_email_und_unbekannter_id(): void
    {
        $this->api('POST', self::newGuest())->assertCreated();
        $other = $this->api('POST', self::newGuest(['firstName' => 'Eva', 'email' => 'eva@test.invalid']))->assertCreated()->json('id');

        $this->api('PATCH', self::newGuest(['id' => $other]))->assertStatus(409)
            ->assertExactJson(['error' => 'Diese E-Mail gehört bereits zu Hans Gruber.']);
        $this->api('PATCH', self::newGuest(['id' => $other, 'email' => 'eva@test.invalid', 'firstName' => 'Eva-Maria']))->assertOk();
        $this->api('PATCH', self::newGuest(['id' => 999999]))->assertStatus(404)->assertExactJson(['error' => 'Gast nicht gefunden.']);
    }
}
