<?php

namespace Tests\Feature\Restaurant;

use App\Events\Restaurant\ReservationPlaced;
use App\Models\Reservation;
use App\Models\Restaurant;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * POST /api/reservations - Verhalten wie app/api/reservations/route.ts (A).
 * Feste Uhr: Samstag, 21. November 2026, 10:00 in Graz.
 */
class ReservationTest extends TestCase
{
    use RefreshDatabase;

    private const DIENSTAG = '2026-11-24';

    protected function setUp(): void
    {
        parent::setUp();
        Restaurant::query()->create(['slug' => 'alter-telegraf', 'name' => 'Alter Telegraf']);
        $this->travelTo(new \DateTimeImmutable('2026-11-21 10:00:00', new \DateTimeZone('Europe/Vienna')));
    }

    private static function valid(array $override = []): array
    {
        return array_merge([
            'date' => self::DIENSTAG, 'time' => '18:30', 'guests' => 4,
            'firstName' => ' Anna ', 'lastName' => "O'Brien-Müller", 'email' => ' Anna.Test@Example.INVALID ',
            'phone' => '+43 (664) 123-45/67', 'message' => '  Fensterplatz bitte  ',
        ], $override);
    }

    private function reserve(array|string $body, string $ip = '10.9.0.1')
    {
        return $this->call('POST', '/api/reservations', [], [], [],
            ['REMOTE_ADDR' => $ip, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            is_string($body) ? $body : json_encode($body));
    }

    #[Test]
    public function gueltige_anfrage_wird_gespeichert_wie_in_a(): void
    {
        Event::fake([ReservationPlaced::class]);

        $res = $this->reserve(self::valid())->assertCreated();

        $id = $res->json('reservationId');
        $this->assertSame(['success' => true, 'reservationId' => $id, 'emailSent' => true], $res->json());

        $r = Reservation::query()->findOrFail($id);
        $this->assertSame(Restaurant::query()->sole()->id, $r->restaurant_id);
        $this->assertSame('Anna', $r->first_name);
        $this->assertSame("O'Brien-Müller", $r->last_name);
        $this->assertSame('anna.test@example.invalid', $r->email);
        $this->assertSame('+43 (664) 123-45/67', $r->phone);
        $this->assertSame('2026-11-24 00:00:00', $r->reservation_date->format('Y-m-d H:i:s'));
        $this->assertSame('18:30', $r->reservation_time);
        $this->assertSame(4, $r->guests);
        $this->assertSame('Fensterplatz bitte', $r->message);
        $this->assertSame('NEW', $r->status);

        Event::assertDispatched(ReservationPlaced::class, fn ($e) => $e->reservationId === $id);
    }

    /** @return array<string, array{array, int, string}> */
    public static function invalid(): array
    {
        $p = 'Bitte füllen Sie alle Pflichtfelder aus.';

        return [
            'ohne Datum' => [['date' => ''], 400, $p],
            'ohne Vorname' => [['firstName' => null], 400, $p],
            'Personen fehlen' => [['guests' => null], 400, $p],
            'Telefon 0 (falsy)' => [['phone' => 0], 400, $p],
            'Vorname mit Ziffer' => [['firstName' => 'Anna1'], 400, 'Bitte geben Sie einen gültigen Vornamen ein.'],
            'Vorname zu kurz' => [['firstName' => ' A '], 400, 'Bitte geben Sie einen gültigen Vornamen ein.'],
            'Nachname 51 Zeichen' => [['lastName' => str_repeat('ä', 51)], 400, 'Bitte geben Sie einen gültigen Nachnamen ein.'],
            'E-Mail ohne Endung' => [['email' => 'a@b.c'], 400, 'Bitte geben Sie eine gültige E-Mail-Adresse ein.'],
            'E-Mail mit Leerzeichen' => [['email' => 'a b@c.at'], 400, 'Bitte geben Sie eine gültige E-Mail-Adresse ein.'],
            'Telefon zu kurz' => [['phone' => '123 45'], 400, 'Bitte geben Sie eine gültige Telefonnummer ein.'],
            'Telefon mit Buchstaben' => [['phone' => '0664 12345a'], 400, 'Bitte geben Sie eine gültige Telefonnummer ein.'],
            'Datum gestern' => [['date' => '2026-11-20'], 400, 'Das gewählte Datum ist nicht gültig. Montags ist das Restaurant geschlossen.'],
            'Montag' => [['date' => '2026-11-23'], 400, 'Das gewählte Datum ist nicht gültig. Montags ist das Restaurant geschlossen.'],
            // R1: auch ein Montags-Feiertag (Ostermontag 2027) - wie der Server der Quelle
            'Ostermontag' => [['date' => '2027-03-29'], 400, 'Das gewählte Datum ist nicht gültig. Montags ist das Restaurant geschlossen.'],
            'kein Kalendertag' => [['date' => '2027-02-30'], 400, 'Das gewählte Datum ist nicht gültig. Montags ist das Restaurant geschlossen.'],
            'Uhrzeit ausserhalb' => [['time' => '22:00'], 400, 'Diese Uhrzeit ist nicht verfügbar.'],
            '0 Personen' => [['guests' => 0], 400, 'Die Personenanzahl muss zwischen 1 und 20 liegen.'],
            '21 Personen' => [['guests' => 21], 400, 'Die Personenanzahl muss zwischen 1 und 20 liegen.'],
            '2,5 Personen' => [['guests' => 2.5], 400, 'Die Personenanzahl muss zwischen 1 und 20 liegen.'],
            'Personen Text' => [['guests' => 'vier'], 400, 'Die Personenanzahl muss zwischen 1 und 20 liegen.'],
        ];
    }

    #[Test]
    #[DataProvider('invalid')]
    public function ungueltige_eingaben_mit_der_meldung_aus_a(array $override, int $status, string $error): void
    {
        $this->reserve(self::valid($override))->assertStatus($status)->assertExactJson(['success' => false, 'error' => $error]);
        $this->assertSame(0, Reservation::query()->count());
    }

    #[Test]
    public function werte_wie_javascript_string_und_number(): void
    {
        // String(["18:30"]) === "18:30", Number("3") === 3 - wie in der Quelle gueltig
        $res = $this->reserve(self::valid(['time' => ['18:30'], 'guests' => ' 3 ', 'message' => '']))->assertCreated();
        $r = Reservation::query()->findOrFail($res->json('reservationId'));
        $this->assertSame('18:30', $r->reservation_time);
        $this->assertSame(3, $r->guests);
        $this->assertNull($r->message, 'Leere Nachricht -> null');

        // Nachricht wird nach dem Kuerzen auf 500 UTF-16-Einheiten gespeichert
        $res = $this->reserve(self::valid(['email' => 'zwei@example.invalid', 'message' => str_repeat('ü', 600)]))->assertCreated();
        $this->assertSame(500, mb_strlen(Reservation::query()->findOrFail($res->json('reservationId'))->message));
    }

    #[Test]
    public function kaputter_oder_leerer_inhalt_wie_in_a(): void
    {
        $this->reserve('{kein json')->assertStatus(500)
            ->assertExactJson(['success' => false, 'error' => 'Die Reservierungsanfrage konnte nicht gespeichert werden.']);
        $this->reserve('null')->assertStatus(500);
        $this->reserve('[1,2]')->assertStatus(400)->assertJsonPath('error', 'Bitte füllen Sie alle Pflichtfelder aus.');
    }

    #[Test]
    public function ohne_restaurant_404(): void
    {
        Restaurant::query()->delete();

        $this->reserve(self::valid())->assertNotFound()
            ->assertExactJson(['success' => false, 'error' => 'Restaurant konnte nicht gefunden werden.']);
    }

    #[Test]
    public function grenze_je_aufrufer_8_in_10_minuten(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->reserve(self::valid(['firstName' => '']), '10.9.1.1')->assertStatus(400);
        }

        $res = $this->reserve(self::valid(), '10.9.1.1')->assertStatus(429)->assertHeader('Retry-After');
        $this->assertSame(['error' => 'Zu viele Reservierungsversuche. Bitte in einigen Minuten erneut versuchen oder anrufen: +43 316 686558.'], $res->json());
        $this->reserve(self::valid(), '10.9.1.2')->assertCreated();

        $this->travel(601)->seconds();
        $this->reserve(self::valid(['email' => 'neu@example.invalid']), '10.9.1.1')->assertCreated();
    }

