<?php

namespace Tests\Unit\Parity;

use App\Domain\Hotel\CityTax;
use App\Domain\Hotel\Consent;
use App\Domain\Hotel\GuestValidation;
use App\Domain\Hotel\RateCalendar;
use App\Domain\Hotel\Stay;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Money;
use PHPUnit\Framework\Attributes\Test;

/**
 * Geld, Datum, Kurtaxe, Tagespreise, Zustimmung, Gastangaben, Suchanfrage.
 */
class CoreParityTest extends ParityTestCase
{
    #[Test]
    public function geld_parsen_und_darstellen_wie_a(): void
    {
        foreach (self::fixture('money') as $i => $c) {
            if (array_key_exists('input', $c)) {
                $this->assertSame($c['formatMoney'], Money::format($c['input']), "formatMoney #{$i} ".json_encode($c['input']));
                $this->assertSame($c['formatAmount'], Money::formatAmount($c['input']), "formatAmount #{$i}");
                $this->assertSame($c['formatMoneyDelta'], Money::formatDelta($c['input']), "formatMoneyDelta #{$i}");
            } elseif (array_key_exists('cents', $c)) {
                $this->assertSame($c['formatMoneyCents'], Money::formatCents($c['cents']), "formatMoneyCents #{$i}");
                $this->assertSame($c['fromCents'], Money::fromCents($c['cents']), "fromCents #{$i}");
            } elseif (array_key_exists('percent', $c)) {
                $this->assertSame($c['formatPercent'], Money::formatPercent($c['percent']), "formatPercent #{$i} {$c['percent']}");
            } else {
                $actual = self::capture(fn () => Money::toCents($c['toCentsInput']));
                $this->assertSame($c['toCents']['ok'], $actual['ok'], "toCents ok #{$i} ".json_encode($c['toCentsInput']));
                if ($actual['ok']) {
                    $this->assertSame($c['toCents']['value'], $actual['value'], "toCents #{$i}");
                }
            }
        }
    }

    #[Test]
    public function datumsrechnung_wie_a(): void
    {
        foreach (self::fixture('dates') as $i => $c) {
            $this->assertSame($c['nightsBetween'], CalendarDate::nightsBetween($c['a'], $c['b']), "nightsBetween #{$i}");
            $this->assertSame($c['daysBetween'], CalendarDate::daysBetween($c['a'], $c['b']), "daysBetween #{$i}");
            $this->assertSame($c['nextDate'], CalendarDate::next($c['a']), "nextDate #{$i}");
            $this->assertSame($c['weekdayOf'], CalendarDate::weekday($c['a']), "weekdayOf #{$i}");
            $this->assertSameAsSource($c['stayNights']['value'] ?? null, self::capture(fn () => CalendarDate::stayNights($c['a'], $c['b']))['value'] ?? null, "stayNights #{$i}");
        }
    }

    #[Test]
    public function kurtaxe_wie_a(): void
    {
        foreach (self::fixture('city-tax') as $i => $c) {
            if (isset($c['input'])) {
                $this->assertSameAsSource($c['output'], CityTax::calculate($c['input']['nights'], $c['input']['persons']), "calculateCityTax #{$i}");
            } elseif (isset($c['taxablePersons'])) {
                $this->assertSameAsSource($c['output'], CityTax::taxablePersons($c['taxablePersons']), "taxablePersons #{$i}");
            } else {
                $this->assertSame($c['output'], CityTax::rateForNight($c['rateForNight']), "rateForNight #{$i}");
            }
        }
    }

    #[Test]
    public function preis_je_nacht_wie_a(): void
    {
        foreach (self::fixture('rate-calendar') as $i => $c) {
            $in = $c['input'];
            $resolved = RateCalendar::resolveNightPrices($in['nights'], $in['rows'], $in['roomTypeId'], $in['occupancy']);

            $this->assertSameAsSource($c['output'], $resolved, "resolveNightPrices #{$i}");
            $this->assertSameAsSource($c['span'], $resolved !== null ? RateCalendar::priceSpan($resolved) : ($in['nights'] === [] ? RateCalendar::priceSpan([]) : null), "priceSpan #{$i}");
        }
    }

    #[Test]
    public function zustimmungsnachweis_wie_a(): void
    {
        foreach (self::fixture('consent') as $i => $c) {
            $this->assertSame($c['hash'], Consent::hashPolicyText($c['shownText']), "hash #{$i}");
            $this->assertSameAsSource($c['record'], Consent::buildRecord(
                $c['acceptedTerms'], $c['acceptedPrivacy'], 'STANDARD', 1, $c['shownText'], $c['clientHash'], '2026-11-20T10:00:00.000Z',
            ), "record #{$i}");
        }
    }

    #[Test]
    public function gastangaben_pruefen_und_bereinigen_wie_a(): void
    {
        foreach (self::fixture('guest') as $i => $c) {
            $label = "#{$i} ".json_encode($c['input'], JSON_UNESCAPED_UNICODE);

            $this->assertSameAsSource($c['public'], GuestValidation::validate($c['input']), "validate public {$label}");
            $this->assertSameAsSource($c['operator'], GuestValidation::validate($c['input'], GuestValidation::REQUIRED_OPERATOR), "validate operator {$label}");
            $this->assertSameAsSource($c['first'], GuestValidation::firstError(GuestValidation::validate($c['input'])), "firstError {$label}");
            $this->assertSameAsSource($c['clean'], GuestValidation::clean($c['input']), "clean {$label}");
            $this->assertSame($c['phone'], GuestValidation::normalisePhone($c['input']['phone'], $c['input']['countryCode']), "phone {$label}");
        }
    }

    #[Test]
    public function suchanfrage_pruefen_wie_a(): void
    {
        foreach (self::fixture('stay-query') as $i => $c) {
            // strictCalendar=false: genau das Verhalten der Quelle. Die
            // zusaetzliche Kalenderpruefung testet StayQueryTest.
            $actual = self::capture(fn () => Stay::parseQuery($c['raw'], strictCalendar: false));

            $this->assertSameAsSource($c['result'], $actual, "parseStayQuery #{$i} ".json_encode($c['raw']));
        }
    }
}
