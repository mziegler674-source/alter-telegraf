// Zimmerbilder - Port von app/admin/hotel/zimmerarten/bilder/page.tsx.
import { api } from '../http';
import { apiRequest } from './client';

const ENDPOINT = '/api/admin/hotel/zimmerbilder';
const MAX_IMAGE_BYTES = 6 * 1024 * 1024;

/** imageSrc aus lib/hotel/images.ts */
export function imageSrc(image) {
    if (image.hasFile) {
        const version = image.uploadedAt ? `?v=${encodeURIComponent(image.uploadedAt)}` : '';
        return `/hotel/zimmerbild/${image.id}${version}`;
    }
    return image.url ?? null;
}

export function formatImageSize(bytes) {
    return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export function roomImagesPage() {
    return {
        data: null,
        selectedId: null,
        loading: true,
        busy: false,
        error: '',
        success: '',
        imageSrc,
        formatImageSize,

        init() {
            apiRequest(ENDPOINT).then((r) => this.applyResult(r));
        },

        applyResult(result) {
            if (result.ok) {
                this.data = result.data;
                this.selectedId = this.selectedId ?? result.data.roomTypes[0]?.id ?? null;
            } else {
                this.error = result.error;
            }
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

        async upload(file, input) {
            if (!this.selectedId) return;
            if (file.size > MAX_IMAGE_BYTES) {
                this.error = `Das Bild ist zu groß (maximal ${MAX_IMAGE_BYTES / 1024 / 1024} MB).`;
                return;
            }
            const form = new FormData();
            form.append('roomTypeId', String(this.selectedId));
            form.append('file', file);
            this.busy = true;
            this.error = '';
            this.success = '';
            const response = await api(ENDPOINT, { method: 'POST', body: form });
            const body = await response.json().catch(() => ({}));
            if (!response.ok) {
                this.busy = false;
                this.error = body.error ?? 'Das Bild konnte nicht gespeichert werden.';
                return;
            }
            this.applyResult(await apiRequest(ENDPOINT));
            this.busy = false;
            this.success = 'Das Bild wurde hinzugefügt.';
            if (input) input.value = '';
        },

        get roomTypes() {
            return this.data?.roomTypes ?? [];
        },
        get images() {
            return (this.data?.images ?? []).filter((i) => i.roomTypeId === this.selectedId);
        },
        get selected() {
            return this.roomTypes.find((t) => t.id === this.selectedId) ?? null;
        },
        count(typeId) {
            return (this.data?.images ?? []).filter((i) => i.roomTypeId === typeId).length;
        },

        makePrimary(image) {
            this.run(() => apiRequest(ENDPOINT, 'PATCH', { id: image.id, action: 'makePrimary' }), 'Das Hauptbild wurde geändert.');
        },
        move(image, direction) {
            this.run(() => apiRequest(ENDPOINT, 'PATCH', { id: image.id, action: 'move', direction }), 'Die Reihenfolge wurde geändert.');
        },
        remove(image) {
            if (!window.confirm('Dieses Bild wirklich löschen?')) return;
            this.run(() => apiRequest(ENDPOINT, 'DELETE', { id: image.id }), 'Das Bild wurde gelöscht.');
        },
    };
}
