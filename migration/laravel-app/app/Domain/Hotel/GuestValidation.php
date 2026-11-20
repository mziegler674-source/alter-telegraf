<?php

namespace App\Domain\Hotel;

use App\Domain\Support\Js;

/**
 * Pruefung der Gastangaben - uebertragen aus lib/hotel/guest-validation.ts.
 * Verbindlich ist diese serverseitige Pruefung. Grundhaltung der Quelle:
 * lieber eine ungewoehnliche, aber echte Eingabe annehmen als eine echte
 * abweisen.
 */
final class GuestValidation
{
    public const MAX = ['name' => 80, 'email' => 160, 'phone' => 40, 'street' => 160, 'postalCode' => 16, 'city' => 80, 'message' => 1000];

    public const REQUIRED_PUBLIC = ['email' => true, 'phone' => true, 'street' => true, 'postalCode' => true, 'city' => true, 'countryCode' => true];

    public const REQUIRED_OPERATOR = ['email' => false, 'phone' => false, 'street' => false, 'postalCode' => false, 'city' => false, 'countryCode' => false];

    public const FIELD_ORDER = ['firstName', 'lastName', 'email', 'phone', 'street', 'postalCode', 'city', 'countryCode', 'message'];

    // JavaScript /\d/u ist nur ASCII.
    private const DIGIT = '/[0-9]/';

    private const NAME_ALLOWED = "/^[\\p{L}\\p{M}][\\p{L}\\p{M} '’\\-.]*$/u";

    private const LETTER = '/\p{L}/u';

    public static function checkName(?string $value, string $label): ?string
    {
        $text = Js::squash($value);

        if ($text === '') {
            return "{$label} ist erforderlich.";
        }
        if (Js::length($text) > self::MAX['name']) {
            return "{$label} darf höchstens ".self::MAX['name'].' Zeichen haben.';
        }
        if (preg_match(self::DIGIT, $text)) {
            return "{$label} darf keine Zahlen enthalten.";
        }
        if (! preg_match(self::NAME_ALLOWED, $text)) {
            return "{$label} enthält unerlaubte Zeichen. Erlaubt sind Buchstaben, Bindestrich und Apostroph.";
        }
        if (! preg_match(self::LETTER, $text)) {
            return "Bitte {$label} angeben.";
        }

        return null;
    }

    public static function checkEmail(?string $value): ?string
    {
        $text = Js::trim($value);

        if ($text === '') {
            return 'Die E-Mail-Adresse ist erforderlich.';
        }
        if (Js::length($text) > self::MAX['email']) {
            return 'Die E-Mail-Adresse darf höchstens '.self::MAX['email'].' Zeichen haben.';
        }
        if (Js::hasWhitespace($text)) {
            return 'Die E-Mail-Adresse darf keine Leerzeichen enthalten.';
        }
        $ws = Js::WS;
        if (! preg_match("/^[^{$ws}@]+@[^{$ws}@]+\\.[^{$ws}@]{2,}$/u", $text)) {
            return 'Bitte eine gültige E-Mail-Adresse angeben, z. B. name@beispiel.at.';
        }

        return null;
    }

    /** Einheitliches Format, wenn moeglich international (+43...). Keine Erreichbarkeitspruefung. */
    public static function normalisePhone(?string $value, ?string $countryCode = null): string
    {
        $raw = Js::trim($value);

        if ($raw === '') {
            return '';
        }

        $withPlus = (string) preg_replace('/^00/', '+', $raw);
        $digits = (string) preg_replace('/[^0-9+]/', '', $withPlus);

        if (str_starts_with($digits, '+')) {
            return '+'.preg_replace('/[^0-9]/', '', substr($digits, 1));
        }

        $prefixes = ['AT' => '43', 'DE' => '49', 'CH' => '41', 'IT' => '39', 'LI' => '423'];
        $prefix = $prefixes[Js::upper(Js::trim($countryCode))] ?? null;

        if ($prefix !== null && str_starts_with($digits, '0')) {
            return '+'.$prefix.substr($digits, 1);
        }

        return $digits;
    }

    public static function checkPhone(?string $value, ?string $countryCode = null): ?string
    {
        $raw = Js::trim($value);

        if ($raw === '') {
            return 'Die Telefonnummer ist erforderlich.';
        }
        if (Js::length($raw) > self::MAX['phone']) {
            return 'Die Telefonnummer darf höchstens '.self::MAX['phone'].' Zeichen haben.';
        }
        if (! preg_match('#^[+0-9 ()/.-]+$#', $raw)) {
            return 'Die Telefonnummer darf nur Ziffern, Leerzeichen und die Zeichen + ( ) / - . enthalten.';
        }

        $normalised = self::normalisePhone($raw, $countryCode);
        $digits = (string) preg_replace('/[^0-9]/', '', $normalised);

        if (strlen($digits) < 6) {
            return 'Die Telefonnummer ist zu kurz.';
        }
        if (strlen($digits) > 15) {
            return 'Die Telefonnummer ist zu lang.';
        }
        if (! str_starts_with($normalised, '+')) {
            return 'Bitte die Nummer mit Ländervorwahl angeben, z. B. +43 664 1234567.';
        }

        return null;
    }

