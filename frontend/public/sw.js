/**
 * Service Worker KONTER OS (D-003, AGENTS.md §3.3, ENGINEERING_LESSONS L-07).
 *
 * KEBIJAKAN KETAT:
 * 1. HANYA meng-cache aset statis (/_next/static/, /manifest.json, /icons/, ikon svg).
 * 2. DILARANG KERAS meng-cache /api/* atau respon HTML/navigasi atau data keuangan.
 * 3. Pesan { type: "PURGE_CACHES" } menghapus seluruh CacheStorage secara atomik saat logout.
 */

const STATIC_CACHE_NAME = "konter-os-static-v1";
const PRECACHE_URLS = [
  "/manifest.json",
  "/icons/icon.svg",
  "/icons/icon-192.png",
  "/icons/icon-512.png",
  "/icons/icon-maskable-512.png",
];

function isAllowedStaticAsset(url, request) {
  if (request.method !== "GET") return false;
  if (url.origin !== self.location.origin) return false;

  // Explicit network-only bypass untuk seluruh endpoint API dan data keuangan.
  if (url.pathname === "/api" || url.pathname.startsWith("/api/")) return false;

  // Explicit network-only bypass untuk dokumen HTML dan navigasi halaman.
  if (request.mode === "navigate" || request.destination === "document") return false;
  const acceptHeader = request.headers.get("accept") || "";
  if (acceptHeader.includes("text/html")) return false;

  // Whitelist ketat hanya untuk aset statis aman.
  if (url.pathname.startsWith("/_next/static/")) return true;
  if (url.pathname.startsWith("/icons/")) return true;
  if (url.pathname === "/manifest.json" || url.pathname === "/favicon.ico") return true;
  if (url.pathname.startsWith("/icons/") && url.pathname.endsWith(".png")) return true;
  if (url.pathname.endsWith(".svg") && !url.pathname.includes("..")) return true;

  return false;
}

self.addEventListener("install", (event) => {
  event.waitUntil(
    caches
      .open(STATIC_CACHE_NAME)
      .then((cache) => cache.addAll(PRECACHE_URLS))
      .then(() => self.skipWaiting()),
  );
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(
          keys
            .filter((key) => key !== STATIC_CACHE_NAME)
            .map((key) => caches.delete(key)),
        ),
      )
      .then(() => self.clients.claim()),
  );
});

self.addEventListener("fetch", (event) => {
  const { request } = event;
  const url = new URL(request.url);

  // Bypass total (network-only) untuk /api/*, dokumen HTML, non-GET, dan cross-origin.
  if (!isAllowedStaticAsset(url, request)) {
    return;
  }

  event.respondWith(
    caches.match(request).then((cachedResponse) => {
      if (cachedResponse) {
        return cachedResponse;
      }

      return fetch(request).then((networkResponse) => {
        if (!networkResponse || !networkResponse.ok || networkResponse.type !== "basic") {
          return networkResponse;
        }

        const contentType = networkResponse.headers.get("content-type") || "";
        if (contentType.includes("text/html") || contentType.includes("application/json")) {
          // Kecuali manifest.json yang memang aset statis PWA.
          if (url.pathname !== "/manifest.json") {
            return networkResponse;
          }
        }

        const responseClone = networkResponse.clone();
        caches
          .open(STATIC_CACHE_NAME)
          .then((cache) => cache.put(request, responseClone))
          .catch(() => null);

        return networkResponse;
      });
    }),
  );
});

self.addEventListener("message", (event) => {
  if (event.data && event.data.type === "PURGE_CACHES") {
    event.waitUntil(
      caches
        .keys()
        .then((keys) => Promise.all(keys.map((key) => caches.delete(key)))),
    );
  }
});
