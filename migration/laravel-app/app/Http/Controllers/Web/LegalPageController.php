<?php

namespace App\Http\Controllers\Web;

use App\Domain\Hotel\Cancellation;
use App\Domain\Hotel\CityTax;
use App\Http\Controllers\Controller;
use App\Models\CancellationPolicy;
use App\Models\Hotel;
use App\Models\RatePlan;
use Illuminate\View\View;
use IntlDateFormatter;

/**
 * Rechtliche Seiten mit Daten aus der Datenbank. Rein lesend.
 */
class LegalPageController extends Controller
{
    /** app/agb/page.tsx: An-/Abreisezeiten und Waehrung aus der Hoteltabelle. */
    public function agb(): View
    {
        $hotel = Hotel::query()->orderBy('id')->first(['check_in_from', 'check_out_until', 'currency']);
        $short = fn ($value) => substr((string) ($value ?? ''), 0, 5);

        return view('public.legal.agb', ['zeiten' => [
            'anreiseAb' => $short($hotel?->check_in_from) ?: '16:00',
            'abreiseBis' => $short($hotel?->check_out_until) ?: '12:00',
            'waehrung' => $hotel?->currency ?? 'EUR',
        ]]);
    }

    /**
     * app/stornobedingungen/page.tsx: aktive Richtlinien, die an einem
     * aktiven Tarif haengen, Text aus denselben Regeln wie die Buchungsstrecke.
     */
    public function stornobedingungen(): View
    {
        $plans = RatePlan::query()->where('active', true)->orderBy('id')->get(['id', 'name', 'cancellation_policy_id']);

        $richtlinien = CancellationPolicy::query()->where('active', true)->with('rules')->orderBy('id')->get()
            ->map(function (CancellationPolicy $p) use ($plans) {
                $rules = $p->rules->map(fn ($r) => [
                    'appliesFromDaysBefore' => $r->applies_from_days_before,
                    'basis' => $r->basis->value,
                    'feePercent' => $r->fee_percent,
                    'feeAmount' => $r->fee_amount,
                ])->all();

                return [
                    'name' => $p->name,
                    'beschreibung' => $p->description,
                    'zeilen' => Cancellation::describe([
                        'code' => (string) $p->id, 'name' => $p->name, 'description' => $p->description,
                        'rules' => $rules, 'noShowFeePercent' => $p->no_show_fee_percent,
                    ]),
                    'freieTage' => Cancellation::freeUntilDaysBefore($rules),
                    'tarife' => $plans->where('cancellation_policy_id', $p->id)->pluck('name')->all(),
                ];
            })
            // Eine Richtlinie ohne aktiven Tarif betrifft keinen Gast.
            ->filter(fn ($r) => $r['tarife'] !== [])->values()->all();

        $rates = CityTax::RATES;
        $later = end($rates) ?: null;

        return view('public.legal.stornobedingungen', [
            'richtlinien' => $richtlinien,
            'abgabeHeute' => $rates[0]['amount'],
            'abgabeSpaeter' => $later,
            // new Date(from).toLocaleDateString("de-AT", { day, month: "long", year }) -> "1. Jänner 2027"
            'abgabeSpaeterDatum' => $later ? (new IntlDateFormatter('de_AT', IntlDateFormatter::LONG, IntlDateFormatter::NONE, 'UTC', null, 'd. MMMM y'))
                ->format(new \DateTimeImmutable($later['from'].' 00:00:00', new \DateTimeZone('UTC'))) : null,
        ]);
    }
}
