// Editor fuer Einzelgerichte - Port von components/menu-admin/MenuEditor.tsx.
import { apiRequest } from './client';
import { formatAmount, formatMoney } from '../money';

const emptyForm = () => ({ name: '', description: '', price: '', active: true });

export function menuEditor(menu) {
    return {
        menu,
        items: [],
        loading: true,
        editingId: null,
        form: emptyForm(),
        busy: false,
        error: '',
        success: '',
        formatMoney,

        init() {
            this.fetchItems().then((r) => this.apply(r));
        },

        fetchItems() {
            return apiRequest(`/api/admin/speisekarte?menu=${this.menu}`);
        },

        apply(result) {
            if (result.ok) this.items = result.data.items;
            else this.error = result.error;
            this.loading = false;
        },

        async load() {
            this.apply(await this.fetchItems());
        },

        async run(action, message) {
            this.busy = true;
            this.error = '';
            this.success = '';
            const result = await action();
            this.busy = false;
            if (!result.ok) {
                this.error = result.error ?? 'Die Aktion ist fehlgeschlagen.';
                return false;
            }
            this.success = message;
            await this.load();
            return true;
        },

        openForm(item) {
            this.error = '';
            this.success = '';
            this.editingId = item ? item.id : 'new';
            this.form = item
                ? { name: item.name, description: item.description ?? '', price: formatAmount(item.price), active: item.active }
                : emptyForm();
        },

        async save() {
            const isNew = this.editingId === 'new';
            const form = { ...this.form };
            const saved = await this.run(
                () => apiRequest('/api/admin/speisekarte', isNew ? 'POST' : 'PATCH', { ...form, menu: this.menu, ...(isNew ? {} : { id: this.editingId }) }),
                isNew ? `„${form.name}“ wurde hinzugefügt.` : `„${form.name}“ wurde gespeichert.`,
            );
            if (saved) this.editingId = null;
        },

        toggleActive(item) {
            this.run(
                () => apiRequest('/api/admin/speisekarte', 'PATCH', { id: item.id, action: 'setActive', active: !item.active }),
                `„${item.name}“ ist jetzt ${item.active ? 'ausgeblendet' : 'sichtbar'}.`,
            );
        },

        remove(item) {
            if (!window.confirm(`„${item.name}“ wirklich löschen?`)) return;
            this.run(() => apiRequest('/api/admin/speisekarte', 'DELETE', { id: item.id }), `„${item.name}“ wurde gelöscht.`);
        },
    };
}
