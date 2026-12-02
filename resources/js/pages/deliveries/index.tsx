import { Head, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
    TriangleAlert,
} from 'lucide-react';
import { useCallback, useEffect, useId, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { toast } from 'sonner';
import { moved, slotPosition } from '@/components/deliveries/delivery-day';
import { DeliveryDialog } from '@/components/deliveries/delivery-dialogs';
import type { DeliveryDialogKind } from '@/components/deliveries/delivery-dialogs';
import { DeliveryRouteList } from '@/components/deliveries/delivery-route-list';
import { DeliveryStrip } from '@/components/deliveries/delivery-strip';
import type { DeliveryStripHandle } from '@/components/deliveries/delivery-strip';
import { useDeliveryDrag } from '@/components/deliveries/use-delivery-drag';
import type { DropTarget } from '@/components/deliveries/use-delivery-drag';
import { DateInput } from '@/components/form/date-field';
import { PageContainer } from '@/components/page-container';
import { PageHeader } from '@/components/page-header';
import { PrintMenu } from '@/components/print-menu';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useTranslation } from '@/hooks/use-translation';
import { addDays, formatDate } from '@/lib/format';
import { deliverySheet } from '@/routes/print';
import { index, reorder, reschedule } from '@/routes/deliveries';
import type { Delivery, DeliveryDay } from '@/types';

type DeliveriesIndexProps = {
    /** The day shown, or the day the strip starts on. yyyy-MM-dd */
    date: string;
    view: 'day' | 'week';
    today: string;
    /** One day in the day view; a window of days around the start in the strip. */
    days: DeliveryDay[];
    overdue: { count: number; oldest: string | null };
    /** A delivery to scroll to and flash (a link from the weekly plan or the dashboard). */
    highlight: number | null;
    shows_amounts: boolean;
};

const ISO = /^\d{4}-\d{2}-\d{2}$/;

/** How the linked delivery shows for a moment (full class names, so Tailwind finds them). */
const FLASH_CLASSES = [
    'ring-2',
    'ring-caramel-ink',
    'ring-offset-2',
    'ring-offset-background',
];
const FLASH_MILLISECONDS = 2500;

