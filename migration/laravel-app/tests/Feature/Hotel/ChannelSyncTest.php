<?php

namespace Tests\Feature\Hotel;

use App\Models\Booking;
use App\Models\RoomType;
use App\Services\Channel\ChannelSignature;
use App\Services\Channel\ChannelSync;
use App\Services\Channel\MockChannelProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Vertriebskanal wie lib/hotel/channel/*: Aufgaben ohne Kanal, Mock-Kanal,
 * Zuordnung, Webhook mit Signatur und Idempotenz, Storno, Ueberbuchung,
 * geplanter Lauf. Nur der Testkanal "mock" - kein echter Anbieter.
 */
class ChannelSyncTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private const SECRET = 'kanal-geheimnis-nur-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        MockChannelProvider::reset();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function useMockChannel(): void
    {
        config(['services.channel' => ['provider' => 'mock', 'property_id' => 'HOTEL-1', 'token' => 'token-nur-test', 'webhook_secret' => self::SECRET]]);
    }

    private function confirmMapping(string $code, string $external): void
    {
        DB::table('channel_mappings')->insert([
            'hotel_id' => DB::table('hotels')->value('id'), 'provider' => 'mock', 'room_type_id' => $this->type($code)->id,
            'external_property_id' => 'HOTEL-1', 'external_room_type_id' => $external, 'sync_status' => 'CONFIRMED', 'created_at' => now(),
        ]);
    }

    private function book(int $offset = 10): Booking
    {
        [$in, $out] = self::sameYearRange($offset, 2);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest("kanal{$offset}@test.invalid")]))->assertCreated();

        return Booking::query()->orderByDesc('id')->first();
    }

    private function webhook(array $body, ?string $sig = null)
    {
        $raw = json_encode($body);

        return $this->call('POST', '/api/channel/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CHANNEL_SIGNATURE' => $sig ?? ChannelSignature::sign($raw, self::SECRET, time())], $raw);
    }

    private static function external(array $over = []): array
    {
        return $over + [
            'externalRef' => 'BDC-1001', 'status' => 'NEW', 'messageId' => 'msg-1', 'externalRoomTypeId' => 'EXT-DZ', 'externalRatePlanId' => null,
            'checkIn' => '2027-03-10', 'checkOut' => '2027-03-13', 'adults' => 2, 'children' => 0,
            'guest' => ['firstName' => 'Ext', 'lastName' => 'Gast', 'email' => 'EXT@test.invalid', 'phone' => null, 'countryCode' => 'de'],
            'totalAmount' => '400.01', 'currency' => 'eur', 'source' => 'BOOKING_COM', 'note' => 'via Portal',
        ];
    }

    #[Test]
    public function ohne_kanal_entsteht_eine_aufgabe_fuer_den_manuellen_abgleich(): void
    {
        $b = $this->book();

        $job = DB::table('sync_jobs')->sole();
        $this->assertSame(['manual', 'OUTBOUND', 'AVAILABILITY_PUSH', 'PENDING', $b->id], [$job->provider, $job->direction, $job->operation, $job->status, (int) $job->booking_id]);
        $this->assertSame('Verfügbarkeit im Portal von Hand nachziehen. Diese Aufgabe behauptet keine Übertragung.', $job->last_error);
        $this->assertSame([$b->check_in->format('Y-m-d'), $b->check_out->format('Y-m-d')], [$job->date_from, $job->date_to]);

        app(ChannelSync::class)->enqueueAvailabilityForBooking($b->id);
        $this->assertSame(1, DB::table('sync_jobs')->count(), 'keine doppelte offene Aufgabe');

        $this->assertTrue(ChannelSync::completeManualTask($job->id));
        $this->assertSame('DONE', DB::table('sync_jobs')->value('status'));
        $this->assertSame(['provider' => null, 'processed' => 0, 'done' => 0, 'failed' => 0, 'retrying' => 0], app(ChannelSync::class)->runDueJobs());
    }

    #[Test]
    public function mock_kanal_meldet_freie_zimmer_oder_verlangt_zuordnung(): void
    {
        $this->useMockChannel();
        $b = $this->book();
        $this->assertSame('NEEDS_MAPPING', DB::table('sync_jobs')->value('status'));
        $this->assertSame('Für diese Zimmerart ist keine externe Zuordnung hinterlegt.', DB::table('sync_jobs')->value('last_error'));
        $this->assertFalse(ChannelSync::completeManualTask((int) DB::table('sync_jobs')->value('id')), 'echte Auftraege nicht von Hand erledigen');

        DB::table('sync_jobs')->delete();
        $this->confirmMapping('DZ', 'EXT-DZ');
        app(ChannelSync::class)->enqueueAvailabilityForBooking($b->id);
        $this->assertSame('PENDING', DB::table('sync_jobs')->value('status'));

        $result = app(ChannelSync::class)->runDueJobs();
        $this->assertSame(['provider' => 'mock', 'processed' => 1, 'done' => 1, 'failed' => 0, 'retrying' => 0], $result);
        $this->assertSame(['DONE', 'mock-1'], [DB::table('sync_jobs')->value('status'), DB::table('sync_jobs')->value('external_ref')]);

        $push = MockChannelProvider::$pushes[0];
        $this->assertSame(['HOTEL-1', 'EXT-DZ'], [$push['externalPropertyId'], $push['externalRoomTypeId']]);
        $this->assertCount(2, $push['days']);
        $free = $push['days'][0]['roomsAvailable'];
        $this->assertSame(RoomType::query()->where('code', 'DZ')->sole()->rooms()->where('active', true)->count() - 1, $free, 'dieselbe Rechnung wie der Kalender');
    }

    #[Test]
    public function fehlschlag_wird_wiederholt_mit_wachsender_wartezeit(): void
    {
        $this->useMockChannel();
        $this->confirmMapping('DZ', 'EXT-DZ');
        $this->book();
        MockChannelProvider::$fail = true;

        $this->assertSame(1, app(ChannelSync::class)->runDueJobs()['retrying']);
        $job = DB::table('sync_jobs')->sole();
        $this->assertSame(['PENDING', 1], [$job->status, (int) $job->attempts]);
        $this->assertGreaterThan(now('UTC')->format('Y-m-d H:i:s'), $job->next_attempt_at);
        $this->assertSame([1, 2, 4, 8, 16, 32, 60, 60], array_map([ChannelSync::class, 'backoffMinutes'], [1, 2, 3, 4, 5, 6, 7, 20]));

        MockChannelProvider::$retryable = false;
        DB::table('sync_jobs')->update(['next_attempt_at' => now('UTC')->subMinute()]);
        $this->assertSame(1, app(ChannelSync::class)->runDueJobs()['failed']);
        $this->assertSame('FAILED', DB::table('sync_jobs')->value('status'));

        $this->assertTrue(ChannelSync::retryJob((int) $job->id));
        $this->assertSame('PENDING', DB::table('sync_jobs')->value('status'));
        $this->assertSame(5, (int) DB::table('sync_jobs')->value('max_attempts'));
    }

    #[Test]
    public function webhook_uebernimmt_reservierung_genau_einmal(): void
    {
        $this->useMockChannel();
        $this->confirmMapping('DZ', 'EXT-DZ');

        $this->webhook(self::external(), 't=1,v1=falsch')->assertStatus(401)->assertExactJson(['error' => 'Nachricht abgewiesen.']);
        $this->webhook(self::external(), ChannelSignature::sign(json_encode(self::external()), self::SECRET, time() - 1000))->assertStatus(401);

        $res = $this->webhook(self::external())->assertOk()->assertJson(['received' => true, 'result' => 'CREATED', 'overbooked' => false]);
        $b = Booking::query()->where('external_booking_id', 'BDC-1001')->sole();
        $this->assertSame($b->booking_number, $res->json('bookingNumber'));
        $this->assertSame(['CONFIRMED', 'BOOKING_COM', 'mock', '400.01', '0.00', 'EUR', 'via Portal'],
            [$b->status->value, $b->source->value, $b->external_channel, $b->total_amount, $b->extras_total, $b->currency, $b->guest_message]);
        $this->assertSame(['133.33', '133.33', '133.35'], DB::table('booking_room_nights')->orderBy('date')->pluck('amount')->all(), 'Rest auf die letzte Nacht');
        $this->assertSame(['ext@test.invalid', 'DE'], [DB::table('guests')->where('id', $b->guest_id)->value('email'), DB::table('guests')->where('id', $b->guest_id)->value('country_code')]);

        // dieselbe Nachricht erneut
        $this->webhook(self::external())->assertOk()->assertExactJson(['received' => true, 'duplicate' => true]);
        // gleiche Reservierung, neue Nachricht -> keine zweite Buchung
        $this->webhook(self::external(['messageId' => 'msg-2']))->assertOk()->assertJson(['result' => 'DUPLICATE']);
        $this->assertSame(1, Booking::query()->where('external_booking_id', 'BDC-1001')->count());

        // Aenderung
        $this->webhook(self::external(['messageId' => 'msg-3', 'status' => 'MODIFIED', 'checkOut' => '2027-03-12', 'totalAmount' => '300']))->assertJson(['result' => 'UPDATED']);
        $this->assertSame(['2027-03-12', '300.00'], [$b->fresh()->check_out->format('Y-m-d'), $b->fresh()->total_amount]);
        $this->assertSame(2, DB::table('booking_room_nights')->count());

        // Storno
        $this->webhook(self::external(['messageId' => 'msg-4', 'status' => 'CANCELLED']))->assertJson(['result' => 'CANCELLED']);
        $this->assertSame('CANCELLED', $b->fresh()->status->value);
        $this->webhook(self::external(['messageId' => 'msg-5', 'status' => 'CANCELLED', 'externalRef' => 'BDC-UNBEKANNT']))->assertJson(['result' => 'UNKNOWN_REFERENCE']);
        $this->assertSame('ATTENTION', DB::table('sync_jobs')->where('message_id', 'msg-5')->value('status'));

        // fehlende Zuordnung
        $this->webhook(self::external(['messageId' => 'msg-6', 'externalRef' => 'BDC-2', 'externalRoomTypeId' => 'EXT-SUITE']))->assertJson(['result' => 'NEEDS_MAPPING']);
        $this->assertSame('NEEDS_MAPPING', DB::table('sync_jobs')->where('message_id', 'msg-6')->value('status'));
        // ungueltige Daten
        $this->webhook(self::external(['messageId' => 'msg-7', 'externalRef' => 'BDC-3', 'adults' => 0]))->assertJson(['result' => 'NEEDS_MAPPING']);
    }

    #[Test]
    public function ohne_kanal_und_geplanter_lauf_gesichert(): void
    {
        $this->webhook(self::external())->assertStatus(503)->assertExactJson(['error' => 'Kein Vertriebskanal eingerichtet.']);

        $this->getJson('/api/cron/channel')->assertStatus(503);
        config(['services.cron_secret' => 'cron-geheimnis-nur-test']);
        $this->getJson('/api/cron/channel')->assertStatus(401)->assertExactJson(['error' => 'Nicht berechtigt.']);
        $this->getJson('/api/cron/channel', ['Authorization' => 'Bearer falsch'])->assertStatus(401);
        $this->getJson('/api/cron/channel', ['Authorization' => 'Bearer cron-geheimnis-nur-test'])->assertOk()->assertExactJson(['ran' => false, 'reason' => 'Kein Vertriebskanal eingerichtet.']);

        $this->useMockChannel();
        MockChannelProvider::$incoming = [self::external(['messageId' => null])];
        $this->confirmMapping('DZ', 'EXT-DZ');
        $this->getJson('/api/cron/channel', ['Authorization' => 'Bearer cron-geheimnis-nur-test'])->assertOk()->assertJson(['ran' => true, 'provider' => 'mock', 'done' => 1]);
        $this->assertSame(1, Booking::query()->where('external_booking_id', 'BDC-1001')->count());
        $this->assertSame('1 von 1 Reservierungen übernommen', DB::table('sync_jobs')->where('operation', 'BOOKING_IMPORT')->where('direction', 'OUTBOUND')->value('external_ref'));

        config(['services.channel.provider' => 'booking-com-echt']);
        $this->webhook(self::external())->assertStatus(503)->assertExactJson(['error' => 'Kanal nicht verfügbar.']);
    }
}
