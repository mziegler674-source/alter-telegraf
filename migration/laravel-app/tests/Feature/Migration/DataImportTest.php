<?php

namespace Tests\Feature\Migration;

use App\Models\Booking;
use App\Models\User;
use App\Services\Migration\DataImport;
use App\Services\Migration\ImportMismatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Hotel\HotelTestHelpers;
use Tests\Support\ExportFromMysql;
use Tests\TestCase;

/**
 * Etappe 10 (nur vorbereitet, nur Testdatenbank): Rundlauf
 * Testbestand -> Export im Format der Quelle -> leere Datenbank -> Import ->
 * zeilen- und feldgenauer Abgleich. Dazu die Schutzregeln des Importers.
 */
class DataImportTest extends TestCase
{
    use HotelTestHelpers;
    use RefreshDatabase;

    private DataImport $import;

    protected function setUp(): void
    {
        parent::setUp();
        $this->import = app(DataImport::class);
        $this->seedHotel();
        RateLimiter::clear('buchung-aufrufer:'.sha1('127.0.0.1'));

        // Bestand mit allen Datenarten: Buchung (JSON-Schnappschuss, Dezimal),
        // Mailprotokoll, Gast, Admin-Konto (bcrypt), Bild (Binaerdaten).
        [$in, $out] = self::sameYearRange(10, 3);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest('rund@test.invalid')]))->assertCreated();
        $admin = User::factory()->create();
        $png = UploadedFile::fake()->createWithContent('z.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $this->actingAs($admin)->post('/api/admin/hotel/zimmerbilder', ['roomTypeId' => $this->type('DZ')->id, 'file' => $png], ['Accept' => 'application/json'])->assertCreated();

        // Zeitpunkte mit Mikrosekunden wie in PostgreSQL - sie muessen die
        // Uebernahme ueberstehen.
        DB::table('bookings')->update(['created_at' => '2026-11-01 08:00:00.123456', 'updated_at' => '2026-11-02 09:30:15.000789']);
        DB::table('email_logs')->update(['created_at' => '2026-11-01 08:00:01.654321']);
    }

    #[Test]
    public function rundlauf_uebernimmt_jede_zeile_und_jedes_feld(): void
    {
        $export = ExportFromMysql::build();
        $booking = Booking::query()->sole();
        $imageBytes = DB::table('room_type_images')->value('data');
        $this->assertGreaterThan(0, $export['checks']['counts']['hotel.bookingRoomNight']);
        $this->assertNotNull($booking->getRawOriginal('cancellation_policy_snapshot'));

        ExportFromMysql::wipe();

        // Trockenlauf: prueft alles, schreibt nichts
        $dry = $this->import->run($export, false);
        $this->assertTrue($dry['ok'], implode("\n", $dry['problems']));
        $this->assertFalse($dry['executed']);
        $this->assertSame(0, DB::table('bookings')->count());

        $result = $this->import->run($export, true);
        $this->assertTrue($result['ok'] && $result['executed'], implode("\n", $result['problems']));
        foreach ($result['sums'] as $key => $sum) {
            $this->assertSame($sum['source'], $sum['target'], $key);
        }

        $this->assertSame([], $this->import->compare($export));
        $this->assertSame($booking->booking_number, Booking::query()->whereKey($booking->id)->value('booking_number'), 'IDs bleiben erhalten');
        $this->assertSame($imageBytes, DB::table('room_type_images')->value('data'), 'Binaerdaten byte-gleich');
        $this->assertSame((string) $booking->getRawOriginal('created_at'), (string) Booking::query()->whereKey($booking->id)->first()->getRawOriginal('created_at'), 'Mikrosekunden bleiben erhalten');

        // Nach der Uebernahme laeuft die Anwendung weiter: neue IDs schliessen an.
        [$in, $out] = self::sameYearRange(30, 2);
        $this->postJson('/api/hotel/buchung', $this->bookingPayload('DZ', $in, $out, ['adults' => 2, 'guest' => self::guest('neu@test.invalid')]))->assertCreated();
        $this->assertGreaterThan($booking->id, Booking::query()->max('id'));
    }

    #[Test]
    public function ueberschreibt_nie_und_rollt_bei_abweichung_zurueck(): void
    {
        $export = ExportFromMysql::build();

        // Nicht leere Zieldatenbank: nichts wird geschrieben
        $refused = $this->import->run($export, true);
        $this->assertFalse($refused['ok']);
        $this->assertFalse($refused['executed']);
        $this->assertStringContainsString('ist nicht leer', implode("\n", $refused['problems']));
        $this->assertSame(1, DB::table('bookings')->count());

        // Falsche Pruefsumme in der Datei: alles zurueckgerollt
        ExportFromMysql::wipe();
        $tampered = $export;
        $tampered['checks']['sums']['hotel.booking.totalAmount'] = '0.01';
        try {
            $this->import->run($tampered, true);
            $this->fail('Abweichung nicht erkannt');
        } catch (ImportMismatch $e) {
            $this->assertStringContainsString('Summe hotel.booking.totalAmount', implode("\n", $e->problems));
        }
        foreach (DataImport::TABLES as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} nach Rollback leer");
        }
    }

    #[Test]
    public function erkennt_fehlerhafte_dateien_vor_dem_schreiben(): void
    {
        $base = ExportFromMysql::build();
        ExportFromMysql::wipe();
        $this->assertSame(['Unbekanntes Format (erwartet alter-telegraf-export@1).'], $this->import->run(['format' => 'anderes'], true)['problems']);

        $broken = $base;
        $broken['tables']['hotel.unbekannt'] = [];
        $broken['tables']['hotel.guest'][] = ['id' => 999, 'firstName' => 'X', 'lastName' => 'Y', 'gibtEsNicht' => 1];
        $broken['checks']['counts']['public.user'] = 7;
        $broken['tables']['hotel.guest'][0]['email'] = str_repeat('a', 300).'@test.invalid';
        unset($broken['tables']['public.menuCard']);

        $problems = implode("\n", $this->import->run($broken, true)['problems']);
        $this->assertStringContainsString('Unbekannte Tabelle der Quelle: hotel.unbekannt', $problems);
        $this->assertStringContainsString('hotel.guest.gibtEsNicht: keine passende Spalte guests.gibt_es_nicht', $problems);
        $this->assertStringContainsString('Tabelle fehlt im Export: public.menuCard', $problems);
        $this->assertStringContainsString('public.user: Datei enthaelt 1 Zeilen, der Export meldet 7', $problems);
        $this->assertMatchesRegularExpression('/hotel\.guest#\d+\.email: 313 Zeichen, guests\.email erlaubt 255\./', $problems);
        $this->assertSame(0, DB::table('guests')->count());
    }

    #[Test]
    public function befehle_trockenlauf_ausfuehren_und_abgleich(): void
    {
        $file = storage_path('framework/testing/export-test.json');
        @mkdir(dirname($file), 0777, true);
        file_put_contents($file, json_encode(ExportFromMysql::build()));
        try {
            ExportFromMysql::wipe();
            $this->artisan('datenuebernahme:import', ['datei' => $file])->expectsOutputToContain('Trockenlauf ohne Probleme')->assertSuccessful();
            $this->assertSame(0, DB::table('bookings')->count());
            $this->artisan('datenuebernahme:abgleich', ['datei' => $file])->assertFailed();

            $this->artisan('datenuebernahme:import', ['datei' => $file, '--ausfuehren' => true])->expectsOutputToContain('Uebernommen und abgeglichen')->assertSuccessful();
            $this->artisan('datenuebernahme:abgleich', ['datei' => $file])->expectsOutputToContain('Alle Zeilen und Felder stimmen')->assertSuccessful();
            $this->artisan('datenuebernahme:import', ['datei' => $file, '--ausfuehren' => true])->assertFailed();
            $this->artisan('datenuebernahme:import', ['datei' => $file.'.fehlt'])->assertFailed();
        } finally {
            @unlink($file);
        }
    }
}
