<?php

namespace App\Domain\Mail;

use App\Domain\Support\Js;
use App\Domain\Support\Money;

/**
 * Vorlagen der E-Mails - nach lib/mail/templates/hotel-booking.ts und
 * lib/mail/templates/restaurant-reservation.ts der Quelle. Ohne Datenbank
 * und ohne Umgebung: nur Form. Alle Werte kommen aus den uebergebenen Daten.
 */
final class MailTemplates
{
    private const EYEBROW = 'Alter Telegraf · Hendl-Eck';

    private static function geld(string $amount, string $currency): string
    {
        $text = Money::format($amount);

        return $currency !== '' && $currency !== 'EUR' ? "{$text} ({$currency})" : $text;
    }

    private static function naechte(int|float $count): string
    {
        return $count == 1 ? '1 Nacht' : Js::toJsString($count).' Nächte';
    }

    private static function personen(int|float $count): string
    {
        return $count == 1 ? '1 Person' : Js::toJsString($count).' Personen';
    }

    /** @param array $data HotelBookingMailData */
    public static function hotelBookingConfirmation(array $data): array
    {
        $hotel = $data['hotel'];
        $currency = (string) $data['currency'];
        $gastName = $data['guest']['firstName'].' '.$data['guest']['lastName'];

        $rows = [
            ['label' => 'Buchungsnummer', 'value' => $data['bookingNumber'], 'strong' => true],
            ['label' => 'Gast', 'value' => $gastName],
            ['label' => 'Anreise', 'value' => MailLayout::formatDateLong($data['checkIn'])],
            ['label' => 'Abreise', 'value' => MailLayout::formatDateLong($data['checkOut'])],
            ['label' => 'Nächte', 'value' => self::naechte($data['nights'])],
            ['label' => 'Erwachsene', 'value' => self::personen($data['adults'])],
            ['label' => 'Kinder', 'value' => Js::toJsString($data['children'])],
            ['label' => 'Zimmerkategorie', 'value' => $data['roomTypeName']],
        ];
        if (Js::truthy($data['bedTypeLabel'] ?? null)) {
            $rows[] = ['label' => 'Bettvariante', 'value' => $data['bedTypeLabel']];
        }
        $rows[] = ['label' => 'Frühstück', 'value' => $data['breakfast'] ? 'ja' : 'nein'];

        $rates = $data['cityTaxRates'] ?? [];
        $sections = [
            ['title' => 'Ihr Aufenthalt', 'rows' => $rows],
            ['title' => 'Preis', 'rows' => [
                ['label' => 'Zimmerpreis ('.self::naechte($data['nights']).')', 'value' => self::geld($data['roomsTotal'], $currency)],
                ['label' => 'Frühstück', 'value' => self::geld($data['breakfastTotal'], $currency)],
                ['label' => 'Rabatt', 'value' => '− '.self::geld($data['discountTotal'], $currency)],
                [
                    'label' => count($rates) > 0
                        ? 'Nächtigungsabgabe ('.implode(' / ', array_map(fn ($s) => self::geld($s, $currency), $rates)).' pro Person und Nacht)'
                        : 'Nächtigungsabgabe',
                    'value' => self::geld($data['cityTaxTotal'] ?? '0.00', $currency),
                ],
                ['label' => 'Gesamtbetrag', 'value' => self::geld($data['totalAmount'], $currency), 'strong' => true],
            ]],
        ];

        $ankunft = [];
        if (Js::truthy($hotel['checkInFrom'] ?? null)) {
            $ankunft[] = "Anreise ab {$hotel['checkInFrom']} Uhr";
        }
        if (Js::truthy($hotel['checkOutUntil'] ?? null)) {
            $ankunft[] = "Abreise bis {$hotel['checkOutUntil']} Uhr";
        }
        if ($ankunft !== []) {
            $sections[] = ['title' => 'An- und Abreise', 'bullets' => $ankunft];
        }

        if ($data['cancellation']) {
            $sections[] = ['title' => 'Stornobedingungen ('.$data['cancellation']['name'].')', 'bullets' => $data['cancellation']['text']];
        }

        if (Js::truthy($data['guestMessage'] ?? null)) {
            $sections[] = ['title' => 'Ihre Anmerkung', 'paragraphs' => [$data['guestMessage']]];
        }

        $notes = [$data['cardGuarantee']
            ? 'Ihre Kreditkarte ist als Garantie hinterlegt. Es wurde nichts abgebucht. Eine Belastung erfolgt ausschließlich nach den oben genannten Stornobedingungen.'
            : 'Die Zahlung erfolgt vor Ort im Hotel. Vorab ist keine Zahlung nötig, der Gesamtbetrag beträgt '.self::geld($data['totalAmount'], $currency).'.'];

        $ort = implode(' ', array_values(array_filter([$hotel['postalCode'] ?? null, $hotel['city'] ?? null], fn ($v) => Js::truthy($v))));
        $adresse = [];
        foreach ([$hotel['street'] ?? null, $ort] as $line) {
            if (is_string($line) && Js::trim($line) !== '') {
                $adresse[] = Js::trim($line);
            }
        }

        return MailLayout::render([
            'subject' => "Buchungsbestätigung {$data['bookingNumber']} – {$hotel['name']}",
            'preheader' => MailLayout::formatDateLong($data['checkIn']).' bis '.MailLayout::formatDateLong($data['checkOut']).', '.$data['roomTypeName'],
            'eyebrow' => self::EYEBROW,
            'heading' => 'Ihre Buchung ist bestätigt',
            'lead' => [
                "Guten Tag {$gastName},",
                "vielen Dank für Ihre Buchung im {$hotel['name']}. Wir haben Ihren Aufenthalt verbindlich bestätigt und freuen uns auf Ihren Besuch.",
            ],
            'sections' => $sections,
            'notes' => $notes,
            'closing' => [
                'Haben Sie Fragen oder möchten Sie etwas ändern? Antworten Sie einfach auf diese E-Mail oder rufen Sie uns an.',
                'Herzliche Grüße aus Graz',
            ],
            'footer' => [
                'title' => $hotel['name'],
                'lines' => $adresse,
                'phone' => $hotel['phone'] ?? null,
                'email' => $hotel['email'] ?? null,
                'note' => "Diese Bestätigung bezieht sich auf Buchung {$data['bookingNumber']}.",
            ],
        ]);
    }

