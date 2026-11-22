<?php

namespace App\Http\Controllers\Admin\Hotel;

use App\Domain\Hotel\Cancellation;
use App\Domain\Support\Js;
use App\Domain\Support\Money;
use App\Exceptions\HttpError;
use App\Http\Admin\AdminAuth;
use App\Http\Admin\AdminInput as In;
use App\Http\Admin\ApiRow;
use App\Http\Admin\HotelAdmin;
use App\Http\Controllers\Controller;
use App\Models\CancellationPolicy;
use App\Models\CancellationRule;
use App\Models\RatePlan;
use App\Services\Hotel\GuaranteeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * /api/admin/hotel/stornobedingungen - nach app/api/admin/hotel/stornobedingungen/route.ts.
 * Bestehende Buchungen tragen ihren eigenen Schnappschuss und bleiben von
 * Aenderungen unberuehrt.
 */
class CancellationController extends Controller
{
    /** Leer = nicht gesetzt (nicht 0 %). */
    private static function readPercent(array $body, string $key, string $label): ?string
    {
        $raw = $body[$key] ?? null;
        if ($raw === null || Js::trim(Js::toJsString($raw)) === '') {
            return null;
        }

        $value = Js::toNumber(preg_replace('/,/', '.', Js::toJsString($raw), 1));
        if (! is_finite((float) $value) || $value < 0 || $value > 100) {
            throw new HttpError(400, "{$label} muss zwischen 0 und 100 liegen.");
        }

        return Money::toFixed2((float) $value);
    }

    private static function readAmount(array $body, string $key, string $label): ?string
    {
        $raw = $body[$key] ?? null;
        if ($raw === null || Js::trim(Js::toJsString($raw)) === '') {
            return null;
        }

        $value = Js::toNumber(preg_replace('/,/', '.', Js::toJsString($raw), 1));
        if (! is_finite((float) $value) || $value < 0) {
            throw new HttpError(400, "{$label} muss eine Zahl ab 0 sein.");
        }

        return Money::toFixed2((float) $value);
    }

    private static function policies(int $hotelId): array
    {
        $policies = CancellationPolicy::query()->where('hotel_id', $hotelId)->orderBy('name')->orderBy('id')->get();
        $rules = CancellationRule::query()->whereIn('policy_id', $policies->pluck('id'))->orderBy('id')->get()->groupBy('policy_id');

        return $policies->map(function ($p) use ($rules) {
            $list = ($rules[$p->id] ?? collect())->map(fn ($r) => [
                'id' => (int) $r->id,
                'appliesFromDaysBefore' => (int) $r->applies_from_days_before,
                'basis' => $r->getRawOriginal('basis'),
                'feePercent' => $r->getRawOriginal('fee_percent'),
                'feeAmount' => $r->getRawOriginal('fee_amount'),
            ])->sortBy('appliesFromDaysBefore')->values()->all();

            $noShow = $p->getRawOriginal('no_show_fee_percent');

            return [
                'id' => (int) $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'description' => $p->description,
                'active' => (bool) $p->active,
                'noShowFeePercent' => $noShow,
                'rules' => $list,
                'preview' => Cancellation::describe(['code' => $p->code, 'name' => $p->name, 'description' => $p->description, 'noShowFeePercent' => $noShow, 'rules' => $list]),
            ];
        })->all();
    }

    private static function ownRule(int $hotelId, int $ruleId): CancellationRule
    {
        $rule = CancellationRule::query()->whereKey($ruleId)->first();

        if (! $rule || CancellationPolicy::query()->whereKey($rule->policy_id)->value('hotel_id') !== $hotelId) {
            throw new HttpError(404, 'Regel nicht gefunden.');
        }

        return $rule;
    }

    public function index(Request $request, GuaranteeService $guarantee): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::hotel();

        if (! $hotel) {
            return RoomTypesController::json(['hotelReady' => false, 'policies' => [], 'ratePlans' => []]);
        }

        $plans = RatePlan::query()->where('hotel_id', $hotel->id)->orderBy('sort_order')->orderBy('id')->get();

