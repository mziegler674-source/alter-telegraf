<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /api/admin/hotel/einstellungen - Stammdaten (app/api/admin/hotel/einstellungen/route.ts). */
class SettingsController extends Controller
{
    /** new Intl.DateTimeFormat("de-AT", { timeZone }) wirft nicht: IANA-Name (Gross/klein egal) oder UTC/GMT. */
    public static function isValidTimeZone(string $value): bool
    {
        static $known = null;
        $known ??= array_map('strtolower', \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC));

        return in_array(strtolower($value), $known, true) || in_array(strtoupper($value), ['UTC', 'GMT', 'ETC/UTC', 'ETC/GMT'], true);
    }

    private static function parse(array $body): array
    {
        $countryCode = Js::upper(In::requiredText($body, 'countryCode', 'Land', 2));
        if (! preg_match('/^[A-Z]{2}$/', $countryCode)) {
            throw new HttpError(400, 'Land muss ein zweistelliger ISO-Code sein (z. B. AT).');
        }

        $currency = Js::upper(In::requiredText($body, 'currency', 'Währung', 3));
        if (! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new HttpError(400, 'Währung muss ein dreistelliger ISO-Code sein (z. B. EUR).');
        }

        $timezone = In::requiredText($body, 'timezone', 'Zeitzone', 60);
        if (! self::isValidTimeZone($timezone)) {
            throw new HttpError(400, 'Zeitzone ist ungültig (z. B. Europe/Vienna).');
        }

        $email = In::text($body, 'email', 'E-Mail', false, 160);
        if ($email !== null && ! preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u', $email)) {
            throw new HttpError(400, 'E-Mail ist ungültig.');
        }

        // Reihenfolge der Pruefung wie im Objektliteral der Quelle: Land,
        // Waehrung, Zeitzone, E-Mail stehen VOR dem Literal; danach dessen Felder.
        return [
            'name' => In::requiredText($body, 'name', 'Name', 120),
            'slug' => In::slug($body, 'slug', 'Slug'),
            'legal_name' => In::text($body, 'legalName', 'Rechtlicher Name', false, 160),
            'vat_id' => In::text($body, 'vatId', 'UID/VAT-ID', false, 30),
            'street' => In::requiredText($body, 'street', 'Adresse', 160),
            'postal_code' => In::requiredText($body, 'postalCode', 'PLZ', 12),
            'city' => In::requiredText($body, 'city', 'Ort', 80),
            'country_code' => $countryCode,
            'phone' => In::text($body, 'phone', 'Telefon', false, 40),
            'fax' => In::text($body, 'fax', 'Fax', false, 40),
            'email' => $email,
            'timezone' => $timezone,
            'currency' => $currency,
            'check_in_from' => In::time($body, 'checkInFrom', 'Check-in ab'),
            'check_out_until' => In::time($body, 'checkOutUntil', 'Check-out bis'),
            'reception_from' => In::time($body, 'receptionFrom', 'Rezeption von'),
            'reception_until' => In::time($body, 'receptionUntil', 'Rezeption bis'),
        ];
    }

    public function show(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);

        return response()->json(['hotel' => ApiRow::of(HotelAdmin::hotel())], 200, [], JSON_UNESCAPED_UNICODE);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);

        $data = self::parse(In::body($request));
        $existing = HotelAdmin::hotel();

        if ($existing) {
            Hotel::query()->whereKey($existing->id)->toBase()->update($data + ['updated_at' => HotelAdmin::now()]);
        } else {
            Hotel::query()->create($data);
        }

        return response()->json(['hotel' => ApiRow::of(HotelAdmin::hotel()), 'created' => ! $existing], 200, [], JSON_UNESCAPED_UNICODE);
    }
}
