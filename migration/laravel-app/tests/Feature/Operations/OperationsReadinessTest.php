<?php

namespace Tests\Feature\Operations;

use App\Support\OperationsCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Etappe 11: vertrauenswuerdige Proxys und Pruefung der Betriebsbereitschaft
 * (nur Testdatenbank, keine echten Schluessel - alle Werte kuenstlich).
 */
class OperationsReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function probe(): void
    {
        Route::get('/__proxy-probe', fn (\Illuminate\Http\Request $r) => response()->json(['ip' => $r->ip(), 'secure' => $r->isSecure(), 'host' => $r->getHost()]))->middleware('public');
    }

    private function viaProxy(string $remote)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remote])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'altertelegraf.example'])
            ->getJson('/__proxy-probe');
    }

    #[Test]
    public function ohne_einstellung_wird_x_forwarded_ignoriert(): void
    {
        $this->probe();
        config(['trustedproxy.proxies' => null]);
        $this->viaProxy('10.0.0.5')->assertJson(['ip' => '10.0.0.5', 'secure' => false]);
    }

    #[Test]
    public function nur_genannte_proxys_werden_geglaubt(): void
    {
        $this->probe();
        config(['trustedproxy.proxies' => '10.0.0.0/24, 192.0.2.1']);
        $this->viaProxy('10.0.0.5')->assertJson(['ip' => '203.0.113.7', 'secure' => true, 'host' => 'altertelegraf.example']);
    }

    #[Test]
    public function gefaelschte_header_eines_fremden_aufrufers_zaehlen_nicht(): void
    {
        $this->probe();
        config(['trustedproxy.proxies' => '10.0.0.0/24, 192.0.2.1']);
        $this->viaProxy('198.51.100.9')->assertJson(['ip' => '198.51.100.9', 'secure' => false, 'host' => 'localhost']);
    }

    #[Test]
    public function konfigurationsdatei_liest_trusted_proxies(): void
    {
        $read = function (?string $value) {
            $old = [$_ENV['TRUSTED_PROXIES'] ?? null, $_SERVER['TRUSTED_PROXIES'] ?? null, getenv('TRUSTED_PROXIES')];
            foreach ([&$_ENV, &$_SERVER] as &$bag) {
                if ($value === null) {
                    unset($bag['TRUSTED_PROXIES']);
                } else {
                    $bag['TRUSTED_PROXIES'] = $value;
                }
            }
            $value === null ? putenv('TRUSTED_PROXIES') : putenv("TRUSTED_PROXIES={$value}");
            try {
                return (require base_path('config/trustedproxy.php'))['proxies'];
            } finally {
                foreach (['_ENV' => 0, '_SERVER' => 1] as $name => $i) {
                    if ($old[$i] === null) {
                        unset($GLOBALS[$name]['TRUSTED_PROXIES']);
                    } else {
                        $GLOBALS[$name]['TRUSTED_PROXIES'] = $old[$i];
                    }
                }
                $old[2] === false ? putenv('TRUSTED_PROXIES') : putenv("TRUSTED_PROXIES={$old[2]}");
            }
        };

        $this->assertNull($read(null));
        $this->assertNull($read('  '));
        $this->assertSame('10.0.0.1,10.0.0.2', $read('10.0.0.1,10.0.0.2'));
        $this->assertSame('*', $read('*'));
    }

    #[Test]
    public function testumgebung_ist_nicht_betriebsbereit(): void
    {
        $results = app(OperationsCheck::class)->run();
        $fails = array_column(array_filter($results, fn ($r) => $r[0] === OperationsCheck::FAIL), 2);

        $this->assertContains('APP_ENV ist nicht "production" bzw. "staging".', $fails);
        $this->assertTrue(collect($fails)->contains(fn ($m) => str_starts_with($m, 'MAIL_MAILER=array')));
        $this->artisan('betrieb:pruefen')->assertFailed();

        $small = new class extends OperationsCheck
        {
            protected function ini(string $key): string
            {
                return ['upload_max_filesize' => '2M', 'post_max_size' => '8M'][$key] ?? parent::ini($key);
            }
        };
        $this->assertTrue(collect($small->run())->contains(fn ($r) => $r[0] === OperationsCheck::FAIL && str_starts_with($r[2], 'Upload-Grenzen zu klein (upload_max_filesize 2M')));
        $this->assertTrue(collect($fails)->contains(fn ($m) => str_starts_with($m, 'BACKUP_VERIFY_DATABASE fehlt')) || config('database.backup_verify_database') !== null);
    }

    #[Test]
    public function vollstaendige_produktionskonfiguration_ohne_fehler_und_ohne_geheimnisse_in_der_ausgabe(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $secrets = ['smtp-passwort-kuenstlich-123', 'sk_test_ATTRAPPE', 'pk_test_ATTRAPPE', 'whsec_ATTRAPPE'];
        config([
            'app.debug' => false,
            'app.url' => 'https://altertelegraf.example',
            'logging.channels.stack.level' => 'warning',
            'logging.channels.single.level' => 'warning',
            'session.secure' => true,
            'session.driver' => 'database',
            'trustedproxy.proxies' => '10.0.0.0/24',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.invalid',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'hotel@example.invalid',
            'mail.mailers.smtp.password' => $secrets[0],
            'mail.mailers.smtp.require_tls' => true,
            'mail.from.address' => 'hotel@example.invalid',
            'mail.reservation_notification' => 'betrieb@example.invalid',
            'services.stripe.secret' => $secrets[1],
            'services.stripe.publishable' => $secrets[2],
            'services.stripe.webhook_secret' => $secrets[3],
        ]);
        // Fuer den Test: Assets als gebaut ansehen, falls der Build fehlt.
        $manifest = public_path('build/manifest.json');
        $created = ! is_file($manifest);
        if ($created) {
            @mkdir(dirname($manifest), 0777, true);
            file_put_contents($manifest, '{}');
        }

        try {
            // Hosteranforderung (docs/HOSTING.md); lokal steht PHP oft auf 2M.
            $this->app->instance(OperationsCheck::class, new class extends OperationsCheck
            {
                protected function ini(string $key): string
                {
                    return ['upload_max_filesize' => '16M', 'post_max_size' => '20M'][$key] ?? parent::ini($key);
                }
            });
            config(['database.backup_verify_database' => 'telegraf_restore_check']);
            $results = app(OperationsCheck::class)->run();
            $fails = array_filter($results, fn ($r) => $r[0] === OperationsCheck::FAIL);
            $this->assertSame([], array_values($fails), json_encode(array_values($fails), JSON_UNESCAPED_UNICODE));

            Artisan::call('betrieb:pruefen');
            $output = Artisan::output();
            $this->assertStringContainsString('Betriebsbereit', $output);
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $output);
            }

            // Live-Schluessel ohne Freigabe und gemischte Modi sind Fehler
            config(['services.stripe.secret' => 'sk_live_ATTRAPPE', 'services.stripe.allow_live' => false]);
            $messages = array_column(app(OperationsCheck::class)->run(), 2);
            $this->assertContains('Live-Schluessel ohne STRIPE_ALLOW_LIVE - wird abgewiesen.', $messages);
            $this->assertContains('STRIPE_SECRET_KEY und STRIPE_PUBLISHABLE_KEY stammen aus verschiedenen Modi (live/test).', $messages);

            config(['mail.default' => 'log']);
            $this->assertTrue(collect(app(OperationsCheck::class)->run())->contains(fn ($r) => $r[0] === OperationsCheck::FAIL && str_contains($r[2], 'Gastdaten im Protokoll')));
        } finally {
            if ($created) {
                @unlink($manifest);
            }
        }
    }
}
