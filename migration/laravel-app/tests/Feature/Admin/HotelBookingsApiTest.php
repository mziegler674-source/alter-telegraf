<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\PaymentEvent;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\User;
use App\Services\Payment\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\Support\FakePaymentProvider;
use Tests\TestCase;

/**
 * /api/admin/hotel/buchungen wie app/api/admin/hotel/buchungen/route.ts und
 * lib/hotel/operator-booking.ts: Liste, Aktionen, Zimmerzuweisung,
 * Erfassung durch den Betrieb und Belastung der Kartengarantie (nur mit dem
 * Testanbieter - keine echte Karte, keine echte Belastung).
 */
class HotelBookingsApiTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private User $admin;

    private FakePaymentProvider $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        $this->admin = User::factory()->create();
        $this->fake = new FakePaymentProvider;
        app(PaymentGateway::class)->fake($this->fake);
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function api(string $method, array $body = [])
    {
        return $this->actingAs($this->admin)->json($method, '/api/admin/hotel/buchungen', $body);
    }

    private function webBooking(int $offset = 10, bool $card = false, string $email = 'gast@test.invalid'): Booking
    {
        [$in, $out] = self::sameYearRange($offset, 3);
        $payload = $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest($email)]);

        if ($card) {
            RatePlan::query()->update(['card_guarantee_required' => true]);
            $this->fake->setups["seti_{$offset}"] = FakePaymentProvider::card($email, "pm_{$offset}");
            $payload['cardSetupRef'] = "seti_{$offset}";
        }

        $this->postJson('/api/hotel/buchung', $payload)->assertCreated();
        RatePlan::query()->update(['card_guarantee_required' => false]);

        return Booking::query()->orderByDesc('id')->first();
    }

    #[Test]
    public function nur_rolle_admin(): void
    {
        $this->getJson('/api/admin/hotel/buchungen')->assertStatus(401);
        $this->actingAs(User::factory()->employee()->create())->getJson('/api/admin/hotel/buchungen')->assertStatus(403)
            ->assertExactJson(['error' => 'Für diesen Bereich fehlt die Berechtigung.']);
    }

    #[Test]
    public function liste_mit_zuweisbaren_zimmern_mail_und_kanalstand(): void
    {
        $b = $this->webBooking();
        $row = $this->api('GET')->assertOk()->json('bookings.0');

        $this->assertSame([$b->booking_number, 'CONFIRMED', 'WEBSITE', 'Website'], [$row['bookingNumber'], $row['status'], $row['source'], $row['sourceLabel']]);
        $this->assertSame('SENT', $row['confirmationMail']['status']);
        $this->assertSame(['status' => 'PENDING', 'operation' => 'AVAILABILITY_PUSH', 'error' => 'Verfügbarkeit im Portal von Hand nachziehen. Diese Aufgabe behauptet keine Übertragung.'], $row['channelSync']);
        $this->assertSame(['ok' => false, 'grund' => 'Für diese Buchung ist keine Karte hinterlegt.'], $row['payment']['basis']);
        $this->assertSame('1 Doppelbett', $row['rooms'][0]['bedTypeLabel']);
        $dzDouble = Room::query()->where('room_type_id', $this->type('DZ')->id)->where('bed_type', 'DOPPELBETT')->where('active', true)->pluck('id')->sort()->values()->all();
        $this->assertEqualsCanonicalizing($dzDouble, $row['rooms'][0]['assignableRoomIds']);
        $this->assertTrue($row['cancellationToday']['free']);
        $this->assertStringNotContainsString('password', $this->api('GET')->getContent());
    }

    #[Test]
    public function zimmer_zuweisen_mit_pruefung_unter_sperre(): void
    {
        $a = $this->webBooking(10, false, 'a@test.invalid');
        $b = $this->webBooking(11, false, 'b@test.invalid');
        $posA = DB::table('booking_rooms')->where('booking_id', $a->id)->value('id');
        $posB = DB::table('booking_rooms')->where('booking_id', $b->id)->value('id');
        $room = Room::query()->where('room_type_id', $this->type('DZ')->id)->where('bed_type', 'DOPPELBETT')->orderBy('id')->first();

        $this->api('PATCH', ['id' => $a->id, 'action' => 'assignRoom', 'bookingRoomId' => $posA, 'roomId' => $room->id])->assertOk();
        $this->assertSame($room->id, (int) DB::table('booking_rooms')->where('id', $posA)->value('room_id'));

        $this->api('PATCH', ['id' => $b->id, 'action' => 'assignRoom', 'bookingRoomId' => $posB, 'roomId' => $room->id])->assertStatus(409)
            ->assertExactJson(['error' => "Zimmer {$room->number} ist in diesem Zeitraum bereits durch Buchung {$a->booking_number} belegt."]);

        $ez = Room::query()->where('room_type_id', $this->type('EZ')->id)->first();
        $this->api('PATCH', ['id' => $b->id, 'action' => 'assignRoom', 'bookingRoomId' => $posB, 'roomId' => $ez->id])->assertStatus(409)
            ->assertExactJson(['error' => "Zimmer {$ez->number} gehört zu einer anderen Zimmerart."]);

        $this->api('PATCH', ['id' => $a->id, 'action' => 'assignRoom', 'bookingRoomId' => $posB, 'roomId' => $room->id])->assertStatus(404);
        $this->api('PATCH', ['id' => $a->id, 'action' => 'assignRoom', 'bookingRoomId' => $posA, 'roomId' => null])->assertOk();
        $this->assertNull(DB::table('booking_rooms')->where('id', $posA)->value('room_id'));
    }

    #[Test]
    public function statuswechsel_und_mail(): void
    {
        $b = $this->webBooking();

        $this->api('PATCH', ['id' => $b->id, 'action' => 'confirm'])->assertStatus(409)->assertExactJson(['error' => 'Nur offene Buchungen können bestätigt werden.']);
        $res = $this->api('PATCH', ['id' => $b->id, 'action' => 'resendConfirmation'])->assertOk();
        $this->assertSame(['status' => 'SENT', 'error' => null, 'attempt' => 2], $res->json('mail'));
        $this->assertSame(['PHONE', 'EMAIL', 'WALK_IN', 'MANUAL', 'BOOKING_COM', 'EXPEDIA', 'AIRBNB', 'OTHER'], $res->json('sources'));

        $this->api('PATCH', ['id' => $b->id, 'action' => 'markNoShow'])->assertOk();
        $this->assertSame('NO_SHOW', $b->fresh()->status->value);
        $this->api('PATCH', ['id' => $b->id, 'action' => 'markNoShow'])->assertStatus(409)->assertExactJson(['error' => 'Die Buchung ist bereits als Nichtanreise vermerkt.']);

        $this->api('PATCH', ['id' => $b->id, 'action' => 'cancel'])->assertOk();
        $this->assertSame('CANCELLED', $b->fresh()->status->value);
        $this->assertNotNull($b->fresh()->cancelled_at);
        $this->api('PATCH', ['id' => $b->id, 'action' => 'cancel'])->assertStatus(409);
        $this->api('PATCH', ['id' => $b->id, 'action' => 'gibtsnicht'])->assertStatus(400)->assertExactJson(['error' => 'Unbekannte Aktion.']);
        $this->api('PATCH', ['id' => 99999, 'action' => 'cancel'])->assertStatus(404);
    }

    #[Test]
    public function belastung_nur_mit_bestaetigung_und_passendem_betrag(): void
    {
        $b = $this->webBooking(1, true, 'karte@test.invalid');
        $this->api('PATCH', ['id' => $b->id, 'action' => 'markNoShow'])->assertOk();

        $preview = $this->api('PATCH', ['id' => $b->id, 'action' => 'chargePreview'])->assertOk()->json('result');
        $this->assertTrue($preview['basis']['ok']);
        $this->assertTrue($preview['noShow']);
        $amount = $preview['decision']['amount'];
        $this->assertTrue($preview['decision']['allowed']);
        $this->assertSame([], $this->fake->charges, 'Vorschau belastet nichts');

        $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirmedAmount' => $amount])->assertStatus(400)->assertExactJson(['error' => 'Eine Belastung muss ausdrücklich bestätigt werden.']);
        $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirm' => true])->assertStatus(400)->assertExactJson(['error' => 'Bitte den angezeigten Betrag mitbestätigen.']);
        $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirm' => true, 'confirmedAmount' => '1.00'])->assertStatus(409)
            ->assertJsonPath('details.amountChanged', true);
        $this->assertSame([], $this->fake->charges);

        // Abgelehnt: protokolliert, keine Belastung, neuer Versuch mit neuem Schluessel
        $this->fake->nextCharge = 'DECLINED';
        $res = $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirm' => true, 'confirmedAmount' => $amount])->assertOk();
        $this->assertSame('DECLINED', $res->json('result.outcome'));
        $this->assertSame('FAILED', $b->fresh()->payment_status->value);
        $this->assertNull($b->fresh()->payment_charged_at);
        $this->assertSame("cancel-{$b->booking_number}-0", $this->fake->charges[0]['idempotencyKey']);

        $this->fake->nextCharge = 'SUCCEEDED';
        $res = $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirm' => true, 'confirmedAmount' => $amount])->assertOk();
        $this->assertSame('Die Stornogebühr wurde abgebucht.', $res->json('result.nextStep'));
        $this->assertSame("cancel-{$b->booking_number}-1", $this->fake->charges[1]['idempotencyKey']);
        $this->assertSame(\App\Domain\Support\Money::toCents($amount), $this->fake->charges[1]['amountInCents']);
        $fresh = $b->fresh();
        $this->assertSame(['CHARGED', $amount], [$fresh->payment_status->value, $fresh->cancellation_fee]);
        $this->assertNotNull($fresh->payment_charged_at);
        $this->assertSame(2, PaymentEvent::query()->where('event_type', 'charge.attempt')->count());

        // Nie doppelt
        $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirm' => true, 'confirmedAmount' => $amount])->assertStatus(409)
            ->assertExactJson(['error' => 'Diese Buchung wurde bereits belastet.']);
        $this->assertCount(2, $this->fake->charges);
    }

    #[Test]
    public function karte_freigeben_und_ohne_anbieter(): void
    {
        $b = $this->webBooking(20, true, 'frei@test.invalid');

        $this->api('PATCH', ['id' => $b->id, 'action' => 'releaseGuarantee'])->assertOk()->assertJsonPath('result.released', true);
        $this->assertSame('CANCELLED', $b->fresh()->payment_status->value);
        $this->assertSame('pm_20', $this->fake->released[0]['methodRef']);

        $plain = $this->webBooking(30, false, 'ohne@test.invalid');
        $this->api('PATCH', ['id' => $plain->id, 'action' => 'releaseGuarantee'])->assertStatus(409)->assertExactJson(['error' => 'Für diese Buchung ist keine Karte hinterlegt.']);

        app(PaymentGateway::class)->fake(null);
        $this->api('PATCH', ['id' => $b->id, 'action' => 'chargeFee', 'confirm' => true, 'confirmedAmount' => '1.00'])->assertStatus(503)
            ->assertExactJson(['error' => 'Es ist kein Zahlungsanbieter eingerichtet.']);
    }

    #[Test]
    public function erfassung_durch_den_betrieb(): void
    {
        [$in, $out] = self::sameYearRange(40, 2);
        $base = ['action' => 'create', 'source' => 'PHONE', 'checkIn' => $in, 'checkOut' => $out, 'adults' => 1, 'children' => 0,
            'roomTypeId' => $this->type('EZ')->id, 'guest' => ['firstName' => 'Tom', 'lastName' => 'Telefon']];

        $this->api('POST', ['action' => 'x'] + $base)->assertStatus(400)->assertExactJson(['error' => 'Unbekannte Aktion.']);
        $this->api('POST', ['source' => 'WEBSITE'] + $base)->assertStatus(400)->assertExactJson(['error' => 'Bitte eine gültige Buchungsquelle wählen.']);
        $this->api('POST', ['adults' => 3] + $base)->assertStatus(400)->assertJson(['error' => 'Einzelzimmer ist für höchstens 1 Person(en) ausgelegt.']);
        $this->api('POST', ['guest' => ['firstName' => '', 'lastName' => 'X']] + $base)->assertStatus(400)->assertJsonPath('details.field', 'firstName');

        $res = $this->api('POST', $base)->assertCreated();
        $b = Booking::query()->where('booking_number', $res->json('booking.bookingNumber'))->sole();
        $this->assertSame(['PHONE', 'CONFIRMED', 'PAY_AT_HOTEL', 'NOT_REQUIRED', null], [$b->source->value, $b->status->value, $b->payment_method->value, $b->payment_status->value, $b->external_channel]);
        $this->assertFalse($res->json('booking.overbooked'));
        $this->assertSame(0, DB::table('booking_extras')->where('booking_id', $b->id)->count(), 'wie in der Quelle ohne Zusatzpositionen');

        // Manueller Betrag: gleichmaessig verteilt, Rest auf die letzte Nacht, gekennzeichnet
        $res = $this->api('POST', ['source' => 'BOOKING_COM', 'externalRef' => 'BDC-1', 'totalAmount' => '100,01', 'note' => 'Portal'] + $base)->assertCreated();
        $m = Booking::query()->where('booking_number', $res->json('booking.bookingNumber'))->sole();
        $this->assertSame(['100.01', 'BOOKING_COM', 'BDC-1', 'Manuell vorgegebener Gesamtbetrag: 100.01. Portal'], [$m->total_amount, $m->external_channel, $m->external_booking_id, $m->internal_note]);
        $pos = DB::table('booking_rooms')->where('booking_id', $m->id)->value('id');
        $this->assertSame(['50.00', '50.01'], DB::table('booking_room_nights')->where('booking_room_id', $pos)->orderBy('date')->pluck('amount')->all());
        $this->api('POST', ['source' => 'BOOKING_COM', 'externalRef' => 'BDC-1', 'totalAmount' => '1'] + $base)->assertStatus(409)
            ->assertExactJson(['error' => "Diese externe Referenz ist bereits als Buchung {$m->booking_number} erfasst."]);

        // Ausgebucht: nur mit ausdruecklicher Ueberbuchung
        $this->leaveRooms('EZ', 0, $in, $out);
        $this->api('POST', $base)->assertStatus(409)->assertJsonPath('error', fn ($e) => str_contains($e, 'ausgebucht. Erfassung nur mit ausdrücklicher Überbuchung möglich.'));
        $res = $this->api('POST', ['allowOverbooking' => true] + $base)->assertCreated();
        $this->assertTrue($res->json('booking.overbooked'));
        $this->assertStringStartsWith('Diese Buchung ist eine Überbuchung: Am ', $res->json('booking.warning'));
    }
}
