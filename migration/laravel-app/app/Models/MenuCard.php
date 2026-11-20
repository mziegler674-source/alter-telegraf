<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Speisekarte als PDF in der Datenbank (data, MEDIUMBLOB). */
class MenuCard extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** Dateiinhalt nie in JSON/Arrays ausgeben. */
    protected $hidden = ['data'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'size_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
            'uploaded_at' => 'immutable_datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
