import { CalendarRange } from 'lucide-react';
import { useId } from 'react';
import { DateInput } from '@/components/form/date-field';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useTranslation } from '@/hooks/use-translation';
import { formatDate } from '@/lib/format';
import { cn } from '@/lib/utils';

const ISO = /^\d{4}-\d{2}-\d{2}$/;

/**
 * A from/to date filter in a popover. Only complete dates reach the server.
 */
export function DateRangeFilter({
    label,
    from,
    to,
    onChange,
}: {
    label: string;
    from: string | null;
    to: string | null;
    onChange: (from: string | null, to: string | null) => void;
}) {
    const { t } = useTranslation();
    const id = useId();
    const chosen = from !== null || to !== null;
    const summary = chosen
        ? from && to
            ? t('common.date_range', {
                  from: formatDate(from),
                  to: formatDate(to),
              })
            : formatDate((from ?? to) as string)
        : label;

    return (
        <Popover>
            <PopoverTrigger asChild>
                <Button
                    variant="outline"
                    aria-label={t('table.filter_by', { name: label })}
                    className={cn(
                        'min-w-36 flex-1 justify-start font-normal sm:flex-none',
                        chosen && 'border-primary/60 bg-caramel-soft/50',
                    )}
                >
                    <CalendarRange aria-hidden="true" />
                    <span className="tabular">{summary}</span>
                </Button>
            </PopoverTrigger>
            <PopoverContent align="end" className="grid w-72 gap-3">
                <div className="grid gap-1.5">
                    <label
                        htmlFor={`${id}-from`}
                        className="text-sm font-medium"
                    >
                        {t('table.date_from')}
                    </label>
                    <DateInput
                        id={`${id}-from`}
                        value={from}
                        max={to ?? undefined}
                        onChange={(value) =>
                            (value === null || ISO.test(value)) &&
                            onChange(value, to)
                        }
                    />
                </div>
                <div className="grid gap-1.5">
                    <label htmlFor={`${id}-to`} className="text-sm font-medium">
                        {t('table.date_to')}
                    </label>
                    <DateInput
                        id={`${id}-to`}
                        value={to}
                        min={from ?? undefined}
                        onChange={(value) =>
                            (value === null || ISO.test(value)) &&
                            onChange(from, value)
                        }
                    />
                </div>
            </PopoverContent>
        </Popover>
    );
}
