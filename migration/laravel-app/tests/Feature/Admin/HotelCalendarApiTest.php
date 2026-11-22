<?php

namespace Tests\Feature\Admin;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\TestCase;

/**
 * /api/admin/hotel/kalender wie app/api/admin/hotel/kalender/route.ts:
 * Belegungskalender aus denselben Quellen wie die Buchungsstrecke und
 * Zimmersperren, die tatsaechlich wie eine Belegung wirken.
 */
class HotelCalendarApiTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private const URL = '/api/admin/hotel/kalender';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedHotel();
        $this->admin = User::factory()->create();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));
    }

    private function api(string $method, array $body = [], string $query = '')
    {
        return $this->actingAs($this->admin)->json($method, self::URL.$query, $body);
    }

    private function book(int $offset, int $nights = 2): Booking
    {
        [$in, $out] = self::sameYearRange($offset, $nights);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest('kal@test.invalid')]))->assertCreated();

        return Booking::query()->orderByDesc('id')->first();
    }

    private function room(string $type = 'DZ'): Room
    {
        return Room::query()->where('room_type_id', $this->type($type)->id)->where('active', true)->orderBy('number')->first();
    }

    #[Test]
    public function nur_rolle_admin(): void
    {
        $this->getJson(self::URL)->assertStatus(401);
        $this->actingAs(User::factory()->employee()->create())->getJson(self::URL)->assertStatus(403);
        $this->actingAs(User::factory()->employee()->create())->deleteJson(self::URL, ['id' => 1])->assertStatus(403);
    }

    #[Test]
    public function zeitraum_mit_vorgaben_und_grenzen(): void
    {
        $today = self::day(0);
        $data = $this->api('GET')->assertOk()->json();
        $this->assertSame(['from' => $today, 'to' => self::day(14), 'days' => 14], array_diff_key($data['range'], ['dates' => 1]));
        $this->assertCount(14, $data['range']['dates']);
        $this->assertSame($today, $data['today']);

        $this->assertSame(62, $this->api('GET', [], '?days=500')->json('range.days'));
        $this->assertSame(14, $this->api('GET', [], '?days=0')->json('range.days'));
        $this->assertSame(14, $this->api('GET', [], '?days=2.5')->json('range.days'));
        $this->assertSame($today, $this->api('GET', [], '?from=morgen')->json('range.from'));
        $this->assertSame(['2027-02-27', '2027-02-28', '2027-03-01'], $this->api('GET', [], '?from=2027-02-27&days=3')->json('range.dates'));
    }

    #[Test]
    public function zimmer_typen_und_gruende_wie_in_a(): void
    {
        $data = $this->api('GET')->json();
        $numbers = array_column($data['rooms'], 'number');
        $sorted = $numbers;
        usort($sorted, fn ($a, $b) => strnatcmp($a, $b));
        $this->assertSame($sorted, $numbers, 'Zimmer numerisch sortiert');
        $this->assertSame(['id', 'number', 'floor', 'roomTypeId', 'roomTypeName', 'bedType', 'bedTypeLabel', 'maxOccupancy', 'status', 'active', 'notes'], array_keys($data['rooms'][0]));
        $this->assertSame(['id', 'code', 'name', 'maxOccupancy', 'active'], array_keys($data['roomTypes'][0]));
        $this->assertSame(['MAINTENANCE', 'RENOVATION', 'CLEANING', 'OWNER', 'OTHER'], array_column($data['blockReasons'], 'code'));
        $this->assertCount(count($data['roomTypes']), $data['categoryDays']);
    }

    #[Test]
    public function belegungen_mit_und_ohne_zimmer(): void
    {
        $a = $this->book(3);
        $b = $this->book(6);
        $room = $this->room();
        DB::table('booking_rooms')->where('booking_id', $a->id)->update(['room_id' => $room->id]);

        $rows = collect($this->api('GET')->json('bookings'))->keyBy('bookingNumber');
        $this->assertSame($room->id, $rows[$a->booking_number]['roomId']);
        $this->assertNull($rows[$b->booking_number]['roomId']);
        $this->assertSame(['Erika Musterfrau', 2, 2, 0, 'CONFIRMED', 'PAY_AT_HOTEL'], [
            $rows[$a->booking_number]['guestName'], $rows[$a->booking_number]['persons'], $rows[$a->booking_number]['adults'],
            $rows[$a->booking_number]['children'], $rows[$a->booking_number]['status'], $rows[$a->booking_number]['paymentMethod'],
        ]);
        $this->assertSame((string) $a->total_amount, $rows[$a->booking_number]['totalAmount']);
        $this->assertStringNotContainsString('payment_method_ref', $this->api('GET')->getContent());

        // Kategorie: an Tag 3 zwei belegt (eine davon ohne Zimmer erst ab Tag 6)
        $dz = collect($this->api('GET')->json('categoryDays'))->firstWhere('roomTypeId', $this->type('DZ')->id);
        $day3 = collect($dz['days'])->firstWhere('date', self::day(3));
        $this->assertSame([1, 0, 1], [$day3['assigned'], $day3['unassigned'], $day3['arrivals']]);

        // Stornierte Buchungen erscheinen nicht
        Booking::query()->whereKey($b->id)->toBase()->update(['status' => 'CANCELLED']);
        $this->assertCount(1, $this->api('GET')->json('bookings'));
    }

    #[Test]
    public function sperre_pruefungen(): void
    {
        $room = $this->room();
        $ok = ['roomId' => $room->id, 'startDate' => self::day(40), 'endDate' => self::day(42), 'reason' => 'MAINTENANCE'];

        $this->api('POST', [...$ok, 'roomId' => 999999])->assertStatus(404)->assertExactJson(['error' => 'Zimmer nicht gefunden.']);
        $this->api('POST', [...$ok, 'roomId' => 'x'])->assertStatus(400)->assertExactJson(['error' => 'Ungültige ID.']);
        $this->api('POST', [...$ok, 'startDate' => ''])->assertStatus(400)->assertExactJson(['error' => 'Bitte Beginn und Ende der Sperre angeben.']);
        $this->api('POST', [...$ok, 'endDate' => self::day(40)])->assertStatus(400)->assertExactJson(['error' => 'Das Ende der Sperre muss nach dem Beginn liegen.']);
        $this->api('POST', [...$ok, 'endDate' => self::day(40 + 366)])->assertStatus(400)->assertExactJson(['error' => 'Eine Sperre darf höchstens 365 Tage umfassen.']);
        $this->api('POST', [...$ok, 'reason' => 'URLAUB'])->assertStatus(400)->assertExactJson(['error' => 'Grund ist ungültig.']);
        $this->api('POST', [...$ok, 'note' => str_repeat('x', 301)])->assertStatus(400)->assertExactJson(['error' => 'Notiz darf höchstens 300 Zeichen haben.']);
        $this->assertSame(0, DB::table('room_blocks')->count());

        $this->api('POST', [...$ok, 'endDate' => self::day(40 + 365)])->assertCreated();
    }

    #[Test]
    public function sperre_kollidiert_mit_buchung_und_sperre(): void
    {
        $a = $this->book(10, 3);
        $room = $this->room();
        DB::table('booking_rooms')->where('booking_id', $a->id)->update(['room_id' => $room->id]);

        $this->api('POST', ['roomId' => $room->id, 'startDate' => self::day(12), 'endDate' => self::day(14), 'reason' => 'OTHER'])->assertStatus(409)
            ->assertExactJson(['error' => "Zimmer {$room->number} ist in diesem Zeitraum durch Buchung {$a->booking_number} belegt."]);
        // Abreisetag zaehlt nicht als Nacht
        $id = $this->api('POST', ['roomId' => $room->id, 'startDate' => self::day(13), 'endDate' => self::day(15), 'reason' => 'OTHER', 'note' => 'Maler'])->assertCreated()->json('id');
        $this->api('POST', ['roomId' => $room->id, 'startDate' => self::day(14), 'endDate' => self::day(16), 'reason' => 'OTHER'])->assertStatus(409)
            ->assertExactJson(['error' => "Für Zimmer {$room->number} besteht in diesem Zeitraum schon eine Sperre."]);

        $block = collect($this->api('GET', [], '?days=31')->json('blocks'))->firstWhere('id', $id);
        $this->assertSame(['id' => $id, 'roomId' => $room->id, 'startDate' => self::day(13), 'endDate' => self::day(15), 'reason' => 'OTHER', 'note' => 'Maler'], $block);
    }

    #[Test]
    public function sperre_wirkt_auf_die_verfuegbarkeit(): void
    {
        [$in, $out] = self::sameYearRange(50, 2);
        $count = fn () => collect($this->postJson('/api/hotel/verfuegbarkeit', ['checkIn' => $in, 'checkOut' => $out, 'adults' => 1])->assertOk()->json('offers'))
            ->firstWhere('code', 'EZ');
        $this->assertNotNull($count());

        foreach (Room::query()->where('room_type_id', $this->type('EZ')->id)->pluck('id') as $roomId) {
            $this->api('POST', ['roomId' => $roomId, 'startDate' => $in, 'endDate' => $out, 'reason' => 'RENOVATION'])->assertCreated();
        }
        $this->assertNull($count(), 'Alle Einzelzimmer gesperrt: Kategorie wird nicht mehr angeboten');
    }

    #[Test]
    public function sperre_aendern_und_aufheben(): void
    {
        $room = $this->room();
        $id = $this->api('POST', ['roomId' => $room->id, 'startDate' => self::day(5), 'endDate' => self::day(6), 'reason' => 'MAINTENANCE'])->json('id');

        $this->api('PATCH', ['id' => $id, 'reason' => 'CLEANING', 'note' => 'Teppich'])->assertOk()->assertExactJson(['success' => true]);
        $row = DB::table('room_blocks')->where('id', $id)->first();
        $this->assertSame(['CLEANING', 'Teppich', self::day(5)], [$row->reason, $row->note, $row->start_date]);
        $this->assertNotNull($row->updated_at);
        $this->api('PATCH', ['id' => $id, 'reason' => 'NIX'])->assertStatus(400);
        $this->api('PATCH', ['id' => 999999, 'reason' => 'OTHER'])->assertStatus(404)->assertExactJson(['error' => 'Sperre nicht gefunden.']);

        $this->api('DELETE', ['id' => 999999])->assertStatus(404)->assertExactJson(['error' => 'Sperre nicht gefunden.']);
        $this->api('DELETE', ['id' => $id])->assertOk()->assertExactJson(['success' => true]);
        $this->assertSame(0, DB::table('room_blocks')->count());
    }
}
