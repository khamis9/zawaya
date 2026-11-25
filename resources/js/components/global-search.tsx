import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { SearchPalette } from '@/components/search/search-palette';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/**
 * The top bar's search. When the top bar is wide a field-shaped button (icon
 * at the inline-start, shortcut hint at the inline-end), otherwise an icon
 * button; both open the command palette, and so does Ctrl/⌘ + K from anywhere.
 * "Wide" is the top bar's own width (`@container/topbar`), not the window's:
 * a 768px tablet with the sidebar open leaves the bar under 500px.
 */
export function GlobalSearch({ className }: { className?: string }) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent): void => {
            if (
                event.key.toLowerCase() === 'k' &&
                (event.metaKey || event.ctrlKey)
            ) {
                event.preventDefault();
                setOpen((current) => !current);
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    return (
        <>
            <button
                type="button"
                role="search"
                onClick={() => setOpen(true)}
                aria-label={t('search.label')}
                aria-keyshortcuts="Control+K Meta+K"
                className={cn(
                    'relative hidden h-10 w-full items-center rounded-lg border border-transparent bg-muted/80 ps-9 pe-3 text-start text-sm text-muted-foreground transition-[background-color,border-color,box-shadow] duration-150 outline-none hover:bg-muted focus-visible:border-ring focus-visible:bg-card focus-visible:ring-[3px] focus-visible:ring-ring/30 @xl/topbar:flex pointer-coarse:h-11',
                    className,
                )}
            >
                <Search
                    aria-hidden="true"
                    className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2"
                />
                <span className="truncate">{t('search.placeholder')}</span>
                <kbd
                    aria-hidden="true"
                    className="pointer-events-none absolute end-2.5 top-1/2 hidden -translate-y-1/2 items-center rounded-md border bg-card px-1.5 py-0.5 font-sans text-[0.6875rem] text-muted-foreground lg:pointer-fine:inline-flex"
                >
                    {/* Only the text is LTR: a dir on the kbd itself would flip its `end` position. */}
                    <span dir="ltr">{t('search.shortcut')}</span>
                </kbd>
            </button>

            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={() => setOpen(true)}
                className="text-muted-foreground hover:text-foreground @xl/topbar:hidden"
            >
                <Search aria-hidden="true" />
                <span className="sr-only">{t('search.label')}</span>
            </Button>

            <SearchPalette open={open} onOpenChange={setOpen} />
        </>
    );
}
