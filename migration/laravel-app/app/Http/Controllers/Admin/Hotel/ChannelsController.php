<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\ChannelMapping;
use App\Services\Channel\ChannelConfig;
use App\Services\Channel\ChannelSync;
use App\Services\Hotel\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/admin/hotel/kanaele - Verwaltung der Vertriebskanaele
 * (app/api/admin/hotel/kanaele/route.ts). Der Zustand ist bewusst streng:
 * "OK" nur mit eingerichtetem Kanal, bestaetigter Zuordnung und ohne offene
 * oder fehlgeschlagene Auftraege. Aufgaben des manuellen Abgleichs stehen
 * getrennt und behaupten keine Uebertragung.
 */
class ChannelsController extends Controller
{
    private const JOB_LIMIT = 60;

    public function __construct(private readonly ChannelSync $sync, private readonly InventoryService $inventory) {}

    private static function date(mixed $value): ?string
    {
        return $value === null ? null : substr((string) $value, 0, 10);
    }

    public function index(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();

        $config = ChannelConfig::get();
        $missing = ChannelConfig::missing();

        $jobs = DB::table('sync_jobs')->leftJoin('bookings', 'bookings.id', '=', 'sync_jobs.booking_id')
            ->orderByDesc('sync_jobs.id')->get(['sync_jobs.*', 'bookings.booking_number as booking_number']);
        $mappings = DB::table('channel_mappings')->where('hotel_id', $hotel->id)->orderBy('id')->get();
        $roomTypes = DB::table('room_types')->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'code', 'name', 'active', 'channel_code'])
            ->map(fn ($t) => ['id' => (int) $t->id, 'code' => $t->code, 'name' => $t->name, 'active' => (bool) $t->active, 'channelCode' => $t->channel_code])->all();
        $ratePlans = DB::table('rate_plans')->where('hotel_id', $hotel->id)->orderBy('id')
            ->get(['id', 'code', 'name', 'channel_code'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'code' => $p->code, 'name' => $p->name, 'channelCode' => $p->channel_code])->all();
        $bookings = DB::table('bookings')->where('hotel_id', $hotel->id)->orderByDesc('id')
            ->get(['id', 'booking_number', 'source', 'external_channel', 'external_booking_id', 'status', 'check_in', 'check_out', 'internal_note']);

        $typeName = fn (?int $id) => collect($roomTypes)->firstWhere('id', $id)['name'] ?? '–';

        $manual = $jobs->filter(fn ($j) => $j->provider === ChannelSync::MANUAL_PROVIDER && $j->status === 'PENDING')->values();
        $real = $jobs->filter(fn ($j) => $j->provider !== ChannelSync::MANUAL_PROVIDER)->values();
        $count = fn (string $status) => $real->where('status', $status)->count();

        $successes = $real->filter(fn ($j) => $j->status === 'DONE' && $j->completed_at)
            ->map(fn ($j) => ApiRow::instant($j->completed_at))->sort(fn ($a, $b) => strcmp($a, $b))->values();

        // Zahlen fuers Extranet aus derselben Quelle wie der Belegungskalender.
        $today = RateCalendarController::today($hotel);
        $von = '';
        $bis = '';
        foreach ($manual as $j) {
            $f = self::date($j->date_from) ?? $today;
            $t = self::date($j->date_to) ?? $today;
            $von = $von === '' || strcmp($f, $von) < 0 ? $f : $von;
            $bis = $bis === '' || strcmp($t, $bis) > 0 ? $t : $bis;
        }
        $span = $von !== '' ? min(93, max(1, CalendarDate::daysBetween($von, $bis))) : 0;
        $stock = $span > 0 ? $this->inventory->forRange($hotel->id, $von, $span) : null;

        $tasks = $manual->map(function ($j) use ($today, $stock, $typeName) {
            $f = self::date($j->date_from) ?? $today;
            $t = self::date($j->date_to) ?? $today;
            $row = collect($stock['rows'] ?? [])->firstWhere('roomTypeId', $j->room_type_id === null ? null : (int) $j->room_type_id);
            $days = array_values(array_filter($row['days'] ?? [], fn ($d) => strcmp($d['date'], $f) >= 0 && strcmp($d['date'], $t) < 0));

            return [
                'id' => (int) $j->id,
                'roomTypeId' => $j->room_type_id === null ? null : (int) $j->room_type_id,
                'roomTypeName' => $typeName($j->room_type_id === null ? null : (int) $j->room_type_id),
                'bookingNumber' => $j->booking_number,
                'dateFrom' => $f,
                'dateTo' => $t,
                'createdAt' => ApiRow::instant($j->created_at),
                'totalRooms' => $row['totalRooms'] ?? 0,
                'days' => array_map(fn ($d) => ['date' => $d['date'], 'free' => $d['free']], $days),
                'needsClosing' => collect($days)->contains(fn ($d) => $d['free'] === 0),
            ];
        })->all();

        $external = $bookings->filter(fn ($b) => $b->external_channel !== null)->values();
        $manualBookings = $bookings->filter(fn ($b) => $b->source !== 'WEBSITE' && $b->external_channel === null)->values();

        $openPerBooking = [];
        foreach ($jobs as $j) {
            if ($j->booking_id === null || $j->status === 'DONE' || $j->status === 'SKIPPED') {
                continue;
            }
            $openPerBooking[(int) $j->booking_id] ??= $j->status;
        }

        $confirmed = $mappings->where('sync_status', 'CONFIRMED')->count();
        $open = $count('PENDING') + $count('IN_PROGRESS');
        $problems = $count('FAILED') + $count('NEEDS_MAPPING') + $count('ATTENTION');
        $state = ! $config ? 'NOT_CONFIGURED' : ($confirmed === 0 ? 'NO_MAPPING' : ($problems > 0 ? 'ERROR' : ($open > 0 ? 'PENDING' : 'OK')));

        $bookingRow = fn ($b, bool $withChannel) => array_merge(
            ['id' => (int) $b->id, 'bookingNumber' => $b->booking_number, 'source' => $b->source, 'sourceLabel' => BookingsController::SOURCE_LABELS[$b->source] ?? $b->source],
            $withChannel ? ['externalChannel' => $b->external_channel, 'externalRef' => $b->external_booking_id] : [],
            ['status' => $b->status, 'checkIn' => self::date($b->check_in), 'checkOut' => self::date($b->check_out), 'note' => $b->internal_note, 'syncState' => $openPerBooking[(int) $b->id] ?? 'DONE'],
        );

        return RoomTypesController::json([
            'status' => [
                'state' => $state,
                'provider' => $config['provider'] ?? null,
                'missing' => $missing,
                'confirmedMappings' => $confirmed,
                'lastSuccessAt' => $successes->last(),
                'counts' => [
                    'pending' => $count('PENDING'), 'inProgress' => $count('IN_PROGRESS'), 'done' => $count('DONE'), 'failed' => $count('FAILED'),
                    'needsMapping' => $count('NEEDS_MAPPING'), 'attention' => $count('ATTENTION'), 'skipped' => $count('SKIPPED'),
                ],
            ],
            'manualTasks' => $tasks,
            'jobs' => $real->take(self::JOB_LIMIT)->map(fn ($j) => [
                'id' => (int) $j->id,
                'provider' => $j->provider,
                'direction' => $j->direction,
                'operation' => $j->operation,
                'status' => $j->status,
                'statusLabel' => ChannelSync::STATUS_LABELS[$j->status] ?? $j->status,
                'bookingId' => $j->booking_id === null ? null : (int) $j->booking_id,
                'bookingNumber' => $j->booking_number,
                'roomTypeId' => $j->room_type_id === null ? null : (int) $j->room_type_id,
                'dateFrom' => self::date($j->date_from),
                'dateTo' => self::date($j->date_to),
                'externalRef' => $j->external_ref,
                'attempts' => (int) $j->attempts,
                'maxAttempts' => (int) $j->max_attempts,
                'nextAttemptAt' => $j->next_attempt_at ? ApiRow::instant($j->next_attempt_at) : null,
                'lastError' => $j->last_error,
                'createdAt' => ApiRow::instant($j->created_at),
                'completedAt' => $j->completed_at ? ApiRow::instant($j->completed_at) : null,
            ])->values()->all(),
            'mappings' => $mappings->map(fn ($m) => [
                'id' => (int) $m->id,
                'provider' => $m->provider,
                'roomTypeId' => (int) $m->room_type_id,
                'roomTypeName' => $typeName((int) $m->room_type_id),
                'ratePlanId' => $m->rate_plan_id === null ? null : (int) $m->rate_plan_id,
                'ratePlanName' => $m->rate_plan_id === null ? null : (collect($ratePlans)->firstWhere('id', (int) $m->rate_plan_id)['name'] ?? '–'),
                'externalPropertyId' => $m->external_property_id,
                'externalRoomTypeId' => $m->external_room_type_id,
                'externalRatePlanId' => $m->external_rate_plan_id,
                'syncStatus' => $m->sync_status,
                'note' => $m->note,
            ])->all(),
            'roomTypes' => $roomTypes,
            'ratePlans' => $ratePlans,
            'externalBookings' => $external->take(40)->map(fn ($b) => $bookingRow($b, true))->all(),
            'manualBookings' => $manualBookings->take(40)->map(fn ($b) => $bookingRow($b, false))->all(),
            'counts' => ['externalBookings' => $external->count(), 'manualBookings' => $manualBookings->count(), 'unsyncedBookings' => count($openPerBooking)],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $action = Js::toJsString($body['action'] ?? '');

        return match ($action) {
            'completeManualTask' => ChannelSync::completeManualTask(In::id($body, 'jobId'))
                ? RoomTypesController::json(['success' => true])
                : throw new HttpError(404, 'Aufgabe nicht gefunden.'),
            'runJobs' => RoomTypesController::json(['success' => true, 'run' => $this->sync->runDueJobs(20)]),
            'pullBookings' => $this->pull(),
            'retryJob' => $this->retry(In::id($body, 'jobId')),
            'saveMapping' => $this->saveMapping($hotel->id, $body),
            'deleteMapping' => $this->deleteMapping($hotel->id, In::id($body, 'mappingId')),
            'cleanupJobs' => $this->cleanup(),
            default => throw new HttpError(400, 'Unbekannte Aktion.'),
        };
    }

    private function pull(): JsonResponse
    {
        $id = ChannelSync::enqueueBookingPull() ?? throw new HttpError(409, 'Es ist kein Vertriebskanal eingerichtet.');

        return RoomTypesController::json(['success' => true, 'jobId' => $id, 'run' => $this->sync->runDueJobs(5)]);
    }

    private function retry(int $id): JsonResponse
    {
        if (! ChannelSync::retryJob($id)) {
            throw new HttpError(404, 'Auftrag nicht gefunden.');
        }

        return RoomTypesController::json(['success' => true, 'run' => $this->sync->runDueJobs(5)]);
    }

    private function saveMapping(int $hotelId, array $body): JsonResponse
    {
        $roomTypeId = In::id($body, 'roomTypeId');
        if (! DB::table('room_types')->where('id', $roomTypeId)->where('hotel_id', $hotelId)->exists()) {
            throw new HttpError(400, 'Unbekannte Zimmerart.');
        }

        $raw = $body['ratePlanId'] ?? null;
        $ratePlanId = null;
        if ($raw !== null && $raw !== '') {
            $number = Js::toNumber($raw);
            // Number("abc") ergibt NaN: in A findet sich dazu kein Tarif.
            if (! Js::isInteger($number) || ! DB::table('rate_plans')->where('id', (int) $number)->where('hotel_id', $hotelId)->exists()) {
                throw new HttpError(400, 'Unbekannter Rate Plan.');
            }
            $ratePlanId = (int) $number;
        }

        $provider = Js::lower(In::requiredText($body, 'provider', 'Anbieter', 40));
        $externalRoomTypeId = In::requiredText($body, 'externalRoomTypeId', 'Externe Zimmerart', 80);
        $existing = DB::table('channel_mappings')->where('provider', $provider)->where('external_room_type_id', $externalRoomTypeId)->first(['id']);

        $data = [
            'external_property_id' => In::requiredText($body, 'externalPropertyId', 'Externe Unterkunft', 80),
            'external_room_type_id' => $externalRoomTypeId,
            'external_rate_plan_id' => In::text($body, 'externalRatePlanId', 'Externer Tarifplan', false, 80),
            'room_type_id' => $roomTypeId,
            'rate_plan_id' => $ratePlanId,
            'sync_status' => In::enum($body, 'syncStatus', 'Status', ChannelSync::MAPPING_STATUSES),
            'note' => In::text($body, 'note', 'Notiz', false, 300),
        ];

        if ($existing) {
            DB::table('channel_mappings')->where('id', $existing->id)->update($data + ['updated_at' => HotelAdmin::now()]);

            return RoomTypesController::json(['success' => true, 'id' => (int) $existing->id]);
        }

        $mapping = ChannelMapping::query()->create(['hotel_id' => $hotelId, 'provider' => $provider] + $data);

        return RoomTypesController::json(['success' => true, 'id' => $mapping->id], 201);
    }

    private function deleteMapping(int $hotelId, int $id): JsonResponse
    {
        if (! DB::table('channel_mappings')->where('id', $id)->where('hotel_id', $hotelId)->exists()) {
            throw new HttpError(404, 'Zuordnung nicht gefunden.');
        }
        DB::table('channel_mappings')->where('id', $id)->delete();

        return RoomTypesController::json(['success' => true]);
    }

    /** Abgeschlossene Auftraege aelter als 90 Tage; betrifft keine Buchungsdaten. */
    private function cleanup(): JsonResponse
    {
        $limit = now('UTC')->subHours(24 * 90)->format('Y-m-d H:i:s.v');
        $old = DB::table('sync_jobs')->where('status', 'DONE')->where('created_at', '<', $limit)->pluck('id');
        DB::table('sync_jobs')->whereIn('id', $old)->delete();

        return RoomTypesController::json(['success' => true, 'removed' => $old->count()]);
    }
}
