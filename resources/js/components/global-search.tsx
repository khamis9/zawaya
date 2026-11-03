import { Search } from 'lucide-react';
import type { FormEvent, Ref } from 'react';
import { useEffect, useId, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';

/**
 * The search field. The icon sits at the inline-start and the shortcut hint
 * at the inline-end; the input pads both sides so text never runs under them.
 */
function SearchField({
    inputRef,
    showShortcut = false,
    autoFocus = false,
    onSubmit,
    className,
}: {
    inputRef?: Ref<HTMLInputElement>;
    showShortcut?: boolean;
    autoFocus?: boolean;
    onSubmit: () => void;
    className?: string;
}) {
    const { t } = useTranslation();
    const id = useId();

    const handleSubmit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        onSubmit();
    };

    return (
        <form
            role="search"
            onSubmit={handleSubmit}
            className={cn('relative w-full', className)}
        >
            <label htmlFor={id} className="sr-only">
                {t('search.label')}
            </label>
            <Search
                aria-hidden="true"
                className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
            />
            <input
                ref={inputRef}
                id={id}
                type="search"
                autoComplete="off"
                autoFocus={autoFocus}
                placeholder={t('search.placeholder')}
                className={cn(
                    'h-10 w-full rounded-lg border border-transparent bg-muted/80 ps-9 pe-3 text-sm text-foreground transition-[background-color,border-color,box-shadow] duration-150 outline-none placeholder:text-muted-foreground hover:bg-muted focus-visible:border-ring focus-visible:bg-card focus-visible:ring-[3px] focus-visible:ring-ring/30 pointer-coarse:h-11 [&::-webkit-search-cancel-button]:hidden',
                    showShortcut && 'lg:pointer-fine:pe-16',
                )}
            />
            {showShortcut && (
                <kbd
                    aria-hidden="true"
                    className="pointer-events-none absolute end-2.5 top-1/2 hidden -translate-y-1/2 items-center rounded-md border bg-card px-1.5 py-0.5 font-sans text-[0.6875rem] text-muted-foreground lg:pointer-fine:inline-flex"
                >
                    {/* Only the text is LTR: a dir on the kbd itself would flip its `end` position. */}
                    <span dir="ltr">{t('search.shortcut')}</span>
                </kbd>
            )}
        </form>
    );
}

/**
 * Global search. A placeholder until the modules exist: submitting explains
 * that search is coming. Ctrl/⌘ + K focuses it (or opens it on phones).
 */
export function GlobalSearch({ className }: { className?: string }) {
    const { t } = useTranslation();
    const inputRef = useRef<HTMLInputElement>(null);
    const [dialogOpen, setDialogOpen] = useState(false);

    useEffect(() => {
        const handleKeyDown = (event: KeyboardEvent): void => {
            if (
                event.key.toLowerCase() === 'k' &&
                (event.metaKey || event.ctrlKey)
            ) {
                event.preventDefault();

                if (inputRef.current?.offsetParent) {
                    inputRef.current.focus();
                } else {
                    setDialogOpen(true);
                }
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => window.removeEventListener('keydown', handleKeyDown);
    }, []);

    const announceComingSoon = (): void => {
        setDialogOpen(false);
        toast.info(t('search.coming_soon'));
    };

    return (
        <>
            <SearchField
                inputRef={inputRef}
                showShortcut
                onSubmit={announceComingSoon}
                className={cn('hidden md:block', className)}
            />

            <Button
                type="button"
                variant="ghost"
                size="icon"
                onClick={() => setDialogOpen(true)}
                className="text-muted-foreground hover:text-foreground md:hidden"
            >
                <Search aria-hidden="true" />
                <span className="sr-only">{t('search.label')}</span>
            </Button>

            <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                <DialogContent className="top-[max(1rem,8svh)] translate-y-0 gap-3 p-4 pt-5">
                    <DialogTitle className="pe-10 text-lg">
                        {t('search.label')}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        {t('search.placeholder')}
                    </DialogDescription>
                    <SearchField autoFocus onSubmit={announceComingSoon} />
                </DialogContent>
            </Dialog>
        </>
    );
}
