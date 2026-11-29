/* OROLADO Partenaires — service worker minimal (2026-11-29) : rend le site installable comme une appli.
   Il ne garde rien en cache (toujours la dernière version, chiffres toujours frais) ; hors connexion, une page simple. */
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) { e.waitUntil(self.clients.claim()); });
self.addEventListener('fetch', function (e) {
  if (e.request.mode !== 'navigate') return;
  e.respondWith(fetch(e.request).catch(function () {
    return new Response('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OROLADO</title>' +
      '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#0B0A08;color:#F8FAFC;font:16px system-ui;text-align:center;padding:24px">' +
      '<div><p style="font-size:40px;margin:0">📶</p><p>Pas de connexion internet. / No internet connection.</p>' +
      '<button onclick="location.reload()" style="margin-top:12px;background:#F59E0B;border:0;border-radius:12px;padding:12px 20px;font-weight:700">↻</button></div></body>',
      { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  }));
});
