<?php

namespace App\Domain\Hotel;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use InvalidArgumentException;

/**
 * Reine Bausteine der Buchungsstrecke aus lib/hotel/booking-service.ts:
 * Pruefung der Suchanfrage (parseStayQuery) und Angebotspreis (quoteOffer).
 */
final class Stay
{
    public const MAX_NIGHTS = 60;

    public const MAX_CHILDREN = 6;

    /**
     * parseStayQuery der Quelle.
     *
     * Abweichung: Ein Datum, das es im Kalender nicht gibt (z. B.
     * 2026-02-30), wird hier mit 400 abgewiesen. Die Quelle laesst es durch
     * die erste Pruefung (Date.parse rollt ueber) und scheitert spaeter mit
     * einem Serverfehler (Temporal.PlainDate). Siehe FORTSCHRITT.md.
     *
     * @return array{checkIn: string, checkOut: string, adults: int, children: int, breakfast: bool, promotionCode: ?string}
     */
    public static function parseQuery(array $raw, bool $strictCalendar = true): array
    {
        $checkIn = self::jsString($raw['checkIn'] ?? '');
        $checkOut = self::jsString($raw['checkOut'] ?? '');

        if (! preg_match(CalendarDate::PATTERN, $checkIn) || ! preg_match(CalendarDate::PATTERN, $checkOut)) {
            throw new HttpError(400, 'Bitte Anreise und Abreise angeben.');
        }

        try {
            $nights = CalendarDate::nightsBetween($checkIn, $checkOut);
        } catch (InvalidArgumentException) {
            throw new HttpError(400, 'Die Datumsangaben sind ungültig.');
        }

        if ($strictCalendar && (! CalendarDate::isValid($checkIn) || ! CalendarDate::isValid($checkOut))) {
            throw new HttpError(400, 'Die Datumsangaben sind ungültig.');
        }

        if ($nights < 1) {
            throw new HttpError(400, 'Die Abreise muss nach der Anreise liegen.');
        }
        if ($nights > self::MAX_NIGHTS) {
            throw new HttpError(400, 'Bitte wählen Sie höchstens 60 Nächte.');
        }

        $adults = array_key_exists('adults', $raw) ? Js::toNumber($raw['adults']) : NAN;
        $children = Js::toNumber($raw['children'] ?? 0);

        if (! Js::isInteger($adults) || $adults < 1) {
            throw new HttpError(400, 'Es muss mindestens eine erwachsene Person reisen.');
        }
        if (! Js::isInteger($children) || $children < 0 || $children > self::MAX_CHILDREN) {
            throw new HttpError(400, 'Die Anzahl der Kinder ist ungültig.');
        }

        $code = Promotions::normalizeCode(is_string($raw['promotionCode'] ?? null) ? $raw['promotionCode'] : null);

        if (Js::length($code) > 40) {
            throw new HttpError(400, 'Der Aktionscode ist zu lang.');
        }

        return [
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'adults' => (int) $adults,
            'children' => (int) $children,
            'breakfast' => ($raw['breakfast'] ?? null) === true,
            'promotionCode' => $code === '' ? null : $code,
        ];
    }

    /** String(x) fuer Eingaben aus JSON. */
    private static function jsString(mixed $value): string
    {
        return match (true) {
            is_string($value) => $value,
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value), is_float($value) => Js::numberToString($value),
            $value === null => 'null',
            default => '',
        };
    }

    /**
     * quoteOffer der Quelle: die EINZIGE Stelle, an der ein Aufenthaltspreis
     * entsteht. Buchungsstrecke und Verwaltung rufen sie gleichermassen auf.
     *
     * Reihenfolge: Zimmerpreis -> genau eine Aktion -> Fruehstueck ->
     * Naechtigungsabgabe (je Nacht, nur Erwachsene, nie rabattiert).
     *
     * @param array{
     *   nights: int, pricePerNight?: string, nightPrices?: list<array>, persons: int, adults: int, children: int,
     *   breakfast: bool, breakfastPrice: ?string, promotions: list<array>, roomTypeId: int, ratePlanId: int,
     *   checkIn: string, checkOut: string, bookedOn: string, promotionCode?: ?string
     * } $in
     */
    public static function quote(array $in): array
    {
        $nightPrices = $in['nightPrices'] ?? null;

        $roomsCents = is_array($nightPrices) && $nightPrices !== []
            ? RateCalendar::nightsTotalCents($nightPrices)
            : Money::toCents($in['pricePerNight'] ?? '0') * $in['nights'];

        $resolved = Promotions::resolveDiscountWithCode(
            $in['promotions'],
            [
                'checkIn' => $in['checkIn'],
                'checkOut' => $in['checkOut'],
                'nights' => $in['nights'],
                'bookedOn' => $in['bookedOn'],
                'roomTypeId' => $in['roomTypeId'],
                'ratePlanId' => $in['ratePlanId'],
                'channel' => 'PUBLIC',
            ],
            $roomsCents,
            $in['promotionCode'] ?? null,
        );

        $discount = $resolved['discount'];

        $cityTax = CityTax::calculate(
            CalendarDate::stayNights($in['checkIn'], $in['checkOut']),
            CityTax::taxablePersons(['adults' => $in['adults'], 'children' => $in['children']]),
        );

        $breakfastPrice = $in['breakfastPrice'] ?? null;

        $totals = Pricing::calculateStay([
            'nights' => $in['nights'],
            'pricePerNight' => $in['pricePerNight'] ?? null,
            'nightPrices' => $nightPrices,
            'breakfastPersons' => $in['breakfast'] && $breakfastPrice !== null && $breakfastPrice !== '' ? $in['persons'] : 0,
            'breakfastPricePerPersonNight' => $breakfastPrice ?? '0',
            'discount' => $discount ? ['percent' => $discount['percent'], 'cents' => $discount['cents'], 'name' => $discount['name']] : null,
            'cityTaxTotal' => $cityTax['total'],
        ]);

        return [
            'discount' => $discount,
            'code' => $resolved['code'],
            'totals' => $totals,
            'cityTax' => $cityTax,
            'roomsTotalCents' => $roomsCents,
            'nightPrices' => $nightPrices,
        ];
    }
}