    private static function kontaktZeilen(): array
    {
        $c = MailLayout::BUSINESS_CONTACT;

        return [$c['street'], $c['postalCode'].' '.$c['city']];
    }

    /** @param array $data RestaurantReservationMailData; $variant RECEIVED|CONFIRMED */
    public static function restaurantReservation(array $data, string $variant): array
    {
        $name = $data['firstName'].' '.$data['lastName'];
        $ok = $variant === 'CONFIRMED';
        $datum = MailLayout::formatDateLong($data['date']);

        $sections = [[
            'title' => 'Ihre Angaben',
            'rows' => [
                ['label' => 'Name', 'value' => $name],
                ['label' => 'Datum', 'value' => $datum],
                ['label' => 'Uhrzeit', 'value' => "{$data['time']} Uhr", 'strong' => true],
                ['label' => 'Personen', 'value' => self::personen($data['guests'])],
                ['label' => 'Telefon', 'value' => $data['phone']],
                ['label' => 'E-Mail', 'value' => $data['email']],
            ],
        ]];

        if (Js::truthy($data['message'] ?? null)) {
            $sections[] = ['title' => 'Ihre Nachricht', 'paragraphs' => [$data['message']]];
        }

        $notes = $ok
            ? ['Ihr Tisch ist für '.self::personen($data['guests'])." am {$datum} um {$data['time']} Uhr reserviert. Wir halten ihn für Sie bereit."]
            : ['Dies ist zunächst eine Reservierungsanfrage. Verbindlich wird sie mit unserer Bestätigung, die wir Ihnen so schnell wie möglich schicken.'];

        return MailLayout::render([
            'subject' => $ok
                ? "Reservierung bestätigt – {$datum}, {$data['time']} Uhr"
                : "Reservierungsanfrage eingegangen – {$datum}, {$data['time']} Uhr",
            'preheader' => "{$datum} um {$data['time']} Uhr, ".self::personen($data['guests']),
            'eyebrow' => self::EYEBROW,
            'heading' => $ok ? 'Ihr Tisch ist reserviert' : 'Ihre Anfrage ist angekommen',
            'lead' => [
                "Guten Tag {$name},",
                $ok
                    ? "wir freuen uns, Ihre Reservierung im {$data['restaurantName']} zu bestätigen."
                    : "vielen Dank für Ihre Reservierungsanfrage im {$data['restaurantName']}.",
            ],
            'sections' => $sections,
            'notes' => $notes,
            'closing' => [
                'Sollten sich Ihre Pläne ändern, geben Sie uns einfach telefonisch Bescheid.',
                'Herzliche Grüße aus Graz',
            ],
            'footer' => [
                'title' => $data['restaurantName'],
                'lines' => self::kontaktZeilen(),
                'phone' => MailLayout::BUSINESS_CONTACT['phone'],
            ],
        ]);
    }

    public static function restaurantOperatorNotice(array $data): array
    {
        $datum = MailLayout::formatDateLong($data['date']);
        $sections = [
            ['title' => 'Reservierung', 'rows' => [
                ['label' => 'Datum', 'value' => $datum],
                ['label' => 'Uhrzeit', 'value' => "{$data['time']} Uhr", 'strong' => true],
                ['label' => 'Personen', 'value' => self::personen($data['guests'])],
            ]],
            ['title' => 'Gast', 'rows' => [
                ['label' => 'Name', 'value' => $data['firstName'].' '.$data['lastName']],
                ['label' => 'Telefon', 'value' => $data['phone']],
                ['label' => 'E-Mail', 'value' => $data['email']],
            ]],
        ];

        if (Js::truthy($data['message'] ?? null)) {
            $sections[] = ['title' => 'Nachricht', 'paragraphs' => [$data['message']]];
        }

        return MailLayout::render([
            'subject' => "Neue Reservierungsanfrage – {$datum} um {$data['time']} Uhr",
            'preheader' => self::personen($data['guests']).", {$data['firstName']} {$data['lastName']}",
            'eyebrow' => self::EYEBROW,
            'heading' => 'Neue Reservierungsanfrage',
            'lead' => ['Über die Website ist eine neue Tischreservierung eingegangen.'],
            'sections' => $sections,
            'closing' => ['Die Anfrage liegt in der Verwaltung unter „Reservierungen“ zur Bestätigung bereit.'],
            'footer' => [
                'title' => $data['restaurantName'],
                'lines' => self::kontaktZeilen(),
                'phone' => MailLayout::BUSINESS_CONTACT['phone'],
                'note' => 'Automatische Nachricht der Website.',
            ],
        ]);
    }
}
