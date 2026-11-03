import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';
import { translate } from '@/lib/i18n';
import type {
    Direction,
    Locale,
    Replacements,
    TranslationKey,
} from '@/lib/i18n';

export type TranslateFn = (
    key: TranslationKey,
    replacements?: Replacements,
) => string;

export type UseTranslationReturn = {
    t: TranslateFn;
    locale: Locale;
    direction: Direction;
    isRtl: boolean;
};

/**
 * Access the current locale and a typed `t()` bound to the shared translations.
 */
export function useTranslation(): UseTranslationReturn {
    const { locale, direction, translations } = usePage().props;

    const t = useCallback<TranslateFn>(
        (key, replacements) => translate(translations ?? {}, key, replacements),
        [translations],
    );

    return { t, locale, direction, isRtl: direction === 'rtl' };
}
