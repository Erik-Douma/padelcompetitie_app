/*
 * Service worker – Padelteam De Vliegende Bal.
 * Cachet uitsluitend statische appbestanden en een algemene offlinepagina.
 * Pagina's met teamgegevens gaan altijd via het netwerk en worden nooit bewaard.
 * Verhoog VERSION bij een wijziging in deze lijst.
 */
const VERSION = 'v1';
const CACHE = 'padel-static-' + VERSION;
const PRECACHE = [
  '/offline.html',
  '/css/app.css',
  '/js/app.js',
  '/theme.css',
  '/icons/icon-192.png',
  '/icons/badge-96.png',
  '/icons/favicon-32.png',
];
const STATIC_PREFIXES = ['/css/', '/js/', '/icons/', '/img/'];

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(CACHE).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k.startsWith('padel-') && k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Navigatie: altijd netwerk; alleen bij geen verbinding de algemene offlinepagina.
  if (req.mode === 'navigate') {
    event.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
    return;
  }

  // Statische bestanden: uit de cache, op de achtergrond verversen.
  if (url.pathname === '/theme.css' || STATIC_PREFIXES.some((p) => url.pathname.startsWith(p))) {
    event.respondWith(
      caches.open(CACHE).then((cache) =>
        cache.match(req).then((hit) => {
          const fresh = fetch(req).then((res) => {
            if (res.ok && res.type === 'basic') cache.put(req, res.clone());
            return res;
          }).catch(() => hit);
          return hit || fresh;
        })
      )
    );
  }
  // Al het andere (o.a. profielfoto's en API-verzoeken): gewoon netwerk, niet cachen.
});

// ---------- Push ----------
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = { body: event.data && event.data.text() }; }

  const title = data.title || 'Padelteam De Vliegende Bal';
  event.waitUntil(self.registration.showNotification(title, {
    body: data.body || '',
    icon: '/icons/icon-192.png',
    badge: '/icons/badge-96.png',
    tag: data.tag || undefined,
    renotify: Boolean(data.tag),
    data: { url: data.url || '/' },
    lang: 'nl',
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  // Alleen paden binnen de eigen app openen; inloggen blijft nodig voor de inhoud.
  const target = new URL(event.notification.data && event.notification.data.url || '/', self.location.origin);
  const href = target.origin === self.location.origin ? target.href : self.location.origin + '/';

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
      for (const w of wins) {
        if (new URL(w.url).origin === self.location.origin && 'focus' in w) {
          return w.navigate(href).then((nw) => (nw || w).focus()).catch(() => w.focus());
        }
      }
      return self.clients.openWindow(href);
    })
  );
});
