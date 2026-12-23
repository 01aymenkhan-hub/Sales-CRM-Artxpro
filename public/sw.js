/**
 * Sales CRM Service Worker — Real Web Push (VAPID) + Click-to-Record Navigation
 */
self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('push', (event) => {
    let payload = {};
    try {
        payload = event.data ? event.data.json() : {};
    } catch (e) {
        payload = {
            title: 'Sales CRM Notification',
            body: event.data ? event.data.text() : 'You have a new update in Sales CRM.',
        };
    }

    const title = payload.title || 'Sales CRM Notification';
    const body = payload.body || 'Open Sales CRM to view details.';
    const targetUrl = payload.url || '/notifications';
    const tag = payload.tag || ('crm-notif-' + (payload.notification_id || Date.now()));
    const isUrgent = payload.severity === 'urgent';

    const options = {
        body: payload.actor_name ? `${payload.actor_name}: ${body}` : body,
        icon: '/favicon.ico',
        badge: '/favicon.ico',
        tag: tag,
        renotify: isUrgent,
        requireInteraction: isUrgent,
        timestamp: payload.timestamp || Date.now(),
        data: {
            url: targetUrl,
            notification_id: payload.notification_id || null,
            severity: payload.severity || 'info',
        },
    };

    event.waitUntil(
        Promise.all([
            self.registration.showNotification(title, options),
            // Immediately notify any open CRM tabs so bell badge & toast history stay in sync
            self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
                clients.forEach((client) => {
                    client.postMessage({
                        type: 'CRM_PUSH_RECEIVED',
                        notification_id: payload.notification_id || null,
                        unread_count: payload.unread_count ?? null,
                    });
                });
            }),
        ])
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const targetUrl = (event.notification.data && event.notification.data.url) || '/notifications';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
            const absoluteTarget = new URL(targetUrl, self.location.origin).href;

            // Focus an existing CRM tab and navigate directly to the relevant record
            for (const client of windowClients) {
                if (client.url.startsWith(self.location.origin) && 'focus' in client) {
                    if ('navigate' in client) {
                        client.navigate(absoluteTarget);
                    }
                    return client.focus();
                }
            }

            // Otherwise open a new browser window directly to the CRM record
            if (self.clients.openWindow) {
                return self.clients.openWindow(absoluteTarget);
            }
        })
    );
});