    public static function checkStreet(?string $value): ?string
    {
        $text = Js::squash($value);

        if ($text === '') {
            return 'Straße und Hausnummer sind erforderlich.';
        }
        if (Js::length($text) < 3) {
            return 'Bitte Straße und Hausnummer vollständig angeben.';
        }
        if (Js::length($text) > self::MAX['street']) {
            return 'Die Angabe darf höchstens '.self::MAX['street'].' Zeichen haben.';
        }
        if (preg_match('/[<>{}\[\]\\\\|~^`]/', $text)) {
            return 'Die Adresse enthält unerlaubte Zeichen.';
        }
        if (! preg_match(self::LETTER, $text)) {
            return 'Bitte eine Straße angeben.';
        }

        return null;
    }

    public static function checkCity(?string $value): ?string
    {
        $text = Js::squash($value);

        if ($text === '') {
            return 'Der Ort ist erforderlich.';
        }
        if (Js::length($text) > self::MAX['city']) {
            return 'Der Ort darf höchstens '.self::MAX['city'].' Zeichen haben.';
        }
        if (! preg_match(self::LETTER, $text)) {
            return 'Bitte einen Ortsnamen angeben.';
        }

        return null;
    }

    public static function checkCountry(?string $value): ?string
    {
        $text = Js::trim($value);

        if ($text === '') {
            return 'Bitte ein Land auswählen.';
        }
        if (! Countries::isCode($text)) {
            return 'Das Land muss ein zweistelliger Ländercode sein, z. B. AT.';
        }

        return null;
    }

    public static function checkPostalCode(?string $value, ?string $countryCode): ?string
    {
        $text = Js::squash($value);
        $country = Countries::find($countryCode);

        if ($text === '') {
            return ! empty($country['withoutPostalCode']) ? null : 'Die Postleitzahl ist erforderlich.';
        }
        if (Js::length($text) > self::MAX['postalCode']) {
            return 'Die Postleitzahl darf höchstens '.self::MAX['postalCode'].' Zeichen haben.';
        }
        if (! preg_match('/^[A-Za-z0-9 -]+$/', $text)) {
            return 'Die Postleitzahl darf nur Ziffern, Buchstaben, Leerzeichen und Bindestriche enthalten.';
        }
        if (isset($country['postalPattern']) && ! preg_match($country['postalPattern'], $text)) {
            return isset($country['postalExample'])
                ? "Für {$country['name']} wird eine Postleitzahl wie {$country['postalExample']} erwartet."
                : "Die Postleitzahl passt nicht zum Format von {$country['name']}.";
        }

        return null;
    }

    public static function checkMessage(?string $value): ?string
    {
        return Js::length(Js::trim($value)) > self::MAX['message']
            ? 'Die Bemerkung darf höchstens '.self::MAX['message'].' Zeichen haben.'
            : null;
    }

    private static function blank(?string $value): bool
    {
        return Js::squash($value) === '';
    }

    /**
     * Fehler je Feld (Schluessel in fester Reihenfolge wie in der Quelle).
     *
     * @param  array<string, ?string>  $in
     * @return array<string, string>
     */
    public static function validate(array $in, array $required = self::REQUIRED_PUBLIC): array
    {
        $errors = [];
        $v = fn (string $k) => isset($in[$k]) && is_string($in[$k]) ? $in[$k] : null;

        if ($e = self::checkName($v('firstName'), 'Der Vorname')) {
            $errors['firstName'] = $e;
        }
        if ($e = self::checkName($v('lastName'), 'Der Nachname')) {
            $errors['lastName'] = $e;
        }

        $check = fn (string $field) => ($required[$field] ?? true) !== false || ! self::blank($v($field));

        if ($check('email') && ($e = self::checkEmail($v('email')))) {
            $errors['email'] = $e;
        }
        if ($check('countryCode') && ($e = self::checkCountry($v('countryCode')))) {
            $errors['countryCode'] = $e;
        }
        if ($check('phone') && ($e = self::checkPhone($v('phone'), $v('countryCode')))) {
            $errors['phone'] = $e;
        }
        if ($check('street') && ($e = self::checkStreet($v('street')))) {
            $errors['street'] = $e;
        }
        if ($check('postalCode') && ($e = self::checkPostalCode($v('postalCode'), $v('countryCode')))) {
            $errors['postalCode'] = $e;
        }
        if ($check('city') && ($e = self::checkCity($v('city')))) {
            $errors['city'] = $e;
        }
        if ($e = self::checkMessage($v('message'))) {
            $errors['message'] = $e;
        }

        return $errors;
    }

    /** @return array{field: string, message: string}|null */
    public static function firstError(array $errors): ?array
    {
        foreach (self::FIELD_ORDER as $field) {
            if (! empty($errors[$field])) {
                return ['field' => $field, 'message' => $errors[$field]];
            }
        }

        return null;
    }

    /** Bereinigte Angaben. Setzt voraus, dass validate() keine Fehler meldet. */
    public static function clean(array $in): array
    {
        $v = fn (string $k) => isset($in[$k]) && is_string($in[$k]) ? $in[$k] : null;
        $country = Js::upper(Js::trim($v('countryCode')));
        $message = Js::trim($v('message'));

        return [
            'firstName' => Js::squash($v('firstName')),
            'lastName' => Js::squash($v('lastName')),
            'email' => Js::lower(Js::trim($v('email'))),
            'phone' => self::normalisePhone($v('phone'), $country),
            'street' => Js::squash($v('street')),
            'postalCode' => Js::upper(Js::squash($v('postalCode'))),
            'city' => Js::squash($v('city')),
            'countryCode' => $country,
            'message' => $message === '' ? null : $message,
        ];
    }
}
