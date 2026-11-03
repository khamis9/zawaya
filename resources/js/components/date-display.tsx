import { formatDate, formatDateTime, parseDate, toIsoDate } from '@/lib/format';
import { cn } from '@/lib/utils';

type DateDisplayProps = {
    value: string | Date | null | undefined;
    /** Show the time (HH:mm) after the date. */
    withTime?: boolean;
    className?: string;
    fallback?: string;
};

/**
 * A date as dd/MM/yyyy (optionally with HH:mm) in Western digits, inside a
 * semantic `<time>` element.
 */
export function DateDisplay({
    value,
    withTime = false,
    className,
    fallback = '—',
}: DateDisplayProps) {
    const date = parseDate(value);

    if (date === null) {
        return <span className={className}>{fallback}</span>;
    }

    return (
        <time
            dateTime={withTime ? date.toISOString() : toIsoDate(date)}
            dir="ltr"
            className={cn('whitespace-nowrap tabular', className)}
        >
            {withTime ? formatDateTime(date) : formatDate(date)}
        </time>
    );
}
