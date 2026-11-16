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
    compact?: boolean;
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

/** `ids` with one id moved next to the drop target (or last). */
export function moved(ids: number[], id: number, target: DropTarget): number[] {
    const without = ids.filter((value) => value !== id);
    const at =
        target.id === null
            ? without.length
            : without.indexOf(target.id) + (target.edge === 'after' ? 1 : 0);

    return [...without.slice(0, at), id, ...without.slice(at)];
}

/**
 * One day of the schedule: its heading and its deliveries in route order.
 * The whole column is a drop target (`data-delivery-day`): dropping a card
 * from another day reschedules it to this one.
 */
export function DeliveryDayColumn({
    day,
    today,
    compact = false,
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

    const step = (id: number, direction: -1 | 1): void => {
        const from = ids.indexOf(id);
        const next = [...ids];
        [next[from], next[from + direction]] = [
            next[from + direction],
            next[from],
        ];
        onReorder(day, next);
    };

    return (
        <section
            aria-labelledby={`day-${day.date}`}
            data-delivery-day={day.date}
            className={cn(
                'relative flex min-w-0 flex-col gap-3 rounded-xl transition-[background-color] duration-150',
                // The ring is an overlay inside the column: the strip's scroll
                // box never clips it and the header border can't cover it.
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
            <header
                className={cn(
                    'border-b pb-2',
                    compact
                        ? 'space-y-1'
                        : 'flex flex-wrap items-baseline gap-x-2 gap-y-1',
                )}
            >
                <div className="flex min-h-6 min-w-0 items-center gap-2">
                    <h2
                        id={`day-${day.date}`}
                        className="min-w-0 truncate text-sm font-semibold"
                    >
                        {formatWeekday(day.date, locale)}
                        {!compact && (
                            <>
                                {' '}
                                <DateDisplay
                                    value={day.date}
                                    className="font-normal text-muted-foreground"
                                />
                            </>
                        )}
                    </h2>
                    {isToday && (
                        <StatusBadge variant="brand">
                            {t('deliveries.today')}
                        </StatusBadge>
                    )}
                </div>
                {compact ? (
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
                ) : (
                    <span className="ms-auto text-xs text-muted-foreground tabular">
                        {count}
                    </span>
                )}
            </header>

            {incoming && (
                <p
                    className={cn(
                        'mx-2 min-w-0 rounded-lg px-3 py-2 text-center text-xs font-medium text-balance break-words',
                        target.allowed
                            ? 'bg-card text-caramel-ink'
                            : 'bg-card text-danger',
                    )}
                >
                    {target.allowed
                        ? t('deliveries.drop_here')
                        : t('deliveries.errors.before_order_date')}
                </p>
            )}

            {day.deliveries.length === 0 ? (
                <p className="flex min-h-24 flex-1 items-center justify-center rounded-xl border border-dashed px-3 py-6 text-center text-sm text-balance text-muted-foreground">
                    {t('deliveries.empty_day')}
                </p>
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
                                compact={compact}
                                dragging={drag?.delivery.id === delivery.id}
                                dropEdge={
                                    !incoming &&
                                    target?.id === delivery.id &&
                                    drag?.delivery.id !== delivery.id
                                        ? target.edge
                                        : null
                                }
                                onMove={(direction) =>
                                    step(delivery.id, direction)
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
