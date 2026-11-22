<?php

namespace App\Services\Channel;

use App\Domain\Support\CalendarDate;
use App\Domain\Support\Js;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Models\Hotel;
use App\Services\Hotel\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Auftragsverwaltung der Kanalsynchronisierung - nach
 * lib/hotel/channel/{jobs,sync}.ts.
 *
 * Eine Buchung wird LOKAL gespeichert und gilt damit als angenommen. Ob der
 * Kanal davon weiss, haelt ein Auftrag in sync_jobs fest; erst DONE belegt
 * eine bestaetigte Uebertragung. Kein Auftrag bringt einen Buchungsvorgang
 * zum Scheitern.
 */
class ChannelSync
{
    public const MANUAL_PROVIDER = 'manual';

    public const STATUS_LABELS = [
        'PENDING' => 'Ausstehend', 'IN_PROGRESS' => 'Läuft', 'DONE' => 'Synchronisiert', 'FAILED' => 'Fehlgeschlagen',
        'NEEDS_MAPPING' => 'Zuordnung fehlt', 'ATTENTION' => 'Aktion nötig', 'SKIPPED' => 'Nicht übertragen',
    ];

    public const MAPPING_STATUSES = ['UNVERIFIED', 'CONFIRMED', 'DISABLED'];

    private const FINISHED = ['DONE', 'SKIPPED', 'FAILED', 'ATTENTION', 'NEEDS_MAPPING'];

    public function __construct(private readonly InventoryService $inventory) {}

    public static function backoffMinutes(int $attempts): int
    {
        return (int) min(60, 2 ** max(0, $attempts - 1));
    }

    private static function errorText(Throwable|string $e): string
    {
        return Js::slice(ChannelConfig::redact($e instanceof Throwable ? $e->getMessage() : $e), 500);
    }

    /** enqueueJob: legt einen Auftrag an; dieselbe messageId nur einmal (Unique-Constraint). */
    public static function enqueueJob(string $provider, array $in): int
    {
        $now = HotelAdmin::now();
        $status = $in['status'] ?? 'PENDING';

        return (int) DB::table('sync_jobs')->insertGetId([
            'provider' => $provider,
            'direction' => $in['direction'] ?? 'OUTBOUND',
            'operation' => $in['operation'],
            'status' => $status,
            'booking_id' => $in['bookingId'] ?? null,
            'room_type_id' => $in['roomTypeId'] ?? null,
            'date_from' => $in['dateFrom'] ?? null,
            'date_to' => $in['dateTo'] ?? null,
            'external_ref' => $in['externalRef'] ?? null,
            'message_id' => $in['messageId'] ?? null,
            'payload' => array_key_exists('payload', $in) && $in['payload'] !== null ? json_encode($in['payload'], JSON_UNESCAPED_UNICODE) : null,
            'next_attempt_at' => $now,
            'last_error' => $in['lastError'] ?? null,
            'created_at' => $now,
            'completed_at' => in_array($status, self::FINISHED, true) && isset($in['status']) ? $now : null,
        ]);
    }

    private static function bookingStay(int $bookingId): ?array
    {
        $b = DB::table('bookings')->where('id', $bookingId)->first(['id', 'check_in', 'check_out']);

        if (! $b) {
            return null;
        }

        $types = DB::table('booking_rooms')->where('booking_id', $bookingId)->orderBy('id')->pluck('room_type_id')->map(fn ($v) => (int) $v)->unique()->values()->all();

        return ['id' => (int) $b->id, 'from' => substr((string) $b->check_in, 0, 10), 'to' => substr((string) $b->check_out, 0, 10), 'types' => $types];
    }

    /** Meldet die Verfuegbarkeit der betroffenen Kategorien nach einer Aenderung an einer Buchung. Wirft nie. */
    public function enqueueAvailabilityForBooking(int $bookingId): array
    {
        try {
            $config = ChannelConfig::get();

            if (! $config) {
                return $this->enqueueManualTask($bookingId);
            }

            $b = self::bookingStay($bookingId);
            if (! $b) {
                return ['enqueued' => 0, 'skipped' => true];
            }

            $mappings = DB::table('channel_mappings')->where('provider', $config['provider'])->get(['room_type_id', 'sync_status']);
            $count = 0;

            foreach ($b['types'] as $roomTypeId) {
                $mapping = $mappings->first(fn ($m) => (int) $m->room_type_id === $roomTypeId);

                if (! $mapping || $mapping->sync_status !== 'CONFIRMED') {
                    self::enqueueJob($config['provider'], [
                        'operation' => 'AVAILABILITY_PUSH', 'status' => 'NEEDS_MAPPING', 'bookingId' => $b['id'], 'roomTypeId' => $roomTypeId,
                        'dateFrom' => $b['from'], 'dateTo' => $b['to'],
                        'lastError' => $mapping ? 'Die Zuordnung dieser Zimmerart ist nicht bestätigt.' : 'Für diese Zimmerart ist keine externe Zuordnung hinterlegt.',
                    ]);
                    $count++;

                    continue;
                }

                $open = DB::table('sync_jobs')->where('provider', $config['provider'])->where('operation', 'AVAILABILITY_PUSH')
                    ->where('status', 'PENDING')->where('room_type_id', $roomTypeId)
                    ->where('date_from', $b['from'])->where('date_to', $b['to'])->exists();

                if ($open) {
                    continue;
                }

                self::enqueueJob($config['provider'], ['operation' => 'AVAILABILITY_PUSH', 'bookingId' => $b['id'], 'roomTypeId' => $roomTypeId, 'dateFrom' => $b['from'], 'dateTo' => $b['to']]);
                $count++;
            }

            return ['enqueued' => $count, 'skipped' => false];
        } catch (Throwable $e) {
            Log::error('Channel enqueue error: '.self::errorText($e));

            return ['enqueued' => 0, 'skipped' => true];
        }
    }

