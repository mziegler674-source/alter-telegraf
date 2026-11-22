// Zimmerarten - Port von app/admin/hotel/zimmerarten/page.tsx.
import { apiRequest, toFormValue } from './client';
import { PRICING_MODES, PRICING_MODE_LABELS, crud, slugify } from './crud';

const URL = '/api/admin/hotel/zimmerarten';

const emptyForm = () => ({
    code: '', name: '', slug: '', shortDescription: '', description: '', standardOccupancy: '1', maxOccupancy: '1',
    maxAdults: '', maxChildren: '', bedConfiguration: '', sizeSqm: '', pricingMode: 'PER_ROOM', breakfastIncluded: true,
    channelCode: '', sortOrder: '0', active: true,
});

function toForm(t) {
    return {
        code: t.code, name: t.name, slug: t.slug,
        shortDescription: toFormValue(t.shortDescription), description: toFormValue(t.description),
        standardOccupancy: String(t.standardOccupancy), maxOccupancy: String(t.maxOccupancy),
        maxAdults: toFormValue(t.maxAdults), maxChildren: toFormValue(t.maxChildren),
        bedConfiguration: toFormValue(t.bedConfiguration), sizeSqm: toFormValue(t.sizeSqm),
        pricingMode: t.pricingMode, breakfastIncluded: t.breakfastIncluded, channelCode: toFormValue(t.channelCode),
        sortOrder: String(t.sortOrder), active: t.active,
    };
}

export function roomTypesPage() {
    return {
        ...crud(URL, function (data) {
            this.roomTypes = data.roomTypes;
            this.hotelReady = data.hotelReady;
        }),
        roomTypes: [],
        hotelReady: true,
        editingId: null,
        form: emptyForm(),
        slugTouched: false,
        PRICING_MODES,
        PRICING_MODE_LABELS,

        nameChanged() {
            if (!this.slugTouched) this.form.slug = slugify(String(this.form.name));
        },

        openForm(t) {
            this.error = '';
            this.success = '';
            this.editingId = t ? t.id : 'new';
            this.form = t ? toForm(t) : emptyForm();
            this.slugTouched = Boolean(t);
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        async handleSave() {
            const isNew = this.editingId === 'new';
            const saved = await this.run(
                () => apiRequest(URL, isNew ? 'POST' : 'PATCH', { ...this.form, ...(isNew ? {} : { id: this.editingId }) }),
                isNew ? 'Zimmerart wurde angelegt.' : 'Zimmerart wurde gespeichert.',
            );
            if (saved) this.editingId = null;
        },

        toggleActive(t) {
            this.run(() => apiRequest(URL, 'PATCH', { id: t.id, action: 'setActive', active: !t.active }), `„${t.name}“ ist jetzt ${t.active ? 'inaktiv' : 'aktiv'}.`);
        },

        remove(t) {
            if (!window.confirm(`Zimmerart „${t.name}“ wirklich löschen?`)) return;
            this.run(() => apiRequest(URL, 'DELETE', { id: t.id }), `„${t.name}“ wurde gelöscht.`);
        },
    };
}
