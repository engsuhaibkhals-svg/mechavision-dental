/* Mechavision Dental — minimal PWA service worker: cache static assets only.
   Pages and API calls always go to the network (clinic data is never cached). */
const CACHE = 'mv-dental-v3';
const STATIC = [
  'assets/css/style.css',
  'assets/js/app.js',
  'manifest.json',
  'assets/icons/icon-192.png',
  'assets/icons/icon-512.png'
];
self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  const isStatic = STATIC.some((p) => url.pathname.endsWith(p));
  if (e.request.method !== 'GET' || !isStatic) return; // network for everything else
  e.respondWith(
    caches.match(e.request).then((hit) => hit || fetch(e.request).then((res) => {
      const copy = res.clone();
      caches.open(CACHE).then((c) => c.put(e.request, copy));
      return res;
    }))
  );
});
