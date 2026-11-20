<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Preis je Rate, Zimmerkategorie, Belegung und optional Datum.
 * date = NULL: Grundpreis fuer jeden Tag. date gesetzt: Tagespreis, der den
 * Grundpreis uebersteuert. date_key ist eine von MySQL berechnete
 * Hilfsspalte (siehe Migration) und wird nie geschrieben.
 */
class RatePrice extends Model
{
    public $timestamps = false;

    protected $guarded = ['id', 'date_key'];

    protected $hidden = ['date_key'];

    protected function casts(): array
    {
        return [
            'date' => 'immutable_date:Y-m-d',
            'occupancy' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
