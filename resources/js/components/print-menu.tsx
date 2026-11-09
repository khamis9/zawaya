import { ChevronDown, Printer } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useTranslation } from '@/hooks/use-translation';

/** Query parameters every print route understands. Arabic is the default. */
export type PrintQuery = {
    lang?: 'en';
    photos?: 0;
    amounts?: 0;
    cancelled?: 1;
};

export type PrintAction = {
    label: string;
    url: (query: PrintQuery) => string;
};

type PrintMenuProps = {
    /** The first is the main button; the others are in the menu. */
    actions: [PrintAction, ...PrintAction[]];
    /** Offer "Print without photos" (production orders). */
    photos?: boolean;
    /** Offer "Hide amounts" (delivery sheet). */
    amounts?: boolean;
    /** Offer "Include cancelled orders" (a preform's orders). */
    cancelled?: boolean;
};

/**
 * Print button with its options, drawn as one joined split button: the main
 * action, a divider, and the arrow that opens the options. Each action is a
 * real link to a print page, which opens in a new tab and brings up the print
 * dialog by itself; a link (rather than window.open) is what tablets reliably
 * allow. Logical classes keep it mirrored in Arabic.
 */
export function PrintMenu({
    actions,
    photos = false,
    amounts = false,
    cancelled = false,
}: PrintMenuProps) {
    const { t } = useTranslation();
    const [language, setLanguage] = useState<'ar' | 'en'>('ar');
    const [withoutPhotos, setWithoutPhotos] = useState(false);
    const [withoutAmounts, setWithoutAmounts] = useState(false);
    const [withCancelled, setWithCancelled] = useState(false);
    const [primary, ...others] = actions;

    const query: PrintQuery = {
        ...(language === 'en' ? { lang: 'en' as const } : {}),
        ...(photos && withoutPhotos ? { photos: 0 as const } : {}),
        ...(amounts && withoutAmounts ? { amounts: 0 as const } : {}),
        ...(cancelled && withCancelled ? { cancelled: 1 as const } : {}),
    };

    return (
        <div className="inline-flex items-stretch overflow-hidden rounded-lg border border-input bg-card shadow-xs">
            <Button
                asChild
                variant="ghost"
                className="rounded-none focus-visible:ring-inset"
            >
                <a href={primary.url(query)} target="_blank" rel="noopener">
                    <Printer aria-hidden="true" />
                    {primary.label}
                </a>
            </Button>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={t('print.options')}
                        title={t('print.options')}
                        className="h-auto rounded-none border-s border-input focus-visible:ring-inset"
                    >
                        <ChevronDown aria-hidden="true" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="min-w-60">
                    {others.map((action) => (
                        <DropdownMenuItem key={action.label} asChild>
                            <a
                                href={action.url(query)}
                                target="_blank"
                                rel="noopener"
                            >
                                <Printer aria-hidden="true" />
                                {action.label}
                            </a>
                        </DropdownMenuItem>
                    ))}
                    {others.length > 0 && <DropdownMenuSeparator />}
                    <DropdownMenuLabel>{t('print.language')}</DropdownMenuLabel>
                    <DropdownMenuRadioGroup
                        value={language}
                        onValueChange={(next) =>
                            setLanguage(next === 'en' ? 'en' : 'ar')
                        }
                    >
                        <DropdownMenuRadioItem
                            value="ar"
                            onSelect={(event) => event.preventDefault()}
                        >
                            {t('print.language_ar')}
                        </DropdownMenuRadioItem>
                        <DropdownMenuRadioItem
                            value="en"
                            onSelect={(event) => event.preventDefault()}
                        >
                            {t('print.language_en')}
                        </DropdownMenuRadioItem>
                    </DropdownMenuRadioGroup>
                    {(photos || amounts || cancelled) && (
                        <DropdownMenuSeparator />
                    )}
                    {photos && (
                        <DropdownMenuCheckboxItem
                            checked={withoutPhotos}
                            onCheckedChange={(checked) =>
                                setWithoutPhotos(checked === true)
                            }
                            onSelect={(event) => event.preventDefault()}
                        >
                            {t('print.without_photos')}
                        </DropdownMenuCheckboxItem>
                    )}
                    {amounts && (
                        <DropdownMenuCheckboxItem
                            checked={withoutAmounts}
                            onCheckedChange={(checked) =>
                                setWithoutAmounts(checked === true)
                            }
                            onSelect={(event) => event.preventDefault()}
                        >
                            {t('print.hide_amounts')}
                        </DropdownMenuCheckboxItem>
                    )}
                    {cancelled && (
                        <DropdownMenuCheckboxItem
                            checked={withCancelled}
                            onCheckedChange={(checked) =>
                                setWithCancelled(checked === true)
                            }
                            onSelect={(event) => event.preventDefault()}
                        >
                            {t('print.include_cancelled')}
                        </DropdownMenuCheckboxItem>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}