    /** Aufgaben fuer den manuellen Abgleich (Anbieter "manual"), keine doppelten offenen. Wirft nie. */
    public function enqueueManualTask(int $bookingId): array
    {
        try {
            $b = self::bookingStay($bookingId);
            if (! $b) {
                return ['enqueued' => 0, 'skipped' => true];
            }

            $count = 0;
            foreach ($b['types'] as $roomTypeId) {
                $open = DB::table('sync_jobs')->where('provider', self::MANUAL_PROVIDER)->where('operation', 'AVAILABILITY_PUSH')
                    ->where('status', 'PENDING')->where('room_type_id', $roomTypeId)
                    ->where('date_from', $b['from'])->where('date_to', $b['to'])->exists();

                if ($open) {
                    continue;
                }

                self::enqueueJob(self::MANUAL_PROVIDER, [
                    'operation' => 'AVAILABILITY_PUSH', 'bookingId' => $b['id'], 'roomTypeId' => $roomTypeId, 'dateFrom' => $b['from'], 'dateTo' => $b['to'],
                    'lastError' => 'Verfügbarkeit im Portal von Hand nachziehen. Diese Aufgabe behauptet keine Übertragung.',
                ]);
                $count++;
            }

            return ['enqueued' => $count, 'skipped' => false];
        } catch (Throwable $e) {
            Log::error('Manual task error: '.self::errorText($e));

            return ['enqueued' => 0, 'skipped' => true];
        }
    }

    /** Nur Aufgaben des Anbieters "manual" lassen sich von Hand erledigen. */
    public static function completeManualTask(int $id): bool
    {
        if (! DB::table('sync_jobs')->where('id', $id)->where('provider', self::MANUAL_PROVIDER)->exists()) {
            return false;
        }

        $now = HotelAdmin::now();
        DB::table('sync_jobs')->where('id', $id)->update(['status' => 'DONE', 'last_error' => null, 'completed_at' => $now, 'updated_at' => $now]);

        return true;
    }

    /** Faellige Auftraege unter Sperre der Hotelzeile in Bearbeitung nehmen. */
    private function claim(string $provider, int $limit): array
    {
        $hotelId = Hotel::query()->orderBy('id')->value('id');

        if (! $hotelId) {
            return [];
        }

        return DB::transaction(function () use ($hotelId, $provider, $limit) {
            Hotel::query()->whereKey($hotelId)->lockForUpdate()->first(['id']);
            $now = HotelAdmin::now();

            $jobs = DB::table('sync_jobs')->where('provider', $provider)->where('status', 'PENDING')
                ->where('next_attempt_at', '<=', $now)->orderBy('id')->limit($limit)->get();

            foreach ($jobs as $job) {
                DB::table('sync_jobs')->where('id', $job->id)->update(['status' => 'IN_PROGRESS', 'attempts' => $job->attempts + 1, 'updated_at' => HotelAdmin::now()]);
                $job->attempts++;
            }

            return $jobs->all();
        });
    }

    private static function mark(int $id, string $status, ?string $lastError = null, ?string $externalRef = null): void
    {
        $now = HotelAdmin::now();
        $update = ['status' => $status, 'last_error' => $lastError, 'updated_at' => $now, 'completed_at' => in_array($status, ['DONE', 'FAILED'], true) ? $now : null];
        if ($externalRef !== null) {
            $update['external_ref'] = $externalRef;
        }
        DB::table('sync_jobs')->where('id', $id)->update($update);
    }

    private static function scheduleRetry(int $id, int $attempts, string $message): void
    {
        DB::table('sync_jobs')->where('id', $id)->update([
            'status' => 'PENDING',
            'last_error' => $message,
            'next_attempt_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('+'.self::backoffMinutes($attempts).' minutes')->format('Y-m-d H:i:s.u'),
            'updated_at' => HotelAdmin::now(),
        ]);
    }

