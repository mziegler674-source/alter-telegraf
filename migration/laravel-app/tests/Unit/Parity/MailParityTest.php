<?php

namespace Tests\Unit\Parity;

use App\Domain\Mail\MailLayout;
use App\Domain\Mail\MailTemplates;
use PHPUnit\Framework\Attributes\Test;

/**
 * E-Mail-Vorlagen gegen A's Originale (lib/mail/layout.ts und
 * lib/mail/templates/*): Betreff, HTML und Textfassung Byte fuer Byte.
 * Fixtures: tests/Fixtures/parity/mail.json (generate-mail-fixtures.mjs).
 */
class MailParityTest extends ParityTestCase
{
    #[Test]
    public function langes_datum_wie_intl_de_at(): void
    {
        foreach (self::fixture('mail')['dates'] as $c) {
            $this->assertSame($c['output'], MailLayout::formatDateLong($c['input']), $c['input']);
        }
    }

    #[Test]
    public function hotel_buchungsbestaetigung_byte_gleich(): void
    {
        foreach (self::fixture('mail')['hotel'] as $i => $c) {
            $this->assertSame($c['output'], MailTemplates::hotelBookingConfirmation($c['input']), "Hotelmail #{$i}");
        }
    }

    #[Test]
    public function reservierungsmail_an_den_gast_byte_gleich(): void
    {
        foreach (self::fixture('mail')['restaurant'] as $i => $c) {
            $this->assertSame($c['output'], MailTemplates::restaurantReservation($c['input']['data'], $c['input']['variant']), "Gastmail #{$i}");
        }
    }

    #[Test]
    public function betriebsmail_byte_gleich(): void
    {
        foreach (self::fixture('mail')['operator'] as $i => $c) {
            $this->assertSame($c['output'], MailTemplates::restaurantOperatorNotice($c['input']), "Betriebsmail #{$i}");
        }
    }
}
