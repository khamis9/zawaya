import { ArrowRight, ClipboardCheck, Pencil } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/hooks/use-translation';
import type { ReviewChange } from '@/types';

/** The line's own fields, shown as "old → new". */
const fieldLabels = {
    name: 'fields.model_name',
    layout: 'fields.type',
    color: 'fields.color',
    details: 'fields.details',
    remarks: 'fields.notes',
} as const;

function Change({ change }: { change: ReviewChange }) {
    const { t } = useTranslation();

    const shift = (before: ReactNode, after: ReactNode): ReactNode => (
        <span className="inline-flex items-center gap-1.5 tabular">
            <bdi>{before}</bdi>
            <ArrowRight
                aria-hidden="true"
                className="size-3.5 shrink-0 rtl:-scale-x-100"
            />
            <bdi>{after}</bdi>
        </span>
    );

    const sold = (unit: ReviewChange['old']): string =>
        unit === 'set'
            ? t('showroom_display.full_set')
            : unit === 'pieces'
              ? t('showroom_display.pieces')
              : t('common.not_set');

    const written = (value: ReviewChange['old']): ReactNode =>
        value === null || value === undefined || value === ''
            ? t('common.not_set')
            : change.kind === 'layout'
              ? t(`production_orders.types.${value as 'generic'}`)
              : value;

    switch (change.kind) {
        case 'name':
        case 'layout':
        case 'color':
        case 'details':
        case 'remarks':
            return (
                <li>
                    {t(fieldLabels[change.kind])}:{' '}
                    {shift(written(change.old), written(change.new))}
                </li>
            );
        case 'quantity':
            return (
                <li>
                    {t('production_orders.review.quantity')}:{' '}
                    {shift(change.old, change.new)}
                </li>
            );
        case 'sale_unit':
            return (
                <li>
                    {t('preforms.sold_as')}:{' '}
                    {shift(sold(change.old), sold(change.new))}
                </li>
            );
        case 'piece_added':
            return (
                <li>
                    {t('production_orders.review.piece_added')}:{' '}
                    <bdi>{change.name}</bdi> ×{' '}
                    <span className="tabular">{change.new}</span>
                </li>
            );
        case 'piece_removed':
            return (
                <li>
                    {t('production_orders.review.piece_removed')}:{' '}
                    <bdi>{change.name}</bdi> ×{' '}
                    <span className="tabular">{change.old}</span>
                </li>
            );
        case 'piece_quantity':
            return (
                <li>
                    <bdi>{change.name}</bdi>{' '}
                    {t('production_orders.review.quantity')}:{' '}
                    {shift(change.old, change.new)}
                </li>
            );
        case 'photos_added':
            return (
                <li>
                    {t('production_orders.review.photos_added', {
                        count: Number(change.new ?? 0),
                    })}
                </li>
            );
        case 'photos_removed':
            return (
                <li>
                    {t('production_orders.review.photos_removed', {
                        count: Number(change.old ?? 0),
                    })}
                </li>
            );
    }
}

/**
 * Shown to the showroom while the preform line changed after its order was
 * made. Saving the order clears it and tells the factory it was updated.
 */
export function ProductionOrderReviewBanner({
    changes,
    onUpdate,
}: {
    changes: ReviewChange[];
    /** Opens the order's edit form; omitted when the user may not edit it. */
    onUpdate?: () => void;
}) {
    const { t } = useTranslation();

    return (
        <div
            role="status"
            className="flex flex-col gap-3 rounded-xl border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-warning sm:flex-row sm:items-start"
        >
            <ClipboardCheck
                aria-hidden="true"
                className="mt-0.5 size-4 shrink-0"
            />
            <div className="min-w-0 flex-1 space-y-1.5">
                <p className="font-semibold">
                    {t('production_orders.review.title')}
                </p>
                {changes.length > 0 && (
                    <ul className="list-disc space-y-0.5 ps-5 text-foreground">
                        {changes.map((change, position) => (
                            <Change
                                key={`${change.kind}:${change.name ?? ''}:${position}`}
                                change={change}
                            />
                        ))}
                    </ul>
                )}
                <p>{t('production_orders.review.hint')}</p>
            </div>
            {onUpdate && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={onUpdate}
                    className="shrink-0 self-start"
                >
                    <Pencil aria-hidden="true" />
                    {t('production_orders.review.action')}
                </Button>
            )}
        </div>
    );
}
