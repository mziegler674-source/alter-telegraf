<?php

namespace Tests\Feature\Web;

use Database\Seeders\ParitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Oeffentliche Seiten: erreichbar, ohne Sitzung, ohne Cookie.
 *
 * Grund: Die Datenschutzerklaerung der Quelle sagt woertlich "Fuer Gaeste
 * der oeffentlichen Seiten wird kein Cookie gesetzt." Das muss technisch
 * stimmen.
 */
class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public const PUBLIC_URLS = ['/', '/hotel', '/fruehstueck', '/impressum', '/datenschutz', '/agb', '/stornobedingungen', '/kontakt',
        '/restaurant', '/restaurant/speisekarte', '/restaurant/gassenverkauf', '/hotel/buchen'];

    #[Test]
    public function oeffentliche_seiten_setzen_kein_cookie(): void
    {
        $this->seed(ParitySeeder::class);

        foreach (self::PUBLIC_URLS as $url) {
            $res = $this->get($url);
            $res->assertOk();
            $this->assertSame([], $res->headers->getCookies(), "{$url} setzt ein Cookie");
            $this->assertStringNotContainsString('csrf-token', $res->getContent(), "{$url} traegt ein CSRF-Token (= Sitzung)");
        }
    }

    #[Test]
    public function unbekannte_adresse_liefert_404_ohne_cookie(): void
    {
        $res = $this->get('/gibt-es-nicht');

        $res->assertNotFound()->assertSee('Diese Seite gibt es nicht.');
        $this->assertSame([], $res->headers->getCookies());
    }

    #[Test]
    public function anmeldeseite_hat_sitzung_und_csrf(): void
    {
        $res = $this->get('/login');

        $this->assertNotEmpty($res->headers->getCookies(), 'Die Anmeldung braucht eine Sitzung');
        $res->assertSee('name="csrf-token"', false);
    }
}
