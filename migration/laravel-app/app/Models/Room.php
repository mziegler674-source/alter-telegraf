<?php

namespace App\Models;

use App\Enums\BedType;
use App\Enums\RoomStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Physisches Zimmer. bed_type und max_occupancy sind fix hinterlegt und im
 * Admin nur sichtbar; die Zuteilung muss max_occupancy beachten.
 */
class Room extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'floor' => 'integer',
            'bed_type' => BedType::class,
            'max_occupancy' => 'integer',
            'status' => RoomStatus::class,
            'active' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function bookingRooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class);
    }

    public function blocks(): HasMany
    {
        return $this->hasMany(RoomBlock::class);
    }
}
