<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function attempt(string $email, string $password, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->from('/login')
            ->post('/login', ['email' => $email, 'password' => $password]);
    }

    #[Test]
    public function anmeldeseite_wird_angezeigt_und_ist_nicht_im_suchindex(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Willkommen zurück.')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('name="_token"', false);
    }

    #[Test]
    public function erfolgreiche_anmeldung_fuehrt_nach_admin(): void
    {
        $user = User::factory()->create();
        $before = session()->getId();

        $this->attempt($user->email, UserFactory::TEST_PASSWORD)->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId(), 'Sitzungs-ID muss nach der Anmeldung wechseln');
    }

    #[Test]
    public function schreibweise_und_leerzeichen_der_adresse_spielen_keine_rolle(): void
    {
        $user = User::factory()->create(['email' => 'hotel@test.invalid']);

        $this->attempt('  Hotel@TEST.invalid ', UserFactory::TEST_PASSWORD)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function falsches_passwort_wird_abgewiesen(): void
    {
        $user = User::factory()->create();

        $this->attempt($user->email, 'Falsches-Passwort-1')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort ist falsch.']);

        $this->assertGuest();
    }

    #[Test]
    public function unbekannte_adresse_bekommt_dieselbe_meldung(): void
    {
        $this->attempt('niemand@test.invalid', 'Irgendein-Passwort-1')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort ist falsch.']);

        $this->assertGuest();
    }

    #[Test]
    public function leere_eingaben_werden_abgewiesen(): void
    {
        $this->from('/login')->post('/login', ['email' => '', 'password' => ''])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email', 'password']);
    }

    #[Test]
    public function anmeldung_mit_hash_der_nextjs_anwendung_funktioniert(): void
    {
        // Simuliert ein aus PostgreSQL uebernommenes Konto (bcryptjs, $2b$).
        $y = password_hash('Uebernommen-Passwort-7', PASSWORD_BCRYPT, ['cost' => 4]);
        $user = User::factory()->create(['password_hash' => '$2b$'.substr($y, 4)]);
        $stored = $user->password_hash;

        $this->attempt($user->email, 'Uebernommen-Passwort-7')->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);

        // Der gespeicherte Hash darf durch die Anmeldung NICHT veraendert werden.
        $this->assertSame($stored, $user->fresh()->password_hash);
    }

    #[Test]
    public function grenze_je_konto_greift_nach_fuenf_versuchen(): void
    {
        $user = User::factory()->create();

        // Verschiedene Absender, damit nur die Grenze je Konto wirkt.
        for ($i = 1; $i <= 5; $i++) {
            $this->attempt($user->email, 'Falsch-Passwort-1', "10.0.1.{$i}")->assertRedirect('/login');
        }

        $response = $this->attempt($user->email, UserFactory::TEST_PASSWORD, '10.0.1.99');
        $response->assertStatus(429)->assertHeader('Retry-After')
            ->assertSee('Zu viele Anmeldeversuche');

        $this->assertGuest();
    }

    #[Test]
    public function grenze_je_aufrufer_greift_nach_zehn_versuchen(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->attempt("konto{$i}@test.invalid", 'Falsch-Passwort-1', '10.0.2.1')->assertRedirect('/login');
        }

        $this->attempt('konto11@test.invalid', 'Falsch-Passwort-1', '10.0.2.1')
            ->assertStatus(429)->assertHeader('Retry-After');

        // Ein anderer Aufrufer ist nicht betroffen.
        $this->attempt('konto12@test.invalid', 'Falsch-Passwort-1', '10.0.2.2')->assertRedirect('/login');
    }

    #[Test]
    public function login_route_liegt_hinter_dem_csrf_schutz(): void
    {
        $router = app('router');
        $routeMiddleware = $router->gatherRouteMiddleware($router->getRoutes()->getByName('login.attempt'));
        $webGroup = app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web'] ?? [];

        $this->assertContains('web', $routeMiddleware);
        $this->assertNotEmpty(array_filter(
            $webGroup,
            fn ($m) => is_a($m, PreventRequestForgery::class, true),
        ), 'Die Gruppe web enthaelt keinen CSRF-Schutz');
    }

    #[Test]
    public function post_ohne_csrf_token_wird_abgewiesen(): void
    {
        // Laravel schaltet die CSRF-Pruefung in Tests ab. Hier wird die
        // Middleware mit eingeschalteter Pruefung direkt aufgerufen.
        $csrf = new class(app(), app('encrypter')) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };

        $session = app('session')->driver();
        $session->start();

        $request = Request::create('/login', 'POST', ['email' => 'a@test.invalid', 'password' => 'x']);
        $request->setLaravelSession($session);

        try {
            $csrf->handle($request, fn () => response('durchgelassen'));
            $this->fail('POST ohne CSRF-Token wurde durchgelassen');
        } catch (TokenMismatchException) {
            $this->addToAssertionCount(1);
        }

        $valid = Request::create('/login', 'POST', ['_token' => $session->token()]);
        $valid->setLaravelSession($session);
        $this->assertSame('durchgelassen', $csrf->handle($valid, fn () => response('durchgelassen'))->getContent());
    }

    #[Test]
    public function abmeldung_beendet_die_sitzung(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->get('/admin')->assertRedirect('/login');
    }

    #[Test]
    public function angemeldet_auf_login_fuehrt_nach_admin(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/admin');
    }

    #[Test]
    public function sitzungs_cookie_ist_httponly_und_samesite_lax(): void
    {
        $cookie = $this->get('/login')->getCookie(config('session.cookie'), false);

        $this->assertNotNull($cookie, 'Kein Sitzungs-Cookie gesetzt');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }
}
