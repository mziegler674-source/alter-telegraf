// Stornobedingungen - Port von app/admin/hotel/stornobedingungen/page.tsx.
import { apiRequest, toFormValue } from './client';
import { badgeClass } from './ui';
import { formatMoney } from '../money';

const ENDPOINT = '/api/admin/hotel/stornobedingungen';
const emptyRule = () => ({ appliesFromDaysBefore: '3', basis: 'PERCENT_OF_TOTAL', feePercent: '100', feeAmount: '' });

export const BASIS_LABELS = { PERCENT_OF_TOTAL: 'Prozent vom Gesamtbetrag', FIRST_NIGHT: 'Preis der ersten Nacht', FIXED_AMOUNT: 'fester Betrag' };

export function cancellationPage() {
    return {
        data: null,
        loading: true,
        busy: false,
        error: '',
        success: '',
        editing: null,
        form: { name: '', description: '', noShowFeePercent: '', active: true },
        newRule: {},
        BASIS_LABELS,
        badgeClass,

        init() {
            apiRequest(ENDPOINT).then((r) => this.applyResult(r));
        },

        applyResult(result) {
            if (result.ok) this.data = result.data;
            else this.error = result.error;
            this.loading = false;
        },

        async run(action, message) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await action();
            if (!result.ok) {
                this.busy = false;
                this.error = result.error;
                return;
            }
            this.applyResult(await apiRequest(ENDPOINT));
            this.busy = false;
            this.success = message;
        },

        get policies() {
            return this.data?.policies ?? [];
        },
        get ratePlans() {
            return this.data?.ratePlans ?? [];
        },

        openPolicy(p) {
            this.editing = p.id;
            this.form = { name: p.name, description: toFormValue(p.description), noShowFeePercent: toFormValue(p.noShowFeePercent), active: p.active };
        },

        savePolicy(p) {
            const form = { ...this.form };
            this.run(() => apiRequest(ENDPOINT, 'PATCH', { id: p.id, ...form }), 'Die Richtlinie wurde gespeichert.').then(() => {
                this.editing = null;
            });
        },

        ruleForm(policyId) {
            return this.newRule[policyId] ?? emptyRule();
        },

        setRule(policyId, patch) {
            this.newRule = { ...this.newRule, [policyId]: { ...this.ruleForm(policyId), ...patch } };
        },

        setRuleValue(policyId, value) {
            this.setRule(policyId, this.ruleForm(policyId).basis === 'FIXED_AMOUNT' ? { feeAmount: value } : { feePercent: value });
        },

        fee(rule) {
            return rule.basis === 'FIXED_AMOUNT' ? formatMoney(rule.feeAmount ?? 0) : rule.basis === 'FIRST_NIGHT' ? 'erste Nacht' : `${Number(rule.feePercent ?? 0)} %`;
        },

        deleteRule(rule) {
            if (!window.confirm('Diese Frist wirklich löschen?')) return;
            this.run(() => apiRequest(ENDPOINT, 'DELETE', { action: 'deleteRule', ruleId: rule.id }), 'Die Frist wurde gelöscht.');
        },

        addRule(policyId) {
            const rule = { ...this.ruleForm(policyId) };
            this.run(() => apiRequest(ENDPOINT, 'POST', { action: 'addRule', policyId, ...rule }), 'Die Frist wurde hinzugefügt.');
        },

        assign(plan, value) {
            this.run(
                () => apiRequest(ENDPOINT, 'PATCH', { action: 'assign', ratePlanId: plan.id, policyId: value === '' ? null : Number(value) }),
                'Die Zuordnung wurde gespeichert.',
            );
        },

        cardGuarantee(plan, required) {
            this.run(
                () => apiRequest(ENDPOINT, 'PATCH', { action: 'cardGuarantee', ratePlanId: plan.id, cardGuaranteeRequired: required }),
                required ? 'Für diesen Rate Plan ist jetzt eine Kreditkarte nötig.' : 'Für diesen Rate Plan ist keine Kreditkarte mehr nötig.',
            );
        },
    };
}
