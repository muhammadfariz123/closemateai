const CACHE_NAME = 'studio-hris-v4';
const ASSETS = [
  '/manifest.json',
  '/hris-icon-192.png',
  '/hris-icon-512.png',
  '/hris-icon-maskable-512.png'
];

const OFFLINE_HTML = `<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Koneksi Terputus - HRIS PENAPICT</title>
  <style>
    body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f8fafc; color: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; }
    .box { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 28px 24px; max-width: 360px; width: 100%; text-align: center; box-shadow: 0 10px 25px rgba(15, 23, 42, 0.06); }
    h1 { font-size: 18px; margin: 0 0 8px; }
    p { font-size: 14px; color: #64748b; margin: 0 0 20px; line-height: 1.5; }
    button { background: #4472c4; color: #fff; border: none; border-radius: 10px; padding: 10px 18px; font-size: 14px; font-weight: 600; cursor: pointer; }
  </style>
</head>
<body>
  <div class="box">
    <h1>Koneksi terputus</h1>
    <p>Tidak dapat terhubung ke server HRIS saat ini. Periksa koneksi internet Anda lalu coba muat ulang.</p>
    <button type="button" onclick="window.location.reload()">Muat Ulang</button>
  </div>
</body>
</html>`;

self.addEventListener('install', (e) => {
  e.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(ASSETS)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) => {
      return Promise.all(
        keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))
      );
    }).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (e) => {
  if (e.request.method !== 'GET') return;
  const url = new URL(e.request.url);

  // RT-23: Restrict service worker strictly to HRIS PWA routes; never intercept Dashboard or /api/
  if (!url.protocol.startsWith('http') || url.pathname.startsWith('/api/')) return;
  const isHrisAsset = url.pathname.startsWith('/hris') || url.pathname === '/manifest.json';
  if (!isHrisAsset) return;

  e.respondWith(
    fetch(e.request)
      .catch(async () => {
        // Never serve cached authenticated /hris HTML; always show clean offline notice with reload
        if (e.request.mode === 'navigate' && url.pathname.startsWith('/hris')) {
          return new Response(OFFLINE_HTML, {
            status: 503,
            statusText: 'Service Unavailable',
            headers: { 'Content-Type': 'text/html; charset=utf-8' }
          });
        }
        const cached = await caches.match(e.request);
        if (cached) return cached;
        return new Response(OFFLINE_HTML, {
          status: 503,
          statusText: 'Service Unavailable',
          headers: { 'Content-Type': 'text/html; charset=utf-8' }
        });
      })
  );
});
