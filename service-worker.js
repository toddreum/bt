// BirdTurds Service Worker v44.3.101
const VERSION = 'v44.3.101';
console.log('[SW ' + VERSION + '] Service Worker loaded');

self.addEventListener('install', event => {
  console.log('[SW ' + VERSION + '] Installing...');
  self.skipWaiting();
});

self.addEventListener('activate', event => {
  console.log('[SW ' + VERSION + '] Activating...');
  event.waitUntil(
    caches.keys().then(keys => 
      Promise.all(keys.map(key => caches.delete(key)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  // Pass through - no caching to avoid version issues
  event.respondWith(fetch(event.request));
});
