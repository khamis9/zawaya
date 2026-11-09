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
export type PrintQuery = { lang?: 'en'; photos?: 0 };

export type PrintAction = {
    label: string;
    url: (query: PrintQuery) => string;
};

type PrintMenuProps = {
    /** The first is the main button; the others are in the menu. */
    actions: [PrintAction, ...PrintAction[]];
    /** Offer "Print without photos" (production orders). */
    photos?: boolean;
};

/**
 * Print button with its options. Each action is a real link to a print page,
 * which opens in a new tab and brings up the print dialog by itself; a link
 * (rather than window.open) is what tablets reliably allow.
 */
export function PrintMenu({ actions, photos = false }: PrintMenuProps) {
    const { t } = useTranslation();
    const [language, setLanguage] = useState<'ar' | 'en'>('ar');
    const [withoutPhotos, setWithoutPhotos] = useState(false);
    const [primary, ...others] = actions;

    const query: PrintQuery = {
        ...(language === 'en' ? { lang: 'en' as const } : {}),
        ...(photos && withoutPhotos ? { photos: 0 as const } : {}),
    };

    return (
        <div className="inline-flex">
            <Button asChild variant="outline" className="rounded-e-none">
                <a href={primary.url(query)} target="_blank" rel="noopener">
                    <Printer aria-hidden="true" />
                    {primary.label}
                </a>
            </Button>
            <DropdownMenu modal={false}>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label={t('print.options')}
                        title={t('print.options')}
                        className="-ms-px rounded-s-none"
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
                    {photos && (
                        <>
                            <DropdownMenuSeparator />
                            <DropdownMenuCheckboxItem
                                checked={withoutPhotos}
                                onCheckedChange={(checked) =>
                                    setWithoutPhotos(checked === true)
                                }
                                onSelect={(event) => event.preventDefault()}
                            >
                                {t('print.without_photos')}
                            </DropdownMenuCheckboxItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );
}
