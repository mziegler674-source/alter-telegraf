<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Zugriffsschutz wie in der Quelle:
 *   /admin         admin, employee
 *   /admin/hotel   nur admin (employee -> /admin)
 *   unbekannte Rolle -> nicht berechtigt
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function ohne_anmeldung_fuehrt_admin_nach_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/hotel')->assertRedirect('/login');
    }

    #[Test]
    public function ohne_anmeldung_bekommt_json_401(): void
    {
        $this->getJson('/admin')->assertStatus(401)->assertJson(['error' => 'Nicht angemeldet.']);
    }

    #[Test]
    public function admin_erreicht_beide_bereiche(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Verwaltungsportal');
        // Uebersicht wie app/admin/hotel/page.tsx (ohne Stammdaten: "Hotel-PMS")
        $this->actingAs($admin)->get('/admin/hotel')->assertOk()->assertSee('Hotel-PMS')->assertSee('Bereiche');
    }

    #[Test]
    public function mitarbeiter_erreicht_admin_aber_nicht_hotel(): void
    {
        $employee = User::factory()->employee()->create();

        $this->actingAs($employee)->get('/admin')->assertOk();
        $this->actingAs($employee)->get('/admin/hotel')->assertRedirect('/admin');
        $this->actingAs($employee)->getJson('/admin/hotel')->assertStatus(403);
    }

    #[Test]
    public function unbekannte_rolle_ist_nicht_berechtigt_und_wird_abgemeldet(): void
    {
        $stranger = User::factory()->role('gast')->create();

        $this->actingAs($stranger)->get('/admin')->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($stranger)->getJson('/admin')->assertStatus(403);
    }

    #[Test]
    public function admin_seiten_sind_nicht_im_suchindex(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    #[Test]
    public function passwort_hash_wird_nie_serialisiert(): void
    {
        $user = User::factory()->create();

        $this->assertArrayNotHasKey('password_hash', $user->toArray());
        $this->assertStringNotContainsString($user->password_hash, $user->toJson());
    }

    #[Test]
    public function passwort_und_rolle_sind_nicht_massenzuweisbar(): void
    {
        $user = new User(['email' => 'x@test.invalid']);

        $this->expectException(\Illuminate\Database\Eloquent\MassAssignmentException::class);
        $user->fill(['role' => 'admin', 'password_hash' => 'x']);
    }
}
