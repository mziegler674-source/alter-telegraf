<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Preis je Nacht zum Buchungszeitpunkt (Schnappschuss). */
class BookingRoomNight extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date:Y-m-d',
            'amount' => 'decimal:2',
            'occupancy_snapshot' => 'integer',
        ];
    }

    public function bookingRoom(): BelongsTo
    {
        return $this->belongsTo(BookingRoom::class);
    }
}
