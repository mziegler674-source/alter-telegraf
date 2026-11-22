<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * robots.txt und sitemap.xml - uebertragen aus app/robots.ts und
 * app/sitemap.ts. Format wie die Serialisierer von Next.js. Domain aus
 * APP_URL (ersetzt NEXT_PUBLIC_SITE_URL).
 */
class SeoController extends Controller
{
    /** Verwaltung, Anmeldung und Buchungsstrecke stehen bewusst nicht in der Sitemap. */
    public const SITEMAP = [
        ['/', 1, 'weekly'], ['/hotel', 0.9, 'weekly'], ['/fruehstueck', 0.7, 'monthly'], ['/restaurant', 0.9, 'weekly'],
        ['/restaurant/speisekarte', 0.8, 'weekly'], ['/restaurant/gassenverkauf', 0.7, 'weekly'], ['/kontakt', 0.6, 'monthly'],
        ['/agb', 0.3, 'yearly'], ['/stornobedingungen', 0.3, 'yearly'], ['/datenschutz', 0.3, 'yearly'], ['/impressum', 0.3, 'yearly'],
    ];

    private static function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    public function robots(): Response
    {
        $base = self::base();
        $body = "User-Agent: *\nAllow: /\nDisallow: /admin\nDisallow: /admin/\nDisallow: /api/\nDisallow: /login\n\nHost: {$base}\nSitemap: {$base}/sitemap.xml\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function sitemap(): Response
    {
        $base = self::base();
        $now = now('UTC')->format('Y-m-d\TH:i:s.v\Z');

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach (self::SITEMAP as [$path, $priority, $freq]) {
            $xml .= "<url>\n<loc>".e($base.$path)."</loc>\n<lastmod>{$now}</lastmod>\n<changefreq>{$freq}</changefreq>\n<priority>{$priority}</priority>\n</url>\n";
        }
        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
