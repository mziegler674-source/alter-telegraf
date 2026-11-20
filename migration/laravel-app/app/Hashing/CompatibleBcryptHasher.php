<?php

namespace App\Hashing;

use Illuminate\Hashing\BcryptHasher;

/**
 * Bcrypt-Hasher, der zusaetzlich die Kennung $2b$ annimmt.
 *
 * Die Next.js-Anwendung erzeugt Passwort-Hashes mit bcryptjs im Format
 * $2b$12$... PHP prueft solche Hashes korrekt (password_verify), meldet sie
 * aber bei password_get_info() als "unknown". Laravels BcryptHasher wuerde
 * sie deshalb mit "This password does not use the Bcrypt algorithm"
 * abweisen - das bestehende Admin-Konto koennte sich nach der
 * Datenuebernahme nicht mehr anmelden.
 *
 * $2b$ und $2y$ bezeichnen dasselbe, fehlerbereinigte Verfahren. Fuer die
 * Pruefung wird die Kennung deshalb gleichgesetzt. Neue Hashes entstehen
 * weiterhin als $2y$.
 *
 * Der gespeicherte Hash wird NICHT veraendert (kein Rehash beim Login,
 * siehe config/hashing.php: rehash_on_login = false).
 */
class CompatibleBcryptHasher extends BcryptHasher
{
    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        return parent::check($value, self::normalize($hashedValue), $options);
    }

    public function needsRehash($hashedValue, array $options = []): bool
    {
        return parent::needsRehash(self::normalize($hashedValue), $options);
    }

    public function info($hashedValue): array
    {
        return parent::info(self::normalize($hashedValue));
    }

    private static function normalize(?string $hash): ?string
    {
        if (is_string($hash) && str_starts_with($hash, '$2b$')) {
            return '$2y$'.substr($hash, 4);
        }

        return $hash;
    }
}
