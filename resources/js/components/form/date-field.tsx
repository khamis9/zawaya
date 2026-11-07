import { CalendarDays } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useId, useState } from 'react';
import type { Control, FieldPath, FieldValues } from 'react-hook-form';
import { Controller } from 'react-hook-form';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useTranslation } from '@/hooks/use-translation';
import {
    formatDate,
    parseDate,
    parseDisplayDate,
    todayIsoDate,
    toIsoDate,
} from '@/lib/format';
import { cn } from '@/lib/utils';

type DateInputProps = {
    /** An ISO date (yyyy-MM-dd), or null when empty. */
    value: string | null;
    /**
     * Receives an ISO date, null when cleared, or the raw text when it isn't a
     * date (so validation can reject it).
     */
    onChange: (value: string | null) => void;
    onBlur?: () => void;
    id?: string;
    required?: boolean;
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
    /** Earliest and latest selectable days (ISO). */
    min?: string;
    max?: string;
    className?: string;
};

const ISO = /^\d{4}-\d{2}-\d{2}$/;

/**
 * A date typed as dd/mm/yyyy or picked from a calendar. It always shows
 * day/month/year with Western digits, whatever the device's locale.
 */
export function DateInput({
    value,
    onChange,
    onBlur,
    id,
    required,
    disabled,
    invalid,
    describedBy,
    min,
    max,
    className,
}: DateInputProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [text, setText] = useState(() =>
        value && ISO.test(value) ? formatDate(value) : (value ?? ''),
    );

    // A value set from outside (calendar, Today, form reset) shows in the box.
    useEffect(() => {
        if (value === null) {
            setText('');
        } else if (ISO.test(value)) {
            setText(formatDate(value));
        }
    }, [value]);

    const commit = (): void => {
        const trimmed = text.trim();

        if (trimmed === '') {
            onChange(null);

            return;
        }

        const iso = parseDisplayDate(trimmed);

        if (iso) {
            onChange(iso);
            setText(formatDate(iso));
        } else {
            onChange(trimmed);
        }
    };

    const choose = (iso: string | null): void => {
        onChange(iso);
        setOpen(false);
        onBlur?.();
    };

    const selected = value && ISO.test(value) ? parseDate(value) : null;
    const minDate = min ? parseDate(min) : null;
    const maxDate = max ? parseDate(max) : null;

    return (
        <Popover open={open} onOpenChange={setOpen}>
            {/* LTR as a whole, so the calendar button and the padding sit on the same side. */}
            <div dir="ltr" className={cn('relative', className)}>
                <Input
                    id={id}
                    value={text}
                    dir="ltr"
                    inputMode="numeric"
                    autoComplete="off"
                    placeholder={t('dates.placeholder')}
                    disabled={disabled}
                    aria-required={required}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    onChange={(event) => setText(event.target.value)}
                    onBlur={() => {
                        commit();
                        onBlur?.();
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            commit();
                        }
                    }}
                    className="pe-11 tabular"
                />
                <PopoverTrigger asChild>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        disabled={disabled}
                        className="absolute inset-y-0 end-0.5 my-auto text-muted-foreground"
                        aria-label={t('dates.open_calendar')}
                    >
                        <CalendarDays aria-hidden="true" />
                    </Button>
                </PopoverTrigger>
            </div>
            <PopoverContent align="end" className="w-auto p-0">
                <Calendar
                    mode="single"
                    selected={selected ?? undefined}
                    defaultMonth={selected ?? undefined}
                    onSelect={(date) => date && choose(toIsoDate(date))}
                    disabled={[
                        ...(minDate ? [{ before: minDate }] : []),
                        ...(maxDate ? [{ after: maxDate }] : []),
                    ]}
                    autoFocus
                />
                <div className="flex items-center justify-between gap-2 border-t px-3 py-2">
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => choose(todayIsoDate())}
                    >
                        {t('dates.today')}
                    </Button>
                    {!required && value !== null && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="text-muted-foreground"
                            onClick={() => choose(null)}
                        >
                            {t('dates.clear')}
                        </Button>
                    )}
                </div>
            </PopoverContent>
        </Popover>
    );
}

type DateFieldProps<TValues extends FieldValues> = {
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    control: Control<TValues, any, any>;
    name: FieldPath<TValues>;
    label: string;
    description?: ReactNode;
    required?: boolean;
    disabled?: boolean;
    min?: string;
    max?: string;
    className?: string;
};

/**
 * `DateInput` as a react-hook-form field. The value is an ISO date string
 * (validate it with `isoDate()` from `@/lib/zod`).
 */
export function DateField<TValues extends FieldValues>({
    control,
    name,
    label,
    description,
    required,
    disabled,
    min,
    max,
    className,
}: DateFieldProps<TValues>) {
    const id = useId();
    const descriptionId = `${id}-description`;

    return (
        <Controller
            control={control}
            name={name}
            disabled={disabled}
            render={({ field, fieldState }) => (
                <Field data-invalid={fieldState.invalid} className={className}>
                    <FieldLabel htmlFor={id}>
                        {label}
                        {required && (
                            <span
                                aria-hidden="true"
                                className="text-caramel-ink"
                            >
                                *
                            </span>
                        )}
                    </FieldLabel>
                    <DateInput
                        id={id}
                        value={field.value ?? null}
                        onChange={field.onChange}
                        onBlur={field.onBlur}
                        required={required}
                        disabled={field.disabled}
                        invalid={fieldState.invalid}
                        describedBy={description ? descriptionId : undefined}
                        min={min}
                        max={max}
                    />
                    {description && (
                        <FieldDescription id={descriptionId}>
                            {description}
                        </FieldDescription>
                    )}
                    <FieldError errors={[fieldState.error]} />
                </Field>
            )}
        />
    );
}
