/* Notifikasi push dan halaman cadangan saat luring. Data pelanggan tidak disimpan di perangkat. */
const V = 'crm-v1';
self.addEventListener('install', (e) => e.waitUntil(caches.open(V).then((c) => c.addAll(['/luring.html', '/icon-192.png'])).then(() => self.skipWaiting())));
self.addEventListener('activate', (e) => e.waitUntil(caches.keys().then((k) => Promise.all(k.filter((x) => x !== V).map((x) => caches.delete(x)))).then(() => self.clients.claim())));
self.addEventListener('fetch', (e) => { if (e.request.mode === 'navigate') e.respondWith(fetch(e.request).catch(() => caches.match('/luring.html'))); });
self.addEventListener('push', (e) => { let d = {}; try { d = e.data.json(); } catch { d = { title: 'Notifikasi baru' }; } e.waitUntil(self.registration.showNotification(d.title, { body: d.body || '', icon: '/icon-192.png', badge: '/icon-192.png', tag: d.url || undefined, data: { url: d.url || '/app' } })); });
self.addEventListener('notificationclick', (e) => { e.notification.close(); const u = e.notification.data.url; e.waitUntil(self.clients.matchAll({ type: 'window' }).then((w) => { const c = w.find((x) => 'focus' in x); return c ? c.focus().then(() => c.navigate(u)) : self.clients.openWindow(u); })); });
