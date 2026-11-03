import { Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/**
 * Global search field. A placeholder until the modules exist: submitting
 * explains that search is coming. Ctrl/⌘ + K focuses it from anywhere.
 */
export function GlobalSearch({ className }: { className?: string }) {
    const { t } = useTranslation();
    const inputRef = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent): void => {
            if (
                event.key.toLowerCase() === 'k' &&
                (event.metaKey || event.ctrlKey)
            ) {
                event.preventDefault();
                inputRef.current?.focus();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    const announceComingSoon = (): void => {
        toast.info(t('search.coming_soon'));
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        announceComingSoon();
    };

    return (
        <>
            <form
                role="search"
                onSubmit={handleSubmit}
                className={cn('relative hidden w-full md:block', className)}
            >
                <label htmlFor="global-search" className="sr-only">
                    {t('search.label')}
                </label>
                <Search
                    aria-hidden="true"
                    className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <input
                    ref={inputRef}
                    id="global-search"
                    type="search"
                    autoComplete="off"
                    placeholder={t('search.placeholder')}
                    className="h-10 w-full rounded-lg border border-transparent bg-muted/80 ps-9 pe-14 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-150 outline-none placeholder:text-muted-foreground hover:bg-muted focus-visible:border-ring focus-visible:bg-card focus-visible:ring-[3px] focus-visible:ring-ring/30 [&::-webkit-search-cancel-button]:hidden"
                />
                <kbd
                    aria-hidden="true"
                    className="pointer-events-none absolute end-2.5 top-1/2 hidden -translate-y-1/2 items-center rounded-md border bg-card px-1.5 py-0.5 font-sans text-[0.6875rem] text-muted-foreground lg:inline-flex"
                    dir="ltr"
                >
                    {t('search.shortcut')}
                </kbd>
            </form>

            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                onClick={announceComingSoon}
                className="text-muted-foreground hover:text-foreground md:hidden"
            >
                <Search aria-hidden="true" />
                <span className="sr-only">{t('search.label')}</span>
            </Button>
        </>
    );
}
