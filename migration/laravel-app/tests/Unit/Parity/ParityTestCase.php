<?php

namespace Tests\Unit\Parity;

use App\Domain\Support\Money;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Vergleich mit den ORIGINALEN TypeScript-Funktionen der Quelle (A @ acb5aae).
 *
 * Die Fixtures in tests/Fixtures/parity erzeugt tests/Parity/generate.ps1
 * aus lib/ der Next.js-Anwendung. Jeder Fall enthaelt Eingabe und Ausgabe
 * von A; die PHP-Funktion muss exakt dasselbe liefern.
 *
 * Standardmaessig laufen die Vergleiche mit der Gleitkommaformel der Quelle
 * fuer Prozentanteile (Money::$sourceFloatRounding). Damit ist belegt, dass
 * die gesamte uebrige Logik identisch ist. Die Auswirkung der exakten
 * Formel misst PercentDeviationTest getrennt.
 */
abstract class ParityTestCase extends TestCase
{
    protected bool $sourceFloat = true;

    protected function setUp(): void
    {
        parent::setUp();
        Money::$sourceFloatRounding = $this->sourceFloat;
    }

    protected function tearDown(): void
    {
        Money::$sourceFloatRounding = false;
        parent::tearDown();
    }

    /** @return list<array<string, mixed>> */
    protected static function fixture(string $name): array
    {
        $file = dirname(__DIR__, 2)."/Fixtures/parity/{$name}.json";

        if (! is_file($file)) {
            throw new RuntimeException("Fixture fehlt: {$file}. Erzeugen mit tests/Parity/generate.ps1");
        }

        $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        if (($data['source'] ?? '') !== 'A @ acb5aae') {
            throw new RuntimeException("Fixture {$name} stammt nicht vom Referenzstand A @ acb5aae.");
        }

        return $data['cases'];
    }

    /** Vergleichbare Form: ganzzahlige floats -> int, assoziative Schluessel sortiert. */
    protected static function canon(mixed $value): mixed
    {
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 2 ** 53) {
            return (int) $value;
        }

        if (is_array($value)) {
            $out = array_map(fn ($v) => self::canon($v), $value);

            if (! array_is_list($out)) {
                ksort($out);
            }

            return $out;
        }

        return $value;
    }

    protected function assertSameAsSource(mixed $expected, mixed $actual, string $message): void
    {
        $this->assertSame(self::canon($expected), self::canon($actual), $message);
    }

    /** Fuehrt fn aus und liefert dieselbe Form wie capture() im Generator. */
    protected static function capture(callable $fn): array
    {
        try {
            return ['ok' => true, 'value' => $fn()];
        } catch (\App\Exceptions\HttpError $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'status' => $e->status, 'details' => $e->details];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'status' => null, 'details' => null];
        }
    }
}