    #[Test]
    public function grenze_je_adresse_4_in_10_minuten_gross_klein_gleich(): void
    {
        foreach (['10.9.2.1', '10.9.2.2', '10.9.2.3', '10.9.2.4'] as $ip) {
            $this->reserve(self::valid(), $ip)->assertCreated();
        }

        $this->reserve(self::valid(['email' => 'ANNA.test@example.invalid']), '10.9.2.5')->assertStatus(429)->assertHeader('Retry-After')
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Für diese E-Mail-Adresse liegen bereits mehrere Reservierungsversuche vor. Bitte in einigen Minuten erneut versuchen oder anrufen: +43 316 686558.');

        // Ungueltige Adresse zaehlt nicht fuer die Adresse (Pruefung vorher)
        $this->reserve(self::valid(['email' => 'kaputt']), '10.9.2.6')->assertStatus(400);
        $this->assertSame(4, Reservation::query()->count());
    }

    #[Test]
    public function csrf_wird_verlangt_und_token_erst_auf_anfrage_ausgegeben(): void
    {
        // Laravel schaltet die CSRF-Pruefung in Tests ab - hier eingeschaltet.
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });

        $this->reserve(self::valid())->assertStatus(419);
        $this->assertSame(0, Reservation::query()->count());

        $tokenRes = $this->getJson('/api/csrf-token')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $cookie = collect($tokenRes->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertNotNull($cookie, 'Token-Abruf startet die Sitzung');

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->call('POST', '/api/reservations', [], [], [], [
                'REMOTE_ADDR' => '10.9.3.1', 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_CSRF_TOKEN' => $tokenRes->json('token'),
            ], json_encode(self::valid()))
            ->assertCreated();
    }
}
