import {
    useCallback,
    useEffect,
    useImperativeHandle,
    useLayoutEffect,
    useRef,
} from 'react';
import type { PointerEvent as ReactPointerEvent, Ref, RefObject } from 'react';
import { useTranslation } from '@/hooks/use-translation';
import { cn } from '@/lib/utils';
import type { Delivery, DeliveryDay } from '@/types';
import { DeliveryDayColumn } from './delivery-day';
import type { DeliveryDialogKind } from './delivery-dialogs';
import type { DeliveryDragState } from './use-delivery-drag';

/** What the page can ask the strip to do. */
export type DeliveryStripHandle = {
    /**
     * Slides so `date` is the first day shown. Returns false when the loaded
     * days can't show it as the first one (the page then loads a new window).
     */
    scrollToDay: (date: string, animate?: boolean) => boolean;
};

type DeliveryStripProps = {
    ref?: Ref<DeliveryStripHandle>;
    /** The scroll box: shared with the drag hook, which slides it near its edges. */
    scrollerRef: RefObject<HTMLDivElement | null>;
    /** A window of consecutive days around the start (more than are shown at once). */
    days: DeliveryDay[];
    /** The day the strip starts on, as the URL says (yyyy-MM-dd). */
    start: string;
    today: string;
    drag: DeliveryDragState | null;
    onDragStart: (
        event: ReactPointerEvent<HTMLElement>,
        delivery: Delivery,
        day: string,
    ) => void;
    onReorder: (day: DeliveryDay, ids: number[]) => void;
    onAction: (kind: DeliveryDialogKind, delivery: Delivery) => void;
    /** Sliding came to rest: the first day shown, and how many days are shown. */
    onSettled: (start: string, count: number) => void;
    /** While dragging, the strip nears the end of the loaded days: load more around `start`. */
    onNearEdge: (start: string) => void;
};

/** The gap between columns (Tailwind `gap-4`), in pixels. */
const GAP = 16;
/** Days from the end of the loaded window at which more are loaded. */
const EDGE_DAYS = 4;
/** How long a slide asked for by the page may take before a pause counts as its end. */
const GOAL_TIME = 1500;
/** How long scrolling must rest before it counts as settled. */
const SETTLE_DELAY = 140;

/**
 * How many days are shown, by the strip's own width (a container query, so the
 * server-rendered page already has the right columns): at least 10.5rem each,
 * 1 to 7 of them. `gap-4` is 1rem between columns.
 */
const COLUMN_WIDTH =
    'basis-full @min-[22rem]:basis-[calc((100%-1rem)/2)] @min-[33.5rem]:basis-[calc((100%-2rem)/3)] @min-[45rem]:basis-[calc((100%-3rem)/4)] @min-[56.5rem]:basis-[calc((100%-4rem)/5)] @min-[68rem]:basis-[calc((100%-5rem)/6)] @min-[79.5rem]:basis-[calc((100%-6rem)/7)]';

/** The day columns inside the scroll box, in reading order. */
function columnsOf(scroller: HTMLElement): HTMLElement[] {
    return Array.from(
        scroller.querySelectorAll<HTMLElement>(':scope > [data-delivery-day]'),
    );
}

/**
 * How far a column's inline-start edge is from the box's: negative when it is
 * scrolled past. The start edge is the left in English and the right in Arabic.
 */
function offsetOf(scroller: HTMLElement, column: HTMLElement): number {
    const box = scroller.getBoundingClientRect();
    const edge = column.getBoundingClientRect();

    return getComputedStyle(scroller).direction === 'rtl'
        ? edge.right - box.right
        : edge.left - box.left;
}

/**
 * A strip of days that slides: a scroll box holding a window of consecutive
 * days, shown a few at a time. Arrows, Today and the date picker slide it
 * (`scrollToDay`); swiping, a trackpad and holding a dragged card near its edge
 * slide it too. When it comes to rest the page is told which day it starts on
 * (it keeps that in the URL and loads the days around it).
 *
 * Direction needs no mirroring: the columns follow the page's reading order,
 * and "start" is measured from the inline-start edge, so it works in Arabic.
 * Sliding is animated only when the user hasn't asked for reduced motion.
 */
