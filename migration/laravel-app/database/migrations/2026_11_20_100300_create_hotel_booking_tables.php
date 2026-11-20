<?php

use App\Support\Ddl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotel-Domaene, Teil 3: Gaeste, Buchungen, Naechte, Zusatzleistungen,
 * Zahlungsereignisse, Synchronisierungsauftraege.
 * Quelle: PostgreSQL-Schema hotel, Contract 81680afa (inkl. card_metadata).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guests', function (Blueprint $table) {
            $table->increments('id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('street')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('city')->nullable();
            $table->string('country_code')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('nationality')->nullable();
            $table->string('id_document_type')->nullable();
            $table->string('id_document_no')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();

            $table->index(['last_name', 'first_name']);
            $table->index('email');
        });

        Schema::create('bookings', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('booking_number')->unique();
            $table->unsignedInteger('guest_id');
            $table->string('status', 32)->default('INQUIRY');
            $table->string('source', 32)->default('WEBSITE');
            $table->string('external_channel')->nullable();
            $table->string('external_booking_id')->nullable();
            $table->date('check_in');
            $table->date('check_out');
            $table->integer('adults')->default(1);
            $table->integer('children')->default(0);
            $table->string('currency')->default('EUR');
            $table->decimal('rooms_total', 10, 2);
            $table->decimal('extras_total', 10, 2);
            $table->decimal('discount_total', 10, 2);
            $table->decimal('total_amount', 10, 2);
            $table->string('payment_status', 32)->default('NOT_REQUIRED');
            $table->string('payment_method', 32)->default('PAY_AT_HOTEL');
            $table->string('payment_provider')->nullable();
            $table->string('payment_customer_ref')->nullable();
            $table->string('payment_method_ref')->nullable();
            $table->dateTime('payment_authorized_at', 6)->nullable();
            $table->dateTime('payment_charged_at', 6)->nullable();
            // Nur Marke und letzte vier Stellen - nie Nummer, CVC, Ablaufdatum.
            $table->string('card_brand')->nullable();
            $table->string('card_last4')->nullable();
            // Bestandsfelder aus V1, bewusst erhalten.
            $table->decimal('deposit_due', 10, 2)->nullable();
            $table->dateTime('deposit_paid_at', 6)->nullable();
            $table->json('cancellation_policy_snapshot')->nullable();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->decimal('cancellation_fee', 10, 2)->nullable();
            $table->text('guest_message')->nullable();
            $table->text('internal_note')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('hotel_id')->references('id')->on('hotels')->restrictOnDelete();
            $table->foreign('guest_id')->references('id')->on('guests')->restrictOnDelete();
            $table->unique(['external_channel', 'external_booking_id']);
            $table->index(['hotel_id', 'check_in']);
            $table->index(['hotel_id', 'check_out']);
            $table->index(['hotel_id', 'status']);
        });
        Ddl::check('bookings', 'booking_dates_ordered', '`check_out` > `check_in`');

        Schema::create('booking_rooms', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('booking_id');
            $table->unsignedInteger('room_type_id');
            $table->unsignedInteger('room_id')->nullable();
            $table->unsignedInteger('rate_plan_id')->nullable();
            $table->date('check_in');
            $table->date('check_out');
            $table->integer('adults')->default(1);
            $table->integer('children')->default(0);
            $table->string('bed_type', 32)->nullable();
            $table->string('pricing_mode_snapshot', 32);
            $table->string('meal_plan_snapshot', 32);
            $table->decimal('total_amount', 10, 2);
            $table->string('guest_name')->nullable();
            $table->text('note')->nullable();

            $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->nullOnDelete();
            $table->foreign('rate_plan_id')->references('id')->on('rate_plans')->nullOnDelete();
            $table->index('booking_id');
            $table->index(['room_type_id', 'check_in', 'check_out']);
            $table->index(['room_id', 'check_in', 'check_out']);
        });
        Ddl::check('booking_rooms', 'bookingRoom_dates_ordered', '`check_out` > `check_in`');

        Schema::create('booking_room_nights', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('booking_room_id');
            $table->date('date');
            $table->decimal('amount', 10, 2);
            $table->integer('occupancy_snapshot');

            $table->foreign('booking_room_id')->references('id')->on('booking_rooms')->cascadeOnDelete();
            $table->unique(['booking_room_id', 'date']);
            $table->index('date');
        });
        Ddl::check('booking_room_nights', 'bookingRoomNight_amount_nonneg', '`amount` >= 0');

        Schema::create('booking_room_guests', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('booking_room_id');
            $table->unsignedInteger('guest_id');
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_child')->default(false);
            $table->dateTime('registered_at', 6)->nullable();

            $table->foreign('booking_room_id')->references('id')->on('booking_rooms')->cascadeOnDelete();
            $table->foreign('guest_id')->references('id')->on('guests')->restrictOnDelete();
            $table->unique(['booking_room_id', 'guest_id']);
            $table->index('guest_id');
        });

        Schema::create('booking_extras', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('booking_id');
            $table->unsignedInteger('booking_room_id')->nullable();
            $table->unsignedInteger('service_item_id');
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 10, 2);
            $table->string('unit_snapshot', 32);
            $table->decimal('total_amount', 10, 2);

            $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            $table->foreign('booking_room_id')->references('id')->on('booking_rooms')->cascadeOnDelete();
            $table->foreign('service_item_id')->references('id')->on('service_items')->restrictOnDelete();
            $table->index('booking_id');
            $table->index('service_item_id');
        });
        Ddl::check('booking_extras', 'bookingExtra_quantity_positive', '`quantity` >= 1');

        // Idempotenzprotokoll der Zahlungsanbieter-Ereignisse. Ohne Nutzdaten.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider');
            $table->string('event_id');
            $table->string('event_type');
            $table->unsignedInteger('booking_id')->nullable();
            $table->text('result')->nullable();
            $table->dateTime('processed_at', 6)->useCurrent();

            $table->foreign('booking_id')->references('id')->on('bookings')->nullOnDelete();
            $table->unique(['provider', 'event_id']);
            $table->index('booking_id');
        });

        Schema::create('sync_jobs', function (Blueprint $table) {
            $table->increments('id');
            $table->string('provider');
            $table->string('direction');
            $table->string('operation');
            $table->string('status')->default('PENDING');
            $table->unsignedInteger('booking_id')->nullable();
            // Bewusst ohne Fremdschluessel - wie in der Quelle.
            $table->integer('room_type_id')->nullable();
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->string('external_ref')->nullable();
            $table->string('message_id')->nullable();
            $table->json('payload')->nullable();
            $table->integer('attempts')->default(0);
            $table->integer('max_attempts')->default(5);
            $table->dateTime('next_attempt_at', 6)->nullable();
            $table->text('last_error')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();
            $table->dateTime('completed_at', 6)->nullable();

            $table->foreign('booking_id')->references('id')->on('bookings')->nullOnDelete();
            $table->unique(['provider', 'message_id']);
            $table->index(['status', 'next_attempt_at']);
            $table->index('booking_id');
            $table->index(['provider', 'operation', 'status']);
        });
        Ddl::check('sync_jobs', 'syncJob_attempts_positive', '`attempts` >= 0');
    }

    public function down(): void
    {
        foreach ([
            'sync_jobs', 'payment_events', 'booking_extras', 'booking_room_guests',
            'booking_room_nights', 'booking_rooms', 'bookings', 'guests',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
