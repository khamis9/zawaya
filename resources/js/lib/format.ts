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

const DISPLAY_DATE = /^(\d{1,2})[/.\-\s](\d{1,2})[/.\-\s](\d{2}|\d{4})$/;

/**
 * Read a date typed as day/month/year: "7/11/2026", "07-11-2026",
 * "07.11.26". Arabic-Indic digits are accepted too. Returns an ISO date
 * (yyyy-MM-dd), or null when the text isn't a real calendar day.
 */
export function parseDisplayDate(input: string): string | null {
    const western = input
        .trim()
        .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660));
    const match = DISPLAY_DATE.exec(western);

    if (!match) {
        return null;
    }

    const day = Number(match[1]);
    const month = Number(match[2]);
    const year =
        match[3].length === 2 ? 2000 + Number(match[3]) : Number(match[3]);
    const date = new Date(year, month - 1, day);

    if (
        date.getFullYear() !== year ||
        date.getMonth() !== month - 1 ||
        date.getDate() !== day
    ) {
        return null;
    }

    return toIsoDate(date);
}

/**
 * Today as an ISO date (yyyy-MM-dd) in the device's time zone.
 */
export function todayIsoDate(): string {
    return toIsoDate(new Date());
}

/**
 * The name of a date's weekday in the UI language ("Thursday", "الخميس").
 * Only the name follows the language; digits stay Western everywhere.
 */
export function formatWeekday(
    value: string | Date | null | undefined,
    locale: string,
): string {
    const date = parseDate(value);

    if (date === null) {
        return '';
    }

    return new Intl.DateTimeFormat(locale === 'ar' ? 'ar' : 'en', {
        weekday: 'long',
    }).format(date);
}

/**
 * What goes between the items of an inline list: the Arabic comma in Arabic,
 * the Latin one otherwise, so one line never mixes the two.
 */
export function listSeparator(locale: string): string {
    return locale === 'ar' ? '، ' : ', ';
}

/**
 * An ISO date moved by a number of days (negative goes back).
 */
export function addDays(value: string, days: number): string {
    const date = parseDate(value) ?? new Date();

    return toIsoDate(
        new Date(date.getFullYear(), date.getMonth(), date.getDate() + days),
    );
}

/**
 * The Monday of the week an ISO date falls in (the delivery team's week).
 */
export function startOfWeek(value: string): string {
    const date = parseDate(value) ?? new Date();
    const sinceMonday = (date.getDay() + 6) % 7;

    return addDays(toIsoDate(date), -sinceMonday);
}
