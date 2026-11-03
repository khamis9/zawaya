/**
 * Display formatting shared by every screen.
 *
 * Both languages use Western digits (0-9), USD amounts like $1,250.00 and
 * dates as dd/MM/yyyy, so these helpers deliberately ignore the UI locale.
 */

const moneyFormatter = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

const numberFormatter = new Intl.NumberFormat('en-US');

const DATE_ONLY = /^(\d{4})-(\d{2})-(\d{2})$/;

const pad = (value: number): string => String(value).padStart(2, '0');

/**
 * Format a USD amount. Accepts the decimal strings Laravel sends ("1250.00").
 */
export function formatMoney(
    amount: number | string | null | undefined,
): string {
    const value = typeof amount === 'string' ? Number(amount) : amount;

    if (value === null || value === undefined || Number.isNaN(value)) {
        return '';
    }

    return moneyFormatter.format(value);
}

/**
 * Format a plain number with thousands separators.
 */
export function formatNumber(value: number | null | undefined): string {
    if (value === null || value === undefined || Number.isNaN(value)) {
        return '';
    }

    return numberFormatter.format(value);
}

/**
 * Parse an ISO date or datetime. Date-only strings are read as calendar
 * dates so they never shift a day across time zones.
 */
export function parseDate(
    value: string | Date | null | undefined,
): Date | null {
    if (value === null || value === undefined || value === '') {
        return null;
    }

    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }

    const dateOnly = DATE_ONLY.exec(value);

    if (dateOnly) {
        return new Date(
            Number(dateOnly[1]),
            Number(dateOnly[2]) - 1,
            Number(dateOnly[3]),
        );
    }

    const parsed = new Date(value);

    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * Format as dd/MM/yyyy.
 */
export function formatDate(value: string | Date | null | undefined): string {
    const date = parseDate(value);

    if (date === null) {
        return '';
    }

    return `${pad(date.getDate())}/${pad(date.getMonth() + 1)}/${date.getFullYear()}`;
}

/**
 * Format as dd/MM/yyyy HH:mm (24-hour clock).
 */
export function formatDateTime(
    value: string | Date | null | undefined,
): string {
    const date = parseDate(value);

    if (date === null) {
        return '';
    }

    return `${formatDate(date)} ${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

/**
 * Format as an ISO calendar date (yyyy-MM-dd) for `<time dateTime>`.
 */
export function toIsoDate(value: string | Date | null | undefined): string {
    const date = parseDate(value);

    if (date === null) {
        return '';
    }

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}
