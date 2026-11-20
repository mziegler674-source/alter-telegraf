<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Zimmerfoto als Datei in der Datenbank (data, MEDIUMBLOB) oder externe url. */
class RoomTypeImage extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
            'size_bytes' => 'integer',
            'uploaded_at' => 'immutable_datetime',
        ];
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }
}
