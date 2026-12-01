/* 2026-12-01 (propriétaire) — BOÎTE NOIRE : note chez le joueur ce qui gêne vraiment (écran qui bouge, page lente, téléphone bloqué
   un instant, erreur du site, prix en mode secours) et l'envoie au plus une fois par minute, seulement s'il s'est passé quelque chose.
   Invisible, ne touche à rien (ni argent, ni jeux, ni prix), aucune donnée personnelle. Tout est dans des try/catch : jamais bloquant. */
(function () {
  try {
    if (!window.JSON || !navigator.sendBeacon) return;
    var Q = [], nErr = 0, V = ((document.querySelector('script[src*="js/bb.js"]') || {}).src || '').replace(/^.*[?&]v=(\d+).*$/, '$1');
    var dev = function () { var u = navigator.userAgent || '', sa = navigator.standalone === true || (window.matchMedia && matchMedia('(display-mode: standalone)').matches); return (/android/i.test(u) ? 'a' : /iphone|ipad|ipod/i.test(u) ? 'i' : 'o') + (sa ? 's' : ''); };
    var scr = function () {
      try {
        var m = document.querySelector('.modal-backdrop.active'); if (m && m.id) return m.id;
        var d = document.querySelector('#drawerProfile.on, #drawerProfile.open'); if (d) return 'drawerProfile';
        var s = Array.prototype.filter.call(document.querySelectorAll('[id^="screen"]'), function (e) { return e.offsetParent !== null || getComputedStyle(e).display !== 'none'; });
        for (var i = 0; i < s.length; i++) if (!s[i].classList.contains('hidden')) return s[i].id;
      } catch (e) { /* ignore */ }
      return '';
    };
    var add = function (k, v, m) { Q.push({ k: k, v: Math.round((+v || 0) * 1000) / 1000, s: scr(), m: m ? String(m).slice(0, 140) : '' }); if (Q.length > 30) Q.shift(); };
    var flush = function () {
      try {
        var fs = window.__oroFeedSecN | 0, st = window.__oroFeedStallN | 0;
        if (fs) { add('feed', fs); window.__oroFeedSecN = 0; }
        if (st) { add('stall', st); window.__oroFeedStallN = 0; }
        if (!Q.length) return;
        navigator.sendBeacon('bb.php', JSON.stringify({ d: dev(), w: window.innerWidth, h: window.innerHeight, v: V, e: Q }));
        Q = [];
      } catch (e) { /* ignore */ }
    };
    add('view', 1);
    if (window.PerformanceObserver) {
      try { new PerformanceObserver(function (l) { l.getEntries().forEach(function (x) { if (!x.hadRecentInput && x.value >= 0.05) add('shift', x.value); }); }).observe({ type: 'layout-shift', buffered: true }); } catch (e) { /* Safari : pas de mesure */ }
      try { new PerformanceObserver(function (l) { l.getEntries().forEach(function (x) { if (x.duration >= 400) add('long', x.duration); }); }).observe({ type: 'longtask', buffered: true }); } catch (e) { /* ignore */ }
    }
    window.addEventListener('load', function () { setTimeout(function () { try { var n = performance.getEntriesByType('navigation')[0]; var ms = n ? n.loadEventEnd : 0; if (ms > 6000) add('load', ms); } catch (e) { /* ignore */ } }, 0); });
    window.addEventListener('error', function (e) { if (nErr++ < 5) add('err', 1, (e.message || 'erreur') + ' @' + String(e.filename || '').split('/').pop().split('?')[0] + ':' + (e.lineno || 0)); });
    window.addEventListener('unhandledrejection', function (e) { if (nErr++ < 5) add('err', 1, 'promesse ' + String((e.reason && (e.reason.message || e.reason)) || '').slice(0, 100)); });
    setInterval(flush, 60000);
    document.addEventListener('visibilitychange', function () { if (document.hidden) flush(); });
    setTimeout(flush, 20000);
  } catch (e) { /* jamais bloquant */ }
})();
