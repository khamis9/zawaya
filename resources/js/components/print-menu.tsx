import { usePage } from '@inertiajs/react';
import { ChevronDown, FileDown, Printer } from 'lucide-react';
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
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useIsIos } from '@/hooks/use-is-ios';
import { useTranslation } from '@/hooks/use-translation';

/**
 * Query parameters every print route understands. Without `lang` a document
 * prints in the default language of the system settings.
 */
export type PrintQuery = {
    lang?: 'ar' | 'en';
    photos?: 0;
    amounts?: 0;
    cancelled?: 1;
    prices?: 1;
    /** The same document as a PDF, rendered on the server. */
    format?: 'pdf';
    /** With `format: 'pdf'`: save the file instead of showing it. */
    download?: 1;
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
    /** Offer "With prices", off by default (a supplier's order). */
    prices?: boolean;
};

/**
 * Print button with its options, drawn as one joined split button: the main
 * action, a divider, and the arrow that opens the options. Each action is a
 * real link to a print page, which opens in a new tab and brings up the print
 * dialog by itself; a link (rather than window.open) is what tablets reliably
 * allow. Logical classes keep it mirrored in Arabic.
 *
 * "Download PDF" asks the server for the same page as a PDF. On iPhone and iPad
 * every print action opens that PDF instead, because Safari prints a PDF exactly
 * but lays its own margins and page breaks over a web page.
 */
export function PrintMenu({
    actions,
    photos = false,
    amounts = false,
    cancelled = false,
    prices = false,
}: PrintMenuProps) {
    const { t } = useTranslation();
    const isIos = useIsIos();
    const defaultLanguage = usePage().props.print.default_language ?? 'ar';
    // Null until someone picks one here: the server's default applies.
    const [chosenLanguage, setLanguage] = useState<'ar' | 'en' | null>(null);
    const language = chosenLanguage ?? defaultLanguage;
    const [withoutPhotos, setWithoutPhotos] = useState(false);
    const [withoutAmounts, setWithoutAmounts] = useState(false);
    const [withCancelled, setWithCancelled] = useState(false);
    const [withPrices, setWithPrices] = useState(false);
    const [primary, ...others] = actions;

    const query: PrintQuery = {
        ...(chosenLanguage ? { lang: chosenLanguage } : {}),
        ...(photos && withoutPhotos ? { photos: 0 as const } : {}),
        ...(amounts && withoutAmounts ? { amounts: 0 as const } : {}),
        ...(cancelled && withCancelled ? { cancelled: 1 as const } : {}),
        ...(prices && withPrices ? { prices: 1 as const } : {}),
    };

    const pdfQuery: PrintQuery = { ...query, format: 'pdf' };
    // iOS prints the PDF; everywhere else the print page.
    const printUrl = (action: PrintAction): string =>
        action.url(isIos ? pdfQuery : query);

    return (
        <div className="inline-flex items-stretch overflow-hidden rounded-lg border border-input bg-card shadow-xs">
            <Button
                asChild
                variant="ghost"
                className="rounded-none focus-visible:ring-inset"
            >
                <a href={printUrl(primary)} target="_blank" rel="noopener">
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
                                href={printUrl(action)}
                                target="_blank"
                                rel="noopener"
                            >
                                <Printer aria-hidden="true" />
                                {action.label}
                            </a>
                        </DropdownMenuItem>
                    ))}
                    {others.length > 0 && <DropdownMenuSeparator />}
                    {actions.length === 1 ? (
                        <DropdownMenuItem asChild>
                            <a
                                href={primary.url({
                                    ...pdfQuery,
                                    download: 1,
                                })}
                                download
                            >
                                <FileDown aria-hidden="true" />
                                {t('print.download_pdf')}
                            </a>
                        </DropdownMenuItem>
                    ) : (
                        <DropdownMenuSub>
                            <DropdownMenuSubTrigger>
                                <FileDown aria-hidden="true" />
                                {t('print.download_pdf')}
                            </DropdownMenuSubTrigger>
                            <DropdownMenuSubContent>
                                {actions.map((action) => (
                                    <DropdownMenuItem
                                        key={action.label}
                                        asChild
                                    >
                                        <a
                                            href={action.url({
                                                ...pdfQuery,
                                                download: 1,
                                            })}
                                            download
                                        >
                                            {action.label}
                                        </a>
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuSubContent>
                        </DropdownMenuSub>
                    )}
                    <DropdownMenuSeparator />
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
                    {(photos || amounts || cancelled || prices) && (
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
                    {prices && (
                        <DropdownMenuCheckboxItem
                            checked={withPrices}
                            onCheckedChange={(checked) =>
                                setWithPrices(checked === true)
                            }
                            onSelect={(event) => event.preventDefault()}
                        >
                            {t('print.show_prices')}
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
