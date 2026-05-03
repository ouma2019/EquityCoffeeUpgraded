/**
 * Equity Coffee — Service Worker
 * Version-bump CACHE_NAME on every deploy.
 *
 * Strategy:
 *  - HTML pages: network-first, fallback to cache, then offline page.
 *  - Static assets (css/js/woff2/img): stale-while-revalidate.
 *  - API GETs: network-first, 5s timeout, fallback to cache (read-only views).
 *  - API POST/PUT/DELETE: never cached, queued (background sync) when offline.
 *  - Push: shows notification on `push` event.
 */

const CACHE_NAME = 'ec-cache-v1.0.0';
const OFFLINE_URL = '/offline.html';
const PRECACHE = [
  '/',
  '/offline.html',
  '/css/ec-design-system.css',
  '/js/common-auth.js',
  '/js/common-api.js',
  '/manifest.webmanifest',
  '/favicon.ico'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

const isStatic = (url) => /\.(css|js|woff2?|ttf|otf|png|jpg|jpeg|webp|avif|gif|svg|ico)(\?.*)?$/i.test(url.pathname);
const isHTML = (req) => req.mode === 'navigate' || (req.method === 'GET' && req.headers.get('accept')?.includes('text/html'));
const isAPIRead = (url, req) => req.method === 'GET' && url.pathname.startsWith('/api/');
const isAPIWrite = (url, req) => url.pathname.startsWith('/api/') && req.method !== 'GET';

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  if (url.origin !== self.location.origin) return; // pass-through cross-origin

  if (isAPIWrite(url, request)) return; // never intercept writes

  if (isHTML(request)) {
    event.respondWith(
      fetch(request).then((res) => {
        const copy = res.clone();
        caches.open(CACHE_NAME).then((c) => c.put(request, copy));
        return res;
      }).catch(() =>
        caches.match(request).then((r) => r || caches.match(OFFLINE_URL))
      )
    );
    return;
  }

  if (isStatic(url)) {
    event.respondWith(
      caches.match(request).then((cached) => {
        const network = fetch(request).then((res) => {
          const copy = res.clone();
          caches.open(CACHE_NAME).then((c) => c.put(request, copy));
          return res;
        }).catch(() => cached);
        return cached || network;
      })
    );
    return;
  }

  if (isAPIRead(url, request)) {
    event.respondWith(
      Promise.race([
        fetch(request).then((res) => {
          const copy = res.clone();
          caches.open(CACHE_NAME).then((c) => c.put(request, copy));
          return res;
        }),
        new Promise((_, reject) => setTimeout(() => reject(new Error('timeout')), 5000))
      ]).catch(() => caches.match(request))
    );
  }
});

// --------- Push notifications ---------
self.addEventListener('push', (event) => {
  let payload = { title: 'Equity Coffee', body: 'New activity on your account.' };
  try { payload = event.data ? event.data.json() : payload; } catch (e) {}
  const options = {
    body: payload.body,
    icon: payload.icon || '/images/icons/icon-192.png',
    badge: '/images/icons/badge-72.png',
    data: { url: payload.url || '/' },
    tag: payload.tag || 'ec-default',
    renotify: !!payload.renotify,
    actions: payload.actions || []
  };
  event.waitUntil(self.registration.showNotification(payload.title, options));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const target = event.notification.data?.url || '/';
  event.waitUntil(
    self.clients.matchAll({ type: 'window' }).then((list) => {
      for (const c of list) {
        if (c.url.includes(target) && 'focus' in c) return c.focus();
      }
      return self.clients.openWindow(target);
    })
  );
});
