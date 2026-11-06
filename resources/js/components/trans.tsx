import type { ReactNode } from 'react';
import { Fragment } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import type { TranslationKey } from '@/lib/i18n';

/** An invisible separator that never appears in translations. */
const MARK = '⁣';

/**
 * A translation whose `:placeholders` are React nodes (links, emphasis…), so
 * each language keeps its own word order.
 *
 * @example <Trans k="activity.events.created" values={{ subject: <Link …/> }} />
 */
export function Trans({
    k,
    values,
}: {
    k: TranslationKey;
    values: Record<string, ReactNode>;
}) {
    const { t } = useTranslation();
    const names = Object.keys(values);
    const markers = Object.fromEntries(
        names.map((name, index) => [name, `${MARK}${index}${MARK}`]),
    );
    const parts = t(k, markers).split(new RegExp(`${MARK}(\\d+)${MARK}`));

    return (
        <>
            {parts.map((part, index) =>
                index % 2 === 0 ? (
                    part
                ) : (
                    <Fragment key={index}>
                        {values[names[Number(part)]]}
                    </Fragment>
                ),
            )}
        </>
    );
}
