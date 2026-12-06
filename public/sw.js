/*
 * Road Report service worker.
 * - Pages: network first, falling back to the last cached copy, then offline.html.
 * - Static files (CSS, JS, icons, images): served from cache, refreshed in the background.
 * - Report photos: cache first (each photo has a unique, never-reused file name).
 * - API calls, logins and uploads are never cached: they always go to the network.
 */
const VERSION = "rr-2026-12-02";
const STATIC_CACHE = `${VERSION}-static`;
const PAGE_CACHE = `${VERSION}-pages`;
const PHOTO_CACHE = `${VERSION}-photos`;

const BASE = new URL("./", self.location).pathname; // "/" or "/subfolder/public/"
const PRECACHE = [
  "offline.html",
  "manifest.json",
  "favicon.ico",
  "icons/icon.svg",
  "icons/icon-192.png",
  "icons/icon-512.png",
  "icons/apple-touch-icon.png",
].map(path => BASE + path);

self.addEventListener("install", event => {
  event.waitUntil(
    caches.open(STATIC_CACHE)
      .then(cache => cache.addAll(PRECACHE))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener("activate", event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(
        keys.filter(key => !key.startsWith(VERSION)).map(key => caches.delete(key))
      ))
      .then(() => self.clients.claim())
  );
});

async function trim(cacheName, maxEntries) {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  for (let i = 0; i < keys.length - maxEntries; i++) await cache.delete(keys[i]);
}

async function networkFirstPage(request) {
  try {
    const response = await fetch(request);
    if (response.ok && response.type === "basic") {
      const cache = await caches.open(PAGE_CACHE);
      cache.put(request, response.clone());
      trim(PAGE_CACHE, 10);
    }
    return response;
  } catch (_) {
    return (await caches.match(request, { ignoreSearch: true }))
      || (await caches.match(BASE + "offline.html"));
  }
}

async function staleWhileRevalidate(request) {
  const cache = await caches.open(STATIC_CACHE);
  const cached = await cache.match(request);
  const refresh = fetch(request)
    .then(response => {
      if (response.ok && response.type === "basic") {
        cache.put(request, response.clone());
        trim(STATIC_CACHE, 60);
      }
      return response;
    })
    .catch(() => cached);
  return cached || refresh;
}

async function cacheFirstPhoto(request) {
  const cached = await caches.match(request);
  if (cached) return cached;
  const response = await fetch(request);
  if (response.ok && response.type === "basic") {
    const cache = await caches.open(PHOTO_CACHE);
    cache.put(request, response.clone());
    trim(PHOTO_CACHE, 80);
  }
  return response;
}

self.addEventListener("fetch", event => {
  const { request } = event;
  if (request.method !== "GET") return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return; // fonts, map tiles, CDNs: browser default
  if (url.pathname.startsWith(BASE + "api/")) return; // live data, never cached

  if (request.mode === "navigate") {
    event.respondWith(networkFirstPage(request));
    return;
  }

  if (url.pathname.startsWith(BASE + "storage/")) {
    event.respondWith(cacheFirstPhoto(request));
    return;
  }

  if (/\.(css|js|png|jpe?g|webp|svg|ico|woff2?|json)$/i.test(url.pathname)) {
    event.respondWith(staleWhileRevalidate(request));
  }
});
