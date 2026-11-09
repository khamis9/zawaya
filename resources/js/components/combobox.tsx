import { ChevronsUpDown, Plus, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import {
    Command,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
} from '@/components/ui/command';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { useTranslation } from '@/hooks/use-translation';
import { isAbortError } from '@/lib/http';
import { cn } from '@/lib/utils';

const SEARCH_DELAY = 200;

export type ComboboxProps<T> = {
    value: T | null;
    onChange: (value: T | null) => void;
    /** Load the options for a query (the server does the matching). */
    load: (query: string, signal: AbortSignal) => Promise<T[]>;
    getKey: (item: T) => string;
    /** How the chosen item reads in the closed trigger. */
    renderValue: (item: T) => ReactNode;
    renderOption?: (item: T) => ReactNode;
    placeholder: string;
    searchPlaceholder: string;
    emptyText: (query: string) => string;
    /** Heading over the options (e.g. "Recent customers" before typing). */
    groupHeading?: (query: string) => string | undefined;
    /** Offer to create the typed value. Return the new item to select it. */
    onCreate?: (query: string) => Promise<T | null>;
    createLabel?: (query: string) => string;
    /** Hides the create option when an option already is the typed value. */
    isExactMatch?: (item: T, query: string) => boolean;
    /** An action below the options, given the current query (e.g. "+ New customer"). */
    footer?: (query: string, close: () => void) => ReactNode;
    clearable?: boolean;
    /** Open the list as soon as the picker appears (a line just added). */
    defaultOpen?: boolean;
    id?: string;
    disabled?: boolean;
    invalid?: boolean;
    required?: boolean;
    describedBy?: string;
    onBlur?: () => void;
    className?: string;
};

/**
 * A searchable picker whose options come from the server as the user types.
 * Built on Popover + cmdk; the list follows the reading direction.
 */
export function Combobox<T>({
    value,
    onChange,
    load,
    getKey,
    renderValue,
    renderOption,
    placeholder,
    searchPlaceholder,
    emptyText,
    groupHeading,
    onCreate,
    createLabel,
    isExactMatch,
    footer,
    clearable = false,
    defaultOpen = false,
    id,
    disabled,
    invalid,
    required,
    describedBy,
    onBlur,
    className,
}: ComboboxProps<T>) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(defaultOpen);
    const [query, setQuery] = useState('');
    const [options, setOptions] = useState<T[]>([]);
    const [loading, setLoading] = useState(false);
    const [creating, setCreating] = useState(false);
    const loadRef = useRef(load);
    loadRef.current = load;

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        const timeout = window.setTimeout(
            () => {
                setLoading(true);
                loadRef
                    .current(query.trim(), controller.signal)
                    .then((items) => setOptions(items))
                    .catch((error: unknown) => {
                        if (!isAbortError(error)) {
                            setOptions([]);
                        }
                    })
                    .finally(() => {
                        if (!controller.signal.aborted) {
                            setLoading(false);
                        }
                    });
            },
            query === '' ? 0 : SEARCH_DELAY,
        );

        return () => {
            window.clearTimeout(timeout);
            controller.abort();
        };
    }, [open, query]);

    const close = (): void => {
        setOpen(false);
        setQuery('');
    };

    const select = (item: T | null): void => {
        onChange(item);
        close();
    };

    const create = async (): Promise<void> => {
        if (!onCreate) {
            return;
        }

        setCreating(true);

        try {
            const created = await onCreate(query.trim());

            if (created) {
                select(created);
            }
        } finally {
            setCreating(false);
        }
    };

    const trimmed = query.trim();
    const showCreate =
        onCreate !== undefined &&
        trimmed !== '' &&
        !loading &&
        !options.some((item) => isExactMatch?.(item, trimmed));
    const heading = groupHeading?.(trimmed);

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                if (next) {
                    setOpen(true);
                } else {
                    close();
                    onBlur?.();
                }
            }}
        >
            <div className={cn('relative', className)}>
                <PopoverTrigger asChild>
                    <button
                        id={id}
                        type="button"
                        role="combobox"
                        aria-expanded={open}
                        aria-required={required}
                        aria-invalid={invalid || undefined}
                        aria-describedby={describedBy}
                        disabled={disabled}
                        className={cn(
                            'flex h-10 w-full items-center justify-between gap-2 rounded-lg border border-input bg-card px-3 text-start text-sm shadow-xs transition-[color,border-color,box-shadow] duration-150 outline-none hover:border-[color-mix(in_oklab,var(--input),var(--foreground)_14%)] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/30 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 pointer-coarse:h-11',
                            clearable && value !== null && 'pe-16',
                        )}
                    >
                        <span
                            className={cn(
                                'min-w-0 flex-1 truncate',
                                value === null && 'text-muted-foreground',
                            )}
                        >
                            {value === null ? placeholder : renderValue(value)}
                        </span>
                        <ChevronsUpDown
                            aria-hidden="true"
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                    </button>
                </PopoverTrigger>
                {clearable && value !== null && !disabled && (
                    <button
                        type="button"
                        onClick={() => onChange(null)}
                        className="absolute end-8 top-1/2 flex size-7 -translate-y-1/2 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/45 focus-visible:outline-none pointer-coarse:size-9"
                    >
                        <X aria-hidden="true" className="size-3.5" />
                        <span className="sr-only">{t('common.clear')}</span>
                    </button>
                )}
            </div>
            <PopoverContent
                align="start"
                className="w-(--radix-popover-trigger-width) min-w-64 p-0"
            >
                <Command shouldFilter={false}>
                    <CommandInput
                        value={query}
                        onValueChange={setQuery}
                        placeholder={searchPlaceholder}
                    />
                    <CommandList>
                        {options.length === 0 && (loading || !showCreate) && (
                            <div
                                role="status"
                                className="flex items-center justify-center gap-2 px-3 py-6 text-center text-sm text-muted-foreground"
                            >
                                {loading ? (
                                    <>
                                        <Spinner />
                                        {t('common.loading')}
                                    </>
                                ) : (
                                    emptyText(trimmed)
                                )}
                            </div>
                        )}
                        {options.length > 0 && (
                            <CommandGroup heading={heading}>
                                {options.map((item) => (
                                    <CommandItem
                                        key={getKey(item)}
                                        value={getKey(item)}
                                        onSelect={() => select(item)}
                                        data-checked={
                                            value !== null &&
                                            getKey(value) === getKey(item)
                                        }
                                        className="data-[checked=true]:font-medium"
                                    >
                                        {(renderOption ?? renderValue)(item)}
                                    </CommandItem>
                                ))}
                            </CommandGroup>
                        )}
                        {showCreate && (
                            <>
                                {options.length > 0 && <CommandSeparator />}
                                <CommandGroup>
                                    <CommandItem
                                        value={`create:${trimmed}`}
                                        onSelect={() => void create()}
                                        disabled={creating}
                                    >
                                        {creating ? (
                                            <Spinner />
                                        ) : (
                                            <Plus aria-hidden="true" />
                                        )}
                                        {createLabel?.(trimmed)}
                                    </CommandItem>
                                </CommandGroup>
                            </>
                        )}
                        {footer && (
                            <>
                                <CommandSeparator />
                                <CommandGroup>
                                    {footer(trimmed, close)}
                                </CommandGroup>
                            </>
                        )}
                    </CommandList>
                </Command>
            </PopoverContent>
        </Popover>
    );
}
