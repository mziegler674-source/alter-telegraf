<?php

namespace Tests\Feature\Web;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dauerhafte Weiterleitungen aus next.config.ts der Quelle (permanent: true
 * -> 308). Der Bereich heisst jetzt Gassenverkauf; alte Links bleiben gueltig.
 */
class LegacyRedirectTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function alte_gaesteverkauf_adressen_leiten_dauerhaft_weiter(): void
    {
        $this->get('/restaurant/gaesteverkauf')->assertStatus(308)->assertRedirect('/restaurant/gassenverkauf')->assertCookieMissing(config('session.cookie'));
        $this->get('/restaurant/gaesteverkauf?utm=alt&x=1')->assertStatus(308)->assertRedirect('/restaurant/gassenverkauf?utm=alt&x=1');

        // Wie in der Quelle vor jeder Anmeldepruefung; das Ziel verlangt dann die Anmeldung.
        $this->get('/admin/gaesteverkauf')->assertStatus(308)->assertRedirect('/admin/gassenverkauf');
        $this->get('/admin/gassenverkauf')->assertRedirect('/login');
    }
}
