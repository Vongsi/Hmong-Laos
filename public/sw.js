// Daim Av Hlub service worker: offline reading of pages already visited and of pages saved for later, fast repeat visits,
// and push notifications (new events and announcements, messages and calls).
const VERSION = 'hl-v3';
const STATIC = VERSION + '-static';
const PAGES = VERSION + '-pages';
const IMAGES = VERSION + '-images';
const PRECACHE = ['/offline.html', '/css/site.css', '/js/site.js', '/icons/icon-192.png', '/icons/badge-96.png'];
const MAX_PAGES = 40;
const MAX_IMAGES = 80;
// Pages the member saved for later (App\Support\Saved), with their photos, styles and scripts, to read offline: kept
// apart from the pages visited lately (which come and go) and through new versions of this worker, until unsaved or
// signed out (public/js/app.js). SAVED_INDEX lists them: { user, items: { <entry id>: { url, title, files, at } } }.
const SAVED = 'hl-saved';
const SAVED_INDEX = '/__saved-index';
const SAVED_PHOTOS = 20;   // photos kept per saved page
// Photos: Glide's (/img/…, and /lo/img/…, /en/img/… on the Lao and English pages) and uploaded assets.
const PHOTO = /^\/(?:[a-z]{2,3}\/)?(?:img|assets)\//;

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION) && k !== SAVED).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

// Never cache the control panel, sign-in, live features or anything that changes data.
function skip(url) {
  return /^\/(cp|livewire|broadcasting|oauth|push|manifest|!)/.test(url.pathname) || url.pathname.includes('/livewire');
}

async function trim(cacheName, max) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  for (let i = 0; i < keys.length - max; i++) await cache.delete(keys[i]);
}

// ---- Saved for later, offline ----
async function savedIndex(cache) {
  const res = await cache.match(SAVED_INDEX);
  try { return res ? await res.json() : { user: null, items: {} }; } catch (e) { return { user: null, items: {} }; }
}
function writeIndex(cache, index) {
  return cache.put(SAVED_INDEX, new Response(JSON.stringify(index), { headers: { 'Content-Type': 'application/json' } }));
}
// The page itself, then what it needs to show: its photos and its styles and scripts (some may already be here).
async function keepPage(cache, url, res) {
  const page = res || await fetch(url, { credentials: 'same-origin' });
  if (!page.ok || page.redirected) throw new Error('Not saved: ' + url);
  const html = await page.clone().text();
  await cache.put(url, page);
  const found = (re) => Array.from(html.matchAll(re), (m) => m[1].replace(/&amp;/g, '&'));
  const photos = found(/<img[^>]+src="(\/(?:[a-z]{2,3}\/)?(?:img|assets)\/[^"]+)"/g).slice(0, SAVED_PHOTOS);
  const files = [...new Set(photos.concat(found(/<link[^>]+href="(\/css\/[^"]+)"/g), found(/<script[^>]+src="(\/js\/[^"]+)"/g)))];
  for (const file of files) {
    try {
      if (await cache.match(file)) continue;
      const have = await caches.match(file);
      const got = have || await fetch(file);
      if (got.ok) await cache.put(file, got);
    } catch (e) { /* a missing photo doesn't stop the page being kept */ }
  }
  return files;
}
// Files no other saved page uses any more.
async function dropFiles(cache, index, files) {
  const used = new Set();
  Object.values(index.items).forEach((item) => (item.files || []).forEach((f) => used.add(f)));
  for (const file of files || []) if (!used.has(file)) await cache.delete(file);
}
async function addSaved(user, items) {
  let cache = await caches.open(SAVED);
  let index = await savedIndex(cache);
  // Someone else signed in on this device: theirs only.
  if (index.user && user && index.user !== user) {
    await caches.delete(SAVED);
    cache = await caches.open(SAVED);
    index = { user: null, items: {} };
  }
  index.user = user || index.user;
  for (const item of items) {
    if (!item || !item.id || !item.url || index.items[item.id]) continue;
    try {
      const files = await keepPage(cache, item.url);
      index.items[item.id] = { url: item.url, title: item.title || '', files, at: Date.now() };
      await writeIndex(cache, index);
    } catch (e) { /* offline or gone: tried again next time the Saved list is opened */ }
  }
  await writeIndex(cache, index);
  return index;
}
async function removeSaved(ids) {
  const cache = await caches.open(SAVED);
  const index = await savedIndex(cache);
  for (const id of ids) {
    const item = index.items[id];
    if (!item) continue;
    delete index.items[id];
    await cache.delete(item.url);
    await dropFiles(cache, index, item.files);
  }
  await writeIndex(cache, index);
  return index;
}
// The Saved list's newest saves: drop copies of what was unsaved (here or on another device), keep the rest.
async function syncSaved(user, items) {
  const cache = await caches.open(SAVED);
  const index = await savedIndex(cache);
  if (index.user === user) {
    const keep = new Set(items.map((item) => item.id));
    await removeSaved(Object.keys(index.items).filter((id) => !keep.has(id)));
  }
  return addSaved(user, items);
}
// A saved page opened while online: its copy becomes this fresh one.
async function refreshSaved(path, res) {
  if (!(await caches.has(SAVED))) return;
  const cache = await caches.open(SAVED);
  const index = await savedIndex(cache);
  const id = Object.keys(index.items).find((key) => index.items[key].url === path);
  if (!id) return;
  const old = index.items[id].files || [];
  index.items[id].files = await keepPage(cache, path, res);
  await writeIndex(cache, index);
  await dropFiles(cache, index, old.filter((f) => !index.items[id].files.includes(f)));
}

