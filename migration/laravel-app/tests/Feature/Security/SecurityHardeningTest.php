<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

/**
 * Etappe 9: Sicherheitsheader, Sitzungscookie, STARTTLS wie die Quelle,
 * keine Interna in Fehlerantworten.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function assertSecurityHeaders($response): void
    {
        foreach (SecurityHeaders::HEADERS as $name => $value) {
            $response->assertHeader($name, $value);
        }
        $response->assertHeaderMissing('X-Powered-By');
    }

    #[Test]
    public function header_auf_seiten_json_und_fehlern(): void
    {
        $this->assertSecurityHeaders($this->get('/')->assertOk());
        $this->assertSecurityHeaders($this->get('/gibt-es-nicht')->assertNotFound());
        $this->assertSecurityHeaders($this->getJson('/api/admin/hotel/gaeste')->assertStatus(401));
        $this->assertSecurityHeaders($this->get('/login')->assertOk());
        $this->assertSecurityHeaders($this->actingAs(User::factory()->create())->get('/admin')->assertOk());
        // Oeffentliche Seiten bleiben ohne Cookie (auch mit der Middleware)
        $this->get('/hotel')->assertCookieMissing(config('session.cookie'));
    }

    #[Test]
    public function hsts_nur_ueber_https_in_produktion(): void
    {
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeaderMissing('Strict-Transport-Security');

        $this->app->detectEnvironment(fn () => 'production');
        $this->get('http://localhost/impressum')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/impressum')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    #[Test]
    public function vorhandene_header_einer_antwort_bleiben(): void
    {
        Route::get('/__test-header', fn () => response('x')->header('X-Frame-Options', 'DENY'))->middleware('public');
        $this->get('/__test-header')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    #[Test]
    public function unerwarteter_fehler_ohne_interna(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/__test-fehler', fn () => throw new \RuntimeException('geheimes Detail aus SQLSTATE'));
        Route::get('/__test-fehler', fn () => throw new \RuntimeException('geheimes Detail aus SQLSTATE'))->middleware('public');

        $this->getJson('/api/__test-fehler')->assertStatus(500)->assertExactJson(['error' => 'Die Aktion konnte nicht ausgeführt werden.']);
        $page = $this->get('/__test-fehler')->assertStatus(500)->assertSee('Da ist etwas schiefgegangen.');
        $this->assertStringNotContainsString('geheimes Detail', $page->getContent());
        $this->assertSecurityHeaders($page);
    }

    #[Test]
    public function starttls_pflicht_wie_in_der_quelle(): void
    {
        $transport = function (array $smtp): EsmtpTransport {
            config(['mail.mailers.smtp' => array_merge(config('mail.mailers.smtp'), $smtp)]);
            app()->forgetInstance('mail.manager');

            return app('mail.manager')->mailer('smtp')->getSymfonyTransport();
        };

        // Wert aus config/mail.php: Pflicht fuer jeden entfernten Server
        $this->assertTrue(require_tls_default('smtp.example.invalid'));
        $this->assertFalse(require_tls_default('127.0.0.1'));

        $remote = $transport(['host' => 'smtp.example.invalid', 'port' => 587, 'require_tls' => true]);
        $this->assertTrue($remote->isTlsRequired());
        $this->assertSame(25.0, $remote->getStream()->getTimeout());
        $this->assertFalse($transport(['host' => '127.0.0.1', 'port' => 1025, 'require_tls' => false])->isTlsRequired());
    }

    #[Test]
    public function sitzungscookie_in_produktion_immer_secure(): void
    {
        $config = fn (string $env, ?string $secure) => with_env(['APP_ENV' => $env, 'SESSION_SECURE_COOKIE' => $secure], fn () => require base_path('config/session.php'));

        $this->assertTrue($config('production', 'false')['secure']);
        $this->assertTrue($config('production', null)['secure']);
        $this->assertFalse($config('local', null)['secure']);
        $this->assertTrue($config('local', 'true')['secure']);
        $session = $config('production', null);
        $this->assertSame([true, 'lax', 10080], [$session['http_only'], $session['same_site'], $session['lifetime']]);
    }
}

/** Liest den Standardwert require_tls aus config/mail.php fuer einen Host. */
function require_tls_default(string $host): bool
{
    return (bool) with_env(['MAIL_HOST' => $host, 'MAIL_REQUIRE_TLS' => null], fn () => require base_path('config/mail.php'))['mailers']['smtp']['require_tls'];
}

/**
 * Fuehrt $fn mit gesetzten (null = entfernten) Umgebungswerten aus. env()
 * liest $_SERVER, $_ENV und getenv() - alle drei werden gesetzt und danach
 * exakt wiederhergestellt.
 */
function with_env(array $vars, callable $fn): mixed
{
    $saved = [];
    foreach ($vars as $k => $v) {
        $saved[$k] = [$_SERVER[$k] ?? null, array_key_exists($k, $_SERVER), $_ENV[$k] ?? null, array_key_exists($k, $_ENV), getenv($k)];
        if ($v === null) {
            unset($_SERVER[$k], $_ENV[$k]);
            putenv($k);
        } else {
            $_SERVER[$k] = $_ENV[$k] = $v;
            putenv("{$k}={$v}");
        }
    }
    try {
        return $fn();
    } finally {
        foreach ($saved as $k => [$server, $hasServer, $env, $hasEnv, $get]) {
            if ($hasServer) { $_SERVER[$k] = $server; } else { unset($_SERVER[$k]); }
            if ($hasEnv) { $_ENV[$k] = $env; } else { unset($_ENV[$k]); }
            $get === false ? putenv($k) : putenv("{$k}={$get}");
        }
    }
}
