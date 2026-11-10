import type { PointerEvent as ReactPointerEvent } from 'react';
import { useCallback, useEffect, useRef, useState } from 'react';
import type { Delivery } from '@/types';

/** Where a dragged delivery would land. */
export type DropTarget = {
    /** yyyy-MM-dd */
    date: string;
    /** The card it lands next to, or null for the end of the day. */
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
    /** Dropped on another day: rescheduled to it, placed last. */
    onReschedule: (delivery: Delivery, date: string) => void;
    /** Dropped on a day it can't go to. */
    onRefused: () => void;
};

/** How far the pointer moves before a press becomes a drag. */
const THRESHOLD = 4;
/** Near the top or bottom of the window, the page scrolls. */
const SCROLL_EDGE = 56;
const SCROLL_STEP = 14;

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
}: DropHandlers) {
    const [drag, setDrag] = useState<DeliveryDragState | null>(null);
    const dragRef = useRef<DeliveryDragState | null>(null);
    const handlers = useRef({ onReorder, onReschedule, onRefused });
    const cleanup = useRef<(() => void) | null>(null);

    useEffect(() => {
        handlers.current = { onReorder, onReschedule, onRefused };
    }, [onReorder, onReschedule, onRefused]);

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
        const cardId = Number(card?.dataset.deliveryId);

        if (card && cardId !== delivery.id) {
            const box = card.getBoundingClientRect();

            return {
                date,
                id: cardId,
                edge: y < box.top + box.height / 2 ? 'before' : 'after',
                allowed,
            };
        }

        return { date, id: null, edge: 'after', allowed };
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
            let started = false;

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
                    handlers.current.onReschedule(delivery, target.date);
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
                document.body.style.userSelect = '';
                cleanup.current = null;
                update(null);
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', up);
            window.addEventListener('pointercancel', cancel);
            window.addEventListener('keydown', key);
            cleanup.current = stop;
        },
        [],
    );

    return { drag, start };
}
