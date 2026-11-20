<?php

use App\Support\Ddl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotel-Domaene, Teil 1: Haus, Zimmerkategorien, Zimmer, Ausstattung, Bilder.
 * Quelle: PostgreSQL-Schema hotel, Contract 81680afa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('legal_name')->nullable();
            $table->string('vat_id')->nullable();
            $table->string('street');
            $table->string('postal_code');
            $table->string('city');
            $table->string('country_code')->default('AT');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('phone')->nullable();
            $table->string('fax')->nullable();
            $table->string('email')->nullable();
            $table->string('timezone')->default('Europe/Vienna');
            $table->string('currency')->default('EUR');
            $table->time('check_in_from')->nullable();
            $table->time('check_out_until')->nullable();
            $table->time('reception_from')->nullable();
            $table->time('reception_until')->nullable();
            $table->decimal('default_vat_rate', 5, 2)->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();
        });

        // In der Quelle vorhanden, aber von keiner Funktion verwendet.
        // Erhalten fuer die verlustfreie Datenuebernahme.
        Schema::create('hotel_users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('role')->default('employee');
            $table->unsignedInteger('hotel_id');
            $table->boolean('active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->index('hotel_id');
        });

        Schema::create('room_types', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('code');
            $table->string('name');
            $table->string('slug');
            $table->text('description')->nullable();
            $table->text('short_description')->nullable();
            $table->integer('standard_occupancy');
            $table->integer('max_occupancy');
            $table->integer('max_adults')->nullable();
            $table->integer('max_children')->nullable();
            $table->string('bed_configuration')->nullable();
            $table->integer('size_sqm')->nullable();
            $table->string('pricing_mode', 32)->default('PER_ROOM');
            $table->boolean('breakfast_included')->default(false);
            $table->string('channel_code')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->unique(['hotel_id', 'code']);
            $table->unique(['hotel_id', 'slug']);
            $table->index(['hotel_id', 'active', 'sort_order']);
        });
        Ddl::check('room_types', 'roomType_occupancy_sane', '`max_occupancy` >= `standard_occupancy` AND `standard_occupancy` >= 1');

        Schema::create('rooms', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->unsignedInteger('room_type_id');
            $table->string('number');
            $table->integer('floor')->nullable();
            $table->string('bed_type', 32);
            $table->integer('max_occupancy');
            $table->string('bed_configuration');
            $table->string('status', 32)->default('CLEAN');
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->foreign('room_type_id')->references('id')->on('room_types')->restrictOnDelete();
            $table->unique(['hotel_id', 'number']);
            $table->index(['room_type_id', 'active']);
            $table->index(['room_type_id', 'active', 'max_occupancy']);
        });
        Ddl::check('rooms', 'room_maxOccupancy_positive', '`max_occupancy` >= 1');

        Schema::create('amenities', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('hotel_id');
            $table->string('code');
            $table->string('name');
            $table->string('icon')->nullable();
            $table->integer('sort_order')->default(0);

            $table->foreign('hotel_id')->references('id')->on('hotels')->cascadeOnDelete();
            $table->unique(['hotel_id', 'code']);
        });

        Schema::create('room_type_amenities', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('room_type_id');
            $table->unsignedInteger('amenity_id');

            $table->foreign('room_type_id')->references('id')->on('room_types')->cascadeOnDelete();
            $table->foreign('amenity_id')->references('id')->on('amenities')->cascadeOnDelete();
            $table->unique(['room_type_id', 'amenity_id']);
            $table->index('amenity_id');
        });

        Schema::create('room_type_images', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('room_type_id');
            $table->text('url')->nullable();
            $table->string('alt')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->string('file_name')->nullable();
            $table->string('content_type')->nullable();
            $table->integer('size_bytes')->nullable();
            $table->dateTime('uploaded_at', 6)->nullable();

            $table->foreign('room_type_id')->references('id')->on('room_types')->cascadeOnDelete();
            $table->index(['room_type_id', 'sort_order']);
            $table->index(['room_type_id', 'is_primary']);
        });
        Ddl::mediumBlob('room_type_images', 'data', 'size_bytes');
    }

    public function down(): void
    {
        foreach (['room_type_images', 'room_type_amenities', 'amenities', 'rooms', 'room_types', 'hotel_users', 'hotels'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
