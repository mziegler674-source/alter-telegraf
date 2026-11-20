<?php

namespace Tests\Unit\Parity;

use App\Domain\Hotel\Allocation;
use App\Domain\Hotel\Availability;
use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\Promotions;
use App\Domain\Hotel\Stay;
use App\Domain\Support\CalendarDate;
use PHPUnit\Framework\Attributes\Test;

/**
 * Aktionen, Angebotspreis (quoteOffer), Storno/No-Show, Zimmerzuteilung.
 * Mit der Gleitkommaformel der Quelle fuer Prozentanteile - siehe
 * ParityTestCase und PercentDeviationTest.
 */
class BookingLogicParityTest extends ParityTestCase
{
    #[Test]
    public function aktionen_wie_a(): void
    {
        foreach (self::fixture('promotions') as $i => $c) {
            if (isset($c['validateInput'])) {
                $this->assertSameAsSource($c['validate'], Promotions::validate($c['validateInput']), "validatePromotion #{$i}");

                continue;
            }

            ['promotions' => $promos, 'context' => $ctx, 'roomsTotalCents' => $cents, 'rawCode' => $code] = $c['input'];

            foreach ($promos as $k => $p) {
                $this->assertSameAsSource($c['verdicts'][$k], Promotions::check($p, $ctx), "checkPromotion #{$i}/{$k}");
                $this->assertSame($c['discountCents'][$k], Promotions::discountCentsFor($p, $cents), "discountCentsFor #{$i}/{$k}");
                $this->assertSameAsSource($c['describe'][$k], Promotions::describe($p), "describePromotion #{$i}/{$k}");
            }

            $this->assertSameAsSource($c['resolveDiscount'], Promotions::resolveDiscount($promos, $ctx, $cents), "resolveDiscount #{$i}");
            $this->assertSameAsSource($c['withCode'], Promotions::resolveDiscountWithCode($promos, $ctx, $cents, $code), "resolveDiscountWithCode #{$i}");
            $this->assertSameAsSource($c['evaluate'], Promotions::evaluate($promos, $ctx, $cents, $code), "evaluatePromotions #{$i}");
        }
    }

    #[Test]
    public function angebotspreis_mit_rabatt_fruehstueck_und_kurtaxe_wie_a(): void
    {
        foreach (self::fixture('quote') as $i => $c) {
            $actual = Stay::quote($c['input']);
            $expected = $c['output'];

            // nightPrices: undefined in A (gleichbleibender Preis) -> null
            $expected['nightPrices'] ??= null;

            $this->assertSameAsSource($expected, $actual, "quoteOffer #{$i}");
        }
    }

    #[Test]
    public function stornogebuehr_nichtanreise_und_texte_wie_a(): void
    {
        foreach (self::fixture('cancellation') as $i => $c) {
            $in = $c['input'];
            $policy = $in['policy'];

            $this->assertSameAsSource($c['fee'], Cancellation::calculateFee($in), "calculateCancellationFee #{$i}");
            $this->assertSameAsSource($c['previewNullNight'], Cancellation::preview($policy, $in['totalAmount'], null, $in['checkIn']), "previewCancellation(null) #{$i}");
            $this->assertSameAsSource($c['describe'], Cancellation::describe($policy), "describePolicy #{$i}");
            $this->assertSame($c['freeUntilDate'], Cancellation::freeUntilDate($policy['rules'], $in['checkIn']), "freeUntilDate #{$i}");
            $this->assertSame($c['freeUntilDaysBefore'], Cancellation::freeUntilDaysBefore($policy['rules']), "freeUntilDaysBefore #{$i}");
            $this->assertSameAsSource($c['applicableRule'], Cancellation::applicableRule($policy['rules'], CalendarDate::daysBetween($in['cancelledOn'], $in['checkIn'])), "applicableRule #{$i}");
            $this->assertSameAsSource($c['snapshot'], Cancellation::buildSnapshot($policy, $in['checkIn'], '2026-11-20T10:00:00.000Z'), "buildPolicySnapshot #{$i}");
        }
    }

    #[Test]
    public function zimmerzuteilung_und_verfuegbarkeit_wie_a(): void
    {
        foreach (self::fixture('allocation') as $i => $c) {
            if (isset($c['offersInput'])) {
                ['roomTypes' => $types, 'rooms' => $rooms, 'prices' => $prices, 'persons' => $persons] = $c['offersInput'];
                $this->assertSameAsSource($c['offers'], Availability::offersForOccupancy($types, $rooms, $prices, $persons), "offersForOccupancy #{$i}");
                foreach ([1, 2, 3] as $k => $rt) {
                    $p = max(1, (int) floor($persons) ?: 1);
                    $this->assertSameAsSource($c['bedTypeOptions'][$k], Availability::bedTypeOptions($rooms, $rt, $p), "bedTypeOptions #{$i}/{$rt}");
                }

                continue;
            }

            ['rooms' => $rooms, 'demands' => $demands, 'blocks' => $blocks, 'request' => $request] = $c['input'];

            $this->assertSame($c['available'], Allocation::availableForRequest($rooms, $demands, $blocks, $request), "availableForRequest #{$i}");
            $this->assertSame($c['availableLimited'], Allocation::availableForRequest($rooms, $demands, $blocks, $request, 2), "availableForRequest(limit 2) #{$i}");

            if ($c['assignment'] !== null) {
                $demand = $demands[0];
                foreach ($rooms as $k => $room) {
                    $this->assertSameAsSource($c['assignment'][$k], Allocation::assignmentProblem($room, $demand, $demands, $blocks), "assignmentProblem #{$i}/{$room['id']}");
                }
                $this->assertSame($c['assignable'], array_column(Allocation::assignableRooms($rooms, $demand, $demands, $blocks), 'id'), "assignableRooms #{$i}");
            }

            foreach ($rooms as $k => $room) {
                $this->assertSame($c['dayStatus'][$k], Allocation::dayStatus($room, $c['day'], $demands, $blocks), "dayStatus #{$i}/{$room['id']}");
            }
        }
    }
}
