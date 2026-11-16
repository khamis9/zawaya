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
    DeliveryNote,
    DragHandle,
    MoveButtons,
    PlaceBadge,
    PreformNumber,
    WarehouseBadge,
} from './delivery-parts';

type DeliveryRowProps = {
    delivery: Delivery;
    /** The day the row is shown in (yyyy-MM-dd), for drag and drop. */
    day: string;
    /** 1-based place in the day's route. */
    place: number;
    isFirst: boolean;
    isLast: boolean;
    /** Where a dragged row would land relative to this one. */
    dropEdge?: 'before' | 'after' | null;
    dragging?: boolean;
    onMove: (direction: -1 | 1) => void;
    onAction: (kind: DeliveryDialogKind) => void;
    /** Pointer down on the drag handle. */
    onDragStart: (event: ReactPointerEvent<HTMLElement>) => void;
};

/**
 * One stop on the day's route, as a wide row for the team reading it down the
 * page. Three zones: where it stands in the route (handle, place, number),
 * who and what (name, phone, address, goods), and what to do about it (badges,
 * amount to collect, note, menu).
 *
 * The row answers to the width of its list (a container query, not the
 * window): wide lists lay the zones side by side, narrow ones stack them, with
 * the menu staying at the top corner.
 */
export function DeliveryRow({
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
}: DeliveryRowProps) {
    const { t } = useTranslation();
    const { can } = useAuth();
    const canEdit = can('deliveries.update');

    return (
        <article
            data-delivery-id={delivery.id}
            data-delivery-date={day}
            aria-label={`${t('deliveries.stop', { number: place })} · #${delivery.number} ${delivery.customer_name}`}
            className={cn(
                'relative grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-3 rounded-xl border bg-card p-4 shadow-soft transition-[opacity,box-shadow] duration-150',
                '@3xl:grid-cols-[10.5rem_minmax(0,1fr)_minmax(12rem,19rem)_auto] @3xl:gap-x-6 @3xl:p-5',
                dragging && 'opacity-40',
                dropEdge === 'before' &&
                    'before:absolute before:inset-x-4 before:-top-[7px] before:h-[3px] before:rounded-full before:bg-primary',
                dropEdge === 'after' &&
                    'after:absolute after:inset-x-4 after:-bottom-[7px] after:h-[3px] after:rounded-full after:bg-primary',
            )}
        >
            {/* Where it stands in the route */}
            <div className="col-start-1 row-start-1 flex min-h-9 items-center gap-2">
                <DragHandle
                    onPointerDown={onDragStart}
                    className="-ms-1 size-8"
                />
                <PlaceBadge place={place} className="size-7" />
                <PreformNumber delivery={delivery} />
            </div>

            {/* Menu (and the touch arrows) */}
            {canEdit && (
                <div className="col-start-2 row-start-1 flex items-center gap-1 @3xl:col-start-4">
                    <MoveButtons
                        isFirst={isFirst}
                        isLast={isLast}
                        onMove={onMove}
                    />
                    <ActionsMenu
                        delivery={delivery}
                        isFirst={isFirst}
                        isLast={isLast}
                        onMove={onMove}
                        onAction={onAction}
                    />
                </div>
            )}

            {/* Who and what */}
            <div className="col-span-2 row-start-2 min-w-0 space-y-1.5 @3xl:col-span-1 @3xl:col-start-2 @3xl:row-start-1">
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <p className="text-base font-semibold">
                        <bdi>{delivery.customer_name}</bdi>
                    </p>
                    {delivery.phone && <PhoneLink phone={delivery.phone} />}
                </div>
                <p className="text-sm text-muted-foreground">
                    <bdi className="font-medium text-foreground">
                        {delivery.area}
                    </bdi>
                    {delivery.address && (
                        <>
                            {' · '}
                            <bdi>{delivery.address}</bdi>
                        </>
                    )}
                    {delivery.floor && (
                        <>
                            {' · '}
                            {t('fields.floor')} <bdi>{delivery.floor}</bdi>
                        </>
                    )}
                </p>
                <LineSummaryList lines={delivery.lines} className="pt-1" />
            </div>

            {/* What to do about it */}
            <div className="col-span-2 row-start-3 flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2 empty:hidden @3xl:col-span-1 @3xl:col-start-3 @3xl:row-start-1 @3xl:flex-col @3xl:items-end">
                {delivery.in_warehouse && (
                    <WarehouseBadge delivery={delivery} />
                )}
                <AmountDue delivery={delivery} className="gap-3" />
                <div className="w-full empty:hidden @3xl:flex @3xl:justify-end @3xl:[&>p]:w-full">
                    <DeliveryNote delivery={delivery} onAction={onAction} />
                </div>
            </div>
        </article>
    );
}
