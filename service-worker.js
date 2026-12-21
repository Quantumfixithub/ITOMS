/* ITOMS service worker.
   - Precaches the app shell (CSS/JS/icons/offline page).
   - Static assets: stale-while-revalidate. Pages: network first; when offline fall back to a previously visited page or offline.html.
   - NEVER caches POSTs, API responses, attachments, backups or anything under /admin/backups. Sessions/tokens are never stored by the worker. */
const VERSION = 'itoms-v1.3.0'; // bumped: v1.0.0 cached /assets/<id> PAGES as static files; activation deletes those old caches
const SHELL = ['offline.html','static/css/app.css','static/js/app.js','static/js/charts.js','static/js/offline.js','static/js/theme.js','static/js/offline-page.js','static/icons/favicon.svg','static/icons/icon-192.png','manifest.json'];
const BASE = self.registration.scope; // e.g. https://site/ or https://site/itoms/
const NEVER = [/\/api\//, /\/attachments\//, /\/admin\/backups/, /\/logout/, /\/install\//];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(VERSION + '-shell').then((c) => Promise.all(SHELL.map((p) => c.add(new Request(new URL(p, BASE), { cache: 'reload' })).catch(() => null)))).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request, url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== location.origin || NEVER.some((r) => r.test(url.pathname))) return;
  // Static files only. Application pages such as /assets, /assets/12 never match this, so they always go to the network.
  if (/\/static\//.test(url.pathname) || url.pathname.endsWith('/manifest.json')) {
    e.respondWith(caches.open(VERSION + '-assets').then(async (c) => {
      const hit = await c.match(req); const net = fetch(req).then((r) => { if (r.ok) c.put(req, r.clone()); return r; }).catch(() => hit);
      return hit || net;
    }));
    return;
  }
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).then((r) => {
      // Cache only safe, successful, non-redirected HTML for pages the user already opened (read-only reference).
      if (r.ok && !r.redirected && /^\/?(tickets|knowledge|monitoring|assets|loans|admin\/sync|notifications)?\/?$|\/(tickets|knowledge|monitoring|admin\/sync)(\/\d+)?$|\/(tickets|knowledge)\/new$/.test(url.pathname.replace(new URL(BASE).pathname, '/'))) {
        const copy = r.clone(); caches.open(VERSION + '-pages').then((c) => c.put(req, copy));
      }
      return r;
    }).catch(async () => (await caches.match(req)) || (await caches.match(new URL('offline.html', BASE))) ));
  }
});
// Optional enhancement (Chromium only): ask open pages to sync when the browser says it's possible.
self.addEventListener('sync', (e) => { if (e.tag === 'itoms-sync') e.waitUntil(self.clients.matchAll().then((cs) => cs.forEach((c) => c.postMessage({ type: 'sync-now' })))); });
self.addEventListener('message', (e) => { if (e.data === 'skipWaiting') self.skipWaiting(); if (e.data === 'clear-pages') caches.delete(VERSION + '-pages'); });
