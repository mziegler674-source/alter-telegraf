<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kategorie-Inventar je Tag (Website und Kanaele). */
class Inventory extends Model
{
    public $timestamps = false;

    protected $table = 'inventories';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date:Y-m-d',
            'allotment' => 'integer',
            'booked' => 'integer',
            'stop_sell' => 'boolean',
            'min_stay' => 'integer',
            'closed_to_arrival' => 'boolean',
            'closed_to_departure' => 'boolean',
        ];
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
