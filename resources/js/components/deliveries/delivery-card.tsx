import type { PointerEvent as ReactPointerEvent } from 'react';
import { LineSummaryList } from '@/components/line-summary';
import { PhoneLink } from '@/components/phone-link';
import { useAuth } from '@/hooks/use-auth';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { Delivery } from '@/types';
import type { DeliveryDialogKind } from './delivery-dialogs';
import {
    ActionsMenu,
    AmountDue,
    Clip,
    DeliveryNote,
    DragHandle,
    MoveButtons,
    PlaceBadge,
    PreformNumber,
    WarehouseBadge,
} from './delivery-parts';

type DeliveryCardProps = {
    delivery: Delivery;
    /** The day the card is shown in (yyyy-MM-dd), for drag and drop. */
    day: string;
    /** 1-based place in the day's route. */
    place: number;
    isFirst: boolean;
    isLast: boolean;
    /** Where a dragged card would land relative to this one. */
    dropEdge?: 'before' | 'after' | null;
    dragging?: boolean;
    onMove: (direction: -1 | 1) => void;
    onAction: (kind: DeliveryDialogKind) => void;
    /** Pointer down on the drag handle. */
    onDragStart: (event: ReactPointerEvent<HTMLElement>) => void;
};

/**
 * One delivery in the week strip's narrow columns (the day view uses
 * `DeliveryRow`). The team can reorder or move it to another day (drag handle
 * with a mouse, arrows on touch screens, menu for the keyboard), reschedule,
 * add a note, mark it delivered or postpone it.
 *
 * Every line is kept to one row: header (handle, place, number, menu), badges
 * below it, name, phone, area with the address and floor muted under it, goods
 * one per line, and the amount to collect on a row of its own. Long text is cut
 * with an ellipsis and its full text is the tooltip.
 */
export function DeliveryCard({
    delivery,
    day,
    place,
    isFirst,
    isLast,
    dropEdge = null,
    dragging = false,
    onMove,
    onAction,
    onDragStart,
}: DeliveryCardProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const canEdit = can('deliveries.update');
    const addressLine = [
        delivery.address,
        delivery.floor ? `${t('fields.floor')} ${delivery.floor}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <article
            data-delivery-id={delivery.id}
            data-delivery-date={day}
            aria-label={`${t('deliveries.stop', { number: place })} · #${delivery.number} ${delivery.customer_name}`}
            className={cn(
                'relative min-w-0 space-y-2 rounded-xl border bg-card p-2.5 shadow-soft transition-[opacity,box-shadow] duration-150',
                dragging && 'opacity-40',
                dropEdge === 'before' &&
                    'before:absolute before:inset-x-3 before:-top-[5px] before:h-[3px] before:rounded-full before:bg-primary',
                dropEdge === 'after' &&
                    'after:absolute after:inset-x-3 after:-bottom-[5px] after:h-[3px] after:rounded-full after:bg-primary',
            )}
        >
            <div className="flex items-center gap-1">
                <DragHandle
                    onPointerDown={onDragStart}
                    className="-ms-1 size-7"
                />
                <PlaceBadge place={place} />
                <PreformNumber delivery={delivery} />

                {canEdit && (
                    <div className="ms-auto flex items-center gap-0.5">
                        <ActionsMenu
                            delivery={delivery}
                            isFirst={isFirst}
                            isLast={isLast}
                            onMove={onMove}
                            onAction={onAction}
                        />
                    </div>
                )}
            </div>

            {(delivery.warehouse_progress.state !== null || canEdit) && (
                <div className="flex flex-wrap items-center gap-1 empty:hidden">
                    <WarehouseBadge delivery={delivery} />
                    <span className="ms-auto hidden gap-0.5 pointer-coarse:flex">
                        <MoveButtons
                            isFirst={isFirst}
                            isLast={isLast}
                            onMove={onMove}
                        />
                    </span>
                </div>
            )}

            <div className="min-w-0 space-y-0.5">
                <Clip title={delivery.customer_name} className="font-semibold">
                    {delivery.customer_name}
                </Clip>
                {delivery.phone && (
                    <PhoneLink phone={delivery.phone} actions={false} />
                )}
                <Clip title={delivery.area} className="text-sm font-medium">
                    {delivery.area}
                </Clip>
                {addressLine && (
                    <Clip
                        title={addressLine}
                        className="text-xs text-muted-foreground"
                    >
                        {addressLine}
                    </Clip>
                )}
            </div>

            <LineSummaryList lines={delivery.lines} compact />

            <AmountDue
                delivery={delivery}
                className="flex-wrap justify-between"
            />

            <DeliveryNote delivery={delivery} clamp onAction={onAction} />
        </article>
    );
}
