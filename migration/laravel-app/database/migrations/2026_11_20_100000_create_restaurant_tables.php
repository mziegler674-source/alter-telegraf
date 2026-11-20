<?php

use App\Support\Ddl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restaurant-Domaene (PostgreSQL-Schema public), Contract 81680afa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_menus', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('weekday');
            $table->string('dish');
            $table->text('description')->nullable();
            // In der Quelle bewusst Text (Anzeigepreis), kein Betrag.
            $table->string('price');
            $table->boolean('visible')->default(true);
            $table->unsignedInteger('restaurant_id');
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('restaurant_id')->references('id')->on('restaurants')->cascadeOnDelete();
            $table->unique(['restaurant_id', 'weekday']);
        });

        Schema::create('menu_templates', function (Blueprint $table) {
            $table->increments('id');
            $table->string('dish');
            $table->text('description')->nullable();
            $table->string('price');
            $table->unsignedInteger('restaurant_id');
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('restaurant_id')->references('id')->on('restaurants')->cascadeOnDelete();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('restaurant_id');
            $table->string('menu', 32); // App\Enums\MenuKind
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->boolean('active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('updated_at', 6)->nullable();

            $table->foreign('restaurant_id')->references('id')->on('restaurants')->cascadeOnDelete();
            $table->index(['restaurant_id', 'menu', 'active', 'sort_order']);
        });
        Ddl::check('menu_items', 'menuItem_price_nonneg', '`price` >= 0');

        Schema::create('menu_cards', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('restaurant_id');
            $table->string('slug');
            $table->string('title');
            $table->integer('sort_order')->default(0);
            $table->string('file_name')->nullable();
            $table->integer('size_bytes')->nullable();
            $table->dateTime('created_at', 6)->useCurrent();
            $table->dateTime('uploaded_at', 6)->nullable();

            $table->foreign('restaurant_id')->references('id')->on('restaurants')->cascadeOnDelete();
            $table->unique(['restaurant_id', 'slug']);
            $table->index(['restaurant_id', 'sort_order']);
        });
        Ddl::mediumBlob('menu_cards', 'data', 'size_bytes');

        Schema::create('reservations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('restaurant_id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('phone');
            // In der Quelle DateTime (timestamptz), nicht Date.
            $table->dateTime('reservation_date', 6);
            $table->string('reservation_time');
            $table->integer('guests');
            $table->text('message')->nullable();
            $table->string('status')->default('NEW');
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('restaurant_id')->references('id')->on('restaurants')->cascadeOnDelete();
            $table->index(['restaurant_id', 'reservation_date']);
            $table->index(['restaurant_id', 'status']);
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->increments('id');
            $table->string('type');
            $table->string('recipient');
            $table->text('subject');
            $table->string('status');
            $table->string('transport')->nullable();
            $table->text('error')->nullable();
            $table->string('message_id')->nullable();
            // Lose Referenz ohne Fremdschluessel - wie in der Quelle.
            $table->string('subject_type')->nullable();
            $table->integer('subject_id')->nullable();
            $table->integer('attempt')->default(1);
            $table->dateTime('created_at', 6)->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['type', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['email_logs', 'reservations', 'menu_cards', 'menu_items', 'menu_templates', 'daily_menus'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
