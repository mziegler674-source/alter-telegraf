<?php

namespace App\Console\Commands;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Legt das Verwaltungskonto an - oder setzt sein Passwort neu bzw. benennt
 * es um. Uebertragen aus scripts/create-admin.mjs der Quelle, mit denselben
 * Schutzregeln:
 *
 *   1. Das Passwort steht nirgends im Repository und wird nie ausgegeben.
 *      Quelle: ADMIN_PASSWORD, ADMIN_PASSWORD_FILE (bzw. ADMIN_PASSWORD_DATEI)
 *      oder verdeckte Eingabe.
 *   2. Ausserhalb von APP_ENV=production ist nur die Testdatenbank erlaubt
 *      (App\Support\DatabaseGuard). In Produktion verlangt der Befehl
 *      --production UND DB_PRODUCTION_RELEASE=<Datenbankname>.
 *   3. Ein bestehendes Konto bleibt ohne --reset-password unberuehrt.
 *      Ein erneutes Setup ueberschreibt also nie ein vorhandenes Konto.
 *   4. --rename-to benennt das vorhandene Konto um und legt nie ein zweites an.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'admin:create
        {--email= : Adresse des Kontos (oder ADMIN_EMAIL)}
        {--rename-to= : Vorhandenes Konto auf diese Adresse umbenennen}
        {--reset-password : Passwort eines vorhandenen Kontos neu setzen}
        {--production : Ausdruecklich gegen die Produktionsdatenbank}';

    protected $description = 'Verwaltungskonto sicher anlegen, Passwort neu setzen oder umbenennen';

    /** Durch die Versionsgeschichte der Quelle oeffentlich bekannt. */
    private const BURNED_PASSWORDS = ['Admin123!'];

    public function handle(): int
    {
        $isProduction = app()->isProduction();

        if ($isProduction && ! $this->option('production')) {
            $this->error('ABBRUCH: APP_ENV=production. Wenn die Produktionsdatenbank wirklich gemeint ist: --production');

            return self::FAILURE;
        }

        if (! $isProduction && $this->option('production')) {
            $this->error('ABBRUCH: --production angegeben, Ziel ist aber die Testdatenbank.');

            return self::FAILURE;
        }

        $this->line(sprintf('Ziel: %s:%s/%s (%s)',
            config('database.connections.mysql.host'),
            config('database.connections.mysql.port'),
            config('database.connections.mysql.database'),
            $isProduction ? 'PRODUKTION' : 'lokale Testdatenbank',
        ));

        $email = $this->normalizeEmail($this->option('email') ?: (string) getenv('ADMIN_EMAIL'));
        if (! $this->validEmail($email)) {
            $this->error('ABBRUCH: Keine gueltige Adresse. --email=<adresse> oder ADMIN_EMAIL angeben.');

            return self::FAILURE;
        }

        $renameTo = $this->option('rename-to') !== null ? $this->normalizeEmail((string) $this->option('rename-to')) : null;
        if ($renameTo !== null && ! $this->validEmail($renameTo)) {
            $this->error('ABBRUCH: --rename-to ist keine gueltige E-Mail-Adresse.');

            return self::FAILURE;
        }

        $resetPassword = (bool) $this->option('reset-password');
        $setsPassword = $renameTo === null || $resetPassword;

        $existing = User::query()->where('email', $email)->first();

        // Vorhandenes Konto ohne ausdrueckliche Aenderung: nichts tun und
        // gar nicht erst nach einem Passwort fragen.
        if ($renameTo === null && $existing !== null && ! $resetPassword) {
            $this->info('Das Konto existiert bereits - es wurde nichts geaendert.');
            $this->line('Zum Wechseln des Passworts: --reset-password');

            return self::SUCCESS;
        }

        $password = null;
        if ($setsPassword) {
            $password = $this->readPassword();
            if ($password === null) {
                return self::FAILURE;
            }

            $problems = $this->weaknesses($password);
            if ($problems !== []) {
                $this->error('ABBRUCH: Das Passwort genuegt den Anforderungen nicht:');
                foreach ($problems as $p) {
                    $this->line("  - {$p}");
                }

                return self::FAILURE;
            }
        }

        return DB::transaction(function () use ($email, $renameTo, $password, $existing, $resetPassword) {
            if ($renameTo !== null) {
                if ($existing === null) {
                    $this->error("ABBRUCH: Unter {$email} gibt es kein Konto. Die derzeitige Adresse in --email angeben.");

                    return self::FAILURE;
                }

                $taken = User::query()->where('email', $renameTo)->where('id', '!=', $existing->id)->exists();
                if ($taken) {
                    $this->error("ABBRUCH: {$renameTo} gehoert bereits zu einem anderen Konto.");

                    return self::FAILURE;
                }

                $existing->email = $renameTo;
                if ($resetPassword && $password !== null) {
                    $existing->password_hash = Hash::make($password);
                }
                $existing->save();

                $this->info("Adresse geaendert: {$email} -> {$renameTo}");
                $this->line($resetPassword ? 'Das Passwort wurde im selben Vorgang neu gesetzt.' : 'Das Passwort blieb unveraendert.');

                return self::SUCCESS;
            }

            if ($existing !== null) {
                $existing->password_hash = Hash::make((string) $password);
                $existing->save();

                $this->info("Passwort gewechselt fuer {$email}.");
                $this->line('Bestehende Sitzungen bleiben bis zu ihrem Ablauf gueltig. Sofort beenden: Tabelle sessions leeren oder APP_KEY wechseln.');

                return self::SUCCESS;
            }

            $restaurant = Restaurant::query()->firstOrCreate(
                ['slug' => 'alter-telegraf'],
                ['name' => 'Alter Telegraf'],
            );

            $user = new User(['email' => $email]);
            $user->password_hash = Hash::make((string) $password);
            $user->role = User::ROLE_ADMIN;
            $user->restaurant_id = $restaurant->id;
            $user->save();

            $this->info("Verwaltungskonto angelegt: {$email}");

            return self::SUCCESS;
        });
    }

    private function readPassword(): ?string
    {
        $password = (string) getenv('ADMIN_PASSWORD');

        if ($password === '') {
            $file = trim((string) (getenv('ADMIN_PASSWORD_FILE') ?: getenv('ADMIN_PASSWORD_DATEI')));
            if ($file !== '') {
                $content = @file_get_contents($file);
                if ($content === false) {
                    $this->error('ADMIN_PASSWORD_FILE konnte nicht gelesen werden.');

                    return null;
                }
                // Der abschliessende Zeilenumbruch gehoert nicht zum Passwort.
                $password = preg_replace('/[\r\n]+$/', '', $content) ?? '';
            }
        }

        if ($password === '' && $this->input->isInteractive()) {
            $first = (string) $this->secret('Neues Passwort (Eingabe bleibt verborgen)');
            $second = (string) $this->secret('Passwort wiederholen');
            if ($first !== $second) {
                $this->error('ABBRUCH: Die beiden Eingaben stimmen nicht ueberein.');

                return null;
            }
            $password = $first;
        }

        if ($password === '') {
            $this->error('ABBRUCH: Kein Passwort. ADMIN_PASSWORD, ADMIN_PASSWORD_FILE oder interaktive Eingabe verwenden.');

            return null;
        }

        return $password;
    }

    /** @return list<string> */
    private function weaknesses(string $password): array
    {
        $problems = [];
        if (mb_strlen($password) < 12) {
            $problems[] = 'kuerzer als 12 Zeichen';
        }
        if (! preg_match('/[a-z]/', $password)) {
            $problems[] = 'kein Kleinbuchstabe';
        }
        if (! preg_match('/[A-Z]/', $password)) {
            $problems[] = 'kein Grossbuchstabe';
        }
        if (! preg_match('/[0-9]/', $password)) {
            $problems[] = 'keine Ziffer';
        }
        if (in_array($password, self::BURNED_PASSWORDS, true)) {
            $problems[] = 'frueher im Repository eingetragen - oeffentlich bekannt';
        }

        return $problems;
    }

    private function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    private function validEmail(string $email): bool
    {
        return (bool) preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/', $email);
    }
}
