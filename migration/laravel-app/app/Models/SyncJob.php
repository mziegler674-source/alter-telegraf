<?php

namespace App\Models;

use App\Models\Concerns\SetsUpdatedAtOnlyOnChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Auftrag und Protokoll der Kanalsynchronisierung.
 * direction: INBOUND/OUTBOUND. operation: AVAILABILITY_PUSH, BOOKING_IMPORT,
 * BOOKING_CHANGE, BOOKING_CANCEL. status: PENDING, DONE, FAILED,
 * NEEDS_MAPPING, SKIPPED. payload: nur fachlich noetige Felder.
 */
class SyncJob extends Model
{
    use SetsUpdatedAtOnlyOnChange;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'room_type_id' => 'integer',
            'date_from' => 'immutable_date:Y-m-d',
            'date_to' => 'immutable_date:Y-m-d',
            'payload' => 'array',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
