<?php

namespace Tests\Feature\Web;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Vergleich einer Blade-Seite mit dem statisch gerenderten HTML der Quelle
 * (tests/Parity/render.ps1 -> tests/Fixtures/pages/*.json).
 *
 * Verglichen werden:
 *   - sichtbarer Text nach den Leerraumregeln von CSS (wie innerText):
 *     Blockelemente trennen, Leerraum an Blockgrenzen faellt weg, sonst
 *     zaehlt jedes Leerzeichen - "Betriebs ." statt "Betriebs." faellt auf.
 *   - die Klassen jedes Elements in Dokumentreihenfolge (Gestaltung)
 *   - alle Verweise (href) in Reihenfolge
 *
 * Ausgenommen sind Elemente, die anfangs NICHT dargestellt werden
 * (x-cloak, hidden, <template>, <script>, <style>) - in der Quelle werden
 * sie erst nach einer Interaktion gerendert.
 */
final class PageParity
{
    private const BLOCK = ['address', 'article', 'aside', 'blockquote', 'body', 'dd', 'details', 'dialog', 'div', 'dl', 'dt', 'fieldset',
        'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'li', 'main', 'nav', 'ol', 'p',
        'pre', 'section', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'ul', 'option', 'select', 'summary', 'label', 'button', 'input', 'textarea', 'img', 'iframe', 'svg'];

    private const SKIP = ['script', 'style', 'template', 'noscript', 'head'];

    /**
     * Vom Betreiber freigegebene Abweichungen in der Gestaltung (L1,
     * Entscheidung 22.11.2026: waagrechtes Ueberlaufen gezielt beheben).
     * Laravel-Klassen => Klassen der Quelle. Nur exakt diese Elemente; jede
     * andere Abweichung faellt weiterhin auf.
     */
    public const APPROVED_CLASS_CHANGES = [
        'div.hidden items-center gap-4 md:flex lg:gap-7' => 'div.hidden items-center gap-7 md:flex',
        'div.mx-auto max-w-3xl break-words hyphens-auto' => 'div.mx-auto max-w-3xl',
    ];

    public static function load(string $html): DOMElement
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><!DOCTYPE html><html><body><div id="__root">'.$html.'</div></body></html>', LIBXML_NOERROR);
        libxml_clear_errors();

        return $doc->getElementById('__root');
    }

    /** Inhalt des <body> einer vollstaendigen Laravel-Seite. */
    public static function body(string $fullHtml): DOMElement
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$fullHtml, LIBXML_NOERROR);
        libxml_clear_errors();

        return $doc->getElementsByTagName('body')->item(0);
    }

    private static function skipped(DOMElement $el): bool
    {
        return in_array(strtolower($el->tagName), self::SKIP, true) || $el->hasAttribute('x-cloak') || $el->hasAttribute('hidden')
            // Bereiche, die erst im Browser entstehen (z. B. Termine ab heute),
            // vergleicht der Browsertest; die Quelle markiert sie gleich.
            || $el->hasAttribute('data-parity-skip');
    }

    private static function isBlock(DOMElement $el): bool
    {
        if (in_array(strtolower($el->tagName), self::BLOCK, true)) {
            return true;
        }

        $parent = $el->parentNode;
        if ($parent instanceof DOMElement) {
            $classes = ' '.$parent->getAttribute('class').' ';
            // Kinder von Flex- und Grid-Containern werden blockifiziert (CSS).
            if (preg_match('/\s(?:[a-z]+:)*(flex|inline-flex|grid|inline-grid)\s/', $classes)) {
                return true;
            }
        }

        // Tailwind-Klassen, die ein Inline-Element zum Block machen
        return (bool) preg_match('/(^|\s)(block|flex|grid|inline-block|inline-flex)(\s|$)/', $el->getAttribute('class'));
    }

    /** @return list<string> sichtbare Zeilen */
    public static function text(DOMElement $root): array
    {
        $out = '';
        $walk = function (DOMNode $node) use (&$walk, &$out) {
            foreach ($node->childNodes as $child) {
                if ($child->nodeType === XML_TEXT_NODE) {
                    // Bedingte Trennstriche (U+00AD) sind unsichtbar, solange kein
                    // Umbruch noetig ist (L1-Korrektur 22.11.2026) - fuer den
                    // Textvergleich ohne Bedeutung.
                    $out .= preg_replace('/[ \t\r\n\f]+/', ' ', str_replace("\u{00AD}", '', $child->nodeValue));
                } elseif ($child instanceof DOMElement && ! self::skipped($child)) {
                    if (strtolower($child->tagName) === 'br') {
                        $out .= "\n";

                        continue;
                    }
                    $block = self::isBlock($child);
                    if ($block) {
                        $out .= "\n";
                    }
                    if (strtolower($child->tagName) === 'img' && $child->getAttribute('alt') !== '') {
                        $out .= '[Bild: '.$child->getAttribute('alt').']';
                    }
                    $walk($child);
                    if ($block) {
                        $out .= "\n";
                    }
                }
            }
        };
        $walk($root);

        $out = preg_replace('/ *\n[\n ]*/', "\n", $out);

        return array_values(array_filter(array_map('trim', explode("\n", $out)), fn ($l) => $l !== ''));
    }

    /** @return list<string> "tag.klassen" je Element in Dokumentreihenfolge */
    public static function classes(DOMElement $root): array
    {
        $list = [];
        $walk = function (DOMNode $node) use (&$walk, &$list) {
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement && ! self::skipped($child)) {
                    $class = trim(preg_replace('/\s+/', ' ', $child->getAttribute('class')));
                    if ($class !== '') {
                        $entry = strtolower($child->tagName).'.'.$class;
                        $list[] = self::APPROVED_CLASS_CHANGES[$entry] ?? $entry;
                    }
                    $walk($child);
                }
            }
        };
        $walk($root);

        return $list;
    }

    /** @return list<string> */
    public static function links(DOMElement $root): array
    {
        $xpath = new DOMXPath($root->ownerDocument);
        $links = [];
        foreach ($xpath->query('.//a[@href]', $root) as $a) {
            $hidden = false;
            for ($n = $a; $n instanceof DOMElement; $n = $n->parentNode) {
                if (self::skipped($n)) {
                    $hidden = true;
                    break;
                }
            }
            if (! $hidden) {
                $links[] = $a->getAttribute('href');
            }
        }

        return $links;
    }
}
