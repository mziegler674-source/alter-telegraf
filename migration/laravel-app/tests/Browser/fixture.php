<?php

/**
 * Zustaende fuer den Browsertest - NUR in der Testdatenbank.
 *
 *   php tests/Browser/fixture.php reset               migrate:fresh + ParitySeeder
 *   php tests/Browser/fixture.php guarantee on|off    Kartengarantie fuer alle Raten
 *   php tests/Browser/fixture.php dz-price <betrag>   Grundpreis Doppelzimmer (2 Personen)
 *   php tests/Browser/fixture.php bookings            Buchungen als JSON
 *
 * Bricht ab, wenn die Verbindung nicht alter_telegraf_test_mysql ist
 * (zusaetzlich zum DatabaseGuard der Anwendung).
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::selectOne('select database() as d')->d !== 'alter_telegraf_test_mysql') {
    fwrite(STDERR, "ABBRUCH: nicht die Testdatenbank.\n");
    exit(1);
}

[$cmd, $arg] = [$argv[1] ?? '', $argv[2] ?? null];

switch ($cmd) {
    case 'reset':
        Artisan::call('migrate:fresh', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => \Database\Seeders\ParitySeeder::class, '--force' => true]);
        Artisan::call('cache:clear');
        break;
    case 'guarantee':
        DB::table('rate_plans')->update(['card_guarantee_required' => $arg === 'on']);
        break;
    case 'dz-price':
        $dz = DB::table('room_types')->where('code', 'DZ')->value('id');
        DB::table('rate_prices')->where('room_type_id', $dz)->whereNull('date')->where('occupancy', 2)->update(['amount' => $arg]);
        break;
    case 'admin':
        // Kuenstliches Verwaltungskonto (nur Testdatenbank) und Restaurantdaten
        // relativ zu heute (Europe/Vienna). Passwort nur fuer den Browsertest.
        $restaurant = DB::table('restaurants')->where('slug', 'alter-telegraf')->value('id');
        DB::table('users')->updateOrInsert(['email' => 'browsertest-admin@test.invalid'], [
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Browsertest-Passwort-2026'),
            'role' => $arg ?: 'admin',
            'restaurant_id' => $restaurant,
            'created_at' => now(),
        ]);
        $today = \App\Domain\Support\CalendarDate::today('Europe/Vienna');
        $day = fn (int $n) => \App\Domain\Support\CalendarDate::addDays($today, $n).' 00:00:00';
        $rows = [
            ['Anna', 'Huber', 0, '19:00', 2, 'NEW', 'Fensterplatz bitte'],
            ['Bernd', 'Ölz', 0, '12:00', 1, 'CONFIRMED', null],
            ['Clara', 'Maier', 1, '18:30', 6, 'NEW', "Geburtstag\nmit Torte"],
            ['David', 'Gruber', 3, '11:30', 4, 'REJECTED', null],
            ['Eva', 'Wolf', 20, '20:00', 3, 'COMPLETED', null],
            ['Franz', 'Berger', -2, '13:00', 2, 'NEW', null],
        ];
        foreach ($rows as [$first, $last, $offset, $time, $guests, $status, $message]) {
            DB::table('reservations')->insert([
                'restaurant_id' => $restaurant, 'first_name' => $first, 'last_name' => $last,
                'email' => strtolower($first).'@test.invalid', 'phone' => '+43 660 000'.$guests,
                'reservation_date' => $day($offset), 'reservation_time' => $time, 'guests' => $guests,
                'message' => $message, 'status' => $status, 'created_at' => now(),
            ]);
        }
        DB::table('menu_templates')->insert([
            ['dish' => 'Backhendl', 'description' => 'mit Erdäpfelsalat', 'price' => '14.90', 'restaurant_id' => $restaurant, 'created_at' => now()],
            ['dish' => 'Gulasch', 'description' => null, 'price' => '12.5', 'restaurant_id' => $restaurant, 'created_at' => now()],
        ]);
        break;
    case 'demo-bookings':
        // Kuenstliche Buchungen fuer die Verwaltungsseiten (nur Testdatenbank,
        // E-Mail-Adressen auf .invalid). Wie die Anwendung sie anlegt.
        $today = \App\Domain\Support\CalendarDate::today('Europe/Vienna');
        $d = fn (int $n) => \App\Domain\Support\CalendarDate::addDays($today, $n);
        $guest = fn (string $first, string $email) => ['firstName' => $first, 'lastName' => 'Testgast', 'email' => $email, 'phone' => '+43 660 1234567',
            'street' => 'Teststraße 1', 'postalCode' => '8010', 'city' => 'Graz', 'countryCode' => 'AT', 'message' => null];
        $dz = DB::table('room_types')->where('code', 'DZ')->value('id');
        $ez = DB::table('room_types')->where('code', 'EZ')->value('id');
        $web = app(\App\Services\Hotel\BookingService::class);
        $web->create(['stay' => \App\Domain\Hotel\Stay::parseQuery(['checkIn' => $d(12), 'checkOut' => $d(15), 'adults' => 2, 'breakfast' => true]),
            'roomTypeId' => $dz, 'bedType' => 'DOPPELBETT', 'guest' => $guest('Wera', 'web@test.invalid'), 'acceptedTerms' => true, 'acceptedPrivacy' => true]);
        $op = app(\App\Services\Hotel\OperatorBookingService::class);
        $op->create(\App\Services\Hotel\OperatorBookingService::parse(['source' => 'PHONE', 'checkIn' => $d(20), 'checkOut' => $d(22), 'adults' => 1, 'roomTypeId' => $ez,
            'guest' => ['firstName' => 'Tom', 'lastName' => 'Telefon', 'email' => 'tel@test.invalid']]));
        $op->create(\App\Services\Hotel\OperatorBookingService::parse(['source' => 'BOOKING_COM', 'externalRef' => 'BDC-4711', 'checkIn' => $d(30), 'checkOut' => $d(33),
            'adults' => 2, 'roomTypeId' => $dz, 'totalAmount' => '399,90', 'note' => 'Spät-Anreise', 'guest' => ['firstName' => 'Paula', 'lastName' => 'Portal']]));
        // Kartengarantie: kuenstliche Referenzen (kein echter Anbieter).
        $web->create(['stay' => \App\Domain\Hotel\Stay::parseQuery(['checkIn' => $d(3), 'checkOut' => $d(5), 'adults' => 1]),
            'roomTypeId' => $ez, 'bedType' => 'EINZELBETT', 'guest' => $guest('Karla', 'karte@test.invalid'), 'acceptedTerms' => true, 'acceptedPrivacy' => true]);
        DB::table('bookings')->orderByDesc('id')->limit(1)->update(['payment_method' => 'CARD_GUARANTEE', 'payment_status' => 'VERIFIED', 'payment_provider' => 'stripe',
            'payment_customer_ref' => 'cus_test_kuenstlich', 'payment_method_ref' => 'pm_test_kuenstlich', 'card_brand' => 'visa', 'card_last4' => '4242',
            'payment_authorized_at' => now()]);
        // Feste Nummern und Zeitpunkte: beide Seiten des Vergleichs sehen dieselben Werte.
        foreach (DB::table('bookings')->orderBy('id')->pluck('id') as $i => $id) {
            DB::table('bookings')->where('id', $id)->update(['booking_number' => sprintf('AT-2026-%06d', 100 + $i), 'created_at' => '2026-11-01 08:00:00']);
        }
        DB::table('email_logs')->update(['created_at' => '2026-11-01 08:00:00']);
        break;
    case 'demo-assign':
        // Nach demo-bookings: Buchungen AT-2026-000100 (DZ) und -000103 (EZ)
        // bekommen das erste passende aktive Zimmer (wie eine Zuweisung im
        // Buchungsdetail). Die anderen bleiben ohne Zimmer.
        foreach (['AT-2026-000100', 'AT-2026-000103'] as $number) {
            $position = DB::table('booking_rooms')->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
                ->where('bookings.booking_number', $number)->first(['booking_rooms.id', 'booking_rooms.room_type_id', 'booking_rooms.bed_type']);
            $room = DB::table('rooms')->where('room_type_id', $position->room_type_id)->where('active', true)
                ->when($position->bed_type, fn ($q) => $q->where('bed_type', $position->bed_type))->orderBy('number')->value('id');
            DB::table('booking_rooms')->where('id', $position->id)->update(['room_id' => $room]);
        }
        break;
    case 'demo-channel':
        // Nach demo-bookings: kuenstliche Auftraege eines Kanals "mock" in
        // allen Anzeigezustaenden und eine nicht bestaetigte Zuordnung. Es wird
        // nichts uebertragen (der Kanal ist im Browsertest nicht eingerichtet).
        $booking = DB::table('bookings')->where('booking_number', 'AT-2026-000102')->value('id');
        $dz = DB::table('room_types')->where('code', 'DZ')->value('id');
        $base = ['provider' => 'mock', 'direction' => 'OUTBOUND', 'operation' => 'AVAILABILITY_PUSH', 'room_type_id' => $dz, 'date_from' => '2026-12-01', 'date_to' => '2026-12-04', 'created_at' => '2026-11-01 08:00:00'];
        foreach ([
            $base + ['status' => 'DONE', 'attempts' => 1, 'external_ref' => 'push-ok-1', 'completed_at' => '2026-11-01 08:05:00'],
            $base + ['status' => 'FAILED', 'attempts' => 5, 'booking_id' => $booking, 'last_error' => 'Kanal antwortet nicht (künstlicher Testfehler).'],
            $base + ['status' => 'PENDING', 'attempts' => 1, 'next_attempt_at' => '2026-11-01 09:00:00'],
            ['provider' => 'mock', 'direction' => 'INBOUND', 'operation' => 'BOOKING_IMPORT', 'status' => 'ATTENTION', 'external_ref' => 'BDC-4711', 'attempts' => 1, 'created_at' => '2026-11-01 08:00:00', 'last_error' => 'Zuordnung prüfen.'],
            ['provider' => 'mock', 'direction' => 'OUTBOUND', 'operation' => 'AVAILABILITY_PUSH', 'status' => 'DONE', 'attempts' => 1, 'created_at' => '2025-01-01 08:00:00', 'completed_at' => '2025-01-01 08:01:00'],
        ] as $job) {
            DB::table('sync_jobs')->insert($job);
        }
        DB::table('channel_mappings')->insert(['hotel_id' => DB::table('hotels')->value('id'), 'provider' => 'mock', 'room_type_id' => $dz, 'external_property_id' => 'PROP-1',
            'external_room_type_id' => 'EXT-DZ', 'sync_status' => 'UNVERIFIED', 'note' => 'Aus dem Extranet abgeschrieben', 'created_at' => '2026-11-01 08:00:00']);
        break;
    case 'room-status':
        // Zwei Zimmer mit anderem Status, eines deaktiviert (nur Testdatenbank).
        $ids = DB::table('rooms')->orderBy('number')->pluck('id');
        DB::table('rooms')->where('id', $ids[0])->update(['status' => 'DIRTY']);
        DB::table('rooms')->where('id', $ids[1])->update(['status' => 'OUT_OF_SERVICE']);
        DB::table('rooms')->where('id', $ids[2])->update(['active' => false]);
        break;
    case 'overview-db':
        // Zeilen fuer das Vorrendern der Server-Seite /admin/hotel von A
        // (Feldnamen wie im Prisma-Contract). Nur lesend.
        $rows = fn (string $table, array $map) => DB::table($table)->orderBy('id')->get()->map(function ($r) use ($map) {
            $out = [];
            foreach ($map as $field => [$column, $cast]) {
                $out[$field] = $cast === 'int' ? (int) $r->{$column} : ($cast === 'bool' ? (bool) $r->{$column} : $r->{$column});
            }

            return $out;
        })->all();
        echo json_encode([
            'Hotel' => $rows('hotels', ['id' => ['id', 'int'], 'name' => ['name', 'str']]),
            'RoomType' => $rows('room_types', ['id' => ['id', 'int'], 'hotelId' => ['hotel_id', 'int'], 'active' => ['active', 'bool']]),
            'Room' => $rows('rooms', ['id' => ['id', 'int'], 'hotelId' => ['hotel_id', 'int'], 'status' => ['status', 'str'], 'active' => ['active', 'bool']]),
            'RatePlan' => $rows('rate_plans', ['id' => ['id', 'int'], 'hotelId' => ['hotel_id', 'int']]),
            'Booking' => $rows('bookings', ['id' => ['id', 'int'], 'hotelId' => ['hotel_id', 'int']]),
        ], JSON_UNESCAPED_UNICODE), "\n";
        break;
    case 'bookings':
        echo json_encode(DB::table('bookings')->orderBy('id')->get(['id', 'booking_number', 'status', 'check_in', 'check_out', 'total_amount', 'source']), JSON_UNESCAPED_UNICODE), "\n";
        break;
    default:
        fwrite(STDERR, "Unbekannter Befehl.\n");
        exit(1);
}
