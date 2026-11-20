<?php

namespace App\Models;

use App\Models\Concerns\SetsUpdatedAtOnlyOnChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zuordnung interne <-> externe Zimmerart eines Vertriebskanals.
 * sync_status: UNVERIFIED, CONFIRMED, DISABLED. Erst CONFIRMED wird
 * uebertragen. Keine Zugangsdaten in dieser Tabelle.
 */
class ChannelMapping extends Model
{
    use SetsUpdatedAtOnlyOnChange;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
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

    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }
}
