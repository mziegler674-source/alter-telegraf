<?php

namespace App\Models;

use App\Models\Concerns\SetsUpdatedAtOnlyOnChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Hotel extends Model
{
    use SetsUpdatedAtOnlyOnChange;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'default_vat_rate' => 'decimal:2',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Exklusive Zeilensperre auf die Hotelzeile bis zum Commit.
     *
     * Entspricht dem Schreibzugriff auf hotel.updatedAt in der Quelle
     * (lib/hotel/booking-service.ts): serialisiert gleichzeitige
     * Buchungsversuche, damit zwei Anfragen nie dieselbe letzte Kapazitaet
     * sehen. Nur innerhalb einer Transaktion aufrufen.
     */
    public function scopeLockedForBooking(Builder $query, int $hotelId): Builder
    {
        return $query->whereKey($hotelId)->lockForUpdate();
    }

    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function amenities(): HasMany
    {
        return $this->hasMany(Amenity::class);
    }

    public function ratePlans(): HasMany
    {
        return $this->hasMany(RatePlan::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function channelMappings(): HasMany
    {
        return $this->hasMany(ChannelMapping::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(ServiceItem::class);
    }

    public function policies(): HasMany
    {
        return $this->hasMany(CancellationPolicy::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(HotelUser::class);
    }
}
