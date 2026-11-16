import type { PointerEvent as ReactPointerEvent } from 'react';
import { DateDisplay } from '@/components/date-display';
import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { formatWeekday } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Delivery, DeliveryDay } from '@/types';
import { DeliveryCard } from './delivery-card';
import type { DeliveryDialogKind } from './delivery-dialogs';
import type { DeliveryDragState, DropTarget } from './use-delivery-drag';

type DeliveryDayColumnProps = {
    day: DeliveryDay;
    today: string;
    /** Classes for the column itself (the strip sizes its columns). */
    className?: string;
    /** The card being dragged, if any (it can come from another day). */
    drag: DeliveryDragState | null;
    onDragStart: (
        event: ReactPointerEvent<HTMLElement>,
        delivery: Delivery,
    ) => void;
    /** The day's delivery ids in their new order. */
    onReorder: (day: DeliveryDay, ids: number[]) => void;
    onAction: (kind: DeliveryDialogKind, delivery: Delivery) => void;
};

/** Where `target` falls among `others` (the day's ids without the dragged one), from 0. */
function slotIndex(others: number[], target: DropTarget): number {
    return target.id === null
        ? others.length
        : others.indexOf(target.id) + (target.edge === 'after' ? 1 : 0);
}

/** `ids` with one id moved next to the drop target (or last). */
export function moved(ids: number[], id: number, target: DropTarget): number[] {
    const without = ids.filter((value) => value !== id);
    const at = slotIndex(without, target);

    return [...without.slice(0, at), id, ...without.slice(at)];
}

/**
 * The 1-based place a dragged delivery takes in a day when dropped at
 * `target`: what the server's reschedule `position` expects.
 */
export function slotPosition(
    ids: number[],
    id: number,
    target: DropTarget,
): number {
    return (
        slotIndex(
            ids.filter((value) => value !== id),
            target,
        ) + 1
    );
}

/**
 * Which edge of the card with `id` the dragged card would land against, for
 * the caramel insertion line (null when it isn't there or can't land).
 */
export function dropEdgeOf(
    id: number,
    day: string,
    drag: DeliveryDragState | null,
): 'before' | 'after' | null {
    const target = drag?.target;

    return target &&
        target.allowed &&
        target.date === day &&
        target.id === id &&
        drag.delivery.id !== id
        ? target.edge
        : null;
}

/** Swaps a delivery with its neighbour, for the arrows and the menu. */
export function stepped(
    ids: number[],
    id: number,
    direction: -1 | 1,
): number[] {
    const from = ids.indexOf(id);
    const next = [...ids];
    [next[from], next[from + direction]] = [next[from + direction], next[from]];

    return next;
}

/**
 * One day of the week strip: its heading and its deliveries in route order.
 * The whole column is a drop target (`data-delivery-day`): dropping a card
 * from another day reschedules it to this one, next to the card under the
 * pointer (the caramel line shows where).
 *
 * The column has padding of its own, so the highlight drawn around the whole
 * column (heading and cards) never touches the text, and the first and last
 * columns keep their text clear of the strip's edges.
 */
export function DeliveryDayColumn({
    day,
    today,
    className,
    drag,
    onDragStart,
    onReorder,
    onAction,
}: DeliveryDayColumnProps) {
    const { t, locale } = useTranslation();
    const ids = day.deliveries.map((delivery) => delivery.id);
    const isToday = day.date === today;
    const target = drag?.target?.date === day.date ? drag.target : null;
    const incoming = target !== null && drag?.from !== day.date;
    const count = t('deliveries.count', { count: day.deliveries.length });

    return (
        <section
            aria-labelledby={`day-${day.date}`}
            data-delivery-day={day.date}
            className={cn(
                'relative flex min-w-0 flex-col gap-3 rounded-xl border border-transparent p-2.5 transition-[background-color] duration-150',
                // The ring is an overlay on the column's edge: the strip's
                // scroll box never clips it, and the padding keeps the
                // heading and cards clear of it.
                incoming &&
                    'after:pointer-events-none after:absolute after:inset-0 after:rounded-xl after:ring-2 after:ring-inset',
                incoming &&
                    target.allowed &&
                    'bg-caramel-soft/60 after:ring-primary',
                incoming &&
                    !target.allowed &&
                    'bg-danger-soft/60 after:ring-danger/50',
                className,
            )}
        >
            <header className="space-y-1 border-b pb-2">
                <div className="flex min-h-6 min-w-0 items-center gap-2">
                    <h2
                        id={`day-${day.date}`}
                        className="min-w-0 truncate text-sm font-semibold"
                    >
                        {formatWeekday(day.date, locale)}
                    </h2>
                    {isToday && (
                        <StatusBadge variant="brand">
                            {t('deliveries.today')}
                        </StatusBadge>
                    )}
                </div>
                <div className="flex items-center justify-between gap-2">
                    <DateDisplay
                        value={day.date}
                        className="text-xs text-muted-foreground"
                    />
                    <span
                        title={count}
                        aria-label={count}
                        className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground tabular"
                    >
                        {day.deliveries.length}
                    </span>
                </div>
            </header>

            {/* Over the column, so the cards never shift while dragging. */}
            {incoming && !target.allowed && (
                <p className="pointer-events-none absolute inset-x-4 top-16 z-10 rounded-lg bg-card px-3 py-2 text-center text-xs font-medium text-balance break-words text-danger shadow-raised">
                    {t('deliveries.errors.before_order_date')}
                </p>
            )}

            {day.deliveries.length === 0 ? (
                <div
                    className={cn(
                        'flex min-h-24 flex-1 flex-col items-center gap-2 rounded-xl border border-dashed px-3 py-6 text-center text-sm text-balance text-muted-foreground',
                        // The line sits at the top: the card would be the first.
                        incoming && target.allowed
                            ? 'justify-start border-primary'
                            : 'justify-center',
                    )}
                >
                    {incoming && target.allowed ? (
                        <>
                            <span
                                aria-hidden="true"
                                className="h-[3px] w-full rounded-full bg-primary"
                            />
                            <span className="text-caramel-ink">
                                {t('deliveries.drop_here')}
                            </span>
                        </>
                    ) : (
                        t('deliveries.empty_day')
                    )}
                </div>
            ) : (
                <ul className="space-y-3">
                    {day.deliveries.map((delivery, index) => (
                        <li key={delivery.id}>
                            <DeliveryCard
                                delivery={delivery}
                                day={day.date}
                                place={index + 1}
                                isFirst={index === 0}
                                isLast={index === day.deliveries.length - 1}
                                dragging={drag?.delivery.id === delivery.id}
                                dropEdge={dropEdgeOf(
                                    delivery.id,
                                    day.date,
                                    drag,
                                )}
                                onMove={(direction) =>
                                    onReorder(
                                        day,
                                        stepped(ids, delivery.id, direction),
                                    )
                                }
                                onAction={(kind) => onAction(kind, delivery)}
                                onDragStart={(event) =>
                                    onDragStart(event, delivery)
                                }
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
