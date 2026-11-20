<?php

namespace Tests\Feature\Console;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = 'Sicheres-Passwort-2026';

    protected function tearDown(): void
    {
        putenv('ADMIN_PASSWORD');
        putenv('ADMIN_EMAIL');
        parent::tearDown();
    }

    #[Test]
    public function legt_konto_an_ohne_passwort_auszugeben(): void
    {
        putenv('ADMIN_PASSWORD='.self::GOOD);

        $this->artisan('admin:create', ['--email' => 'Hotel@Test.invalid', '--no-interaction' => true])
            ->expectsOutputToContain('Verwaltungskonto angelegt: hotel@test.invalid')
            ->doesntExpectOutputToContain(self::GOOD)
            ->assertSuccessful();

        $user = User::where('email', 'hotel@test.invalid')->sole();
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check(self::GOOD, $user->password_hash));
        $this->assertSame('alter-telegraf', $user->restaurant->slug);
    }

    #[Test]
    public function vorhandenes_konto_bleibt_ohne_schalter_unveraendert(): void
    {
        $user = User::factory()->create(['email' => 'hotel@test.invalid']);
        $hash = $user->password_hash;
        putenv('ADMIN_PASSWORD=Anderes-Passwort-2026');

        $this->artisan('admin:create', ['--email' => 'hotel@test.invalid', '--no-interaction' => true])
            ->expectsOutputToContain('nichts geaendert')
            ->assertSuccessful();

        $this->assertSame($hash, $user->fresh()->password_hash);
        $this->assertSame(1, User::count());
    }

    #[Test]
    public function passwort_wird_nur_mit_reset_password_neu_gesetzt(): void
    {
        $user = User::factory()->create(['email' => 'hotel@test.invalid']);
        putenv('ADMIN_PASSWORD='.self::GOOD);

        $this->artisan('admin:create', ['--email' => 'hotel@test.invalid', '--reset-password' => true, '--no-interaction' => true])
            ->assertSuccessful();

        $this->assertTrue(Hash::check(self::GOOD, $user->fresh()->password_hash));
    }

    #[Test]
    public function schwaches_passwort_wird_abgewiesen(): void
    {
        foreach (['kurz-A1', 'nurkleinbuchstaben1', 'NURGROSSBUCHSTABEN1', 'OhneZiffernAberLang', 'Admin123!'] as $weak) {
            putenv('ADMIN_PASSWORD='.$weak);
            $this->artisan('admin:create', ['--email' => 'x@test.invalid', '--no-interaction' => true])
                ->expectsOutputToContain('genuegt den Anforderungen nicht')
                ->assertFailed();
        }
        $this->assertSame(0, User::count());
    }

    #[Test]
    public function ohne_passwort_wird_abgebrochen(): void
    {
        putenv('ADMIN_PASSWORD');

        $this->artisan('admin:create', ['--email' => 'x@test.invalid', '--no-interaction' => true])
            ->expectsOutputToContain('Kein Passwort')
            ->assertFailed();
        $this->assertSame(0, User::count());
    }

    #[Test]
    public function umbenennen_legt_kein_zweites_konto_an(): void
    {
        $user = User::factory()->create(['email' => 'alt@test.invalid']);
        $hash = $user->password_hash;

        $this->artisan('admin:create', ['--email' => 'alt@test.invalid', '--rename-to' => 'neu@test.invalid', '--no-interaction' => true])
            ->expectsOutputToContain('Adresse geaendert')
            ->assertSuccessful();

        $this->assertSame(1, User::count());
        $this->assertSame('neu@test.invalid', $user->fresh()->email);
        $this->assertSame($hash, $user->fresh()->password_hash);
    }

    #[Test]
    public function umbenennen_ohne_vorhandenes_konto_bricht_ab(): void
    {
        $this->artisan('admin:create', ['--email' => 'fehlt@test.invalid', '--rename-to' => 'neu@test.invalid', '--no-interaction' => true])
            ->expectsOutputToContain('gibt es kein Konto')
            ->assertFailed();
        $this->assertSame(0, User::count());
    }

    #[Test]
    public function umbenennen_auf_belegte_adresse_bricht_ab(): void
    {
        User::factory()->create(['email' => 'a@test.invalid']);
        User::factory()->create(['email' => 'b@test.invalid']);

        $this->artisan('admin:create', ['--email' => 'a@test.invalid', '--rename-to' => 'b@test.invalid', '--no-interaction' => true])
            ->expectsOutputToContain('gehoert bereits')
            ->assertFailed();
    }

    #[Test]
    public function production_schalter_gegen_testdatenbank_bricht_ab(): void
    {
        putenv('ADMIN_PASSWORD='.self::GOOD);

        $this->artisan('admin:create', ['--email' => 'x@test.invalid', '--production' => true, '--no-interaction' => true])
            ->expectsOutputToContain('Ziel ist aber die Testdatenbank')
            ->assertFailed();
        $this->assertSame(0, User::count());
    }

    #[Test]
    public function seeder_legt_kein_konto_an(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(0, User::count());
        $this->assertDatabaseCount('restaurants', 1);
    }
}
