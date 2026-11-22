<?php

namespace App\Domain\Mail;

use App\Domain\Support\Js;

/**
 * Gemeinsames Grundgeruest aller E-Mails - Zeichen fuer Zeichen nach
 * lib/mail/layout.ts der Quelle. Die Vorlagen liefern nur Daten
 * (MailDocument), HTML und Textfassung entstehen hier; Gasteingaben werden
 * an genau einer Stelle maskiert.
 *
 * MailDocument (Array):
 *   subject, preheader, eyebrow, heading, lead?, sections?, notes?, closing?,
 *   footer? { title?, lines?, phone?, email?, note? }
 * MailSection: title, rows? [{label, value, strong?}], paragraphs?, bullets?
 */
final class MailLayout
{
    public const COLORS = [
        'green' => '#315c45',
        'greenDark' => '#264936',
        'ink' => '#211f1b',
        'muted' => '#756f64',
        'sand' => '#f5f1e8',
        'line' => '#e9e2d5',
        'gold' => '#d8c39a',
    ];

    /** Veroeffentlichte Kontaktdaten (lib/mail/branding.ts). */
    public const BUSINESS_CONTACT = [
        'street' => 'Grabenstraße 12',
        'postalCode' => '8010',
        'city' => 'Graz',
        'phone' => '+43 316 686558',
    ];

