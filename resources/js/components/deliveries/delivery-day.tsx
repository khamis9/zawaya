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
                'min-w-0 space-y-3 rounded-xl transition-[background-color,box-shadow] duration-150',
                incoming &&
                    target.allowed &&
                    'bg-caramel-soft/60 ring-2 ring-primary ring-offset-4 ring-offset-background',
                incoming &&
                    !target.allowed &&
                    'bg-danger-soft/60 ring-2 ring-danger/50 ring-offset-4 ring-offset-background',
            )}
        >
            <header
                className={cn(
                    'flex flex-wrap items-baseline gap-x-2 gap-y-1 border-b pb-2',
                    isToday && 'border-primary',
                )}
            >
                <h2 id={`day-${day.date}`} className="text-sm font-semibold">
                    {formatWeekday(day.date, locale)}{' '}
                    <DateDisplay
                        value={day.date}
                        className="font-normal text-muted-foreground"
                    />
                </h2>
                {isToday && (
                    <StatusBadge variant="brand">
                        {t('deliveries.today')}
                    </StatusBadge>
                )}
                <span className="ms-auto text-xs text-muted-foreground tabular">
                    {t('deliveries.count', { count: day.deliveries.length })}
                </span>
            </header>

            {incoming && (
                <p
                    className={cn(
                        'rounded-lg px-3 py-2 text-center text-xs font-medium',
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
                <p className="rounded-xl border border-dashed px-3 py-6 text-center text-sm text-muted-foreground">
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
