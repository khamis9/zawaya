import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { deleteJson, postJson } from '@/lib/http';
import {
    subscribe as subscribeRoute,
    unsubscribe as unsubscribeRoute,
} from '@/routes/notification-settings';

export type PushState =
    /** Before hydration (the server can't know the device). */
    | 'checking'
    /** This browser has no Web Push (or the page isn't on HTTPS). */
    | 'unsupported'
    /** iPhone/iPad in Safari: push needs the app added to the Home Screen first. */
    | 'needs-home-screen'
    /** The person blocked notifications for this site in the browser. */
    | 'denied'
    | 'off'
    | 'on';

function urlBase64ToUint8Array(value: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (value.length % 4)) % 4);
    const base64 = (value + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);
    const output = new Uint8Array(new ArrayBuffer(raw.length));

    for (let index = 0; index < raw.length; index++) {
        output[index] = raw.charCodeAt(index);
    }

    return output;
}

export function isIosDevice(): boolean {
    const agent = navigator.userAgent;

    return (
        /iPad|iPhone|iPod/.test(agent) ||
        (agent.includes('Macintosh') && navigator.maxTouchPoints > 1)
    );
}

export function isStandalone(): boolean {
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true
    );
}

async function registration(): Promise<ServiceWorkerRegistration> {
    return (
        (await navigator.serviceWorker.getRegistration('/')) ??
        navigator.serviceWorker.register('/sw.js', { scope: '/' })
    );
}

async function currentSubscription(): Promise<PushSubscription | null> {
    const existing = await navigator.serviceWorker.getRegistration('/');

    return existing ? existing.pushManager.getSubscription() : null;
}

/**
 * Turn push notifications on or off for this device. The browser asks for
 * permission, subscribes with the server's VAPID public key, and the server
 * stores the subscription (one per device; a user can have several).
 */
export function usePushSubscription() {
    const vapidKey = usePage().props.push.vapid_public_key;
    const [state, setState] = useState<PushState>('checking');
    const [busy, setBusy] = useState(false);

    const detect = useCallback(async () => {
        const supported =
            window.isSecureContext &&
            'serviceWorker' in navigator &&
            'PushManager' in window &&
            'Notification' in window &&
            vapidKey !== null;

        if (!supported) {
            setState(
                isIosDevice() && !isStandalone()
                    ? 'needs-home-screen'
                    : 'unsupported',
            );

            return;
        }

        if (Notification.permission === 'denied') {
            setState('denied');

            return;
        }

        setState((await currentSubscription()) ? 'on' : 'off');
    }, [vapidKey]);

    useEffect(() => {
        void detect();
    }, [detect]);

    const enable = useCallback(async (): Promise<boolean> => {
        if (vapidKey === null) {
            return false;
        }

        setBusy(true);

        try {
            const permission = await Notification.requestPermission();

            if (permission !== 'granted') {
                setState(permission === 'denied' ? 'denied' : 'off');

                return false;
            }

            const worker = await registration();
            await navigator.serviceWorker.ready;
            const subscription =
                (await worker.pushManager.getSubscription()) ??
                (await worker.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidKey),
                }));
            const json = subscription.toJSON();
            const encodings = (
                PushManager as unknown as {
                    supportedContentEncodings?: string[];
                }
            ).supportedContentEncodings;

            await postJson(subscribeRoute.url(), {
                endpoint: json.endpoint,
                keys: json.keys,
                content_encoding: encodings?.includes('aes128gcm')
                    ? 'aes128gcm'
                    : (encodings?.[0] ?? 'aes128gcm'),
            });
            setState('on');

            return true;
        } catch {
            await detect();

            return false;
        } finally {
            setBusy(false);
        }
    }, [vapidKey, detect]);

    const disable = useCallback(async (): Promise<void> => {
        setBusy(true);

        try {
            await unsubscribeThisDevice();
            setState('off');
        } finally {
            setBusy(false);
        }
    }, []);

    return { state, busy, enable, disable };
}

/**
 * Stop this device's push, on the server and in the browser. Also used when
 * signing out, so a shared showroom tablet stops getting the previous
 * person's notifications. Never throws.
 */
export async function unsubscribeThisDevice(): Promise<void> {
    try {
        if (
            typeof navigator === 'undefined' ||
            !('serviceWorker' in navigator)
        ) {
            return;
        }

        const subscription = await currentSubscription();

        if (subscription === null) {
            return;
        }

        await deleteJson(unsubscribeRoute.url(), {
            endpoint: subscription.endpoint,
        }).catch(() => null);
        await subscription.unsubscribe();
    } catch {
        // Best effort: the server also drops subscriptions push services reject.
    }
}