    private const WEEKDAYS = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];

    // de-AT: "Jänner"
    private const MONTHS = ['Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public static function escape(string $value): string
    {
        return str_replace(['&', '<', '>', '"', "'"], ['&amp;', '&lt;', '&gt;', '&quot;', '&#039;'], $value);
    }

    private static function telHref(string $phone): string
    {
        return (string) preg_replace('/[^+0-9]/', '', $phone);
    }

    /** "2026-10-24" -> "Samstag, 24. Oktober 2026" (Intl de-AT). Ungueltig -> unveraendert. */
    public static function formatDateLong(string $isoDate): string
    {
        // Wie new Date(`${iso}T12:00:00Z`) in V8: Monat 01-12, Tag 01-31;
        // ein zu grosser Tag laeuft in den Folgemonat ueber (30. Feb. -> 2. Maerz).
        if (! preg_match('/^(\d{4})-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $isoDate, $m)) {
            return $isoDate;
        }

        $date = (new \DateTimeImmutable("{$m[1]}-{$m[2]}-01 12:00:00", new \DateTimeZone('UTC')))->modify('+'.((int) $m[3] - 1).' days');

        return self::WEEKDAYS[(int) $date->format('w')].', '.(int) $date->format('j').'. '.self::MONTHS[(int) $date->format('n') - 1].' '.$date->format('Y');
    }

    private static function cellLabel(): string
    {
        return 'font-family:Arial,Helvetica,sans-serif;font-size:12px;font-weight:bold;letter-spacing:0.06em;text-transform:uppercase;color:'.self::COLORS['muted'].';padding:10px 12px 10px 0;vertical-align:top;';
    }

    private static function renderRows(array $rows): string
    {
        $cells = '';
        foreach ($rows as $row) {
            $value = 'font-family:Arial,Helvetica,sans-serif;font-size:'.(Js::truthy($row['strong'] ?? null) ? '18px;font-weight:bold' : '15px')
                .';color:'.self::COLORS['ink'].';padding:10px 0;vertical-align:top;';

            $cells .= "<tr>\n                <td style=\"".self::cellLabel().'">'.self::escape($row['label'])."</td>\n                <td style=\"{$value}\">".self::escape($row['value'])."</td>\n              </tr>";
        }

        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;">'.$cells.'</table>';
    }

    private static function renderSection(array $section): string
    {
        $c = self::COLORS;
        $parts = ['<tr><td style="padding:26px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:bold;letter-spacing:0.08em;text-transform:uppercase;color:'.$c['green'].';border-top:1px solid '.$c['line'].';">'.self::escape($section['title']).'</td></tr>'];

        foreach ($section['paragraphs'] ?? [] as $paragraph) {
            $parts[] = '<tr><td style="padding:10px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:'.$c['ink'].';">'.self::escape($paragraph).'</td></tr>';
        }

        if (! empty($section['bullets'])) {
            $items = '';
            foreach ($section['bullets'] as $bullet) {
                $items .= '<li style="margin:0 0 6px;">'.self::escape($bullet).'</li>';
            }
            $parts[] = '<tr><td style="padding:10px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:'.$c['ink'].';"><ul style="margin:0;padding-left:20px;">'.$items.'</ul></td></tr>';
        }

        if (! empty($section['rows'])) {
            $parts[] = '<tr><td style="padding:6px 0 0;">'.self::renderRows($section['rows']).'</td></tr>';
        }

        return implode('', $parts);
    }

    private static function renderNote(string $note): string
    {
        $c = self::COLORS;

        return "<tr><td style=\"padding:18px 0 0;\">\n            <table role=\"presentation\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\" style=\"width:100%;background:{$c['sand']};border-radius:12px;\">\n              <tr><td style=\"padding:14px 16px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:{$c['ink']};\">".self::escape($note)."</td></tr>\n            </table>\n          </td></tr>";
    }

    /** @return array{subject: string, html: string, text: string} */
    public static function render(array $doc): array
    {
        $c = self::COLORS;
        $body = [];

        foreach ($doc['lead'] ?? [] as $p) {
            $body[] = '<tr><td style="padding:0 0 12px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:'.$c['ink'].';">'.self::escape($p).'</td></tr>';
        }
        foreach ($doc['sections'] ?? [] as $section) {
            $body[] = self::renderSection($section);
        }
        foreach ($doc['notes'] ?? [] as $note) {
            $body[] = self::renderNote($note);
        }
        foreach ($doc['closing'] ?? [] as $p) {
            $body[] = '<tr><td style="padding:22px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:'.$c['ink'].';">'.self::escape($p).'</td></tr>';
        }

        $footer = $doc['footer'] ?? null;
        $f = [];

        if ($footer) {
            if (Js::truthy($footer['title'] ?? null)) {
                $f[] = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;font-weight:bold;color:'.$c['ink'].';">'.self::escape($footer['title']).'</div>';
            }
            foreach ($footer['lines'] ?? [] as $line) {
                $f[] = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;color:'.$c['muted'].';">'.self::escape($line).'</div>';
            }
            if (Js::truthy($footer['phone'] ?? null)) {
                $f[] = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;"><a href="tel:'.self::escape(self::telHref($footer['phone'])).'" style="color:'.$c['green'].';text-decoration:underline;">'.self::escape($footer['phone']).'</a></div>';
            }
            if (Js::truthy($footer['email'] ?? null)) {
                $f[] = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6;"><a href="mailto:'.self::escape($footer['email']).'" style="color:'.$c['green'].';text-decoration:underline;">'.self::escape($footer['email']).'</a></div>';
            }
            if (Js::truthy($footer['note'] ?? null)) {
                $f[] = '<div style="margin-top:12px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:1.6;color:'.$c['muted'].';">'.self::escape($footer['note']).'</div>';
            }
        }

        $html = '<!DOCTYPE html>
<html lang="de">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>'.self::escape($doc['subject']).'</title>
  </head>
  <body style="margin:0;padding:0;background:'.$c['sand'].';">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">'.self::escape($doc['preheader']).'</div>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background:'.$c['sand'].';">
      <tr>
        <td align="center" style="padding:24px 16px;">
          <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="620" style="width:100%;max-width:620px;border-collapse:collapse;">

            <tr>
              <td style="background:'.$c['green'].';border-radius:16px 16px 0 0;padding:28px 28px 26px;">
                <div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;font-weight:bold;letter-spacing:0.12em;text-transform:uppercase;color:'.$c['gold'].';">'.self::escape($doc['eyebrow']).'</div>
                <div style="margin-top:8px;font-family:Arial,Helvetica,sans-serif;font-size:24px;line-height:1.25;font-weight:bold;color:#ffffff;">'.self::escape($doc['heading']).'</div>
              </td>
            </tr>

            <tr>
              <td style="background:#ffffff;padding:28px;">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;">
                  '.implode("\n                  ", $body).'
                </table>
              </td>
            </tr>

            <tr>
              <td style="background:#ffffff;border-radius:0 0 16px 16px;border-top:1px solid '.$c['line'].';padding:24px 28px 28px;">
                '.implode("\n                ", $f).'
              </td>
            </tr>

          </table>
        </td>
      </tr>
    </table>
  </body>
</html>';

        // Zeilenenden wie in der Quelle (LF), auch wenn die Datei mit CRLF ausgecheckt wurde.
        return ['subject' => $doc['subject'], 'html' => str_replace("\r\n", "\n", $html), 'text' => self::renderText($doc)];
    }

    private static function renderText(array $doc): string
    {
        $lines = [Js::upper($doc['eyebrow']), '', $doc['heading'], ''];

        foreach ($doc['lead'] ?? [] as $p) {
            array_push($lines, $p, '');
        }

        foreach ($doc['sections'] ?? [] as $section) {
            $lines[] = Js::upper($section['title']);
            foreach ($section['paragraphs'] ?? [] as $p) {
                $lines[] = $p;
            }
            foreach ($section['bullets'] ?? [] as $b) {
                $lines[] = '- '.$b;
            }
            foreach ($section['rows'] ?? [] as $row) {
                $lines[] = $row['label'].': '.$row['value'];
            }
            $lines[] = '';
        }

        foreach ($doc['notes'] ?? [] as $n) {
            array_push($lines, $n, '');
        }
        foreach ($doc['closing'] ?? [] as $p) {
            array_push($lines, $p, '');
        }

        $footer = $doc['footer'] ?? null;
        if ($footer) {
            $lines[] = '--';
            if (Js::truthy($footer['title'] ?? null)) {
                $lines[] = $footer['title'];
            }
            foreach ($footer['lines'] ?? [] as $line) {
                $lines[] = $line;
            }
            if (Js::truthy($footer['phone'] ?? null)) {
                $lines[] = 'Telefon: '.$footer['phone'];
            }
            if (Js::truthy($footer['email'] ?? null)) {
                $lines[] = 'E-Mail: '.$footer['email'];
            }
            if (Js::truthy($footer['note'] ?? null)) {
                array_push($lines, '', $footer['note']);
            }
        }

        $text = (string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines));

        return \App\Domain\Support\Js::trim($text)."\n";
    }
}
