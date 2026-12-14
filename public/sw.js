const SHELL_CACHE = 'absensi-shell-v4';
const MODEL_CACHE = 'absensi-face-models-v1';

const BASE = new URL('./', self.location.href).pathname.replace(/\/$/, '');
const u = (p) => `${BASE}${p}`;

const SHELL_ASSETS = [
  u('/assets/vendor/leaflet/leaflet.css'),
  u('/assets/vendor/leaflet/leaflet.js'),
  u('/assets/vendor/face-api/face-api.js'),
  u('/manifest.webmanifest'),
  u('/assets/icons/icon.svg'),
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(SHELL_CACHE).then((cache) => cache.addAll(SHELL_ASSETS)).then(() => self.skipWaiting()),
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((k) => k !== SHELL_CACHE && k !== MODEL_CACHE)
          .map((k) => caches.delete(k)),
      ),
    ).then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  // Cache-first khusus untuk model wajah (6,7 MB) & vendor statis
  if (url.pathname.startsWith(u('/assets/vendor/face-api/models/'))) {
    event.respondWith(
      caches.open(MODEL_CACHE).then((cache) =>
        cache.match(request).then((cached) =>
          cached || fetch(request).then((res) => {
            if (res.ok) cache.put(request, res.clone());
            return res;
          }),
        ),
      ),
    );
    return;
  }

  if (url.pathname.startsWith(u('/assets/vendor/'))) {
    event.respondWith(
      caches.match(request).then((cached) =>
        cached || fetch(request).then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(SHELL_CACHE).then((c) => c.put(request, copy));
          }
          return res;
        }),
      ),
    );
    return;
  }

  // Network-first untuk CSS/JS aplikasi & halaman absensi agar pembaruan UI selalu langsung tampil
  if (url.pathname.startsWith(u('/assets/')) || (request.mode === 'navigate' && url.pathname === u('/attendance'))) {
    event.respondWith(
      fetch(request)
        .then((res) => {
          if (res.ok) {
            const copy = res.clone();
            caches.open(SHELL_CACHE).then((c) => c.put(request, copy));
          }
          return res;
        })
        .catch(() => caches.match(request)),
    );
  }
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const targetUrl = (event.notification.data && event.notification.data.url) || u('/notifications');
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clients) => {
      for (const client of clients) {
        if ('focus' in client) {
          client.focus();
          if ('navigate' in client) {
            client.navigate(targetUrl).catch(() => {});
          }
          return;
        }
      }
      if (self.clients.openWindow) {
        return self.clients.openWindow(targetUrl);
      }
      return undefined;
    }),
  );
});
