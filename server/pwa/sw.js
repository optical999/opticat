/* OptiCAT service worker: opens fast from cache, always checks the server for a newer app. */
const C = 'opticat-v2';
const LIBS = /^(https:\/\/www\.gstatic\.com\/firebasejs\/|https:\/\/cdnjs\.cloudflare\.com\/|https:\/\/cdn\.jsdelivr\.net\/)/;
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => e.waitUntil(
  caches.keys().then(ks => Promise.all(ks.filter(k => k !== C).map(k => caches.delete(k)))).then(() => self.clients.claim())
));
self.addEventListener('fetch', e => {
  const r = e.request;
  if (r.method !== 'GET') return;
  const u = new URL(r.url);
  // Libraries with a version in the address never change: take them from the cache.
  if (LIBS.test(r.url)) {
    e.respondWith(caches.open(C).then(c => c.match(r).then(hit => hit || fetch(r).then(res => { if (res.ok) c.put(r, res.clone()); return res; }))));
    return;
  }
  if (u.origin !== location.origin) return;
  // The app page: newest from the server, but if the server is slow (over 2.5 s) or offline, open the saved copy.
  if (r.mode === 'navigate' || u.pathname === '/' || u.pathname.endsWith('.html')) {
    e.respondWith(caches.open(C).then(c => {
      const net = fetch(r).then(res => { if (res.ok) c.put('/', res.clone()); return res; });
      const slow = new Promise(ok => setTimeout(ok, 2500)).then(() => c.match('/'));
      return Promise.race([net, slow.then(h => h || net)]).catch(() => c.match('/'));
    }));
    return;
  }
  // frame.js, icons: cache, refresh in the background.
  if (/\.(js|png|webmanifest)$/.test(u.pathname)) {
    e.respondWith(caches.open(C).then(c => c.match(r).then(hit => {
      const net = fetch(r).then(res => { if (res.ok) c.put(r, res.clone()); return res; }).catch(() => hit);
      return hit || net;
    })));
  }
});