        return RoomTypesController::json([
            'hotelReady' => true,
            'policies' => self::policies($hotel->id),
            'ratePlans' => ApiRow::list($plans, ['id', 'code', 'name', 'cancellationPolicyId', 'active', 'cardGuaranteeRequired']),
            'paymentConfigured' => $guarantee->configured(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);

        if (($body['action'] ?? null) === 'addRule') {
            $policyId = In::id($body, 'policyId');

            if (! CancellationPolicy::query()->where('id', $policyId)->where('hotel_id', $hotel->id)->exists()) {
                throw new HttpError(404, 'Richtlinie nicht gefunden.');
            }

            $days = In::int($body, 'appliesFromDaysBefore', 'Frist', false, 1, 365);
            if ($days === null) {
                throw new HttpError(400, 'Bitte eine Frist in Tagen angeben.');
            }

            if (CancellationRule::query()->where('policy_id', $policyId)->where('applies_from_days_before', $days)->exists()) {
                throw new HttpError(409, "Für {$days} Tage gibt es bereits eine Regel.");
            }

            CancellationRule::query()->create([
                'policy_id' => $policyId,
                'applies_from_days_before' => $days,
                'basis' => In::enum($body, 'basis', 'Grundlage', Cancellation::BASES),
                'fee_percent' => self::readPercent($body, 'feePercent', 'Gebühr'),
                'fee_amount' => self::readAmount($body, 'feeAmount', 'Betrag'),
            ]);

            return RoomTypesController::json(['success' => true], 201);
        }

        $code = In::code($body, 'code', 'Code');

        if (CancellationPolicy::query()->where('hotel_id', $hotel->id)->where('code', $code)->exists()) {
            throw new HttpError(409, "Der Code „{$code}“ wird bereits verwendet.");
        }

        $policy = CancellationPolicy::query()->create([
            'hotel_id' => $hotel->id,
            'code' => $code,
            'name' => In::requiredText($body, 'name', 'Name', 120),
            'description' => In::text($body, 'description', 'Beschreibung', false, 500),
            'active' => In::bool($body, 'active'),
            'no_show_fee_percent' => self::readPercent($body, 'noShowFeePercent', 'No-Show-Gebühr'),
        ]);

        return RoomTypesController::json(['policy' => ApiRow::of($policy->fresh())], 201);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);
        $action = $body['action'] ?? null;

        if ($action === 'cardGuarantee' || $action === 'assign') {
            $ratePlanId = In::id($body, 'ratePlanId');

            if (! RatePlan::query()->where('id', $ratePlanId)->where('hotel_id', $hotel->id)->exists()) {
                throw new HttpError(404, 'Rate Plan nicht gefunden.');
            }

            if ($action === 'cardGuarantee') {
                RatePlan::query()->whereKey($ratePlanId)->update(['card_guarantee_required' => In::bool($body, 'cardGuaranteeRequired')]);

                return RoomTypesController::json(['success' => true]);
            }

            $policyId = array_key_exists('policyId', $body) && $body['policyId'] === null ? null : In::id($body, 'policyId');

            if ($policyId !== null && ! CancellationPolicy::query()->where('id', $policyId)->where('hotel_id', $hotel->id)->exists()) {
                throw new HttpError(404, 'Richtlinie nicht gefunden.');
            }

            RatePlan::query()->whereKey($ratePlanId)->update(['cancellation_policy_id' => $policyId]);

            return RoomTypesController::json(['success' => true]);
        }

        if ($action === 'updateRule') {
            $rule = self::ownRule($hotel->id, In::id($body, 'ruleId'));
            $days = In::int($body, 'appliesFromDaysBefore', 'Frist', false, 1, 365);

            $data = [
                'basis' => In::enum($body, 'basis', 'Grundlage', Cancellation::BASES),
                'fee_percent' => self::readPercent($body, 'feePercent', 'Gebühr'),
                'fee_amount' => self::readAmount($body, 'feeAmount', 'Betrag'),
            ];
            if ($days !== null) {
                $data = ['applies_from_days_before' => $days] + $data;
            }

            CancellationRule::query()->whereKey($rule->id)->update($data);

            return RoomTypesController::json(['success' => true]);
        }

        $id = In::id($body);

        if (! CancellationPolicy::query()->where('id', $id)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Richtlinie nicht gefunden.');
        }

        CancellationPolicy::query()->whereKey($id)->update([
            'name' => In::requiredText($body, 'name', 'Name', 120),
            'description' => In::text($body, 'description', 'Beschreibung', false, 500),
            'active' => In::bool($body, 'active'),
            'no_show_fee_percent' => self::readPercent($body, 'noShowFeePercent', 'No-Show-Gebühr'),
        ]);

        return RoomTypesController::json(['success' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        AdminAuth::hotel($request);
        $hotel = HotelAdmin::requireHotel();
        $body = In::body($request);

        if (($body['action'] ?? null) === 'deleteRule') {
            $rule = self::ownRule($hotel->id, In::id($body, 'ruleId'));
            CancellationRule::query()->whereKey($rule->id)->delete();

            return RoomTypesController::json(['success' => true]);
        }

        $id = In::id($body);

        if (! CancellationPolicy::query()->where('id', $id)->where('hotel_id', $hotel->id)->exists()) {
            throw new HttpError(404, 'Richtlinie nicht gefunden.');
        }

        if (RatePlan::query()->where('cancellation_policy_id', $id)->exists()) {
            throw new HttpError(409, 'Die Richtlinie ist noch einem Rate Plan zugeordnet. Bitte zuerst die Zuordnung lösen.');
        }

        CancellationPolicy::query()->whereKey($id)->delete();

        return RoomTypesController::json(['success' => true]);
    }
}
