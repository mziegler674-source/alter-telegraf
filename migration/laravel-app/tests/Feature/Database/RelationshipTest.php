<?php

namespace Tests\Feature\Database;

use App\Models\Amenity;
use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomNight;
use App\Models\CancellationPolicy;
use App\Models\CancellationRule;
use App\Models\ChannelMapping;
use App\Models\DailyMenu;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\HotelUser;
use App\Models\Inventory;
use App\Models\MenuCard;
use App\Models\MenuItem;
use App\Models\MenuTemplate;
use App\Models\PaymentEvent;
use App\Models\Promotion;
use App\Models\PromotionRatePlan;
use App\Models\PromotionRoomType;
use App\Models\RatePlan;
use App\Models\RatePrice;
use App\Models\Reservation;
use App\Models\Restaurant;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomType;
use App\Models\RoomTypeAmenity;
use App\Models\RoomTypeImage;
use App\Models\ServiceItem;
use App\Models\SyncJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Jede Eloquent-Beziehung einzeln: Typ, Schluessel und das tatsaechlich
 * geladene Gegenstueck - in beide Richtungen.
 */
class RelationshipTest extends TestCase
{
    use RefreshDatabase;

    private array $m = [];

    protected function setUp(): void
    {
        parent::setUp();

        $r = Restaurant::create(['name' => 'R', 'slug' => 'r']);
        $user = new User(['email' => 'u@test.invalid']);
        $user->forceFill(['password_hash' => 'x', 'role' => 'admin', 'restaurant_id' => $r->id])->save();

        $h = Hotel::create(['name' => 'H', 'slug' => 'h', 'street' => 'S 1', 'postal_code' => '8010', 'city' => 'Graz']);
        $rt = RoomType::create(['hotel_id' => $h->id, 'code' => 'DZ', 'name' => 'DZ', 'slug' => 'dz', 'standard_occupancy' => 2, 'max_occupancy' => 2]);
        $room = Room::create(['hotel_id' => $h->id, 'room_type_id' => $rt->id, 'number' => '15', 'bed_type' => 'DOPPELBETT', 'max_occupancy' => 2, 'bed_configuration' => '1 Doppelbett']);
        $am = Amenity::create(['hotel_id' => $h->id, 'code' => 'WLAN', 'name' => 'WLAN']);
        $rta = RoomTypeAmenity::create(['room_type_id' => $rt->id, 'amenity_id' => $am->id]);
        $img = RoomTypeImage::create(['room_type_id' => $rt->id, 'url' => 'https://example.invalid/x.jpg']);
        $cp = CancellationPolicy::create(['hotel_id' => $h->id, 'code' => 'STD', 'name' => 'Std']);
        $cr = CancellationRule::create(['policy_id' => $cp->id, 'applies_from_days_before' => 3, 'fee_percent' => '100.00']);
        $rp = RatePlan::create(['hotel_id' => $h->id, 'code' => 'STD', 'name' => 'Std', 'cancellation_policy_id' => $cp->id]);
        $price = RatePrice::create(['rate_plan_id' => $rp->id, 'room_type_id' => $rt->id, 'occupancy' => 2, 'amount' => '139.00']);
        $inv = Inventory::create(['room_type_id' => $rt->id, 'date' => '2026-12-01', 'allotment' => 1]);
        $promo = Promotion::create(['hotel_id' => $h->id, 'code' => 'P', 'name' => 'P', 'type' => 'BASIC', 'discount_percent' => '10.00']);
        $prt = PromotionRoomType::create(['promotion_id' => $promo->id, 'room_type_id' => $rt->id]);
        $prp = PromotionRatePlan::create(['promotion_id' => $promo->id, 'rate_plan_id' => $rp->id]);
        $svc = ServiceItem::create(['hotel_id' => $h->id, 'code' => 'BREAKFAST', 'name' => 'F', 'price' => '15.00', 'unit' => 'PER_PERSON_NIGHT']);
        $cm = ChannelMapping::create(['hotel_id' => $h->id, 'provider' => 'mock', 'room_type_id' => $rt->id, 'rate_plan_id' => $rp->id, 'external_property_id' => 'X', 'external_room_type_id' => 'Y']);
        $block = RoomBlock::create(['room_id' => $room->id, 'start_date' => '2026-12-01', 'end_date' => '2026-12-02', 'reason' => 'MAINTENANCE']);
        $hu = HotelUser::create(['email' => 'hu@test.invalid', 'password_hash' => 'x', 'hotel_id' => $h->id]);
        $g = Guest::create(['first_name' => 'G', 'last_name' => 'T']);
        $b = Booking::create(['hotel_id' => $h->id, 'booking_number' => 'AT-1', 'guest_id' => $g->id, 'check_in' => '2026-12-05', 'check_out' => '2026-12-06',
            'rooms_total' => '139.00', 'extras_total' => '0.00', 'discount_total' => '0.00', 'total_amount' => '139.00']);
        $br = BookingRoom::create(['booking_id' => $b->id, 'room_type_id' => $rt->id, 'room_id' => $room->id, 'rate_plan_id' => $rp->id,
            'check_in' => '2026-12-05', 'check_out' => '2026-12-06', 'pricing_mode_snapshot' => 'PER_ROOM', 'meal_plan_snapshot' => 'ROOM_ONLY', 'total_amount' => '139.00']);
        $brn = BookingRoomNight::create(['booking_room_id' => $br->id, 'date' => '2026-12-05', 'amount' => '139.00', 'occupancy_snapshot' => 2]);
        $brg = BookingRoomGuest::create(['booking_room_id' => $br->id, 'guest_id' => $g->id, 'is_primary' => true]);
        $be = BookingExtra::create(['booking_id' => $b->id, 'booking_room_id' => $br->id, 'service_item_id' => $svc->id, 'unit_price' => '15.00', 'unit_snapshot' => 'PER_PERSON_NIGHT', 'total_amount' => '15.00']);
        $pe = PaymentEvent::create(['provider' => 'stripe', 'event_id' => 'evt_test', 'event_type' => 'setup_intent.succeeded', 'booking_id' => $b->id]);
        $sj = SyncJob::create(['provider' => 'mock', 'direction' => 'OUTBOUND', 'operation' => 'AVAILABILITY_PUSH', 'booking_id' => $b->id]);
        $dm = DailyMenu::create(['restaurant_id' => $r->id, 'weekday' => 1, 'dish' => 'D', 'price' => '9,90']);
        $mt = MenuTemplate::create(['restaurant_id' => $r->id, 'dish' => 'D', 'price' => '9,90']);
        $mi = MenuItem::create(['restaurant_id' => $r->id, 'menu' => 'SPEISEKARTE', 'name' => 'N', 'price' => '9.90']);
        $mc = MenuCard::create(['restaurant_id' => $r->id, 'slug' => 'k', 'title' => 'K']);
        $res = Reservation::create(['restaurant_id' => $r->id, 'first_name' => 'A', 'last_name' => 'B', 'email' => 'r@test.invalid', 'phone' => '+43', 'reservation_date' => '2026-12-01 00:00:00', 'reservation_time' => '18:00', 'guests' => 2]);

        $this->m = compact('r', 'user', 'h', 'rt', 'room', 'am', 'rta', 'img', 'cp', 'cr', 'rp', 'price', 'inv', 'promo', 'prt', 'prp', 'svc', 'cm', 'block', 'hu', 'g', 'b', 'br', 'brn', 'brg', 'be', 'pe', 'sj', 'dm', 'mt', 'mi', 'mc', 'res');
    }

