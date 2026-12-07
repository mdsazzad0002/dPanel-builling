export function formatDateTime(value: string | null): string {
    return value
        ? new Date(value).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'short',
          })
        : 'Never';
}

export function formatPercent(
    used: number | undefined,
    total: number | undefined,
): string {
    return used === undefined || !total
        ? '–'
        : `${Math.round((used / total) * 100)}%`;
}

/** `amount` is in paisa or cents. */
export function formatMoney(amount: number, currency: string): string {
    return new Intl.NumberFormat('en', {
        style: 'currency',
        currency,
        currencyDisplay: 'narrowSymbol',
        minimumFractionDigits: amount % 100 === 0 ? 0 : 2,
    }).format(amount / 100);
}

const currencyNames = new Intl.DisplayNames(['en'], { type: 'currency' });

export function currencyName(code: string): string {
    return currencyNames.of(code) ?? code;
}

export function formatStorage(megabytes: number): string {
    return megabytes >= 1024
        ? `${Number((megabytes / 1024).toFixed(1))} GB`
        : `${megabytes} MB`;
}

export const cycleLabels: Record<string, string> = {
    monthly: 'Monthly',
    quarterly: '3 months',
    semiannually: '6 months',
    annually: 'Yearly',
};

export function formatDate(value: string | null): string {
    return value
        ? new Date(value).toLocaleDateString(undefined, { dateStyle: 'medium' })
        : '–';
}

const regionNames = new Intl.DisplayNames(['en'], { type: 'region' });

export function countryName(code: string | null): string {
    return code ? (regionNames.of(code) ?? code) : '';
}
