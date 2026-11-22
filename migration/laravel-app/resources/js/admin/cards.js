// PDF-Karten: Seite "Unsere Karten" (app/admin/karten/page.tsx) und der
// Einzel-Upload der Gassenkarte (components/menu-admin/CardUpload.tsx).
// Beide nutzen dieselbe Schnittstelle /api/admin/karten.
import { api } from '../http';
import { MAX_PDF_BYTES, formatBytes, formatDay } from './ui';

async function fetchCards() {
    const response = await api('/api/admin/karten');
    const data = await response.json().catch(() => ({}));
    return { ok: response.ok, data };
}

function details(card) {
    const uploaded = formatDay(card.uploadedAt);
    return `${card.fileName}${card.sizeBytes ? ` · ${formatBytes(card.sizeBytes)}` : ''}${uploaded ? ` · hochgeladen am ${uploaded}` : ''}`;
}

export function adminCards() {
    return {
        cards: [],
        loading: true,
        busySlug: null,
        error: '',
        success: '',
        details,

        init() {
            fetchCards().then((r) => this.apply(r));
        },

        apply(result) {
            if (result.ok) this.cards = result.data.cards ?? [];
            else this.error = result.data.error || 'Die Karten konnten nicht geladen werden.';
            this.loading = false;
        },

        async load() {
            this.apply(await fetchCards());
        },

        async upload(slug, input) {
            const file = input?.files?.[0];
            this.error = '';
            this.success = '';

            if (!file) {
                this.error = 'Bitte zuerst eine PDF-Datei auswählen.';
                return;
            }
            if (file.size > MAX_PDF_BYTES) {
                this.error = `Die Datei ist zu groß (maximal ${MAX_PDF_BYTES / 1024 / 1024} MB).`;
                return;
            }

            this.busySlug = slug;
            const body = new FormData();
            body.append('slug', slug);
            body.append('file', file);
            const response = await api('/api/admin/karten', { method: 'POST', body });
            const data = await response.json().catch(() => ({}));
            this.busySlug = null;

            if (!response.ok) {
                this.error = data.error || 'Der Upload ist fehlgeschlagen.';
                return;
            }
            if (input) input.value = '';
            this.success = `Neue PDF für „${this.cards.find((c) => c.slug === slug)?.title}“ ist online.`;
            await this.load();
        },

        async removeFile(card) {
            if (!window.confirm(`PDF für „${card.title}“ entfernen? Die Karte wird dann nicht mehr angezeigt.`)) return;
            this.busySlug = card.slug;
            this.error = '';
            this.success = '';
            const response = await api(`/api/admin/karten?slug=${card.slug}`, { method: 'DELETE' });
            const data = await response.json().catch(() => ({}));
            this.busySlug = null;
            if (!response.ok) {
                this.error = data.error || 'Die PDF konnte nicht entfernt werden.';
                return;
            }
            this.success = `PDF für „${card.title}“ wurde entfernt.`;
            await this.load();
        },
    };
}

export function cardUpload(slug) {
    return {
        slug,
        card: null,
        loading: true,
        busy: false,
        error: '',
        success: '',

        init() {
            fetchCards().then((r) => this.apply(r));
        },

        apply(result) {
            if (result.ok) this.card = result.data.cards?.find((e) => e.slug === this.slug) ?? null;
            else this.error = result.data.error || 'Die Karte konnte nicht geladen werden.';
            this.loading = false;
        },

        async load() {
            this.apply(await fetchCards());
        },

        get details() {
            return this.card ? details(this.card) : '';
        },

        async upload() {
            const input = this.$refs.input;
            const file = input?.files?.[0];
            this.error = '';
            this.success = '';
            if (!file) {
                this.error = 'Bitte zuerst eine PDF-Datei auswählen.';
                return;
            }
            if (file.size > MAX_PDF_BYTES) {
                this.error = `Die Datei ist zu groß (maximal ${MAX_PDF_BYTES / 1024 / 1024} MB).`;
                return;
            }
            this.busy = true;
            const body = new FormData();
            body.append('slug', this.slug);
            body.append('file', file);
            const response = await api('/api/admin/karten', { method: 'POST', body });
            const data = await response.json().catch(() => ({}));
            this.busy = false;
            if (!response.ok) {
                this.error = data.error || 'Der Upload ist fehlgeschlagen.';
                return;
            }
            if (input) input.value = '';
            this.success = this.card?.fileName
                ? 'Die neue PDF ist online und hat die bisherige ersetzt.'
                : 'Die PDF ist online und auf der Website abrufbar.';
            await this.load();
        },

        async removeFile() {
            if (!window.confirm('PDF entfernen? Die Karte verschwindet damit von der öffentlichen Seite. Die Datei lässt sich jederzeit neu hochladen.')) return;
            this.busy = true;
            this.error = '';
            this.success = '';
            const response = await api(`/api/admin/karten?slug=${this.slug}`, { method: 'DELETE' });
            const data = await response.json().catch(() => ({}));
            this.busy = false;
            if (!response.ok) {
                this.error = data.error || 'Die PDF konnte nicht entfernt werden.';
                return;
            }
            this.success = 'Die PDF wurde entfernt.';
            await this.load();
        },
    };
}
