import type { ReactNode } from 'react';
import { EmptyValue } from '@/components/not-set';
import { formatDate, formatDateTime, parseDate, toIsoDate } from '@/lib/format';
import { cn } from '@/lib/utils';

type DateDisplayProps = {
    value: string | Date | null | undefined;
    /** Show the time (HH:mm) after the date. */
    withTime?: boolean;
    className?: string;
    /** Rendered when the date is missing (default: Not set / blank). */
    fallback?: ReactNode;
};

/**
 * A date as dd/MM/yyyy (optionally with HH:mm) in Western digits, inside a
 * semantic `<time>` element.
 */
export function DateDisplay({
    value,
    withTime = false,
    className,
    fallback,
}: DateDisplayProps) {
    const date = parseDate(value);

    if (date === null) {
        return fallback === undefined ? (
            <EmptyValue className={className} />
        ) : (
            <span className={className}>{fallback}</span>
        );
    }

    return (
        <time
            dateTime={withTime ? date.toISOString() : toIsoDate(value)}
            dir="ltr"
            className={cn('whitespace-nowrap tabular', className)}
        >
            {/* The original value, so a moment in time is read in Beirut time. */}
            {withTime ? formatDateTime(value) : formatDate(value)}
        </time>
    );
}
