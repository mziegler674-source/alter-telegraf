<?php

namespace Tests\Feature\Web;

use App\Models\MenuCard;
use App\Models\Restaurant;
use App\Models\RoomType;
use App\Models\RoomTypeImage;
use Database\Seeders\ParitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SeoAndFilesTest extends TestCase
{
    use RefreshDatabase;

    private static function route(string $name): string
    {
        $data = json_decode(file_get_contents(dirname(__DIR__, 2)."/Fixtures/pages/_route-{$name}.json"), true);
        self::assertSame('A @ acb5aae', $data['source']);

        return $data['body'];
    }

    #[Test]
    public function robots_txt_identisch_mit_a(): void
    {
        $res = $this->get('/robots.txt')->assertOk();

        $this->assertSame(self::route('robots'), $res->getContent());
        $this->assertSame([], $res->headers->getCookies());
    }

    #[Test]
    public function sitemap_identisch_mit_a_bis_auf_den_zeitstempel(): void
    {
        $strip = fn (string $xml) => preg_replace('#<lastmod>[^<]+</lastmod>#', '<lastmod>*</lastmod>', $xml);

        $res = $this->get('/sitemap.xml')->assertOk();

        $this->assertSame($strip(self::route('sitemap')), $strip($res->getContent()));
    }

    #[Test]
    public function speisekarte_pdf_wird_ausgeliefert_oder_ehrlich_als_fehlend_gemeldet(): void
    {
        $this->seed(ParitySeeder::class);

        $this->get('/karten/unbekannt')->assertNotFound()->assertSee('Karte nicht gefunden.');
        $this->get('/karten/weinkarte')->assertNotFound()->assertSee('Diese Karte ist derzeit nicht verfügbar.');

        $pdf = "%PDF-1.4\n% Testdatei\n";
        MenuCard::create(['restaurant_id' => Restaurant::query()->sole()->id, 'slug' => 'weinkarte', 'title' => 'Weinkarte', 'data' => $pdf, 'size_bytes' => strlen($pdf)]);

        $this->get('/karten/weinkarte')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="weinkarte.pdf"')
            ->assertHeader('Cache-Control', 'must-revalidate, no-store, private');
        $this->assertSame($pdf, $this->get('/karten/weinkarte')->getContent());
    }

    #[Test]
    public function zimmerbild_wird_ausgeliefert(): void
    {
        $this->seed(ParitySeeder::class);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $img = RoomTypeImage::create(['room_type_id' => RoomType::query()->first()->id, 'data' => $png, 'size_bytes' => strlen($png), 'content_type' => 'image/png']);

        $res = $this->get("/hotel/zimmerbild/{$img->id}")->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($png, $res->getContent());

        $this->get('/hotel/zimmerbild/0')->assertNotFound();
        $this->get('/hotel/zimmerbild/abc')->assertNotFound();
        $this->get('/hotel/zimmerbild/999999')->assertNotFound();
    }
}
