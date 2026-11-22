<?php

namespace Tests\Feature\Hotel;

use App\Domain\Hotel\Allocation;
use App\Domain\Hotel\Stay;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Hotel;
use App\Services\Hotel\HotelData;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ECHTE Nebenlaeufigkeit: jeder Buchungsversuch laeuft in einem eigenen
 * PHP-Prozess mit eigener MySQL-Verbindung (tests/Concurrency/book-worker.php).
 * Alle Prozesse bauen zuerst ihre Verbindung auf und starten dann ueber ein
 * gemeinsames Startsignal im selben Moment.
 *
 * DatabaseTruncation statt RefreshDatabase: Die Prozesse muessen die
 * festgeschriebenen Daten sehen; eine umschliessende Testtransaktion
 * waere fuer sie unsichtbar.
 *
 * Nach jedem Test: Invariante "keine Ueberbuchung" - alle wirksamen
 * Belegungen lassen sich auf verschiedene, geeignete Zimmer verteilen.
 */
class ConcurrentBookingTest extends TestCase
{
    use DatabaseTruncation;
    use HotelTestHelpers;

    private Hotel $hotel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hotel = $this->seedHotel();
    }

    protected function tearDown(): void
    {
        if (isset($this->hotel)) {
            $this->assertNoOverbooking();
        }

        // Die Prozesse schreiben ausserhalb jeder Testtransaktion (Buchungen,
        // Versandprotokoll). Danach leeren, damit nachfolgende Tests mit
        // RefreshDatabase nicht auf diese Zeilen treffen.
        $this->truncateTablesForAllConnections();
        parent::tearDown();
    }

    private function input(string $type, string $checkIn, string $checkOut, string $email, int $adults = 1): array
    {
        $payload = $this->bookingPayload($type, $checkIn, $checkOut, ['adults' => $adults]);

        return [
            'stay' => Stay::parseQuery($payload),
            'roomTypeId' => $payload['roomTypeId'],
            'bedType' => $payload['bedType'],
            'guest' => \App\Http\Controllers\Hotel\BookingController::parseGuest(self::guest($email)),
            'acceptedTerms' => true,
            'acceptedPrivacy' => true,
        ];
    }

    /** Startet alle Versuche gleichzeitig in eigenen Prozessen. @return list<array> */
    private function parallel(array $inputs, ?callable $whileRunning = null): array
    {
        $dir = sys_get_temp_dir().'/at-concurrency-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $signal = "{$dir}/start";
        $procs = $pipes = [];

        foreach ($inputs as $i => $input) {
            file_put_contents("{$dir}/p{$i}.json", json_encode($input));
            $procs[$i] = proc_open(
                [PHP_BINARY, base_path('tests/Concurrency/book-worker.php'), "{$dir}/p{$i}.json", $signal],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }

        // Warten, bis jeder Prozess seine Datenbankverbindung aufgebaut hat.
        $deadline = microtime(true) + 60;
        foreach (array_keys($inputs) as $i) {
            while (! file_exists("{$dir}/p{$i}.json.ready")) {
                $this->assertLessThan($deadline, microtime(true), "Prozess {$i} meldet sich nicht");
                usleep(2000);
            }
        }

        touch($signal);

        if ($whileRunning) {
            $whileRunning($procs);
        }

        $results = [];
        foreach ($procs as $i => $proc) {
            $out = stream_get_contents($pipes[$i][1]);
            $err = stream_get_contents($pipes[$i][2]);
            proc_close($proc);
            $decoded = json_decode((string) $out, true);
            $this->assertIsArray($decoded, "Prozess {$i} ohne Ergebnis. STDOUT: {$out} STDERR: {$err}");
            $results[$i] = $decoded;
        }

        array_map('unlink', glob("{$dir}/*"));
        rmdir($dir);

        return $results;
    }

    private static function statuses(array $results): array
    {
        $count = array_count_values(array_map(fn ($r) => $r['status'], $results));
        ksort($count);

        return $count;
    }

    private function assertNoOverbooking(): void
    {
        $data = app(HotelData::class);
        $demands = $data->demands('2000-01-01', '2100-01-01');
        $blocks = $data->blocks('2000-01-01', '2100-01-01');
        $rooms = $data->rooms($this->hotel->id, onlyActive: false);

        $this->assertTrue(
            Allocation::canDistribute($rooms, array_values(array_filter($demands, fn ($d) => $d['roomId'] === null)), [], 500000),
            'UEBERBUCHUNG: Die wirksamen Belegungen lassen sich nicht auf verschiedene Zimmer verteilen.',
        );

        // Zusaetzlich je Kategorie und Nacht: Belegungen <= freie Zimmer.
        foreach ($demands as $d) {
            $night = $d['checkIn'];
            $sameNight = array_filter($demands, fn ($o) => $o['roomTypeId'] === $d['roomTypeId'] && strcmp($o['checkIn'], $night) <= 0 && strcmp($o['checkOut'], $night) > 0);
            $usable = array_filter($rooms, fn ($r) => $r['roomTypeId'] === $d['roomTypeId'] && Allocation::roomUsable($r)
                && ! array_filter($blocks, fn ($b) => $b['roomId'] === $r['id'] && strcmp($b['startDate'], $night) <= 0 && strcmp($b['endDate'], $night) > 0));
            $this->assertLessThanOrEqual(count($usable), count($sameNight), "Ueberbuchung Kategorie {$d['roomTypeId']} am {$night}");
        }
    }

    #[Test]
    public function zwei_gleichzeitige_buchungen_fuer_das_letzte_zimmer(): void
    {
        [$in, $out] = self::sameYearRange(14, 2);
        $this->leaveRooms('EZ', 1, $in, $out);

        $results = $this->parallel([
            $this->input('EZ', $in, $out, 'a@test.invalid'),
            $this->input('EZ', $in, $out, 'b@test.invalid'),
        ]);

        $this->assertSame([201 => 1, 409 => 1], self::statuses($results), json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, Booking::count());
    }

    #[Test]
    public function acht_gleichzeitige_buchungen_fuer_das_letzte_zimmer(): void
    {
        [$in, $out] = self::sameYearRange(15, 3);
        $this->leaveRooms('EZ', 1, $in, $out);

        $results = $this->parallel(array_map(fn ($i) => $this->input('EZ', $in, $out, "g{$i}@test.invalid"), range(1, 8)));

        $this->assertSame([201 => 1, 409 => 7], self::statuses($results), json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, Booking::count());
    }

    #[Test]
    public function mehrere_gaeste_identische_daten_genau_so_viele_wie_zimmer(): void
    {
        [$in, $out] = self::sameYearRange(16, 2);
        $this->leaveRooms('EZ', 3, $in, $out);

        $results = $this->parallel(array_map(fn ($i) => $this->input('EZ', $in, $out, "m{$i}@test.invalid"), range(1, 6)));

        $this->assertSame([201 => 3, 409 => 3], self::statuses($results), json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame(3, Booking::count());
    }

    #[Test]
    public function ueberlappende_aufenthalte_auf_dem_letzten_zimmer(): void
    {
        [$a, ] = self::sameYearRange(20, 6);
        $this->leaveRooms('EZ', 1, $a, \App\Domain\Support\CalendarDate::addDays($a, 6));

        $results = $this->parallel([
            $this->input('EZ', $a, \App\Domain\Support\CalendarDate::addDays($a, 3), 'o1@test.invalid'),
            $this->input('EZ', \App\Domain\Support\CalendarDate::addDays($a, 2), \App\Domain\Support\CalendarDate::addDays($a, 4), 'o2@test.invalid'),
        ]);

        $this->assertSame([201 => 1, 409 => 1], self::statuses($results), json_encode($results, JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function unterschiedliche_zeitraeume_auf_dem_letzten_zimmer_gehen_beide(): void
    {
        [$a, ] = self::sameYearRange(20, 6);
        $this->leaveRooms('EZ', 1, $a, \App\Domain\Support\CalendarDate::addDays($a, 6));

        // Abreisetag = Anreisetag: halboffene Zeitraeume, kein Konflikt.
        $results = $this->parallel([
            $this->input('EZ', $a, \App\Domain\Support\CalendarDate::addDays($a, 3), 'd1@test.invalid'),
            $this->input('EZ', \App\Domain\Support\CalendarDate::addDays($a, 3), \App\Domain\Support\CalendarDate::addDays($a, 5), 'd2@test.invalid'),
        ]);

        $this->assertSame([201 => 2], self::statuses($results), json_encode($results, JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function unterschiedliche_zimmer_gleichzeitig_gehen_beide(): void
    {
        [$in, $out] = self::sameYearRange(25, 2);
        $this->leaveRooms('EZ', 1, $in, $out);
        $this->leaveRooms('DZ', 1, $in, $out);

        $results = $this->parallel([
            $this->input('EZ', $in, $out, 'u1@test.invalid'),
            $this->input('DZ', $in, $out, 'u2@test.invalid', adults: 2),
        ]);

        $this->assertSame([201 => 2], self::statuses($results), json_encode($results, JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function gleiche_anfrage_gleichzeitig_zweimal_ergibt_eine_buchung(): void
    {
        [$in, $out] = self::sameYearRange(30, 2);
        $this->leaveRooms('EZ', 2, $in, $out);

        $same = $this->input('EZ', $in, $out, 'doppelklick@test.invalid');
        $results = $this->parallel([$same, $same]);

        $this->assertSame([201 => 2], self::statuses($results));
        $this->assertSame(1, Booking::count(), 'Nur eine Buchung trotz zweimaligem Absenden');
        $this->assertSame([false, true], collect($results)->pluck('duplicate')->sort()->values()->all());
        $this->assertSame($results[0]['bookingNumber'], $results[1]['bookingNumber']);
    }

    /**
     * Deterministische Verschraenkung: Eine fremde Transaktion haelt die
     * Sperre und legt die konkurrierende Buchung an. Der Prozess muss
     * WARTEN und danach - mit frischem Stand - ablehnen.
     */
    #[Test]
    public function wartet_auf_die_sperre_und_prueft_danach_neu(): void
    {
        [$in, $out] = self::sameYearRange(35, 2);
        $this->leaveRooms('EZ', 1, $in, $out);

        $holder = $this->lockHolder();
        $holder->beginTransaction();
        $holder->select('SELECT id FROM hotels WHERE id = ? FOR UPDATE', [$this->hotel->id]);
        $this->insertCompetingBooking($holder, 'EZ', $in, $out);

        $results = $this->parallel([$this->input('EZ', $in, $out, 'wartet@test.invalid')], function (array $procs) use ($holder) {
            usleep(1_500_000);
            $this->assertTrue(proc_get_status($procs[0])['running'], 'Der Prozess muss auf die Sperre warten');
            $holder->commit();
        });

        $this->assertSame(409, $results[0]['status'], json_encode($results[0], JSON_UNESCAPED_UNICODE));
        $this->assertGreaterThanOrEqual(1.4, $results[0]['seconds'], 'Der Prozess hat nicht gewartet');
        $this->assertSame(1, Booking::count());
    }

    /** Fehlgeschlagene (zurueckgerollte) Transaktion gibt Sperre UND Zimmer frei. */
    #[Test]
    public function rollback_einer_fremden_transaktion_gibt_das_zimmer_frei(): void
    {
        [$in, $out] = self::sameYearRange(40, 2);
        $this->leaveRooms('EZ', 1, $in, $out);

        $holder = $this->lockHolder();
        $holder->beginTransaction();
        $holder->select('SELECT id FROM hotels WHERE id = ? FOR UPDATE', [$this->hotel->id]);
        $this->insertCompetingBooking($holder, 'EZ', $in, $out);

        $results = $this->parallel([$this->input('EZ', $in, $out, 'danach@test.invalid')], function (array $procs) use ($holder) {
            usleep(1_000_000);
            $this->assertTrue(proc_get_status($procs[0])['running']);
            $holder->rollBack();
        });

        $this->assertSame(201, $results[0]['status'], json_encode($results[0], JSON_UNESCAPED_UNICODE));
        $this->assertSame(1, Booking::count());
        $this->assertSame('danach@test.invalid', Booking::query()->sole()->guest->email);
    }

    /** Zweite, unabhaengige Verbindung zur Testdatenbank. */
    private function lockHolder(): \Illuminate\Database\Connection
    {
        config(['database.connections.lockholder' => config('database.connections.mysql')]);
        DB::purge('lockholder');

        return DB::connection('lockholder');
    }

    private function insertCompetingBooking(\Illuminate\Database\Connection $c, string $type, string $in, string $out): void
    {
        $guestId = $c->table('guests')->insertGetId(['first_name' => 'Konkurrenz', 'last_name' => 'Test', 'email' => 'konkurrenz@test.invalid']);
        $bookingId = $c->table('bookings')->insertGetId([
            'hotel_id' => $this->hotel->id, 'booking_number' => 'AT-TEST-'.random_int(100000, 999999), 'guest_id' => $guestId,
            'status' => 'CONFIRMED', 'source' => 'PHONE', 'check_in' => $in, 'check_out' => $out,
            'rooms_total' => '92.00', 'extras_total' => '0.00', 'discount_total' => '0.00', 'total_amount' => '92.00',
        ]);
        $c->table('booking_rooms')->insert([
            'booking_id' => $bookingId, 'room_type_id' => $this->type($type)->id, 'check_in' => $in, 'check_out' => $out,
            'adults' => 1, 'pricing_mode_snapshot' => 'PER_ROOM', 'meal_plan_snapshot' => 'ROOM_ONLY', 'total_amount' => '92.00',
        ]);
    }
}
