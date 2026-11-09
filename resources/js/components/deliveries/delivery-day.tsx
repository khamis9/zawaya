import type { DragEvent } from 'react';
import { useState } from 'react';
import { DateDisplay } from '@/components/date-display';
import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { formatWeekday } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { Delivery, DeliveryDay } from '@/types';
import { DeliveryCard } from './delivery-card';
import type { DeliveryDialogKind } from './delivery-dialogs';

/** The card being dragged, so only cards of the same day accept it. */
export type DraggedDelivery = { date: string; id: number } | null;

type DeliveryDayColumnProps = {
    day: DeliveryDay;
    today: string;
    compact?: boolean;
    dragged: DraggedDelivery;
    onDragChange: (dragged: DraggedDelivery) => void;
    /** The day's delivery ids in their new order. */
    onReorder: (day: DeliveryDay, ids: number[]) => void;
    onAction: (kind: DeliveryDialogKind, delivery: Delivery) => void;
};

/** `ids` with one id moved to the place just before or after another. */
function moved(
    ids: number[],
    id: number,
    target: number,
    edge: 'before' | 'after',
): number[] {
    const without = ids.filter((value) => value !== id);
    const at = without.indexOf(target) + (edge === 'after' ? 1 : 0);

    return [...without.slice(0, at), id, ...without.slice(at)];
}

/**
 * One day of the schedule: its heading and its deliveries in route order.
 */
export function DeliveryDayColumn({
    day,
    today,
    compact = false,
    dragged,
    onDragChange,
    onReorder,
    onAction,
}: DeliveryDayColumnProps) {
    const { t, locale } = useTranslation();
    const [over, setOver] = useState<{
        id: number;
        edge: 'before' | 'after';
    } | null>(null);
    const ids = day.deliveries.map((delivery) => delivery.id);
    const isToday = day.date === today;
    const accepts = dragged?.date === day.date;

    const end = (): void => {
        setOver(null);
        onDragChange(null);
    };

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
            className="min-w-0 space-y-3"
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
                                place={index + 1}
                                isFirst={index === 0}
                                isLast={index === day.deliveries.length - 1}
                                compact={compact}
                                dragging={dragged?.id === delivery.id}
                                dropEdge={
                                    over?.id === delivery.id &&
                                    dragged?.id !== delivery.id
                                        ? over.edge
                                        : null
                                }
                                onMove={(direction) =>
                                    step(delivery.id, direction)
                                }
                                onAction={(kind) => onAction(kind, delivery)}
                                onDragStart={(
                                    event: DragEvent<HTMLElement>,
                                ) => {
                                    event.dataTransfer.effectAllowed = 'move';
                                    event.dataTransfer.setData(
                                        'text/plain',
                                        String(delivery.id),
                                    );

                                    const card =
                                        event.currentTarget.closest('article');

                                    if (card) {
                                        event.dataTransfer.setDragImage(
                                            card,
                                            16,
                                            16,
                                        );
                                    }

                                    onDragChange({
                                        date: day.date,
                                        id: delivery.id,
                                    });
                                }}
                                onDragEnd={end}
                                onDragOver={(event) => {
                                    if (!accepts) {
                                        return;
                                    }

                                    event.preventDefault();
                                    event.dataTransfer.dropEffect = 'move';

                                    const box =
                                        event.currentTarget.getBoundingClientRect();

                                    setOver({
                                        id: delivery.id,
                                        edge:
                                            event.clientY <
                                            box.top + box.height / 2
                                                ? 'before'
                                                : 'after',
                                    });
                                }}
                                onDrop={(event) => {
                                    if (
                                        !accepts ||
                                        dragged === null ||
                                        over === null
                                    ) {
                                        return;
                                    }

                                    event.preventDefault();

                                    const next = moved(
                                        ids,
                                        dragged.id,
                                        over.id,
                                        over.edge,
                                    );

                                    end();

                                    if (next.join() !== ids.join()) {
                                        onReorder(day, next);
                                    }
                                }}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
