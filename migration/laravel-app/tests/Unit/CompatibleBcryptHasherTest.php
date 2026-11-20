<?php

namespace Tests\Unit;

use App\Hashing\CompatibleBcryptHasher;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CompatibleBcryptHasherTest extends TestCase
{
    private function hasher(): CompatibleBcryptHasher
    {
        return new CompatibleBcryptHasher(['rounds' => 4, 'verify' => true]);
    }

    #[Test]
    public function prueft_hashes_von_bcryptjs_im_format_2b(): void
    {
        // So speichert die Next.js-Anwendung (bcryptjs) Passwoerter.
        $y = password_hash('Richtig-Passwort-1', PASSWORD_BCRYPT, ['cost' => 4]);
        $b = '$2b$'.substr($y, 4);

        $this->assertTrue($this->hasher()->check('Richtig-Passwort-1', $b));
        $this->assertFalse($this->hasher()->check('Falsch-Passwort-1', $b));
    }

    #[Test]
    public function prueft_eigene_hashes_im_format_2y(): void
    {
        $hash = $this->hasher()->make('Richtig-Passwort-1');

        $this->assertStringStartsWith('$2y$', $hash);
        $this->assertTrue($this->hasher()->check('Richtig-Passwort-1', $hash));
    }

    #[Test]
    public function vergleichswert_der_quelle_ist_gueltig(): void
    {
        // Der Vergleichswert fuer unbekannte Adressen muss ein echter
        // bcrypt-Hash sein, sonst waere die Antwortzeit messbar kuerzer.
        $info = $this->hasher()->info('$2b$12$Qog7cQAiJHgJamMYUoDmEu7KGciZuvav5arRUnmJPRZvzlxYo19mK');

        $this->assertSame('bcrypt', $info['algoName']);
        $this->assertSame(12, $info['options']['cost']);
    }

    #[Test]
    public function kein_rehash_bedarf_nur_wegen_der_kennung_2b(): void
    {
        $hasher = new CompatibleBcryptHasher(['rounds' => 12]);
        $b12 = '$2b$12$Qog7cQAiJHgJamMYUoDmEu7KGciZuvav5arRUnmJPRZvzlxYo19mK';

        $this->assertFalse($hasher->needsRehash($b12));
    }
}
