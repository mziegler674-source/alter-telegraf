<?php

namespace Tests\Feature\Database;

use App\Http\Admin\ApiRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Jedes Feld aus A's Contract (contract_fields.php) hat eine MySQL-Spalte,
 * und ApiRow gibt eine volle Zeile mit genau diesen Feldern aus - nie
 * Hilfsspalten (rate_prices.date_key), nie Binaerdaten, nie Passwort-Hashes.
 */
class ApiRowContractTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function jedes_contract_feld_hat_eine_spalte(): void
    {
        $fields = require base_path('app/Http/Admin/contract_fields.php');
        $this->assertCount(34, $fields);

        foreach ($fields as $table => $columns) {
            $existing = array_column(Schema::getColumns($table), 'name');
            foreach (array_keys($columns) as $field) {
                $this->assertContains(Str::snake($field), $existing, "{$table}.{$field}");
            }
        }
    }

    #[Test]
    public function ausgabe_nur_mit_feldern_der_quelle_und_codec_typen(): void
    {
        $row = ApiRow::fromArray('rate_prices', ['id' => '5', 'rate_plan_id' => 1, 'room_type_id' => 2, 'date' => '2026-12-24', 'occupancy' => 2, 'amount' => '99.50', 'date_key' => '2026-12-24']);
        $this->assertSame(['id' => 5, 'amount' => '99.50', 'date' => '2026-12-24', 'occupancy' => 2, 'ratePlanId' => 1, 'roomTypeId' => 2], $row);

        $user = ApiRow::fromArray('users', ['id' => 1, 'email' => 'a@test.invalid', 'password_hash' => '$2y$x', 'role' => 'admin', 'restaurant_id' => 1, 'created_at' => '2026-11-21 09:30:00.120000']);
        $this->assertArrayNotHasKey('passwordHash', $user);
        $this->assertSame('2026-11-21T09:30:00.12Z', $user['createdAt']);

        $card = ApiRow::fromArray('menu_cards', ['id' => 1, 'data' => '%PDF-', 'uploaded_at' => '2026-11-21 09:30:00.000000']);
        $this->assertSame(['id' => 1, 'uploadedAt' => '2026-11-21T09:30:00Z'], $card);

        $hotel = ApiRow::fromArray('hotels', ['id' => 1, 'check_in_from' => '16:00:00', 'latitude' => '47.070000']);
        $this->assertSame(['id' => 1, 'checkInFrom' => '16:00:00', 'latitude' => '47.070000'], $hotel);
    }
}
