import { Fragment } from 'react';
import { LineDestinations } from '@/components/preforms/line-destinations';
import { useTranslation } from '@/hooks/use-translation';
import { listSeparator } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { LineDestination, LineSummary } from '@/types';

type LineSummaryListProps = {
    lines: LineSummary[];
    className?: string;
    /** One truncated line per item (narrow columns); the full text is its tooltip. */
    compact?: boolean;
    /** Where each line went, indexed like `lines` (the showroom orders log). */
    destinations?: LineDestination[][];
};

/**
 * What a preform sells, line by line, in a few words: the model, whether it is
 * the full set or some pieces, and the colour. Shared by the showroom orders
 * log and the delivery schedule.
 *
 * Pieces are separated with the language's own list separator, and each name
 * sits in its own `<bdi>`, so an English piece name in an Arabic sentence
 * keeps its place.
 */
export function LineSummaryList({
    lines,
    className,
    compact = false,
    destinations,
}: LineSummaryListProps) {
    const { t, locale } = useTranslation();
    const separator = listSeparator(locale);

    /** The same line as plain text, for the tooltip of a truncated line. */
    const plain = (line: LineSummary): string =>
        [
            line.name +
                (line.kind !== 'pieces' && line.quantity > 1
                    ? ` × ${line.quantity}`
                    : ''),
            line.kind === 'set' ? t('showroom_display.full_set') : null,
            line.kind === 'pieces'
                ? line.pieces
                      .map((piece) => `${piece.quantity} × ${piece.name}`)
                      .join(separator)
                : null,
            line.color,
        ]
            .filter(Boolean)
            .join(' · ');

    return (
        <ul className={cn(compact ? 'space-y-0.5' : 'space-y-1', className)}>
            {lines.map((line, index) => (
                <li
                    key={index}
                    className={cn('text-sm leading-snug', compact && 'flex')}
                >
                    <span
                        dir={compact ? 'auto' : undefined}
                        title={compact ? plain(line) : undefined}
                        className={cn(compact && 'min-w-0 truncate')}
                    >
                        <bdi className="font-medium">{line.name}</bdi>
                        {line.kind === 'set' && (
                            <span className="text-muted-foreground">
                                {' · '}
                                {t('showroom_display.full_set')}
                            </span>
                        )}
                        {line.kind !== 'pieces' && line.quantity > 1 && (
                            <span className="tabular"> × {line.quantity}</span>
                        )}
                        {line.kind === 'pieces' && (
                            <span className="text-muted-foreground">
                                {' · '}
                                {line.pieces.map((piece, position) => (
                                    <Fragment key={position}>
                                        {position > 0 && separator}
                                        <span className="tabular">
                                            {piece.quantity} ×
                                        </span>{' '}
                                        <bdi>{piece.name}</bdi>
                                    </Fragment>
                                ))}
                            </span>
                        )}
                        {line.color && (
                            <span className="text-muted-foreground">
                                {' · '}
                                <bdi>{line.color}</bdi>
                            </span>
                        )}
                    </span>
                    <LineDestinations
                        destinations={destinations?.[index] ?? []}
                        compact
                    />
                </li>
            ))}
        </ul>
    );
}
