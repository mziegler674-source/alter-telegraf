{{-- /admin/hotel/stornobedingungen - Port von app/admin/hotel/stornobedingungen/page.tsx. --}}
@extends('layouts.hotel-admin')

@php($ic = 'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60')

@section('hotel')
<div x-data="cancellationPage">
    <x-admin.page-intro eyebrow="Hotel" title="Stornobedingungen" description="Fristen und Gebühren der Stornierung. Die Werte gelten sofort für neue Buchungen. Bereits bestehende Buchungen behalten die Bedingungen, die beim Buchen galten." />

    <div class="mt-8 space-y-3">
        <template x-if="!loading && data?.hotelReady === false"><x-admin.hotel-missing /></template>
        <template x-if="error"><x-admin.alert kind="error" x-text="error" /></template>
        <template x-if="success"><x-admin.alert kind="success" x-text="`✓ ${success}`" /></template>
    </div>

    <template x-if="loading"><div class="mt-8"><x-admin.empty-state title="Wird geladen..." /></div></template>
    <template x-if="!loading && policies.length === 0">
        <div class="mt-8"><x-admin.empty-state title="Noch keine Richtlinie">Legen Sie mit dem Seed-Skript die Standardbedingungen an.</x-admin.empty-state></div>
    </template>

    <template x-for="policy in (loading ? [] : policies)" :key="policy.id">
        <x-admin.card class="mt-8">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex items-center gap-3">
                        <h2 class="font-serif text-2xl" x-text="policy.name"></h2>
                        <span :class="badgeClass(policy.active ? 'green' : 'gray')" x-text="policy.active ? 'Aktiv' : 'Inaktiv'"></span>
                    </div>
                    <p class="mt-1 font-mono text-xs text-[#756f64]" x-text="policy.code"></p>
                </div>
                <template x-if="editing === policy.id">
                    <div class="flex gap-2">
                        <x-admin.button x-bind:disabled="busy" x-on:click="savePolicy(policy)">Speichern</x-admin.button>
                        <x-admin.button variant="secondary" x-on:click="editing = null">Abbrechen</x-admin.button>
                    </div>
                </template>
                <template x-if="editing !== policy.id">
                    <x-admin.button variant="secondary" x-on:click="openPolicy(policy)">Bearbeiten</x-admin.button>
                </template>
            </div>

            <template x-if="editing === policy.id">
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <x-admin.field label="Name"><input x-bind:value="form.name" x-on:input="form.name = $event.target.value" class="{{ $ic }}"></x-admin.field>
                    <x-admin.field label="Gebühr bei Nichtanreise (%)"><input x-bind:value="form.noShowFeePercent" x-on:input="form.noShowFeePercent = $event.target.value" placeholder="z. B. 100" class="{{ $ic }}"></x-admin.field>
                    <div class="sm:col-span-2">
                        <x-admin.field label="Beschreibung (intern)"><input x-bind:value="form.description" x-on:input="form.description = $event.target.value" class="{{ $ic }}"></x-admin.field>
                    </div>
                    <x-admin.checkbox label="Aktiv" model="form.active" />
                </div>
            </template>

            <div class="mt-6 rounded-xl border border-[#211f1b]/10 bg-[#f5f1e8] p-5">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">So steht es auf der Buchungsseite</p>
                <ul class="mt-3 space-y-1 text-sm leading-6">
                    <template x-for="zeile in policy.preview" :key="zeile"><li x-text="zeile"></li></template>
                </ul>
            </div>

            <div class="mt-6">
                <p class="text-xs font-bold uppercase tracking-wider text-[#756f64]">Fristen und Gebühren</p>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead class="bg-[#e9e2d5] text-xs uppercase tracking-wider text-[#756f64]">
                            <tr>
                                <th class="px-4 py-3">Ab weniger als … Tagen vor Anreise</th>
                                <th class="px-4 py-3">Grundlage</th>
                                <th class="px-4 py-3">Gebühr</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#211f1b]/10">
                            <template x-for="rule in policy.rules" :key="rule.id">
                                <tr>
                                    <td class="px-4 py-3 font-semibold" x-text="rule.appliesFromDaysBefore"></td>
                                    <td class="px-4 py-3" x-text="BASIS_LABELS[rule.basis]"></td>
                                    <td class="px-4 py-3" x-text="fee(rule)"></td>
                                    <td class="px-4 py-3 text-right"><x-admin.button small variant="danger" x-bind:disabled="busy" x-on:click="deleteRule(rule)">Löschen</x-admin.button></td>
                                </tr>
                            </template>
                            <template x-if="policy.rules.length === 0">
                                <tr><td colspan="4" class="px-4 py-4 text-[#756f64]">Ohne Frist ist jede Stornierung kostenlos.</td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="mt-4 grid gap-3 rounded-xl border border-[#211f1b]/10 bg-white p-4 sm:grid-cols-4">
                    <x-admin.field label="Ab weniger als … Tagen">
                        <input x-bind:value="ruleForm(policy.id).appliesFromDaysBefore" x-on:input="setRule(policy.id, { appliesFromDaysBefore: $event.target.value })" class="{{ $ic }}">
                    </x-admin.field>
                    <x-admin.field label="Grundlage">
                        <select x-effect="$el.value = ruleForm(policy.id).basis" x-on:change="setRule(policy.id, { basis: $event.target.value })" class="{{ $ic }}">
                            @foreach (\App\Domain\Hotel\Cancellation::BASIS_LABELS as $basis => $label)
                                <option value="{{ $basis }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </x-admin.field>
                    <label class="block">
                        <span class="text-sm font-bold" x-text="ruleForm(policy.id).basis === 'FIXED_AMOUNT' ? 'Betrag (€)' : 'Gebühr (%)'"></span>
                        <input x-bind:value="ruleForm(policy.id).basis === 'FIXED_AMOUNT' ? ruleForm(policy.id).feeAmount : ruleForm(policy.id).feePercent" x-on:input="setRuleValue(policy.id, $event.target.value)" class="{{ $ic }}">
                    </label>
                    <div class="flex items-end"><x-admin.button x-bind:disabled="busy" x-on:click="addRule(policy.id)">+ Frist</x-admin.button></div>
                </div>
            </div>
        </x-admin.card>
    </template>

    <template x-if="ratePlans.length > 0">
        <x-admin.card class="mt-8">
            <h2 class="font-serif text-2xl">Zuordnung</h2>
            <p class="mt-1 text-sm text-[#756f64]">Welche Richtlinie gilt für welchen Rate Plan. Die Buchungsstrecke verwendet den Standard-Rate-Plan.</p>
            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <template x-for="plan in ratePlans" :key="plan.id">
                    <div class="rounded-xl border border-[#211f1b]/10 bg-white p-4">
                        <p class="font-semibold" x-text="plan.name"></p>
                        <p class="mt-1 font-mono text-xs text-[#756f64]" x-text="plan.code"></p>
                        <select x-effect="const v = String(plan.cancellationPolicyId ?? ''); policies; $nextTick(() => { $el.value = v })" x-bind:disabled="busy" x-on:change="assign(plan, $event.target.value)" class="{{ $ic }} mt-3">
                            <option value="">Keine Stornierungsbedingung</option>
                            <template x-for="policy in policies" :key="policy.id"><option :value="policy.id" x-text="policy.name"></option></template>
                        </select>
                        <div class="mt-4 border-t border-[#211f1b]/10 pt-4">
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl bg-[#e9e2d5] p-4">
                                <input type="checkbox" x-effect="$el.checked = plan.cardGuaranteeRequired" x-on:change="cardGuarantee(plan, $event.target.checked)" class="mt-0.5 h-5 w-5 accent-[#b08a4a]">
                                <span><span class="block font-semibold">Kreditkarte als Garantie verlangen</span></span>
                            </label>
                            <template x-if="plan.cardGuaranteeRequired && data?.paymentConfigured === false">
                                <p class="mt-2 text-sm text-red-700">Es ist kein Zahlungsanbieter eingerichtet. Buchungen über diesen Rate Plan sind derzeit nicht möglich.</p>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </x-admin.card>
    </template>
</div>
@endsection
