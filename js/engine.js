/* ==========================================================================
   OROLADO — MOTEUR JEU ÉQUITABLE
   - Les prix viennent du serveur (feed.php) : une seule courbe, la même pour tous,
     fabriquée tick par tick (250 ms) avec un générateur cryptographique.
   - Le navigateur ne décide jamais d'un résultat. Connecté : le serveur règle le trade
     (settleOrder). Invité démo : on lit le prix d'expiration dans le même flux public.
   - Règle unique pour tous (démo, réel, admin) : CALL gagne si le prix final est au-dessus
     de la ligne, PUT s'il est en dessous, pile sur la ligne = mise rendue.
   ========================================================================== */
(function (root) {
  'use strict';

  var D6 = root.D6 = root.D6 || {};
  var C = D6.CONFIG;

  var TICK_MS = 250;
  var TICKS_PER_CANDLE = 4;
  var CANDLE_MS = TICK_MS * TICKS_PER_CANDLE;
  var HISTORY_N = 1320;
  var HIST_TICKS = 5400;
  // Historique de départ, pour les 10 actifs d'un coup : 6 minutes.
  var BOOT_TICKS = 1440;
  // Retard d'affichage court : ce qu'on voit est quasiment le prix serveur actuel, donc le
  // point d'entrée tombe là où le joueur clique. Rafraîchi toutes les 300 ms. 800 ms laisse
  // la marge d'un rafraîchissement + le réseau mobile : la courbe ne s'arrête plus en attendant.
  var DISPLAY_DELAY = 800;
  /*
   * Retard d'affichage ADAPTÉ À CHAQUE CONNEXION. La courbe montre chaque prix un peu après son
   * heure, pour avoir toujours le suivant en réserve. Avant : 0,8 s pour tout le monde ; sur un
   * réseau mobile lent ou irrégulier, le prix suivant arrivait parfois après ce délai → la
   * courbe s'arrêtait puis sautait deux prix (« tic tic »), à un moment différent sur chaque
   * appareil. Maintenant chaque appareil mesure l'heure d'arrivée réelle des prix et garde un
   * délai juste au-dessus (monte vite si besoin, redescend très lentement).
   */
  // Départ avec une marge confortable (1,4 s ; 0,8 s donnait des « tic tic ») ; ensuite chaque appareil s'ajuste seul.
  var dispDelay = 1400;
  var needDelay = 1400;
  // v2344 : mesures en lecture seule du réglage du retard (D6.Engine.delayDebug()), pour vérifier sur le vrai site.
  var delayDbg = { calls: 0, lastLag: null, maxLag: 0, refused: 0, live: false };
  function noteArrival(lastTick) {
    delayDbg.calls++;
    if (!clock.ready || !(lastTick > 0)) { delayDbg.refused++; return; }
    var lag = (Date.now() + clock.offset) - lastTick * TICK_MS;
    // v2344 : avec la ligne directe, le prix arrive presque à son heure : un petit écart d'horloge téléphone /
    // serveur peut donner un retard légèrement négatif ; la mesure était alors jetée. On la garde, ramenée à 0.
    if (!isFinite(lag) || lag < -1500 || lag > 8000) { delayDbg.refused++; return; }
    if (lag < 0) lag = 0;
    delayDbg.lastLag = Math.round(lag);
    if (lag > delayDbg.maxLag) delayDbg.maxLag = Math.round(lag);
    // Besoin = retard observé + un intervalle de lecture + 0,1 s de réserve.
    // v2337 : ligne directe du VPS (prix poussés en ~0,1-0,2 s) → marge plus courte : le point d’entrée
    // tombe presque au prix du serveur (il ne « glisse » plus après le clic). Lecture du fichier : inchangé.
    var live = directFresh();
    delayDbg.live = live;
    // v2352 : ligne directe → réserve plus courte (0,2 s) : la courbe affichée colle au serveur, le prix pris au clic
    // est à ~un pas de prix de ce que voit le joueur. Remonte tout seul si la connexion devient irrégulière.
    // v2357 : réserve encore réduite en direct (0,06 s au-dessus du retard mesuré) : le rond d'un trade connecté
    // tombe environ deux fois plus près de l'endroit du clic. Remonte tout seul si un prix arrive en retard.
    var want = lag + (live ? 60 : POLL_MS + 100);
    // v2344 : descend en quelques secondes (avant ~1 min et plus) ; remonte toujours tout de suite si besoin.
    needDelay = want > needDelay ? want : needDelay * (live ? 0.97 : 0.997) + want * (live ? 0.03 : 0.003);
    // v2831 : juste après le chargement (départ prudent à 1,4 s), en direct, la cible rejoint vite le retard mesuré
    // (avant : ~30 s → pendant ce temps le prix vu au clic était trop ancien et le trade ne se posait pas au clic).
    if (live && needDelay > want + 250) needDelay = needDelay * 0.6 + want * 0.4;
    // v2354 : 0,2 s de réserve minimum en direct : la courbe colle au serveur, donc après un clic connecté le vrai
    // point d'entrée est déjà (ou presque) affiché quand la réponse du serveur arrive → le rond apparaît vite.
    var target = Math.max(live ? 120 : DISPLAY_DELAY, Math.min(2600, needDelay));
    if (dispDelay < target) dispDelay = Math.min(target, dispDelay + 80);
    // v2831 (propriétaire : « après actualisation, le trait ne se pose plus au clic ») : en direct, le retard d'affichage
    // redescend en ~2-3 s au lieu de ~30 s (avant : 12 ms par prix depuis 1,4 s). Le prix vu au clic est alors celui que le
    // serveur accepte (au plus 2 prix d'écart) → le trade se pose où le joueur a touché.
    else if (dispDelay > target + (live ? 30 : 150)) dispDelay = Math.max(target, dispDelay - (live ? Math.max(40, (dispDelay - target) * 0.5) : 4));
  }
  var POLL_MS = 300;
  var MULTS = [1.9, 5, 10, 50];

  var markets = {};
  var feeds = {};
  var trades = [];
  var payoutLive = {};
  var tradeTimers = {};
  var settling = {};
  var lastOrderAt = 0;
  var wantedAsset = null;
  var stallAt = 0;
  var pollTimer = 0;

  /* —— Horloge : décalage serveur ↔ téléphone (type NTP, meilleur aller-retour gardé) —— */
  var clock = { offset: 0, rtt: Infinity, ready: false };

  function noteServerTime(serverMs, t0, t1) {
    var s = Number(serverMs);
    if (!isFinite(s) || !(t1 >= t0)) return;
    var rtt = t1 - t0;
    var est = s - (t0 + t1) / 2;
    if (!clock.ready) {
      clock.offset = est;
      clock.rtt = rtt;
      clock.ready = true;
      return;
    }
    if (rtt <= clock.rtt * 1.6 + 30) {
      clock.offset = clock.offset * 0.8 + est * 0.2;
      clock.rtt = Math.min(clock.rtt * 1.02, rtt);
    }
  }

  /** Heure d'affichage (téléphone) d'un tick serveur. */
  function tickToLocal(tick) {
    return tick * TICK_MS - clock.offset + dispDelay;
  }

  /** Heure serveur (ms) → heure d'affichage téléphone. */
  function serverMsToLocal(ms) {
    return Number(ms) - clock.offset + dispDelay;
  }

  function canonAssetId(id) {
    if (id === 'boom300' || id === 'pulseai') return C.ASSETS.titanpulse ? 'titanpulse' : 'v100';
    return C.ASSETS[id] ? id : 'v100';
  }

  function round2(n) {
    return Math.round(Number(n) * 100) / 100;
  }

  // 2026-11-28 (propriétaire : « la démo à ×2,10 ») : cote PAYÉE d'un trade démo = même table que le serveur
  // (trade_lib.php orolado_trade_demo_mult). La ligne gagnante, elle, se calcule TOUJOURS avec la cote de base (×1,90 / ×5 / ×10 / ×50).
  var DEMO_PAY = {}; // 2026-11-28 (propriétaire) : la démo paie comme le réel (×1,90 / ×5 / ×10 / ×50)
  function demoPay(base) { var b = normalizeOdds(base); return DEMO_PAY[String(b)] || b; }
  function payOf(t) { return t && t.mode !== 'real' ? demoPay(t.payout) : normalizeOdds(t && t.payout); }
  function normalizeOdds(v) {
    var n = Number(v);
    var i;
    // cote démo renvoyée par le serveur (×2,10…) → sa cote de base (ligne gagnante)
    if (Math.abs(n - 2.1) < 0.001) return 1.9;
    if (Math.abs(n - 5.83) < 0.001) return 5;
    if (Math.abs(n - 11.66) < 0.001) return 10;
    if (Math.abs(n - 58.33) < 0.001) return 50;
    for (i = 0; i < MULTS.length; i++) {
      if (Math.abs(MULTS[i] - n) < 0.001) return MULTS[i];
    }
    return 1.9;
  }

  function normalizeTradeSide(side) {
    var s = String(side == null ? '' : side).toLowerCase().trim();
    if (s === 'put' || s === 'sell' || s === 'down' || s === 'short' || s === 'red') return 'put';
    return 'call';
  }

  /* —— Règles publiques : ligne objectif et verdict (copie de feed_lib.php) —— */
  // [prix de départ, sigma] de chaque actif (copie de orolado_feed_assets) et bande de l'élastique.
  var FAIR_BASE = {
    v100: [13000.42, 0.00020], stable: [10000.00, 0.0001125], apex500: [5480.25, 0.00036],
    horizon50: [10120.40, 0.00009, 1 / 100, 0.0004, 0.003], goldtrend: [7340.80, 0.000195], v75: [8700.18, 0.000256],
    nexusprime: [8120.60, 0.00027], titanpulse: [9560.40, 0.00084], boomspike: [3890.20, 0.00012],
    crash300: [4210.55, 0.00022]
  };
  var FAIR_BAND = 0.35;
  function fairDrift(assetId, duration, entryCents) {
    var a = FAIR_BASE[assetId];
    var ext = !a && C.ASSETS[assetId] && C.ASSETS[assetId].ext ? C.ASSETS[assetId] : null;
    if ((!a && !ext) || !(entryCents > 0)) return 0;
    var base = (a ? a[0] : Number(ext.basePrice)) * 100;
    // Variance d'un tick (+ pics au hasard quand l'actif en a, ex. BAAL) : même calcul que feed_lib.php.
    // Marchés ajoutés (js/indices.js) : variance calculée comme orolado_feed_tick_var.
    var v = a ? a[1] * a[1] : Number(ext.fairVar);
    if (a && a[2] > 0) v += a[2] * (a[3] * a[3] + a[3] * a[4] + a[4] * a[4]) / 3;
    var pull = v / (2 * FAIR_BAND * FAIR_BAND);
    var ticks = Math.floor(duration * 1000 / 250);
    return -(1 - Math.pow(1 - pull, ticks)) * Math.log(entryCents / base);
  }
  // 2026-11-28 (propriétaire) — DÉMO PLUS FACILE : même table que le serveur (js/demo_fair.js ← demo_fair.json), DÉMO seulement.
  function demoBarrierCents(assetId, duration, side, mult, entryCents, normal) {
    var t = D6.DEMO_FAIR && D6.DEMO_FAIR[assetId] && D6.DEMO_FAIR[assetId][String(duration)];
    var m = normalizeOdds(mult), k = m === 1.9 ? '1.9' : String(m), cell = t && t[k];
    if (!cell || !(entryCents > 0)) return normal;
    var rel = Number(cell[side === 'put' ? 1 : 0]) || 0;
    var x = entryCents * (1 + rel) * Math.exp(fairDrift(assetId, duration, entryCents));
    var b = x >= 0 ? Math.floor(x + 0.5) : -Math.floor(-x + 0.5);
    return side === 'put' ? Math.max(b, normal) : Math.min(b, normal);
  }
  function barrierCents(assetId, duration, side, mult, entryCents) {
    var table = D6.FAIR_TABLE || {};
    var row = table[assetId] && table[assetId][String(duration)];
    // Marchés ajoutés : leurs lignes sont dans js/indices.js (les mêmes que celles du serveur).
    if (!row && C.ASSETS[assetId] && C.ASSETS[assetId].fair) row = C.ASSETS[assetId].fair[String(duration)];
    if (!row) return entryCents;
    var m = normalizeOdds(mult);
    var idx = 0;
    if (m === 5) idx = 1;
    else if (m === 10) idx = 2;
    else if (m === 50) idx = 3;
    if (idx > 0 && side === 'put') idx += 3;
    // Payout de base (90 %) : ligne toujours au prix d'entrée (copie de feed_lib.php).
    var rel = idx === 0 ? 0 : Number(row[idx]);
    // Marchés ajoutés : la ligne 90 % suit aussi le petit retour vers le prix de départ (copie de feed_lib.php).
    // Payout 90 % (copie de feed_lib.php, v2818) : ligne = prix d'entrée (pas d'objectif) tant que le retour attendu
    // vers le départ est < 2 % de l'écart type du mouvement sur la durée ; sinon la ligne suit ce retour.
    if (idx === 0) {
      var fb = FAIR_BASE[assetId], ex = C.ASSETS[assetId];
      var tv = fb ? fb[1] * fb[1] : (ex && ex.ext ? Number(ex.fairVar) : 0);
      if (fb && fb[2] > 0) tv += fb[2] * (fb[3] * fb[3] + fb[3] * fb[4] + fb[4] * fb[4]) / 3;
      var dr = fairDrift(assetId, duration, entryCents);
      var sd = Math.sqrt(Math.floor(duration * 1000 / 250) * tv);
      if (!(tv > 0) || Math.abs(dr) < 0.02 * sd) return entryCents;
      var xe = entryCents * Math.exp(dr);
      return xe >= 0 ? Math.floor(xe + 0.5) : -Math.floor(-xe + 0.5);
    }
    // Gros payouts : la ligne suit le petit retour attendu vers le prix de départ (copie de
    // orolado_fair_drift, feed_lib.php). Le 88 % reste au prix d'entrée.
    if (idx > 0) rel = (1 + rel) * Math.exp(fairDrift(assetId, duration, entryCents)) - 1;
    var x = entryCents * (1 + rel);
    // Arrondi « au plus loin de zéro », comme PHP round().
    return x >= 0 ? Math.floor(x + 0.5) : -Math.floor(-x + 0.5);
  }

  function verdictOf(side, exitCents, barrier) {
    if (exitCents === barrier) return 'void';
    var won = side === 'put' ? exitCents < barrier : exitCents > barrier;
    return won ? 'won' : 'lost';
  }

  /*
   * 2026-10 (55 marchés) : le téléphone ne reçoit QUE les prix des marchés qu'il regarde (le marché
   * affiché + ceux de ses trades ouverts), plus tous les marchés à chaque tick. Les autres sont
   * chargés à la demande quand on les choisit (une lecture, ~0,2 s). Les 10 marchés d'origine restent
   * envoyés en entier aux téléphones pas encore à jour (ancien code), rien ne change pour eux.
   */
  var WATCH_MAX = 12;
  /*
   * v2813 — marchés « tièdes » (propriétaire : les nouveaux indices « dormaient » : écran « Connexion
   * au marché », puis la courbe sautait). Cause : depuis l'abonnement par marché, seul le marché affiché
   * recevait ses prix ; un autre marché n'avait AUCUN historique (chargement au clic) ou un historique
   * vieux de plusieurs minutes (courbe figée puis saut vers le présent). Maintenant les marchés visibles
   * dans la barre (et leurs voisins, et celui que le doigt touche) sont chargés à l'avance et restent
   * abonnés : au clic, la courbe est déjà là, vivante, à jour. Ligne directe : le serveur pousse aussi
   * leurs prix (quelques octets par tick) ; lecture de fichiers (secours) : un marché tiède par tour.
   */
  var WARM_MAX = 11;
  var warmIds = [];
  var warmTurn = 0;
  /** Marchés affichés + trades ouverts (« chauds » : lus à chaque tour). */
  function hotIds() {
    var out = [];
    function add(id) {
      if (id && C.ASSETS[id] && out.indexOf(id) < 0 && out.length < WATCH_MAX) out.push(id);
    }
    add(wantedAsset ? canonAssetId(wantedAsset) : 'v100');
    var i;
    for (i = 0; i < trades.length; i++) {
      if (isOpen(trades[i])) add(canonAssetId(trades[i].assetId));
    }
    return out;
  }
  function watchIds() {
    var out = hotIds();
    // v2818 : les voisins du marché regardé (dans l'ordre de la liste) restent aussi en direct.
    var order = Object.keys(C.ASSETS), w = order.indexOf(out[0]), d;
    for (d = 1; d <= 3 && w >= 0; d++) {
      if (order[w + d] && out.indexOf(order[w + d]) < 0 && out.length < WATCH_MAX) out.push(order[w + d]);
      if (w - d >= 0 && out.indexOf(order[w - d]) < 0 && out.length < WATCH_MAX) out.push(order[w - d]);
    }
    var i;
    for (i = 0; i < warmIds.length && out.length < WATCH_MAX; i++) {
      if (C.ASSETS[warmIds[i]] && out.indexOf(warmIds[i]) < 0) out.push(warmIds[i]);
    }
    return out;
  }
  /** Prix d'un marché présents et à jour (moins de 3 s de retard). */
  function feedFresh(id) {
    var f = feeds[id];
    return !!(f && f.loaded && Date.now() - tickToLocal(f.last) <= 3000);
  }
  /* v2818 : préchargement discret de TOUS les marchés (1 minute de prix chacun, 12 par requête, une requête toutes les
     1,5 s après l'ouverture) : quand on touche un indice, sa courbe est déjà là ; seul le dernier morceau manquant
     est demandé. Léger : ~40 Ko au total, une seule fois. */
  var prefetchDone = false;
  function prefetchAll() {
    if (prefetchDone) return;
    prefetchDone = true;
    var ids = Object.keys(C.ASSETS).filter(function (id) { var f = feeds[id]; return !f || !f.loaded; });
    var k = 0;
    function next() {
      if (k >= ids.length) return;
      if (document.hidden) { setTimeout(next, 3000); return; }
      var chunk = ids.slice(k, k + 12);
      k += 12;
      getJson('feed.php?all=1&hist=240&ids=' + chunk.join(',')).then(function (j) {
        if (j && j.ok && j.assets) {
          Object.keys(j.assets).forEach(function (id) {
            if (!C.ASSETS[id]) return;
            var f = feedOf(id);
            if (f.loaded) return;
            var a = j.assets[id];
            mergeTicks(id, a.first, unpack(a));
          });
        }
        setTimeout(next, 1500);
      }, function () { setTimeout(next, 4000); });
    }
    setTimeout(next, 2500);
  }
  var watchKey = '';
  /** Le marché regardé a changé : on prévient la ligne directe et on charge ce qui manque. */
  function syncWatch() {
    var ids = watchIds();
    var key = ids.join(',');
    if (key === watchKey) return;
    watchKey = key;
    if (direct.ws && direct.ws.readyState === 1) {
      try { direct.ws.send(JSON.stringify({ sub: ids })); } catch (eSub) { /* ignore */ }
    }
    var i;
    for (i = 0; i < ids.length; i++) {
      if (!feedFresh(ids[i])) { pollAll(); return; }
    }
  }

  /* —— Flux de prix —— */
  function feedOf(id) {
    if (!feeds[id]) {
      feeds[id] = { first: 0, ticks: [], last: -1, shown: -1, loading: false, loaded: false, busy: false, failAt: 0 };
    }
    return feeds[id];
  }

  /*
   * v3634 (propriétaire : « 1 à 2 fois par jour la courbe bloque ») : une requête de prix sur un réseau mobile qui
   * décroche peut rester « en attente » plusieurs minutes sans jamais répondre ni échouer. Pendant ce temps la lecture
   * restait marquée « occupée » et la courbe ne bougeait plus jusqu'au rechargement. Maintenant chaque requête de prix
   * est abandonnée au bout de quelques secondes et la suivante repart toute seule.
   */
  function fetchT(url, opt, ms) {
    var ctl = null;
    try { ctl = typeof AbortController !== 'undefined' ? new AbortController() : null; } catch (eA) { ctl = null; }
    var o = {};
    var k;
    for (k in opt) if (Object.prototype.hasOwnProperty.call(opt, k)) o[k] = opt[k];
    if (ctl) o.signal = ctl.signal;
    return new Promise(function (resolve, reject) {
      var over = false;
      var tm = setTimeout(function () { over = true; try { if (ctl) ctl.abort(); } catch (eB) { /* ignore */ } reject(new Error('timeout')); }, ms);
      fetch(url, o).then(function (r) {
        if (over) return;
        // le corps aussi peut rester bloqué : même délai
        r.json().then(function (j) { if (!over) { clearTimeout(tm); resolve({ ok: r.ok, json: j }); } },
          function (e) { if (!over) { clearTimeout(tm); resolve({ ok: r.ok, json: null }); } });
      }, function (e) { if (!over) { clearTimeout(tm); reject(e); } });
    });
  }

  function getJson(url) {
    var t0 = Date.now();
    return fetchT(url, { cache: 'no-store', credentials: 'same-origin' }, 9000).then(function (res) {
      var j = res.json;
      var t1 = Date.now();
      if (j && j.serverMs) noteServerTime(j.serverMs, t0, t1);
      return j;
    });
  }

  /*
   * Mémoire de secours : la courbe (6 dernières minutes des 10 actifs) est gardée dans
   * l'onglet quand on le quitte (téléphone verrouillé, autre appli, F5). Au retour, elle
   * s'affiche tout de suite, figée à l'instant du départ, puis passe au direct dès que les
   * nouveaux prix arrivent — jamais de « Connexion au marché » ni de long trait droit.
   */
  var SNAP_KEY = 'oro_feed_snap_v1';
  var SNAP_MAX_AGE = 15 * 60 * 1000;

  function saveSnapshot() {
    try {
      var out = { at: Date.now(), offset: clock.offset, feeds: {} };
      Object.keys(feeds).forEach(function (id) {
        var f = feeds[id];
        if (!f || !f.loaded || !f.ticks.length) return;
        var n = Math.min(f.ticks.length, BOOT_TICKS);
        out.feeds[id] = { first: f.last - n + 1, c: f.ticks.slice(-n) };
      });
      sessionStorage.setItem(SNAP_KEY, JSON.stringify(out));
    } catch (eSnap) { /* stockage plein ou interdit : pas grave */ }
  }

  function restoreSnapshot() {
    try {
      var raw = sessionStorage.getItem(SNAP_KEY);
      if (!raw) return;
      var s = JSON.parse(raw);
      if (!s || !s.feeds || !(Date.now() - Number(s.at) < SNAP_MAX_AGE)) return;
      clock.offset = Number(s.offset) || 0;
      Object.keys(s.feeds).forEach(function (id) {
        if (!C.ASSETS[id] || !s.feeds[id] || !Array.isArray(s.feeds[id].c)) return;
        mergeTicks(id, s.feeds[id].first, s.feeds[id].c);
      });
    } catch (eRestore) { /* mémoire illisible : on attend simplement le serveur */ }
  }

  /** Retard d'affichage à appliquer quand les prix ne sont pas encore à jour (retour de veille). */
  function feedLagMs(id) {
    var f = feeds[id];
    if (!f || !f.loaded) return 0;
    var behind = Date.now() - tickToLocal(f.last);
    return behind > 1200 ? behind : 0;
  }

  /** Ajoute une tranche [first..] de ticks au flux d'un actif (historique ou nouveautés). */
  function mergeTicks(id, first, list) {
    var f = feedOf(id);
    first = Number(first);
    if (!Array.isArray(list) || !list.length || !isFinite(first)) return;
    var vals = list.map(Number);
    var end = first + vals.length - 1;
    if (!f.loaded || first > f.last + 1 || end < f.first) {
      // Premier chargement, ou trou (onglet endormi) : on repart de cette tranche.
      f.first = first;
      f.ticks = vals;
      f.last = end;
      f.loaded = true;
      // v2336 : après un trou, seul le court historique reste → on redemandera le long (zoom arrière).
      f.full = false;
      rebuildBuffer(id);
      return;
    }
    if (first < f.first) {
      // Historique plus long reçu (zoom arrière) : on le colle devant.
      var before = vals.slice(0, f.first - first);
      f.ticks = before.concat(f.ticks);
      f.first = first;
      rebuildBuffer(id);
    }
    var i;
    for (i = 0; i < vals.length; i++) {
      var tick = first + i;
      if (tick <= f.last) continue;
      f.ticks.push(vals[i]);
      f.last = tick;
    }
    var extra = f.ticks.length - (HIST_TICKS + 400);
    if (extra > 0) {
      f.ticks.splice(0, extra);
      f.first += extra;
    }
  }

  /** Historique long d'un actif (quand on le regarde), en tâche de fond. */
  function loadHistory(id) {
    var f = feedOf(id);
    if (f.loading || f.full) return;
    if (f.failAt && Date.now() - f.failAt < 2500) return;
    f.loading = true;
    getJson('feed.php?a=' + encodeURIComponent(id) + '&hist=' + HIST_TICKS).then(function (j) {
      f.loading = false;
      if (!j || !j.ok || !Array.isArray(j.c) || !j.c.length) {
        f.failAt = Date.now();
        return;
      }
      f.full = true;
      mergeTicks(id, j.first, j.c);
    }, function () {
      f.loading = false;
      f.failAt = Date.now();
    });
  }

  /** Tranche reçue du serveur → liste de prix (format compressé « p0 + écarts » ou brut). */
  function unpack(a) {
    if (!a) return [];
    if (Array.isArray(a.c)) return a.c;
    if (!Array.isArray(a.d)) return [];
    var out = [Number(a.p0)];
    var v = Number(a.p0);
    var i;
    for (i = 0; i < a.d.length; i++) {
      v += Number(a.d[i]);
      out.push(v);
    }
    return out;
  }

  /**
   * Resynchronisation complète (démarrage, trou après une veille) : une requête pour les
   * 10 actifs, 6 minutes d'historique chacun (ou juste ce qui manque).
   */
  var allBusy = false;
  var allFailAt = 0;
  function pollAll() {
    if (allBusy) return;
    if (allFailAt && Date.now() - allFailAt < 2000) return;
    var ids = watchIds();
    // Marché affiché pas encore reçu : on le demande SEUL (réponse plus courte, courbe plus vite) ;
    // les marchés tièdes suivent à la demande suivante.
    var hot = hotIds();
    var hk;
    for (hk = 0; hk < hot.length; hk++) {
      if (!feedOf(hot[hk]).loaded) { ids = hot; break; }
    }
    var parts = [];
    var i;
    for (i = 0; i < ids.length; i++) {
      var f = feedOf(ids[i]);
      if (f.loaded) parts.push(ids[i] + '.' + f.last);
    }
    allBusy = true;
    // ids = seulement les marchés regardés (55 marchés : on ne charge plus tout au démarrage).
    getJson('feed.php?all=1&hist=' + BOOT_TICKS + '&ids=' + ids.join(',') + (parts.length ? '&s=' + parts.join(',') : '')).then(function (j) {
      allBusy = false;
      if (!j || !j.ok || !j.assets) {
        allFailAt = Date.now();
        return;
      }
      Object.keys(j.assets).forEach(function (id) {
        if (!C.ASSETS[id]) return;
        var a = j.assets[id];
        mergeTicks(id, a.first, unpack(a));
      });
      // Marchés tièdes encore absents ou en retard : on les complète tout de suite (une seule demande).
      var rest = watchIds();
      var rk;
      for (rk = 0; rk < rest.length; rk++) {
        // (seulement ceux qui n'étaient pas dans cette demande : jamais de boucle sur un marché absent)
        if (ids.indexOf(rest[rk]) < 0 && !feedFresh(rest[rk])) { setTimeout(pollAll, 60); break; }
      }
    }, function () {
      allBusy = false;
      allFailAt = Date.now();
    });
  }

  /** Applique le « direct partagé ». Retourne false s'il manque des prix (→ resynchro). */
  function applyLive(j, fromDirect) {
    if (!j || !j.ok || !j.assets) return false;
    // Le serveur annonce une ligne directe (moteur VPS) : le téléphone peut s'y brancher.
    if (j.direct === 1) direct.allowed = true;
    var complete = true;
    Object.keys(j.assets).forEach(function (id) {
      if (!C.ASSETS[id]) return;
      var a = j.assets[id];
      var f = feedOf(id);
      if (!f.loaded || Number(a.first) > f.last + 1) {
        complete = false;
        return;
      }
      mergeTicks(id, a.first, unpack(a));
    });
    var ref = feeds[Object.keys(j.assets)[0]];
    // v2344 : ligne directe ouverte → seuls SES prix règlent le retard d'affichage (une copie du fichier des prix
    // gardée par Cloudflare peut avoir 1 s de retard et bloquait le réglage vers le haut).
    var directOpen = !!(direct.ws && direct.ws.readyState === 1);
    if (complete && ref && ref.loaded && (fromDirect || !directOpen)) noteArrival(ref.last);
    return complete;
  }

  /**
   * Rafraîchissement normal : tout le monde lit le MÊME petit fichier statique
   * (feedcache/live.json, servi sans PHP). S'il date un peu, on demande à PHP de le refaire.
   * Ainsi la charge serveur ne dépend plus du nombre de visiteurs.
   */
  var liveBusy = false;
  /*
   * Un petit fichier par marché (feedcache/a/<id>.js, mêmes 40 derniers prix et même forme que
   * live.js) : on ne lit que les marchés regardés. Réponses réunies en une seule, comme live.js.
   */
  function liveFiles(ids) {
    var q = Math.floor((Date.now() + (clock.ready ? clock.offset : 0)) / 250);
    return Promise.all(ids.map(function (id) {
      return livePick('feedcache/a/' + id + '.js?t=' + q, 'feedcache/a/' + id + '.js?r=' + Date.now());
    })).then(function (list) {
      var j = null;
      var i;
      for (i = 0; i < list.length; i++) {
        var one = list[i];
        if (!one || !one.ok || !one.assets || !one.assets[ids[i]]) return null;
        if (!j) j = { ok: true, tickMs: one.tickMs, direct: one.direct, at: one.at, rp: one.rp, assets: {} };
        j.at = Math.min(Number(j.at) || 0, Number(one.at) || 0);
        if (one.direct === 1) j.direct = 1;
        j.assets[ids[i]] = one.assets[ids[i]];
      }
      return j;
    });
  }
  function pollLive() {
    if (liveBusy || allBusy) return;
    // Marchés chauds à chaque tour ; un seul marché tiède par tour, à tour de rôle (sa copie a 10 s de
    // prix : chacun reste à jour sans multiplier les lectures).
    var ids = hotIds();
    var wl = watchIds().filter(function (id) { return ids.indexOf(id) < 0; });
    if (wl.length) ids.push(wl[(warmTurn++) % wl.length]);
    var i;
    for (i = 0; i < ids.length; i++) {
      if (!feedOf(ids[i]).loaded) { pollAll(); return; }
    }
    liveBusy = true;
    var done = function () { liveBusy = false; };
    // Adresse différente toutes les 250 ms : Cloudflare peut servir la même copie à tous
    // les joueurs de ce quart de seconde (pas d'en-tête no-cache qui l'en empêcherait).
    liveFiles(ids).then(function (j) {
      // Fichiers par marché absents (serveur pas encore à jour) : lecture complète par PHP.
      if (!j) { pollAll(); done(); return; }
      var serverNow = Date.now() + clock.offset;
      var age = j && j.at ? serverNow - Number(j.at) : Infinity;
      if (j && j.ok && !applyLive(j)) {
        // Il manque des prix (retour de veille, connexion lente) : resynchro complète.
        pollAll();
        done();
        return;
      }
      // Moteur de diffusion (feed.php) : fichier refait 4 fois/s ; jusqu'à 700 ms c'est frais.
      if (age < 700) {
        done();
        return;
      }
      // Fichier un peu ancien : on demande à PHP de le refaire, avec la probabilité « rp »
      // que le serveur calcule selon le nombre de joueurs (seul sur le site : toujours, donc
      // courbe fluide ; 1 000 joueurs : quelques-uns seulement, donc serveur tranquille).
      // Avant : 15 % puis 50 %… → trous d'environ 1 s puis rattrapage en « tic-tic ».
      var rp = j && isFinite(Number(j.rp)) ? Math.max(0.002, Math.min(1, Number(j.rp))) : 1;
      // Moteur de diffusion en relais : on ne relance le serveur que s'il est vraiment arrêté
      // (plus de 3 s de retard). Avant (1 s), des centaines de relances le surchargeaient.
      if (age < 3000) {
        done();
        return;
      }
      return getJson('feed.php?live=1').then(function (j2) {
        // live=1 ne contient que les 10 marchés d'origine : les autres marchés regardés passent par all=1.
        var miss = !applyLive(j2) || !j2 || !j2.assets || ids.some(function (id) { return !j2.assets[id]; });
        if (miss) pollAll();
        done();
      });
    }).then(done, function () {
      done();
      pollAll();
    });
  }
  /*
   * Lecture des prix en direct : d'abord la copie Cloudflare (live.js). Mesuré le 2026-10-02 :
   * elle met parfois ~1 s (alors que le serveur répond en 0,3 s) → la courbe attendait puis
   * rattrapait d'un coup (« tic-tic »). Si elle tarde plus de 350 ms (ou échoue), on prend la
   * version directe du même fichier (live.json, refaite 4×/s, mêmes prix) ; la 1re arrivée gagne.
   */
  function livePick(cfUrl, directUrl) {
    return new Promise(function (resolve) {
      var settled = false;
      var directStarted = false;
      var pending = 0;
      function finish(j) {
        if (settled) return;
        if (j) { settled = true; resolve(j); return; }
        if (pending > 0) return;
        if (!directStarted) startDirect();
        else { settled = true; resolve(null); }
      }
      function get(url, opt) {
        pending++;
        fetchT(url, opt, 3500).then(function (res) { return res.ok ? res.json : null; }).then(function (j) {
          pending--;
          finish(j && j.ok ? j : null);
        }, function () {
          pending--;
          finish(null);
        });
      }
      function startDirect() {
        if (directStarted || settled) return;
        directStarted = true;
        get(directUrl || ('feedcache/live.json?r=' + Date.now()), { cache: 'no-store' });
      }
      get(cfUrl, { cache: 'default' });
      setTimeout(startDirect, 350);
    });
  }

  /*
   * Ligne directe (serveur VPS) : le serveur ENVOIE chaque nouveau prix dès qu'il existe
   * (WebSocket /direct), au lieu que chaque téléphone relise le fichier 3 fois par seconde.
   * Mêmes prix (même format que live.json, appliqués par applyLive). Tant que la ligne directe
   * apporte des prix frais, la lecture du fichier se met en pause ; si elle tombe ou se tait,
   * la lecture du fichier reprend toute seule (secours). Hébergement sans ligne directe : après
   * 3 essais ratés, on n'essaie plus pendant 10 minutes (aucune charge en plus).
   */
  var direct = { allowed: false, ws: null, lastAt: 0, fails: 0, everOpen: false, retryAt: 0, timer: 0 };
  function directUrl() {
    var u = '';
    try { u = localStorage.getItem('oro_direct') || ''; } catch (eD) { /* ignore */ }
    // ?s= : marchés regardés (le serveur n'envoie que ceux-là ; ancien serveur : il l'ignore).
    var sub = '?s=' + encodeURIComponent(watchIds().join(','));
    if (/^wss?:\/\/[^\s]+$/.test(u)) return u + (u.indexOf('?') < 0 ? sub : '');
    if (u === 'off') return '';
    if (!/^https?:$/.test(location.protocol)) return '';
    return (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/direct' + sub;
  }
  function directFresh() {
    // 2026-11-26 (propriétaire : « la courbe fait de petits tics en avant / en arrière ») : mesuré sur la ligne directe, le serveur
    // laisse parfois passer 0,5 à 1,1 s sans prix quand il est chargé ; à plus d'1 s, le téléphone se croyait coupé, passait en
    // secours et reculait la courbe d'un pas. Il attend maintenant 2 s avant de passer en secours (affichage seulement : les prix,
    // les gains et les règles du trading ne changent pas).
    return !!(direct.ws && direct.ws.readyState === 1 && Date.now() - direct.lastAt < 2000);
  }
  function directConnect() {
    // v3634 : ligne « ouverte » mais muette depuis 6 s (réseau mobile qui a décroché sans prévenir), ou qui n'arrive
    // pas à s'ouvrir en 8 s : on la ferme et on la rouvre (avant : elle restait coincée jusqu'au rechargement).
    if (direct.ws) {
      var dw = direct.ws, nowD = Date.now();
      var mute = dw.readyState === 1 && nowD - Math.max(direct.lastAt, direct.openAt || 0) > 6000;
      var stuck = dw.readyState === 0 && nowD - (direct.startAt || nowD) > 8000;
      if (!mute && !stuck) return;
      direct.ws = null;
      try { dw.close(); } catch (eM) { /* ignore */ }
      direct.retryAt = 0;
    }
    if (document.hidden || typeof WebSocket === 'undefined') return;
    var forced = '';
    try { forced = localStorage.getItem('oro_direct') || ''; } catch (eF) { /* ignore */ }
    if (!direct.allowed && !/^wss?:/.test(forced)) return;
    if (Date.now() < direct.retryAt) return;
    var url = directUrl();
    if (!url) return;
    var ws;
    try { ws = new WebSocket(url); } catch (eW) { direct.fails++; return; }
    direct.ws = ws;
    direct.startAt = Date.now();
    watchKey = watchIds().join(',');
    ws.onopen = function () {
      direct.openAt = Date.now();
      direct.fails = 0;
      direct.everOpen = true;
      // Le marché a pu changer pendant l'ouverture : on redit la liste.
      try { ws.send(JSON.stringify({ sub: watchIds() })); } catch (eS0) { /* ignore */ }
    };
    ws.onmessage = function (ev) {
      var j = null;
      try { j = JSON.parse(ev.data); } catch (eJ) { return; }
      if (!j || !j.ok) return;
      direct.lastAt = Date.now();
      // Il manque des prix (le premier message, ou un retour de veille) : resynchro complète.
      if (!applyLive(j, true)) pollAll();
    };
    ws.onclose = ws.onerror = function () {
      if (direct.ws !== ws) return;
      direct.ws = null;
      try { ws.close(); } catch (eC) { /* ignore */ }
      direct.fails++;
      // Jamais ouverte après 3 essais : pas de ligne directe ici → on réessaie dans 10 min.
      // Déjà ouverte avant (coupure réseau, redémarrage) : on réessaie vite (1 s, 2 s, 4 s… 30 s).
      var wait = !direct.everOpen && direct.fails >= 3 ? 600000 : Math.min(30000, 1000 * Math.pow(2, Math.min(5, direct.fails - 1)));
      direct.retryAt = Date.now() + wait;
    };
  }
  function directStop() {
    if (!direct.ws) return;
    var ws = direct.ws;
    direct.ws = null;
    try { ws.close(); } catch (eS) { /* ignore */ }
  }
  document.addEventListener('visibilitychange', function () {
    // Page cachée : on ferme la ligne (rien à afficher, serveur soulagé) ; elle revient au retour.
    if (document.hidden) directStop();
    else { direct.retryAt = 0; directConnect(); }
  });

  function priceAtTick(id, tick) {
    var f = feeds[id];
    if (!f || !f.loaded || tick < f.first || tick > f.last) return NaN;
    return f.ticks[tick - f.first];
  }

  /* Signal de présence toutes les 20 s (page visible) : numéro anonyme de l'appareil, gardé
     sur l'appareil. Compte les connectés et visiteurs (admin) et garde le moteur des prix actif. */
  var hbTimer = null;
  function heartbeat() {
    if (document.hidden) return;
    var vid = '';
    try { vid = localStorage.getItem('oro_vid') || ''; } catch (eV) { /* ignore */ }
    if (!/^[a-f0-9]{16,32}$/.test(vid)) {
      vid = '';
      for (var q = 0; q < 24; q++) vid += Math.floor(Math.random() * 16).toString(16);
      try { localStorage.setItem('oro_vid', vid); } catch (eV2) { /* ignore */ }
    }
    var adm = '';
    try { if (localStorage.getItem('oro_admin_dev') === '1') adm = '&a=1'; } catch (eA) { /* ignore */ }
    try { fetch('feed.php?hb=1&v=' + vid + adm, { cache: 'no-store' }).catch(function () { /* ignore */ }); } catch (eH) { /* ignore */ }
  }
  function startHeartbeat() {
    if (hbTimer) return;
    heartbeat();
    hbTimer = setInterval(heartbeat, 20000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) heartbeat(); });
  }

  function startPolling() {
    startHeartbeat();
    if (pollTimer) return;
    pollAll();
    prefetchAll();
    pollTimer = setInterval(function () {
      if (document.hidden) return;
      syncWatch();
      directConnect();
      // Ligne directe active et fraîche : pas besoin de relire le fichier.
      if (!directFresh()) { if (!window.__oroFeedSec) { window.__oroFeedSec = 1; window.__oroFeedSecN = (window.__oroFeedSecN | 0) + 1; } pollLive(); } else window.__oroFeedSec = 0; // 2026-12-01 : compté pour la boîte noire (rien d'autre ne change)
      if (wantedAsset && feeds[wantedAsset] && feeds[wantedAsset].loaded) loadHistory(wantedAsset);
      // v2850 (propriétaire : « la courbe dort puis saute ») : GARDE-FOU. Si les prix de l'indice affiché ont plus de
      // 2,5 s de retard (réseau mobile lent, coupure, retour de veille), on redemande tout de suite l'historique
      // complet (même requête qu'au démarrage) au lieu d'attendre : la courbe reprend sans trou ni saut.
      if (wantedAsset && feedLagMs(canonAssetId(wantedAsset)) > 2000 && Date.now() - stallAt > 2000) { stallAt = Date.now(); allFailAt = 0; window.__oroFeedStallN = (window.__oroFeedStallN | 0) + 1; pollAll(); }
    }, POLL_MS);
  }

  /* —— Tampon graphique (même format qu'avant : bougies 1 s) —— */
  function emptyBuffer(asset) {
    var p = Number(asset.basePrice) || 1000;
    return {
      prices: [],
      candles: [],
      price: p,
      forming: { o: p, h: p, l: p, c: p, t: Math.floor(Date.now() / CANDLE_MS) * CANDLE_MS },
      bucket: 0,
      lastMs: Date.now(),
      rev: 1,
      waiting: true
    };
  }

  function bindGlobalBuffers() {
    window.assetBuffers = window.assetBuffers || {};
    window.ASSET_BUFFERS = window.assetBuffers;
    window.assetsHistory = window.assetsHistory || {};
  }

  function publishBuffer(id, buf) {
    bindGlobalBuffers();
    window.assetBuffers[id] = buf;
    window.ASSET_BUFFERS[id] = buf;
    window.assetsHistory[id] = buf.prices;
  }

  function spikeFlag(id, o, c) {
    return false; // plus aucun actif à pics (AZAZEL = flux régulier)
    return Math.abs(c - o) > o * 0.003;
  }

  function candleFromTicks(id, f, k, upTo) {
    var t0 = k * TICKS_PER_CANDLE;
    var o = NaN;
    var h = -Infinity;
    var l = Infinity;
    var c = NaN;
    var t;
    for (t = t0; t < t0 + TICKS_PER_CANDLE && t <= upTo; t++) {
      var v = priceAtTick(id, t);
      if (!(v > 0)) continue;
      var p = v / 100;
      if (!isFinite(o)) {
        // Ouverture = clôture précédente : bougies jointives, comme avant.
        var prev = priceAtTick(id, t0 - 1);
        o = prev > 0 ? prev / 100 : p;
        h = Math.max(h, o);
        l = Math.min(l, o);
      }
      if (p > h) h = p;
      if (p < l) l = p;
      c = p;
    }
    if (!isFinite(o)) return null;
    var spike = spikeFlag(id, o, c);
    return { o: o, h: h, l: l, c: c, t: tickToLocal(t0), tk: t0, _spike: spike, _boom: spike && id === 'boomspike' };
  }

  /** Tick le plus récent qu'on a le droit d'afficher à l'instant `nowMs`. */
  function visibleTick(f, nowMs) {
    var t = Math.floor((nowMs + clock.offset - dispDelay) / TICK_MS);
    if (t > f.last) t = f.last;
    if (t < f.first) t = f.first;
    // La courbe affichée ne recule JAMAIS : l'heure serveur estimée se corrige sans arrêt de
    // quelques millisecondes (réseau chargé), ce qui faisait reculer d'un prix puis repartir
    // (« deux tics derrière, devant »). Seul un gros écart (retour de veille, resynchro) repart.
    if (f.shown != null && t < f.shown && f.shown - t < 20 && f.shown <= f.last) t = f.shown;
    f.shown = t;
    return t;
  }

  function rebuildBuffer(id) {
    var asset = C.ASSETS[id];
    var f = feeds[id];
    if (!asset || !f || !f.loaded) return;
    var buf = emptyBuffer(asset);
    buf.waiting = false;
    var upTo = visibleTick(f, Date.now());
    var lastK = Math.floor(upTo / TICKS_PER_CANDLE);
    var firstK = Math.max(Math.ceil(f.first / TICKS_PER_CANDLE), lastK - HISTORY_N);
    var k;
    for (k = firstK; k < lastK; k++) {
      var cd = candleFromTicks(id, f, k, upTo);
      if (!cd) continue;
      buf.candles.push(cd);
      buf.prices.push(cd.c);
    }
    var forming = candleFromTicks(id, f, lastK, upTo);
    if (forming) buf.forming = forming;
    buf.price = (priceAtTick(id, upTo) || 0) / 100 || buf.forming.c;
    buf.bucket = lastK;
    buf.lastTick = upTo;
    buf.lastMs = Date.now();
    var old = window.assetBuffers && window.assetBuffers[id];
    buf.rev = ((old && old.rev) || 0) + 1;
    publishBuffer(id, buf);
  }

  /** Avance le tampon jusqu'au tick visible (appelé à chaque image du graphique). */
  function advanceBuffer(id, nowMs) {
    bindGlobalBuffers();
    var asset = C.ASSETS[id];
    var f = feedOf(id);
    var buf = window.assetBuffers[id];
    if (!f.loaded) {
      startPolling();
      if (!buf) {
        buf = emptyBuffer(asset);
        publishBuffer(id, buf);
      }
      return buf;
    }
    if (!buf || buf.waiting || buf.lastTick == null) {
      rebuildBuffer(id);
      return window.assetBuffers[id];
    }
    var upTo = visibleTick(f, nowMs || Date.now());
    if (upTo === buf.lastTick) return buf;
    if (upTo < buf.lastTick || upTo - buf.lastTick > 40) {
      rebuildBuffer(id);
      return window.assetBuffers[id];
    }
    var t;
    for (t = buf.lastTick + 1; t <= upTo; t++) {
      var k = Math.floor(t / TICKS_PER_CANDLE);
      if (k !== buf.bucket) {
        var done = candleFromTicks(id, f, buf.bucket, t - 1);
        if (done) {
          buf.candles.push(done);
          buf.prices.push(done.c);
          if (buf.candles.length > HISTORY_N) buf.candles.shift();
          if (buf.prices.length > HISTORY_N) buf.prices.shift();
        }
        buf.bucket = k;
      }
    }
    var forming = candleFromTicks(id, f, buf.bucket, upTo);
    if (forming) buf.forming = forming;
    var v = priceAtTick(id, upTo);
    if (v > 0) buf.price = v / 100;
    buf.lastTick = upTo;
    buf.lastMs = nowMs || Date.now();
    buf.rev = (buf.rev || 0) + 1;
    publishBuffer(id, buf);
    return buf;
  }

  function publishAssetState(assetId, market) {
    window.assetsState = window.assetsState || {};
    var st = window.assetsState[assetId];
    if (!st) {
      st = { viewMin: 0, viewMax: 0, lockMin: 0, lockMax: 0, lockUntil: 0 };
      window.assetsState[assetId] = st;
    }
    var src = market.candles || [];
    var min = Infinity;
    var max = -Infinity;
    var i;
    for (i = Math.max(0, src.length - 120); i < src.length; i++) {
      if (src[i].l < min) min = src[i].l;
      if (src[i].h > max) max = src[i].h;
    }
    if (!isFinite(min)) {
      min = market.price;
      max = market.price;
    }
    st.candles = src;
    st.min = min;
    st.max = max;
    st.lastPrice = market.price;
    st.at = Date.now();
  }

  function syncMarket(market, id, nowMs) {
    var buf = advanceBuffer(id, nowMs);
    market.price = buf.price;
    market.candle = buf.forming;
    market.ticksInCandle = 0;
    market.waiting = !!buf.waiting;
    if (market.rev !== buf.rev) {
      market.rev = buf.rev;
      market.candles = buf.candles;
      market.history = buf.prices;
      publishAssetState(id, market);
    }
    return market;
  }

  function ensureMarkets() {
    var id;
    for (id in C.ASSETS) {
      if (!C.ASSETS.hasOwnProperty(id) || markets[id]) continue;
      var asset = C.ASSETS[id];
      markets[id] = {
        id: id,
        price: asset.basePrice,
        history: [],
        candles: [],
        candle: { o: asset.basePrice, h: asset.basePrice, l: asset.basePrice, c: asset.basePrice },
        ticksInCandle: 0,
        payout: 1.9,
        waiting: true
      };
    }
  }

  function wakeMarket(assetId) {
    var id = canonAssetId(assetId);
    ensureMarkets();
    var changed = wantedAsset !== id;
    wantedAsset = id;
    startPolling();
    // Nouveau marché choisi : ses prix tout de suite (ligne directe + historique).
    if (changed) syncWatch();
    return syncMarket(markets[id], id, Date.now());
  }

  /* —— Trades —— */
  function expiryOf(t) {
    return t.expiryTime || t.expiresAt || 0;
  }

  function isLive(t) {
    return t && !t.settled && t.status === 'open' && Date.now() < expiryOf(t);
  }

  function isOpen(t) {
    return t && !t.settled && (t.status === 'open' || !t.status);
  }

  function openForMode(mode) {
    return trades.filter(function (t) { return isOpen(t) && t.mode === mode; });
  }

  function syncTime(t) {
    var left = (expiryOf(t) - Date.now()) / 1000;
    t.timeLeft = left > 0 ? left : 0;
    return t.timeLeft;
  }

  function currentAccountMode() {
    var u = D6.Store && D6.Store.current ? D6.Store.current() : null;
    return u && u.mode === 'real' ? 'real' : 'demo';
  }

  function publicTrade(t) {
    if (!t) return null;
    syncTime(t);
    return Object.freeze({
      id: t.id,
      assetId: t.assetId,
      side: t.side,
      stake: t.stake,
      duration: t.duration,
      timeLeft: t.timeLeft,
      entryPrice: t.entryPrice,
      openPrice: t.entryPrice,
      barrier: t.barrier,
      payout: t.payout,
      payoutMult: t.payout,
      startedAt: t.startedAt,
      startTime: t.startTime || t.startedAt,
      openedAt: t.startTime || t.startedAt,
      expiryTime: expiryOf(t),
      expiresAt: expiryOf(t),
      expiryAt: expiryOf(t),
      settled: !!t.settled,
      status: t.status || (t.settled ? 'closed' : 'open'),
      mode: t.mode,
      accountType: t.mode,
      confirmed: !!t.serverConfirmed,
      clickOk: t.clickOk !== false
    });
  }

  function persistOpen(user) {
    if (!user) return;
    user.openTrades = trades.filter(isOpen).map(function (t) {
      return {
        id: t.id,
        userId: t.userId,
        assetId: t.assetId,
        side: t.side,
        stake: t.stake,
        payout: t.payout,
        entryPrice: t.entryPrice,
        barrier: t.barrier,
        entryTick: t.entryTick,
        expiryTick: t.expiryTick,
        duration: t.duration,
        startTime: t.startTime,
        startedAt: t.startedAt,
        expiryTime: expiryOf(t),
        expiresAt: expiryOf(t),
        mode: t.mode,
        guest: !!t.guest,
        status: 'open',
        settled: false,
        serverConfirmed: !!t.serverConfirmed
      };
    });
    D6.Store.saveUser(user);
  }

  function balOf(user, mode) {
    if (D6.Store.balanceMode) return D6.Store.balanceMode(user, mode);
    return D6.Store.balanceOf(user);
  }

  function setBal(user, mode, value) {
    // RÉEL : seul le serveur écrit le solde (placeOrder / settleOrder).
    if (mode === 'real') return;
    if (D6.Store.setBalanceMode) D6.Store.setBalanceMode(user, mode, value);
    else {
      var prev = user.mode;
      user.mode = mode;
      D6.Store.setBalance(user, value);
      user.mode = prev;
    }
  }

  function stakeCap(user, stake, mode) {
    mode = mode || user.mode;
    var balance = balOf(user, mode);
    if (mode === 'real') {
      var openSum = 0;
      openForMode('real').forEach(function (t) {
        if (t && !t.serverConfirmed) openSum += Number(t.stake) || 0;
      });
      balance = Math.max(0, (Number(balance) || 0) - openSum);
    }
    if (stake < C.MIN_STAKE) {
      return { ok: false, cap: C.MIN_STAKE, reason: D6.I18N.t('minStake') + ' ' + D6.fmtFCFA(C.MIN_STAKE) };
    }
    if (stake > balance + 0.0001) {
      return { ok: false, cap: balance, reason: D6.I18N.t('insufficient') };
    }
    return { ok: true, cap: balance };
  }

  function clearTradeTimer(id) {
    if (!id || !tradeTimers[id]) return;
    try { clearTimeout(tradeTimers[id]); } catch (eT) { /* ignore */ }
    delete tradeTimers[id];
  }

  function armTradeTimer(trade) {
    if (!trade || !trade.id) return;
    clearTradeTimer(trade.id);
    var wait = expiryOf(trade) - Date.now();
    if (!isFinite(wait)) return;
    tradeTimers[trade.id] = setTimeout(function () {
      delete tradeTimers[trade.id];
      var u = D6.Store && D6.Store.current ? D6.Store.current() : null;
      if (u) api.resolve(u, trade.id);
    }, Math.max(20, wait + 40));
  }

  function removeTrade(user, trade) {
    var idx = trades.indexOf(trade);
    if (idx >= 0) trades.splice(idx, 1);
    clearTradeTimer(trade.id);
    if (D6.Chart && D6.Chart.removeTradeVisual) {
      try { D6.Chart.removeTradeVisual(trade.id); } catch (e0) { /* ignore */ }
    }
    if (!trades.filter(isLive).length) D6.holdRemote = false;
    if (user) persistOpen(user);
  }

  function hasToken() {
    return !!(D6.Api && D6.Api.token && D6.Api.token());
  }

  /** Applique un résultat déjà décidé (serveur, ou flux public pour l'invité démo). */
  function finishTrade(user, trade, verdict, exitPrice, remote) {
    if (trade.settled) return null;
    trade.settled = true;
    var mode = trade.mode === 'real' ? 'real' : 'demo';
    var payout = mode === 'real' ? normalizeOdds(trade.payout) : demoPay(trade.payout); // démo : ×2,10 (comme le serveur)
    var stake = Number(trade.stake) || 0;
    var won = verdict === 'won';
    var voided = verdict === 'void';
    var payoutAmount = voided ? stake : (won ? round2(stake * payout) : 0);
    var net = voided ? 0 : (won ? round2(payoutAmount - stake) : -stake);
    var short = (C.ASSETS[trade.assetId] && C.ASSETS[trade.assetId].short) || trade.assetId;

    if (payoutAmount > 0) setBal(user, mode, balOf(user, mode) + payoutAmount);
    if (voided) {
      D6.Store.addTransaction(user, { type: 'void', amount: stake, mode: mode, note: (D6.I18N && D6.I18N.t ? D6.I18N.t('m_tieNote') : 'Tie — stake returned') + ' ' + short });
    } else if (won) {
      user.wins = (user.wins || 0) + 1;
      user.consecutiveWins = (user.consecutiveWins || 0) + 1;
      user.consecutiveLosses = 0;
      user.lastLost = false;
      D6.Store.addTransaction(user, { type: 'win', amount: payoutAmount, mode: mode, note: 'Position gagnante ' + short });
    } else {
      user.consecutiveLosses = (user.consecutiveLosses || 0) + 1;
      user.consecutiveWins = 0;
      user.lastLost = true;
      D6.Store.addTransaction(user, { type: 'loss', amount: -stake, mode: mode, note: (D6.I18N && D6.I18N.t ? D6.I18N.t('m_expiredNote') : 'Position expired') + ' ' + short });
    }
    var status = voided ? 'void' : (won ? 'won' : 'lost');
    trade.status = status;
    trade.exitPrice = exitPrice;
    user.lastStake = stake;
    user.trades = (user.trades || 0) + 1;
    if (mode === 'real') user.realTrades = (user.realTrades || 0) + 1;
    else user.demoTrades = (user.demoTrades || 0) + 1;
    user.recentResults = Array.isArray(user.recentResults) ? user.recentResults : [];
    user.recentResults.unshift({ won: won, mode: mode, voided: voided, payout: payout });
    if (user.recentResults.length > 30) user.recentResults.length = 30;

    var position = {
      id: trade.id,
      at: D6.nowIso(),
      clock: D6.clock(),
      assetId: trade.assetId,
      assetName: short,
      side: trade.side,
      stake: stake,
      payout: payout,
      entryPrice: trade.entryPrice,
      barrier: trade.barrier,
      duration: trade.duration,
      exitPrice: exitPrice,
      closePrice: exitPrice,
      won: won,
      voided: voided,
      status: status,
      net: net,
      mode: mode,
      accountType: mode
    };
    D6.Store.addPosition(user, position);
    removeTrade(user, trade);
    try {
      document.dispatchEvent(new CustomEvent('orolado-trade-settled', {
        detail: { isWin: won, voided: voided, payout: payoutAmount, net: net, tradeId: trade.id }
      }));
    } catch (e) { /* ignore */ }
    var res = {
      trade: publicTrade(trade),
      position: position,
      won: won,
      voided: voided,
      net: net,
      exitPrice: exitPrice,
      closePrice: exitPrice,
      status: status,
      remote: remote || null
    };
    if (typeof api.onSettled === 'function') {
      try { api.onSettled(res); } catch (eS) { /* ignore */ }
    }
    return res;
  }

  /** Invité démo : le résultat se lit dans le flux public, au tick d'expiration. */
  // 2026-11-28 (propriétaire) — DÉMO FACILE en TEST, seulement sur les téléphones du propriétaire : ouvrir une fois
  // orolado.com/?demotest=1 (?demotest=0 pour arrêter). Retour démo ≈ 130 % (même règle que trade_lib.php
  // orolado_trade_demo_easy) ; payout affiché inchangé ; réel jamais touché ; les autres téléphones jouent normalement.
  try { if (/[?&]demotest=1\b/.test(location.search)) localStorage.setItem('oro_demo_easy', '1'); if (/[?&]demotest=0\b/.test(location.search)) localStorage.removeItem('oro_demo_easy'); } catch (eDe) { /* ignore */ }
  function demoEasyOn() { return false; } // 2026-11-28 (propriétaire, soir) : démo facile mise de côté (démo normale)
  var EASY_P = { '1.9': 0.50, '5': 0.18, '10': 0.09, '50': 0.018 };
  function easyVerdict(trade, verdict) {
    if (verdict !== 'lost' || trade.mode === 'real' || !demoEasyOn()) return verdict;
    var m = normalizeOdds(trade.payout), p = EASY_P[String(m)];
    if (!p) return verdict;
    var want = Math.min(0.95, 1.30 / m), flip = (want - p) / (1 - p);
    var h = 2166136261, sid = String(trade.id || '');
    for (var i = 0; i < sid.length; i++) { h ^= sid.charCodeAt(i); h = Math.imul(h, 16777619) >>> 0; }
    return (h / 4294967295) < flip ? 'won' : verdict;
  }
  D6.demoEasyOn = demoEasyOn;
  function settleGuest(user, trade, tries) {
    var local = priceAtTick(trade.assetId, trade.expiryTick);
    function apply(cents) {
      if (!(cents > 0)) {
        finishTrade(user, trade, 'void', trade.entryPrice, null);
        return;
      }
      finishTrade(user, trade, easyVerdict(trade, verdictOf(trade.side, cents, trade.barrierCents)), cents / 100, null);
    }
    if (local > 0) {
      apply(local);
      return;
    }
    getJson('feed.php?a=' + encodeURIComponent(trade.assetId) + '&at=' + trade.expiryTick).then(function (j) {
      if (j && j.ok && j.pending) {
        if (tries > 20) { apply(0); return; }
        setTimeout(function () { settleGuest(user, trade, tries + 1); }, 300);
        return;
      }
      apply(j && j.ok ? Number(j.c) : 0);
    }, function () {
      if (tries > 20) { apply(0); return; }
      setTimeout(function () { settleGuest(user, trade, tries + 1); }, 800);
    }).then(function () { delete settling[trade.id]; }, function () { delete settling[trade.id]; });
  }

  /** Compte connecté (démo ou réel) : seul le serveur règle. */
  function settleRemote(user, trade, tries) {
    D6.Api.post('settleOrder', { orderId: trade.id, mode: trade.mode }, 20000).then(function (remote) {
      delete settling[trade.id];
      if (remote && remote.ok && remote.order) {
        var o = remote.order;
        var verdict = o.status === 'won' || o.status === 'lost' || o.status === 'void' ? o.status : (o.won ? 'won' : 'lost');
        if (o.barrier != null) trade.barrier = Number(o.barrier);
        finishTrade(user, trade, verdict, o.exitPrice != null ? Number(o.exitPrice) : null, remote);
        return;
      }
      if (remote && remote.ok === false && !remote.pending && /introuvable/i.test(String(remote.reason || ''))) {
        // Ordre refusé/jamais enregistré : aucune mise n'a été prise côté serveur.
        if (!trade.serverConfirmed && trade.mode !== 'real') setBal(user, trade.mode, balOf(user, trade.mode) + (Number(trade.stake) || 0));
        trade.settled = true;
        removeTrade(user, trade);
        return;
      }
      var wait = remote && remote.retryMs ? Math.min(5000, Math.max(250, Number(remote.retryMs))) : 1200;
      if (tries < 40) {
        setTimeout(function () { api.resolve(user, trade.id, tries + 1); }, wait);
      }
    }, function () {
      delete settling[trade.id];
      if (tries < 40) setTimeout(function () { api.resolve(user, trade.id, tries + 1); }, 1500);
    });
  }

  var api = {
    markets: markets,
    payoutLive: payoutLive,
    payOf: payOf,
    onExpire: null,
    onSettled: null,

    getMarket: function (id) {
      return wakeMarket(id);
    },

    getBuffer: function (id) {
      bindGlobalBuffers();
      id = canonAssetId(id);
      wakeMarket(id);
      return window.ASSET_BUFFERS[id] || null;
    },

    preloadAll: function () {
      ensureMarkets();
    },

    /**
     * Marchés à garder prêts (barre des marchés : ceux qu'on voit, leurs voisins, celui sous le doigt),
     * du plus probable au moins probable. Leurs prix sont chargés et suivis en fond : au clic, la courbe
     * s'affiche aussitôt, vivante (aucun écran de chargement, aucun saut).
     */
    warm: function (ids) {
      if (!Array.isArray(ids)) return;
      var out = [];
      ids.forEach(function (id) {
        var c = C.ASSETS[id] ? id : '';
        if (c && out.indexOf(c) < 0 && out.length < WARM_MAX) out.push(c);
      });
      if (out.join(',') === warmIds.join(',')) return;
      warmIds = out;
      ensureMarkets();
      if (pollTimer) syncWatch();
    },

    /** Retard à appliquer à l'axe du temps (courbe figée proprement en attendant le direct). */
    lagMs: function (id) {
      return feedLagMs(canonAssetId(id));
    },

    /** Courbe prête (écran de chargement) : prix de l'actif affiché reçus et à jour (aucun rattrapage en cours). */
    feedReady: function () {
      var f = wantedAsset ? feeds[canonAssetId(wantedAsset)] : null;
      if (!f || !f.loaded) return false;
      return (Date.now() - tickToLocal(f.last)) <= 1200;
    },

    /**
     * 2026-10-20 (propriétaire : « simulations qui dorment ») : prix de ce marché reçus JUSQU'À MAINTENANT (au plus
     * ~2 prix de retard, comme en direct normal). Le graphique attend cela avant de montrer la courbe à l'arrivée
     * (ouverture, retour sur l'onglet, changement d'indice) : on ne voit jamais une courbe figée qui saute ensuite.
     */
    feedFresh: function (id) {
      var f = feeds[canonAssetId(id)];
      return !!(f && f.loaded && Date.now() - tickToLocal(f.last) <= 500);
    },

    /** Prix affiché (dernier tick visible). */
    lastPrice: function (id) {
      var m = markets[canonAssetId(id)];
      return m ? m.price : NaN;
    },

    /** Ligne objectif prévue pour un futur trade (aperçu avant de cliquer). */
    previewBarrier: function (assetId, duration, side, mult, price) {
      var id = canonAssetId(assetId);
      var cents = Math.round(Number(price) * 100);
      if (!(cents > 0)) return NaN;
      return barrierCents(id, Number(duration), normalizeTradeSide(side), mult, cents) / 100;
    },

    getTrade: function () {
      var live = trades.filter(isLive);
      if (!live.length) return null;
      var best = live[0];
      var i;
      for (i = 1; i < live.length; i++) {
        if (expiryOf(live[i]) < expiryOf(best)) best = live[i];
      }
      return publicTrade(best);
    },

    getTrades: function (mode) {
      return trades.filter(isLive).filter(function (t) {
        return !mode || t.mode === mode;
      }).map(function (t) { return publicTrade(t); });
    },

    openStakeSum: function (mode) {
      mode = mode === 'real' ? 'real' : 'demo';
      var sum = 0;
      openForMode(mode).forEach(function (t) {
        if (mode === 'real' && t && t.serverConfirmed) return;
        sum += Number(t && t.stake) || 0;
      });
      return round2(sum);
    },

    openLiveStakeSum: function (mode) {
      mode = mode === 'real' ? 'real' : 'demo';
      var sum = 0;
      openForMode(mode).forEach(function (t) { sum += Number(t && t.stake) || 0; });
      return round2(sum);
    },

    /**
     * Réponse placeOrder du serveur : il fixe le vrai prix d'entrée, la ligne et l'heure
     * d'expiration. Le trade local s'aligne dessus.
     */
    confirmTrade: function (tradeId, order) {
      var i;
      for (i = 0; i < trades.length; i++) {
        var t = trades[i];
        if (!t || t.id !== tradeId) continue;
        t.serverConfirmed = true;
        if (order) {
          if (order.entryPrice != null) t.entryPrice = Number(order.entryPrice);
          if (order.barrier != null) t.barrier = Number(order.barrier);
          if (order.entryTick != null) t.entryTick = Number(order.entryTick);
          if (order.expiryTick != null) {
            t.expiryTick = Number(order.expiryTick);
            t.expiryTime = tickToLocal(t.expiryTick);
            t.expiresAt = t.expiryTime;
          }
          if (order.entryTick != null) {
            t.startTime = tickToLocal(t.entryTick);
            t.startedAt = t.startTime;
          }
          armTradeTimer(t);
          if (D6.Chart && D6.Chart.applyOpenTradeVisual && (t.mode === currentAccountMode())) {
            try {
              D6.Chart.applyOpenTradeVisual(publicTrade(t));
            } catch (eV) { /* ignore */ }
          }
          var u = D6.Store && D6.Store.current ? D6.Store.current() : null;
          if (u) persistOpen(u);
        }
        return true;
      }
      return false;
    },

    markTradeFunded: function (tradeId) {
      return api.confirmTrade(tradeId, null);
    },

    liveCount: function (mode) {
      if (mode) return openForMode(mode).length;
      return trades.filter(isOpen).length;
    },

    forEachOpen: function (fn) {
      if (typeof fn !== 'function') return;
      var i;
      for (i = 0; i < trades.length; i++) {
        if (isLive(trades[i])) fn(trades[i]);
      }
    },

    restoreOpen: function (user) {
      if (!user) return 0;
      var have = {};
      var kept = [];
      var i;
      for (i = 0; i < trades.length; i++) {
        var live = trades[i];
        if (!live || !live.id || live.settled) continue;
        if (live.userId && live.userId !== user.id) continue;
        kept.push(live);
        have[live.id] = true;
      }
      trades = kept;
      var list = user.openTrades || [];
      for (i = 0; i < list.length; i++) {
        var raw = list[i];
        if (!raw || !raw.id || have[raw.id]) continue;
        if (raw.settled || raw.status === 'won' || raw.status === 'lost' || raw.status === 'void') continue;
        var expTick = raw.expiryTick != null ? Number(raw.expiryTick) : null;
        var entryTick = raw.entryTick != null ? Number(raw.entryTick) : null;
        var t = {
          id: raw.id,
          assetId: canonAssetId(raw.assetId),
          side: raw.side === 'put' ? 'put' : 'call',
          stake: round2(Number(raw.stake) || 0),
          duration: raw.duration || 10,
          timeLeft: 0,
          entryPrice: Number(raw.entryPrice) || 0,
          barrier: raw.barrier != null ? Number(raw.barrier) : Number(raw.entryPrice) || 0,
          barrierCents: Math.round((raw.barrier != null ? Number(raw.barrier) : Number(raw.entryPrice) || 0) * 100),
          payout: normalizeOdds(raw.payout),
          entryTick: entryTick,
          expiryTick: expTick,
          startTime: entryTick != null ? tickToLocal(entryTick) : (raw.startTime || raw.startedAt || Date.now()),
          startedAt: entryTick != null ? tickToLocal(entryTick) : (raw.startedAt || raw.startTime || Date.now()),
          expiryTime: expTick != null ? tickToLocal(expTick) : (raw.expiryTime || raw.expiresAt || raw.expiryAt),
          expiresAt: expTick != null ? tickToLocal(expTick) : (raw.expiresAt || raw.expiryTime || raw.expiryAt),
          mode: raw.mode === 'real' ? 'real' : 'demo',
          userId: user.id,
          guest: !!raw.guest,
          settled: false,
          status: 'open',
          serverConfirmed: raw.serverConfirmed !== false
        };
        trades.push(t);
        have[raw.id] = true;
      }
      for (i = 0; i < trades.length; i++) {
        armTradeTimer(trades[i]);
        if (D6.Chart && D6.Chart.applyOpenTradeVisual && trades[i].mode === currentAccountMode()) {
          try { D6.Chart.applyOpenTradeVisual(publicTrade(trades[i])); } catch (eR) { /* ignore */ }
        }
      }
      return trades.length;
    },

    // Plus de cote « aléatoire » affichée : 90 % partout, pour tout le monde.
    refreshPayout: function (assetId) {
      payoutLive[assetId] = 1.9;
      if (markets[assetId]) markets[assetId].payout = 1.9;
      return 1.9;
    },

    /** Retard d'affichage actuel de cet appareil (ms), pour contrôle. */
    displayDelay: function () { return Math.round(dispDelay); },
    lastTick: function (id) { var f = feeds[id]; return f && f.loaded ? f.last : -1; }, // v3634 : contrôle de la courbe (tests)
    delayDebug: function () { return { delay: Math.round(dispDelay), need: Math.round(needDelay), calls: delayDbg.calls, refused: delayDbg.refused, lastLag: delayDbg.lastLag, maxLag: delayDbg.maxLag, live: delayDbg.live, clockReady: clock.ready, offset: Math.round(clock.offset) }; },
    /** Numéro de prix du serveur → heure d'affichage actuelle (suit le décalage qui s'ajuste). */
    tickToLocal: function (tick) { return tickToLocal(Number(tick)); },

    resyncClocks: function () {
      // Retour de veille : on va chercher tout de suite les prix manqués (sans attendre).
      allFailAt = 0;
      pollAll();
      var id;
      for (id in feeds) {
        if (feeds.hasOwnProperty(id) && feeds[id].loaded) rebuildBuffer(id);
      }
    },

    tick: function () {
      var i;
      for (i = 0; i < trades.length; i++) syncTime(trades[i]);
      var user = D6.Store && D6.Store.current ? D6.Store.current() : null;
      if (user) api.flushSettlements(user);
    },

    placeOrder: function (user, opts) {
      if (!user || !D6.Store.current() || D6.Store.current().id !== user.id) {
        return { ok: false, reason: D6.I18N.t('sessionExpiredMsg') };
      }
      var mode = user.mode === 'real' ? 'real' : 'demo';
      var nowPerf = performance.now();
      // Chaque tap lance son trade à l'instant (60 ms : seulement pour qu'un même tap ne compte pas double).
      if (nowPerf - lastOrderAt < 60) return { ok: false, reason: D6.I18N.t('antibot') };

      var stake = round2(Number(opts.stake) || 0);
      var duration = C.DURATIONS.indexOf(Number(opts.duration)) >= 0 ? Number(opts.duration) : C.DEFAULT_DURATION;
      var assetId = canonAssetId(opts.assetId);
      var side = normalizeTradeSide(opts.side);
      var payout = normalizeOdds(opts.payout != null ? opts.payout : opts.odds);
      var gate = stakeCap(user, stake, mode);
      if (!gate.ok) return gate;

      var market = wakeMarket(assetId);
      var f = feedOf(assetId);
      if (!f.loaded || market.waiting) return { ok: false, reason: (D6.I18N && D6.I18N.t ? D6.I18N.t('m_connecting') : 'Connecting to the market…') };

      // Entrée affichée tout de suite = tick visible ; le serveur confirme le vrai prix.
      var entryTick = visibleTick(f, Date.now());
      var entryCents = priceAtTick(assetId, entryTick);
      if (!(entryCents > 0)) return { ok: false, reason: (D6.I18N && D6.I18N.t ? D6.I18N.t('m_connecting') : 'Connecting to the market…') };
      var expiryTick = entryTick + Math.round(duration * 1000 / TICK_MS);
      var bar = barrierCents(assetId, duration, side, payout, entryCents);
      if (mode === 'demo') bar = demoBarrierCents(assetId, duration, side, payout, entryCents, bar); // 2026-11-28 : démo plus facile
      var guest = !hasToken();
      // v2831 : le serveur prendra-t-il le prix du clic ? (réel : prix vu au plus ~2 prix avant l'arrivée de l'ordre, mise ≤ 20 —
      // trade_lib.php). Oui → rond et lignes posés au clic tout de suite. Sinon → ils attendent le vrai prix d'entrée et
      // apparaissent une seule fois à leur place (jamais posés au clic puis déplacés).
      // Tick estimé à l'ARRIVÉE de l'ordre au serveur : heure serveur + aller simple (moitié de l'aller-retour mesuré,
      // 0,15 s si inconnu) + 40 ms de marge.
      var oneWay = isFinite(clock.rtt) && clock.rtt > 0 ? Math.min(600, clock.rtt / 2) : 150;
      var arriveTick = clock.ready ? Math.floor((Date.now() + clock.offset + oneWay + 40) / TICK_MS) : 0;
      var clickOk = mode !== 'real' || !(arriveTick > 0) || arriveTick - entryTick <= 11; // serveur : 12 prix (3 s), toutes mises

      lastOrderAt = nowPerf;
      D6.holdRemote = true;
      setBal(user, mode, balOf(user, mode) - stake);
      D6.Store.addTransaction(user, {
        type: 'stake',
        amount: -stake,
        mode: mode,
        note: (side === 'call' ? 'CALL' : 'PUT') + ' ' + C.ASSETS[assetId].short
      });

      var t = {
        id: D6.uid(),
        assetId: assetId,
        side: side,
        stake: stake,
        duration: duration,
        timeLeft: duration,
        entryPrice: entryCents / 100,
        barrier: bar / 100,
        barrierCents: bar,
        payout: payout,
        entryTick: entryTick,
        clickOk: clickOk,
        expiryTick: expiryTick,
        startTime: tickToLocal(entryTick),
        startedAt: tickToLocal(entryTick),
        expiryTime: tickToLocal(expiryTick),
        expiresAt: tickToLocal(expiryTick),
        mode: mode,
        userId: user.id,
        guest: guest,
        settled: false,
        status: 'open',
        // Démo invité : rien à confirmer. Sinon : attend la réponse placeOrder.
        serverConfirmed: guest
      };
      trades.push(t);
      armTradeTimer(t);
      user.lastStake = stake;
      persistOpen(user);
      if (D6.Chart && D6.Chart.captureTradeFrame) {
        try { D6.Chart.captureTradeFrame(assetId, t.expiryTime + 1000); } catch (eF) { /* ignore */ }
      }
      var pub = publicTrade(t);
      if (D6.Chart && D6.Chart.applyOpenTradeVisual) {
        try { D6.Chart.applyOpenTradeVisual(pub); } catch (eVis) { /* ignore */ }
      }
      // v2359 : numéro du prix affiché au clic, envoyé au serveur (il le prend s'il est récent).
      return { ok: true, trade: pub, seenTick: entryTick };
    },

    /** Annule un trade que le serveur a refusé (aucune mise prise côté serveur). */
    abortOpenTrade: function (user, tradeId) {
      var i;
      for (i = 0; i < trades.length; i++) {
        var trade = trades[i];
        if (!trade || trade.id !== tradeId) continue;
        if (trade.settled) return false;
        trade.settled = true;
        var mode = trade.mode === 'real' ? 'real' : 'demo';
        var stake = round2(Number(trade.stake) || 0);
        removeTrade(user, trade);
        if (mode !== 'real' && user && stake > 0.009) setBal(user, 'demo', balOf(user, 'demo') + stake);
        return true;
      }
      return false;
    },

    /** Lance le règlement d'un trade expiré. Le résultat arrive par onSettled. */
    resolve: function (user, tradeId, tries) {
      if (!user || !trades.length) return null;
      var trade = null;
      var i;
      for (i = 0; i < trades.length; i++) {
        if (trades[i] && trades[i].id === tradeId) { trade = trades[i]; break; }
      }
      if (!trade || trade.settled || settling[trade.id]) return null;
      if (Date.now() < expiryOf(trade)) return null;
      if (trade.userId && trade.userId !== user.id) {
        trade.settled = true;
        removeTrade(user, trade);
        return null;
      }
      // Pas encore confirmé par le serveur : on attend sa réponse (retry automatique).
      if (!trade.guest && !trade.serverConfirmed) {
        if ((tries || 0) < 40) setTimeout(function () { api.resolve(user, tradeId, (tries || 0) + 1); }, 500);
        return null;
      }
      settling[trade.id] = true;
      if (trade.guest || !hasToken()) settleGuest(user, trade, 0);
      else settleRemote(user, trade, tries || 0);
      return null;
    },

    flushSettlements: function (user) {
      if (!user || !trades.length) return [];
      var now = Date.now();
      var ids = [];
      var i;
      for (i = 0; i < trades.length; i++) {
        if (isOpen(trades[i]) && now >= expiryOf(trades[i])) ids.push(trades[i].id);
      }
      for (i = 0; i < ids.length; i++) api.resolve(user, ids[i]);
      return [];
    },

    maxStakeHint: function (user) {
      return stakeCap(user, Number.MAX_SAFE_INTEGER, user && user.mode).cap;
    }
  };

  ensureMarkets();
  Object.keys(C.ASSETS).forEach(function (id) { payoutLive[id] = 1.9; });
  // Courbe gardée en mémoire (F5 / retour) : affichage immédiat, puis le direct.
  restoreSnapshot();
  // Les 10 courbes tournent dès l'ouverture du site : elles sont prêtes avant qu'on les regarde.
  startPolling();
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) saveSnapshot();
    else api.resyncClocks();
  });
  window.addEventListener('pagehide', saveSnapshot);
  window.addEventListener('pageshow', function () { if (!document.hidden) api.resyncClocks(); });
  window.addEventListener('focus', function () { if (!document.hidden) api.resyncClocks(); });
  window.addEventListener('online', function () { api.resyncClocks(); });

  D6.Synth = {};
  D6.Engine = api;
  try {
    Object.defineProperty(D6, 'Engine', { configurable: false, writable: false, value: api });
  } catch (e) { /* ignore */ }
})(typeof window !== 'undefined' ? window : this);
