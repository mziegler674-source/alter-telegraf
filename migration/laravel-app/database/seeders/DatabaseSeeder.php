<?php

namespace Database\Seeders;

use App\Models\Restaurant;
use Illuminate\Database\Seeder;

/**
 * Grunddaten fuer die lokale Testdatenbank.
 *
 * - Legt KEIN Konto an und enthaelt KEIN Passwort. Verwaltungskonten
 *   entstehen ausschliesslich ueber "php artisan admin:create".
 * - Idempotent: mehrfaches Ausfuehren aendert vorhandene Datensaetze nicht.
 * - Hotel-Stammdaten (Zimmer, Raten, Preise) aus scripts/seed-hotel.mjs
 *   der Quelle: HotelSeeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Restaurant::query()->firstOrCreate(
            ['slug' => 'alter-telegraf'],
            ['name' => 'Alter Telegraf'],
        );

        $this->call(HotelSeeder::class);
    }
}
