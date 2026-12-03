export const CURRENCY = '৳';

const moneyFormatter = new Intl.NumberFormat('en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

export function money(value: number | string | null | undefined): string {
    const n = typeof value === 'string' ? Number.parseFloat(value) : (value ?? 0);

    return `${CURRENCY}${moneyFormatter.format(Number.isFinite(n) ? n : 0)}`;
}

export function num(value: number | string | null | undefined): number {
    const n = typeof value === 'string' ? Number.parseFloat(value) : (value ?? 0);

    return Number.isFinite(n) ? n : 0;
}

/** Round to 2 decimals the same way the server does. */
export function round2(value: number): number {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const d = new Date(value);

    return Number.isNaN(d.getTime())
        ? value
        : d.toLocaleDateString('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
          });
}

export function formatDateTime(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const d = new Date(value);

    return Number.isNaN(d.getTime())
        ? value
        : d.toLocaleString('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          });
}

/** Expiry dates are stored as the last day of the month: show MM/YY. */
export function formatExpiry(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const [y, m] = value.slice(0, 10).split('-');

    return `${m}/${y.slice(2)}`;
}

export function daysUntil(value: string): number {
    const target = new Date(value.slice(0, 10) + 'T00:00:00');
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return Math.round((target.getTime() - today.getTime()) / 86_400_000);
}
