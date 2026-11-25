import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { getJson, isAbortError, postJson } from '@/lib/http';
import type { AppNotification } from '@/lib/notifications';
import {
    latest,
    read as readRoute,
    readAll as readAllRoute,
} from '@/routes/notifications';

/** How often the bell checks for news while the page is visible. */
const POLL_MS = 60_000;

type Latest = { unread: number; items: AppNotification[] };

export type UseNotifications = {
    unread: number;
    items: AppNotification[] | null;
    loading: boolean;
    refresh: () => void;
    markRead: (id: string) => Promise<void>;
    markAllRead: () => Promise<void>;
    /** False while impersonating: unread stays unread for its owner. */
    canMarkRead: boolean;
};

/**
 * The bell's state. The count starts from the page's shared prop and is kept
 * fresh with plain JSON requests (never Inertia visits, which would cancel a
 * visit in progress): when the popover opens, when a push arrives (the service
 * worker posts a message), when the tab comes back, and every minute.
 */
export function useNotifications(open: boolean): UseNotifications {
    const { notifications, impersonation } = usePage().props;
    const shared = notifications.unread;
    const canMarkRead = !impersonation;
    const [unread, setUnread] = useState(shared);
    const [items, setItems] = useState<AppNotification[] | null>(null);
    const [loading, setLoading] = useState(false);
    const controller = useRef<AbortController | null>(null);

    // Each visit brings a fresh count.
    useEffect(() => setUnread(shared), [shared]);

    const refresh = useCallback(() => {
        controller.current?.abort();
        const current = new AbortController();
        controller.current = current;
        setLoading(true);

        getJson<Latest>(latest.url(), current.signal)
            .then((data) => {
                setUnread(data.unread);
                setItems(data.items);
            })
            .catch((error: unknown) => {
                if (!isAbortError(error)) {
                    // A failed refresh keeps what is shown; the next one retries.
                }
            })
            .finally(() => {
                if (controller.current === current) {
                    setLoading(false);
                }
            });
    }, []);

    useEffect(() => {
        if (open) {
            refresh();
        }
    }, [open, refresh]);

    useEffect(() => {
        const onMessage = (event: MessageEvent) => {
            if (
                (event.data as { type?: string } | null)?.type ===
                'notification'
            ) {
                refresh();
            }
        };
        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                refresh();
            }
        };
        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                refresh();
            }
        }, POLL_MS);

        navigator.serviceWorker?.addEventListener('message', onMessage);
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            window.clearInterval(timer);
            navigator.serviceWorker?.removeEventListener('message', onMessage);
            document.removeEventListener('visibilitychange', onVisible);
            controller.current?.abort();
        };
    }, [refresh]);

    const markRead = useCallback(
        async (id: string) => {
            if (!canMarkRead) {
                return;
            }

            const now = new Date().toISOString();
            setItems(
                (list) =>
                    list?.map((item) =>
                        item.id === id && item.read_at === null
                            ? { ...item, read_at: now }
                            : item,
                    ) ?? null,
            );

            const data = await postJson<{ unread: number }>(
                readRoute.url(id),
                {},
            ).catch(() => null);

            if (data) {
                setUnread(data.unread);
            }
        },
        [canMarkRead],
    );

    const markAllRead = useCallback(async () => {
        const now = new Date().toISOString();
        setItems(
            (list) =>
                list?.map((item) => ({
                    ...item,
                    read_at: item.read_at ?? now,
                })) ?? null,
        );
        setUnread(0);

        const data = await postJson<{ unread: number }>(
            readAllRoute.url(),
            {},
        ).catch(() => null);

        if (data) {
            setUnread(data.unread);
        }
    }, []);

    return {
        unread,
        items,
        loading,
        refresh,
        markRead,
        markAllRead,
        canMarkRead,
    };
}
