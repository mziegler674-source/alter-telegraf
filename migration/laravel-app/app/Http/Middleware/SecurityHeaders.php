<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sicherheitsheader fuer jede Antwort (Etappe 9).
 *
 * Die Quelle setzte keine eigenen Header (next.config.ts); auf Vercel kam
 * HSTS von der Plattform. Hier bewusst nur Header, die keine bestehende
 * Funktion beruehren:
 *
 * - Kein script-src: Alpine.js (Standard-Build) wertet Ausdruecke mit
 *   new Function aus. Eine strenge Script-CSP wuerde alle Formulare
 *   abschalten. frame-ancestors allein ist unabhaengig davon.
 * - Google-Karte (iframe nach Klick) und Stripe (eigene iframes) bleiben
 *   erlaubt: Wir verbieten nur, dass FREMDE Seiten uns einbetten.
 * - HSTS nur ueber HTTPS in Produktion und ohne includeSubDomains/preload:
 *   Ob alle Subdomains HTTPS koennen, ist eine Entscheidung des Betriebs.
 */
class SecurityHeaders
{
    public const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'; object-src 'none'",
        'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), usb=()',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Keine Angabe der Technik nach aussen (PHP setzt den Header selbst,
        // solange expose_php nicht abgeschaltet ist).
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
