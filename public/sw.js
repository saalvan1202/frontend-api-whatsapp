/*
 * Service worker de Hilead: hace que se pueda instalar como app (celular y computadora) y recibe las
 * notificaciones push aunque Hilead esté cerrado. No guarda páginas en caché: el panel siempre se carga del servidor.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

// Necesario para que el navegador la considere instalable; deja pasar todo a la red.
self.addEventListener('fetch', () => {});

self.addEventListener('push', (event) => {
    let datos = {};
    try {
        datos = event.data ? event.data.json() : {};
    } catch (e) {
        datos = { title: 'Hilead', body: event.data ? event.data.text() : '' };
    }

    // El sonido lo pone el sistema (la web no puede elegirlo); aquí se pide que no sea silenciosa,
    // que vibre en Android y que los avisos urgentes queden en pantalla hasta tocarlos (computadora).
    const urgente = ['caso_nuevo', 'para_ti', 'derivar', 'asignacion', 'chat', 'pendiente'].includes(datos.tipo);
    const opciones = {
        body: datos.body || '',
        icon: '/images/app/icon-192.png',
        badge: '/images/app/badge-96.png',
        data: { url: datos.url || '/' },
        // El mismo caso reemplaza su notificación anterior (y vuelve a sonar).
        tag: datos.tag || undefined,
        renotify: !!datos.tag,
        silent: false,
        vibrate: [200, 100, 200, 100, 300],
        requireInteraction: urgente,
    };

    event.waitUntil(
        self.registration.showNotification(datos.title || 'Hilead', opciones).then(() =>
            // Avisa a las pestañas abiertas para que la campanita se actualice al momento.
            self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((ventanas) =>
                ventanas.forEach((v) => v.postMessage({ tipo: 'notificacion' })),
            ),
        ),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL(event.notification.data?.url || '/', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((ventanas) => {
            // Si Hilead ya está abierto, se usa esa ventana.
            for (const v of ventanas) {
                if (new URL(v.url).origin === self.location.origin && 'focus' in v) {
                    return v.focus().then((w) => (w && 'navigate' in w ? w.navigate(url) : null));
                }
            }
            return self.clients.openWindow(url);
        }),
    );
});
