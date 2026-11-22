<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\User;
use App\Services\Channel\MockChannelProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\TestCase;

/**
 * /api/admin/hotel/kanaele wie app/api/admin/hotel/kanaele/route.ts.
 * Nur der Testkanal "mock" - kein echter Anbieter, keine Uebertragung nach aussen.
 */
class HotelChannelsApiTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private const URL = '/api/admin/hotel/kanaele';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        MockChannelProvider::reset();
        $this->admin = User::factory()->create();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function api(string $method, array $body = [])
    {
        return $this->actingAs($this->admin)->json($method, self::URL, $body);
    }

    private function useMockChannel(): void
    {
        config(['services.channel' => ['provider' => 'mock', 'property_id' => 'HOTEL-1', 'token' => 'token-nur-test', 'webhook_secret' => 'geheim-nur-test']]);
    }

    private function book(int $offset = 10, string $type = 'DZ'): Booking
    {
        [$in, $out] = self::sameYearRange($offset, 2);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload($type, $in, $out, ['adults' => $type === 'DZ' ? 2 : 1, 'guest' => self::guest("k{$offset}@test.invalid")]))->assertCreated();

        return Booking::query()->orderByDesc('id')->first();
    }

    private function mapping(array $over = []): array
    {
        return ['action' => 'saveMapping', 'provider' => 'MOCK', 'roomTypeId' => $this->type('DZ')->id, 'externalPropertyId' => 'HOTEL-1',
            'externalRoomTypeId' => 'EXT-DZ', 'syncStatus' => 'CONFIRMED', ...$over];
    }

    #[Test]
    public function nur_rolle_admin(): void
    {
        $this->getJson(self::URL)->assertStatus(401);
        $this->actingAs(User::factory()->employee()->create())->postJson(self::URL, ['action' => 'runJobs'])->assertStatus(403);
    }

    #[Test]
    public function ohne_kanal_nicht_eingerichtet_mit_manuellen_aufgaben(): void
    {
        $b = $this->book();
        $data = $this->api('GET')->assertOk()->json();

        $this->assertSame('NOT_CONFIGURED', $data['status']['state']);
        $this->assertNull($data['status']['provider']);
        $this->assertSame(['CHANNEL_PROVIDER', 'CHANNEL_PROPERTY_ID', 'CHANNEL_API_TOKEN', 'CHANNEL_WEBHOOK_SECRET'], $data['status']['missing']);
        $this->assertSame([], $data['jobs'], 'Manuelle Aufgaben sind keine Uebertragungsauftraege');
        $this->assertSame(1, $data['counts']['unsyncedBookings']);

        $task = $data['manualTasks'][0];
        $this->assertSame([$b->booking_number, 'Doppelzimmer', 2], [$task['bookingNumber'], $task['roomTypeName'], count($task['days'])]);
        $this->assertSame(substr((string) $b->getRawOriginal('check_in'), 0, 10), $task['days'][0]['date']);
        $dzRooms = DB::table('rooms')->where('room_type_id', $this->type('DZ')->id)->where('active', true)->where('status', '!=', 'OUT_OF_SERVICE')->count();
        $this->assertSame($dzRooms, $task['totalRooms']);
        $this->assertSame($dzRooms - 1, $task['days'][0]['free']);
        $this->assertFalse($task['needsClosing']);

        $this->api('POST', ['action' => 'pullBookings'])->assertStatus(409)->assertExactJson(['error' => 'Es ist kein Vertriebskanal eingerichtet.']);
        $this->assertSame(['provider' => null, 'processed' => 0, 'done' => 0, 'failed' => 0, 'retrying' => 0], $this->api('POST', ['action' => 'runJobs'])->assertOk()->json('run'));
    }

    #[Test]
    public function ausgebuchte_tage_verlangen_schliessen_und_abhaken(): void
    {
        [$in, $out] = self::sameYearRange(15, 2);
        $this->leaveRooms('EZ', 1, $in, $out);
        $b = $this->book(15, 'EZ');
        $task = collect($this->api('GET')->json('manualTasks'))->firstWhere('bookingNumber', $b->booking_number);
        $this->assertTrue($task['needsClosing']);
        $this->assertSame(0, $task['days'][0]['free']);

        $this->api('POST', ['action' => 'completeManualTask', 'jobId' => 999999])->assertStatus(404)->assertExactJson(['error' => 'Aufgabe nicht gefunden.']);
        $this->api('POST', ['action' => 'completeManualTask', 'jobId' => $task['id']])->assertOk()->assertExactJson(['success' => true]);
        $this->assertNull(collect($this->api('GET')->json('manualTasks'))->firstWhere('id', $task['id']));
        $row = DB::table('sync_jobs')->where('id', $task['id'])->first();
        $this->assertSame(['DONE', null], [$row->status, $row->last_error]);
        $this->assertNotNull($row->completed_at);
    }

    #[Test]
    public function zustand_streng_von_zuordnung_bis_ok(): void
    {
        $this->useMockChannel();
        $this->assertSame('NO_MAPPING', $this->api('GET')->json('status.state'));

        $this->api('POST', $this->mapping())->assertCreated();
        $this->book();
        $state = $this->api('GET')->json('status');
        $this->assertSame(['PENDING', 'mock', [], 1], [$state['state'], $state['provider'], $state['missing'], $state['confirmedMappings']]);
        $this->assertGreaterThan(0, $state['counts']['pending']);

        $run = $this->api('POST', ['action' => 'runJobs'])->assertOk()->json('run');
        $this->assertSame('mock', $run['provider']);
        $this->assertGreaterThan(0, $run['done']);
        $data = $this->api('GET')->json();
        $this->assertSame('OK', $data['status']['state']);
        $this->assertNotNull($data['status']['lastSuccessAt']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z$/', $data['status']['lastSuccessAt']);
        $this->assertSame('Synchronisiert', $data['jobs'][0]['statusLabel']);
        $this->assertSame(0, $data['counts']['unsyncedBookings']);

        // Fehlschlag (nicht wiederholbar) -> ERROR, erneuter Versuch mit Ergebnis
        MockChannelProvider::$fail = true;
        MockChannelProvider::$retryable = false;
        $this->book(20);
        $this->api('POST', ['action' => 'runJobs']);
        $this->assertSame('ERROR', $this->api('GET')->json('status.state'));
        $failed = collect($this->api('GET')->json('jobs'))->firstWhere('status', 'FAILED');
        $this->assertNotNull($failed['lastError']);

        MockChannelProvider::$fail = false;
        $this->api('POST', ['action' => 'retryJob', 'jobId' => 999999])->assertStatus(404)->assertExactJson(['error' => 'Auftrag nicht gefunden.']);
        $this->assertSame(1, $this->api('POST', ['action' => 'retryJob', 'jobId' => $failed['id']])->assertOk()->json('run.done'));
        $this->assertSame('OK', $this->api('GET')->json('status.state'));
    }

    #[Test]
    public function reservierungen_abrufen_mit_kanal(): void
    {
        $this->useMockChannel();
        $response = $this->api('POST', ['action' => 'pullBookings'])->assertOk();
        $this->assertIsInt($response->json('jobId'));
        $this->assertSame('mock', $response->json('run.provider'));
        $this->assertSame('BOOKING_IMPORT', DB::table('sync_jobs')->where('id', $response->json('jobId'))->value('operation'));
    }

    #[Test]
    public function zuordnung_anlegen_aendern_und_entfernen(): void
    {
        $id = $this->api('POST', $this->mapping(['note' => 'erst']))->assertCreated()->json('id');
        $row = DB::table('channel_mappings')->where('id', $id)->first();
        $this->assertSame(['mock', 'EXT-DZ', 'CONFIRMED', null, null], [$row->provider, $row->external_room_type_id, $row->sync_status, $row->rate_plan_id, $row->updated_at]);

        // gleicher Anbieter + externe Zimmerart -> dieselbe Zeile wird ueberschrieben
        $plan = DB::table('rate_plans')->value('id');
        $this->api('POST', $this->mapping(['provider' => 'mock', 'roomTypeId' => $this->type('EZ')->id, 'ratePlanId' => (string) $plan, 'syncStatus' => 'DISABLED']))->assertOk()->assertExactJson(['success' => true, 'id' => $id]);
        $row = DB::table('channel_mappings')->where('id', $id)->first();
        $this->assertSame([$this->type('EZ')->id, $plan, 'DISABLED', null], [(int) $row->room_type_id, (int) $row->rate_plan_id, $row->sync_status, $row->note]);
        $this->assertNotNull($row->updated_at);
        $this->assertSame(1, DB::table('channel_mappings')->count());

        $listed = $this->api('GET')->json('mappings.0');
        $this->assertSame(['Einzelzimmer', DB::table('rate_plans')->where('id', $plan)->value('name')], [$listed['roomTypeName'], $listed['ratePlanName']]);

        $this->api('POST', ['action' => 'deleteMapping', 'mappingId' => 999999])->assertStatus(404)->assertExactJson(['error' => 'Zuordnung nicht gefunden.']);
        $this->api('POST', ['action' => 'deleteMapping', 'mappingId' => $id])->assertOk();
        $this->assertSame(0, DB::table('channel_mappings')->count());
    }

    #[Test]
    public function zuordnung_pruefungen(): void
    {
        $this->api('POST', $this->mapping(['roomTypeId' => 999999]))->assertStatus(400)->assertExactJson(['error' => 'Unbekannte Zimmerart.']);
        $this->api('POST', $this->mapping(['roomTypeId' => '']))->assertStatus(400)->assertExactJson(['error' => 'Ungültige ID.']);
        $this->api('POST', $this->mapping(['ratePlanId' => 999999]))->assertStatus(400)->assertExactJson(['error' => 'Unbekannter Rate Plan.']);
        $this->api('POST', $this->mapping(['ratePlanId' => 'abc']))->assertStatus(400)->assertExactJson(['error' => 'Unbekannter Rate Plan.']);
        $this->api('POST', $this->mapping(['provider' => ' ']))->assertStatus(400)->assertExactJson(['error' => 'Anbieter ist erforderlich.']);
        $this->api('POST', $this->mapping(['externalPropertyId' => '']))->assertStatus(400)->assertExactJson(['error' => 'Externe Unterkunft ist erforderlich.']);
        $this->api('POST', $this->mapping(['syncStatus' => 'JA']))->assertStatus(400)->assertExactJson(['error' => 'Status ist ungültig.']);
        $this->assertSame(0, DB::table('channel_mappings')->count());
        $this->api('POST', ['action' => 'irgendwas'])->assertStatus(400)->assertExactJson(['error' => 'Unbekannte Aktion.']);
    }

    #[Test]
    public function aufraeumen_entfernt_nur_alte_erledigte(): void
    {
        $old = now('UTC')->subDays(91)->format('Y-m-d H:i:s');
        $recent = now('UTC')->subDays(10)->format('Y-m-d H:i:s');
        foreach ([['DONE', $old], ['DONE', $recent], ['FAILED', $old]] as [$status, $at]) {
            DB::table('sync_jobs')->insert(['provider' => 'mock', 'direction' => 'OUTBOUND', 'operation' => 'AVAILABILITY_PUSH', 'status' => $status, 'created_at' => $at]);
        }
        $this->assertSame(1, $this->api('POST', ['action' => 'cleanupJobs'])->assertOk()->json('removed'));
        $this->assertSame(['DONE', 'FAILED'], DB::table('sync_jobs')->orderBy('id')->pluck('status')->all());
    }

    #[Test]
    public function auftragsliste_begrenzt_und_buchungsgruppen(): void
    {
        for ($i = 0; $i < 65; $i++) {
            DB::table('sync_jobs')->insert(['provider' => 'mock', 'direction' => 'OUTBOUND', 'operation' => 'AVAILABILITY_PUSH', 'status' => 'SKIPPED', 'created_at' => now()]);
        }
        $web = $this->book();
        DB::table('bookings')->insert(DB::table('bookings')->where('id', $web->id)->get()->map(fn ($b) => array_merge((array) $b, [
            'id' => null, 'booking_number' => 'AT-2026-EXT001', 'source' => 'BOOKING_COM', 'external_channel' => 'mock', 'external_booking_id' => 'BDC-9', 'internal_note' => 'Achtung Überbuchung',
        ]))->all());
        DB::table('bookings')->insert(DB::table('bookings')->where('id', $web->id)->get()->map(fn ($b) => array_merge((array) $b, [
            'id' => null, 'booking_number' => 'AT-2026-TEL001', 'source' => 'PHONE',
        ]))->all());

        $data = $this->api('GET')->json();
        $this->assertCount(60, $data['jobs']);
        $this->assertSame(65, $data['status']['counts']['skipped']);
        $this->assertSame(['externalBookings' => 1, 'manualBookings' => 1], array_intersect_key($data['counts'], ['externalBookings' => 1, 'manualBookings' => 1]));
        $ext = $data['externalBookings'][0];
        $this->assertSame(['AT-2026-EXT001', 'Booking.com', 'mock', 'BDC-9', 'Achtung Überbuchung', 'DONE'], [$ext['bookingNumber'], $ext['sourceLabel'], $ext['externalChannel'], $ext['externalRef'], $ext['note'], $ext['syncState']]);
        $this->assertSame(['id', 'bookingNumber', 'source', 'sourceLabel', 'status', 'checkIn', 'checkOut', 'note', 'syncState'], array_keys($data['manualBookings'][0]));
        $this->assertSame('Telefon', $data['manualBookings'][0]['sourceLabel']);
    }
}
