import type { PointerEvent as ReactPointerEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { RefObject } from 'react';
import type { Delivery } from '@/types';

/** Where a dragged delivery would land. */
export type DropTarget = {
    /** yyyy-MM-dd */
    date: string;
    /** The card it lands next to, or null on a day with no other card. */
    id: number | null;
    edge: 'before' | 'after';
    /** False when the day is before the order date (not allowed). */
    allowed: boolean;
};

export type DeliveryDragState = {
    delivery: Delivery;
    /** The day the card comes from. */
    from: string;
    x: number;
    y: number;
    target: DropTarget | null;
};

type DropHandlers = {
    /** Dropped on its own day: the card moves next to `target`, or last. */
    onReorder: (date: string, id: number, target: DropTarget) => void;
    /** Dropped on another day: rescheduled to it, placed at `target`. */
    onReschedule: (
        delivery: Delivery,
        date: string,
        target: DropTarget,
    ) => void;
    /** Dropped on a day it can't go to. */
    onRefused: () => void;
    /**
     * The strip of days, if there is one: while the pointer is held near its
     * left or right edge it slides, so a card can be dropped on a day that is
     * not in view yet.
     */
    scrollerRef?: RefObject<HTMLElement | null>;
};

/** How far the pointer moves before a press becomes a drag. */
const THRESHOLD = 4;
/** Near the top or bottom of the window, the page scrolls. */
const SCROLL_EDGE = 56;
const SCROLL_STEP = 14;
/** Near either side of the strip, it slides: faster the closer to the edge. */
const SLIDE_EDGE = 80;
/** Pixels per second, so the speed doesn't depend on the screen's refresh rate. */
const SLIDE_MIN = 120;
const SLIDE_MAX = 780;

/**
 * Drag a delivery card by its handle, with pointer events (mouse and pen; touch
 * screens use the arrows). The days and cards say who they are through
 * `data-delivery-day` and `data-delivery-id`/`data-delivery-date`; the pointer
 * is hit-tested with elementFromPoint, so any column or card under it is a
 * target. Escape cancels.
 */
export function useDeliveryDrag({
    onReorder,
    onReschedule,
    onRefused,
    scrollerRef,
}: DropHandlers) {
    const [drag, setDrag] = useState<DeliveryDragState | null>(null);
    const dragRef = useRef<DeliveryDragState | null>(null);
    const handlers = useRef({
        onReorder,
        onReschedule,
        onRefused,
        scrollerRef,
    });
    const cleanup = useRef<(() => void) | null>(null);

    useEffect(() => {
        handlers.current = { onReorder, onReschedule, onRefused, scrollerRef };
    }, [onReorder, onReschedule, onRefused, scrollerRef]);

    useEffect(() => () => cleanup.current?.(), []);

    const update = (next: DeliveryDragState | null): void => {
        dragRef.current = next;
        setDrag(next);
    };

    const targetAt = (
        x: number,
        y: number,
        delivery: Delivery,
    ): DropTarget | null => {
        const element = document.elementFromPoint(x, y);
        const card = element?.closest<HTMLElement>('[data-delivery-id]');
        const column = element?.closest<HTMLElement>('[data-delivery-day]');
        const date = card?.dataset.deliveryDate ?? column?.dataset.deliveryDay;

        if (!date) {
            return null;
        }

        // ISO dates compare as strings.
        const allowed = date >= delivery.order_date;

        // The slot is read from where the pointer is among the day's other
        // cards, wherever it is over the column (a card, a gap, the heading):
        // before the first card whose middle is below it, else after the last.
        const others = Array.from(
            column?.querySelectorAll<HTMLElement>('[data-delivery-id]') ?? [],
        ).filter((other) => Number(other.dataset.deliveryId) !== delivery.id);

        for (const other of others) {
            const box = other.getBoundingClientRect();

            if (y < box.top + box.height / 2) {
                return {
                    date,
                    id: Number(other.dataset.deliveryId),
                    edge: 'before',
                    allowed,
                };
            }
        }

        const last = others.at(-1);

        return last
            ? {
                  date,
                  id: Number(last.dataset.deliveryId),
                  edge: 'after',
                  allowed,
              }
            : { date, id: null, edge: 'after', allowed };
    };

    const start = useCallback(
        (
            event: ReactPointerEvent<HTMLElement>,
            delivery: Delivery,
            from: string,
        ): void => {
            if (event.button !== 0 || event.pointerType === 'touch') {
                return;
            }

            event.preventDefault();
            cleanup.current?.();

            const origin = { x: event.clientX, y: event.clientY };
            const last = { ...origin };
            let started = false;
            let frame = 0;
            let lastFrameAt = performance.now();

            // Holds the pointer near an edge of the strip: it keeps sliding
            // even though the pointer no longer moves, and the card under the
            // pointer changes as days pass beneath it. The direction is
            // physical (the left edge scrolls left), in either language.
            const slide = (now: number): void => {
                frame = window.requestAnimationFrame(slide);

                const elapsed = Math.min(now - lastFrameAt, 64);
                lastFrameAt = now;

                const scroller = handlers.current.scrollerRef?.current;

                if (!started || !scroller) {
                    return;
                }

                const box = scroller.getBoundingClientRect();

                if (last.y < box.top || last.y > box.bottom) {
                    return;
                }

                const fromStart = last.x - box.left;
                const fromEnd = box.right - last.x;
                const speed = (distance: number): number =>
                    SLIDE_MIN +
                    (SLIDE_MAX - SLIDE_MIN) *
                        Math.min(
                            1,
                            (SLIDE_EDGE - Math.max(distance, 0)) / SLIDE_EDGE,
                        );
                const step =
                    fromStart < SLIDE_EDGE
                        ? -speed(fromStart)
                        : fromEnd < SLIDE_EDGE
                          ? speed(fromEnd)
                          : 0;

                if (step === 0) {
                    return;
                }

                const before = scroller.scrollLeft;
                scroller.scrollLeft += (step * elapsed) / 1000;

                if (scroller.scrollLeft !== before) {
                    update({
                        delivery,
                        from,
                        x: last.x,
                        y: last.y,
                        target: targetAt(last.x, last.y, delivery),
                    });
                }
            };

            const move = (pointer: PointerEvent): void => {
                if (
                    !started &&
                    Math.hypot(
                        pointer.clientX - origin.x,
                        pointer.clientY - origin.y,
                    ) < THRESHOLD
                ) {
                    return;
                }

                started = true;
                last.x = pointer.clientX;
                last.y = pointer.clientY;
                document.body.style.userSelect = 'none';

                if (pointer.clientY < SCROLL_EDGE) {
                    window.scrollBy(0, -SCROLL_STEP);
                } else if (pointer.clientY > window.innerHeight - SCROLL_EDGE) {
                    window.scrollBy(0, SCROLL_STEP);
                }

                update({
                    delivery,
                    from,
                    x: pointer.clientX,
                    y: pointer.clientY,
                    target: targetAt(
                        pointer.clientX,
                        pointer.clientY,
                        delivery,
                    ),
                });
            };

            const finish = (drop: boolean): void => {
                const state = dragRef.current;

                stop();

                if (!drop || !started || state?.target == null) {
                    return;
                }

                const { target } = state;

                if (!target.allowed) {
                    handlers.current.onRefused();
                } else if (target.date === from) {
                    handlers.current.onReorder(from, delivery.id, target);
                } else {
                    handlers.current.onReschedule(
                        delivery,
                        target.date,
                        target,
                    );
                }
            };

            const up = (): void => finish(true);
            const cancel = (): void => finish(false);
            const key = (keyboard: KeyboardEvent): void => {
                if (keyboard.key === 'Escape') {
                    finish(false);
                }
            };

            const stop = (): void => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', up);
                window.removeEventListener('pointercancel', cancel);
                window.removeEventListener('keydown', key);
                window.cancelAnimationFrame(frame);
                document.body.style.userSelect = '';
                cleanup.current = null;
                update(null);
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
            window.addEventListener('pointercancel', cancel);
            window.addEventListener('keydown', key);
            frame = window.requestAnimationFrame(slide);
            cleanup.current = stop;
        },
        [],
    );

    return { drag, start };
}
