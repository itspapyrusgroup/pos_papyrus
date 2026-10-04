/**
 * Papyrus POS - Service Worker
 * Cache app shell agar halaman POS bisa dibuka meski internet mati.
 * Strategi: Cache-first untuk aset statis, Network-first untuk halaman/API.
 * Versi: 1.0.0
 */

var CACHE_VERSION  = 'papyrus-pos-v1';
var SHELL_CACHE    = 'papyrus-shell-v1';
var STATIC_CACHE   = 'papyrus-static-v1';

// Halaman utama yang di-cache sehingga bisa dibuka saat offline
var SHELL_URLS = [
    '/pos/transaksi-penjualan',
    '/pos/input-order',
    '/pos/input-antrian',
    '/offline'
];

// Aset statis penting yang wajib di-cache
var STATIC_ASSETS = [
    '/assets/ltr/assets/css/bootstrap.min.css',
    '/assets/ltr/assets/css/icons.css',
    '/assets/ltr/assets/css/main.css',
    '/assets/ltr/assets/js/jquery.min.js',
    '/assets/ltr/assets/js/bootstrap.bundle.min.js',
    '/assets/vendor/sweetalert2/sweetalert2.all.min.js',
    '/assets/vendor/bootstrap-icons/bootstrap-icons.css',
    '/assets/js/offline-queue.js',
    '/assets/js/offline-sync.js'
];

/* ---------------------------------------------------------------
   Install: cache aset statis
--------------------------------------------------------------- */
self.addEventListener('install', function (event) {
    self.skipWaiting();
    event.waitUntil(
        caches.open(STATIC_CACHE).then(function (cache) {
            return cache.addAll(STATIC_ASSETS).catch(function (err) {
                console.warn('[SW] Beberapa aset gagal di-cache:', err);
            });
        })
    );
});

/* ---------------------------------------------------------------
   Activate: hapus cache versi lama
--------------------------------------------------------------- */
self.addEventListener('activate', function (event) {
    event.waitUntil(
        caches.keys().then(function (keys) {
            return Promise.all(
                keys.filter(function (key) {
                    return key !== SHELL_CACHE && key !== STATIC_CACHE;
                }).map(function (key) {
                    return caches.delete(key);
                })
            );
        }).then(function () {
            return self.clients.claim();
        })
    );
});

/* ---------------------------------------------------------------
   Fetch: strategi per jenis request
--------------------------------------------------------------- */
self.addEventListener('fetch', function (event) {
    var req = event.request;
    var url = new URL(req.url);

    // Lewati non-GET dan cross-origin
    if (req.method !== 'GET') return;
    if (url.origin !== self.location.origin) return;

    // Lewati API/data endpoints (jangan cache, biarkan offline-queue.js yang handle)
    if (url.pathname.startsWith('/api/') ||
        url.pathname.includes('/data') ||
        url.pathname.includes('/sync')) {
        return;
    }

    // Aset statis (CSS/JS/gambar) → Cache First
    if (url.pathname.match(/\.(css|js|png|jpg|jpeg|gif|svg|ico|woff|woff2|ttf|eot)$/)) {
        event.respondWith(
            caches.match(req).then(function (cached) {
                if (cached) return cached;
                return fetch(req).then(function (response) {
                    if (response && response.status === 200) {
                        var resClone = response.clone();
                        caches.open(STATIC_CACHE).then(function (cache) {
                            cache.put(req, resClone);
                        });
                    }
                    return response;
                }).catch(function () {
                    return new Response('', { status: 503 });
                });
            })
        );
        return;
    }

    // Halaman HTML → Network First, fallback ke cache
    event.respondWith(
        fetch(req).then(function (response) {
            if (response && response.status === 200) {
                var resClone = response.clone();
                caches.open(SHELL_CACHE).then(function (cache) {
                    cache.put(req, resClone);
                });
            }
            return response;
        }).catch(function () {
            // Network gagal → coba dari cache
            return caches.match(req).then(function (cached) {
                if (cached) return cached;
                // Tidak ada cache → halaman offline fallback
                return caches.match('/offline').then(function (offlinePage) {
                    return offlinePage || new Response(
                        '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Papyrus POS - Offline</title>' +
                        '<meta name="viewport" content="width=device-width,initial-scale=1">' +
                        '<style>body{font-family:sans-serif;display:flex;align-items:center;justify-content:center;' +
                        'min-height:100vh;margin:0;background:#f8f9fa;text-align:center;}' +
                        '.box{background:#fff;border-radius:12px;padding:40px;box-shadow:0 4px 20px rgba(0,0,0,.1);}' +
                        '.icon{font-size:4rem;margin-bottom:1rem;}h1{color:#dc3545;}p{color:#6c757d;}' +
                        'small{display:block;margin-top:1rem;color:#adb5bd;}</style></head>' +
                        '<body><div class="box"><div class="icon">📡</div>' +
                        '<h1>Tidak Ada Koneksi</h1>' +
                        '<p>Halaman ini belum ter-cache. Silakan buka halaman POS saat internet aktif terlebih dahulu, ' +
                        'lalu browser akan menyimpan cache-nya untuk digunakan saat offline.</p>' +
                        '<small>Papyrus POS – Offline Mode</small></div></body></html>',
                        { headers: { 'Content-Type': 'text/html; charset=utf-8' } }
                    );
                });
            });
        })
    );
});
