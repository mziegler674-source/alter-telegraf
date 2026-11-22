// Zimmer - Port von app/admin/hotel/zimmer/page.tsx.
import { apiRequest, toFormValue } from './client';
import { ROOM_STATUSES, ROOM_STATUS_LABELS, crud } from './crud';
import { badgeClass } from './ui';

const URL = '/api/admin/hotel/zimmer';

export const BED_TYPE_LABELS = {
    EINZELBETT: '1 Einzelbett',
    DOPPELBETT: '1 Doppelbett',
    ZWEI_EINZELBETTEN: '2 Einzelbetten',
    DOPPELBETT_PLUS_ZWEI: '1 Doppelbett + 2 weitere Betten',
    DREI_BETTEN: '3 Betten',
};

const STATUS_TONE = { CLEAN: 'green', INSPECTED: 'green', DIRTY: 'amber', OUT_OF_SERVICE: 'red' };

export function roomsPage() {
    return {
        ...crud(URL, function (data) {
            this.rooms = data.rooms;
            this.roomTypes = data.roomTypes;
            this.hotelReady = data.hotelReady;
        }),
        rooms: [],
        roomTypes: [],
        hotelReady: true,
        editingId: null,
        form: null,
        ROOM_STATUSES,
        ROOM_STATUS_LABELS,
        BED_TYPE_LABELS,
        badgeClass,

        statusBadge(status) {
            return badgeClass(STATUS_TONE[status]);
        },

        roomTypeName(id) {
            const t = this.roomTypes.find((r) => r.id === id);
            return t ? `${t.name} (${t.code})` : '–';
        },

        get noRoomTypes() {
            return this.hotelReady && !this.loading && this.roomTypes.length === 0;
        },

        openForm(room) {
            this.error = '';
            this.success = '';
            this.editingId = room ? room.id : 'new';
            this.form = room
                ? { number: room.number, roomTypeId: String(room.roomTypeId), floor: toFormValue(room.floor), status: room.status, notes: toFormValue(room.notes), active: room.active }
                : { number: '', roomTypeId: String(this.roomTypes.find((r) => r.active)?.id ?? ''), floor: '', status: 'CLEAN', notes: '', active: true };
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        cancel() {
            this.editingId = null;
            this.form = null;
        },

        async handleSave() {
            if (!this.form) return;
            const isNew = this.editingId === 'new';
            const form = { ...this.form };
            const saved = await this.run(
                () => apiRequest(URL, isNew ? 'POST' : 'PATCH', { ...form, ...(isNew ? {} : { id: this.editingId }) }),
                isNew ? `Zimmer ${form.number} wurde angelegt.` : `Zimmer ${form.number} wurde gespeichert.`,
            );
            if (saved) this.cancel();
        },

        setStatus(room, status) {
            this.run(() => apiRequest(URL, 'PATCH', { id: room.id, action: 'setStatus', status }), `Zimmer ${room.number}: ${ROOM_STATUS_LABELS[status]}.`);
        },

        toggleActive(room) {
            this.run(() => apiRequest(URL, 'PATCH', { id: room.id, action: 'setActive', active: !room.active }), `Zimmer ${room.number} ist jetzt ${room.active ? 'inaktiv' : 'aktiv'}.`);
        },
    };
}
