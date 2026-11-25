import { router } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { Locale } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { update } from '@/routes/locale';

export const nativeLanguageNames: Record<Locale, string> = {
    en: 'English',
    ar: 'العربية',
};

const shortNames: Record<Locale, string> = {
    en: 'EN',
    ar: 'ع',
};

/**
 * Switches between English and Arabic. The choice is saved on the user
 * (or in the session for guests) and the page re-renders in place.
 *
 * The full language name shows from the `sm` breakpoint, or, with
 * `inTopbar`, once the top bar itself is wide enough (its width depends on
 * whether the sidebar is open, not only on the window).
 */
export function LanguageToggle({
    className,
    inTopbar = false,
}: {
    className?: string;
    inTopbar?: boolean;
}) {
    const { t, locale } = useTranslation();
    const [isSwitching, setIsSwitching] = useState(false);
    const target: Locale = locale === 'ar' ? 'en' : 'ar';

    const switchLanguage = (): void => {
        router.put(
            update.url(),
            { locale: target },
            {
                preserveScroll: true,
                onStart: () => setIsSwitching(true),
                // Pages cached in the old language must not be shown again.
                onSuccess: () => router.flushAll(),
                onFinish: () => setIsSwitching(false),
            },
        );
    };

    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={switchLanguage}
            disabled={isSwitching}
            aria-label={t('locale.switch_to', {
                language: nativeLanguageNames[target],
            })}
            className={cn(
                'gap-2 px-2.5 text-muted-foreground hover:text-foreground',
                className,
            )}
        >
            <Languages aria-hidden="true" />
            <span
                lang={target}
                className={cn(
                    'hidden text-foreground',
                    inTopbar ? '@lg/topbar:inline' : 'sm:inline',
                )}
            >
                {nativeLanguageNames[target]}
            </span>
            <span
                lang={target}
                className={cn(
                    'text-foreground',
                    inTopbar ? '@lg/topbar:hidden' : 'sm:hidden',
                )}
            >
                {shortNames[target]}
            </span>
        </Button>
    );
}
