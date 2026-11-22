<?php

namespace Tests\Unit\Parity;

use App\Domain\Content\MenuTemplates;
use App\Domain\Hotel\RateCalendar;
use PHPUnit\Framework\Attributes\Test;

/**
 * Reine Logik der Verwaltung gegen A's Originale: Preiskalender
 * (planPriceChange, summarisePlan) und Menuevorlagen.
 * Fixtures: tests/Fixtures/parity/admin.json (generate-admin-fixtures.mjs).
 */
class AdminLogicParityTest extends ParityTestCase
{
    #[Test]
    public function preisaenderung_planen_wie_a(): void
    {
        foreach (self::fixture('admin')['plans'] as $i => $c) {
            $in = $c['input'];
            try {
                $plan = RateCalendar::planPriceChange($in);
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($c['output'], ['error' => $e->getMessage()], "Plan #{$i}");

                continue;
            }
            $this->assertSame(self::canon($c['output']), self::canon($plan), "Plan #{$i} ".json_encode(array_diff_key($in, ['rows' => 1])));
            $this->assertSame(self::canon($c['summary']), self::canon(RateCalendar::summarisePlan($plan)), "Zusammenfassung #{$i}");
        }
    }

    #[Test]
    public function menuevorlagen_vergleichen_wie_a(): void
    {
        foreach (self::fixture('admin')['templates'] as $i => $c) {
            $hit = MenuTemplates::findMatching($c['input']['templates'], $c['input']['wanted']);
            $this->assertSame($c['output'], $hit['id'] ?? null, "Vorlage #{$i} ".json_encode($c['input']));
        }

        foreach (self::fixture('admin')['prices'] as $c) {
            $this->assertSame($c['output'], MenuTemplates::parsePriceInput($c['input']), json_encode($c['input']));
        }
    }
}
