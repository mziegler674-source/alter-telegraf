<?php

namespace App\Models;

use App\Enums\CancellationBasis;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Greift, wenn bis zur Anreise weniger als applies_from_days_before Tage
 * verbleiben. Greifen mehrere, gilt die mit dem kleinsten Wert. Greift
 * keine, ist die Stornierung kostenlos.
 */
class CancellationRule extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'applies_from_days_before' => 'integer',
            'basis' => CancellationBasis::class,
            'fee_percent' => 'decimal:2',
            'fee_amount' => 'decimal:2',
        ];
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(CancellationPolicy::class, 'policy_id');
    }
}