export function DeliveryStrip({
    ref,
    scrollerRef,
    days,
    start,
    today,
    drag,
    onDragStart,
    onReorder,
    onAction,
    onSettled,
    onNearEdge,
}: DeliveryStripProps) {
    const { t } = useTranslation();
    const dragging = drag !== null;
    const firstDate = days[0]?.date ?? start;

    /** The day that belongs at the start edge: what the user asked for last. */
    const wanted = useRef(start);
    /** Until when a slide the page asked for may still be on its way. */
    const goalUntil = useRef(0);
    const settleTimer = useRef<number | null>(null);
    const askedForMore = useRef<string | null>(null);
    const callbacks = useRef({ onSettled, onNearEdge });
    const isDragging = useRef(dragging);

    useEffect(() => {
        callbacks.current = { onSettled, onNearEdge };
        isDragging.current = dragging;
    });

    const alignTo = useCallback(
        (date: string, animate: boolean): boolean => {
            const scroller = scrollerRef.current;
            const column = scroller
                ? columnsOf(scroller).find(
                      (item) => item.dataset.deliveryDay === date,
                  )
                : undefined;

            if (!scroller || !column) {
                return false;
            }

            scroller.scrollTo({
                left: scroller.scrollLeft + offsetOf(scroller, column),
                // "auto" follows the CSS `scroll-behavior`: smooth unless
                // the user prefers reduced motion.
                behavior: animate ? 'auto' : 'instant',
            });

            return true;
        },
        [scrollerRef],
    );

    /** The column nearest the start edge, and how many columns fit. */
    const measure = useCallback((): {
        date: string;
        offset: number;
        index: number;
        count: number;
        total: number;
    } | null => {
        const scroller = scrollerRef.current;
        const columns = scroller ? columnsOf(scroller) : [];

        if (!scroller || columns.length === 0) {
            return null;
        }

        let index = 0;

        columns.forEach((column, position) => {
            if (
                Math.abs(offsetOf(scroller, column)) <
                Math.abs(offsetOf(scroller, columns[index]))
            ) {
                index = position;
            }
        });

        const width = columns[0].offsetWidth;

        return {
            date: columns[index].dataset.deliveryDay ?? start,
            offset: offsetOf(scroller, columns[index]),
            index,
            count: Math.max(
                1,
                Math.round((scroller.clientWidth + GAP) / (width + GAP)),
            ),
            total: columns.length,
        };
    }, [scrollerRef, start]);

    useImperativeHandle(
        ref,
        () => ({
            scrollToDay: (date, animate = true) => {
                const view = measure();
                const scroller = scrollerRef.current;
                const target = scroller
                    ? columnsOf(scroller).findIndex(
                          (item) => item.dataset.deliveryDay === date,
                      )
                    : -1;

                // The last days can't be the first shown (nothing left to
                // scroll to), and a missing day isn't loaded: the page loads
                // a window around it instead.
                if (!view || target < 0 || target > view.total - view.count) {
                    return false;
                }

                wanted.current = date;
                goalUntil.current = Date.now() + GOAL_TIME;

                return alignTo(date, animate);
            },
        }),
        [alignTo, measure, scrollerRef],
    );

    // New days arrive (a window around another start, or the same window
    // again): keep the wanted day at the start edge before the browser paints.
    // Nothing flickers, because the columns before it are measured, not guessed.
    useLayoutEffect(() => {
        askedForMore.current = null;
        alignTo(wanted.current, false);
    }, [firstDate, days.length, alignTo]);

    // The URL changed by itself (Back and Forward): follow it.
    const lastStart = useRef(start);

    useLayoutEffect(() => {
        if (start !== lastStart.current && start !== wanted.current) {
            wanted.current = start;
            alignTo(start, false);
        }

        lastStart.current = start;
    }, [start, alignTo]);

    // A change of width (the sidebar, rotating a tablet) moves the columns:
    // keep the same first day.
    useEffect(() => {
        const scroller = scrollerRef.current;

        if (!scroller || typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() => {
            if (!isDragging.current) {
                alignTo(wanted.current, false);
            }
        });

        observer.observe(scroller);

        return () => observer.disconnect();
    }, [scrollerRef, alignTo]);

    const settle = useCallback((): void => {
        const view = measure();

        if (!view || isDragging.current) {
            return;
        }

        // A slide the page asked for is still on its way (quick clicks on an
        // arrow): a pause on the way isn't where it ends up.
        if (view.date !== wanted.current && Date.now() < goalUntil.current) {
            return;
        }

        // Resting between two days (a swipe, a trackpad): land on the nearest.
        if (Math.abs(view.offset) > 2) {
            wanted.current = view.date;
            alignTo(view.date, true);

            return;
        }

        wanted.current = view.date;
        callbacks.current.onSettled(view.date, view.count);
    }, [alignTo, measure]);

    const handleScroll = (): void => {
        if (settleTimer.current !== null) {
            window.clearTimeout(settleTimer.current);
        }

        settleTimer.current = window.setTimeout(settle, SETTLE_DELAY);

        // Sliding for a while while dragging a card: ask for more days
        // before the end of the loaded ones is reached.
        if (isDragging.current && askedForMore.current !== firstDate) {
            const view = measure();

            if (
                view &&
                (view.index < EDGE_DAYS ||
                    view.index > view.total - view.count - EDGE_DAYS)
            ) {
                askedForMore.current = firstDate;
                wanted.current = view.date;
                callbacks.current.onNearEdge(view.date);
            }
        }
    };

    useEffect(
        () => () => {
            if (settleTimer.current !== null) {
                window.clearTimeout(settleTimer.current);
            }
        },
        [],
    );

    // After a drop, snap to a day again and report where the strip rests.
    useEffect(() => {
        if (!dragging) {
            settleTimer.current = window.setTimeout(settle, SETTLE_DELAY);
        }

        return () => {
            if (settleTimer.current !== null) {
                window.clearTimeout(settleTimer.current);
            }
        };
    }, [dragging, settle]);

    return (
        <div className="@container">
            <div
                ref={scrollerRef}
                role="region"
                tabIndex={0}
                aria-label={t('deliveries.strip_label')}
                onScroll={handleScroll}
                className={cn(
                    'flex [scrollbar-width:none] gap-4 overflow-x-auto overscroll-x-contain rounded-xl pb-2 outline-none [-ms-overflow-style:none] focus-visible:ring-[3px] focus-visible:ring-ring/45 [&::-webkit-scrollbar]:hidden',
                    // Holding a card near the edge slides the strip by hand: no
                    // snapping or easing then, or each step would fight them.
                    dragging
                        ? 'snap-none scroll-auto'
                        : 'snap-x snap-mandatory motion-safe:scroll-smooth',
                )}
            >
                {days.map((day) => (
                    <DeliveryDayColumn
                        key={day.date}
                        day={day}
                        today={today}
                        compact
                        className={cn(
                            'shrink-0 grow-0 snap-start',
                            COLUMN_WIDTH,
                        )}
                        drag={drag}
                        onDragStart={(event, delivery) =>
                            onDragStart(event, delivery, day.date)
                        }
                        onReorder={onReorder}
                        onAction={onAction}
                    />
                ))}
            </div>
        </div>
    );
}