    private function belongs(object $child, string $relation, object $parent, string $foreignKey): void
    {
        $rel = $child->{$relation}();
        $this->assertInstanceOf(BelongsTo::class, $rel, get_class($child)."::{$relation}");
        $this->assertSame($foreignKey, $rel->getForeignKeyName(), get_class($child)."::{$relation} Schluessel");
        $this->assertTrue($child->fresh()->{$relation}->is($parent), get_class($child)."::{$relation} laedt das richtige Gegenstueck");
    }

    private function hasMany(object $parent, string $relation, object $child): void
    {
        $this->assertInstanceOf(HasMany::class, $parent->{$relation}(), get_class($parent)."::{$relation}");
        $this->assertTrue($parent->fresh()->{$relation}->contains($child), get_class($parent)."::{$relation} enthaelt das Kind");
    }

    #[Test]
    public function restaurant_beziehungen(): void
    {
        extract($this->m);
        foreach ([['users', $user], ['dailyMenus', $dm], ['menuTemplates', $mt], ['menuItems', $mi], ['menuCards', $mc], ['reservations', $res]] as [$rel, $child]) {
            $this->hasMany($r, $rel, $child);
            $this->belongs($child, 'restaurant', $r, 'restaurant_id');
        }
    }

    #[Test]
    public function hotel_beziehungen(): void
    {
        extract($this->m);
        foreach ([['roomTypes', $rt], ['rooms', $room], ['amenities', $am], ['ratePlans', $rp], ['bookings', $b], ['channelMappings', $cm],
            ['services', $svc], ['policies', $cp], ['promotions', $promo], ['users', $hu]] as [$rel, $child]) {
            $this->hasMany($h, $rel, $child);
            $this->belongs($child, 'hotel', $h, 'hotel_id');
        }
    }

