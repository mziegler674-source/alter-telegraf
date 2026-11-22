// Ausstattung - Port von app/admin/hotel/ausstattung/page.tsx.
import { apiRequest, toFormValue } from './client';
import { crud } from './crud';

const URL = '/api/admin/hotel/ausstattung';
const emptyForm = () => ({ code: '', name: '', icon: '', sortOrder: '0' });

export function amenitiesPage() {
    return {
        ...crud(URL, function (data) {
            this.amenities = data.amenities;
            this.roomTypes = data.roomTypes;
            this.hotelReady = data.hotelReady;
            this.draft = null;
        }),
        amenities: [],
        roomTypes: [],
        hotelReady: true,
        editingId: null,
        form: emptyForm(),
        selectedRoomTypeId: null,
        draft: null,

        get selectedRoomType() {
            return this.roomTypes.find((r) => r.id === this.selectedRoomTypeId) ?? this.roomTypes[0] ?? null;
        },

        get selection() {
            const t = this.selectedRoomType;
            return t && this.draft?.roomTypeId === t.id ? this.draft.ids : (t?.amenityIds ?? []);
        },

        toggleSelection(amenityId, checked) {
            const t = this.selectedRoomType;
            if (!t) return;
            const selection = this.selection;
            this.draft = { roomTypeId: t.id, ids: checked ? [...selection, amenityId] : selection.filter((id) => id !== amenityId) };
        },

        selectRoomType(value) {
            this.selectedRoomTypeId = Number(value);
            this.draft = null;
        },

        openForm(a) {
            this.error = '';
            this.success = '';
            this.editingId = a ? a.id : 'new';
            this.form = a ? { code: a.code, name: a.name, icon: toFormValue(a.icon), sortOrder: String(a.sortOrder) } : emptyForm();
        },

        async handleSave() {
            const isNew = this.editingId === 'new';
            const saved = await this.run(
                () => apiRequest(URL, isNew ? 'POST' : 'PATCH', { ...this.form, ...(isNew ? {} : { id: this.editingId }) }),
                isNew ? 'Ausstattung wurde angelegt.' : 'Ausstattung wurde gespeichert.',
            );
            if (saved) this.editingId = null;
        },

        remove(a) {
            if (!window.confirm(`Ausstattung „${a.name}“ wirklich löschen?`)) return;
            this.run(() => apiRequest(URL, 'DELETE', { id: a.id }), `„${a.name}“ wurde gelöscht.`);
        },

        createExamples() {
            this.run(() => apiRequest(URL, 'POST', { action: 'createExamples' }), 'Fehlende Standardausstattung wurde angelegt.');
        },

        saveAssignment() {
            const t = this.selectedRoomType;
            if (!t) return;
            const ids = [...this.selection];
            this.run(() => apiRequest(`${URL}/zuordnung`, 'PUT', { roomTypeId: t.id, amenityIds: ids }), `Ausstattung für „${t.name}“ wurde gespeichert.`);
        },

        assignedCount(amenityId) {
            return this.roomTypes.filter((r) => r.amenityIds.includes(amenityId)).length;
        },
    };
}
