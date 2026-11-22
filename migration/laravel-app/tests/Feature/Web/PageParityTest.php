<?php

namespace Tests\Feature\Web;

use Database\Seeders\ParitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Jede uebertragene Seite gegen die ORIGINALE Seite der Next.js-Anwendung:
 * sichtbarer Text, Klassen (Gestaltung), Verweise, Titel und Beschreibung.
 * Fixtures: tests/Fixtures/pages (erzeugt mit tests/Parity/render.ps1).
 */
class PageParityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        $out = [];
        // Dateien mit "_" am Anfang sind Hilfsdaten (z. B. _seed-db.json), keine Seiten.
        foreach (glob(dirname(__DIR__, 2).'/Fixtures/pages/[!_]*.json') as $file) {
            $out[basename($file, '.json')] = [basename($file, '.json')];
        }

        return $out;
    }

    private static function fixture(string $name): array
    {
        $data = json_decode(file_get_contents(dirname(__DIR__, 2)."/Fixtures/pages/{$name}.json"), true, 512, JSON_THROW_ON_ERROR);
        if (($data['source'] ?? '') !== 'A @ acb5aae') {
            throw new \RuntimeException("Seiten-Fixture {$name} stammt nicht von A @ acb5aae.");
        }

        return $data;
    }

    private function render(array $fixture)
    {
        $this->seed(ParitySeeder::class);
        $response = $this->get($fixture['url']);

        return $response;
    }

    #[Test]
    #[DataProvider('pages')]
    public function sichtbarer_text_wie_in_a(string $name): void
    {
        $f = self::fixture($name);
        $res = $this->render($f);

        $this->assertSame(
            implode("\n", PageParity::text(PageParity::load($f['html']))),
            implode("\n", PageParity::text(PageParity::body($res->getContent()))),
            "Sichtbarer Text von {$f['url']} weicht von A ({$f['file']}) ab",
        );
    }

    #[Test]
    #[DataProvider('pages')]
    public function gestaltung_klassen_wie_in_a(string $name): void
    {
        $f = self::fixture($name);
        $res = $this->render($f);

        $this->assertSame(
            implode("\n", PageParity::classes(PageParity::load($f['html']))),
            implode("\n", PageParity::classes(PageParity::body($res->getContent()))),
            "Klassen von {$f['url']} weichen von A ({$f['file']}) ab",
        );
    }

    #[Test]
    #[DataProvider('pages')]
    public function verweise_wie_in_a(string $name): void
    {
        $f = self::fixture($name);
        $res = $this->render($f);

        $this->assertSame(PageParity::links(PageParity::load($f['html'])), PageParity::links(PageParity::body($res->getContent())), "Verweise von {$f['url']}");
    }

    #[Test]
    #[DataProvider('pages')]
    public function titel_beschreibung_und_canonical_wie_in_a(string $name): void
    {
        $f = self::fixture($name);
        $meta = $f['metadata'] ?? [];
        $html = $this->render($f)->getContent();

        $this->assertStringContainsString('<html lang="de"', $html, 'Sprache der Seite');

        if (isset($meta['title'])) {
            $title = is_array($meta['title']) ? ($meta['title']['absolute'] ?? $meta['title']['default']) : $meta['title'].' · '.config('site.name');
            $this->assertStringContainsString('<title>'.e($title).'</title>', $html, "Titel von {$f['url']}");
        }
        if (isset($meta['description'])) {
            $this->assertStringContainsString('<meta name="description" content="'.e($meta['description']).'">', $html, "Beschreibung von {$f['url']}");
        }
        if (isset($meta['alternates']['canonical'])) {
            $this->assertStringContainsString('<link rel="canonical" href="'.rtrim(config('app.url'), '/').$meta['alternates']['canonical'].'">', $html);
        }
        if (isset($meta['robots']['index']) && $meta['robots']['index'] === false) {
            $this->assertStringContainsString('noindex', $html, "robots von {$f['url']}");
        }
    }
}
