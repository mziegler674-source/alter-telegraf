<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Gast (personenbezogene Daten - nie in Logs ausgeben). */
class Guest extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $hidden = ['id_document_no'];

    protected function casts(): array
    {
        return [
            'birth_date' => 'immutable_date:Y-m-d',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function stayGuests(): HasMany
    {
        return $this->hasMany(BookingRoomGuest::class);
    }
}
