/*
 * Push handling for the service worker. vite-plugin-pwa generates sw.js;
 * this file is pulled into it with importScripts (see vite.config.js), so
 * the generated precaching stays untouched.
 */

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(
        self.registration.showNotification(data.title || 'Fight Dojo', {
            body: data.body || '',
            icon: '/icons/icon-192.png',
            data: { url: data.url || '/' },
        }),
    );
});

// Tapping the notification opens the app on the right page, reusing an
// already-open window when there is one.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/', self.location.origin).href;

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

        for (const client of windows) {
            if (client.url.startsWith(self.location.origin) && 'focus' in client) {
                await client.focus();
                if ('navigate' in client) {
                    try { await client.navigate(url); } catch (e) { /* cross-origin or gone */ }
                }
                return;
            }
        }

        await self.clients.openWindow(url);
    })());
});
