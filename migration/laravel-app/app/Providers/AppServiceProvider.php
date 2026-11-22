<?php

namespace App\Providers;

use App\Hashing\CompatibleBcryptHasher;
use App\Support\DatabaseGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Ein Zahlungszugang je Anfrage/Prozess; Tests ersetzen ihn per fake().
        $this->app->singleton(\App\Services\Payment\PaymentGateway::class);
    }

    public function boot(): void
    {
        $this->guardDatabase();

        // bcryptjs-Hashes ($2b$) der Next.js-Anwendung annehmen.
        Hash::extend('bcrypt', fn () => new CompatibleBcryptHasher(config('hashing.bcrypt', [])));

        // Fehler frueh sehen: fehlende Attribute, Lazy Loading, Mass Assignment.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Passwortregel wie in scripts/create-admin.mjs der Next.js-Anwendung:
        // mindestens 12 Zeichen, Gross- und Kleinbuchstaben, Ziffer.
        Password::defaults(fn () => Password::min(12)->mixedCase()->numbers());

        // Grobe zweite Grenze vor dem Login-Controller (der die fachlichen
        // Grenzen 10/IP und 5/Konto je 10 Minuten selbst prueft).
        RateLimiter::for('login-hard', fn (Request $request) => Limit::perMinute(30)->by((string) $request->ip()));
    }

    /**
     * Drei Stufen, jede fuer sich ausreichend, damit niemals eine falsche
     * Datenbank angesprochen wird. Siehe App\Support\DatabaseGuard.
     */
    private function guardDatabase(): void
    {
        $environment = (string) $this->app->environment();
        // Freigabe auch direkt aus der Umgebung: wirkt so auch bei gecachter
        // Konfiguration (php artisan optimize) und muss nie dauerhaft in .env stehen.
        $release = config('database.production_release') ?: (getenv('DB_PRODUCTION_RELEASE') ?: null);

        // 1. Beim Start, bevor irgendeine Verbindung aufgebaut wird.
        $default = (string) config('database.default');
        DatabaseGuard::assertSafe((array) config("database.connections.{$default}", []), $environment, null, $release);

        // 2. Vor jedem Artisan-Befehl (migrate, db:seed, admin:create ...).
        Event::listen(CommandStarting::class, function (CommandStarting $event) use ($environment, $release, $default) {
            DatabaseGuard::assertSafe(
                (array) config("database.connections.{$default}", []),
                $environment,
                $event->command,
                $release,
            );
        });

        // 3. Bei jedem tatsaechlichen Verbindungsaufbau - auch ueber eine
        //    andere als die Standardverbindung.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use ($environment, $release) {
            DatabaseGuard::assertSafe($event->connection->getConfig(), $environment, null, $release);
        });
    }
}
