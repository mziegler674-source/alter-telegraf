<?php

namespace App\Models;

use App\Enums\PromotionChannel;
use App\Enums\PromotionType;
use App\Models\Concerns\SetsUpdatedAtOnlyOnChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Aktion. Genau eine Groesse wirkt: discount_percent ODER discount_amount
 * (fester Betrag einmal je Aufenthalt, nur auf den Zimmerpreis). Die Regel
 * sichert zusaetzlich der CHECK promotion_exactly_one_discount.
 */
class Promotion extends Model
{
    use SetsUpdatedAtOnlyOnChange;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'channel' => PromotionChannel::class,
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'booking_from' => 'immutable_date:Y-m-d',
            'booking_to' => 'immutable_date:Y-m-d',
            'stay_from' => 'immutable_date:Y-m-d',
            'stay_to' => 'immutable_date:Y-m-d',
            'arrival_to' => 'immutable_date:Y-m-d',
            'departure_from' => 'immutable_date:Y-m-d',
            'min_stay_nights' => 'integer',
            'max_stay_nights' => 'integer',
            'early_booker_days' => 'integer',
            'last_minute_days' => 'integer',
            'requires_code' => 'boolean',
            'active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }

    public function roomTypeLinks(): HasMany
    {
        return $this->hasMany(PromotionRoomType::class);
    }

    public function ratePlanLinks(): HasMany
    {
        return $this->hasMany(PromotionRatePlan::class);
    }

    public function roomTypes(): BelongsToMany
    {
        return $this->belongsToMany(RoomType::class, 'promotion_room_types');
    }

    public function ratePlans(): BelongsToMany
    {
        return $this->belongsToMany(RatePlan::class, 'promotion_rate_plans');
    }
}
