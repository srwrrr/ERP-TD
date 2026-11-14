/** Taka with lakh/crore grouping: 1,25,000.00 */
export function formatBDT(value: number | string | null | undefined): string {
    const n = Number(value ?? 0);

    return '৳' + new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
}

export function formatNumber(value: number | string | null | undefined): string {
    return new Intl.NumberFormat('en-IN').format(Number(value ?? 0));
}

/** 15 Nov 2026, 14:05 (Asia/Dhaka) */
export function formatDateTime(iso: string | null | undefined): string {
    if (!iso) return '—';

    return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Dhaka' }).format(new Date(iso));
}

export function formatDate(iso: string | null | undefined): string {
    if (!iso) return '—';

    return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'Asia/Dhaka' }).format(new Date(iso));
}
