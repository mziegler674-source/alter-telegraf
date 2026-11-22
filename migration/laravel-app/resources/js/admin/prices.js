// Preise - Port von app/admin/hotel/preise/page.tsx.
import { apiRequest } from './client';
import { formatAmount } from '../money';

const URL = '/api/admin/hotel/preise';

export function pricesPage() {
    return {
        roomTypes: [],
        prices: [],
        breakfast: '',
        tiers: [],
        hotelReady: true,
        loading: true,
        saving: false,
        error: '',
        success: '',

        init() {
            apiRequest(URL).then((r) => this.applyResult(r));
        },

        applyResult(result) {
            if (result.ok) {
                this.roomTypes = result.data.roomTypes;
                this.prices = result.data.prices.map((p) => ({ ...p, amount: formatAmount(p.amount) }));
                this.breakfast = formatAmount(result.data.breakfastPrice);
                this.tiers = result.data.discountTiers.map((t) => ({ minNights: String(t.minNights), percent: String(t.percent) }));
            } else {
                if (/Hotel-Stammdaten/.test(result.error)) this.hotelReady = false;
                this.error = result.error;
            }
            this.loading = false;
        },

        rowsFor(roomType) {
            return this.prices.filter((p) => p.roomTypeId === roomType.id).sort((a, b) => a.occupancy - b.occupancy);
        },

        countFor(roomType) {
            return this.prices.filter((p) => p.roomTypeId === roomType.id).length;
        },

        setAmount(roomTypeId, occupancy, amount) {
            this.prices = this.prices.map((p) => (p.roomTypeId === roomTypeId && p.occupancy === occupancy ? { ...p, amount } : p));
        },

        addOccupancy(roomType) {
            const used = this.prices.filter((p) => p.roomTypeId === roomType.id).map((p) => p.occupancy);
            const next = Array.from({ length: roomType.maxOccupancy }, (_, i) => i + 1).find((o) => !used.includes(o));
            if (!next) return;
            this.prices = [...this.prices, { roomTypeId: roomType.id, occupancy: next, amount: '' }];
        },

        removePrice(roomTypeId, occupancy) {
            this.prices = this.prices.filter((p) => !(p.roomTypeId === roomTypeId && p.occupancy === occupancy));
        },

        setTier(index, key, value) {
            this.tiers = this.tiers.map((row, i) => (i === index ? { ...row, [key]: value } : row));
        },

        async save() {
            this.saving = true;
            this.error = '';
            this.success = '';
            const result = await apiRequest(URL, 'PUT', {
                prices: this.prices.map((p) => ({ roomTypeId: p.roomTypeId, occupancy: p.occupancy, amount: p.amount })),
                breakfastPrice: this.breakfast,
                discountTiers: this.tiers.map((t) => ({ minNights: t.minNights, percent: t.percent })),
            });
            if (!result.ok) {
                this.saving = false;
                this.error = result.error;
                return;
            }
            this.applyResult(await apiRequest(URL));
            this.saving = false;
            this.success = 'Preise wurden gespeichert.';
        },
    };
}
