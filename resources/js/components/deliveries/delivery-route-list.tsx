import { Truck } from 'lucide-react';
import type { PointerEvent as ReactPointerEvent } from 'react';
import { DateDisplay } from '@/components/date-display';
import { EmptyState } from '@/components/empty-state';
import { StatusBadge } from '@/components/status-badge';
import { useTranslation } from '@/hooks/use-translation';
import { formatWeekday } from '@/lib/format';
import type { Delivery, DeliveryDay } from '@/types';
import { dropEdgeOf, stepped } from './delivery-day';
import type { DeliveryDialogKind } from './delivery-dialogs';
import { DeliveryRow } from './delivery-row';
import type { DeliveryDragState } from './use-delivery-drag';

type DeliveryRouteListProps = {
    day: DeliveryDay;
    today: string;
    drag: DeliveryDragState | null;
    onDragStart: (
        event: ReactPointerEvent<HTMLElement>,
        delivery: Delivery,
    ) => void;
    /** The day's delivery ids in their new order. */
    onReorder: (day: DeliveryDay, ids: number[]) => void;
    onAction: (kind: DeliveryDialogKind, delivery: Delivery) => void;
};

/**
 * The Day view: one day's route as a list of wide rows across the page, in the
 * order the team drives it. The day is a drop target (`data-delivery-day`) like
 * a strip column, so the same pointer drag reorders it (a caramel line shows
 * where the row would land), and touch screens use the arrows.
 */
export function DeliveryRouteList({
    day,
    today,
    drag,
    onDragStart,
    onReorder,
    onAction,
}: DeliveryRouteListProps) {
    const { t, locale } = useTranslation();
    const ids = day.deliveries.map((delivery) => delivery.id);
    const count = t('deliveries.count', { count: day.deliveries.length });

    return (
        <section
            aria-labelledby={`day-${day.date}`}
            data-delivery-day={day.date}
            className="flex min-w-0 flex-col gap-4"
        >
            <header className="flex flex-wrap items-baseline gap-x-3 gap-y-1 border-b pb-3">
                <h2 id={`day-${day.date}`} className="text-lg font-semibold">
                    {formatWeekday(day.date, locale)}{' '}
                    <DateDisplay
                        value={day.date}
                        className="font-normal text-muted-foreground"
                    />
                </h2>
                {day.date === today && (
                    <StatusBadge variant="brand">
                        {t('deliveries.today')}
                    </StatusBadge>
                )}
                <span className="ms-auto text-sm text-muted-foreground tabular">
                    {count}
                </span>
            </header>

            {day.deliveries.length === 0 ? (
                <EmptyState
                    icon={Truck}
                    title={t('deliveries.empty_day_long')}
                    className="py-16"
                />
            ) : (
                <ul className="@container space-y-3">
                    {day.deliveries.map((delivery, index) => (
                        <li key={delivery.id}>
                            <DeliveryRow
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
