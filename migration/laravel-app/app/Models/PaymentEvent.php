<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Idempotenzprotokoll verarbeiteter Anbieter-Ereignisse (z. B. Stripe).
 * Bewusst OHNE Nutzdaten: Ein Stripe-Objekt enthaelt das Ablaufdatum der
 * Karte, das nirgends gespeichert werden darf.
 */
class PaymentEvent extends Model
{
    public const CREATED_AT = 'processed_at';

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['processed_at' => 'immutable_datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
