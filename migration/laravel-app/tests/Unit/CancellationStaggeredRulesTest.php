<?php

namespace Tests\Unit;

use App\Domain\Hotel\Cancellation;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Gezielte Luecke in den Parity-Fixtures geschlossen: Keiner der 700
 * generierten cancellation.json-Faelle hat mehr als eine Regel - das
 * Minimum/Maximum-Verhalten von freeUntilDaysBefore (siehe Kommentar in
 * App\Domain\Hotel\Cancellation) war damit faktisch ungeprueft.
 */
class CancellationStaggeredRulesTest extends TestCase
{
    private function rules(): array
    {
        // Gestaffelte Regeln wie beim realen Fehlerbild (89/28/7 Tage).
        return [
            ['appliesFromDaysBefore' => 7, 'basis' => 'PERCENT_OF_TOTAL', 'feePercent' => '100', 'feeAmount' => null],
            ['appliesFromDaysBefore' => 89, 'basis' => 'PERCENT_OF_TOTAL', 'feePercent' => '20', 'feeAmount' => null],
            ['appliesFromDaysBefore' => 28, 'basis' => 'PERCENT_OF_TOTAL', 'feePercent' => '50', 'feeAmount' => null],
        ];
    }

    #[Test]
    public function kostenlose_frist_ist_die_grosste_nicht_die_kleinste(): void
    {
        $this->assertSame(89, Cancellation::freeUntilDaysBefore($this->rules()), 'freeUntilDaysBefore muss das Maximum (89) liefern, nicht das Minimum (7).');
    }

    #[Test]
    public function freeUntilDate_zieht_89_tage_ab_nicht_7(): void
    {
        $this->assertSame('2026-09-03', Cancellation::freeUntilDate($this->rules(), '2026-12-01'), '01.12.2026 minus 89 Tage = 03.09.2026.');
    }

    #[Test]
    public function stornierung_90_tage_vorher_ist_noch_kostenlos(): void
    {
        $fee = Cancellation::calculateFee([
            'policy' => ['noShowFeePercent' => '0', 'rules' => $this->rules()],
            'totalAmount' => '1000.00',
            'firstNightAmount' => '200.00',
            'checkIn' => '2026-12-01',
            'cancelledOn' => '2026-09-02', // 90 Tage vorher
        ]);

        $this->assertTrue($fee['free'], 'Bei 90 Tagen Vorlauf (> Maximum 89) darf keine Gebuehr anfallen.');
    }

    #[Test]
    public function stornierung_60_tage_vorher_ist_nicht_mehr_kostenlos(): void
    {
        // Mit dem fehlerhaften Minimum (7) waere das faelschlich noch kostenlos.
        $fee = Cancellation::calculateFee([
            'policy' => ['noShowFeePercent' => '0', 'rules' => $this->rules()],
            'totalAmount' => '1000.00',
            'firstNightAmount' => '200.00',
            'checkIn' => '2026-12-01',
            'cancelledOn' => '2026-10-02', // 60 Tage vorher: unter 89, ueber 28 -> 20%-Regel greift
        ]);

        $this->assertFalse($fee['free'], 'Bei 60 Tagen Vorlauf (< Maximum 89) muss bereits eine Gebuehr anfallen.');
        $this->assertSame('200.00', $fee['amount'], '20% von 1000.00.');
    }
}
