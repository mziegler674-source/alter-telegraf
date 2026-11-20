<?php

namespace App\Models;

use App\Enums\BedType;
use App\Enums\MealPlan;
use App\Enums\PricingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gebuchte Zimmerkategorie. room_id ist bei Online-Buchungen zunaechst
 * leer; das PMS teilt danach ein physisches Zimmer passend zu bed_type zu.
 */
class BookingRoom extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'check_in' => 'immutable_date:Y-m-d',
            'check_out' => 'immutable_date:Y-m-d',
            'adults' => 'integer',
            'children' => 'integer',
            'bed_type' => BedType::class,
            'pricing_mode_snapshot' => PricingMode::class,
            'meal_plan_snapshot' => MealPlan::class,
            'total_amount' => 'decimal:2',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    public function nights(): HasMany
    {
        return $this->hasMany(BookingRoomNight::class);
    }

    public function guests(): HasMany
    {
        return $this->hasMany(BookingRoomGuest::class);
    }

    public function extras(): HasMany
    {
        return $this->hasMany(BookingExtra::class);
    }
}
