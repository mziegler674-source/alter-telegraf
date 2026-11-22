<?php

namespace Tests\Feature\Mail;

use App\Domain\Mail\MailTemplates;
use App\Models\EmailLog;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Services\Mail\MailService;
use App\Services\Mail\Notifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\TestCase;

/**
 * Mailversand wie lib/mail/service.ts: wirft nie, protokolliert jeden
 * Versuch, zaehlt Versuche je Anlass, schwaerzt Zugangsdaten.
 * Versand nur ueber den array-Mailer (nichts verlaesst den Rechner).
 */
class MailServiceTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private function service(): MailService
    {
        return app(MailService::class);
    }

    private static function input(array $over = []): array
    {
        return $over + [
            'type' => 'RESTAURANT_RESERVATION_RECEIVED',
            'subjectType' => 'RESTAURANT_RESERVATION',
            'subjectId' => 7,
            'to' => ' gast@example.invalid ',
            'subject' => 'Betreff',
            'html' => '<p>Hallo</p>',
            'text' => "Hallo\n",
        ];
    }

    /** @return list<\Illuminate\Mail\SentMessage> */
    private function sent(): array
    {
        return array_values(Mail::mailer('array')->getSymfonyTransport()->messages()->all());
    }

    #[Test]
    public function versendet_html_und_text_und_protokolliert(): void
    {
        $r = $this->service()->send(self::input(['replyTo' => 'hotel@example.invalid']));

        $this->assertSame('SENT', $r['status']);
        $this->assertSame('array', $r['transport']);
        $this->assertSame(1, $r['attempt']);
        $this->assertNotNull($r['messageId']);

        $msg = $this->sent()[0]->getOriginalMessage();
        $this->assertSame('gast@example.invalid', $msg->getTo()[0]->getAddress(), 'Empfaenger getrimmt');
        $this->assertSame('test-absender@example.invalid', $msg->getFrom()[0]->getAddress());
        $this->assertSame('hotel@example.invalid', $msg->getReplyTo()[0]->getAddress());
        $this->assertSame('<p>Hallo</p>', $msg->getHtmlBody());
        $this->assertSame("Hallo\n", $msg->getTextBody());

        $log = EmailLog::query()->sole();
        $this->assertSame(['RESTAURANT_RESERVATION_RECEIVED', ' gast@example.invalid ', 'Betreff', 'SENT', 'array', null, 'RESTAURANT_RESERVATION', 7, 1],
            [$log->type, $log->recipient, $log->subject, $log->status, $log->transport, $log->error, $log->subject_type, $log->subject_id, $log->attempt]);
        $this->assertSame($r['logId'], $log->id);
    }

    #[Test]
    public function versuche_werden_je_anlass_und_typ_gezaehlt(): void
    {
        $this->service()->send(self::input());
        $this->service()->send(self::input(['type' => 'RESTAURANT_RESERVATION_CONFIRMED']));
        $this->assertSame(2, $this->service()->send(self::input())['attempt']);
        $this->assertSame(1, $this->service()->send(self::input(['subjectId' => 8]))['attempt']);
        $this->assertSame(1, $this->service()->send(self::input(['subjectType' => null, 'subjectId' => null]))['attempt']);
    }

    #[Test]
    public function ungueltige_oder_fehlende_adresse_schlaegt_fehl_ohne_versand(): void
    {
        $a = $this->service()->send(self::input(['to' => 'kein-at']));
        $b = $this->service()->send(self::input(['to' => '  ']));

        $this->assertSame(['FAILED', 'Die Empfängeradresse ist ungültig.'], [$a['status'], $a['error']]);
        $this->assertSame(['FAILED', 'Es ist keine Empfängeradresse hinterlegt.'], [$b['status'], $b['error']]);
        $this->assertCount(0, $this->sent());
        $this->assertSame(2, EmailLog::query()->where('status', 'FAILED')->count());
    }

    #[Test]
    public function ohne_eingerichteten_versandweg_skipped_mit_fehlenden_namen(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => null, 'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null]);

        $r = $this->service()->send(self::input());

        $this->assertSame('SKIPPED', $r['status']);
        $this->assertSame('Mailversand ist nicht eingerichtet (MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD).', $r['error']);
        $this->assertNull($r['transport']);

        config(['mail.default' => 'array', 'mail.from.address' => '']);
        $this->assertSame('Mailversand ist nicht eingerichtet (MAIL_FROM_ADDRESS).', $this->service()->send(self::input())['error']);
    }

    #[Test]
    public function lokaler_testserver_braucht_keine_zugangsdaten(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null]);

        $this->assertSame('smtp', $this->service()->mailerName());
    }

    #[Test]
    public function serverfehler_wirft_nicht_und_schwaerzt_zugangsdaten(): void
    {
        $secret = 'Geheim-Passwort-123';
        Mail::extend('kaputt', fn () => new class($secret) extends AbstractTransport
        {
            public function __construct(private string $s)
            {
                parent::__construct();
            }

            protected function doSend(SentMessage $message): void
            {
                throw new TransportException("535 Authentication failed for {$this->s} / ".base64_encode("user:{$this->s}"));
            }

            public function __toString(): string
            {
                return 'kaputt';
            }
        });
        config([
            'mail.default' => 'kaputt',
            'mail.mailers.kaputt' => ['transport' => 'kaputt', 'username' => 'user', 'password' => $secret],
        ]);

        $r = $this->service()->send(self::input());

        $this->assertSame('FAILED', $r['status']);
        $this->assertSame('kaputt', $r['transport']);
        $this->assertStringNotContainsString($secret, $r['error']);
        $this->assertStringNotContainsString(base64_encode("user:{$secret}"), $r['error']);
        $this->assertStringContainsString('[entfernt]', $r['error']);
        $this->assertStringNotContainsString($secret, (string) EmailLog::query()->sole()->error);
    }

    #[Test]
    public function letzter_status_je_anlass(): void
    {
        $this->service()->send(self::input(['subjectId' => 1, 'to' => 'x']));
        $this->service()->send(self::input(['subjectId' => 1]));
        $this->service()->send(self::input(['subjectId' => 2, 'to' => 'x']));
        $this->service()->send(self::input(['subjectId' => 3, 'subjectType' => 'HOTEL_BOOKING']));

        $latest = $this->service()->latestStatus('RESTAURANT_RESERVATION', [1, 2, 3]);

        $this->assertSame([1, 2], array_keys($latest));
        $this->assertSame(['SENT', 2], [$latest[1]['status'], $latest[1]['attempt']]);
        $this->assertSame('FAILED', $latest[2]['status']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $latest[1]['createdAt']);
        $this->assertSame([], $this->service()->latestStatus('RESTAURANT_RESERVATION', []));
    }

    #[Test]
    public function reservierung_schickt_gastmail_und_betriebsmail(): void
    {
        config(['mail.reservation_notification' => 'betrieb@example.invalid']);
        $restaurant = Restaurant::query()->create(['slug' => 'alter-telegraf', 'name' => 'Alter Telegraf']);
        $r = Reservation::query()->create([
            'restaurant_id' => $restaurant->id, 'first_name' => 'Anna', 'last_name' => 'Gast', 'email' => 'anna@example.invalid',
            'phone' => '+43 660 1', 'reservation_date' => '2026-12-02 00:00:00', 'reservation_time' => '18:00', 'guests' => 2,
            'message' => 'Fensterplatz', 'status' => 'NEW',
        ]);

        $n = app(Notifications::class);
        $this->assertSame('SENT', $n->sendRestaurantReservationMail($r->id, 'RECEIVED')['status']);
        $this->assertSame('SENT', $n->sendRestaurantOperatorNotice($r->id)['status']);

        [$guest, $operator] = $this->sent();
        $expected = MailTemplates::restaurantReservation([
            'restaurantName' => 'Alter Telegraf', 'firstName' => 'Anna', 'lastName' => 'Gast', 'email' => 'anna@example.invalid',
            'phone' => '+43 660 1', 'date' => '2026-12-02', 'time' => '18:00', 'guests' => 2, 'message' => 'Fensterplatz',
        ], 'RECEIVED');
        $this->assertSame($expected['subject'], $guest->getOriginalMessage()->getSubject());
        $this->assertSame($expected['html'], $guest->getOriginalMessage()->getHtmlBody());
        $this->assertSame('betrieb@example.invalid', $operator->getOriginalMessage()->getTo()[0]->getAddress());
        $this->assertSame('anna@example.invalid', $operator->getOriginalMessage()->getReplyTo()[0]->getAddress(), 'Antwort an den Gast');

        config(['mail.reservation_notification' => '']);
        $this->assertNull($n->sendRestaurantOperatorNotice($r->id), 'ohne Betriebsadresse keine Betriebsmail');
        $this->assertNull($n->sendRestaurantReservationMail(999999, 'RECEIVED'));
    }

    #[Test]
    public function buchung_schickt_bestaetigung_mit_den_gebuchten_werten(): void
    {
        $this->seedHotel();
        [$in, $out] = self::sameYearRange(10, 3);

        $res = $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'breakfast' => true]))->assertCreated();
        $this->assertSame('SENT', $res->json('booking.confirmationMail'));

        $mail = $this->sent()[0]->getOriginalMessage();
        $number = $res->json('booking.bookingNumber');
        $this->assertStringStartsWith("Buchungsbestätigung {$number} – ", $mail->getSubject());
        $this->assertStringContainsString('480,30', $mail->getTextBody());
        $this->assertStringContainsString('Nächtigungsabgabe (2,50', $mail->getTextBody());
        $this->assertSame(1, EmailLog::query()->where('type', 'HOTEL_BOOKING_CONFIRMATION')->count());

        // Ein Ausfall des Versands gefaehrdet die Buchung nicht.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => null]);
        [$in2, $out2] = self::sameYearRange(40, 2);
        $res = $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in2, $out2, ['adults' => 2, 'guest' => self::guest('zweit@test.invalid')]))->assertCreated();
        $this->assertSame('SKIPPED', $res->json('booking.confirmationMail'));
    }
}
