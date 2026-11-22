<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\TestCase;

/**
 * Sicherheitsreview (Etappe 9) als Test ueber ALLE registrierten Routen:
 * Jeder Verwaltungs-Endpunkt verlangt die Anmeldung, die Hotelverwaltung
 * die Rolle admin. Oeffentlich ist nur, was hier ausdruecklich steht - eine
 * neue Route ohne Schutz laesst diesen Test scheitern.
 */
class RouteProtectionTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    /** Bewusst oeffentlich (wie in der Quelle). Methode + URI. */
    private const PUBLIC = [
        'GET /', 'GET agb', 'GET datenschutz', 'GET fruehstueck', 'GET hotel', 'GET hotel/buchen', 'GET hotel/zimmerbild/{id}',
        'GET impressum', 'GET karten/{slug}', 'GET kontakt', 'GET restaurant', 'GET restaurant/gassenverkauf', 'GET restaurant/speisekarte',
        'GET robots.txt', 'GET sitemap.xml', 'GET stornobedingungen', 'GET up', 'GET login', 'POST login', 'GET api/csrf-token',
        // Abmelden wie app/api/auth/logout/route.ts: ohne Sitzung wirkungslos, CSRF-geschuetzt
        'POST api/auth/logout',
        // Weiterleitungen aus next.config.ts
        'GET restaurant/gaesteverkauf', 'GET admin/gaesteverkauf',
        // Gastvorgaenge mit eigener Pruefung (CSRF, Missbrauchsgrenzen)
        'POST api/hotel/verfuegbarkeit', 'POST api/hotel/buchung', 'POST api/hotel/zahlung/setup', 'POST api/reservations',
        // Maschinenzugaenge mit Signatur bzw. Bearer-Token
        'POST api/channel/webhook', 'POST api/zahlung/webhook', 'GET api/cron/channel',
    ];

    /** @return list<RoutingRoute> */
    private static function routes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (RoutingRoute $r) => ! str_starts_with($r->uri(), '__')));
    }

    private static function key(RoutingRoute $r): string
    {
        return $r->methods()[0].' '.$r->uri();
    }

    private static function url(RoutingRoute $r): string
    {
        return '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $r->uri()), '/');
    }

    #[Test]
    public function jede_route_ist_geschuetzt_oder_ausdruecklich_oeffentlich(): void
    {
        $unknown = [];
        foreach (self::routes() as $r) {
            $protected = str_starts_with($r->uri(), 'admin') || str_starts_with($r->uri(), 'api/admin') || in_array('auth', $r->gatherMiddleware(), true);
            if (! $protected && ! in_array(self::key($r), self::PUBLIC, true)) {
                $unknown[] = self::key($r);
            }
        }
        $this->assertSame([], $unknown, 'Neue Route ohne Schutz - pruefen und hier eintragen oder schuetzen.');

        $this->assertNotContains('GET storage/{path}', array_map(self::key(...), self::routes()), 'Keine Dateiauslieferung der lokalen Platte');
    }

    #[Test]
    public function verwaltungs_api_ohne_anmeldung_401(): void
    {
        $n = 0;
        foreach (self::routes() as $r) {
            if (str_starts_with($r->uri(), 'api/admin')) {
                $this->json($r->methods()[0], self::url($r))->assertStatus(401);
                $n++;
            }
        }
        $this->assertGreaterThan(50, $n);
    }

    #[Test]
    public function hotel_api_nur_fuer_admin_restaurant_auch_fuer_mitarbeit(): void
    {
        $this->seedHotel();
        $employee = User::factory()->employee()->create();
        foreach (self::routes() as $r) {
            if (! str_starts_with($r->uri(), 'api/admin')) {
                continue;
            }
            $response = $this->actingAs($employee)->json($r->methods()[0], self::url($r));
            if (str_starts_with($r->uri(), 'api/admin/hotel')) {
                $response->assertStatus(403);
            } else {
                $this->assertNotContains($response->status(), [401, 403], self::key($r));
            }
        }
    }

    #[Test]
    public function verwaltungsseiten_verlangen_anmeldung_und_rolle(): void
    {
        $employee = User::factory()->employee()->create();
        foreach (self::routes() as $r) {
            if (! str_starts_with($r->uri(), 'admin') || $r->uri() === 'admin/gaesteverkauf') {
                continue;
            }
            $this->get(self::url($r))->assertRedirect('/login');
            $response = $this->actingAs($employee)->get(self::url($r));
            str_starts_with($r->uri(), 'admin/hotel') ? $response->assertRedirect('/admin') : $response->assertOk();
            auth()->logout();
        }
    }
}
