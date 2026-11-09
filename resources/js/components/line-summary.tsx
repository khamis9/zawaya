import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { LineSummary } from '@/types';

/**
 * What a preform sells, line by line, in a few words: the model, whether it is
 * the full set or some pieces, and the colour. Shared by the showroom orders
 * log and the delivery schedule.
 */
export function LineSummaryList({
    lines,
    className,
}: {
    lines: LineSummary[];
    className?: string;
}) {
    const { t } = useTranslation();

    return (
        <ul className={cn('space-y-1', className)}>
            {lines.map((line, index) => (
                <li key={index} className="text-sm leading-snug">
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
                                <span key={position}>
                                    {position > 0 && '، '}
                                    <span className="tabular">
                                        {piece.quantity} ×
                                    </span>{' '}
                                    <bdi>{piece.name}</bdi>
                                </span>
                            ))}
                        </span>
                    )}
                    {line.color && (
                        <span className="text-muted-foreground">
                            {' · '}
                            <bdi>{line.color}</bdi>
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