export default function DeliveriesIndex({
    date,
    view,
    today,
    days,
    overdue,
    highlight,
    shows_amounts: showsAmounts,
}: DeliveriesIndexProps) {
    const { t } = useTranslation();
    const dateId = useId();

    // Opened from a link to one delivery: bring it into view and flash it.
    useEffect(() => {
        if (highlight === null) {
            return;
        }

        let timer: number | undefined;
        let target: Element | null = null;
        const frame = window.requestAnimationFrame(() => {
            target = document.querySelector(
                `[data-delivery-id="${highlight}"]`,
            );

            if (!target) {
                return;
            }

            target.scrollIntoView({
                block: 'center',
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                    .matches
                    ? 'auto'
                    : 'smooth',
            });
            target.classList.add(...FLASH_CLASSES);
            timer = window.setTimeout(
                () => target?.classList.remove(...FLASH_CLASSES),
                FLASH_MILLISECONDS,
            );
        });

        return () => {
            window.cancelAnimationFrame(frame);
            window.clearTimeout(timer);
            target?.classList.remove(...FLASH_CLASSES);
        };
    }, [highlight]);
    const [dialog, setDialog] = useState<{
        kind: DeliveryDialogKind;
        delivery: Delivery;
    } | null>(null);

    const stripRef = useRef<DeliveryStripHandle>(null);
    const scrollerRef = useRef<HTMLDivElement>(null);
    // What the strip shows now, and the first day the user last asked for (so
    // quick clicks on an arrow add up).
    const [shown, setShown] = useState({ start: date, count: 0 });
    const asked = useRef(date);
    // Edits (reorder, reschedule) in flight: a visit started meanwhile would
    // cancel them, so keeping the URL in step waits until they are done.
    const editing = useRef(0);
    // A day too far for the loaded window: its new window is on its way, and a
    // pause of the strip on the way there says nothing about where it ends up.
    const jumping = useRef<string | null>(null);
    const current = useRef({ date, view });

    useEffect(() => {
        current.current = { date, view };

        if (jumping.current === date) {
            jumping.current = null;
        }
    });

    const visit = useCallback(
        (day: string, to: 'day' | 'week', replace: boolean): void => {
            router.get(
                index.url(),
                { date: day, view: to },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace,
                    only: ['days', 'date', 'view', 'today', 'overdue'],
                },
            );
        },
        [],
    );

    const go = (
        next: { date?: string; view?: 'day' | 'week' },
        { replace = false } = {},
    ): void => visit(next.date ?? date, next.view ?? view, replace);

    /** Puts the day the strip rests on into the URL, once no edit is in flight. */
    const syncUrl = useCallback((): void => {
        if (
            editing.current === 0 &&
            current.current.view === 'week' &&
            asked.current !== current.current.date
        ) {
            visit(asked.current, 'week', true);
        }
    }, [visit]);

    const trackEdit = useCallback(
        () => ({
            onStart: () => {
                editing.current += 1;
            },
            onFinish: () => {
                editing.current -= 1;
                syncUrl();
            },
        }),
        [syncUrl],
    );

    // In the strip, moving to a day slides to it; a day the loaded window
    // can't show first is loaded with a new window (and shown at once).
    const slideTo = (target: string): void => {
        asked.current = target;

        if (!stripRef.current?.scrollToDay(target)) {
            jumping.current = target;
            go({ date: target });
        }
    };

    const moveBy = (daysToMove: number): void => {
        if (view === 'week') {
            slideTo(addDays(asked.current, daysToMove));
        } else {
            go({ date: addDays(date, daysToMove) });
        }
    };

    // The strip came to rest: remember the range, and keep the URL (and the
    // window of loaded days) around the day it starts on.
    const settled = (start: string, count: number): void => {
        setShown({ start, count });

        if (jumping.current !== null) {
            return;
        }

        asked.current = start;
        syncUrl();
    };

    const reorderDay = useCallback(
        (date: string, ids: number[]): void => {
            router
                .optimistic<{ days: DeliveryDay[] }>((props) => ({
                    days: props.days.map((current) =>
                        current.date === date
                            ? {
                                  ...current,
                                  deliveries: ids.flatMap((id) =>
                                      current.deliveries.filter(
                                          (delivery) => delivery.id === id,
                                      ),
                                  ),
                              }
                            : current,
                    ),
                }))
                .put(
                    reorder.url(),
                    { date, ids },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        only: ['days'],
                        ...trackEdit(),
                    },
                );
        },
        [trackEdit],
    );

    // Same rules as the Reschedule dialog: the server refuses a day before the
    // order date, logs it, and answers with a toast that has Undo. A drop puts
    // the delivery where the caramel line was (`position`, 1-based) and the
    // server renumbers that day.
    const rescheduleTo = useCallback(
        (delivery: Delivery, date: string, slot: DropTarget): void => {
            router
                .optimistic<{ days: DeliveryDay[] }>((props) => ({
                    days: props.days.map((current) => {
                        if (current.date !== date) {
                            return {
                                ...current,
                                deliveries: current.deliveries.filter(
                                    (other) => other.id !== delivery.id,
                                ),
                            };
                        }

                        const ids = current.deliveries.map((other) => other.id);
                        const position = slotPosition(ids, delivery.id, slot);
                        const others = current.deliveries.filter(
                            (other) => other.id !== delivery.id,
                        );

                        return {
                            ...current,
                            deliveries: [
                                ...others.slice(0, position - 1),
                                { ...delivery, delivery_date: date },
                                ...others.slice(position - 1),
                            ],
                        };
                    }),
                }))
                .put(
                    reschedule.url(delivery.id),
                    {
                        delivery_date: date,
                        position: slotPosition(
                            days
                                .find((day) => day.date === date)
                                ?.deliveries.map((other) => other.id) ?? [],
                            delivery.id,
                            slot,
                        ),
                    },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        only: ['days', 'overdue'],
                        ...trackEdit(),
                        onError: (errors) =>
                            toast.error(
                                errors.delivery_date ??
                                    t('deliveries.errors.before_order_date'),
                            ),
                    },
                );
        },
        [days, t, trackEdit],
    );

    const { drag, start } = useDeliveryDrag({
        onReorder: useCallback(
            (date: string, id: number, target: DropTarget) => {
                const ids =
                    days
                        .find((day) => day.date === date)
                        ?.deliveries.map((delivery) => delivery.id) ?? [];
                const next = moved(ids, id, target);

                if (next.join() !== ids.join()) {
                    reorderDay(date, next);
                }
            },
            [days, reorderDay],
        ),
        onReschedule: rescheduleTo,
        onRefused: useCallback(
            () => toast.error(t('deliveries.errors.before_order_date')),
            [t],
        ),
        scrollerRef: view === 'week' ? scrollerRef : undefined,
    });

    return (
        <>
            <Head title={t('modules.deliveries.title')} />

            <PageContainer
                className={view === 'week' ? 'max-w-[96rem]' : 'max-w-7xl'}
            >
                <PageHeader
                    title={t('modules.deliveries.title')}
                    description={t('modules.deliveries.description')}
                    actions={
                        <PrintMenu
                            amounts={showsAmounts}
                            actions={[
                                {
                                    label: t('print.delivery_sheet'),
                                    url: (query) =>
                                        deliverySheet.url({
                                            query: { date, ...query },
                                        }),
                                },
                            ]}
                        />
                    }
                />

                <div className="flex flex-wrap items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        size="lg"
                        value={view}
                        onValueChange={(next) =>
                            (next === 'day' || next === 'week') &&
                            next !== view &&
                            go({ view: next })
                        }
                        aria-label={t('deliveries.view_label')}
                    >
                        <ToggleGroupItem value="day">
                            {t('deliveries.view_day')}
                        </ToggleGroupItem>
                        <ToggleGroupItem value="week">
                            {t('deliveries.view_week')}
                        </ToggleGroupItem>
                    </ToggleGroup>

                    <div className="flex items-center gap-1">
                        {view === 'week' && (
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={() => moveBy(-7)}
                                aria-label={t('deliveries.previous_week')}
                            >
                                <ChevronsLeft
                                    aria-hidden="true"
                                    className="rtl:-scale-x-100"
                                />
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => moveBy(-1)}
                            aria-label={t('deliveries.previous_day')}
                        >
                            <ChevronLeft
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </Button>
                        <Button
                            variant="outline"
                            onClick={() =>
                                view === 'week'
                                    ? slideTo(today)
                                    : go({ date: today })
                            }
                        >
                            {t('deliveries.today')}
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            onClick={() => moveBy(1)}
                            aria-label={t('deliveries.next_day')}
                        >
                            <ChevronRight
                                aria-hidden="true"
                                className="rtl:-scale-x-100"
                            />
                        </Button>
                        {view === 'week' && (
                            <Button
                                variant="outline"
                                size="icon"
                                onClick={() => moveBy(7)}
                                aria-label={t('deliveries.next_week')}
                            >
                                <ChevronsRight
                                    aria-hidden="true"
                                    className="rtl:-scale-x-100"
                                />
                            </Button>
                        )}
                    </div>

                    <div className="w-44">
                        <label htmlFor={dateId} className="sr-only">
                            {t('deliveries.go_to_date')}
                        </label>
                        <DateInput
                            id={dateId}
                            value={view === 'week' ? shown.start : date}
                            onChange={(next) => {
                                if (
                                    next === null ||
                                    !ISO.test(next) ||
                                    next ===
                                        (view === 'week' ? shown.start : date)
                                ) {
                                    return;
                                }

                                if (view === 'week') {
                                    slideTo(next);
                                } else {
                                    go({ date: next });
                                }
                            }}
                        />
                    </div>

                    {view === 'week' && shown.count > 0 && (
                        <p className="text-sm text-muted-foreground tabular">
                            {t('deliveries.week_of', {
                                from: formatDate(shown.start),
                                to: formatDate(
                                    addDays(shown.start, shown.count - 1),
                                ),
                            })}
                        </p>
                    )}
                </div>

                {overdue.count > 0 && overdue.oldest && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center gap-3 rounded-xl border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-warning"
                    >
                        <TriangleAlert
                            aria-hidden="true"
                            className="size-4 shrink-0"
                        />
                        <p className="min-w-0 flex-1">
                            <span className="font-semibold">
                                {t('deliveries.overdue', {
                                    count: overdue.count,
                                })}
                            </span>
                            <span className="block font-normal">
                                {t('deliveries.overdue_hint')}
                            </span>
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() =>
                                go({
                                    date: overdue.oldest ?? date,
                                    view: 'day',
                                })
                            }
                        >
                            {t('deliveries.go_to_oldest')}
                        </Button>
                    </div>
                )}

                {view === 'week' ? (
                    <DeliveryStrip
                        ref={stripRef}
                        scrollerRef={scrollerRef}
                        days={days}
                        start={date}
                        today={today}
                        drag={drag}
                        onDragStart={(event, delivery, from) =>
                            start(event, delivery, from)
                        }
                        onReorder={(current, ids) =>
                            reorderDay(current.date, ids)
                        }
                        onAction={(kind, delivery) =>
                            setDialog({ kind, delivery })
                        }
                        onSettled={settled}
                        onNearEdge={(from) => {
                            asked.current = from;
                            syncUrl();
                        }}
                    />
                ) : (
                    <div>
                        {days.map((day) => (
                            <DeliveryRouteList
                                key={day.date}
                                day={day}
                                today={today}
                                drag={drag}
                                onDragStart={(event, delivery) =>
                                    start(event, delivery, day.date)
                                }
                                onReorder={(current, ids) =>
                                    reorderDay(current.date, ids)
                                }
                                onAction={(kind, delivery) =>
                                    setDialog({ kind, delivery })
                                }
                            />
                        ))}
                    </div>
                )}
            </PageContainer>

            {/* In a portal on <body>: the page sits inside an animated wrapper whose
                transform would otherwise become this fixed chip's containing block. */}
            {drag &&
                createPortal(
                    <div
                        aria-hidden="true"
                        // Pointer coordinates are physical (from the left), in either direction.
                        style={
                            // Near the right edge the chip flips to the pointer's left.
                            drag.x + 12 + 240 >
                            document.documentElement.clientWidth
                                ? {
                                      right:
                                          document.documentElement.clientWidth -
                                          drag.x +
                                          12,
                                      top: drag.y + 12,
                                  }
                                : { left: drag.x + 12, top: drag.y + 12 }
                        }
                        className="pointer-events-none fixed z-50 max-w-60 truncate rounded-lg border bg-popover px-3 py-2 text-sm font-medium shadow-lg"
                    >
                        <span className="tabular">#{drag.delivery.number}</span>{' '}
                        <bdi>{drag.delivery.customer_name}</bdi>
                    </div>,
                    document.body,
                )}

            <DeliveryDialog
                kind={dialog?.kind ?? null}
                delivery={dialog?.delivery ?? null}
                onClose={() => setDialog(null)}
            />
        </>
    );
}
