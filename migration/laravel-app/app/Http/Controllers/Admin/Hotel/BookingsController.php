<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Allocation;
use App\Domain\Hotel\Availability;
use App\Domain\Hotel\Cancellation;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Hotel;
use App\Services\Channel\ChannelSync;
use App\Services\Hotel\BookingStatusService;
use App\Services\Hotel\GuaranteeService;
use App\Services\Hotel\HotelData;
use App\Services\Hotel\OperatorBookingService;
use App\Services\Mail\MailService;
use App\Services\Mail\Notifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/buchungen - nach app/api/admin/hotel/buchungen/route.ts.
 * Liste mit zuweisbaren Zimmern (serverseitig, gleiche Allokationslogik),
 * Erfassung durch den Betrieb und Aktionen: bestaetigen, Bestaetigung
 * erneut senden, stornieren, Zimmer zuweisen, Nichtanreise, Belastung
 * (nur mit ausdruecklicher Bestaetigung) und Freigabe der Karte.
 */
class BookingsController extends Controller
{
    public const SOURCE_LABELS = [
        'WEBSITE' => 'Website', 'PHONE' => 'Telefon', 'EMAIL' => 'E-Mail', 'WALK_IN' => 'Spontan vor Ort', 'MANUAL' => 'Manuell erfasst',
        'BOOKING_COM' => 'Booking.com', 'EXPEDIA' => 'Expedia', 'AIRBNB' => 'Airbnb', 'OTHER' => 'Sonstige',
    ];

    public function __construct(
        private readonly HotelData $data,
        private readonly GuaranteeService $guarantee,
        private readonly Notifications $notifications,
        private readonly ChannelSync $channel,
    ) {}

    public function index(Request $request, MailService $mail): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $today = RateCalendarController::today($hotel);

        $bookings = DB::table('bookings')->where('hotel_id', $hotel->id)->orderByDesc('check_in')->orderByDesc('id')->get();
        $guests = DB::table('guests')->whereIn('id', $bookings->pluck('guest_id'))->get(['id', 'first_name', 'last_name', 'email', 'phone', 'city'])->keyBy('id');
        $positions = DB::table('booking_rooms')->whereIn('booking_id', $bookings->pluck('id'))->orderBy('id')
            ->get(['id', 'booking_id', 'room_type_id', 'room_id', 'bed_type', 'adults', 'children', 'meal_plan_snapshot'])->groupBy('booking_id');

        $types = DB::table('room_types')->where('hotel_id', $hotel->id)->orderBy('id')->get(['id', 'code', 'name']);
        $roomRows = DB::table('rooms')->where('hotel_id', $hotel->id)->orderBy('id')->get(['id', 'number', 'room_type_id', 'bed_type', 'max_occupancy', 'active', 'status']);
        $rooms = $roomRows->map(fn ($r) => ['id' => (int) $r->id, 'number' => $r->number, 'roomTypeId' => (int) $r->room_type_id, 'bedType' => $r->bed_type,
            'maxOccupancy' => (int) $r->max_occupancy, 'active' => (bool) $r->active, 'status' => $r->status])->all();

        // Belegungen und Sperren einmal fuer den gesamten Zeitraum (kein N+1).
        $from = $bookings->min(fn ($b) => substr((string) $b->check_in, 0, 10));
        $to = $bookings->max(fn ($b) => substr((string) $b->check_out, 0, 10));
        [$demands, $blocks] = $from ? [$this->data->demands($from, $to), $this->data->blocks($from, $to)] : [[], []];

        $mails = $mail->latestStatus(MailService::SUBJECT_HOTEL_BOOKING, $bookings->pluck('id')->map(fn ($v) => (int) $v)->all());

        $sync = [];
        foreach (DB::table('sync_jobs')->orderByDesc('id')->get(['id', 'booking_id', 'status', 'operation', 'last_error']) as $job) {
            if ($job->booking_id === null || isset($sync[$job->booking_id])) {
                continue;
            }
            $sync[$job->booking_id] = ['status' => $job->status, 'operation' => $job->operation, 'error' => $job->last_error];
        }

