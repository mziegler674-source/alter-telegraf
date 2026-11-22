<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Availability;
use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Guest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/gaeste - Gaestestammdaten (app/api/admin/hotel/gaeste/route.ts).
 * Schreibt ausschliesslich in guests, niemals in Buchungen. Dubletten werden
 * nur angezeigt, nie automatisch zusammengefuehrt.
 */
class GuestsController extends Controller
{
    private const PER_PAGE = 25;

    private const UMSATZ_STATUS = ['CONFIRMED', 'CHECKED_IN', 'CHECKED_OUT'];

    private static function phoneKey(?string $phone): string
    {
        $digits = (string) preg_replace('/[^0-9]/', '', (string) $phone);

        return strlen($digits) >= 6 ? substr($digits, -9) : '';
    }

    private static function readOptionalDate(array $body, string $key, string $label): ?string
    {
        $raw = $body[$key] ?? null;
        if ($raw === null || Js::trim(Js::toJsString($raw)) === '') {
            return null;
        }

        $value = Js::trim(Js::toJsString($raw));
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new HttpError(400, "{$label} muss im Format JJJJ-MM-TT angegeben werden.");
        }
        if (! CalendarDate::isValid($value)) {
            throw new HttpError(400, "{$label} ist kein gültiges Datum.");
        }

