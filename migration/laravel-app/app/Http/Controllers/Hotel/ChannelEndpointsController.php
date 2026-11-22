<?php

namespace App\Http\Controllers\Hotel;

use App\Domain\Support\Js;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Services\Channel\ChannelConfig;
use App\Services\Channel\ChannelImport;
use App\Services\Channel\ChannelSignature;
use App\Services\Channel\ChannelSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Eingang des Vertriebskanals und geplanter Lauf:
 *   POST /api/channel/webhook  (app/api/channel/webhook/route.ts)
 *   GET  /api/cron/channel     (app/api/cron/channel/route.ts)
 * Beide ohne Sitzung und ohne CSRF; abgesichert ueber Signatur bzw.
 * Bearer-Token (CRON_SECRET). Fehlerantworten ohne interne Details.
 */
class ChannelEndpointsController extends Controller
{
    private const MAX_JOBS = 25;

    public function webhook(Request $request, ChannelImport $import, ChannelSync $sync): JsonResponse
    {
        if (! ChannelConfig::configured()) {
            return response()->json(['error' => 'Kein Vertriebskanal eingerichtet.'], 503);
        }

        $raw = $request->getContent();

        try {
            $provider = ChannelConfig::provider();
        } catch (Throwable $e) {
            Log::error('Channel webhook provider error: '.ChannelConfig::redact($e->getMessage()));

            return response()->json(['error' => 'Kanal nicht verfügbar.'], 503);
        }

        if (! $provider) {
            return response()->json(['error' => 'Kein Vertriebskanal eingerichtet.'], 503);
        }

        $external = $provider->readWebhook($raw, $request->header(ChannelSignature::HEADER));

        if (! $external) {
            return response()->json(['error' => 'Nachricht abgewiesen.'], 401);
        }

        $messageId = Js::trim((string) ($external['messageId'] ?? '')) ?: 'ref:'.$external['externalRef'];

        try {
            $jobId = ChannelSync::enqueueJob($provider->name(), [
                'direction' => 'INBOUND', 'operation' => 'BOOKING_IMPORT', 'status' => 'IN_PROGRESS',
                'externalRef' => $external['externalRef'], 'messageId' => $messageId,
            ]);
        } catch (\Illuminate\Database\QueryException) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        try {
            $result = $import->import($provider->name(), ['messageId' => null] + $external, false);

            $status = match (true) {
                $result['status'] === 'NEEDS_MAPPING' => 'NEEDS_MAPPING',
                $result['status'] === 'UNKNOWN_REFERENCE', $result['overbooked'] => 'ATTENTION',
                default => 'DONE',
            };

            $now = HotelAdmin::now();
            DB::table('sync_jobs')->where('id', $jobId)->update([
                'status' => $status,
                'operation' => $result['status'] === 'CANCELLED' ? 'BOOKING_CANCEL' : ($result['status'] === 'UPDATED' ? 'BOOKING_CHANGE' : 'BOOKING_IMPORT'),
                'booking_id' => $result['bookingId'], 'last_error' => $result['message'], 'updated_at' => $now, 'completed_at' => $now,
            ]);

            if ($result['bookingId']) {
                $sync->enqueueAvailabilityForBooking($result['bookingId']);
            }

            return response()->json(['received' => true, 'result' => $result['status'], 'bookingNumber' => $result['bookingNumber'], 'overbooked' => $result['overbooked']]);
        } catch (Throwable $e) {
            $message = Js::slice(ChannelConfig::redact($e->getMessage()), 500);
            Log::error('Channel webhook import error: '.$message);

            $now = HotelAdmin::now();
            DB::table('sync_jobs')->where('id', $jobId)->update(['status' => 'FAILED', 'last_error' => $message, 'updated_at' => $now, 'completed_at' => $now]);

            return response()->json(['error' => 'Verarbeitung fehlgeschlagen.'], 500);
        }
    }

    public function cron(Request $request, ChannelSync $sync): JsonResponse
    {
        $secret = trim((string) config('services.cron_secret'));

        if ($secret === '') {
            return response()->json(['error' => 'Der geplante Lauf ist nicht eingerichtet (CRON_SECRET fehlt).'], 503, [], JSON_UNESCAPED_UNICODE);
        }

        if (! hash_equals("Bearer {$secret}", (string) $request->header('authorization', ''))) {
            return response()->json(['error' => 'Nicht berechtigt.'], 401);
        }

        if (! ChannelConfig::configured()) {
            return response()->json(['ran' => false, 'reason' => 'Kein Vertriebskanal eingerichtet.']);
        }

        try {
            ChannelSync::enqueueBookingPull();

            return response()->json(['ran' => true] + $sync->runDueJobs(self::MAX_JOBS));
        } catch (Throwable $e) {
            Log::error('Channel cron error: '.ChannelConfig::redact($e->getMessage()));

            return response()->json(['error' => 'Der Lauf ist fehlgeschlagen.'], 500);
        }
    }
}
