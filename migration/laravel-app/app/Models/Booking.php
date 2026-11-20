<?php

namespace App\Models;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\SetsUpdatedAtOnlyOnChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Buchung. Betraege sind DECIMAL(10,2) und werden als String gelesen
 * (Cast decimal:2) - niemals als float rechnen.
 *
 * Karte: nur card_brand und card_last4. Kartennummer, CVC und Ablaufdatum
 * werden NIEMALS gespeichert.
 */
class Booking extends Model
{
    use SetsUpdatedAtOnlyOnChange;

    protected $guarded = ['id'];

    protected $hidden = ['payment_customer_ref', 'payment_method_ref'];

    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'check_in' => 'immutable_date:Y-m-d',
            'check_out' => 'immutable_date:Y-m-d',
            'adults' => 'integer',
            'children' => 'integer',
            'rooms_total' => 'decimal:2',
            'extras_total' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_authorized_at' => 'immutable_datetime',
            'payment_charged_at' => 'immutable_datetime',
            'deposit_due' => 'decimal:2',
            'deposit_paid_at' => 'immutable_datetime',
            'cancellation_policy_snapshot' => 'array',
            'cancelled_at' => 'immutable_datetime',
            'cancellation_fee' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(BookingRoom::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(BookingExtra::class);
    }

    public function paymentEvents(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function syncJobs(): HasMany
    {
        return $this->hasMany(SyncJob::class);
    }
}
