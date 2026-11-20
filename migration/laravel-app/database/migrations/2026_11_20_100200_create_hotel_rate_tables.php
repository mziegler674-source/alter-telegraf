<?php

use App\Support\Ddl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotel-Domaene, Teil 2: Storno, Raten, Preise, Inventar, Aktionen,
 * Zusatzleistungen, Kanalzuordnung, Zimmersperren.
 * Quelle: PostgreSQL-Schema hotel, Contract 81680afa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cancellation_policies', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('code');
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('active')->default(true);
            $table->decimal('no_show_fee_percent', 5, 2)->nullable();

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->unique(['hotel_id', 'code']);
        });
        Ddl::check('cancellation_policies', 'cancellationPolicy_noShow_range',
            '`no_show_fee_percent` IS NULL OR (`no_show_fee_percent` >= 0 AND `no_show_fee_percent` <= 100)');

        Schema::create('cancellation_rules', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('policy_id');
            $table->integer('applies_from_days_before');
            $table->string('basis', 32)->default('PERCENT_OF_TOTAL');
            $table->decimal('fee_percent', 5, 2)->nullable();
            $table->decimal('fee_amount', 10, 2)->nullable();

            $table->foreign('policy_id')->references('id')->on('cancellation_policies')->cascadeOnDelete();
            $table->unique(['policy_id', 'applies_from_days_before']);
        });
        Ddl::check('cancellation_rules', 'cancellationRule_percent_range',
            '`fee_percent` IS NULL OR (`fee_percent` >= 0 AND `fee_percent` <= 100)');

        Schema::create('rate_plans', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('code');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('meal_plan', 32)->default('ROOM_ONLY');
            $table->integer('min_stay')->nullable();
            $table->integer('max_stay')->nullable();
            $table->integer('advance_booking_days')->nullable();
            $table->decimal('discount_percent', 5, 2)->nullable();
            $table->boolean('card_guarantee_required')->default(false);
            $table->unsignedInteger('cancellation_policy_id')->nullable();
            $table->string('channel_code')->nullable();
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->foreign('cancellation_policy_id')->references('id')->on('cancellation_policies')->nullOnDelete();
            $table->unique(['hotel_id', 'code']);
            $table->index(['hotel_id', 'active']);
        });

        Schema::create('rate_prices', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('rate_plan_id');
            $table->unsignedInteger('room_type_id');
            // NULL = Grundpreis fuer jeden Tag; mit Datum = Tagespreis.
            $table->date('date')->nullable();
            $table->integer('occupancy');
            $table->decimal('amount', 10, 2);

            // PostgreSQL sichert "ein Grundpreis je Belegung" ueber einen
            // Teilindex (WHERE date IS NULL). MySQL kennt keine Teilindizes:
            // Die gespeicherte Hilfsspalte date_key macht NULL vergleichbar.
            // Der eine Unique-Index ersetzt damit BEIDE Unique-Regeln der
            // Quelle (ratePrice_unique und ratePrice_base_unique).
            $table->date('date_key')->storedAs("coalesce(`date`, '1000-01-01')");

            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->cascadeOnDelete();
            $table->unique(['rate_plan_id', 'room_type_id', 'date_key', 'occupancy'], 'rate_prices_unique');
            $table->index(['room_type_id', 'date']);
        });
        Ddl::check('rate_prices', 'ratePrice_occupancy_positive', '`occupancy` >= 1');
        Ddl::check('rate_prices', 'ratePrice_amount_nonneg', '`amount` >= 0');

        Schema::create('inventories', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('room_type_id');
            $table->date('date');
            $table->integer('allotment');
            $table->integer('booked')->default(0);
            $table->boolean('stop_sell')->default(false);
            $table->integer('min_stay')->nullable();
            $table->boolean('closed_to_arrival')->default(false);
            $table->boolean('closed_to_departure')->default(false);

            $table->foreign('room_type_id')->references('id')->on('room_types')->cascadeOnDelete();
            $table->unique(['room_type_id', 'date']);
            $table->index('date');
        });
        Ddl::check('inventories', 'inventory_booked_within_allotment', '`booked` >= 0 AND `booked` <= `allotment`');

        Schema::create('promotions', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('code');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('type', 32);
            $table->string('channel', 32)->default('PUBLIC');
            $table->decimal('discount_percent', 5, 2);
            $table->decimal('discount_amount', 10, 2)->nullable();
            $table->date('booking_from')->nullable();
            $table->date('booking_to')->nullable();
            $table->date('stay_from')->nullable();
            $table->date('stay_to')->nullable();
            $table->date('arrival_to')->nullable();
            $table->date('departure_from')->nullable();
            $table->integer('min_stay_nights')->nullable();
            $table->integer('max_stay_nights')->nullable();
            $table->integer('early_booker_days')->nullable();
            $table->integer('last_minute_days')->nullable();
            $table->boolean('requires_code')->default(false);
            $table->boolean('active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->unique(['hotel_id', 'code']);
            $table->index(['hotel_id', 'active']);
        });
        Ddl::check('promotions', 'promotion_percent_range', '`discount_percent` >= 0 AND `discount_percent` <= 100');
        Ddl::check('promotions', 'promotion_amount_positive', '`discount_amount` IS NULL OR `discount_amount` >= 0');
        Ddl::check('promotions', 'promotion_exactly_one_discount',
            '(`discount_percent` > 0) <> (`discount_amount` IS NOT NULL AND `discount_amount` > 0)');

        Schema::create('promotion_room_types', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('promotion_id');
            $table->unsignedInteger('room_type_id');

            $table->foreign('promotion_id')->references('id')->on('promotions')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->cascadeOnDelete();
            $table->unique(['promotion_id', 'room_type_id']);
            $table->index('room_type_id');
        });

        Schema::create('promotion_rate_plans', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('promotion_id');
            $table->unsignedInteger('rate_plan_id');

            $table->foreign('promotion_id')->references('id')->on('promotions')->cascadeOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->cascadeOnDelete();
            $table->unique(['promotion_id', 'rate_plan_id']);
            $table->index('rate_plan_id');
        });

        Schema::create('service_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('code');
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('unit', 32);
            $table->decimal('vat_rate', 5, 2)->nullable();
            $table->boolean('mandatory')->default(false);
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->unique(['hotel_id', 'code']);
            $table->index(['hotel_id', 'active']);
        });

        Schema::create('channel_mappings', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('provider');
            $table->unsignedInteger('room_type_id');
            $table->unsignedInteger('rate_plan_id')->nullable();
            $table->string('external_property_id');
            $table->string('external_room_type_id');
            $table->string('external_rate_plan_id')->nullable();
            $table->string('sync_status')->default('UNVERIFIED');
            $table->text('note')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->cascadeOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->nullOnDelete();
            $table->unique(['provider', 'external_room_type_id']);
            $table->index(['hotel_id', 'provider']);
            $table->index('room_type_id');
        });

        Schema::create('room_blocks', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('room_id');
            $table->date('start_date');
            // exklusiv, wie check_out einer Buchung
            $table->date('end_date');
            $table->string('reason');
            $table->text('note')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('room_id')->references('id')->on('rooms')->cascadeOnDelete();
            $table->index(['room_id', 'start_date', 'end_date']);
            $table->index(['start_date', 'end_date']);
        });
        Ddl::check('room_blocks', 'roomBlock_dates_ordered', '`end_date` > `start_date`');
    }

    public function down(): void
    {
        foreach ([
            'room_blocks', 'channel_mappings', 'service_items', 'promotion_rate_plans',
            'promotion_room_types', 'promotions', 'inventories', 'rate_prices', 'rate_plans',
            'cancellation_rules', 'cancellation_policies',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
