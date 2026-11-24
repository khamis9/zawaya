/*
 * Zawaya's service worker: Web Push only. It caches nothing (every page is
 * live data), so a deploy never leaves anyone on stale screens.
 *
 * A push carries the WebPushMessage built by App\Notifications\AppNotification:
 * { title, body, icon, badge, lang, dir, tag?, renotify?, data: { url } },
 * already in the recipient's language.
 */

self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = { body: event.data ? event.data.text() : '' };
    }

    const { title = 'Zawaya', ...options } = payload;

    event.waitUntil(
        Promise.all([
            self.registration.showNotification(title, options),
            // Open tabs refresh their bell right away.
            self.clients
                .matchAll({ type: 'window', includeUncontrolled: true })
                .then((clients) =>
                    clients.forEach((client) =>
                        client.postMessage({ type: 'notification' }),
                    ),
                ),
        ]),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const url = new URL(
        (event.notification.data && event.notification.data.url) ||
            '/notifications',
        self.location.origin,
    ).href;

    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((clients) => {
                const open = clients.find(
                    (client) =>
                        new URL(client.url).origin === self.location.origin,
                );

                if (open) {
                    return open.focus().then((client) => client.navigate(url));
                }

                return self.clients.openWindow(url);
            }),
    );
});
