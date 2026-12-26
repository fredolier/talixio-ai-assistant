// Service worker (served by PHP at sw.js with the version filled in). Its scope is the app's folder: '/' or '/fred/'.
// - the app opens instantly, also offline (the app shell is cached; API calls always go to the server)
// - push notifications, with a badge on the app icon
// - a new version is installed in the background; the page offers to reload
const VERSION = '__VERSION__';
const CACHE = 'talixio-' + VERSION + new URL(self.registration.scope).pathname;
const ROOT = new URL(self.registration.scope).pathname; // '/' or '/fred/'
// the scripts are cached under the address of their version (v/<version>/app.js): a newer page never runs older scripts.
// 1.73.0: ui.js and icons.js (the new interface, the default since 1.87.0) the same way; its fonts at their own address, which
// carries Geist's version (app.css asks for ../../vendor/… from v/<version>/app.css).
const SHELL = ['', ...['app.css', 'app.js', 'i18n.js', 'i18n/fr.js', 'ui.js', 'icons.js'].map(u => 'v/' + VERSION + '/' + u), 'manifest.json', 'icon.svg', 'icons/icon-192.png', 'icons/badge-96.png',
  'vendor/geist-5.3.0/geist-latin-wght-normal.woff2', 'vendor/geist-5.3.0/geist-mono-latin-wght-normal.woff2'].map(u => ROOT + u);

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL.map(u => new Request(u, u.startsWith(ROOT + 'v/') ? {} : { cache: 'reload' })) /* the page just loaded v/…: not a second time */)));
});
self.addEventListener('activate', e => e.waitUntil((async () => {
  for (const k of await caches.keys()) if (k.startsWith('talixio-') && k.endsWith(ROOT) && k !== CACHE) await caches.delete(k); // only this instance's
  await self.clients.claim();
})()));
self.addEventListener('message', e => { if (e.data === 'update') self.skipWaiting(); });

self.addEventListener('fetch', e => {
  const req = e.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== self.location.origin) return;           // uploads, chat, share: network
  if (!url.pathname.startsWith(ROOT)) return;                                         // another instance on this site
  if (url.pathname.startsWith(ROOT + 'api/') || url.pathname === ROOT + 'sw.js') return; // live data: never cached
  if (req.mode === 'navigate' || url.pathname === ROOT + 'manifest.json') {          // the page, and the installed app's name and icon: fresh when online
    e.respondWith(fetch(req).catch(() => caches.match(req.mode === 'navigate' ? ROOT : req, { ignoreSearch: true })));
    return;
  }
  e.respondWith(caches.match(req, { ignoreSearch: true }).then(hit => hit || fetch(req).then(res => {
    if (res.ok && url.pathname.startsWith(ROOT + 'icons/')) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(req, copy)); }
    return res;
  })));
});

const look = d => ({ body: d.body || '', icon: ROOT + (d.icon || 'icons/icon-192.png'), badge: ROOT + 'icons/badge-96.png' });

self.addEventListener('push', e => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch { d = { body: e.data && e.data.text() }; }
  e.waitUntil(Promise.all([
    self.registration.showNotification(d.title || 'Talixio', {
      ...look(d), data: { url: d.url || '#chat', buttons: d.buttons || [], icon: d.icon },
      actions: (d.buttons || []).map(b => ({ action: b.id, title: b.title })),
      tag: d.buttons?.length ? 'talixio-' + d.buttons[0].path : 'talixio', renotify: true, // one that asks for something is not replaced by the next message
    }),
    self.navigator?.setAppBadge ? (Number.isInteger(d.unread) ? (d.unread > 0 ? self.navigator.setAppBadge(d.unread) : self.navigator.clearAppBadge()) : self.navigator.setAppBadge()).catch(() => {}) : null,
  ]));
});

/** A button of a notification (WebPush::button()): done with the person's session, and what came of it said in its place. */
async function pressed(notification, button) {
  const { url, icon } = notification.data;
  let said = '';
  try {
    const res = await fetch(ROOT + button.path, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Talixio': '1' }, body: JSON.stringify(button.body) });
    if (res.status !== 401) { const r = await res.json(); said = r.said || r.error || ''; }
  } catch { /* no network, or an answer that is not the app's: said below */ }
  await self.registration.showNotification(notification.title, { ...look({ body: said || button.failed, icon }), data: { url }, tag: notification.tag });
}

self.addEventListener('notificationclick', e => {
  e.notification.close();
  const button = e.action && e.notification.data?.buttons?.find(b => b.id === e.action);
  if (button) { e.waitUntil(pressed(e.notification, button)); return; }
  const url = new URL(e.notification.data?.url || '#chat', self.registration.scope).href; // relative to this instance
  e.waitUntil((async () => {
    const wins = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
    for (const w of wins) { if (w.url.startsWith(self.registration.scope)) { await w.focus(); w.navigate?.(url); return; } }
    await self.clients.openWindow(url);
  })());
});