        $list = $bookings->map(function ($b) use ($guests, $positions, $rooms, $demands, $blocks, $mails, $sync, $today) {
            $snapshotRaw = $b->cancellation_policy_snapshot === null ? null : json_decode($b->cancellation_policy_snapshot, true);
            $snapshot = Cancellation::readSnapshot($snapshotRaw);
            $checkIn = substr((string) $b->check_in, 0, 10);
            $checkOut = substr((string) $b->check_out, 0, 10);

            $fee = $snapshot ? Cancellation::calculateFee([
                'policy' => $snapshot, 'totalAmount' => (string) $b->total_amount, 'firstNightAmount' => (string) $b->total_amount,
                'checkIn' => $checkIn, 'cancelledOn' => $today,
            ]) : null;

            $model = (new Booking)->setRawAttributes((array) $b, true);
            $guest = $guests[$b->guest_id] ?? null;

            return [
                'id' => (int) $b->id,
                'bookingNumber' => $b->booking_number,
                'status' => $b->status,
                'source' => $b->source,
                'checkIn' => $checkIn,
                'checkOut' => $checkOut,
                'adults' => (int) $b->adults,
                'children' => (int) $b->children,
                'roomsTotal' => (string) $b->rooms_total,
                'extrasTotal' => (string) $b->extras_total,
                'discountTotal' => (string) $b->discount_total,
                'totalAmount' => (string) $b->total_amount,
                'paymentMethod' => $b->payment_method,
                'paymentStatus' => $b->payment_status,
                'payment' => [
                    'provider' => $b->payment_provider,
                    'customerRef' => $b->payment_customer_ref,
                    'methodRef' => $b->payment_method_ref,
                    'cardBrand' => $b->card_brand,
                    'cardLast4' => $b->card_last4,
                    'basis' => BookingStatusService::chargeBasis($model),
                    'authorizedAt' => ApiRow::instant($b->payment_authorized_at),
                    'chargedAt' => ApiRow::instant($b->payment_charged_at),
                    'depositDue' => $b->deposit_due === null ? null : (string) $b->deposit_due,
                    'depositPaidAt' => ApiRow::instant($b->deposit_paid_at),
                ],
                'guestMessage' => $b->guest_message,
                'internalNote' => $b->internal_note,
                'sourceLabel' => self::SOURCE_LABELS[$b->source] ?? $b->source,
                'externalChannel' => $b->external_channel,
                'externalRef' => $b->external_booking_id,
                'createdAt' => ApiRow::instant($b->created_at),
                'confirmationMail' => $mails[(int) $b->id] ?? null,
                'channelSync' => $sync[$b->id] ?? null,
                'cancellation' => $snapshot ? ['name' => $snapshot['name'], 'text' => $snapshot['text'] ?? null, 'freeUntilDate' => $snapshot['freeUntilDate'] ?? null] : null,
                'cancellationToday' => $fee ? ['free' => $fee['free'], 'amount' => $fee['amount'], 'reason' => $fee['reason']] : null,
                'guest' => $guest ? ['firstName' => $guest->first_name, 'lastName' => $guest->last_name, 'email' => $guest->email, 'phone' => $guest->phone, 'city' => $guest->city] : null,
                'rooms' => ($positions[$b->id] ?? collect())->map(function ($p) use ($b, $rooms, $demands, $blocks, $checkIn, $checkOut) {
                    $assignable = [];
                    if (in_array($b->status, HotelData::BLOCKING_STATUSES, true)) {
                        $demand = ['key' => (string) $p->id, 'roomTypeId' => (int) $p->room_type_id, 'persons' => $p->adults + $p->children,
                            'bedType' => $p->bed_type, 'roomId' => $p->room_id === null ? null : (int) $p->room_id, 'checkIn' => $checkIn, 'checkOut' => $checkOut];
                        $assignable = array_column(Allocation::assignableRooms($rooms, $demand, $demands, $blocks), 'id');
                    }

                    return [
                        'id' => (int) $p->id,
                        'roomTypeId' => (int) $p->room_type_id,
                        'roomId' => $p->room_id === null ? null : (int) $p->room_id,
                        'bedType' => $p->bed_type,
                        'bedTypeLabel' => $p->bed_type ? (Availability::BED_TYPE_LABELS[$p->bed_type] ?? null) : null,
                        'adults' => (int) $p->adults,
                        'children' => (int) $p->children,
                        'mealPlan' => $p->meal_plan_snapshot,
                        'assignableRoomIds' => $assignable,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        return RoomTypesController::json([
            'bookings' => $list,
            'roomTypes' => $types->map(fn ($t) => ['id' => (int) $t->id, 'code' => $t->code, 'name' => $t->name])->all(),
            'rooms' => $rooms,
        ]);
    }

    public function store(Request $request, OperatorBookingService $operator): JsonResponse
    {
        AdminAuth::hotel($request);
        HotelAdmin::requireHotel();
        $body = In::body($request);

        if (Js::toJsString($body['action'] ?? '') !== 'create') {
            throw new HttpError(400, 'Unbekannte Aktion.');
        }

        return RoomTypesController::json(['success' => true, 'booking' => $operator->create(OperatorBookingService::parse($body))], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $id = In::id($body);
        $action = Js::toJsString($body['action'] ?? '');

        $booking = Booking::query()->where('id', $id)->where('hotel_id', $hotel->id)->first() ?? throw new HttpError(404, 'Buchung nicht gefunden.');
        $status = $booking->status->value;
        $mail = null;
        $result = null;
        $now = HotelAdmin::now();

        switch ($action) {
            case 'confirm':
                if ($status !== 'PENDING') {
                    throw new HttpError(409, 'Nur offene Buchungen können bestätigt werden.');
                }
                Booking::query()->whereKey($id)->toBase()->update(['status' => 'CONFIRMED', 'updated_at' => $now]);
                $mail = $this->notifications->sendHotelBookingConfirmation($id);
                $this->channel->enqueueAvailabilityForBooking($id);
                break;

            case 'resendConfirmation':
                $mail = $this->notifications->sendHotelBookingConfirmation($id) ?? throw new HttpError(404, 'Zu dieser Buchung lassen sich keine Daten laden.');
                break;

            case 'cancel':
                if ($status === 'CANCELLED') {
                    throw new HttpError(409, 'Die Buchung ist bereits storniert.');
                }
                Booking::query()->whereKey($id)->toBase()->update(['status' => 'CANCELLED', 'cancelled_at' => $now, 'updated_at' => $now]);
                $this->channel->enqueueAvailabilityForBooking($id);
                break;

            case 'assignRoom':
                $this->assignRoom($hotel, $id, $body);
                break;

            case 'markNoShow':
                if ($status === 'NO_SHOW') {
                    throw new HttpError(409, 'Die Buchung ist bereits als Nichtanreise vermerkt.');
                }
                if (! in_array($status, ['PENDING', 'CONFIRMED'], true)) {
                    throw new HttpError(409, 'Nur offene oder bestätigte Buchungen können als Nichtanreise vermerkt werden.');
                }
                Booking::query()->whereKey($id)->toBase()->update(['status' => 'NO_SHOW', 'updated_at' => $now]);
                $this->channel->enqueueAvailabilityForBooking($id);
                break;

            case 'chargePreview':
                // Rein lesend: hier wird nichts belastet.
                $noShow = $status === 'NO_SHOW';
                $result = ['basis' => $this->guarantee->chargeBasisFor($id), 'decision' => $this->guarantee->chargeDecisionFor($id, $noShow), 'noShow' => $noShow];
                break;

            case 'chargeFee':
                if (($body['confirm'] ?? null) !== true) {
                    throw new HttpError(400, 'Eine Belastung muss ausdrücklich bestätigt werden.');
                }
                $confirmed = is_string($body['confirmedAmount'] ?? null) ? $body['confirmedAmount'] : null;
                if (! $confirmed) {
                    throw new HttpError(400, 'Bitte den angezeigten Betrag mitbestätigen.');
                }
                $result = $this->guarantee->chargeCancellation($id, $status === 'NO_SHOW', $confirmed);
                break;

            case 'releaseGuarantee':
                if (! $this->guarantee->releaseGuarantee($id)) {
                    throw new HttpError(409, 'Für diese Buchung ist keine Karte hinterlegt.');
                }
                $result = ['released' => true];
                break;

            default:
                throw new HttpError(400, 'Unbekannte Aktion.');
        }

        $out = ['success' => true];
        if ($result !== null) {
            $out['result'] = $result;
        }

        return RoomTypesController::json($out + [
            'mail' => $mail ? ['status' => $mail['status'], 'error' => $mail['error'], 'attempt' => $mail['attempt']] : null,
            'sources' => OperatorBookingService::OPERATOR_SOURCES,
        ]);
    }

    /** Zimmer zuweisen: serverseitig unter Zeilensperre geprueft. */
    private function assignRoom(Hotel $hotel, int $bookingId, array $body): void
    {
        $positionId = In::id($body, 'bookingRoomId');

        if (! DB::table('booking_rooms')->where('id', $positionId)->where('booking_id', $bookingId)->exists()) {
            throw new HttpError(404, 'Buchungsposition nicht gefunden.');
        }

        if (array_key_exists('roomId', $body) && $body['roomId'] === null) {
            DB::table('booking_rooms')->where('id', $positionId)->update(['room_id' => null]);

            return;
        }

        $roomId = In::id($body, 'roomId');

        DB::transaction(function () use ($hotel, $bookingId, $positionId, $roomId) {
            Hotel::query()->lockedForBooking($hotel->id)->first();

            $position = DB::table('booking_rooms')->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
                ->where('booking_rooms.id', $positionId)->where('booking_rooms.booking_id', $bookingId)
                ->first(['booking_rooms.*', 'bookings.status as booking_status']) ?? throw new HttpError(404, 'Buchungsposition nicht gefunden.');

            if (! in_array($position->booking_status, HotelData::BLOCKING_STATUSES, true)) {
                throw new HttpError(409, 'Für diese Buchung wird kein Zimmer mehr zugewiesen.');
            }

            $roomRow = DB::table('rooms')->where('id', $roomId)->where('hotel_id', $hotel->id)->first() ?? throw new HttpError(400, 'Zimmer nicht gefunden.');
            $room = ['id' => (int) $roomRow->id, 'number' => $roomRow->number, 'roomTypeId' => (int) $roomRow->room_type_id, 'bedType' => $roomRow->bed_type,
                'maxOccupancy' => (int) $roomRow->max_occupancy, 'active' => (bool) $roomRow->active, 'status' => $roomRow->status];

            $checkIn = substr((string) $position->check_in, 0, 10);
            $checkOut = substr((string) $position->check_out, 0, 10);
            $demand = ['key' => (string) $position->id, 'roomTypeId' => (int) $position->room_type_id, 'persons' => $position->adults + $position->children,
                'bedType' => $position->bed_type, 'roomId' => $position->room_id === null ? null : (int) $position->room_id, 'checkIn' => $checkIn, 'checkOut' => $checkOut];

            $problem = Allocation::assignmentProblem($room, $demand, $this->data->demands($checkIn, $checkOut), $this->data->blocks($checkIn, $checkOut));

            if ($problem) {
                throw new HttpError(409, self::explain($room['number'], $problem));
            }

            DB::table('booking_rooms')->where('id', $positionId)->update(['room_id' => $room['id']]);
        });
    }

    private static function explain(string $number, array $p): string
    {
        $labels = Availability::BED_TYPE_LABELS;

        return match ($p['kind']) {
            'INACTIVE' => "Zimmer {$number} ist nicht aktiv.",
            'OUT_OF_SERVICE' => "Zimmer {$number} ist außer Betrieb.",
            'WRONG_TYPE' => "Zimmer {$number} gehört zu einer anderen Zimmerart.",
            'CAPACITY' => "Zimmer {$number} ist für höchstens {$p['maxOccupancy']} Person(en) geeignet, die Buchung umfasst {$p['persons']}.",
            'BED_TYPE' => "Zimmer {$number} hat die Bettart „".($labels[$p['roomBedType']] ?? $p['roomBedType']).'“, gewünscht ist „'.($labels[$p['wanted']] ?? $p['wanted']).'“.',
            'BLOCKED' => "Zimmer {$number} ist von {$p['startDate']} bis {$p['endDate']} gesperrt.",
            'OCCUPIED' => "Zimmer {$number} ist in diesem Zeitraum bereits durch Buchung ".(DB::table('booking_rooms')->join('bookings', 'bookings.id', '=', 'booking_rooms.booking_id')
                ->where('booking_rooms.id', (int) $p['conflictKey'])->value('bookings.booking_number') ?? '?').' belegt.',
        };
    }
}
