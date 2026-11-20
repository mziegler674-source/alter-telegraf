<?php

namespace App\Domain\Hotel;

/**
 * Laender fuer die Gastadresse - uebertragen aus lib/hotel/countries.ts.
 * Gespeichert wird der zweistellige Code (ISO 3166-1 alpha-2). PLZ-Muster
 * nur dort, wo das Format eindeutig ist.
 */
final class Countries
{
    /** @var list<array{code: string, name: string, postalPattern?: string, postalExample?: string, withoutPostalCode?: bool}> */
    public const LIST = [
        ['code' => 'AT', 'name' => 'Österreich', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '8010'],
        ['code' => 'DE', 'name' => 'Deutschland', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '80331'],
        ['code' => 'CH', 'name' => 'Schweiz', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '8001'],
        ['code' => 'IT', 'name' => 'Italien', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '39100'],
        ['code' => 'BE', 'name' => 'Belgien', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '1000'],
        ['code' => 'BG', 'name' => 'Bulgarien', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '1000'],
        ['code' => 'DK', 'name' => 'Dänemark', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '1050'],
        ['code' => 'EE', 'name' => 'Estland', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '10111'],
        ['code' => 'FI', 'name' => 'Finnland', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '00100'],
        ['code' => 'FR', 'name' => 'Frankreich', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '75001'],
        ['code' => 'GR', 'name' => 'Griechenland', 'postalPattern' => '/^\d{3} ?\d{2}$/', 'postalExample' => '104 31'],
        ['code' => 'IE', 'name' => 'Irland'],
        ['code' => 'HR', 'name' => 'Kroatien', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '10000'],
        ['code' => 'LV', 'name' => 'Lettland'],
        ['code' => 'LI', 'name' => 'Liechtenstein', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '9490'],
        ['code' => 'LT', 'name' => 'Litauen', 'postalPattern' => '/^(LT-)?\d{5}$/', 'postalExample' => '01100'],
        ['code' => 'LU', 'name' => 'Luxemburg', 'postalPattern' => '/^(L-)?\d{4}$/', 'postalExample' => '1111'],
        ['code' => 'NL', 'name' => 'Niederlande', 'postalPattern' => '/^\d{4} ?[A-Za-z]{2}$/', 'postalExample' => '1012 AB'],
        ['code' => 'NO', 'name' => 'Norwegen', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '0150'],
        ['code' => 'PL', 'name' => 'Polen', 'postalPattern' => '/^\d{2}-?\d{3}$/', 'postalExample' => '00-001'],
        ['code' => 'PT', 'name' => 'Portugal', 'postalPattern' => '/^\d{4}-?\d{3}$/', 'postalExample' => '1000-001'],
        ['code' => 'RO', 'name' => 'Rumänien', 'postalPattern' => '/^\d{6}$/', 'postalExample' => '010011'],
        ['code' => 'SE', 'name' => 'Schweden', 'postalPattern' => '/^\d{3} ?\d{2}$/', 'postalExample' => '111 20'],
        ['code' => 'RS', 'name' => 'Serbien'],
        ['code' => 'SK', 'name' => 'Slowakei', 'postalPattern' => '/^\d{3} ?\d{2}$/', 'postalExample' => '811 01'],
        ['code' => 'SI', 'name' => 'Slowenien', 'postalPattern' => '/^(SI-)?\d{4}$/', 'postalExample' => '1000'],
        ['code' => 'ES', 'name' => 'Spanien', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '28001'],
        ['code' => 'CZ', 'name' => 'Tschechien', 'postalPattern' => '/^\d{3} ?\d{2}$/', 'postalExample' => '110 00'],
        ['code' => 'TR', 'name' => 'Türkei', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '34000'],
        ['code' => 'HU', 'name' => 'Ungarn', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '1051'],
        ['code' => 'GB', 'name' => 'Vereinigtes Königreich'],
        ['code' => 'UA', 'name' => 'Ukraine', 'postalPattern' => '/^\d{5}$/', 'postalExample' => '01001'],
        ['code' => 'US', 'name' => 'Vereinigte Staaten', 'postalPattern' => '/^\d{5}(-\d{4})?$/', 'postalExample' => '10001'],
        ['code' => 'CA', 'name' => 'Kanada'],
        ['code' => 'AU', 'name' => 'Australien', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '2000'],
        ['code' => 'NZ', 'name' => 'Neuseeland', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '6011'],
        ['code' => 'JP', 'name' => 'Japan', 'postalPattern' => '/^\d{3}-?\d{4}$/', 'postalExample' => '100-0001'],
        ['code' => 'CN', 'name' => 'China', 'postalPattern' => '/^\d{6}$/', 'postalExample' => '100000'],
        ['code' => 'IL', 'name' => 'Israel'],
        ['code' => 'AE', 'name' => 'Vereinigte Arabische Emirate', 'withoutPostalCode' => true],
        ['code' => 'HK', 'name' => 'Hongkong', 'withoutPostalCode' => true],
        ['code' => 'ZA', 'name' => 'Südafrika', 'postalPattern' => '/^\d{4}$/', 'postalExample' => '0001'],
        ['code' => 'BR', 'name' => 'Brasilien', 'postalPattern' => '/^\d{5}-?\d{3}$/', 'postalExample' => '01000-000'],
    ];

    public static function find(?string $code): ?array
    {
        if ($code === null || $code === '') {
            return null;
        }

        $wanted = strtoupper(trim($code));

        foreach (self::LIST as $country) {
            if ($country['code'] === $wanted) {
                return $country;
            }
        }

        return null;
    }

    public static function name(?string $code): ?string
    {
        return self::find($code)['name'] ?? ($code ? strtoupper($code) : null);
    }

    /** Formal ein Laendercode? Auch Laender ausserhalb der Liste. */
    public static function isCode(?string $code): bool
    {
        return is_string($code) && preg_match('/^[A-Za-z]{2}$/', trim($code)) === 1;
    }
}