// One change at a time, so two never write the list over each other.
let savedQueue = Promise.resolve();
self.addEventListener('message', (event) => {
  const msg = event.data || {};
  const jobs = {
    'saved-add': () => addSaved(msg.user, msg.items || []),
    'saved-remove': () => removeSaved(msg.ids || []),
    'saved-sync': () => syncSaved(msg.user, msg.items || []),
    'saved-clear': () => caches.delete(SAVED).then(() => ({ user: null, items: {} })),
    'saved-state': () => caches.open(SAVED).then(savedIndex),
  };
  if (!jobs[msg.type]) return;
  const run = savedQueue.then(jobs[msg.type]).then((index) => {
    if (event.source) event.source.postMessage({ type: 'saved-state', ids: Object.keys(index.items) });
  });
  savedQueue = run.catch(() => {});
  event.waitUntil(savedQueue);
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);
  if (req.method !== 'GET' || url.origin !== self.location.origin || skip(url)) return;

  // Pages: always try the network first so news is fresh; fall back to the saved copy offline.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).then((res) => {
        if (res.ok && !res.redirected) {
          const copy = res.clone();
          caches.open(PAGES).then((c) => c.put(req, copy)).then(() => trim(PAGES, MAX_PAGES)).catch(() => {});
          // A saved page: its offline copy gets the fresh version too.
          const saved = res.clone();
          savedQueue = savedQueue.then(() => refreshSaved(url.pathname, saved)).catch(() => {});
          event.waitUntil(savedQueue);
        }
        return res;
      }).catch(() => caches.match(req, { ignoreVary: true }).then((hit) => hit || caches.match('/offline.html')))
    );
    return;
  }

  // Photos (Glide) and uploaded assets: cache first, they don't change at the same URL.
  if (PHOTO.test(url.pathname)) {
    event.respondWith(
      caches.match(req).then((hit) => hit || fetch(req).then((res) => {
        if (res.ok) {
          const copy = res.clone();
          caches.open(IMAGES).then((c) => c.put(req, copy)).then(() => trim(IMAGES, MAX_IMAGES)).catch(() => {});
        }
        return res;
      }))
    );
    return;
  }

  // CSS, JS and icons: serve the saved copy right away and refresh it in the background. While offline (or while the
  // server restarts) the refresh fails quietly; without a saved copy the request fails as it would without this worker.
  if (/^\/(css|js|icons|images)\//.test(url.pathname)) {
    const fresh = fetch(req).then((res) => {
      if (res.ok) {
        const copy = res.clone();
        caches.open(STATIC).then((c) => c.put(req, copy)).catch(() => {});
      }
      return res;
    });
    event.waitUntil(fresh.then(() => {}, () => {}));
    // Any cache: a saved page's styles stay with it (SAVED) after a new version of this worker empties STATIC.
    event.respondWith(caches.match(req).then((hit) => hit || fresh));
  }
});

// A new message (tag messages-<conversation>, App\Notifications\NewMessagePushed) sounds and buzzes again even when it
// replaces the last one (renotify), except while the site is open on the screen: public/js/live.js plays its own
// sound there, so the notification comes silently. Calls buzz as App\Notifications\IncomingCallPushed asks.
self.addEventListener('push', (event) => {
  let data = {};
  try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: event.data && event.data.text() }; }
  const title = data.title || 'Daim Av Hlub';
  const message = String(data.tag || '').startsWith('messages-');
  const show = (onScreen) => {
    const options = {
      body: data.body || '',
      icon: here(data.icon, '/icons/icon-192.png'),
      badge: '/icons/badge-96.png',
      tag: data.tag,
      data: { url: here((data.data && data.data.url) || data.url, '/') },
    };
    if (message && onScreen) {
      options.silent = true;
    } else {
      if (Array.isArray(data.vibrate)) options.vibrate = data.vibrate;
      if (data.renotify && data.tag) options.renotify = true;
    }
    return self.registration.showNotification(title, options);
  };
  const onScreen = message
    ? self.clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then((wins) => wins.some((w) => w.visibilityState === 'visible'), () => false)
    : Promise.resolve(false);
  event.waitUntil(onScreen.then(show));
});

// Links in notifications are made on the sender's address: open them on this device's (the same on the live site; on
// the test site they differ, e.g. localhost on the computer and its Wi-Fi address on a phone).
function here(link, fallback) {
  const url = new URL(link || fallback, self.location.origin);
  return self.location.origin + url.pathname + url.search + url.hash;
}

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const url = here(event.notification.data.url, '/');
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
      for (const w of wins) if (w.url === url && 'focus' in w) return w.focus();
      return self.clients.openWindow(url);
    })
  );
});
