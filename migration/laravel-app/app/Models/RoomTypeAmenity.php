<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Zuordnung Zimmerkategorie <-> Ausstattung (mit eigener id wie in der Quelle). */
class RoomTypeAmenity extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function amenity(): BelongsTo
    {
        return $this->belongsTo(Amenity::class);
    }
}
