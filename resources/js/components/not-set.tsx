import { createContext, useContext } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from '@/hooks/use-translation';

/**
 * How a missing value is drawn. Detail views (`<InfoItem>`) say a value is
 * "Not set"; everywhere else (table cells) a missing value is left visually
 * empty, so `<Money>` and `<DateDisplay>` ask this context what to show.
 */
type EmptyValueStyle = 'blank' | 'not_set';

const EmptyValueContext = createContext<EmptyValueStyle>('blank');

export function EmptyValueProvider({
    style,
    children,
}: {
    style: EmptyValueStyle;
    children: ReactNode;
}) {
    return (
        <EmptyValueContext.Provider value={style}>
            {children}
        </EmptyValueContext.Provider>
    );
}

/** A muted, translated "Not set". */
export function NotSet({ className }: { className?: string }) {
    const { t } = useTranslation();

    return (
        <span className={className ?? 'text-muted-foreground'}>
            {t('common.not_set')}
        </span>
    );
}

/** What to render for a missing value in the current context. */
export function EmptyValue({ className }: { className?: string }) {
    const style = useContext(EmptyValueContext);

    return style === 'not_set' ? (
        <NotSet className={className} />
    ) : (
        <span aria-hidden="true" className={className} />
    );
}
