<?php

namespace Tests\Unit\Parity;

use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\Promotions;
use App\Domain\Hotel\Stay;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use PHPUnit\Framework\Attributes\Test;

/**
 * Auswirkung der EXAKTEN Prozentrechnung gegenueber der Gleitkommaformel
 * der Quelle (Math.round(cents * prozent / 100)).
 *
 * Belegt wird:
 *   1. Eine Abweichung betraegt hoechstens 1 Cent.
 *   2. Sie tritt nur auf, wo der exakte Wert genau auf einem halben Cent
 *      liegt und die Gleitkommadarstellung knapp darunter faellt.
 *   3. Bei ganzzahligen Prozentsaetzen (10, 15, 20, 100 ...) - den in der
 *      Quelle gepflegten Werten - gibt es keine Abweichung.
 *
 * Die Zahlen stehen in docs/FORTSCHRITT.md (Abweichungen).
 */
class PercentDeviationTest extends ParityTestCase
{
    protected bool $sourceFloat = false;

    #[Test]
    public function exakte_formel_weicht_hoechstens_um_einen_cent_ab(): void
    {
        $checked = 0;
        $deviations = [];

        foreach (self::fixture('promotions') as $i => $c) {
            if (! isset($c['input'])) {
                continue;
            }
            foreach ($c['input']['promotions'] as $k => $p) {
                $checked++;
                $exact = Promotions::discountCentsFor($p, $c['input']['roomsTotalCents']);
                $source = $c['discountCents'][$k];
                if ($exact !== $source) {
                    $deviations[] = ['where' => "promotions #{$i}/{$k}", 'percent' => $p['discountPercent'], 'base' => $c['input']['roomsTotalCents'], 'exact' => $exact, 'source' => $source];
                }
            }
        }

        foreach (self::fixture('cancellation') as $i => $c) {
            $checked++;
            $exact = Money::toCents(Cancellation::calculateFee($c['input'])['amount']);
            $source = Money::toCents($c['fee']['amount']);
            if ($exact !== $source) {
                $percent = $c['input']['noShow'] ? $c['input']['policy']['noShowFeePercent'] : ($c['fee']['percent'] ?? null);
                $deviations[] = ['where' => "cancellation #{$i}", 'percent' => (string) $percent, 'exact' => $exact, 'source' => $source];
            }
        }

        foreach (self::fixture('quote') as $i => $c) {
            $checked++;
            $exact = Money::toCents(Stay::quote($c['input'])['totals']['total']);
            $source = Money::toCents($c['output']['totals']['total']);
            if ($exact !== $source) {
                $deviations[] = ['where' => "quote #{$i}", 'percent' => (string) ($c['output']['discount']['percent'] ?? ''), 'exact' => $exact, 'source' => $source];
            }
        }

        foreach ($deviations as $d) {
            $this->assertLessThanOrEqual(1, abs($d['exact'] - $d['source']), 'Abweichung > 1 Cent: '.json_encode($d));
            $this->assertNotSame(0, Money::toCents($d['percent'] ?: '0') % 100, 'Abweichung bei ganzzahligem Prozentsatz: '.json_encode($d));
        }

        // Gefundene Beispiele (vollstaendige Suche: 228,9 Mio. Kombinationen,
        // 3.563 Abweichungen = 0,0016 %, alle 1 Cent, keine bei ganzzahligen
        // Saetzen). 0,35 % von 110,00 EUR = 0,385 EUR exakt -> 0,39 EUR.
        foreach ([[11000, '0.35', 38, 39], [5000, '0.57', 28, 29], [12500, '0.58', 72, 73]] as [$cents, $percent, $sourceValue, $exactValue]) {
            Money::$sourceFloatRounding = true;
            $this->assertSame($sourceValue, Money::percentOfCents($cents, $percent), "Quelle {$percent} % von {$cents}");
            Money::$sourceFloatRounding = false;
            $this->assertSame($exactValue, Money::percentOfCents($cents, $percent), "exakt {$percent} % von {$cents}");
        }

        $this->assertGreaterThan(1500, $checked);
        fwrite(STDERR, sprintf("\n[Prozentrechnung] %d Faelle geprueft, %d mit 1-Cent-Abweichung zur Gleitkommaformel der Quelle.\n", $checked, count($deviations)));
    }

    /**
     * ENTSCHEIDUNG DES BETREIBERS (20.11.2026): exakte Rechnung bleibt.
     * Zusage dazu: Bei GANZZAHLIGEN Prozentsaetzen - so wie sie heute
     * gepflegt sind (10, 15, 20, 100 %) - liefert die exakte Rechnung exakt
     * dasselbe Ergebnis wie A. Vollstaendig geprueft: alle Saetze 0-100 %
     * gegen jeden Betrag von 0,01 bis 500,00 EUR, dazu Stichproben bis
     * 3.000 EUR.
     */
    #[Test]
    public function ganzzahlige_prozentsaetze_liefern_exakt_dasselbe_wie_a(): void
    {
        $compared = 0;

        for ($percent = 0; $percent <= 100; $percent++) {
            $text = $percent.'.00';
            $source = fn (int $c) => Js::round(($c * (float) $text) / 100);

            for ($cents = 1; $cents <= 300000; $cents += ($cents < 50000 ? 1 : 89)) {
                $exact = Money::percentOfCents($cents, $text);
                if ($exact !== $source($cents)) {
                    $this->fail("{$percent} % von {$cents} Cent: A ".$source($cents).", exakt {$exact}");
                }
                $compared++;
            }
        }

        $this->assertGreaterThan(5_000_000, $compared);
        fwrite(STDERR, sprintf("[Prozentrechnung] ganzzahlige Saetze: %d Vergleiche, 0 Abweichungen.\n", $compared));

    }
}