    private function runAvailabilityPush(object $job): ?string
    {
        $provider = ChannelConfig::provider();
        $config = ChannelConfig::get();

        if (! $provider || ! $config) {
            throw new ChannelError('Kein Vertriebskanal eingerichtet.', false);
        }
        if ($job->room_type_id === null || ! $job->date_from || ! $job->date_to) {
            throw new ChannelError('Dem Auftrag fehlen Zimmerart oder Zeitraum.', false);
        }

        $mapping = DB::table('channel_mappings')->where('provider', $config['provider'])->where('room_type_id', $job->room_type_id)->first();

        if (! $mapping || $mapping->sync_status !== 'CONFIRMED') {
            throw new ChannelError('Die Zuordnung dieser Zimmerart ist nicht bestätigt.', false);
        }

        $from = substr((string) $job->date_from, 0, 10);
        $to = substr((string) $job->date_to, 0, 10);
        $hotelId = Hotel::query()->orderBy('id')->value('id');

        if (! $hotelId) {
            throw new ChannelError('Keine Hotelzeile vorhanden.', false);
        }

        $snapshot = $this->inventory->forRange($hotelId, $from, max(1, CalendarDate::nightsBetween($from, $to)));
        $row = collect($snapshot['rows'])->firstWhere('roomTypeId', (int) $job->room_type_id);

        $result = $provider->pushAvailability([
            'externalPropertyId' => $mapping->external_property_id,
            'externalRoomTypeId' => $mapping->external_room_type_id,
            'days' => array_map(fn ($d) => ['date' => $d['date'], 'roomsAvailable' => $d['free']], $row['days'] ?? []),
        ]);

        if (! $result['accepted']) {
            throw new ChannelError('Der Kanal hat die Übertragung nicht bestätigt.');
        }

        return $result['reference'];
    }

    private function runBookingPull(object $job): string
    {
        $provider = ChannelConfig::provider();

        if (! $provider) {
            throw new ChannelError('Kein Vertriebskanal eingerichtet.', false);
        }

        $since = $job->date_from
            ? substr((string) $job->date_from, 0, 10).'T00:00:00Z'
            : ApiRow::instant((new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-24 hours')->format('Y-m-d H:i:s.u'));

        $external = $provider->fetchBookings($since);
        $taken = 0;

        foreach ($external as $entry) {
            if (app(ChannelImport::class)->import($provider->name(), $entry)['status'] !== 'DUPLICATE') {
                $taken++;
            }
        }

        return "{$taken} von ".count($external).' Reservierungen übernommen';
    }

    /** Arbeitet faellige Auftraege ab (Cron bzw. Verwaltung), nie beim Seitenaufruf eines Gastes. */
    public function runDueJobs(int $limit = 10): array
    {
        $config = ChannelConfig::get();

        if (! $config) {
            return ['provider' => null, 'processed' => 0, 'done' => 0, 'failed' => 0, 'retrying' => 0];
        }

        $jobs = $this->claim($config['provider'], $limit);
        $done = $failed = $retrying = 0;

        foreach ($jobs as $job) {
            try {
                if ($job->operation !== 'AVAILABILITY_PUSH' && $job->operation !== 'BOOKING_IMPORT') {
                    self::mark($job->id, 'FAILED', "Unbekannter Auftragstyp „{$job->operation}“.");
                    $failed++;

                    continue;
                }

                $ref = $job->operation === 'AVAILABILITY_PUSH' ? $this->runAvailabilityPush($job) : $this->runBookingPull($job);
                self::mark($job->id, 'DONE', null, $ref);
                $done++;
            } catch (Throwable $e) {
                $message = self::errorText($e);
                $retryable = $e instanceof ChannelError ? $e->retryable : true;

                if ($retryable && $job->attempts < $job->max_attempts) {
                    self::scheduleRetry($job->id, $job->attempts, $message);
                    $retrying++;
                } else {
                    self::mark($job->id, 'FAILED', $message);
                    $failed++;
                }
            }
        }

        return ['provider' => $config['provider'], 'processed' => count($jobs), 'done' => $done, 'failed' => $failed, 'retrying' => $retrying];
    }

    /** Auftrag erneut einreihen; Versuche bleiben sichtbar, das Limit wird angehoben. */
    public static function retryJob(int $id): bool
    {
        $job = DB::table('sync_jobs')->where('id', $id)->first(['id', 'attempts', 'max_attempts']);

        if (! $job) {
            return false;
        }

        $now = HotelAdmin::now();
        DB::table('sync_jobs')->where('id', $id)->update([
            'status' => 'PENDING', 'next_attempt_at' => $now, 'max_attempts' => max($job->max_attempts, $job->attempts + 1),
            'last_error' => null, 'completed_at' => null, 'updated_at' => $now,
        ]);

        return true;
    }

    /** Abrufauftrag anlegen (hoechstens einer offen). */
    public static function enqueueBookingPull(): ?int
    {
        $config = ChannelConfig::get();

        if (! $config) {
            return null;
        }

        $open = DB::table('sync_jobs')->where('provider', $config['provider'])->where('operation', 'BOOKING_IMPORT')->where('status', 'PENDING')->value('id');

        return $open ? (int) $open : self::enqueueJob($config['provider'], ['operation' => 'BOOKING_IMPORT']);
    }
}