        return $value;
    }

    private static function fields(array $body): array
    {
        $country = In::text($body, 'countryCode', 'Land', false, 2);
        if ($country !== null && ! preg_match('/^[A-Za-z]{2}$/', $country)) {
            throw new HttpError(400, 'Das Land muss ein zweistelliger Ländercode sein, z. B. AT.');
        }

        $first = In::requiredText($body, 'firstName', 'Vorname', 80);
        $last = In::requiredText($body, 'lastName', 'Nachname', 80);

        $email = In::text($body, 'email', 'E-Mail', false, 160);
        if ($email !== null && ! preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/u', $email)) {
            throw new HttpError(400, 'Bitte eine gültige E-Mail-Adresse angeben.');
        }

        return [
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email !== null ? Js::lower($email) : null,
            'phone' => In::text($body, 'phone', 'Telefon', false, 40),
            'street' => In::text($body, 'street', 'Straße', false, 160),
            'postal_code' => In::text($body, 'postalCode', 'PLZ', false, 12),
            'city' => In::text($body, 'city', 'Ort', false, 80),
            'country_code' => $country !== null ? Js::upper($country) : null,
            'birth_date' => self::readOptionalDate($body, 'birthDate', 'Geburtsdatum'),
            'nationality' => In::text($body, 'nationality', 'Staatsangehörigkeit', false, 80),
            'id_document_type' => In::text($body, 'idDocumentType', 'Ausweisart', false, 40),
            'id_document_no' => In::text($body, 'idDocumentNo', 'Ausweisnummer', false, 60),
            'notes' => In::text($body, 'notes', 'Notiz', false, 2000),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $today = RateCalendarController::today($hotel);

        $guests = Guest::query()->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get();
        $bookings = DB::table('bookings')->where('hotel_id', $hotel->id)->orderBy('id')
            ->get(['id', 'booking_number', 'guest_id', 'status', 'check_in', 'check_out', 'adults', 'children', 'total_amount', 'currency', 'created_at']);
        $firstRooms = DB::table('booking_rooms')->whereIn('booking_id', $bookings->pluck('id'))->orderBy('id')->get(['booking_id', 'room_type_id', 'room_id', 'bed_type'])->groupBy('booking_id');
        $typeName = DB::table('room_types')->where('hotel_id', $hotel->id)->pluck('name', 'id');
        $roomNumber = DB::table('rooms')->where('hotel_id', $hotel->id)->pluck('number', 'id');

        $perGuest = [];
        foreach ($bookings as $b) {
            $first = ($firstRooms[$b->id] ?? collect())->first();
            $checkIn = substr((string) $b->check_in, 0, 10);
            $checkOut = substr((string) $b->check_out, 0, 10);
            $perGuest[$b->guest_id][] = [
                'bookingId' => (int) $b->id,
                'bookingNumber' => $b->booking_number,
                'status' => $b->status,
                'checkIn' => $checkIn,
                'checkOut' => $checkOut,
                'nights' => max(0, CalendarDate::nightsBetween($checkIn, $checkOut)),
                'adults' => (int) $b->adults,
                'children' => (int) $b->children,
                'totalAmount' => (string) $b->total_amount,
                'currency' => $b->currency,
                'roomTypeName' => $first ? ($typeName[$first->room_type_id] ?? null) : null,
                'bedTypeLabel' => $first && $first->bed_type ? (Availability::BED_TYPE_LABELS[$first->bed_type] ?? null) : null,
                'roomNumber' => $first && $first->room_id ? ($roomNumber[$first->room_id] ?? null) : null,
            ];
        }

        $figures = function (int $guestId) use ($perGuest, $today) {
            $list = $perGuest[$guestId] ?? [];
            usort($list, fn ($a, $b) => strcmp($b['checkIn'], $a['checkIn']));
            $counted = array_values(array_filter($list, fn ($e) => in_array($e['status'], self::UMSATZ_STATUS, true)));
            $past = array_values(array_filter($list, fn ($e) => strcmp($e['checkOut'], $today) <= 0));
            $coming = array_values(array_filter($list, fn ($e) => strcmp($e['checkOut'], $today) > 0));

            return [
                'bookings' => count($list),
                'stays' => count($counted),
                'cancelled' => count(array_filter($list, fn ($e) => $e['status'] === 'CANCELLED')),
                'noShows' => count(array_filter($list, fn ($e) => $e['status'] === 'NO_SHOW')),
                'revenue' => Money::fromCents(array_sum(array_map(fn ($e) => Money::toCents($e['totalAmount']), $counted))),
                'lastStay' => $past[0]['checkOut'] ?? null,
                'nextStay' => $coming !== [] ? $coming[count($coming) - 1]['checkIn'] : null,
                'stayList' => $list,
            ];
        };

        $byEmail = [];
        $byPhone = [];
        foreach ($guests as $g) {
            if ($g->email) {
                $byEmail[Js::lower($g->email)][] = $g->id;
            }
            $p = self::phoneKey($g->phone);
            if ($p !== '') {
                $byPhone[Js::lower($g->last_name).'|'.$p][] = $g->id;
            }
        }

        $duplicate = function (Guest $g) use ($byEmail, $byPhone) {
            $ids = $g->email ? ($byEmail[Js::lower($g->email)] ?? []) : [];
            $p = self::phoneKey($g->phone);
            if ($p !== '') {
                $ids = [...$ids, ...($byPhone[Js::lower($g->last_name).'|'.$p] ?? [])];
            }
            $others = array_values(array_unique(array_filter($ids, fn ($id) => $id !== $g->id)));

            return $others !== [] ? $others : null;
        };

        $singleId = Js::toNumber($request->query('id'));
        if (Js::isInteger($singleId) && $singleId > 0) {
            $g = $guests->firstWhere('id', (int) $singleId) ?? throw new HttpError(404, 'Gast nicht gefunden.');

            return RoomTypesController::json(['guest' => ApiRow::of($g) + ['duplicateOf' => $duplicate($g)] + $figures($g->id)]);
        }

        $search = Js::lower(Js::trim((string) $request->query('q', '')));
        $sort = (string) $request->query('sort', 'name');
        $page = max(1, (int) (Js::truthy(Js::toNumber($request->query('page'))) ? Js::toNumber($request->query('page')) : 1));
        $withBookings = $request->query('withBookings') === 'true';
        $onlyDuplicates = $request->query('duplicates') === 'true';

        $enriched = $guests->map(function (Guest $g) use ($figures, $duplicate) {
            $f = $figures($g->id);

            return [
                'id' => $g->id, 'firstName' => $g->first_name, 'lastName' => $g->last_name, 'email' => $g->email, 'phone' => $g->phone,
                'city' => $g->city, 'countryCode' => $g->country_code, 'hasNotes' => Js::truthy($g->notes),
                'createdAt' => ApiRow::instant($g->getRawOriginal('created_at')), 'duplicateOf' => $duplicate($g),
                'bookings' => $f['bookings'], 'stays' => $f['stays'], 'cancelled' => $f['cancelled'], 'noShows' => $f['noShows'],
                'revenue' => $f['revenue'], 'lastStay' => $f['lastStay'], 'nextStay' => $f['nextStay'],
                'bookingNumbers' => array_column($f['stayList'], 'bookingNumber'),
            ];
        })->values()->all();

        $filtered = array_values(array_filter($enriched, function ($g) use ($search, $withBookings, $onlyDuplicates) {
            if ($withBookings && $g['bookings'] === 0) {
                return false;
            }
            if ($onlyDuplicates && ! $g['duplicateOf']) {
                return false;
            }
            if ($search === '') {
                return true;
            }

            $hay = Js::lower(implode(' ', [$g['firstName'], $g['lastName'], "{$g['firstName']} {$g['lastName']}", $g['email'] ?? '', $g['phone'] ?? '',
                preg_replace('/[^0-9]/', '', (string) ($g['phone'] ?? '')), $g['city'] ?? '', ...$g['bookingNumbers']]));
            $digits = (string) preg_replace('/[^0-9]/', '', $search);

            if (strlen($digits) >= 4 && str_contains($hay, $digits)) {
                return true;
            }

            return str_contains($hay, $search);
        }));

        $de = new \Collator('de');
        $root = new \Collator('en_US');
        usort($filtered, function ($a, $b) use ($sort, $de, $root) {
            return match ($sort) {
                'bookings' => ($b['bookings'] - $a['bookings']) ?: $root->compare($a['lastName'], $b['lastName']),
                'created' => $root->compare($b['createdAt'], $a['createdAt']),
                'lastStay' => $root->compare($b['lastStay'] ?? '', $a['lastStay'] ?? '') ?: $root->compare($a['lastName'], $b['lastName']),
                default => $de->compare($a['lastName'], $b['lastName']) ?: $de->compare($a['firstName'], $b['firstName']),
            };
        });

        $pages = max(1, (int) ceil(count($filtered) / self::PER_PAGE));
        $safe = min($page, $pages);

        return RoomTypesController::json([
            'guests' => array_slice($filtered, ($safe - 1) * self::PER_PAGE, self::PER_PAGE),
            'page' => $safe,
            'pages' => $pages,
            'perPage' => self::PER_PAGE,
            'total' => count($filtered),
            'totalAll' => count($enriched),
            'duplicates' => count(array_filter($enriched, fn ($g) => $g['duplicateOf'])),
            'today' => $today,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        HotelAdmin::requireHotel();
        $body = In::body($request);
        $fields = self::fields($body);

        if ($fields['email'] && ($body['force'] ?? null) !== true) {
            $existing = Guest::query()->where('email', $fields['email'])->orderBy('id')->first();
            if ($existing) {
                throw new HttpError(409, "Zu dieser E-Mail gibt es bereits den Gast {$existing->first_name} {$existing->last_name}.");
            }
        }

        $guest = Guest::query()->create($fields);

        return RoomTypesController::json(['success' => true, 'id' => $guest->id], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        HotelAdmin::requireHotel();
        $body = In::body($request);
        $id = In::id($body);

        $guest = Guest::query()->find($id) ?? throw new HttpError(404, 'Gast nicht gefunden.');
        $fields = self::fields($body);

        if ($fields['email'] && $fields['email'] !== $guest->email) {
            $existing = Guest::query()->where('email', $fields['email'])->orderBy('id')->first();
            if ($existing && $existing->id !== $id) {
                throw new HttpError(409, "Diese E-Mail gehört bereits zu {$existing->first_name} {$existing->last_name}.");
            }
        }

        // Nur Stammdaten; Buchungen und eingefrorene Vertragsdaten bleiben unberuehrt.
        Guest::query()->whereKey($id)->toBase()->update($fields);

        return RoomTypesController::json(['success' => true]);
    }
}
