<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * public.restaurant, public.user (Admin-Konten) und Laravel-Sitzungen.
 *
 * Bewusst KEINE password_reset_tokens: Die bestehende Anwendung kennt kein
 * "Passwort vergessen". Passwoerter werden ausschliesslich ueber
 * "php artisan admin:create" gesetzt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('restaurants', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->string('slug')->unique();
            $table->dateTime('created_at', 6)->useCurrent();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('email')->unique();
            $table->string('password_hash');
            $table->string('role')->default('employee');
            $table->unsignedInteger('restaurant_id');
            $table->dateTime('created_at', 6)->useCurrent();

            $table->foreign('restaurant_id')->references('id')->on('restaurants')->cascadeOnDelete();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
        Schema::dropIfExists('restaurants');
    }
};