    #[Test]
    public function zimmerkategorie_und_zimmer(): void
    {
        extract($this->m);
        foreach ([['rooms', $room], ['amenityLinks', $rta], ['images', $img], ['prices', $price], ['inventory', $inv], ['bookedAs', $br], ['channelMappings', $cm]] as [$rel, $child]) {
            $this->hasMany($rt, $rel, $child);
            $this->belongs($child, 'roomType', $rt, 'room_type_id');
        }
        $this->hasMany($room, 'bookingRooms', $br);
        $this->hasMany($room, 'blocks', $block);
        $this->belongs($block, 'room', $room, 'room_id');
        $this->belongs($br, 'room', $room, 'room_id');
        $this->belongs($rta, 'amenity', $am, 'amenity_id');
    }

    #[Test]
    public function viele_zu_viele_beziehungen(): void
    {
        extract($this->m);
        foreach ([[$rt, 'amenities', $am, 'room_type_amenities'], [$am, 'roomTypes', $rt, 'room_type_amenities'],
            [$rt, 'promotions', $promo, 'promotion_room_types'], [$promo, 'roomTypes', $rt, 'promotion_room_types'],
            [$rp, 'promotions', $promo, 'promotion_rate_plans'], [$promo, 'ratePlans', $rp, 'promotion_rate_plans']] as [$model, $rel, $other, $table]) {
            $relation = $model->{$rel}();
            $this->assertInstanceOf(BelongsToMany::class, $relation);
            $this->assertSame($table, $relation->getTable());
            $this->assertTrue($model->fresh()->{$rel}->contains($other), get_class($model)."::{$rel}");
        }
        $this->hasMany($promo, 'roomTypeLinks', $prt);
        $this->hasMany($promo, 'ratePlanLinks', $prp);
        $this->belongs($prt, 'promotion', $promo, 'promotion_id');
        $this->belongs($prp, 'ratePlan', $rp, 'rate_plan_id');
    }

    #[Test]
    public function storno_und_raten(): void
    {
        extract($this->m);
        $this->hasMany($cp, 'rules', $cr);
        $this->belongs($cr, 'policy', $cp, 'policy_id');
        $this->hasMany($cp, 'ratePlans', $rp);
        $this->belongs($rp, 'cancellationPolicy', $cp, 'cancellation_policy_id');
        $this->hasMany($rp, 'prices', $price);
        $this->belongs($price, 'ratePlan', $rp, 'rate_plan_id');
        $this->hasMany($rp, 'bookingRooms', $br);
        $this->belongs($br, 'ratePlan', $rp, 'rate_plan_id');
        $this->hasMany($rp, 'channelMappings', $cm);
        $this->belongs($cm, 'ratePlan', $rp, 'rate_plan_id');
    }

    #[Test]
    public function buchung_und_positionen(): void
    {
        extract($this->m);
        $this->belongs($b, 'guest', $g, 'guest_id');
        $this->hasMany($g, 'bookings', $b);
        $this->hasMany($g, 'stayGuests', $brg);
        foreach ([['rooms', $br], ['extras', $be], ['paymentEvents', $pe], ['syncJobs', $sj]] as [$rel, $child]) {
            $this->hasMany($b, $rel, $child);
            $this->belongs($child, 'booking', $b, 'booking_id');
        }
        foreach ([['nights', $brn], ['guests', $brg], ['extras', $be]] as [$rel, $child]) {
            $this->hasMany($br, $rel, $child);
            $this->belongs($child, 'bookingRoom', $br, 'booking_room_id');
        }
        $this->belongs($brg, 'guest', $g, 'guest_id');
        $this->belongs($be, 'serviceItem', $svc, 'service_item_id');
        $this->hasMany($svc, 'bookingExtras', $be);
    }

    #[Test]
    public function loeschregeln_der_beziehungen(): void
    {
        extract($this->m);

        // SET NULL: Zahlungsereignis und Sync-Auftrag bleiben, Bezug wird leer.
        $b->delete();
        $this->assertNull($pe->fresh()->booking_id);
        $this->assertNull($sj->fresh()->booking_id);
        // CASCADE: Buchungszimmer, Naechte, Gaeste, Extras gehen mit.
        $this->assertNull($br->fresh());
        $this->assertNull($brn->fresh());
        $this->assertNull($brg->fresh());
        $this->assertNull($be->fresh());

        // SET NULL: Stornorichtlinie geloescht -> Rate Plan bleibt ohne Richtlinie.
        $cp->delete();
        $this->assertNull($rp->fresh()->cancellation_policy_id);
        $this->assertNull($cr->fresh());
    }

    #[Test]
    public function sensible_felder_werden_nicht_serialisiert(): void
    {
        extract($this->m);
        $this->assertArrayNotHasKey('password_hash', $hu->toArray());
        $this->assertArrayNotHasKey('data', $img->toArray());
        $this->assertArrayNotHasKey('data', $mc->toArray());
        $this->assertArrayNotHasKey('payment_method_ref', $b->toArray());
        $this->assertArrayNotHasKey('id_document_no', $g->toArray());
        $this->assertArrayNotHasKey('date_key', $price->toArray());
    }
}
