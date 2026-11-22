// Klassen der Bausteine aus components/hotel-admin/ui.tsx fuer Stellen, an
// denen Variante oder Ton erst im Browser feststehen.
export const inputClass =
    'mt-2 w-full rounded-xl border border-[#211f1b]/15 bg-[#f5f1e8] px-4 py-3 text-[#211f1b] outline-none transition placeholder:text-[#756f64]/50 focus:border-[#b08a4a] disabled:opacity-60';

const BUTTONS = {
    primary: 'bg-[#211f1b] text-white hover:bg-[#3a3630]',
    secondary: 'bg-[#e9e2d5] text-[#211f1b] hover:bg-[#b08a4a] hover:text-white',
    danger: 'border border-red-200 text-red-700 hover:bg-red-600 hover:text-white',
    ghost: 'text-[#756f64] hover:text-[#211f1b]',
};

export function buttonClass(variant = 'primary', small = false) {
    return `rounded-full font-bold transition disabled:cursor-not-allowed disabled:opacity-50 ${small ? 'px-4 py-2 text-xs' : 'px-6 py-3 text-sm'} ${BUTTONS[variant]}`;
}

const BADGES = {
    neutral: 'bg-[#e9e2d5] text-[#211f1b]',
    green: 'bg-green-100 text-green-700',
    amber: 'bg-[#f4ead5] text-[#8a682d]',
    red: 'bg-red-100 text-red-700',
    gray: 'bg-gray-100 text-gray-600',
};

export function badgeClass(tone = 'neutral') {
    return `inline-block whitespace-nowrap rounded-full px-3 py-1 text-xs font-bold ${BADGES[tone]}`;
}

const ALERTS = {
    error: 'border-red-200 bg-red-50 text-red-800',
    success: 'border-green-200 bg-green-50 text-green-800',
    info: 'border-[#b08a4a]/30 bg-[#f4ead5] text-[#6b5125]',
};

export function alertClass(kind) {
    return `rounded-xl border p-4 text-sm font-semibold ${ALERTS[kind]}`;
}

/** formatBytes aus lib/menu/cards.ts */
export function formatBytes(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/** Datum "dd.mm.yyyy" (Intl de-AT) oder null - wie formatDate der Kartenseiten. */
export function formatDay(value) {
    if (!value) return null;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    return new Intl.DateTimeFormat('de-AT', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(date);
}

export const MAX_PDF_BYTES = 4 * 1024 * 1024;
