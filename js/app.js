(function (D6) {
  'use strict';

  var $ = function (id) { return document.getElementById(id); };

  // v2535 — Fluidité : les règles CSS « :has() » posées sur <body> obligeaient le navigateur à revérifier
  // TOUTE la page à chaque petit changement (prix, solde, chrono…), ~15 ms par changement sur téléphone.
  // On pose à la place de petites étiquettes, tenues à jour ici, que le CSS lit sans rien fouiller :
  //   body.oro-real (#screenTrade.mode-real) · body.oro-shown (#screenTrade visible)
  //   #modeSwitcher.hz-mdemo / .hz-mreal · #fsTopMid.hz-fdemo / .hz-freal (bouton « on »)
  //   .pad[data-hz-odds="…"] (payout choisi dans ce bloc)
  (function hasFlags() {
    function flag(el, cls, on) {
      if (el && el.classList.contains(cls) !== on) el.classList.toggle(cls, on);
    }
    function sync() {
      var st = $('screenTrade');
      var body = document.body;
      if (st && body) {
        flag(body, 'oro-real', st.classList.contains('mode-real'));
        flag(body, 'oro-shown', !st.classList.contains('hidden'));
      }
      var ms = $('modeSwitcher');
      flag(ms, 'hz-mdemo', !!($('modeDemo') && $('modeDemo').classList.contains('on')));
      flag(ms, 'hz-mreal', !!($('modeReal') && $('modeReal').classList.contains('on')));
      var fm = $('fsTopMid');
      flag(fm, 'hz-fdemo', !!($('fsBtnDemo') && $('fsBtnDemo').classList.contains('on')));
      flag(fm, 'hz-freal', !!($('fsBtnReal') && $('fsBtnReal').classList.contains('on')));
      document.querySelectorAll('.pad').forEach(function (pad) {
        var on = pad.querySelector('.odds-chip.on');
        var v = on ? String(on.getAttribute('data-odds') || '') : null;
        if (v === null) { if (pad.hasAttribute('data-hz-odds')) pad.removeAttribute('data-hz-odds'); }
        else if (pad.getAttribute('data-hz-odds') !== v) pad.setAttribute('data-hz-odds', v);
      });
    }
    function start() {
      sync();
      if (!window.MutationObserver) return;
      // Seulement l'attribut « class » de ces quelques éléments : ne coûte rien.
      var mo = new MutationObserver(sync);
      ['screenTrade', 'modeDemo', 'modeReal', 'fsBtnDemo', 'fsBtnReal'].forEach(function (id) {
        if ($(id)) mo.observe($(id), { attributes: true, attributeFilter: ['class'] });
      });
      document.querySelectorAll('.odds-chip').forEach(function (chip) {
        mo.observe(chip, { attributes: true, attributeFilter: ['class'] });
      });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
  })();

  // v2551 — iPhone : après le clavier, Safari gardait la page remontée, et la REMETTAIT décalée même après une
  // actualisation (ligne des planètes plus dessinée). La page repart toujours à sa place : en haut, sans décalage.
  // v2812 (propriétaire, round 4) — VERROU DE L'ÉCRAN : au chargement / à l'actualisation, Safari (iPhone, iOS 26 surtout)
  // faisait encore défiler la page entière de quelques dizaines de px (barre du haut sous l'heure, ACHETER / VENDRE trop
  // hauts, bande vide en bas). Cause : la page (html / body, « overflow:hidden » mais défilables par le navigateur) était
  // un peu plus haute que la vraie zone visible (100dvh ≠ fenêtre réelle) et Safari la faisait défiler (restauration,
  // barre d'adresse qui se replie, clavier). Correctif : (1) la hauteur de la page = la fenêtre MESURÉE (--app-h), body
  // fixé (css/app.css « VERROU ») ; (2) dès que html / body / un écran défile tout seul (hors saisie au clavier), on le
  // remet à 0 tout de suite. Rien ne tourne en continu : seulement sur les événements du navigateur.
  (function scrollHome() {
    try { if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; } catch (eSr) { /* ignore */ }
    var root = document.documentElement;
    function typing() {
      var ae = document.activeElement;
      return !!(ae && (/^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName) || ae.isContentEditable));
    }
    var lastH = 0;
    function setH() {
      try {
        if (typing()) return; // clavier ouvert : la page ne change pas de taille
        var h = Math.round(window.innerHeight || 0);
        if (h > 200 && h !== lastH) { lastH = h; } // v2822 : plus de hauteur mesurée posée sur la page (le CSS suit la fenêtre)
      } catch (eH) { /* ignore */ }
    }
    function home() {
      try {
        if (typing()) return;
        var b = document.body;
        if (window.scrollY || window.pageYOffset || window.scrollX) window.scrollTo(0, 0);
        if (root.scrollTop) root.scrollTop = 0;
        if (b && (b.scrollTop || b.scrollLeft)) { b.scrollTop = 0; b.scrollLeft = 0; }
        var vv = window.visualViewport;
        if (vv && vv.offsetTop > 0.5 && (vv.scale || 1) <= 1.01) window.scrollTo(0, 0);
        var sc = document.querySelectorAll('.screen');
        for (var i = 0; i < sc.length; i++) if (sc[i].scrollTop && getComputedStyle(sc[i]).overflowY === 'hidden') sc[i].scrollTop = 0;
      } catch (eH) { /* ignore */ }
    }
    D6.viewHome = function () { setH(); home(); };
    var raf = 0;
    function soon() { if (raf) return; raf = requestAnimationFrame(function () { raf = 0; setH(); home(); }); }
    setH();
    window.addEventListener('scroll', soon, { passive: true });
    // défilement d'un élément (body, un écran) : on ne regarde que ceux qui ne doivent JAMAIS défiler
    document.addEventListener('scroll', function (e) {
      var t = e.target;
      if (t === document || t === document.body || t === root || (t && t.classList && t.classList.contains('screen'))) soon();
    }, { passive: true, capture: true });
    window.addEventListener('resize', soon);
    window.addEventListener('orientationchange', function () { setTimeout(soon, 120); setTimeout(soon, 500); });
    if (window.visualViewport) {
      window.visualViewport.addEventListener('resize', soon);
      window.visualViewport.addEventListener('scroll', function () { if (!typing()) soon(); });
    }
    document.addEventListener('focusout', function () { setTimeout(soon, 60); setTimeout(soon, 420); }, true);
    window.addEventListener('pageshow', function () { setH(); home(); setTimeout(soon, 120); setTimeout(soon, 600); });
    window.addEventListener('load', function () { soon(); setTimeout(soon, 50); setTimeout(soon, 700); setTimeout(soon, 1800); });
    document.addEventListener('visibilitychange', function () { if (!document.hidden) setTimeout(soon, 80); });
  })();

  // v2538 — MODE LÉGER automatique : sur un téléphone qui n'arrive pas à suivre (plus d'1 image sur 3 lente,
  // deux fois de suite, écran de trading affiché), on pose html.oro-lite : les décors coûteux s'immobilisent
  // (voir css/app.css v2538). Retenu 7 jours sur ce téléphone. Test : ?lite=1 (forcé) / ?lite=0 (jamais).
  (function liteWatch() {
    var KEY = 'oro_lite_at';
    var html = document.documentElement;
    var force = null;
    try { var m = /[?&]lite=([01])/.exec(location.search); if (m) force = m[1] === '1'; } catch (eQ) { /* ignore */ }
    function setLite(on, remember) {
      html.classList.toggle('oro-lite', !!on);
      D6.lite = !!on;
      if (remember) { try { localStorage.setItem(KEY, String(Date.now())); } catch (eS) { /* ignore */ } }
    }
    if (force !== null) { setLite(force, false); return; }
    // v3701 (propriétaire : « les vieux Android rament ») : téléphone Android faible (≤ 3 Go de mémoire ou ≤ 4 cœurs) →
    // mode léger tout de suite (décors immobiles, courbe moins gourmande), sans attendre qu'il rame.
    try { if (/android/i.test(navigator.userAgent || '') && ((navigator.deviceMemory && navigator.deviceMemory <= 3) || (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 4))) { setLite(true, false); return; } } catch (eW) { /* ignore */ }
    try {
      var at = Number(localStorage.getItem(KEY) || 0);
      if (at && Date.now() - at < 7 * 864e5) { setLite(true, false); return; }
    } catch (eR) { /* ignore */ }
    var slow = 0, n = 0, last = 0, t0 = 0, bad = 0;
    function shown() {
      var st = $('screenTrade');
      var ld = $('oroLoader');
      return !document.hidden && st && !st.classList.contains('hidden') && !(ld && !ld.classList.contains('off'));
    }
    function frame(t) {
      if (html.classList.contains('oro-lite')) return;
      if (!shown()) { last = 0; n = 0; slow = 0; t0 = 0; setTimeout(function () { requestAnimationFrame(frame); }, 1000); return; }
      if (last) {
        var d = t - last;
        // v2570 : les images très lentes (0,25 à 1 s) comptent aussi. Avant, à moins de 10 img/s
        // (iPhone pendant un enregistrement : 8 img/s), le téléphone n'était jamais jugé lent.
        if (d < 1000) { n++; if (d > 25) slow++; }
      }
      last = t;
      if (!t0) t0 = t;
      if (t - t0 >= 3000) {
        if (n >= 8 && slow / n > 0.34) bad++; else bad = 0;
        if (bad >= 2) { setLite(true, true); return; }
        n = 0; slow = 0; t0 = 0; last = 0;
        // 2026-11-13 : la mesure elle-même demandait 60 images/s SANS FIN (doublait le travail d'affichage, surtout
        // pendant un enregistrement vidéo). Maintenant : 3 s de mesure, puis pause (2e mesure 6 s après si lent, sinon 20 s).
        setTimeout(function () { requestAnimationFrame(frame); }, bad ? 6000 : 20000);
        return;
      }
      requestAnimationFrame(frame);
    }
    setTimeout(function () { requestAnimationFrame(frame); }, 4000);
  })();

  // v2570 — liens de test pour trouver ce qui ralentit un téléphone précis (aucun effet sans le lien) :
  // ?test=decor (fond de la courbe uni), ?test=ombres (ombres / lueurs / flous), ?test=anim (animations
  // de la page), ?test=fond (images et dégradés de fond), ?test=tout. Combinables : ?test=decor,ombres
  (function testFlags() {
    var m = /[?&]test=([a-z,]+)/.exec(location.search || '');
    if (!m) return;
    var f = m[1].split(','), all = f.indexOf('tout') >= 0, html = document.documentElement;
    function has(k) { return all || f.indexOf(k) >= 0; }
    if (has('ombres')) html.classList.add('t-noshadow');
    if (has('anim')) html.classList.add('t-noanim');
    if (has('fond')) html.classList.add('t-nobg');
    if (has('decor')) D6.testDecor = true;
    D6.testFlags = m[1];
  })();

  function unlockPointerLayers() {
    try {
      var dr = $('drawerProfile');
      var bd = $('drawerBackdrop');
      var drawerOn = !!(dr && dr.classList.contains('on')) || !!(bd && bd.classList.contains('on'));
      if (!drawerOn) {
        document.documentElement.classList.remove('oro-profile-open');
        if (bd) {
          bd.classList.remove('on');
          bd.style.setProperty('display', 'none', 'important');
          bd.style.setProperty('pointer-events', 'none', 'important');
        }
      }
      document.querySelectorAll('.modal-backdrop').forEach(function (el) {
        if (!el.classList.contains('active')) {
          el.style.setProperty('pointer-events', 'none', 'important');
          el.style.setProperty('display', 'none', 'important');
        }
      });
      var toast = $('toast');
      if (toast) toast.style.setProperty('pointer-events', 'none', 'important');
      var spark = $('sparkle');
      if (spark) spark.style.setProperty('pointer-events', 'none', 'important');
      var parts = $('particlesCanvas');
      if (parts) parts.style.setProperty('pointer-events', 'none', 'important');
      var fs = $('fsTradeOverlay');
      if (fs && !fs.classList.contains('on')) {
        fs.style.setProperty('pointer-events', 'none', 'important');
        fs.style.setProperty('display', 'none', 'important');
        fs.setAttribute('hidden', '');
      }
      document.body.style.pointerEvents = 'auto';
      forceClickableTree();
    } catch (eUnlock) { /* ignore */ }
  }

  function forceClickableTree() {
    try {
      var chain = [
        document.documentElement,
        document.body,
        $('screenTrade'),
        document.querySelector('.trade-shell'),
        $('tradeWrap'),
        document.querySelector('.topbar'),
        $('assetBar'),
        document.querySelector('.pad'),
        $('chartToolbar')
      ];
      chain.forEach(function (el) {
        if (!el || !el.style) return;
        el.style.setProperty('pointer-events', 'auto', 'important');
        el.style.setProperty('user-select', 'none', 'important');
      });
      document.querySelectorAll(
        '.topbar,.asset-bar,.pad,.chart-toolbar,.dur-row,.odds-row,.trade-row,' +
        '.asset-chip,.dur-chip,.odds-chip,.btn-trade,.btn-deposit,.qbtn,.mode-btn,.icon-btn,.help-badge,.ind-btn,.chart-fs-btn'
      ).forEach(function (el) {
        el.style.setProperty('pointer-events', 'auto', 'important');
        el.style.setProperty('user-select', 'none', 'important');
      });
      ['chartStage', 'chartCanvas', 'chartOverlay'].forEach(function (id) {
        var n = $(id);
        if (!n) return;
        n.style.setProperty('pointer-events', 'none', 'important');
        n.style.setProperty('z-index', '1', 'important');
      });
      var chart = $('chart');
      if (chart) chart.style.setProperty('z-index', '1', 'important');
    } catch (eForce) { /* ignore */ }
  }

  function setHidden(el, hide) {
    if (!el) return;
    el.classList.toggle('hidden', !!hide);
    if (hide) return;
    el.style.removeProperty('display');
    el.style.removeProperty('visibility');
    el.style.removeProperty('pointer-events');
  }

  function paintDepositLabel() {
    try {
      var el = $('btnDepositLabel');
      if (!el) return;
      var label = 'Deposit';
      try {
        if (D6.I18N && typeof D6.I18N.depositLabel === 'function') {
          label = D6.I18N.depositLabel() || 'Deposit';
        } else if (D6.I18N && typeof D6.I18N.t === 'function') {
          label = D6.I18N.t('deposit') || D6.I18N.t('recharge') || 'Deposit';
          if (label === 'deposit' || label === 'recharge') label = 'Deposit';
        }
      } catch (eLbl) {
        label = 'Deposit';
      }
      el.textContent = label;
      fitDepositLabel();
    } catch (ePaint) { /* ignore */ }
  }

  // « Recharger » toujours écrit en entier : s'il manque de place (Android étroit, langue longue),
  // le texte rétrécit un peu (jusqu'à 10 px) au lieu d'être coupé en « Rech… ».
  function fitDepositLabel() {
    try {
      var btn = $('btnOpenDeposit');
      var el = $('btnDepositLabel');
      if (!btn || !el) return;
      el.style.removeProperty('font-size');
      if (!btn.clientWidth) return;
      var fs = parseFloat(window.getComputedStyle(el).fontSize) || 15;
      var guard = 0;
      while (btn.scrollWidth > btn.clientWidth + 1 && fs > 10 && guard < 20) {
        fs -= 0.5;
        el.style.setProperty('font-size', fs + 'px', 'important');
        guard++;
      }
    } catch (eFitD) { /* ignore */ }
  }
  // Le bouton change de largeur (connexion, rotation, langue) → on réajuste le texte.
  function watchDepositLabel() {
    try {
      var btn = $('btnOpenDeposit');
      if (!btn) { document.addEventListener('DOMContentLoaded', watchDepositLabel); return; }
      if (window.ResizeObserver) {
        var lastW = 0;
        new ResizeObserver(function (ents) {
          var w = Math.round((ents[0] && ents[0].contentRect.width) || 0);
          if (w === lastW) return;
          lastW = w;
          fitDepositLabel();
        }).observe(btn);
      }
    } catch (eWd) { /* ignore */ }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watchDepositLabel); else watchDepositLabel();

  // Cases « 1 min / 5 min / 10 min » : le chiffre en taille normale et « min » un peu plus petit, collés
  // (avant : « 10 min » débordait sur TV et paraissait plus gros que les autres). Les secondes ne changent pas.
  function splitDurLabels() {
    try {
      document.querySelectorAll('.dur-chip').forEach(function (el) {
        if (el.querySelector('.dc-n')) return;
        var m = String(el.textContent || '').trim().match(/^(\d+)\s*(min)$/i);
        if (!m) return;
        el.innerHTML = '<span class="dc-t"><span class="dc-n">' + m[1] + '</span><span class="dc-u">' + m[2] + '</span></span>';
      });
    } catch (eDur) { /* ignore */ }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', splitDurLabels); else splitDurLabels();

  var stake = 100;
  var toastTimer = null;
  var outcomeToastTimer = null;
  var outcomeToastSeen = {};
  var outcomeSlot = 0;
  var selectedOp = 'wave';
  var selectedAsset = 'v100';
  var depositOp = 'wave';
  var lastOfficialReal = null;
  var lastOfficialDemo = null;
  var lastSettleAt = 0;
  var lastSettleMode = null;
  var lastExecGuard = 0;
  var lastExecSide = '';
  var selectedOddsLive = 1.9;
  var tradeQ = [];
  var tradeQBusy = false;
  var lastPlaceOkAt = 0;
  var TRADE_Q_MAX = 9999;
  var cooling = false;
  var histPatch = 0;
  var hudSeen = {};
  var deferredPrompt = null;
  var balanceLockUntil = 0;
  var balanceLockDemo = null;
  var balanceLockReal = null;
  var lastPaintedBalance = null;
  var lastPaintedMode = null;
  var lastServerWager = null;
  var metaPvAt = 0;
  var metaPvScreen = '';
  var IS_ANDROID = /Android/i.test(navigator.userAgent || '');
  var IS_IOS = /iphone|ipad|ipod/i.test(navigator.userAgent || '') || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  var IS_TV = (function () {
    try {
      if (document.documentElement.classList.contains('is-tv')) return true;
      var ua = navigator.userAgent || '';
      var tvHint = /Android\s*TV|\bSMART-TV\b|SmartTV|BRAVIA|AFT[A-Za-z0-9]|GoogleTV|Nexus Player|SHIELD Android TV|MiBOX|MIBOX|Web0S|Tizen|VIDAA|HbbTV|CrKey|NetCast|POV_TV|AOSP TV|sdk_google_tv|Android TV/i.test(ua);
      var android = /Android/i.test(ua);
      var noMobile = android && !/Mobile/i.test(ua);
      var w = Math.max(screen.width || 0, window.innerWidth || 0);
      var h = Math.max(screen.height || 0, window.innerHeight || 0);
      var longSide = Math.max(w, h);
      var shortSide = Math.min(w, h);
      var tvShape = longSide >= 1100 && shortSide >= 600 && (longSide / shortSide) >= 1.5;
      // Écran large et peu haut piloté sans doigt (télé avec navigateur « PC », pointeur de télécommande).
      var coarse = false;
      try { coarse = window.matchMedia('(pointer:coarse)').matches && !window.matchMedia('(pointer:fine)').matches; } catch (eMq) { coarse = false; }
      var iw = window.innerWidth || 0;
      var ih = window.innerHeight || 0;
      var wideShort = !coarse && iw >= 700 && ih > 0 && ih <= 620 && iw / ih >= 1.5;
      var androidBigLandscape = noMobile && iw >= 800 && ih > 0 && iw / ih >= 1.4;
      // v2829 : une tablette tactile n'est jamais une télé (seuls les vrais signes de télé comptent pour elle)
      var touch = (navigator.maxTouchPoints || 0) > 0;
      return !!(tvHint || (!touch && ((android && tvShape) || (noMobile && tvShape) || wideShort || androidBigLandscape)));
    } catch (eTv) { return false; }
  })();
  if (IS_TV) {
    try { document.documentElement.classList.add('is-tv'); } catch (eTv2) { /* ignore */ }
    // Télé : « Se déconnecter » reste à sa place normale, en bas du profil (le profil tient maintenant en
    // entier dans l'écran de la télé, plus besoin de le remonter en haut).
  }
  if (IS_ANDROID) {
    try { document.documentElement.classList.add('is-android'); } catch (eAnd) { /* ignore */ }
  }
  if (IS_IOS) {
    try { document.documentElement.classList.add('is-ios'); } catch (eIos) { /* ignore */ }
  }
  var DEMO_TRADES_KEY = 'orolado_demo_trades_v1';

  // Navigateur intégré d'une appli (Facebook, Instagram, TikTok…) : Google y refuse la connexion.
  function googleInApp() {
    return /FBAN|FBAV|FB_IAB|FBIOS|Instagram|musical_ly|TikTok|BytedanceWebview|Line\/|Snapchat/i.test(navigator.userAgent || '');
  }

  // v2399 — bouton OFFICIEL de Google (dessiné par Google) : petite fenêtre « Se connecter à
  // orolado.com » au lieu de la page qui affichait l'adresse technique de Supabase.
  // Visible si CONFIG.GOOGLE_PUBLIC, ou pour l'essai du propriétaire (orolado.com/?gtest=1).
  // Navigateur d'une appli (Facebook…) : Google y refuse ; on garde l'ancien bouton (Chrome / message).
  function setupGoogleOfficial() {
    var cfg = D6.CONFIG || {};
    var on = !!cfg.GOOGLE_PUBLIC;
    try {
      if (/[?&]gtest=1(&|$)/.test(location.search)) sessionStorage.setItem('oro_gtest', '1');
      if (sessionStorage.getItem('oro_gtest') === '1') on = true;
    } catch (eT) { /* ignore */ }
    if (!on || !cfg.GOOGLE_CLIENT_ID) return;
    var root = document.documentElement;
    root.classList.add('g-on');
    if (googleInApp()) { root.classList.add('g-inapp'); return; }
    var rawNonce = '';
    function regAgeSync() {
      var ok = !!($('regAge') && $('regAge').checked);
      document.querySelectorAll('[data-g-register]').forEach(function (el) { el.classList.toggle('g-age-ok', ok); });
      if (ok && $('err-regAge')) { $('err-regAge').textContent = ''; $('err-regAge').classList.remove('on'); }
    }
    if ($('regAge')) $('regAge').addEventListener('change', regAgeSync);
    document.querySelectorAll('.g-age-block').forEach(function (b) {
      b.addEventListener('click', function (e) {
        e.preventDefault();
        clearErrors();
        showFieldError('regAge', 'Vous devez confirmer avoir plus de 18 ans');
      });
    });
    regAgeSync();
    async function onCredential(resp) {
      if (!resp || !resp.credential) return;
      gGotCred = true;
      gClicked = 0;
      var res = null;
      try { res = await D6.Auth.googleWithIdToken(resp.credential, rawNonce); } catch (eC) { res = null; }
      // v2435 — bouton seulement redessiné (même code de sécurité : le serveur vérifie que le ticket de
      // Google correspond à CE code ; le changer pendant une connexion la faisait échouer).
      resetG();
      if (res && res.ok && D6.Auth.current() && !isGuest()) {
        if (res.isNew) metaTrack('CompleteRegistration');
        if (res.isNew) { try { if (D6.installAfterSignup) D6.installAfterSignup(); } catch (eIg) { /* ignore */ } } // 2026-10-23 : inscription Google aussi
        enterApp({ openFullscreen: true });
        authReturnDone();
        return;
      }
      toast((res && res.reason) || t('googleFail'), 'err', 4000);
    }
    // v2404 : Google initialisé UNE fois ; chaque bouton dessiné une seule fois pour une largeur donnée
    // (avant : redessiné à chaque clic Connexion / Inscription → le bouton « clignotait »).
    var gReady = null;
    // v2435 — Boutons redessinés SANS refaire la préparation de Google ni changer le code de sécurité :
    // Google demande « initialize() une seule fois » (sinon « comportement imprévu » : bouton qui ne répond
    // plus, qui clignote) et le serveur refuse un ticket dont le code ne correspond plus.
    var gClicked = 0, gLastReset = 0, gGotCred = false;
    function resetG() {
      if (Date.now() - gLastReset < 1500) return;
      gLastReset = Date.now();
      document.querySelectorAll('[data-g-official]').forEach(function (b) { b.removeAttribute('data-gw'); });
      setTimeout(render, 50);
    }
    function initOnce() {
      if (gReady) return gReady;
      var bytes = new Uint8Array(16);
      crypto.getRandomValues(bytes);
      rawNonce = Array.from(bytes).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
      gReady = crypto.subtle.digest('SHA-256', new TextEncoder().encode(rawNonce)).then(function (buf) {
        var hashed = Array.from(new Uint8Array(buf)).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        google.accounts.id.initialize({
          client_id: cfg.GOOGLE_CLIENT_ID,
          callback: onCredential,
          nonce: hashed,
          ux_mode: 'popup',
          auto_select: false,
          cancel_on_tap_outside: true,
          itp_support: true
        });
      });
      return gReady;
    }
    // v2586 — le bouton Google « disparaissait » une fois sur deux : si le script de Google finissait de charger
    // pendant l'écran de chargement (écran de connexion pas encore affiché, largeur 0), le bouton n'était jamais
    // dessiné tant qu'on ne touchait à rien. Maintenant on réessaie tout seul (toutes les 0,4 s, au plus ~40 s).
    var gWait = null, gTries = 0;
    function renderLater() {
      if (gWait || gTries > 100) return;
      gTries++;
      gWait = setTimeout(function () { gWait = null; render(); }, 400);
    }
    // v2586 — pas de « flash » : le bouton reste invisible pendant que Google le construit (case blanche vide
    // puis texte), puis apparaît d'un coup en fondu quand il est prêt.
    function revealWhenReady(holder) {
      holder.classList.remove('g-in');
      var box = holder.parentNode;
      if (box && box.classList) box.classList.remove('g-ok');
      var done = false;
      function show() {
        if (done) return; done = true;
        setTimeout(function () { holder.classList.add('g-in'); if (box && box.classList) box.classList.add('g-ok'); }, 120);
      }
      setTimeout(show, 2500); // sécurité : jamais caché plus de 2,5 s
      function hook() {
        var f = holder.querySelector('iframe');
        if (!f) return false;
        f.addEventListener('load', show);
        return true;
      }
      if (hook()) return;
      try {
        var mo = new MutationObserver(function () { if (hook()) mo.disconnect(); });
        mo.observe(holder, { childList: true, subtree: true });
        setTimeout(function () { mo.disconnect(); }, 3000);
      } catch (eMo) { show(); }
    }
    function render() {
      if (!window.google || !google.accounts || !google.accounts.id) return;
      // Largeur prise sur la carte (toujours visible quand l'écran de connexion est ouvert), pas sur le
      // formulaire (caché = largeur 0) : les deux boutons sont dessinés ensemble, une seule fois.
      var card = document.querySelector('#screenAuth .auth-card');
      var cw = card ? card.clientWidth : 0;
      var w;
      if (cw >= 200) {
        var cs = window.getComputedStyle(card);
        var inner = cw - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0);
        // Dessiné à 1/1,15 de la largeur puis agrandi ×1,15 en CSS (.g-holder) : hauteur du bouton orange.
        w = Math.max(200, Math.min(400, Math.round(inner / 1.15)));
        try { localStorage.setItem('oroGW', String(w) + '@' + (window.innerWidth || 0)); } catch (eGw) { /* ignore */ }
      } else {
        // v2587 — écran de connexion pas encore affiché (1re visite, écran de chargement, partie en cours) : le
        // bouton est PRÉPARÉ quand même, à la largeur retenue la dernière fois (ou estimée), pour être déjà là
        // au clic sur Connexion / Inscription. S'il faut l'ajuster, il est refait une fois sous la copie fixe.
        var savedW = 0;
        try { var sv = String(localStorage.getItem('oroGW') || '').split('@'); if (+sv[1] === (window.innerWidth || 0)) savedW = +sv[0] || 0; } catch (eSv) { savedW = 0; }
        w = savedW || Math.max(200, Math.min(400, Math.round((Math.min(window.innerWidth || 390, 480) - 64) / 1.15)));
        renderLater();
      }
      var gLabel = t('googleBtn');
      // v2789 : la copie du bouton suit la langue choisie (avant : restait en français)
      if (!window.__oroGphLang) {
        window.__oroGphLang = true;
        document.addEventListener('oro:lang', function () { document.querySelectorAll('.g-ph-txt').forEach(function (s) { s.textContent = t('googleBtn'); }); });
      }
      initOnce().then(function () {
        document.querySelectorAll('[data-g-official]').forEach(function (box) {
          // v2587 — copie fixe du bouton (blanc, logo G, « Continuer avec Google ») affichée tout de suite, sous
          // le vrai bouton de Google qui la remplace en fondu dès qu'il est prêt : plus de case vide ni d'éclair.
          var ph = box.querySelector('.g-ph');
          if (!ph) {
            ph = document.createElement('div');
            ph.className = 'g-ph';
            ph.setAttribute('aria-hidden', 'true');
            ph.innerHTML = '<span class="g-ph-mark"></span><span class="g-ph-txt"></span>';
            box.insertBefore(ph, box.firstChild);
          }
          ph.style.width = Math.round(w * 1.15) + 'px';
          ph.querySelector('.g-ph-txt').textContent = gLabel;
          // v2444 — « tic-tic » : on ne redessine plus pour 1 ou 2 pixels de différence (barre de défilement,
          // barre de Safari qui bouge…) ; seulement si la largeur change vraiment (rotation, autre écran).
          var gwOld = parseFloat(box.getAttribute('data-gw') || '');
          // 2026-12-01 : redessiné aussi quand la LANGUE du site change (avant : « Continue with Google » restait en anglais
          // — langue du téléphone — sur un site en français, ou en chinois après un changement de langue).
          var gLoc = ({ zh: 'zh_CN' })[(D6.I18N && D6.I18N.lang) || ''] || (D6.I18N && D6.I18N.lang) || 'fr';
          if (gwOld && Math.abs(gwOld - w) < 12 && box.getAttribute('data-gl') === gLoc) return;
          box.setAttribute('data-gw', String(w));
          box.setAttribute('data-gl', gLoc);
          var holder = box.querySelector('.g-holder');
          if (!holder) { holder = document.createElement('div'); holder.className = 'g-holder'; box.insertBefore(holder, box.firstChild); }
          holder.innerHTML = '';
          revealWhenReady(holder);
          google.accounts.id.renderButton(holder, {
            type: 'standard', theme: 'outline', size: 'large', text: 'continue_with',
            shape: 'rectangular', logo_alignment: 'center', width: w,
            click_listener: function () { gClicked = Date.now(); gGotCred = false; },
            locale: gLoc
          });
        });
      });
    }
    // v2588 — le script et le bouton de Google ne sont chargés qu'APRÈS la fin du chargement de la page (+ 1,2 s) :
    // préparés pendant le chargement (v2587), ils le prolongeaient → sur iPhone, Safari restait « en chargement »
    // (barre bleue, grande barre du bas) et ACHETER / VENDRE restaient mal placés. Exception : si l'écran de
    // connexion est déjà ouvert ou qu'on touche Connexion / Inscription, Google est chargé tout de suite.
    var gsiAsked = false;
    function loadGsi() {
      if (window.google && window.google.accounts && window.google.accounts.id) { render(); return; }
      if (gsiAsked) return;
      gsiAsked = true;
      var s = document.createElement('script');
      s.src = 'https://accounts.google.com/gsi/client';
      s.async = true;
      s.defer = true;
      s.onload = render;
      document.head.appendChild(s);
    }
    function loadGsiAfterPage() { setTimeout(loadGsi, 1200); }
    if (authOpenNotLoggedEarly()) loadGsi();
    else if (document.readyState === 'complete') loadGsiAfterPage();
    else window.addEventListener('load', loadGsiAfterPage);
    function authOpenNotLoggedEarly() {
      try {
        var sa = document.getElementById('screenAuth');
        return !!(sa && !sa.classList.contains('hidden') && getComputedStyle(sa).display !== 'none' && sa.offsetWidth > 0);
      } catch (eE) { return false; }
    }
    // Ouverture de l'écran de connexion / rotation : dessiné si pas encore fait à cette largeur (sinon rien).
    window.addEventListener('resize', function () { setTimeout(render, 120); });
    // Langue du site changée (choix du joueur, ou langue du pays trouvée après le chargement) : <html lang> change → bouton redessiné.
    try {
      var gLangLast = document.documentElement.lang;
      new MutationObserver(function () {
        if (document.documentElement.lang === gLangLast) return;
        gLangLast = document.documentElement.lang;
        if (window.google && window.google.accounts && window.google.accounts.id) setTimeout(render, 30);
      }).observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] });
    } catch (eGl) { /* ignore */ }
    if ($('btnGoLogin')) $('btnGoLogin').addEventListener('click', function () { loadGsi(); setTimeout(render, 60); });
    if ($('btnGoRegister')) $('btnGoRegister').addEventListener('click', function () { loadGsi(); setTimeout(render, 60); });
    // v2432 — fenêtre Google fermée sans finir (annulée, erreur) : quand on revient sur le site, le bouton est
    // refait avec un nouveau code, il se reclique tout de suite.
    // v2434 : on ne regarde plus « la page perd / reprend la main » (sur iPhone, le bouton de Google prend
    // lui-même la main en s'affichant → boucle : bouton refait sans arrêt, il clignotait et ne répondait plus).
    // On utilise l'avertissement officiel de Google « bouton cliqué » (click_listener), puis UN seul nouveau
    // départ quand on revient sur la page, au plus une fois toutes les 3 s.
    // v2436 — iPhone : la fenêtre Google s'ouvre dans un autre onglet ; en revenant (retour arrière, onglet
    // fermé), Safari ressort la page gardée en mémoire avec un bouton Google « figé » qui ne répond plus (il
    // fallait fermer / recharger la page à la main). Le site le fait maintenant tout seul : de retour sur
    // l'écran de connexion SANS connexion réussie → page rechargée proprement (1 à 2 s).
    function authOpenNotLogged() {
      var sa = $('screenAuth');
      var shown = sa && (sa.offsetParent || getComputedStyle(sa).display !== 'none') && !sa.classList.contains('hidden');
      var logged = D6.Auth && D6.Auth.current && D6.Auth.current() && !isGuest();
      return !!shown && !logged;
    }
    function reloadIfStuck() {
      if (!gClicked || Date.now() - gClicked > 600000) return;
      setTimeout(function () {
        if (!gClicked || gGotCred) return;
        if (!authOpenNotLogged()) { gClicked = 0; return; }
        gClicked = 0;
        try {
          var on = document.querySelector('#screenAuth .auth-tab.on');
          sessionStorage.setItem('oro_g_reload', JSON.stringify({ t: Date.now(), tab: on ? on.getAttribute('data-tab') : 'register' }));
        } catch (eR) { /* ignore */ }
        location.reload();
      }, 1500);
    }
    document.addEventListener('visibilitychange', function () { if (!document.hidden) reloadIfStuck(); });
    window.addEventListener('focus', reloadIfStuck);
    // Page ressortie de la mémoire de Safari (retour arrière) sur l'écran de connexion : rechargée.
    window.addEventListener('pageshow', function (ev) {
      if (ev && ev.persisted && authOpenNotLogged()) {
        try {
          var on = document.querySelector('#screenAuth .auth-tab.on');
          sessionStorage.setItem('oro_g_reload', JSON.stringify({ t: Date.now(), tab: on ? on.getAttribute('data-tab') : 'register' }));
        } catch (eP) { /* ignore */ }
        location.reload();
      }
    });
    // Juste après ce rechargement : on rouvre l'écran de connexion sur le même onglet (rien à refaire).
    try {
      var back = JSON.parse(sessionStorage.getItem('oro_g_reload') || 'null');
      sessionStorage.removeItem('oro_g_reload');
      if (back && Date.now() - (back.t || 0) < 30000 && !(D6.Auth && D6.Auth.current && D6.Auth.current() && !isGuest())) {
        setTimeout(function () {
          var btn = $(back.tab === 'login' ? 'btnGoLogin' : 'btnGoRegister');
          if (btn) btn.click();
        }, 700);
      }
    } catch (eB) { /* ignore */ }
    // Onglets Connexion / Inscription : le bouton Google déjà dessiné est GARDÉ (v2444 — avant, il était effacé
    // puis redessiné à chaque changement d'onglet : c'était le « tic-tic »). Dessiné seulement s'il manque.
    document.querySelectorAll('#screenAuth .auth-tab, #screenAuth [data-auth-tab], #tabLogin, #tabRegister').forEach(function (el) {
      el.addEventListener('click', function () { setTimeout(render, 80); });
    });
    // Écran de connexion ouvert par un autre chemin (bouton RÉEL d'un visiteur…) : petite vérification
    // chaque seconde (ne fait rien si le bouton est déjà dessiné à la bonne largeur).
    setInterval(render, 1000);
  }

  function bindAndroidTap(el, fn) {
    if (!el || typeof fn !== 'function') return;
    var last = 0;
    function run(e) {
      if (el.disabled || el.getAttribute('aria-disabled') === 'true' || el.classList.contains('is-waiting')) return;
      var now = Date.now();
      if (now - last < 380) return;
      last = now;
      if (e) {
        if (e.cancelable) e.preventDefault();
        e.stopPropagation();
      }
      fn(e);
    }
    el.addEventListener('click', run);
    if (IS_ANDROID) {
      el.style.pointerEvents = 'auto';
      el.style.touchAction = 'manipulation';
      // 2026-10-23 (propriétaire : « des pages s'ouvrent seules, Recharger… ») : un doigt qui GLISSE (défilement du profil,
      // d'une liste) et se lève sur le bouton n'est pas un toucher → avant, il ouvrait quand même la page (ex. Recharger).
      // Seul un vrai toucher (doigt immobile, levé sur le bouton) déclenche ; le défilement reste normal.
      var sx = 0, sy = 0, mv = false;
      el.addEventListener('touchstart', function (e) { var p = e.touches && e.touches[0]; mv = false; if (p) { sx = p.clientX; sy = p.clientY; } }, { passive: true });
      el.addEventListener('touchmove', function (e) { var p = e.touches && e.touches[0]; if (p && (Math.abs(p.clientX - sx) > 10 || Math.abs(p.clientY - sy) > 10)) mv = true; }, { passive: true });
      el.addEventListener('touchend', function (e) {
        if (mv) return;
        var p = e.changedTouches && e.changedTouches[0];
        if (p) { var r = el.getBoundingClientRect(); if (p.clientX < r.left - 4 || p.clientX > r.right + 4 || p.clientY < r.top - 4 || p.clientY > r.bottom + 4) return; }
        run(e);
      }, { passive: false });
    }
  }

  function bindImmediateClose(el, fn) {
    if (!el || typeof fn !== 'function') return;
    el.style.pointerEvents = 'auto';
    el.style.touchAction = 'manipulation';
    var last = 0;
    function run(e) {
      var now = Date.now();
      // 2026-10-23 : pointerdown, touchstart puis click arrivent pour le MÊME toucher : les suivants sont aussi arrêtés (avant,
      // seul le 1er l'était → la fenêtre fermée dès le pointerdown laissait le « click » tomber sur le bouton du dessous).
      if (now - last < 250) { if (e) { if (e.cancelable) e.preventDefault(); e.stopPropagation(); if (e.stopImmediatePropagation) e.stopImmediatePropagation(); } return; }
      last = now;
      if (e) {
        if (e.cancelable) e.preventDefault();
        e.stopPropagation();
        if (e.stopImmediatePropagation) e.stopImmediatePropagation();
      }
      fn(e);
    }
    el.addEventListener('pointerdown', run);
    el.addEventListener('touchstart', run, { passive: false });
    el.addEventListener('click', run);
  }

  function pushDemoTradeCache(pos) {
    if (!IS_ANDROID || !pos) return;
    if ((pos.mode || 'demo') !== 'demo') return;
    try {
      var list = JSON.parse(localStorage.getItem(DEMO_TRADES_KEY) || '[]');
      if (!Array.isArray(list)) list = [];
      list = list.filter(function (p) { return !p || !pos.id || p.id !== pos.id; });
      list.unshift(pos);
      if (list.length > 80) list.length = 80;
      localStorage.setItem(DEMO_TRADES_KEY, JSON.stringify(list));
    } catch (e0) { /* ignore */ }
  }

  function readDemoTradeCache() {
    if (!IS_ANDROID) return [];
    try {
      var list = JSON.parse(localStorage.getItem(DEMO_TRADES_KEY) || '[]');
      return Array.isArray(list) ? list : [];
    } catch (e1) { return []; }
  }

  function applyAndroidTradeHint() {
    /* Hint pédagogique retiré (UI institutionnelle). */
    var el = document.querySelector('.trade-hint');
    if (el) {
      el.textContent = '';
      el.setAttribute('hidden', '');
      el.style.display = 'none';
    }
  }

  // 2026-11-15 (Facebook) : le joueur connecté est reconnu par le pixel (e-mail + identifiant, chiffrés par Facebook), une fois par compte.
  // 2026-12-05 (propriétaire) : pixel OROLADO 1802234177737282 (l'ancien 1697498245224959 est retiré) ; la
  // reconnaissance améliore la qualité de correspondance → meilleure optimisation des pubs (Paiement initié / Dépôt).
  // 2026-12-09 (propriétaire, nouveau compte Facebook) : SEUL le pixel 1878258929872908 ; 1158396213781347, 1802234177737282 et 1187823650472983 retirés.
  var metaIdFor = '';
  function metaIdentify() {
    try {
      if (typeof window.fbq !== 'function') return;
      var u = D6.Auth && D6.Auth.current && D6.Auth.current();
      if (!u || !u.id || metaIdFor === String(u.id)) return;
      metaIdFor = String(u.id);
      var am = { external_id: String(u.id) };
      if (u.email && /@/.test(u.email)) am.em = String(u.email).trim().toLowerCase();
      window.fbq('init', '1878258929872908', am); // 2026-12-09 : seul pixel (nouveau compte Facebook), anciens retirés
    } catch (e) { /* jamais bloquant */ }
  }
  function metaTrack(eventName, params, opts) {
    try {
      if (typeof window.fbq !== 'function') return;
      metaIdentify();
      // inscription : même identifiant que l'envoi du serveur (« reg_<id> ») → Facebook ne la compte qu'une fois
      if (eventName === 'CompleteRegistration' && !(opts && opts.eventID)) { var cu = D6.Auth && D6.Auth.current && D6.Auth.current(); if (cu && cu.id) opts = { eventID: 'reg_' + cu.id }; }
      var extra = (opts && opts.eventID) ? { eventID: String(opts.eventID) } : null;
      if (params && extra) window.fbq('track', eventName, params, extra);
      else if (params) window.fbq('track', eventName, params);
      else window.fbq('track', eventName);
    } catch (e) { /* pixel ne doit jamais bloquer le trade */ }
  }

  // 2026-12-11 (propriétaire : Facebook ne donne plus la clé de l'API Conversions, il voyait 1 achat pour 5-6 dépôts par jour) :
  // les dépôts réels payés depuis 7 jours et pas encore envoyés (serveur : fbPend) partent au pixel depuis CE téléphone,
  // une seule fois (fbAck), avec le même identifiant que le serveur → jamais compté deux fois. Le joueur ne voit rien.
  var metaPendAt = 0, metaPendBusy = false;
  function metaSendPend(force) {
    try {
      var now = Date.now();
      if (metaPendBusy || (!force && now - metaPendAt < 600000)) return;
      if (!user() || !D6.Api || !D6.Api.post || typeof window.fbq !== 'function') return;
      metaPendAt = now; metaPendBusy = true;
      D6.Api.post('fbPend', {}, 15000).then(function (r) {
        var list = (r && r.ok && r.list) || [], sent = [];
        for (var i = 0; i < list.length; i++) {
          var d = list[i]; if (!d || !d.id || !(Number(d.v) > 0)) continue;
          metaTrack('Purchase', { value: Number(d.v), currency: 'USD' }, { eventID: String(d.id) });
          sent.push(String(d.id));
        }
        if (sent.length) return D6.Api.post('fbAck', { refs: sent }, 15000);
      }).catch(function () { /* ignore */ }).then(function () { metaPendBusy = false; });
    } catch (e) { metaPendBusy = false; }
  }
  D6.metaSendPend = metaSendPend;

  function metaPageView(screen) {
    var now = Date.now();
    var key = String(screen || 'page');
    if (key === metaPvScreen && (now - metaPvAt) < 1000) return;
    metaPvScreen = key;
    metaPvAt = now;
    metaTrack('PageView');
  }

  var LANGS = D6.LANGS || [
    { code: 'en', flag: '🇬🇧', name: 'English' },
    { code: 'fr', flag: '🇫🇷', name: 'Français' },
    { code: 'es', flag: '🇪🇸', name: 'Español' },
    { code: 'pt', flag: '🇧🇷', name: 'Português' },
    { code: 'ar', flag: '🇸🇦', name: 'العربية' },
    { code: 'tr', flag: '🇹🇷', name: 'Türkçe' },
    { code: 'vi', flag: '🇻🇳', name: 'Tiếng Việt' },
    { code: 'id', flag: '🇮🇩', name: 'Indonesia' },
    { code: 'ru', flag: '🇷🇺', name: 'Русский' },
    { code: 'de', flag: '🇩🇪', name: 'Deutsch' },
    { code: 'hi', flag: '🇮🇳', name: 'हिन्दी' }
  ];

  function user() { return D6.Auth.current(); }
  // 2026-10-21 (propriétaire, modèle A validé) : à la création du compte, une belle carte de bienvenue (même famille que les
  // notifications des dépôts / défis) : grand logo doré, « Bienvenue ! <nom>, ton compte est prêt », 3 repères utiles,
  // le compte Démo offert, bouton « Commencer ». Elle se ferme d'un toucher (bouton, croix ou à côté) et seule après 9 s.
  var WELCOME_T = {
    en: ['Welcome!', '{n}, your account is ready', 'Everything in one place: 24/7 trading, games, sports betting, chat with friends, challenges and transfers.', 'DEMO', 'Your practice account for trading', 'Free trading practice, no risk', 'Fast deposits & withdrawals', 'More than {g} games: Casino, Live and Action', 'Start', 'Sports betting on the big matches', 'Chat, challenge and send money to friends'],
    fr: ['Bienvenue !', '{n}, ton compte est prêt', 'Tout au même endroit, trading 24h/24, jeux, paris sportifs, messagerie avec vos amis, défis et transferts.', 'DÉMO', 'Votre compte pour vous entraîner au trading', 'Entraînement au trading gratuit, sans risque', 'Dépôts et retraits rapides', 'Plus de {g} jeux, Casino, Live et Action', 'Commencer', 'Paris sportifs sur les grands matchs', 'Discutez, défiez et envoyez de l’argent à vos amis'],
    es: ['¡Bienvenido!', '{n}, tu cuenta está lista', 'Todo en un solo lugar: trading 24/7, juegos, apuestas deportivas, chat con amigos, desafíos y transferencias.', 'DEMO', 'Tu cuenta para practicar trading', 'Práctica de trading gratis, sin riesgo', 'Depósitos y retiros rápidos', 'Más de {g} juegos: Casino, Live y Acción', 'Empezar', 'Apuestas deportivas en los grandes partidos', 'Chatea, reta y envía dinero a tus amigos'],
    pt: ['Bem-vindo!', '{n}, sua conta está pronta', 'Tudo num só lugar: trading 24h, jogos, apostas esportivas, chat com amigos, desafios e transferências.', 'DEMO', 'Sua conta para treinar trading', 'Treino de trading grátis, sem risco', 'Depósitos e saques rápidos', 'Mais de {g} jogos: Cassino, Live e Ação', 'Começar', 'Apostas esportivas nos grandes jogos', 'Converse, desafie e envie dinheiro aos amigos'],
    ar: ['أهلاً بك!', '{n}، حسابك جاهز', 'كل شيء في مكان واحد: تداول على مدار الساعة، ألعاب، رهانات رياضية، دردشة مع الأصدقاء، تحديات وتحويلات.', 'تجريبي', 'حسابك للتدرّب على التداول', 'تدرّب على التداول مجاناً بلا مخاطرة', 'إيداع وسحب سريعان', 'أكثر من {g} لعبة: كازينو، مباشر وأكشن', 'ابدأ', 'رهانات رياضية على أكبر المباريات', 'دردش وتحدَّ وأرسل المال لأصدقائك'],
    tr: ['Hoş geldin!', '{n}, hesabın hazır', 'Her şey tek yerde: 7/24 trading, oyunlar, spor bahisleri, arkadaşlarla sohbet, meydan okumalar ve transferler.', 'DEMO', 'Trading pratiği için hesabın', 'Ücretsiz, risksiz trading pratiği', 'Hızlı yatırma ve çekme', '{g}\'den fazla oyun: Casino, Canlı ve Aksiyon', 'Başla', 'Büyük maçlarda spor bahisleri', 'Sohbet et, meydan oku, arkadaşlarına para gönder'],
    vi: ['Chào mừng!', '{n}, tài khoản đã sẵn sàng', 'Tất cả ở một nơi: giao dịch 24/7, trò chơi, cá cược thể thao, trò chuyện với bạn bè, thử thách và chuyển tiền.', 'DEMO', 'Tài khoản để luyện giao dịch', 'Luyện giao dịch miễn phí, không rủi ro', 'Nạp và rút tiền nhanh', 'Hơn {g} trò chơi: Casino, Live và Hành động', 'Bắt đầu', 'Cá cược thể thao các trận lớn', 'Trò chuyện, thách đấu và chuyển tiền cho bạn bè'],
    id: ['Selamat datang!', '{n}, akunmu siap', 'Semua di satu tempat: trading 24/7, permainan, taruhan olahraga, chat dengan teman, tantangan dan transfer.', 'DEMO', 'Akunmu untuk latihan trading', 'Latihan trading gratis, tanpa risiko', 'Deposit & penarikan cepat', 'Lebih dari {g} permainan: Kasino, Live dan Aksi', 'Mulai', 'Taruhan olahraga pada laga besar', 'Chat, tantang dan kirim uang ke teman'],
    ru: ['Добро пожаловать!', '{n}, ваш аккаунт готов', 'Всё в одном месте: трейдинг 24/7, игры, ставки на спорт, чат с друзьями, вызовы и переводы.', 'ДЕМО', 'Ваш счёт для тренировки в трейдинге', 'Бесплатная тренировка трейдинга без риска', 'Быстрые пополнения и выводы', 'Более {g} игр: Казино, Live и Экшен', 'Начать', 'Ставки на главные матчи', 'Общайтесь, бросайте вызов и переводите деньги друзьям'],
    de: ['Willkommen!', '{n}, dein Konto ist bereit', 'Alles an einem Ort: Trading rund um die Uhr, Spiele, Sportwetten, Chat mit Freunden, Duelle und Überweisungen.', 'DEMO', 'Dein Übungskonto fürs Trading', 'Kostenlos Trading üben, ohne Risiko', 'Schnelle Ein- und Auszahlungen', 'Über {g} Spiele: Casino, Live und Action', 'Los geht’s', 'Sportwetten auf die großen Spiele', 'Chatte, fordere heraus und sende Freunden Geld'],
    hi: ['स्वागत है!', '{n}, आपका खाता तैयार है', 'सब कुछ एक जगह: 24/7 ट्रेडिंग, गेम, खेल सट्टेबाज़ी, दोस्तों से चैट, चुनौतियाँ और ट्रांसफ़र।', 'डेमो', 'ट्रेडिंग अभ्यास के लिए आपका खाता', 'मुफ़्त ट्रेडिंग अभ्यास, कोई जोखिम नहीं', 'तेज़ जमा और निकासी', '{g} से ज़्यादा गेम: कैसीनो, लाइव और एक्शन', 'शुरू करें', 'बड़े मैचों पर खेल सट्टेबाज़ी', 'चैट करें, चुनौती दें और दोस्तों को पैसे भेजें'],
    zh: ['欢迎！', '{n}，你的账户已就绪', '一站式体验：24小时交易、游戏、体育竞猜、与好友聊天、挑战和转账。', '模拟', '你的交易练习账户', '免费练习交易，零风险', '快速充值与提现', '超过 {g} 款游戏：赌场、直播和动作', '开始', '重大赛事体育竞猜', '聊天、挑战并向好友转账']
  };
  function welcomeCard() {
    try {
      var lg = String(document.documentElement.lang || 'en').slice(0, 2), W = WELCOME_T[lg] || WELCOME_T.en;
      var u = user() || {}, nm = String(u.displayName || '').trim() || 'Trader';
      var old = document.getElementById('oroWelcome'); if (old) old.remove();
      var box = document.createElement('div');
      box.id = 'oroWelcome'; box.className = 'oro-welcome'; box.setAttribute('role', 'dialog');
      var sp = '';
      if (!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {
        for (var i = 0; i < 22; i++) sp += '<i style="--a:' + Math.round(i * 360 / 22) + 'deg;--d:' + (120 + (i % 5) * 22) + 'px;--z:' + ((i % 7) * 0.05).toFixed(2) + 's"></i>';
      }
      var chk = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
      box.innerHTML = '<div class="ow-dim"></div><div class="ow-sp">' + sp + '</div><div class="ow-card"><button type="button" class="ow-x" aria-label="×">×</button>' +
        '<div class="ow-rays"></div><div class="ow-logo"><svg viewBox="0 0 100 100" aria-hidden="true"><defs><radialGradient id="owH" cx="38%" cy="30%" r="75%"><stop offset="0" stop-color="#FFD1E8"/><stop offset=".45" stop-color="#FF5FA2"/><stop offset="1" stop-color="#C2185B"/></radialGradient></defs><path d="M50 84C22 64 12 50 12 35c0-11 9-20 20-20 8 0 14 4 18 10 4-6 10-10 18-10 11 0 20 9 20 20 0 15-10 29-38 49z" fill="url(#owH)" stroke="#FFE4F1" stroke-width="2.5"/><path d="M26 30c2-6 7-9 12-9" stroke="#fff" stroke-opacity=".75" stroke-width="5" fill="none" stroke-linecap="round"/><path d="M79 10l2.6 6.4L88 19l-6.4 2.6L79 28l-2.6-6.4L70 19l6.4-2.6z" fill="#FDE68A"/><path d="M16 66l1.8 4.2L22 72l-4.2 1.8L16 78l-1.8-4.2L10 72l4.2-1.8z" fill="#FDE68A"/><circle cx="86" cy="52" r="3" fill="#A7F3D0"/><circle cx="9" cy="46" r="2.6" fill="#BFDBFE"/></svg></div><h2 class="ow-t"></h2><p class="ow-n"></p><p class="ow-s"></p>' +
        '<div class="ow-demo"><span class="ow-d1"></span><b>$ 1 000 000</b><span class="ow-d2"></span></div>' +
        '<ul class="ow-tips"><li>' + chk + '<span></span></li><li>' + chk + '<span></span></li><li>' + chk + '<span></span></li><li>' + chk + '<span></span></li><li>' + chk + '<span></span></li></ul>' +
        '<button type="button" class="ow-go"></button></div>';
      box.querySelector('.ow-t').textContent = W[0];
      box.querySelector('.ow-n').textContent = W[1].replace('{n}', nm);
      box.querySelector('.ow-s').textContent = W[2];
      box.querySelector('.ow-d1').textContent = W[3];
      box.querySelector('.ow-d2').textContent = W[4];
      // nombre de jeux réel, arrondi à la cinquantaine inférieure (« plus de 250 », puis 300…) — jamais un chiffre faux
      var gc = 0; try { gc = D6.Casino && D6.Casino.count ? D6.Casino.count() : 0; } catch (eG) { gc = 0; }
      var gn = Math.max(200, Math.floor(gc / 50) * 50);
      var tips = box.querySelectorAll('.ow-tips span');
      tips[0].textContent = W[5]; tips[1].textContent = W[7].replace('{g}', gn); tips[2].textContent = W[9]; tips[3].textContent = W[10]; tips[4].textContent = W[6];
      box.querySelector('.ow-go').textContent = W[8];
      var shut = function () {
        if (!box.parentNode || box.classList.contains('out')) return;
        box.classList.add('out'); clearTimeout(box._t);
        setTimeout(function () { if (box.parentNode) box.parentNode.removeChild(box); }, 380);
      };
      box.querySelector('.ow-x').addEventListener('click', shut);
      box.querySelector('.ow-go').addEventListener('click', shut);
      box.querySelector('.ow-dim').addEventListener('click', shut);
      document.body.appendChild(box);
      box._t = setTimeout(shut, 9000);
    } catch (eW) { try { toast(t('accountCreated'), 'ok', 3000); } catch (eT) { /* ignore */ } }
    // 2026-10-23 (propriétaire) : la grande carte « Installer OROLADO » vient 40 s après la bienvenue (avant : dès sa fermeture,
    // et seulement si la carte se fermait dans CET onglet). Échéance gardée dans l'onglet : un rechargement ne la perd plus.
    try { if (D6.installAfterSignup) D6.installAfterSignup(); } catch (eIs) { /* ignore */ }
  }
  // 2026-10-21 (propriétaire) : juste après la carte de bienvenue (inscription), grande carte « Installer OROLADO »,
  // même famille (étincelles, rayons). « Installer » = même effet que la bannière ; « Plus tard » ferme.
  var INSTASK_T = {
    fr: ['Installe OROLADO', 'Ouvrez OROLADO en une touche depuis votre écran d’accueil.', 'Installer', 'Plus tard'],
    en: ['Install OROLADO', 'Open OROLADO in one tap from your home screen.', 'Install', 'Later'],
    es: ['Instala OROLADO', 'Abre OROLADO con un toque desde tu pantalla de inicio.', 'Instalar', 'Más tarde'],
    pt: ['Instala o OROLADO', 'Abre o OROLADO com um toque no ecrã inicial.', 'Instalar', 'Mais tarde'],
    ar: ['\u062b\u0628\u0651\u062a OROLADO', '\u0627\u0641\u062a\u062d OROLADO \u0628\u0644\u0645\u0633\u0629 \u0648\u0627\u062d\u062f\u0629 \u0645\u0646 \u0634\u0627\u0634\u062a\u0643 \u0627\u0644\u0631\u0626\u064a\u0633\u064a\u0629.', '\u062a\u062b\u0628\u064a\u062a', '\u0644\u0627\u062d\u0642\u064b\u0627'],
    tr: ['OROLADO\u2019yu y\u00fckle', 'OROLADO\u2019yu ana ekran\u0131ndan tek dokunu\u015fla a\u00e7.', 'Y\u00fckle', 'Sonra'],
    vi: ['C\u00e0i OROLADO', 'M\u1edf OROLADO ch\u1ec9 v\u1edbi m\u1ed9t ch\u1ea1m t\u1eeb m\u00e0n h\u00ecnh ch\u00ednh.', 'C\u00e0i \u0111\u1eb7t', '\u0110\u1ec3 sau'],
    id: ['Pasang OROLADO', 'Buka OROLADO dengan satu sentuhan dari layar utama.', 'Pasang', 'Nanti'],
    ru: ['\u0423\u0441\u0442\u0430\u043d\u043e\u0432\u0438 OROLADO', '\u041e\u0442\u043a\u0440\u044b\u0432\u0430\u0439 OROLADO \u043e\u0434\u043d\u0438\u043c \u043a\u0430\u0441\u0430\u043d\u0438\u0435\u043c \u0441 \u0433\u043b\u0430\u0432\u043d\u043e\u0433\u043e \u044d\u043a\u0440\u0430\u043d\u0430.', '\u0423\u0441\u0442\u0430\u043d\u043e\u0432\u0438\u0442\u044c', '\u041f\u043e\u0437\u0436\u0435'],
    de: ['Installiere OROLADO', '\u00d6ffne OROLADO mit einem Tipp vom Startbildschirm.', 'Installieren', 'Sp\u00e4ter'],
    zh: ['\u5b89\u88c5 OROLADO', '\u5728\u4e3b\u5c4f\u5e55\u4e00\u70b9\u5373\u5f00 OROLADO\u3002', '\u5b89\u88c5', '\u7a0d\u540e'],
    hi: ['OROLADO \u0907\u0902\u0938\u094d\u091f\u0949\u0932 \u0915\u0930\u0947\u0902', '\u0939\u094b\u092e \u0938\u094d\u0915\u094d\u0930\u0940\u0928 \u0938\u0947 \u090f\u0915 \u091f\u091a \u092e\u0947\u0902 OROLADO \u0916\u094b\u0932\u0947\u0902\u0964', '\u0907\u0902\u0938\u094d\u091f\u0949\u0932', '\u092c\u093e\u0926 \u092e\u0947\u0902']
  };
  // 2026-10-22 : navigateur intégré (Facebook, Instagram, TikTok, Messenger…) : l'installation n'y est pas possible
  function inAppBrowser() { return /FBAN|FBAV|FB_IAB|FBIOS|FBSS|Instagram|Messenger|Line\/|TikTok|musical_ly|Bytedance|Snapchat|Twitter/i.test(navigator.userAgent || ''); }
  var INAPP_T = {
    fr: ['Vous êtes dans Facebook, ouvrez d’abord le site dans Safari.', 'Touchez les trois points ••• (en haut ou en bas à droite).', 'Choisissez « Ouvrir dans Safari » (ou « Ouvrir dans le navigateur »).', 'Dans Safari, touche \u00ab Installer OROLADO \u00bb.'],
    en: ['You are inside Facebook: open the site in Safari first.', 'Tap the three dots \u2022\u2022\u2022 (top or bottom right).', 'Choose \u201cOpen in Safari\u201d (or \u201cOpen in browser\u201d).', 'In Safari, tap \u201cInstall OROLADO\u201d.'],
    es: ['Est\u00e1s dentro de Facebook: abre primero el sitio en Safari.', 'Toca los tres puntos \u2022\u2022\u2022 (arriba o abajo a la derecha).', 'Elige \u201cAbrir en Safari\u201d (o \u201cAbrir en el navegador\u201d).', 'En Safari, toca \u201cInstalar OROLADO\u201d.'],
    pt: ['Voc\u00ea est\u00e1 dentro do Facebook: abra primeiro o site no Safari.', 'Toque nos tr\u00eas pontos \u2022\u2022\u2022 (em cima ou embaixo \u00e0 direita).', 'Escolha \u201cAbrir no Safari\u201d (ou \u201cAbrir no navegador\u201d).', 'No Safari, toque em \u201cInstalar OROLADO\u201d.'],
    ar: ['\u0623\u0646\u062a \u062f\u0627\u062e\u0644 \u0641\u064a\u0633\u0628\u0648\u0643: \u0627\u0641\u062a\u062d \u0627\u0644\u0645\u0648\u0642\u0639 \u0641\u064a Safari \u0623\u0648\u0644\u064b\u0627.', '\u0627\u0636\u063a\u0637 \u0639\u0644\u0649 \u0627\u0644\u0646\u0642\u0627\u0637 \u0627\u0644\u062b\u0644\u0627\u062b \u2022\u2022\u2022.', '\u0627\u062e\u062a\u0631 \u00ab\u0641\u062a\u062d \u0641\u064a Safari\u00bb.', '\u0641\u064a Safari\u060c \u0627\u0636\u063a\u0637 \u00ab\u062a\u062b\u0628\u064a\u062a OROLADO\u00bb.'],
    tr: ['Facebook i\u00e7indesin: \u00f6nce siteyi Safari\u2019de a\u00e7.', '\u00dc\u00e7 noktaya \u2022\u2022\u2022 dokun.', '\u201cSafari\u2019de a\u00e7\u201d se\u00e7.', 'Safari\u2019de \u201cOROLADO\u2019yu y\u00fckle\u201d ye dokun.'],
    vi: ['B\u1ea1n \u0111ang \u1edf trong Facebook: h\u00e3y m\u1edf trang b\u1eb1ng Safari tr\u01b0\u1edbc.', 'Ch\u1ea1m ba ch\u1ea5m \u2022\u2022\u2022.', 'Ch\u1ecdn \u201cM\u1edf b\u1eb1ng Safari\u201d.', 'Trong Safari, ch\u1ea1m \u201cC\u00e0i \u0111\u1eb7t OROLADO\u201d.'],
    id: ['Kamu ada di dalam Facebook: buka situs di Safari dulu.', 'Ketuk tiga titik \u2022\u2022\u2022.', 'Pilih \u201cBuka di Safari\u201d.', 'Di Safari, ketuk \u201cInstal OROLADO\u201d.'],
    ru: ['\u0412\u044b \u0432\u043d\u0443\u0442\u0440\u0438 Facebook: \u0441\u043d\u0430\u0447\u0430\u043b\u0430 \u043e\u0442\u043a\u0440\u043e\u0439\u0442\u0435 \u0441\u0430\u0439\u0442 \u0432 Safari.', '\u041d\u0430\u0436\u043c\u0438\u0442\u0435 \u0442\u0440\u0438 \u0442\u043e\u0447\u043a\u0438 \u2022\u2022\u2022.', '\u0412\u044b\u0431\u0435\u0440\u0438\u0442\u0435 \u00ab\u041e\u0442\u043a\u0440\u044b\u0442\u044c \u0432 Safari\u00bb.', '\u0412 Safari \u043d\u0430\u0436\u043c\u0438\u0442\u0435 \u00ab\u0423\u0441\u0442\u0430\u043d\u043e\u0432\u0438\u0442\u044c OROLADO\u00bb.'],
    de: ['Du bist in Facebook: \u00f6ffne die Seite zuerst in Safari.', 'Tippe auf die drei Punkte \u2022\u2022\u2022.', 'W\u00e4hle \u201eIn Safari \u00f6ffnen\u201c.', 'Tippe in Safari auf \u201eOROLADO installieren\u201c.'],
    zh: ['\u4f60\u5728 Facebook \u5185\uff1a\u8bf7\u5148\u7528 Safari \u6253\u5f00\u7f51\u7ad9\u3002', '\u70b9\u51fb\u4e09\u4e2a\u70b9 \u2022\u2022\u2022\u3002', '\u9009\u62e9\u201c\u5728 Safari \u4e2d\u6253\u5f00\u201d\u3002', '\u5728 Safari \u4e2d\u70b9\u51fb\u201c\u5b89\u88c5 OROLADO\u201d\u3002'],
    hi: ['\u0906\u092a Facebook \u0915\u0947 \u0905\u0902\u0926\u0930 \u0939\u0948\u0902: \u092a\u0939\u0932\u0947 \u0938\u093e\u0907\u091f Safari \u092e\u0947\u0902 \u0916\u094b\u0932\u0947\u0902\u0964', '\u0924\u0940\u0928 \u092c\u093f\u0902\u0926\u0941\u0913\u0902 \u2022\u2022\u2022 \u092a\u0930 \u091f\u0948\u092a \u0915\u0930\u0947\u0902\u0964', '\u201cSafari \u092e\u0947\u0902 \u0916\u094b\u0932\u0947\u0902\u201d \u091a\u0941\u0928\u0947\u0902\u0964', 'Safari \u092e\u0947\u0902 \u201cOROLADO \u0907\u0902\u0938\u094d\u091f\u0949\u0932 \u0915\u0930\u0947\u0902\u201d \u092a\u0930 \u091f\u0948\u092a \u0915\u0930\u0947\u0902\u0964']
  };
  // 2026-10-23 (propriétaire : « la notification Installer est trop petite, on ne la voit pas ») : cette grande carte remplace
  // aussi la petite pastille « Installer » du graphique (nouvelles connexions). Toucher n'importe où sur la carte = installer
  // (Android : vraie installation de Chrome ; iPhone : les étapes « Partager → Sur l'écran d'accueil ») ; ×, « Plus tard » ou à
  // côté = fermer. Les règles (quand, combien de fois) sont dans bindInstall ; opts.onClose(true) = fermée sans installer.
  function installAskCard(opts) {
    opts = opts || {};
    try {
      if (document.getElementById('oroInstAsk')) return false;
      var lg = String(document.documentElement.lang || 'en').slice(0, 2), W = INSTASK_T[lg] || INSTASK_T.en;
      var box = document.createElement('div');
      box.id = 'oroInstAsk'; box.className = 'oro-welcome oro-inst-ask'; box.setAttribute('role', 'dialog');
      var sp = '';
      if (!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) {
        for (var i = 0; i < 18; i++) sp += '<i style="--a:' + Math.round(i * 360 / 18) + 'deg;--d:' + (110 + (i % 5) * 22) + 'px;--z:' + ((i % 7) * 0.05).toFixed(2) + 's"></i>';
      }
      var dl = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/></svg>';
      box.innerHTML = '<div class="ow-dim"></div><div class="ow-sp">' + sp + '</div><div class="ow-card"><button type="button" class="ow-x" aria-label="×">×</button>' +
        '<div class="ow-rays"></div><div class="ow-logo oia-ico"><img src="icons/logo-ring.svg?v=2790" alt=""><i>' + dl + '</i></div>' +
        '<h3 class="ow-t"></h3><p class="ow-s"></p>' +
        '<button type="button" class="ow-go oia-go">' + dl + '<span></span></button><button type="button" class="oia-later"></button></div>';
      box.querySelector('.ow-t').textContent = W[0];
      box.querySelector('.ow-s').textContent = W[1];
      box.querySelector('.oia-go span').textContent = W[2];
      box.querySelector('.oia-later').textContent = W[3];
      // Anti « toucher fantôme » : la carte arrive seule ; un doigt déjà posé (ou un 2e toucher rapide) au moment où elle
      // apparaît ne doit ni installer ni la fermer. Seul un toucher COMMENCÉ sur la carte, 0,6 s après son arrivée, compte.
      var shownAt = Date.now(), downAt = 0;
      box.addEventListener('pointerdown', function () { downAt = Date.now(); }, true);
      box.addEventListener('touchstart', function () { downAt = Date.now(); }, { capture: true, passive: true });
      var real = function (e) { return Date.now() - shownAt > 600 && (downAt > shownAt + 250 || (e && e.detail === 0)); };
      var shut = function (dismissed) {
        if (!box.parentNode || box.classList.contains('out')) return;
        box.classList.add('out');
        setTimeout(function () { if (box.parentNode) box.parentNode.removeChild(box); }, 380);
        try { if (opts.onClose) opts.onClose(!!dismissed); } catch (eC) { /* ignore */ }
      };
      var no = function (e) { if (e) { e.preventDefault(); e.stopPropagation(); } if (real(e)) shut(true); };
      box.querySelector('.ow-x').addEventListener('click', no);
      box.querySelector('.oia-later').addEventListener('click', no);
      box.querySelector('.ow-dim').addEventListener('click', no);
      box.querySelector('.ow-card').addEventListener('click', function (e) {
        if (e.target && e.target.closest && e.target.closest('.ow-x, .oia-later')) return;
        e.preventDefault(); e.stopPropagation();
        if (!real(e)) return;
        shut(false);
        if (D6.install) D6.install(); else if ($('btnInstall')) $('btnInstall').click();
      });
      document.body.appendChild(box);
      return true;
    } catch (eI) { return false; }
  }
  D6.installAskCard = installAskCard;
  // 2026-10-25 (propriétaire : « un compte qui n'a jamais déposé ne peut pas retirer : un joli message, comme Installer ») :
  // carte montrée quand le joueur LANCE son retrait (le serveur répond needDep). « Déposer maintenant » ouvre Recharger.
  var NEEDDEP_T = {
    fr: ['Retrait pas encore activé', 'Votre compte n’a encore jamais fait de dépôt. Faites un premier dépôt, de n’importe quel montant, et vos retraits seront activés, bonus et gains compris.', 'Déposer maintenant', 'Plus tard'],
    en: ['Withdrawals not activated yet', 'Your account has never made a deposit. Make a first deposit — any amount — and withdrawals unlock, bonuses and winnings included.', 'Deposit now', 'Later'],
    es: ['Retiros aún no activados', 'Tu cuenta nunca ha hecho un depósito. Haz un primer depósito — cualquier monto — y tus retiros se activan, bonos y ganancias incluidos.', 'Depositar ahora', 'Más tarde'],
    pt: ['Saques ainda não ativados', 'Sua conta nunca fez um depósito. Faça um primeiro depósito — qualquer valor — e seus saques são ativados, bônus e ganhos incluídos.', 'Depositar agora', 'Mais tarde'],
    ar: ['السحب غير مُفعّل بعد', 'لم يقم حسابك بأي إيداع بعد. قم بأول إيداع — بأي مبلغ — وسيتم تفعيل السحب، بما في ذلك المكافآت والأرباح.', 'أودِع الآن', 'لاحقًا'],
    tr: ['Para çekme henüz açık değil', 'Hesabın henüz hiç para yatırmadı. İlk yatırımını yap — herhangi bir tutar — ve para çekme açılsın, bonuslar ve kazançlar dahil.', 'Şimdi yatır', 'Sonra'],
    vi: ['Chưa kích hoạt rút tiền', 'Tài khoản của bạn chưa từng nạp tiền. Hãy nạp lần đầu — số tiền bất kỳ — để mở rút tiền, kể cả tiền thưởng và tiền thắng.', 'Nạp ngay', 'Để sau'],
    id: ['Penarikan belum aktif', 'Akunmu belum pernah melakukan deposit. Lakukan deposit pertama — berapa pun — dan penarikan aktif, termasuk bonus dan kemenangan.', 'Deposit sekarang', 'Nanti'],
    ru: ['Вывод ещё не активирован', 'С вашего аккаунта ещё не было депозитов. Сделайте первый депозит — любую сумму — и вывод откроется, включая бонусы и выигрыши.', 'Пополнить сейчас', 'Позже'],
    de: ['Auszahlung noch nicht aktiviert', 'Dein Konto hat noch nie eingezahlt. Mach eine erste Einzahlung – beliebiger Betrag – und Auszahlungen werden freigeschaltet, inklusive Boni und Gewinne.', 'Jetzt einzahlen', 'Später'],
    hi: ['निकासी अभी चालू नहीं', 'आपके खाते से अभी तक कोई जमा नहीं हुई है। पहली जमा करें — कोई भी राशि — और निकासी चालू हो जाएगी, बोनस और जीत सहित।', 'अभी जमा करें', 'बाद में'],
    zh: ['提现尚未开通', '您的账户还从未充值。完成首次充值（任意金额），即可开通提现，包括奖励和奖金。', '立即充值', '稍后']
  };
  function needDepCard() {
    try {
      if (document.getElementById('oroNeedDep')) return;
      var lg = String(document.documentElement.lang || 'en').slice(0, 2), W = NEEDDEP_T[lg] || NEEDDEP_T.en;
      var box = document.createElement('div');
      box.id = 'oroNeedDep'; box.className = 'oro-welcome oro-inst-ask oro-needdep'; box.setAttribute('role', 'dialog');
      var lock = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
      var plus = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
      box.innerHTML = '<div class="ow-dim"></div><div class="ow-card"><button type="button" class="ow-x" aria-label="×">×</button>' +
        '<div class="ow-rays"></div><div class="ow-logo oia-ico"><img src="icons/logo-ring.svg?v=2790" alt=""><i>' + lock + '</i></div>' +
        '<h3 class="ow-t"></h3><p class="ow-s"></p>' +
        '<button type="button" class="ow-go oia-go">' + plus + '<span></span></button><button type="button" class="oia-later"></button></div>';
      box.querySelector('.ow-t').textContent = W[0];
      box.querySelector('.ow-s').textContent = W[1];
      box.querySelector('.oia-go span').textContent = W[2];
      box.querySelector('.oia-later').textContent = W[3];
      var shut = function () { if (!box.parentNode || box.classList.contains('out')) return; box.classList.add('out'); setTimeout(function () { if (box.parentNode) box.parentNode.removeChild(box); }, 380); };
      box.querySelector('.ow-x').addEventListener('click', shut);
      box.querySelector('.oia-later').addEventListener('click', shut);
      box.querySelector('.ow-dim').addEventListener('click', shut);
      box.querySelector('.oia-go').addEventListener('click', function () {
        shut();
        try { if (typeof closeModal === 'function') closeModal('withdrawModal'); } catch (eC) { /* ignore */ }
        try { openDeposit(); } catch (eD) { /* ignore */ }
      });
      document.body.appendChild(box);
    } catch (eN) { /* ignore */ }
  }
  D6.needDepCard = needDepCard;
  D6.welcomeCard = welcomeCard;

  function isGuest(u) {
    u = u || user();
    return !!(u && (u.guest || String(u.email || '').indexOf('@orolado.local') >= 0));
  }

  function migrateLegacyDemo(u) {
    if (!u) return;
    var start = D6.CONFIG.DEMO_START || 1000000;
    var cur = Number(D6.Store.demoBalance(u) || 0);
    if (cur === 50000 || cur === 5000 || cur === 50000.0 || (u.guest && (cur <= 0 || cur === 50000))) {
      D6.Store.setBalanceMode(u, 'demo', start);
    }
  }

  function ensureGuest() {
    var existing = D6.Store.findByEmail('guest@orolado.local');
    if (!existing) {
      existing = D6.Store.createUser({
        id: 'guest_local',
        displayName: t('m_guest'),
        email: 'guest@orolado.local',
        phone: '0700000000',
        countryCode: '+225',
        passwordHash: 'guest',
        guest: true
      });
      existing.guest = true;
      D6.Store.saveUser(existing);
    } else {
      existing.guest = true;
      existing.mode = 'demo';
      D6.Store.saveUser(existing);
    }
    D6.Store.setSession({ userId: existing.id, at: D6.nowIso() });
    var cur = D6.Store.current();
    migrateLegacyDemo(cur);
    return D6.Store.current();
  }

  function requireAccount(msg) {
    if (!isGuest()) return true;
    if (!guardLiveTradeView()) return false;
    // v2661 (propriétaire) : d'abord le grand message « Compte réel = vrai argent » (4 étapes en images),
    // son bouton ouvre l'inscription. Sans la fenêtre (vieux téléphone) : inscription directe comme avant.
    if (!coachShow('real', function () { showAuthScreen('register', { fromReal: true }); }, true)) {
      showAuthScreen('register', { fromReal: true });
    }
    return false;
  }

  // v2763 (propriétaire) : « Retour » sur la page d'inscription ramène le visiteur EXACTEMENT où il était
  // (Social / Défie ton ami, Cadeaux, Paris, un jeu…). Chaque monde dit où revenir juste avant d'ouvrir l'inscription.
  var authReturnFn = null, authReturnAt = 0, authReturnArmed = null, authReturnRoute = null;
  // 2026-10-23 (propriétaire) : APRÈS l'inscription ou la connexion aussi, on revient là où l'on était (même page, même
  // section : Social, groupe, Paris avec le ticket, Cadeaux, jeu…), plus sur l'accueil. Même fonction que « Retour ».
  // Si la page a été rechargée entre-temps (Google), on utilise la page retenue (js/back.js) gardée dans cet onglet.
  var AUTH_RET_K = 'oro_auth_ret';
  function authReturnClear() {
    authReturnArmed = null;
    try { sessionStorage.removeItem(AUTH_RET_K); } catch (eRc) { /* ignore */ }
  }
  function authReturnDone() {
    var fn = authReturnArmed, saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(AUTH_RET_K) || 'null'); } catch (eRs) { saved = null; }
    authReturnClear();
    if (fn) { setTimeout(function () { try { fn(); } catch (eFn) { /* ignore */ } }, 150); return; }
    try { if (sessionStorage.getItem('oro_gjoin')) return; } catch (eGj) { /* ignore */ } // lien de groupe : js/live-groups.js s'en charge
    if (saved && saved.r && saved.r.s && saved.r.s !== 'trade' && saved.r.s !== 'auth' && Date.now() - (saved.t || 0) < 30 * 60 * 1000 && D6.Route && D6.Route.restore) {
      setTimeout(function () { try { D6.Route.restore(saved.r); } catch (eRr) { /* ignore */ } }, 400);
    }
  }
  function showAuthScreen(tab, opts) {
    opts = opts || {};
    authReturnArmed = (authReturnFn && Date.now() - authReturnAt < 2500) ? authReturnFn : null;
    try {
      if (authReturnArmed && authReturnRoute) sessionStorage.setItem(AUTH_RET_K, JSON.stringify({ r: authReturnRoute, t: Date.now() }));
      else sessionStorage.removeItem(AUTH_RET_K);
    } catch (eRw) { /* ignore */ }
    authReturnFn = null; authReturnRoute = null;
    try { sessionStorage.setItem('oro_auth_tab', tab === 'login' ? 'login' : 'register'); } catch (eTab) { /* ignore */ }
    showScreen('screenAuth');
    markBootReady();
    try { authFit(); } catch (eAF0) { /* ignore */ }
    setTimeout(pcAuthFit, 80);
    setTimeout(pcAuthFit, 320);
    var auth = $('screenAuth');
    if (auth) {
      auth.classList.remove('hidden');
      auth.style.setProperty('display', 'flex', 'important');
      auth.style.setProperty('pointer-events', 'auto', 'important');
      auth.style.removeProperty('visibility');
    }
    document.querySelectorAll('.auth-tab').forEach(function (el) {
      el.classList.toggle('on', el.dataset.tab === tab);
    });
    // 2026-10-31 (propriétaire) : la bannière « Apprendre à trader » est retirée de l'INSCRIPTION
    // (la place gagnée va aux cases e-mail / mot de passe / code) ; elle reste sur la CONNEXION.
    if (auth) {
      auth.classList.toggle('auth-tab-register', tab === 'register');
      auth.classList.toggle('auth-tab-login', tab !== 'register');
    }
    if ($('formLogin')) setHidden($('formLogin'), tab !== 'login');
    if ($('formRegister')) setHidden($('formRegister'), tab !== 'register');
    if (D6.ppFit) D6.ppFit(false);
    try { pcAuthFit(); } catch (ePf) { /* même taille tout de suite, dans la même image */ }
    var pitch = $('authRealPitch');
    if (pitch) {
      pitch.classList.add('hidden');
      pitch.setAttribute('hidden', '');
      pitch.textContent = '';
    }
    if (tab === 'register') metaTrack('Lead');
  }

  function markBootReady() {
    try { document.documentElement.classList.add('oro-booted'); } catch (eBoot) { /* ignore */ }
  }

  function clearAuthTabIntent() {
    try { sessionStorage.removeItem('oro_auth_tab'); } catch (eClr) { /* ignore */ }
  }

  function syncAuthQuick() {
    var q = $('authQuick');
    var trade = $('screenTrade');
    var guest = isGuest();
    if (q) q.classList.toggle('hidden', !guest);
    if (trade) trade.classList.toggle('is-guest', guest);
    if ($('btnProfile')) $('btnProfile').classList.toggle('hidden', guest);
    if ($('topbarCta')) $('topbarCta').classList.toggle('hidden', guest);
    if ($('btnOpenDeposit')) $('btnOpenDeposit').classList.toggle('hidden', guest);
    setTimeout(syncTopBtnHeight, 50);
  }

  function lockBalanceOptimistic(demo, real, ms) {
    balanceLockUntil = Date.now() + (ms || 8000);
    if (demo != null && isFinite(Number(demo)) && Number(demo) >= 0) balanceLockDemo = Number(demo);
    if (real != null && isFinite(Number(real)) && Number(real) >= 0) balanceLockReal = Number(real);
  }

  function armStakeReserve(once, stake, ms) {
    D6.stakeReserve = {
      once: D6.roundMoney(once),
      stake: D6.roundMoney(stake),
      until: Date.now() + (ms || 20000)
    };
  }

  function clearStakeReserve() {
    D6.stakeReserve = null;
  }

  D6.correctStakeReserve = function (real) {
    var r = D6.stakeReserve;
    if (!r || Date.now() > r.until) return real;
    var n = Number(real);
    if (!isFinite(n)) return real;
    // Uniquement annuler une double soustraction (n trop bas). Ne JAMAIS remonter
    // un débit serveur légitime (sinon 9$ → 10$ à l’écran).
    if (n < r.once - 0.05 && (r.once - n) <= (Number(r.stake) || 0) + 0.09) return r.once;
    return n;
  };

  function openStakeSum(mode) {
    if (D6.Engine && D6.Engine.openStakeSum) {
      return D6.Engine.openStakeSum(mode === 'real' ? 'real' : 'demo');
    }
    var sum = 0;
    try {
      var list = (D6.Engine && D6.Engine.getTrades) ? D6.Engine.getTrades(mode) : [];
      var i;
      for (i = 0; i < list.length; i++) sum += Number(list[i] && list[i].stake) || 0;
    } catch (eS) { sum = 0; }
    return D6.roundMoney ? D6.roundMoney(sum) : sum;
  }

  /** Mises encore en cours (même déjà confirmées serveur) — évite le yo-yo d’affichage. */
  function openLiveStakeSum(mode) {
    if (D6.Engine && D6.Engine.openLiveStakeSum) {
      return D6.Engine.openLiveStakeSum(mode === 'real' ? 'real' : 'demo');
    }
    if (D6.Engine && D6.Engine.liveCount) {
      var n = D6.Engine.liveCount(mode === 'real' ? 'real' : 'demo');
      if (n > 0) return n;
    }
    return openStakeSum(mode);
  }

  function openRealStake() {
    // Compter TOUTES les mises ouvertes (confirmées incluses).
    // Sinon après placeOrder OK, open=0 et un me() périmé (souvent au réveil mobile)
    // est pris pour un « dépôt » → la mise remonte à l’écran.
    return openLiveStakeSum('real');
  }

  function openLiveRealStake() {
    return openLiveStakeSum('real');
  }

  function availableStakeBalance(u, mode) {
    u = u || user();
    if (!u) return 0;
    mode = mode === 'real' ? 'real' : 'demo';
    var have = mode === 'real'
      ? (D6.Store.realBalance ? Number(D6.Store.realBalance(u)) || 0 : Number(D6.Store.balanceOf(u)) || 0)
      : Number(D6.Store.demoBalance ? D6.Store.demoBalance(u) : D6.Store.balanceOf(u)) || 0;
    // Réel : setBal ne débite pas le store → réserver les mises ouvertes (1 seule fois).
    // Démo : setBal a déjà débité → ne pas re-soustraire.
    if (mode === 'real') have = Math.max(0, have - openStakeSum('real'));
    return D6.roundMoney ? D6.roundMoney(have) : have;
  }

  /** Pendant un trade réel : seul placeOrder/settleOrder peut bouger le solde affiché.
   *  Important : un dépôt récent (holdDepositReal) ne doit PAS désactiver ce gel,
   *  sinon me()/poll remettent le solde au dépôt pendant/après le trade.
   *  Gel tant qu’un trade réel est ENCORE OUVERT (pas seulement « non confirmé »),
   *  sinon me()/poll font hésiter le solde une fois placeOrder OK.
   *  Fenêtre post-settle élargie : les téléphones rappellent me() au réveil avec un
   *  solde périmé plus haut → sans ça la mise « revient ». */
  function tradeBalanceFrozen() {
    if (openLiveRealStake() > 0.009) return true;
    if (D6.stakeReserve && Date.now() < D6.stakeReserve.until) return true;
    // Fix solde réel : 8s suffisent pour que settleOrder réponde (au lieu de 45s).
    if (lastSettleAt && lastSettleMode === 'real' && Date.now() - lastSettleAt < 45000) return true;
    var locks = getBalanceLocks();
    if (locks && Date.now() < locks.until && locks.real != null) return true;
    return false;
  }

  function getBalanceLocks() {
    return {
      until: balanceLockUntil,
      demo: balanceLockDemo,
      real: balanceLockReal
    };
  }

  function paintBalanceNow(amount, flash) {
    var el = $('balanceDisplay');
    if (!el) return;
    var text = D6.fmtFCFA(amount);
    if (lastPaintedBalance !== text) {
      el.textContent = text;
      lastPaintedBalance = text;
    }
    try {
      localStorage.setItem('oro_last_bal_txt', text);
    } catch (eBal) { /* ignore */ }
    ['fsTopBalance'].forEach(function (id) {
      var b = $(id);
      if (b) {
        b.textContent = text;
        b.hidden = false;
      }
    });
    if (flash) {
      var card = $('balanceCard');
      if (card) {
        card.classList.remove('flash');
        void card.offsetWidth;
        card.classList.add('flash');
      }
    }
    paintModeAmounts();
  }

  // Boutons DÉMO / COMPTE RÉEL : chacun affiche son solde, tout le temps. Le mode actif reprend
  // exactement le solde affiché (mêmes règles de gel pendant un trade) ; l'autre lit le solde
  // enregistré. Affichage seulement : aucun calcul d'argent ne change.
  var modeAmtLast = {};
  function paintModeAmounts() {
    try {
      var u = user();
      var guest = !u || isGuest(u);
      var real = !!(u && u.mode === 'real');
      var cur = lastPaintedBalance || ($('balanceDisplay') ? $('balanceDisplay').textContent : '');
      var demoTxt;
      var realTxt;
      if (real) {
        realTxt = cur;
        demoTxt = D6.fmtFCFA(Number(D6.Store.demoBalance ? D6.Store.demoBalance(u) : 0) || 0);
      } else {
        demoTxt = cur;
        realTxt = D6.fmtFCFA(guest ? 0 : Math.max(0, availableStakeBalance(u, 'real')));
      }
      [['modeDemoAmt', demoTxt], ['fsDemoAmt', demoTxt], ['modeRealAmt', realTxt], ['fsRealAmt', realTxt]].forEach(function (p) {
        if (!p[1] || modeAmtLast[p[0]] === p[1]) return;
        var el = $(p[0]);
        if (!el) return;
        el.textContent = p[1];
        modeAmtLast[p[0]] = p[1];
      });
      paintModeExtras(realTxt, demoTxt);
      fitModeTexts();
    } catch (eMa) { /* ignore */ }
  }
  // 2026-10-20 (QA, iPhone SE 320 px) : « COMPTE RÉEL » / « РЕАЛЬНЫЙ СЧЁТ » et les soldes ≥ 10 000 $ étaient coupés
  // (case de 64 px entre le portefeuille et le « + »). Le texte qui déborde rapetisse juste assez (au plus −40 %).
  function fitModeTexts() {
    try {
      ['#modeReal .mb-lbl', '#modeReal .mb-amt', '#modeDemo .mb-lbl', '#modeDemo .mb-amt'].forEach(function (sel) {
        var el = document.querySelector(sel);
        // 2026-11-29 : texte et écran inchangés → taille déjà bonne, rien à remesurer (moins de « tic » pendant les trades)
        var mk = el ? el.textContent + '|' + window.innerWidth + '|' + document.documentElement.classList.contains('fs-trade') + '|' + (document.documentElement.lang || '') : '';
        if (el && el.__fitK === mk) return;
        // 2026-10-21 (propriétaire : « en quittant le plein écran, le montant du compte réel grandit puis rapetisse ») : barre
        // cachée (plein écran) → on ne touche à rien ; avant, la taille ajustée était effacée pendant le plein écran et le
        // montant réapparaissait en grand puis rapetissait.
        if (!el || !el.offsetWidth || !el.getClientRects().length || document.documentElement.classList.contains('fs-trade')) return;
        el.__fitK = mk; // visible : ajusté une fois pour ce texte
        el.style.removeProperty('font-size');
        if (!el.clientWidth || el.scrollWidth <= el.clientWidth + 1) return;
        var fs = parseFloat(getComputedStyle(el).fontSize) || 12;
        el.style.setProperty('font-size', Math.max(fs * 0.6, Math.floor(fs * el.clientWidth / el.scrollWidth * 10) / 10) + 'px', 'important');
      });
    } catch (eFit) { /* ignore */ }
  }
  document.addEventListener('orolado-i18n', function () { requestAnimationFrame(fitModeTexts); });
  window.addEventListener('resize', function () { requestAnimationFrame(fitModeTexts); });
  // v2497 — DÉMO / COMPTE RÉEL : le solde qui « vit »
  // (éclat vert quand il monte, petit effet doux quand il descend). Affichage seulement.
  var modeAmtNum = {};
  function amtNum(txt) { var n = parseFloat(String(txt || '').replace(/[^0-9.,-]/g, '').replace(/,(?=\d{3}\b)/g, '').replace(',', '.')); return isFinite(n) ? n : NaN; }
  function paintModeExtras(realTxt, demoTxt) {
    [['modeDemo', demoTxt], ['modeReal', realTxt], ['fsBtnDemo', demoTxt], ['fsBtnReal', realTxt]].forEach(function (p) {
      var n = amtNum(p[1]);
      if (!isFinite(n)) return;
      var prev = modeAmtNum[p[0]];
      modeAmtNum[p[0]] = n;
      if (prev == null || Math.abs(n - prev) < 0.005) return;
      var b = $(p[0]);
      if (!b) return;
      var cls = n > prev ? 'bal-up' : 'bal-down';
      b.classList.remove('bal-up', 'bal-down');
      // v2536 — relance de l'éclat SANS « void offsetWidth » (qui forçait le recalcul de toute la page,
      // ~15 ms à chaque changement de solde) : on remet la classe deux images plus tard, même effet.
      var tok = (b._balTok || 0) + 1;
      b._balTok = tok;
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          if (b._balTok === tok) b.classList.add(cls);
        });
      });
      clearTimeout(b._balT);
      b._balT = setTimeout(function () { if (b._balTok === tok) b.classList.remove('bal-up', 'bal-down'); }, 1150);
    });
  }
  setInterval(paintModeAmounts, 1000);

  function setModeChrome(u) {
    var trade = $('screenTrade');
    if (!trade) return;
    u = u || user();
    var guest = !u || isGuest(u);
    if (u) {
      trade.classList.toggle('mode-demo', u.mode !== 'real');
      trade.classList.toggle('mode-real', u.mode === 'real');
    }
    var plus = $('btnDemoTopup');
    var real = !!(u && u.mode === 'real');
    var plusTitle = real ? (t('recharge') || 'Top up') : (t('demoTopup') || 'Top up demo');
    if (plus) {
      plus.classList.toggle('hidden', guest);
      plus.title = plusTitle;
      plus.setAttribute('aria-label', plusTitle);
    }
    var fsPlus = $('btnFsTopup');
    if (fsPlus) {
      fsPlus.classList.toggle('hidden', guest);
      fsPlus.title = plusTitle;
      fsPlus.setAttribute('aria-label', plusTitle);
    }
    document.querySelectorAll('.fs-mode-btn').forEach(function (el) {
      el.classList.toggle('on', el.dataset.mode === (real ? 'real' : 'demo'));
    });
    // Plein écran identique connecté / non inscrit : DÉMO, « + » et RÉEL toujours affichés.
    // Non inscrit : « + » et RÉEL ouvrent l'inscription (requireAccount dans openDeposit / switchMode).
    try { document.documentElement.classList.toggle('oro-guest', !!guest); } catch (eG) { /* ignore */ }
    if ($('btnFsMidPlus')) $('btnFsMidPlus').classList.remove('hidden');
    if ($('fsBtnReal')) $('fsBtnReal').classList.remove('hidden');
    modeAmtLast = {};
    paintModeAmounts();
    syncTopBtnHeight();
  }

  // Safari iPhone : sa barre flottante en bas laisse à la page plus de hauteur que Chrome, et la courbe
  // (hauteur fixe sur téléphone) laissait un vide sous ACHETER / VENDRE. On agrandit la courbe de
  // exactement ce vide, en s'arrêtant au-dessus de la barre de Safari. Chrome, Android, autres : rien.
  var UA_SAFARI_IOS = (function () {
    try {
      var ua = navigator.userAgent || '';
      var ios = /iP(hone|od|ad)/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      return ios && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS|GSA\/|FBAN|FBAV|Instagram|Line\//.test(ua);
    } catch (eUa) { return false; }
  })();
  // Marque « Safari iPhone » : la bande du bas (sous la barre flottante) n'existe que sur Safari.
  if (UA_SAFARI_IOS) { try { document.documentElement.classList.add('is-ios-safari'); } catch (eSc) { /* ignore */ } }
  var safariGapW = 0;
  var safariGapH = 0;
  function safeBottomPx() {
    try {
      var p = document.createElement('div');
      p.style.cssText = 'position:fixed;left:0;bottom:0;width:1px;height:env(safe-area-inset-bottom,0px);visibility:hidden;pointer-events:none';
      document.body.appendChild(p);
      var v = p.offsetHeight || 0;
      p.remove();
      return v;
    } catch (eSb) { return 0; }
  }
  // PC : la courbe va jusqu'au bord gauche et jusqu'en bas de l'écran (demande du propriétaire). On
  // mesure la marge qui reste et on la donne au CSS (--oro-bleed-l / --oro-bleed-b, css/galaxy.css).
  function bleedChartPc() {
    try {
      var root = document.documentElement;
      var card = document.querySelector('#tradeWrap .chart-card');
      var off = (window.innerWidth || 0) < 860 || root.classList.contains('fs-trade') || root.classList.contains('is-tv');
      if (!card || off) {
        root.style.removeProperty('--oro-bleed-l');
        root.style.removeProperty('--oro-bleed-b');
        return;
      }
      var cs = window.getComputedStyle(root);
      var curL = parseFloat(cs.getPropertyValue('--oro-bleed-l')) || 0;
      var curB = parseFloat(cs.getPropertyValue('--oro-bleed-b')) || 0;
      var r = card.getBoundingClientRect();
      if (!(r.width > 0)) return;
      var l = Math.max(0, Math.round(r.left + curL));
      var b = Math.max(0, Math.round((window.innerHeight || 0) - (r.bottom - curB)));
      if (l > 120 || b > 120) return; // mise en page inattendue : on ne touche à rien
      if (Math.abs(l - curL) >= 1) root.style.setProperty('--oro-bleed-l', l + 'px');
      if (Math.abs(b - curB) >= 1) root.style.setProperty('--oro-bleed-b', b + 'px');
    } catch (eBl) { /* ignore */ }
  }
  window.addEventListener('resize', function () { setTimeout(bleedChartPc, 60); });
  window.addEventListener('load', function () { setTimeout(bleedChartPc, 300); });
  setTimeout(bleedChartPc, 900);
  setInterval(bleedChartPc, 2000);
  // iPhone / iPad (Safari, Chrome et les autres navigateurs) : le terminal n'est pas fixé en bas comme
  // sur Android. La COURBE prend toute la place libre jusqu'au terminal, posé en bas de l'écran ;
  // ACHETER / VENDRE gardent leur taille normale. (?iosfit=1 : même calcul pour tester sur PC.)
  var IOS_ANY = (function () {
    try {
      var ua = navigator.userAgent || '';
      return /iP(hone|od|ad)/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1) ||
        /[?&]iosfit=1\b/.test(location.search);
    } catch (eIa) { return false; }
  })();
  function fillSafariGap(force) {
    if (!IOS_ANY) return;
    try {
      var html = document.documentElement;
      if (html.classList.contains('fs-trade') || html.classList.contains('is-fullscreen')) return;
      var scr = $('screenTrade');
      var pad = document.querySelector('#screenTrade #tradeWrap > .pad');
      var card = $('chart');
      var stage = $('chartStage');
      // v2362 : téléphone couché → sa propre mise en page (css/app.css, fin) ; ce calcul du portrait ne s'applique pas.
      if (scr && window.innerWidth > window.innerHeight && window.innerHeight <= 500) {
        scr.classList.remove('saf-fill');
        safariGapW = 0;
        return;
      }
      if (!scr || !pad || !card || !stage || !pad.offsetHeight || window.innerWidth >= 860) return;
      // Pas de recalcul pendant la saisie (clavier ouvert) : la page ne saute pas en tapant.
      // v2351 : MAIS si la hauteur change vraiment (barre de Safari qui grandit / rétrécit au chargement ou au
      // défilement), on recalcule : avant, le calcul fait au mauvais moment laissait une bande vide en bas.
      var typing = document.activeElement && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName || '');
      var sameW = safariGapW === window.innerWidth;
      // v2822 : la hauteur suivie est celle de l'écran de jeu lui-même (fixé sur la fenêtre) ; 2 px suffisent pour
      // recalculer (avant : 30 px de tolérance → bande vide sous ACHETER / VENDRE quand Safari rétrécissait sa barre).
      var scrH = Math.round(scr.getBoundingClientRect().height || window.innerHeight);
      var sameH = Math.abs((safariGapH || 0) - scrH) < 2;
      if (!force && sameW && (sameH || typing)) return;
      safariGapW = window.innerWidth;
      safariGapH = scrH;
      scr.classList.remove('saf-fill');
      // Safari : la page peut passer SOUS sa barre flottante (hauteur = tout l'écran) → on garde la
      // place de la barre ; sinon petite marge. Autres navigateurs iPhone : la zone de la barre d'accueil.
      var bottomRes;
      if (UA_SAFARI_IOS) {
        var fullScreenH = window.screen && window.screen.height ? window.screen.height : 0;
        var standalone = !!(window.navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches));
        var underBar = !standalone && fullScreenH > 0 && window.innerHeight >= fullScreenH - 4;
        // v2834 (propriétaire, captures Safari : « à l'actualisation la page monte, puis redescend après quelques secondes ») :
        // pendant le chargement, Safari annonce un moment la hauteur de TOUT l'écran alors que sa barre est là ; on réservait
        // alors la place de la barre sous ACHETER / VENDRE (bande vide), retirée quelques secondes plus tard. Cette mesure
        // n'est crue qu'après 3 s (les recalculs prévus après le chargement la reprennent si elle est vraie).
        if (underBar && (window.performance && performance.now ? performance.now() : 99999) < 3000) underBar = false;
        bottomRes = underBar ? (safeBottomPx() + 35) : 0; // v2836 (propriétaire) : ACHETER / VENDRE descendent contre la barre de Safari
      } else {
        bottomRes = safeBottomPx() + 4;
      }
      // v2827 : la courbe prend la place libre par la mise en page (css/galaxy.css) ; ici, seulement la place gardée
      // sous ACHETER / VENDRE (dans le terminal, même fond jusqu'en bas).
      // Le terminal touche le bas de l'écran de jeu ; si l'écran s'arrête plus haut que la fenêtre, la différence compte.
      var under = Math.max(0, Math.round(bottomRes - Math.max(0, window.innerHeight - scr.getBoundingClientRect().bottom)));
      html.style.setProperty('--ios-pad-b', under + 'px');
      html.classList.add('ios-fit');
      bumpChartLayout();
    } catch (eFg) { /* ignore */ }
  }

  // v2400 — Connexion / Inscription sur iPhone : Safari annonce TOUTE la hauteur de l'écran mais sa
  // barre flottante cache le bas. On garde la place de cette barre (saf-under) et on serre un peu les
  // cases si la vraie zone visible est petite (auth-tight). Même idée sur les autres téléphones.
  // 2026-12-12 (propriétaire : « à l'inscription, quand on descend remplir, ça rapetisse, ça vibre, ça bouge ») : sur téléphone,
  // le clavier (et la barre de Safari qui se replie) font varier la hauteur de la fenêtre à chaque case touchée ; le bloc était
  // recalculé à chaque fois (plus petit clavier ouvert, plus grand fermé). Maintenant : (1) rien n'est recalculé pendant qu'on
  // écrit dans une case ; (2) la hauteur retenue est la PLUS GRANDE vue pour cette largeur d'écran (clavier et barre ne font que
  // la réduire un moment) → une seule taille, qui ne bouge plus. Rotation / autre largeur : nouveau calcul.
  var authStW = 0, authStH = 0;
  function authTyping() {
    var ae = document.activeElement;
    return !!(ae && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName || '') && ae.closest && ae.closest('#screenAuth'));
  }
  function authStableH() {
    var w = window.innerWidth || 0, h = window.innerHeight || 0;
    if (w !== authStW) { authStW = w; authStH = 0; }
    if (!authTyping() && h > authStH) authStH = h;
    return authStH || h;
  }
  function authFit() {
    try {
      var html = document.documentElement;
      if (authTyping()) return; // clavier ouvert : la page ne change pas
      var ih = authStableH();
      var fullScreenH = window.screen && window.screen.height ? window.screen.height : 0;
      // 2026-10-21 : jamais dans l'appli iPhone installée (pas de barre de Safari ; iOS y agrandit parfois la fenêtre jusqu'au
      // bas de l'écran : « saf-under » s'allumait alors et changeait la mise en page quelques secondes plus tard)
      var under = !!(UA_SAFARI_IOS && !html.classList.contains('ios-app') && fullScreenH > 0 && ih >= fullScreenH - 4 && window.innerWidth < ih);
      html.classList.toggle('saf-under', under);
      var visible = under ? ih - safeBottomPx() - 70 : ih;
      html.classList.toggle('auth-tight', window.innerWidth < 860 && window.innerWidth < ih && (visible < 860));
    } catch (eAf) { /* ignore */ }
  }
  authFit();
  // v2575 — Connexion / Inscription sur ORDINATEUR : sur un écran peu haut (portable à 100 %), le bloc dépassait
  // et le logo était coupé en haut. On réduit tout le bloc d'un seul coup (proportionnel) pour qu'il tienne.
  function pcAuthFit() {
    try {
      var wrap = document.querySelector('#screenAuth .auth-wrap');
      if (!wrap) return;
      var scr = $('screenAuth');
      if (!scr || scr.classList.contains('hidden') || !wrap.offsetHeight) { wrap.style.zoom = ''; return; }
      if (authTyping()) return; // clavier ouvert : on garde la taille actuelle (plus de « ça rapetisse »)
      var keyNow = (window.innerWidth || 0) + 'x' + authStableH();
      if (wrap.style.zoom && pcAuthFit._key === keyNow && !pcAuthFit._force) { ppFit(true); return; } // même écran : même taille
      pcAuthFit._force = false;
      wrap.style.zoom = '';
      var measure = function () {
        var kids = wrap.children, top = Infinity, bot = -Infinity, i;
        for (i = 0; i < kids.length; i++) {
          if (!kids[i].offsetParent) continue;
          // 2026-12-01 (propriétaire : « depuis le bouton partenaires, tout vibre ») : le bouton partenaires ne compte JAMAIS ici
          // (sinon il faisait rapetisser tout le bloc à chaque clic). Sa place est réglée à part (ppFit, ci-dessous).
          if (kids[i].classList && kids[i].classList.contains('oro-pprog')) continue;
          var r = kids[i].getBoundingClientRect();
          if (r.height <= 0) continue;
          if (r.top < top) top = r.top;
          if (r.bottom > bot) bot = r.bottom;
        }
        return bot - top;
      };
      var need = measure();
      // 2026-12-01 (propriétaire : « Connexion / Inscription, ça vibre encore ») : UNE SEULE taille pour les deux onglets — on mesure
      // aussi l'autre onglet (affiché un instant sans être dessiné), et on prend le plus grand. Changer d'onglet ne change plus la
      // taille du bloc ni celle du bouton Google (avant : 2 ou 3 sauts de taille à chaque changement sur iPhone).
      try {
        var fL = $('formLogin'), fR = $('formRegister'), isReg = scr.classList.contains('auth-tab-register');
        if (fL && fR) {
          var sw = function (reg) { scr.classList.toggle('auth-tab-register', reg); scr.classList.toggle('auth-tab-login', !reg); setHidden(fL, reg); setHidden(fR, !reg); };
          sw(!isReg); var need2 = measure(); sw(isReg);
          if (need2 > need) need = need2;
        }
      } catch (eTw) { /* ignore */ }
      // 2026-10-31 (propriétaire : « rien ne doit défiler, ni Connexion ni Inscription ») : l'ajustement
      // marche maintenant AUSSI sur téléphone (avant : seulement sur ordinateur). Sur un écran trop court,
      // tout le bloc rapetisse juste ce qu'il faut pour tenir en entier — jamais de défilement, jamais coupé.
      var ih = authStableH();
      var portrait = window.innerWidth < ih;
      var under = document.documentElement.classList.contains('saf-under');
      var room = portrait ? ((under ? ih - safeBottomPx() - 70 : ih) - 14) : (ih - 56);
      if (need > 0 && room > 200 && need > room) wrap.style.zoom = String(Math.max(0.6, Math.floor(room / need * 100) / 100));
      pcAuthFit._key = keyNow;
    } catch (ePa) { /* ignore */ }
    ppFit(true);
  }
  // 2026-12-01 (propriétaire) — bouton « Programme partenaires » = dernière ligne de Connexion / Inscription, TOUJOURS dans la
  // partie visible (jamais sous la planète du bas de l'appli iPhone ni sous la barre de Safari), sans rien faire bouger :
  //  1) s'il ne tient pas, on prend d'abord les petites marges (pp-t0, pp-t1, pp-t2 : jamais la taille des cases), d'un seul coup, au moment du changement
  //     d'onglet (même image que le changement de formulaire) ;
  //  2) s'il ne tient toujours pas, il est simplement caché (pp-hide : il est le dernier, rien d'autre ne bouge).
  // hideOnly : appelé après l'ajustement général (zoom) → on ne resserre plus rien, on peut seulement cacher / montrer.
  function ppFit(hideOnly) {
    try {
      var scr = $('screenAuth');
      var wrap = document.querySelector('#screenAuth .auth-wrap');
      var pp = wrap && wrap.querySelector(':scope > .oro-pprog');
      if (!scr || !pp || scr.classList.contains('hidden') || !wrap.offsetHeight) return;
      if (authTyping()) return; // clavier ouvert : le bouton ne bouge pas
      var limit = function () {
        var ih = authStableH();
        var html = document.documentElement;
        if (html.classList.contains('saf-under')) ih = ih - safeBottomPx() - 70;
        // appli iPhone : on garde juste la place du mot « OROLADO » de la planète du bas (2026-12-01 : avant, toute la marge basse
        // du bloc était gardée : trop de vide sous le bouton).
        return ih - (html.classList.contains('ios-app') ? 42 : 1); // appli : au-dessus du mot « OROLADO » de la planète
      };
      var fits = function () { return pp.getBoundingClientRect().bottom <= limit(); };
      scr.classList.remove('pp-hide');
      if (!hideOnly) {
        // D'abord les petites marges autour du bouton (pp-t0), puis les marges entre les cases (pp-t1), puis le logo remonte dans le vide
        // entre la flèche et la langue (pp-t2). Les cases gardent leur taille tant que possible (propriétaire : « les cases doivent rester à l'aise »).
        scr.classList.remove('pp-t0', 'pp-t1a', 'pp-t1', 'pp-t2');
        ['pp-t0', 'pp-t1a', 'pp-t1', 'pp-t2'].forEach(function (c) { if (!fits() && scr.classList.contains('auth-tab-register')) scr.classList.add(c); });
      }
      // Mesure faite trop tôt (page pas encore finie au moment du clic) : on refait le calcul complet une fois, au lieu de cacher.
      if (!fits() && hideOnly && scr.classList.contains('auth-tab-register') && !scr.classList.contains('pp-t2')) { ppFit(false); return; }
      if (!fits()) scr.classList.add('pp-hide');
    } catch (ePp) { /* ignore */ }
  }
  D6.ppFit = ppFit;
  setTimeout(pcAuthFit, 400);
  window.addEventListener('resize', function () { setTimeout(pcAuthFit, 120); });
  document.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest || t.closest('input, textarea, select, label')) return; // toucher une case ne change jamais la taille du bloc
    if (t.closest('#screenAuth, #btnGoLogin, #btnGoRegister, [data-auth-tab]')) setTimeout(pcAuthFit, 120);
  }, true);
  window.addEventListener('resize', function () { setTimeout(authFit, 60); });
  window.addEventListener('orientationchange', function () { setTimeout(authFit, 300); });

  // Outil de mesure : orolado.com/?diag=1 affiche les vraies mesures de l'écran (pour régler Safari).
  // Dans l'application installée (pas de barre d'adresse) : toucher 5 fois vite « Aide » l'affiche aussi.
  var diagOn = false;
  function startDiag() {
    try {
      // 2026-10-21 : déjà ouvert → 5 touches le referment
      if (diagOn) { var old = document.getElementById('oroDiagBox'); if (old) { old.hidden = !old.hidden; } return; }
      if (!document.body) { document.addEventListener('DOMContentLoaded', startDiag); return; }
      diagOn = true;
      var box = document.createElement('div'); box.id = 'oroDiagBox';
      box.style.cssText = 'position:fixed;left:6px;top:60px;z-index:2176483647;background:rgba(0,0,0,.85);color:#0f0;font:11px/1.35 monospace;padding:6px 8px;border-radius:8px;pointer-events:none;white-space:pre';
      var probe = function (unit) {
        var p = document.createElement('div');
        p.style.cssText = 'position:fixed;left:-9px;top:0;width:1px;visibility:hidden;pointer-events:none;height:100' + unit;
        document.body.appendChild(p);
        var h = Math.round(p.getBoundingClientRect().height);
        p.remove();
        return h;
      };
      document.body.appendChild(box);
      // v2355 : mesures du dernier trade (lecture seule, visibles seulement dans cette case) : version chargée,
      // retard de la courbe, réponse du serveur, apparition du rond et nombre de fois où il bouge.
      var tr = { id: '', click: 0, conf: 0, first: 0, moves: 0, pmoves: 0, lastY: NaN, lastP: NaN, lo: NaN, hi: NaN, ride: null, dmin: 0, dmax: 0 };
      var verM = /[?&]v=(\d+)/.exec(((document.querySelector('script[src*="app.js"]') || {}).src) || '');
      try {
        var E = D6.Engine;
        var origPlace = E.placeOrder;
        E.placeOrder = function () {
          var r = origPlace.apply(E, arguments);
          if (r && r.ok && r.trade) {
            tr = { id: r.trade.id, click: performance.now(), conf: 0, first: 0, moves: 0, pmoves: 0, lastY: NaN, lastP: NaN, lo: NaN, hi: NaN, ride: D6.Chart.markDebug().ride, dmin: 1e9, dmax: 0 };
            var loopT = function () {
              if (!tr.click || performance.now() - tr.click > 6000) return;
              var m = D6.Chart.markDebug();
              var dd = E.displayDelay();
              if (dd < tr.dmin) tr.dmin = dd;
              if (dd > tr.dmax) tr.dmax = dd;
              if (m.ride && m.ride !== tr.ride) {
                if (!tr.first) tr.first = performance.now();
                var p = m.ride.entry;
                if (isFinite(tr.lastP) && Math.abs(p - tr.lastP) > 1e-9) tr.pmoves++;
                if (isFinite(tr.lastY) && Math.abs(m.markY - tr.lastY) > 1 && m.lo === tr.lo && m.hi === tr.hi) tr.moves++;
                tr.lastP = p; tr.lastY = m.markY; tr.lo = m.lo; tr.hi = m.hi;
              }
              tr.ride = m.ride;
              requestAnimationFrame(loopT);
            };
            requestAnimationFrame(loopT);
          }
          return r;
        };
        var origConf = E.confirmTrade;
        E.confirmTrade = function (id) {
          if (id === tr.id && !tr.conf) tr.conf = performance.now();
          return origConf.apply(E, arguments);
        };
      } catch (eTr) { /* ignore */ }
      // v2553 — FLUIDITÉ mesurée sur le vrai téléphone : images/s, images lentes (> 34 ms), pire image, sur 2 s.
      var fpsW = [], fpsLast = 0;
      (function fpsLoop(t) {
        if (fpsLast) fpsW.push([t, t - fpsLast]);
        fpsLast = t;
        while (fpsW.length && t - fpsW[0][0] > 2000) fpsW.shift();
        requestAnimationFrame(fpsLoop);
      })(performance.now());
      function fpsTxt() {
        if (!fpsW.length) return '-';
        var slow = 0, worst = 0, i;
        for (i = 0; i < fpsW.length; i++) { if (fpsW[i][1] > 34) slow++; if (fpsW[i][1] > worst) worst = fpsW[i][1]; }
        var cv = $('chartCanvas');
        return Math.round(fpsW.length / 2) + ' img/s, lentes ' + Math.round(slow * 100 / fpsW.length) + '%, pire ' + Math.round(worst) + 'ms' +
          '\nplein=' + (document.documentElement.classList.contains('fs-trade') ? 'oui' : 'non') + ' leger=' + (D6.lite ? 'oui' : 'non') +
          ' dpr=' + (window.devicePixelRatio || 1) + ' courbe=' + (cv ? cv.width + 'x' + cv.height : '-');
      }
      setInterval(function () {
        var pad = document.querySelector('#tradeWrap > .pad');
        var scr = $('screenTrade');
        var vv = window.visualViewport;
        var appli = !!(window.navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches));
        box.textContent = (D6.testFlags ? 'TEST=' + D6.testFlags + String.fromCharCode(10) : '') + 'FLUIDITE: ' + fpsTxt() + '\n' + 'safari=' + UA_SAFARI_IOS + ' appli=' + appli +
          '\ninner=' + window.innerWidth + 'x' + window.innerHeight +
          '\nscreen=' + (screen.width || 0) + 'x' + (screen.height || 0) +
          '\nvisual=' + (vv ? Math.round(vv.height) + ' haut=' + Math.round(vv.offsetTop) : '-') + ' defil=' + Math.round(window.scrollY || 0) + '/' + Math.round(document.body.scrollTop || 0) +
          '\nreserve=' + (getComputedStyle(document.documentElement).getPropertyValue('--ios-pad-b') || '-') + ' sous=' + (document.documentElement.classList.contains('saf-under') ? 1 : 0) +
          '\nvh=' + probe('vh') + ' dvh=' + probe('dvh') + ' svh=' + probe('svh') + ' lvh=' + probe('lvh') +
          '\nhtml=' + Math.round(document.documentElement.getBoundingClientRect().height) + ' body=' + Math.round(document.body.getBoundingClientRect().height) +
          '\nscrBas=' + (scr ? Math.round(scr.getBoundingClientRect().bottom) : '-') +
          '\nsafeBas=' + safeBottomPx() +
          '\npadBas=' + (pad ? Math.round(pad.getBoundingClientRect().bottom) : '-') +
          '\niosapp=' + (document.documentElement.classList.contains('ios-app') ? 1 : 0) + ' fullH=' + (getComputedStyle(document.documentElement).getPropertyValue('--ios-full-h') || '-') +
          ' sous=' + (getComputedStyle(document.documentElement).getPropertyValue('--ios-under') || '-') + ' sol=' + (getComputedStyle(document.documentElement).getPropertyValue('--ios-floor-top') || '-') + '/' + (getComputedStyle(document.documentElement).getPropertyValue('--ios-floor-h') || '-') +
          '\nsolEl=' + (function () { var f = document.getElementById('oroIosFloor'); if (!f) return '-'; var r = f.getBoundingClientRect(); return Math.round(r.top) + '-' + Math.round(r.bottom) + ' ' + getComputedStyle(f).display; })() +
          ' fs=' + (function () { var o = document.getElementById('fsTradeOverlay'); if (!o || !o.classList.contains('on')) return '-'; var r = o.getBoundingClientRect(); return Math.round(r.top) + '-' + Math.round(r.bottom); })() +
          '\nfill=' + ((scr || {}).className || '').indexOf('saf-fill') +
          '\nversion=' + (verM ? verM[1] : '?') + ' retard=' + (D6.Engine.displayDelay ? D6.Engine.displayDelay() : '?') +
          '\ntrade: serveur=' + (tr.conf ? Math.round(tr.conf - tr.click) : '-') + ' rond=' + (tr.first ? Math.round(tr.first - tr.click) : '-') +
          '\nbouge=' + tr.moves + ' prix=' + tr.pmoves + ' retard ' + (tr.click ? tr.dmin + '-' + tr.dmax : '-');
      }, 500);
    } catch (eDg) { /* ignore */ }
  }
  if (/[?&]diag=1\b/.test(location.search)) startDiag();

  // Plein écran : « QUITTER » au MILIEU, entre Démo et Compte réel (demande du propriétaire : tout bien droit,
  // sur mesure). Le bouton est seulement déplacé (ses actions restent les mêmes).
  (function placeFsExit() {
    try {
      var ex = document.getElementById('btnChartFsExit');
      var demo = document.getElementById('fsBtnDemo');
      if (!ex || !demo) { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', placeFsExit); return; }
      if (demo.nextElementSibling !== ex) demo.parentNode.insertBefore(ex, demo.nextElementSibling);
      document.documentElement.classList.add('fs-exit-mid');
    } catch (eFe) { /* ignore */ }
  })();

  // Écran de jeu : un double toucher rapide (ACHETER plusieurs fois, ×2, + / −…) ne zoome jamais la page.
  // Le pincement de la courbe (zoom des bougies) n'est pas touché : il est géré par le graphique.
  (function noDoubleTapZoom() {
    try {
      var lastTouch = 0;
      document.addEventListener('touchend', function (e) {
        var now = Date.now();
        if (now - lastTouch < 320 && e.target && e.target.closest &&
            e.target.closest('#screenTrade, #fsTradeOverlay') && !e.target.closest('input, textarea, select')) {
          e.preventDefault();
          // Le 2e toucher compte quand même (×2, ÷2, + / −…), sauf ACHETER / VENDRE : un double toucher
          // très rapide n'ouvre jamais deux trades par accident.
          try {
            var hit = e.target.closest('button, .qbtn, .dur-chip, .odds-chip, .asset-chip, .ind-btn, .help-badge, .lang-dd-btn, #btnProfile');
            if (hit && !hit.closest('#btnCall, #btnPut, .btn-trade, .trade-row')) hit.click();
          } catch (eC) { /* ignore */ }
        }
        lastTouch = now;
      }, { passive: false });
      document.addEventListener('dblclick', function (e) {
        if (e.target && e.target.closest && e.target.closest('#screenTrade, #fsTradeOverlay')) e.preventDefault();
      }, { passive: false });
    } catch (eDz) { /* ignore */ }
  })();

  // Application iPhone installée (écran d'accueil) : la page se prolonge jusqu'au vrai bas de l'écran et
  // tout le fond est le bleu du terminal (avant : bande sombre / noire sous ACHETER / VENDRE).
  // 2026-10-21 (propriétaire) : le calcul est fait dans index.html (window.__oroIosFloor, dès la 1re image, écran de chargement
  // compris) : hauteur du site = écran − bande du bas (jamais la fenêtre du moment : si iOS agrandit la fenêtre de l'appli
  // jusqu'au vrai bas, rien ne bouge), bande du bas = fond de page d'une seule couleur calme SOUS le site (css/galaxy.css,
  // « SOL DE L'APPLI iPhone »). Ici : seulement les recalculs (rotation, retour dans l'appli, chargement). Plus aucune mesure du terminal
  // (avant : bande posée au bas du terminal → quand iOS agrandissait la fenêtre, le dessin passait sur ACHETER / VENDRE).
  (function iosAppFloor() {
    try {
      var root = document.documentElement;
      var paintNew = window.__oroIosFloor;
      if (root.classList.contains('ios-app') && typeof paintNew === 'function') {
        if (document.body) ['background-image', 'background-repeat', 'background-position', 'background-size'].forEach(function (k) { document.body.style.removeProperty(k); });
        var soon = function () { paintNew(); requestAnimationFrame(function () { paintNew(); }); };
        if (document.body) paintNew(); else document.addEventListener('DOMContentLoaded', paintNew);
        window.addEventListener('resize', soon);
        window.addEventListener('orientationchange', function () { [60, 300, 800].forEach(function (ms) { setTimeout(paintNew, ms); }); });
        if (window.visualViewport) window.visualViewport.addEventListener('resize', soon);
        window.addEventListener('pageshow', function () { setTimeout(paintNew, 60); });
        document.addEventListener('visibilitychange', function () { if (!document.hidden) setTimeout(paintNew, 80); });
        document.addEventListener('focusout', function () { setTimeout(paintNew, 450); }, true);
        window.addEventListener('load', function () { [300, 1200, 3000].forEach(function (ms) { setTimeout(paintNew, ms); }); });
        return;
      }
      // (ancienne page index.html encore en cache, sans __oroIosFloor : ancien comportement ci-dessous)
      var ua = navigator.userAgent || '';
      var ios = /iP(hone|od|ad)/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
      var app = !!(window.navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches));
      if (!ios || !app) return;
      root.classList.add('ios-app');
      root.style.setProperty('background-color', '#0F102E', 'important');
      var floorOff = function () { try { return root.classList.contains('ol-on') || root.classList.contains('learn-on') || !!document.querySelector('.modal-backdrop.active, #liveModal.active'); } catch (eF) { return false; } };
      var paint = function () {
        try {
          // Hauteur réelle de l'écran (l'appli iPhone a une fenêtre plus courte que l'écran) : utilisée par le profil.
          // 2026-10-20 : en paysage, la hauteur de l'écran est sa petite dimension (avant : la grande, trop haut en paysage)
          var landF = (window.innerWidth || 0) > (window.innerHeight || 0);
          var scrF = screen ? (landF ? Math.min(screen.width || 0, screen.height || 0) : Math.max(screen.width || 0, screen.height || 0)) : 0;
          var fullH = Math.max(window.innerHeight || 0, scrF);
          root.style.setProperty('--ios-full-h', fullH + 'px');
          // hauteur cachée sous la fenêtre de l'appli (plein écran : ACHETER / VENDRE descendent jusque-là)
          var under = Math.max(0, Math.min(120, fullH - (window.innerHeight || 0)));
          root.style.setProperty('--ios-under', under + 'px');
          // 2026-10-20 : le petit monde de planètes est un bandeau fixé tout en bas (#oroIosFloor), haut exactement comme
          // l'espace libre sous le terminal (jamais sur ACHETER / VENDRE) ; visible aussi sous Profil, Historique, Jeux…
          // 2026-10-20 (b) : l'appli iPhone a une fenêtre plus courte que l'écran : la bande prune est SOUS la fenêtre.
          // Le terminal est « position:fixed » (offsetParent toujours nul) : on mesure sa position réelle et le bandeau
          // part du bas du terminal jusqu'au vrai bas de l'écran (comme le profil, qui descend déjà jusque-là).
          var pad = document.querySelector('#tradeWrap > .pad');
          var land = (window.innerWidth || 0) > (window.innerHeight || 0);
          var scrH = screen ? (land ? Math.min(screen.width || 0, screen.height || 0) : Math.max(screen.width || 0, screen.height || 0)) : 0;
          var screenBottom = Math.max(window.innerHeight || 0, scrH);
          if (pad && getComputedStyle(pad).display !== 'none') {
            var pb = pad.getBoundingClientRect().bottom;
            var gap = Math.round(screenBottom - pb);
            if (pb > 0 && gap > 6 && gap < 160) {
              root.style.setProperty('--ios-floor-top', Math.round(pb) + 'px');
              root.style.setProperty('--ios-floor-h', gap + 'px');
              // 2026-10-20 (c) : sur l'iPhone, cette bande est EN DEHORS de la fenêtre de la page : seul le fond de l'écran
              // (fond de html) y est dessiné. index.html pose ce fond en style direct (« background », prioritaire) : le petit
              // monde de planètes est donc posé de la même façon, exactement sous le terminal (jamais sur les boutons).
              root.style.setProperty('background-image', 'url("icons/ui/app-floor.svg?v=3494")', 'important');
              root.style.setProperty('background-repeat', 'no-repeat', 'important');
              root.style.setProperty('background-position', 'center ' + Math.round(pb) + 'px', 'important');
              root.style.setProperty('background-size', '100% ' + gap + 'px', 'important');
            }
          }
          if (document.body) {
            document.body.style.setProperty('background-color', '#0F102E', 'important');
            // 2026-10-20 (d) : le dessin est AUSSI posé tout en bas du fond du body (c'est peut-être lui qui peint la bande
            // sous la fenêtre de l'appli sur certains iPhone) ; caché derrière le site s'il ne descend pas jusque-là.
            var bh = parseInt(getComputedStyle(root).getPropertyValue('--ios-floor-h'), 10) || 56;
            document.body.style.setProperty('background-image', 'url("icons/ui/app-floor.svg?v=3494")', 'important');
            document.body.style.setProperty('background-repeat', 'no-repeat', 'important');
            document.body.style.setProperty('background-position', 'center bottom', 'important');
            document.body.style.setProperty('background-size', '100% ' + bh + 'px', 'important');
            // v2822 : plus de hauteur minimale forcée sur le body (il est fixé sur la fenêtre, css/app.css « VERROU ») :
            // une hauteur plus grande que la fenêtre poussait ACHETER / VENDRE hors de l'écran.
          }
          // v2965 (propriétaire, appli iPhone en PLEIN ÉCRAN : « petites lueurs / bulles en bas ») : en plein écran, plus aucun
          // petit monde de planètes en fond de la page (html et body) ; il revient en quittant le plein écran.
          // v3702 (propriétaire : « la bande de planètes doit être SEULEMENT sur l'écran de trading et le profil ») : chargement,
          // fenêtres (Social, Cadeaux, Paris, Jeux, Recharger, Retrait, historiques…) et guide → plus de dessin en bas.
          if (root.classList.contains('fs-trade') || floorOff()) {
            root.style.setProperty('background-image', 'none', 'important');
            if (document.body) document.body.style.setProperty('background-image', 'none', 'important');
          }
        } catch (eP) { /* ignore */ }
      };
      if (document.body) paint(); else document.addEventListener('DOMContentLoaded', paint);
      window.addEventListener('resize', paint);
      var lastOff = null;
      setInterval(function () { var o = floorOff(); if (o !== lastOff) { lastOff = o; paint(); } }, 400);
      // v2965 : entrée / sortie du plein écran (classe fs-trade) → fond repeint tout de suite
      try {
        var wasFs = root.classList.contains('fs-trade');
        new MutationObserver(function () {
          var fsNow = root.classList.contains('fs-trade');
          if (fsNow !== wasFs) { wasFs = fsNow; paint(); }
        }).observe(root, { attributes: true, attributeFilter: ['class'] });
      } catch (eMo) { /* ignore */ }
      // 2026-10-21 : garde anti-défilement retirée avec l'essai « page plus haute » (annulé).
      window.addEventListener('load', function () { [300, 1200, 3000].forEach(function (ms) { setTimeout(paint, ms); }); });
    } catch (eIa) { /* ignore */ }
  })();
  // 2026-10-21 (propriétaire) : ouverture par 5 touches RETIRÉE (même admin) — seulement orolado.com/?diag=1 si besoin
  false && (function diagByTaps() {
    var taps = [], signTaps = [];
    var count = function (arr) {
      var now = Date.now();
      while (arr.length && now - arr[0] > 2500) arr.shift();
      arr.push(now);
      // 2026-10-21 (propriétaire) : le panneau de mesures (5 touches) seulement pour le compte ADMIN, jamais pour les joueurs
      if (arr.length >= 5) {
        arr.length = 0;
        var au = null; try { au = user(); } catch (eU) { au = null; }
        if (au && (au.role === 'admin' || au.isAdmin === true || String(au.email || '').toLowerCase() === 'admin@orolado.com')) startDiag();
      }
    };
    document.addEventListener('click', function (e) {
      try {
        if (!e.target || !e.target.closest || !e.target.closest('#btnHelp')) return;
        count(taps);
      } catch (eTp) { /* ignore */ }
    }, true);
    // 2026-10-20 : aussi 5 touches rapides sur « OROLADO .com » au-dessus de la courbe (visiteurs : pas de bouton Aide ;
    // la courbe ne donne pas de « click », on écoute le doigt lui-même)
    document.addEventListener('touchend', function (e) {
      try {
        var t = e.changedTouches && e.changedTouches[0]; if (!t) return;
        // 2026-10-21 (propriétaire) : jamais quand un jeu / une fenêtre est ouvert par-dessus (on tapait dans le jeu de tir)
        if (document.querySelector('.modal-backdrop.active, #casinoModal.active')) return;
        var top0 = document.elementFromPoint ? document.elementFromPoint(t.clientX, t.clientY) : null;
        if (top0 && top0.closest && top0.closest('.modal-backdrop, #casinoModal')) return;
        var hit = false;
        document.querySelectorAll('.oro-sign').forEach(function (sg) {
          var r = sg.getBoundingClientRect();
          if (r.width && t.clientX >= r.left - 10 && t.clientX <= r.right + 10 && t.clientY >= r.top - 14 && t.clientY <= r.bottom + 14) hit = true;
        });
        if (hit) count(signTaps);
      } catch (eTs) { /* ignore */ }
    }, { capture: true, passive: true });
  })();
  if (IOS_ANY) {
    // v2822 : l'écran de jeu change de taille (barre de Safari qui grandit / rétrécit, rotation) → recalcul tout de suite
    try {
      if (window.ResizeObserver && $('screenTrade')) {
        var sgT = 0;
        new ResizeObserver(function () { clearTimeout(sgT); sgT = setTimeout(function () { fillSafariGap(false); }, 40); }).observe($('screenTrade'));
      }
    } catch (eRoSg) { /* ignore */ }
    window.addEventListener('resize', function () { setTimeout(function () { fillSafariGap(false); }, 150); });
    window.addEventListener('orientationchange', function () { setTimeout(function () { fillSafariGap(true); }, 400); });
    window.addEventListener('load', function () { [300, 1000, 2500, 5000].forEach(function (ms) { setTimeout(function () { fillSafariGap(true); }, ms); }); }); // v2573 : recalculs en plus (barre de Safari qui rétrécit après le chargement)
    // v2429 — ACHETER / VENDRE parfois cachés sous la barre de Safari (il fallait fermer la page) : la hauteur
    // de la courbe était calculée une seule fois ; si la barre du haut grandit APRÈS (tuiles « Cadeaux » qui
    // apparaissent, police chargée…), tout descendait. Toutes les 1,5 s (presque rien) : si le haut de la courbe
    // a bougé ou si ACHETER / VENDRE dépassent du bas visible, on refait le calcul.
    var lastChartTop = -1, lastSafFix = 0;
    setTimeout(function () { try { lastChartTop = Math.round($('chart').getBoundingClientRect().top); } catch (eLt) { /* ignore */ } }, 1200);
    setInterval(function () {
      try {
        if (document.hidden) return;
        var html = document.documentElement;
        // Safari ne prévient pas toujours quand sa barre du bas apparaît / disparaît (après une fenêtre fermée,
        // un défilement…) : on revérifie ici « page sous la barre » ; si ça change, on refait la mise en page.
        var wasUnder = html.classList.contains('saf-under');
        authFit();
        if (wasUnder !== html.classList.contains('saf-under')) { lastSafFix = Date.now(); fillSafariGap(true); }
        if (html.classList.contains('fs-trade') || html.classList.contains('is-fullscreen')) return;
        var card = $('chart'), pad = document.querySelector('#screenTrade #tradeWrap > .pad');
        if (!card || !pad || !pad.offsetHeight || window.innerWidth >= 860) return;
        var top = Math.round(card.getBoundingClientRect().top);
        var padBottom = pad.getBoundingClientRect().bottom;
        var vis = window.visualViewport ? window.visualViewport.height + window.visualViewport.offsetTop : window.innerHeight;
        var typing = document.activeElement && /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement.tagName || '');
        if (typing) return;
        var moved = lastChartTop >= 0 && Math.abs(top - lastChartTop) > 2;
        // Boutons qui dépassent : au plus un recalcul toutes les 8 s (jamais de boucle qui ferait trembler la courbe).
        var hidden = padBottom > vis + 2 && Date.now() - lastSafFix > 8000;
        if (moved || hidden) { lastSafFix = Date.now(); fillSafariGap(true); }
        lastChartTop = Math.round(card.getBoundingClientRect().top);
      } catch (eWt) { /* ignore */ }
    }, 1500);
  }

  // « Aide », le drapeau (et le profil si connecté) prennent exactement la hauteur de « Connexion »
  // (non inscrit) ou de « Recharger » (connecté), selon l'écran.
  function syncTopBtnHeight() {
    try {
      var ref = isGuest() ? $('btnGoLogin') : $('btnOpenDeposit');
      var scr = $('screenTrade');
      if (!ref || !scr) return;
      var h = ref.offsetHeight;
      if (h > 0) scr.style.setProperty('--oro-top-h', h + 'px');
      // Connecté : le bord droit du profil s'aligne sur le bord droit de la case du solde.
      // Le profil rétrécit de ce qui dépasse, la marge droite reprend la même place
      // (« Recharger » garde sa taille).
      scr.style.removeProperty('--oro-prof-w');
      scr.style.removeProperty('--oro-act-mr');
      scr.classList.remove('prof-fit');
      var prof = $('btnProfile');
      var card = $('balanceCard');
      if (!isGuest() && prof && card && prof.offsetWidth > 0 && card.offsetWidth > 0) {
        var over = prof.getBoundingClientRect().right - card.getBoundingClientRect().right;
        if (over > 0.5) {
          var acts = prof.parentNode;
          var mr = acts ? (parseFloat(getComputedStyle(acts).marginRight) || 0) : 0;
          scr.style.setProperty('--oro-prof-w', Math.max(36, prof.offsetWidth - over).toFixed(1) + 'px');
          scr.style.setProperty('--oro-act-mr', (mr + over).toFixed(1) + 'px');
          scr.classList.add('prof-fit');
        }
      }
    } catch (eH) { /* ignore */ }
  }

  function wagerLockFifo(deposits, done) {
    var pool = D6.roundMoney(Number(done) || 0);
    var lock = 0;
    var i;
    for (i = 0; i < deposits.length; i++) {
      var amt = D6.roundMoney(Number(deposits[i]) || 0);
      if (amt <= 0.009) continue;
      var need = D6.roundMoney(amt * 2);
      if (pool + 0.001 >= need) pool = D6.roundMoney(pool - need);
      else { lock = D6.roundMoney(lock + amt); pool = 0; }
    }
    return lock;
  }

  function wagerStatus(u) {
    u = u || user();
    var deposits = Number(u && u.realDepositTotal) || 0;
    var mult = (D6.CONFIG && D6.CONFIG.WAGER_MULTIPLIER) || 2;
    var required = D6.roundMoney(Math.max(0, deposits) * mult);
    var done = Number(u && (u.totalWageredSinceDeposit != null ? u.totalWageredSinceDeposit : u.realStakeVolume)) || 0;
    if (lastServerWager && Number(lastServerWager.done) > done) done = Number(lastServerWager.done);
    if (u) {
      u.requiredWagering = required;
      u.totalWageredSinceDeposit = done;
    }
    var left = Math.max(0, D6.roundMoney(required - done));
    var pct = required > 0 ? Math.min(100, Math.round((done / required) * 100)) : 100;
    var bal = 0;
    try { bal = realWithdrawBalance(u); } catch (eBal) { bal = Number(u && D6.Store && D6.Store.realBalance ? D6.Store.realBalance(u) : 0) || 0; }
    if (!isFinite(bal) || bal < 0) bal = 0;
    var last = Number(u && u.lastDepositAmount) || 0;
    if (!(last > 0.009) && lastServerWager && Number(lastServerWager.last) > 0.009) {
      last = Number(lastServerWager.last);
    }
    var old = Math.max(0, deposits - last);
    var uncovered = Math.max(0, deposits - (done / 2));
    var slices = (lastServerWager && Array.isArray(lastServerWager.slices) && lastServerWager.slices.length)
      ? lastServerWager.slices
      : null;
    var locked;
    var perDep = !!(lastServerWager && lastServerWager.perDeposit && isFinite(lastServerWager.locked));
    if (perDep) {
      // 2026-12-19 : mise ×2 comptée APRÈS chaque dépôt (calcul du serveur, orolado_wager_lock_marks)
      locked = Math.min(bal, Math.max(0, lastServerWager.locked));
      left = locked > 0.009 ? Math.max(0, D6.roundMoney(Number(lastServerWager.left) || 0)) : 0;
      if (left > 0 && required > 0) pct = Math.min(99, Math.max(0, Math.round(((required - left) / required) * 100)));
    } else if (required <= 0.009 || done + 0.001 >= required) {
      locked = 0;
    } else if (slices) {
      locked = Math.min(bal, wagerLockFifo(slices, done));
    } else if (last > 0.009 && old > 0.009 && done + 0.001 >= old) {
      var extra = Math.max(0, done - old);
      locked = extra + 0.001 >= last * 2 ? 0 : Math.min(bal, last);
    } else {
      locked = Math.min(bal, uncovered);
    }
    locked = D6.roundMoney(Math.max(0, locked));
    var free = D6.roundMoney(Math.max(0, bal - locked));
    var msg = depositWagerText();
    return {
      ok: left <= 0,
      canWithdraw: free > 0.009,
      required: required,
      done: done,
      left: left,
      pct: pct,
      locked: locked,
      free: free,
      msg: msg
    };
  }

  function depositWagerText() {
    var s = t('wagerBlocked');
    if (!s || s === 'wagerBlocked') {
      s = 'You must wager 2x your deposit before you can withdraw.';
    }
    return s;
  }

  function ensureDepositWagerNote(parent, id) {
    var el = $(id);
    if (el) return el;
    if (!parent) return null;
    el = document.createElement('p');
    el.id = id;
    el.className = 'hint-min deposit-wager-note';
    parent.appendChild(el);
    return el;
  }

  function paintDepositWagerNotes() {
    ['depositWagerNote', 'depositWagerNoteOk', 'depositWagerNoteSuccess'].forEach(function (id) {
      var el = $(id);
      if (!el) return;
      el.textContent = '';
      el.hidden = true;
      el.style.display = 'none';
    });
  }

  function announceDepositWager(forceToast) {
    paintDepositWagerNotes();
    if (forceToast) toast(depositWagerText(), '', 5200);
  }

  function fmtTimerLeft(sec) {
    sec = Math.max(0, Number(sec) || 0);
    if (sec >= 60) {
      var m = Math.floor(sec / 60);
      var s = Math.floor(sec % 60);
      return m + ':' + (s < 10 ? '0' : '') + s;
    }
    return sec.toFixed(1) + 's';
  }
  function t(k) { return D6.I18N.t(k); }
  // Message affiché au joueur : les textes français connus passent dans sa langue.
  function L(m) { return (D6.I18N && D6.I18N.msg) ? D6.I18N.msg(m) : m; }
  function mapAssetId(id) {
    if (id === 'boom300' || id === 'pulseai') return 'titanpulse';
    if (D6.CONFIG && D6.CONFIG.ASSETS && D6.CONFIG.ASSETS[id]) return id;
    return 'v100';
  }
  function assetId(u) { return mapAssetId((u && u.assetId) || 'v100'); }

  function showScreen(name) {
    ['screenAuth', 'screenTrade', 'screenAdmin'].forEach(function (id) {
      var el = $(id);
      if (!el) return;
      var hide = id !== name;
      el.classList.toggle('hidden', hide);
      if (hide) {
        el.style.setProperty('display', 'none', 'important');
      } else {
        el.style.removeProperty('visibility');
        el.style.removeProperty('pointer-events');
        el.style.setProperty('display', 'flex', 'important');
        el.style.setProperty('pointer-events', 'auto', 'important');
      }
    });
    if (name !== 'screenTrade') closeDrawer();
    else {
      setTimeout(syncTopBtnHeight, 50);
      setTimeout(function () { fillSafariGap(true); }, 300);
    }
    metaPageView(name);
  }

  // Sous la barre de solde (~75px), jamais collé en haut du header.
  function placeToast(el) {
    var top = 75;
    var trade = document.getElementById('screenTrade');
    if (trade && !trade.classList.contains('hidden')) {
      var mark = document.getElementById('balanceCard') || document.querySelector('.topbar');
      if (mark) {
        var r = mark.getBoundingClientRect();
        if (r.bottom > 40) top = Math.round(r.bottom) + 10;
      }
    }
    el.style.setProperty('top', Math.max(70, Math.min(top, 220)) + 'px', 'important');
  }

  // 2026-12-08 (propriétaire) : « Solde insuffisant » ne cache plus le menu du haut (« Jeux ») : sur l'écran de trading, il
  // s'affiche au MILIEU de l'espace entre la ligne du solde (bouton « + ») et les logos des marchés (BAAL…).
  function placeBalToast(el) {
    try {
      var trade = document.getElementById('screenTrade'), de = document.documentElement;
      if (!trade || trade.classList.contains('hidden') || de.classList.contains('fs-trade') || de.classList.contains('is-fullscreen')) return;
      var pl = document.getElementById('msPlus') || document.getElementById('modeSwitcher'), ab = document.getElementById('assetBar');
      if (!pl || !ab) return;
      var r1 = pl.getBoundingClientRect(), ico = ab.querySelector('img,svg') || ab, ri = ico.getBoundingClientRect();
      if (!(r1.height > 0) || !(ri.height > 0) || r1.bottom < 30 || ri.top < r1.bottom - 4) return;
      var art = ri.top + ri.height * 0.18; // le dessin du logo commence un peu sous le bord de sa case
      var h = el.offsetHeight || 30, mid = (r1.bottom + art) / 2;
      el.style.setProperty('top', Math.round(mid - h / 2) + 'px', 'important');
    } catch (e) { /* place par défaut */ }
  }

  function isSilentTradeMsg(msg) {
    var s = String(msg || '');
    return /anti-bot|slow down|ralentissez|limite atteinte|trades max/i.test(s);
  }

  var bannedKickLock = false;
  function isBannedPayload(r) {
    return !!(r && (r.banned || r.kind === 'suspended' || r.kind === 'deleted'));
  }
  function hardLogout(msg) {
    if (bannedKickLock) return;
    bannedKickLock = true;
    if (msg) toast(msg, 'err', 10000);
    try { if (D6.Chart && D6.Chart.stop) D6.Chart.stop(); } catch (eStop) { /* ignore */ }
    Promise.resolve()
      .then(function () {
        if (D6.Auth && D6.Auth.logout) return D6.Auth.logout();
        if (D6.Supabase && D6.Supabase.signOut) return D6.Supabase.signOut();
      })
      .catch(function () { /* ignore */ })
      .then(function () {
        try { ensureGuest(); enterApp(); } catch (eEnt) { /* ignore */ }
        bannedKickLock = false;
      });
  }
  // v3559 : le serveur renvoie le motif de suspension standard en français → message dans la langue du joueur (anglais par défaut)
  var BAN_T = {
    en: 'Your account has been suspended for breaking the terms of use. If you think this is a mistake, contact OROLADO support.',
    fr: 'Votre compte a été suspendu pour non-respect des règles d’utilisation. Si vous pensez qu’il s’agit d’une erreur, contactez le support OROLADO.',
    es: 'Tu cuenta ha sido suspendida por incumplir las condiciones de uso. Si crees que es un error, contacta con el soporte de OROLADO.',
    pt: 'Sua conta foi suspensa por violar os termos de uso. Se acha que é um erro, contate o suporte OROLADO.',
    ar: 'تم تعليق حسابك بسبب مخالفة شروط الاستخدام. إذا كنت تعتقد أن هذا خطأ، تواصل مع دعم OROLADO.',
    tr: 'Hesabın kullanım koşullarını ihlal ettiği için askıya alındı. Bunun bir hata olduğunu düşünüyorsan OROLADO desteğiyle iletişime geç.',
    vi: 'Tài khoản của bạn đã bị tạm khóa do vi phạm điều khoản sử dụng. Nếu bạn nghĩ đây là nhầm lẫn, hãy liên hệ hỗ trợ OROLADO.',
    id: 'Akun Anda ditangguhkan karena melanggar ketentuan penggunaan. Jika menurut Anda ini kesalahan, hubungi dukungan OROLADO.',
    ru: 'Ваш аккаунт заблокирован за нарушение правил использования. Если вы считаете это ошибкой, свяжитесь с поддержкой OROLADO.',
    de: 'Dein Konto wurde wegen Verstoßes gegen die Nutzungsbedingungen gesperrt. Wenn du das für einen Fehler hältst, kontaktiere den OROLADO-Support.',
    hi: 'उपयोग की शर्तों का उल्लंघन करने के कारण आपका खाता निलंबित कर दिया गया है। अगर आपको लगता है कि यह गलती है, तो OROLADO सहायता से संपर्क करें।',
    zh: '您的账户因违反使用条款已被暂停。如认为有误，请联系 OROLADO 客服。'
  };
  function lang2() { return String(document.documentElement.lang || 'en').slice(0, 2); }
  function watchBan(r) {
    if (!isBannedPayload(r)) return false;
    var why = String(r.reason || '');
    if (!why || /suspendu pour non-respect/i.test(why)) why = BAN_T[lang2()] || BAN_T.en;
    hardLogout(why);
    return true;
  }
  // Session vraiment expirée : on revérifie une fois, puis écran de connexion
  // avec un message doux (au plus une fois par minute, jamais pour un invité).
  var sessionCheckBusy = false;
  var sessionPromptAt = 0;
  document.addEventListener('orolado-session-expired', function () {
    var u = user();
    if (!u || isGuest(u) || sessionCheckBusy || bannedKickLock) return;
    if (Date.now() - sessionPromptAt < 60000) return;
    var tokAtFail = D6.Api && D6.Api.token ? D6.Api.token() : '';
    if (!tokAtFail) return;
    sessionCheckBusy = true;
    setTimeout(function () {
      D6.Api.post('me', {}).then(function (r) {
        if (watchBan(r)) return;
        if (r && r.ok) return;
        if (!r || !r.sessionExpired) return;
        if (D6.Api.token() !== tokAtFail) return;
        sessionPromptAt = Date.now();
        Promise.resolve(D6.Auth && D6.Auth.logout ? D6.Auth.logout() : null)
          .catch(function () { /* ignore */ })
          .then(function () {
            try { ensureGuest(); enterApp(); } catch (eEnt) { /* ignore */ }
            // v2666 — plus de petite notification « Session expirée » (propriétaire) : la page de connexion suffit.
            showAuthScreen('login');
          });
      }).catch(function () { /* ignore */ }).then(function () { sessionCheckBusy = false; });
    }, 1500);
  });
  var banWatchTimer = 0;
  var screenWakeLock = null;
  function adoptWagerBook(remote) {
    var u = user();
    if (!u || !remote) return;
    var ru = remote.user || {};
    var w = remote.wager;
    if (w && typeof w === 'object') {
      lastServerWager = {
        free: Number(w.free),
        locked: Number(w.locked),
        done: Number(w.done),
        required: Number(w.required),
        last: Number(w.last),
        perDeposit: !!w.perDeposit,
        left: Number(w.left),
        slices: Array.isArray(w.slices) ? w.slices.map(function (n) { return Number(n) || 0; }).filter(function (n) { return n > 0.009; }) : [],
        at: Date.now()
      };
    }
    var changed = false;
    var remLast = Number(ru.lastDepositAmount || (w && w.last) || 0);
    if (remLast > 0.009 && remLast >= (Number(u.lastDepositAmount) || 0)) {
      u.lastDepositAmount = remLast;
      changed = true;
    }
    var remDep = Number(ru.realDepositTotal) || 0;
    if (remDep > (Number(u.realDepositTotal) || 0) + 0.009) {
      u.realDepositTotal = remDep;
      changed = true;
    }
    var remStake = Number(ru.realStakeVolume) || 0;
    if (remStake > (Number(u.realStakeVolume) || 0) + 0.009) {
      u.realStakeVolume = remStake;
      u.totalWageredSinceDeposit = Number(ru.totalWageredSinceDeposit != null ? ru.totalWageredSinceDeposit : remStake);
      changed = true;
    }
    if (changed) D6.Store.saveUser(u);
  }
  function applyQuietVault(remote) {
    if (!remote || !remote.ok || !remote.vault || !user()) return;
    var incoming = Number(remote.vault.real);
    if (D6.correctStakeReserve) incoming = D6.correctStakeReserve(incoming);
    var local = D6.Store.realBalance ? Number(D6.Store.realBalance(user())) : 0;
    var incomingDep = Number(remote.user && remote.user.realDepositTotal) || 0;
    var localDep = Number(user().realDepositTotal) || 0;
    var remoteHigher = isFinite(incoming) && incoming > local + 0.009;
    if (incomingDep > localDep + 0.009) {
      setTimeout(function () { metaSendPend(true); }, 4000);
      D6.holdDepositReal = true;
      setTimeout(function () { D6.holdDepositReal = false; }, 25000);
    }
    var open = openRealStake();
    if (remoteHigher && open > 0 && incoming > local + open + 0.009) {
      D6.holdDepositReal = true;
      setTimeout(function () { D6.holdDepositReal = false; }, 25000);
    }
    // Trade ouvert (confirmé ou non) : jamais écraser avec me/poll.
    if (open > 0.009 || openLiveRealStake() > 0.009) return;
    if (tradeBalanceFrozen() && !D6.holdDepositReal) return;
    // Hausse sans dépôt réel (holdDepositReal) = me() périmé, surtout mobile — ignorer.
    // 2026-12-09 : sauf juste après un 0 accepté (10 min) : si ce 0 était faux, le vrai solde revient à la lecture suivante.
    var undoZero = remoteHigher && local <= 0.009 && D6.zeroAt && Date.now() - D6.zeroAt < 600000;
    if (remoteHigher && !D6.holdDepositReal && !undoZero) return;
    var locks = getBalanceLocks();
    var fixingDouble = D6.stakeReserve && Date.now() < D6.stakeReserve.until && Math.abs(incoming - D6.stakeReserve.once) <= 0.05;
    if (locks && Date.now() < locks.until && !remoteHigher && !fixingDouble && !D6.holdDepositReal) return;
    if (!isFinite(incoming) || incoming < 0) return;
    var zeroOk = false;
    if (incoming <= 0.009 && local > 0.009 && !D6.holdDepositReal) {
      if (!serverZeroConfirmed(local)) return;
      zeroOk = true;
    } else D6.zeroSeen = null;
    if (Math.abs(incoming - local) <= 0.009) return;
    if (adoptOfficialVault(remote.vault, { fromMe: true, allowRaise: !!D6.holdDepositReal || !!undoZero, force: !!D6.holdDepositReal || !!undoZero, allowZero: zeroOk })) {
      if (zeroOk) D6.zeroAt = Date.now(); else if (undoZero) D6.zeroAt = 0;
      updateBalance(false);
    }
  }
  // 2026-12-09 (propriétaire : joueur à 0 $ sur le serveur, l'appli montrait encore 3 $ → « Pari refusé » sans comprendre) :
  // un 0 du serveur n'était JAMAIS cru quand le téléphone montrait plus (protection contre un « 0 » qui clignote). Maintenant :
  // deux lectures à 0 à au moins 10 s d'écart (2 min au plus), sans trade ouvert, même solde local → le 0 est le vrai solde.
  function serverZeroConfirmed(local) {
    var z = D6.zeroSeen, now = Date.now();
    if (!z || now - z.at > 120000 || Math.abs(z.local - local) > 0.009) { D6.zeroSeen = { at: now, local: local }; return false; }
    if (now - z.at < 10000) return false;
    D6.zeroSeen = null;
    return true;
  }
  function holdScreenAwake() {
    if (!navigator.wakeLock || !navigator.wakeLock.request) return;
    if (document.hidden) return;
    navigator.wakeLock.request('screen').then(function (lock) {
      screenWakeLock = lock;
      lock.addEventListener('release', function () { screenWakeLock = null; });
    }).catch(function () { /* ignore */ });
  }
  function resumeAfterSleep() {
    try { if (window.oroPurgeDeadOverlays) window.oroPurgeDeadOverlays(); } catch (e0) { /* ignore */ }
    try { unlockPointerLayers(); } catch (e1) { /* ignore */ }
    holdScreenAwake();
    var u = user();
    if (u && D6.Engine.flushSettlements) {
      try { D6.Engine.flushSettlements(u); } catch (eF) { /* ignore */ }
    }
    // Mobile : visibilitychange tire me() au réveil — ne pas le faire pendant un trade
    // (sinon solde périmé plus haut = faux « retour » de mise).
    if (!tradeBalanceFrozen()) refreshRemoteVault();
    checkDepositReturn();
    try { if (D6.Chart && D6.Chart.resize) D6.Chart.resize(); } catch (e2) { /* ignore */ }
  }
  var oxaRecheckAt = 0;
  function startBanWatch() {
    if (banWatchTimer) return;
    function pollMe() {
      if (document.hidden) return;
      var u = user();
      if (!u || (typeof isGuest === 'function' && isGuest(u))) return;
      if (!(D6.Api && D6.Api.token && D6.Api.token())) return;
      // Dépôts crypto : le serveur redemande à OxaPay (au plus toutes les 2 min) ; un dépôt
      // rattrapé arrive ensuite par me() comme d'habitude.
      if (Date.now() - oxaRecheckAt > 120000) {
        oxaRecheckAt = Date.now();
        D6.Api.post('oxapayRecheck', {}, 30000).catch(function () { /* ignore */ });
      }
      D6.Api.post('me', {}).then(function (r) {
        if (watchBan(r)) return;
        adoptWagerBook(r);
        applyQuietVault(r);
        mirrorOtherDeviceTrades(r);
        // v2343 : démo rechargée par le serveur (solde sous 1 000 $, une fois par 24 h).
        if (r && r.ok && r.demoRefilled && r.vault && r.vault.demo != null && D6.Store.setBalanceMode) {
          D6.Store.setBalanceMode(u, 'demo', Number(r.vault.demo));
          updateBalance(false);
          toast(t('demoRefilled'), 'ok', 3500);
        }
        if (r && r.ok && r.vault && r.vault.real != null) {
          var incomingDep = Number(r.user && r.user.realDepositTotal) || 0;
          var localDep = Number(u.realDepositTotal) || 0;
          if (incomingDep > localDep + 0.009) {
            recvFresh = {};
            applyOfficialReal(Number(r.vault.real), { fromMe: true, allowRaise: true, force: true });
            updateBalance(false);
          }
        }
      }).catch(function () { /* ignore */ });
    }
    // 2026-10-20 (propriétaire : « le site ralentit quand il y a du monde ») : chaque « me » interroge aussi la banque
    // (Supabase). Toutes les 8 s × 30 joueurs, le serveur saturait et la connexion attendait son tour. 20 s suffisent
    // (dépôt / bannissement vus au plus 20 s après) ; et dès qu'on revient sur le site, la vérification part tout de suite.
    banWatchTimer = setInterval(pollMe, 20000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) setTimeout(pollMe, 400); });
    // Trades réels lancés depuis un autre appareil : vérification légère toutes les 3 s,
    // seulement en compte réel et page à l'écran (le serveur reste tranquille).
    var openBusy = false;
    setInterval(function () {
      if (document.hidden || openBusy) return;
      var u = user();
      if (!u || isGuest(u) || u.mode !== 'real') return;
      if (!(D6.Api && D6.Api.token && D6.Api.token())) return;
      openBusy = true;
      D6.Api.post('openTrades', {}, 6000).then(function (r) {
        openBusy = false;
        mirrorOtherDeviceTrades(r);
      }, function () { openBusy = false; });
    }, 12000); // 2026-10-20 : 3 s → 12 s (trades lancés depuis un AUTRE appareil seulement ; allège beaucoup le serveur)
    holdScreenAwake();
  }

  // v3047 : notification = 1 ligne, sinon 2 lignes bien remplies (jamais « une ligne + 2 mots ») ;
  // texte plus petit seulement s'il faudrait 3 lignes ; la carte se resserre sur le texte.
  function fitToast(el, txt, on) {
    if (!on || !txt) return;
    try {
      var lh = function () { return parseFloat(getComputedStyle(txt).lineHeight) || 17; };
      var lines = function () { return Math.round(txt.getBoundingClientRect().height / lh()); };
      var sizes = [13.5, 12.5, 11.5];
      for (var i = 0; i < sizes.length; i++) {
        el.style.setProperty('--toast-fs', sizes[i] + 'px');
        if (lines() <= 2) break;
      }
      var n = lines();
      if (n < 2) return;
      var full = el.getBoundingClientRect().width;
      var lo = Math.round(full * 0.5), hi = Math.round(full);
      while (hi - lo > 2) {
        var mid = (lo + hi) >> 1;
        el.style.setProperty('width', mid + 'px', 'important');
        if (lines() > n || txt.scrollWidth > txt.clientWidth + 1) lo = mid; else hi = mid;
      }
      el.style.setProperty('width', hi + 'px', 'important');
    } catch (eFit) { el.style.removeProperty('width'); }
  }

  function toast(msg, kind, ms) {
    if (isSilentTradeMsg(msg)) return;
    // v2326 : texte court sur une ligne quand il existe (notifications par-dessus l'écran)
    var shortTxt = null;
    try { shortTxt = D6.I18N && D6.I18N.short ? D6.I18N.short(msg) : null; } catch (eSh) { shortTxt = null; }
    msg = shortTxt || L(msg);
    var el = $('toast');
    if (!el) return;
    var micro = kind === 'micro';
    var tone = micro ? 'micro' : (kind === 'err' || kind === 'ok' || kind === 'tie' ? kind : 'info');
    var isBal = false;
    try {
      isBal = String(msg || '') === String(t('insufficient') || '') || /solde insuffisant|insufficient balance/i.test(String(msg || ''));
    } catch (eBal) { isBal = /solde insuffisant|insufficient balance/i.test(String(msg || '')); }
    // Démo : jamais de « Solde insuffisant » (argent illimité, le joueur rejoue simplement).
    // 2026-11-12 (revue) : sauf pendant un envoi d'argent (Social) ou un retrait — là c'est toujours le solde RÉEL
    var moneyScreen = false;
    try { moneyScreen = !!document.querySelector('#liveModal.active, #withdrawModal.active'); } catch (eM) { moneyScreen = false; }
    if (isBal && !moneyScreen) {
      var uBal = null;
      try { uBal = user(); } catch (eU) { uBal = null; }
      if (!uBal || uBal.mode !== 'real') return;
    }
    if (isBal) {
      el.style.setProperty('top', 'calc(14px + env(safe-area-inset-top, 0px))', 'important');
      requestAnimationFrame(function () { placeBalToast(el); });
    } else if (micro) el.style.removeProperty('top');
    else {
      placeToast(el);
      requestAnimationFrame(function () { placeToast(el); });
    }
    clearTimeout(toastTimer);
    el.style.removeProperty('width');
    el.style.removeProperty('--toast-fs');
    if (micro) {
      el.className = 'toast lux-msg micro show';
      el.textContent = msg;
      toastTimer = setTimeout(function () { el.className = 'toast lux-msg micro'; }, ms || 1800);
      return;
    }
    el.className = 'toast lux-msg show ' + tone + (isBal ? ' toast-bal' : '');
    el.innerHTML = '<span class="lux-msg-ico" aria-hidden="true"></span><span class="lux-msg-txt"></span>';
    var txt = el.querySelector('.lux-msg-txt');
    if (txt) txt.textContent = msg;
    fitToast(el, txt, !isBal && tone !== 'tie');
    toastTimer = setTimeout(function () { el.className = 'toast lux-msg ' + tone + (isBal ? ' toast-bal' : ''); }, isBal ? Math.max(ms || 0, 4200) : (ms || 3000));
  }

  function guardLiveTradeView() {
    return true;
  }

  function fmtOutcomeUsd(n) {
    var signed = D6.roundMoney(Number(n) || 0);
    if (!isFinite(signed)) signed = 0;
    var v = Math.abs(signed);
    var cents = Math.round((v - Math.floor(v)) * 100);
    var grouped = Math.floor(v).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    var body = cents ? (grouped + '.' + (cents < 10 ? '0' : '') + cents) : grouped;
    return (signed < 0 ? '-' : '+') + '$\u00a0\u00a0' + body;
  }

  function resultKind(h) {
    if (!h) return 'lose';
    if (h.voided === true || h.status === 'void') return 'void';
    var st = String(h.status || '').toLowerCase();
    if (st === 'won' || st === 'win') return 'win';
    if (st === 'lost' || st === 'lose' || st === 'loss') return 'lose';
    var flag = h.won;
    if (flag == null && h.isWin != null) flag = h.isWin;
    if (flag === true || flag === 1 || flag === '1' || flag === 'true' || flag === 'won' || flag === 'win') return 'win';
    if (flag === false || flag === 0 || flag === '0' || flag === 'false' || flag === 'lost' || flag === 'lose' || flag === 'loss') return 'lose';
    if (h.net != null && Number(h.net) > 0.009) return 'win';
    return 'lose';
  }

  function showOutcomeTie(stake, tradeId) {
    if (tradeId) {
      if (outcomeToastSeen[tradeId]) return;
      outcomeToastSeen[tradeId] = true;
    }
    var el = document.getElementById('outcomeToast');
    var stage = document.querySelector('.chart-stage');
    if (!el || !stage) { toast(t('tieRefund'), 'tie'); return; }
    if (el.parentElement !== stage) stage.appendChild(el);
    var amt = Math.abs(Number(stake) || 0);
    var word = String(t('tieRefund') || '').split(/\s[—–-]\s/)[0] || '=';
    el.className = 'chart-outcome show tie';
    el.style.setProperty('--ox', '0px');
    el.style.setProperty('--oy', '0px');
    el.innerHTML = '<i class="oc-ic" aria-hidden="true"><svg viewBox="0 0 16 16"><path d="M4 6.2h8M4 9.8h8"/></svg></i><span></span>';
    el.querySelector('span').textContent = word + ' · $ ' + D6.roundMoney(amt);
    clearTimeout(outcomeToastTimer);
    outcomeToastTimer = setTimeout(function () {
      el.className = 'chart-outcome';
      el.textContent = '';
    }, IS_ANDROID ? 1100 : 1300);
  }

  function showOutcomeToast(isWin, payout, tradeId) {
    if (tradeId) {
      if (outcomeToastSeen[tradeId]) return;
      outcomeToastSeen[tradeId] = true;
    }
    var el = document.getElementById('outcomeToast');
    var stage = document.querySelector('.chart-stage');
    if (!el) {
      el = document.createElement('div');
      el.id = 'outcomeToast';
      el.className = 'chart-outcome';
      el.setAttribute('aria-live', 'assertive');
      el.setAttribute('role', 'status');
      if (stage) stage.appendChild(el);
      else document.body.appendChild(el);
    } else if (stage && el.parentElement !== stage) {
      stage.appendChild(el);
    }
    var amount = Math.abs(Number(payout) || 0);
    if (!isFinite(amount)) amount = 0;
    el.className = 'chart-outcome show ' + (isWin ? 'win' : 'lose');
    var slot = outcomeSlot % 8;
    outcomeSlot += 1;
    var dy = IS_ANDROID ? 0 : (slot % 4) * 14;
    var dx = IS_ANDROID ? 0 : (slot % 2 === 0 ? -10 : 10);
    el.style.setProperty('--ox', dx + 'px');
    el.style.setProperty('--oy', dy + 'px');
    if (isWin) {
      // v2467 (modèle D choisi par le propriétaire) : pastille verte pleine + rond vert et blanc avec un portefeuille, posé au bord.
      // 2026-10-21 (propriétaire) : dans le rond, la « montagne de billets » (même icône que la pastille de gain des jeux) au lieu du portefeuille
      // 2026-11-03 (propriétaire) : le portefeuille du solde dans la pastille de gain (plus la montagne de billets)
      el.innerHTML = '<i class="oc-ic" aria-hidden="true"><img class="oc-wal" src="img/social/wallet.webp?v=3572" alt="" draggable="false"></i><span>' + fmtOutcomeUsd(amount) + '</span>';
    } else {
      el.innerHTML = '<span>+$\u00a0\u00a00</span>';
    }
    clearTimeout(outcomeToastTimer);
    outcomeToastTimer = setTimeout(function () {
      el.className = 'chart-outcome';
      el.textContent = '';
      el.style.removeProperty('--ox');
      el.style.removeProperty('--oy');
    }, IS_ANDROID ? 700 : 900);
  }

  document.addEventListener('orolado-trade-settled', function (ev) {
    var d = (ev && ev.detail) || {};
    var kind = resultKind(d);
    if (kind === 'void') {
      updateBalance(true);
      patchHistorySoon();
      syncTradeButtons();
      return;
    }
    var amount = kind === 'win'
      ? Math.abs(Number(d.payout != null ? d.payout : d.net) || 0)
      : 0;
    showOutcomeToast(kind === 'win', amount, d.tradeId);
    updateBalance(true);
    patchHistorySoon();
    syncTradeButtons();
  });

  function clearErrors() {
    document.querySelectorAll('.err-msg').forEach(function (el) {
      el.textContent = '';
      el.classList.remove('on');
    });
  }

  function showFieldError(field, msg) {
    var el = $('err-' + field);
    if (el) { el.textContent = L(msg); el.classList.add('on'); }
    else toast(msg, 'err');
  }

  function otpFailText() {
    return t('codeExpired');
  }

  function cooldownSeconds(res) {
    if (!res) return 0;
    var n = parseInt(res.retryIn, 10);
    if (n > 0) return n;
    var m = String(res.reason || '').match(/(\d+)\s*s/i);
    return m ? parseInt(m[1], 10) : 0;
  }

  function isWaitReason(msg) {
    return /^\s*(Wait|Patientez)\b/i.test(String(msg || '')) || /avant de renvoyer/i.test(String(msg || ''));
  }

  function setResendWait(btn, waiting) {
    if (!btn) return;
    btn.classList.toggle('is-waiting', !!waiting);
    btn.disabled = !!waiting;
    btn.setAttribute('aria-disabled', waiting ? 'true' : 'false');
  }

  var audioCtx = null;

  function soundOn() {
    var u = user();
    return !(u && u.settings && u.settings.sound === false);
  }

  function getAudio() {
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    // v2832 : un seul AudioContext pour tout le site (partagé avec js/sfx.js) ; 2026-10-21 : toujours le contexte actuel (js/sfx.js
    // peut le refaire quand le son de l'iPhone reste bloqué)
    audioCtx = window.__oroAC || (window.__oroAC = new AC());
    window.__oroSndAt = Date.now(); // un son va jouer : pas de mise en veille du moteur (js/sfx.js)
    if (audioCtx.state !== 'running' && audioCtx.state !== 'closed') { try { audioCtx.resume(); } catch (eRs) { /* ignore */ } }
    return audioCtx;
  }

  function unlockAudio() {
    var ctx = getAudio();
    if (!ctx) return;
    if (ctx.state === 'running' || ctx.state === 'closed') return;
    ctx.resume();
    try {
      var buf = ctx.createBuffer(1, 1, 22050);
      var src = ctx.createBufferSource();
      src.buffer = buf;
      src.connect(ctx.destination);
      src.start(0);
    } catch (e) { /* ignore */ }
  }

  // —— Sons et vibrations « pro » : doux, courts, jamais agressifs. ——
  // Tout passe par un compresseur léger pour un volume régulier sur tous les téléphones.
  var sfxBus = null;
  function sfxOut(ctx) {
    if (sfxBus && sfxBus.context === ctx) return sfxBus;
    try {
      var comp = ctx.createDynamicsCompressor();
      comp.threshold.setValueAtTime(-18, ctx.currentTime);
      comp.ratio.setValueAtTime(4, ctx.currentTime);
      var master = ctx.createGain();
      master.gain.setValueAtTime(0.9, ctx.currentTime);
      master.connect(comp);
      comp.connect(ctx.destination);
      sfxBus = master;
    } catch (eBus) { sfxBus = ctx.destination; }
    return sfxBus;
  }
  // Une note douce : attaque rapide, extinction naturelle.
  function sfxTone(ctx, freq, start, dur, vol, type, endFreq) {
    var now = ctx.currentTime + start;
    var osc = ctx.createOscillator();
    var gain = ctx.createGain();
    osc.type = type || 'sine';
    osc.frequency.setValueAtTime(freq, now);
    if (endFreq) osc.frequency.exponentialRampToValueAtTime(endFreq, now + dur);
    gain.gain.setValueAtTime(0.0001, now);
    gain.gain.exponentialRampToValueAtTime(vol, now + Math.min(0.012, dur / 4));
    gain.gain.exponentialRampToValueAtTime(0.0001, now + dur);
    osc.connect(gain);
    gain.connect(sfxOut(ctx));
    osc.start(now);
    osc.stop(now + dur + 0.03);
  }
  // Vibration discrète (Android ; l'iPhone ne permet pas la vibration depuis un site web).
  function haptic(pattern) {
    if (!soundOn()) return;
    try { if (navigator.vibrate) navigator.vibrate(pattern); } catch (eVib) { /* ignore */ }
  }

  // Feu du bas : sa hauteur suit la ligne « PAYOUT » (les flammes montent jusqu'à elle),
  // quelle que soit la taille du téléphone.
  function fitFire() {
    try {
      var fb = $('fireBed');
      var lbl = document.querySelector('#screenTrade .odds-label');
      if (!fb || !lbl || window.innerWidth >= 860) return;
      var r = lbl.getBoundingClientRect();
      if (!(r.height > 0)) return;
      // Les flammes montent un peu au-dessus du titre PAYOUT (elles « inondent » les choix de gain).
      var h = Math.round(window.innerHeight - (r.top - 10));
      if (h > 60 && h < 420) fb.style.height = h + 'px';
    } catch (eFire) { /* ignore */ }
  }
  window.addEventListener('resize', fitFire);
  window.addEventListener('orientationchange', function () { setTimeout(fitFire, 300); });
  setTimeout(fitFire, 400);
  setInterval(fitFire, 3000);

  var lastTapAt = 0;
  // Petit « clic » feutré pour les boutons.
  function playTap() {
    if (!soundOn()) return;
    var tnow = Date.now();
    if (tnow - lastTapAt < 120) return;
    lastTapAt = tnow;
    haptic(8);
    var ctx = getAudio();
    if (!ctx) return;
    try {
      sfxTone(ctx, 1320, 0, 0.035, 0.05, 'sine', 980);
    } catch (e) { /* ignore */ }
  }

  // Trade lancé : double note montante, courte et nette (confirmation).
  function playTradeOpen() {
    if (!soundOn()) return;
    haptic(18);
    var ctx = getAudio();
    if (!ctx) return;
    try {
      sfxTone(ctx, 740, 0, 0.09, 0.07, 'sine');
      sfxTone(ctx, 988, 0.06, 0.12, 0.06, 'sine');
    } catch (e) { /* ignore */ }
  }

  // Trade gagné : petit carillon chaleureux (accord majeur arpégé).
  function playWinChime() {
    if (!soundOn()) return;
    haptic([22, 50, 22]);
    var ctx = getAudio();
    if (!ctx) return;
    try {
      sfxTone(ctx, 1046.5, 0, 0.5, 0.075, 'sine');
      sfxTone(ctx, 1318.5, 0.07, 0.5, 0.06, 'sine');
      sfxTone(ctx, 1568, 0.14, 0.65, 0.055, 'sine');
      sfxTone(ctx, 2093, 0.14, 0.4, 0.012, 'triangle');
    } catch (e) { /* ignore */ }
  }

  // Trade perdu : note grave et douce, qui descend un peu (pas de son agressif).
  function playLossThud() {
    if (!soundOn()) return;
    haptic(30);
    var ctx = getAudio();
    if (!ctx) return;
    try {
      sfxTone(ctx, 294, 0, 0.26, 0.07, 'sine', 220);
      sfxTone(ctx, 147, 0, 0.3, 0.05, 'sine', 120);
    } catch (e) { /* ignore */ }
  }

  // Égalité : une seule note neutre.
  function playNeutralTick() {
    if (!soundOn()) return;
    haptic(12);
    var ctx = getAudio();
    if (!ctx) return;
    try { sfxTone(ctx, 660, 0, 0.22, 0.05, 'sine'); } catch (e) { /* ignore */ }
  }

  function burstSparkle() {
    var layer = $('sparkle');
    layer.hidden = false;
    layer.innerHTML = '';
    var i;
    for (i = 0; i < 18; i++) {
      var bit = document.createElement('i');
      bit.style.left = (42 + Math.random() * 16) + '%';
      bit.style.top = (38 + Math.random() * 18) + '%';
      bit.style.setProperty('--dx', (Math.random() * 160 - 80) + 'px');
      bit.style.setProperty('--dy', (Math.random() * -120 - 20) + 'px');
      bit.style.background = Math.random() > 0.4 ? '#FFD700' : '#00E676';
      layer.appendChild(bit);
    }
    setTimeout(function () { layer.hidden = true; layer.innerHTML = ''; }, 800);
  }

  function findLangMenu(box) {
    if (!box) return null;
    return box.querySelector('.lang-dd-menu') ||
      document.querySelector('.lang-dd-menu[data-owner="' + box.id + '"]');
  }

  function placeLangMenu(btn, menu) {
    if (!btn || !menu) return;
    if (menu.parentElement !== document.body) {
      document.body.appendChild(menu);
    }
    var r = btn.getBoundingClientRect();
    var w = Math.min(280, Math.max(240, window.innerWidth - 16));
    var left = Math.min(Math.max(8, r.right - w), window.innerWidth - w - 8);
    var top = r.bottom + 6;
    var mh = Math.min(320, window.innerHeight - 16);
    if (top + mh > window.innerHeight - 8) top = Math.max(8, r.top - mh - 6);
    menu.style.position = 'fixed';
    menu.style.top = top + 'px';
    // Accroché par son bord DROIT sous le drapeau (quelle que soit sa largeur réelle) : avant, il
    // apparaissait décalé sous « Connexion » / « Recharger ».
    void left;
    if (r.left + r.width / 2 < window.innerWidth / 2) {
      // Drapeau à GAUCHE de l'écran (arabe, de droite à gauche) : menu accroché par son bord gauche.
      menu.style.right = 'auto';
      menu.style.left = Math.max(8, Math.round(r.left)) + 'px';
    } else {
      menu.style.left = 'auto';
      menu.style.right = Math.max(8, Math.round(window.innerWidth - r.right)) + 'px';
    }
    menu.style.width = w + 'px';
    menu.style.maxHeight = 'none';
    menu.style.overflow = 'hidden';
    menu.style.zIndex = '9999';
  }

  function closeLangMenus() {
    document.querySelectorAll('.lang-dd-menu').forEach(function (m) { m.classList.add('hidden'); });
    document.querySelectorAll('[data-lang-toggle]').forEach(function (b) {
      b.setAttribute('aria-expanded', 'false');
    });
  }

  // Drapeaux dessinés (Windows n'affiche pas les drapeaux « emoji » : il écrivait « FR » à la place).
  // Même dessin partout : PC, TV, iPhone, Android.
  var FLAG_SVG = (function () {
    var h = function (inner) { return '<svg class="flag-svg" viewBox="0 0 30 20" aria-hidden="true">' + inner + '</svg>'; };
    var bands = function (dir, cols) {
      var n = cols.length, out = '', i;
      for (i = 0; i < n; i++) {
        out += dir === 'v'
          ? '<rect x="' + (30 / n * i) + '" y="0" width="' + (30 / n + 0.2) + '" height="20" fill="' + cols[i] + '"/>'
          : '<rect x="0" y="' + (20 / n * i) + '" width="30" height="' + (20 / n + 0.2) + '" fill="' + cols[i] + '"/>';
      }
      return out;
    };
    var star = function (cx, cy, r, col) {
      var p = [], k;
      for (k = 0; k < 10; k++) {
        var a = -Math.PI / 2 + k * Math.PI / 5, rr = k % 2 ? r * 0.42 : r;
        p.push((cx + rr * Math.cos(a)).toFixed(2) + ',' + (cy + rr * Math.sin(a)).toFixed(2));
      }
      return '<polygon points="' + p.join(' ') + '" fill="' + col + '"/>';
    };
    return {
      en: h('<rect width="30" height="20" fill="#012169"/><path d="M0 0L30 20M30 0L0 20" stroke="#fff" stroke-width="4"/><path d="M0 0L30 20M30 0L0 20" stroke="#C8102E" stroke-width="1.6"/><path d="M15 0V20M0 10H30" stroke="#fff" stroke-width="6"/><path d="M15 0V20M0 10H30" stroke="#C8102E" stroke-width="3.4"/>'),
      fr: h(bands('v', ['#002395', '#fff', '#ED2939'])),
      es: h('<rect width="30" height="20" fill="#AA151B"/><rect y="5" width="30" height="10" fill="#F1BF00"/>'),
      pt: h('<rect width="30" height="20" fill="#009C3B"/><polygon points="15,2.5 27,10 15,17.5 3,10" fill="#FFDF00"/><circle cx="15" cy="10" r="4.3" fill="#002776"/><path d="M10.9 9.2q4.1-1.3 8.2.9" stroke="#fff" stroke-width=".8" fill="none"/>'),
      ar: h('<rect width="30" height="20" fill="#006C35"/><path d="M8 8.2h14" stroke="#fff" stroke-width="1.4" stroke-dasharray="2 .8"/><path d="M8.5 13h12.5l1.5-1" stroke="#fff" stroke-width="1" fill="none"/>'),
      tr: h('<rect width="30" height="20" fill="#E30A17"/><circle cx="11" cy="10" r="5" fill="#fff"/><circle cx="12.3" cy="10" r="4" fill="#E30A17"/>' + star(18.2, 10, 2.6, '#fff')),
      vi: h('<rect width="30" height="20" fill="#DA251D"/>' + star(15, 10.4, 6, '#FFFF00')),
      id: h(bands('h', ['#CE1126', '#fff'])),
      ru: h(bands('h', ['#fff', '#0039A6', '#D52B1E'])),
      de: h(bands('h', ['#000', '#DD0000', '#FFCE00'])),
      hi: h(bands('h', ['#FF9933', '#fff', '#138808']) + '<circle cx="15" cy="10" r="2.6" fill="none" stroke="#000080" stroke-width=".7"/><circle cx="15" cy="10" r=".6" fill="#000080"/>'),
      zh: h('<rect width="30" height="20" fill="#DE2910"/>' + star(6, 5.5, 3.2, '#FFDE00') + star(11.2, 2.4, 1, '#FFDE00') + star(13.2, 4.6, 1, '#FFDE00') + star(13.2, 7.6, 1, '#FFDE00') + star(11.2, 9.8, 1, '#FFDE00'))
    };
  })();
  function flagOf(l) { return (l && FLAG_SVG[l.code]) || (l && l.flag) || ''; }

  // v2960 (propriétaire) : petit mot « Langue » sous le drapeau, dans le profil
  var LANG_WORD = { fr: 'Langue', en: 'Language', es: 'Idioma', pt: 'Idioma', ar: 'اللغة', tr: 'Dil', vi: 'Ngôn ngữ', id: 'Bahasa', ru: 'Язык', de: 'Sprache', hi: 'भाषा', zh: '语言' };
  function fillLangBars() {
    document.querySelectorAll('body > .lang-dd-menu').forEach(function (m) { m.remove(); });
    function render(boxId) {
      var box = $(boxId);
      if (!box) return;
      var curCode = 'en';
      try { curCode = (D6.I18N && D6.I18N.lang) || 'en'; } catch (eLangCur) { curCode = 'en'; }
      var cur = LANGS.filter(function (l) { return l.code === curCode; })[0] || LANGS[0];
      box.innerHTML = '<button type="button" class="lang-dd-btn" data-lang-toggle="1" aria-haspopup="listbox" aria-expanded="false"><span class="lang-flag">' + flagOf(cur) + '</span><span class="lang-chev">▾</span><span class="lang-code">' + String(cur.code || '').toUpperCase() + '</span>' +
        (boxId === 'langBarTrade' ? '<span class="lang-lbl">' + (LANG_WORD[curCode] || LANG_WORD.en) + '</span>' : '') + '</button>' +
        '<div class="lang-dd-menu hidden" role="listbox" data-owner="' + boxId + '">' + LANGS.map(function (l) {
          return '<button type="button" class="lang-btn' + (l.code === D6.I18N.lang ? ' on' : '') + '" data-lang="' + l.code + '" role="option">' +
            '<span class="lang-flag">' + flagOf(l) + '</span><span class="lang-name">' + (l.name || l.code) + '</span></button>';
        }).join('') + '</div>';
    }
    render('langBarAuth');
    render('langBarTrade');
    document.querySelectorAll('[data-lang-toggle]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        if (!btn.closest('#drawerProfile')) closeDrawer(); // v2690 : la langue est dans le profil
        var box = btn.parentElement;
        var menu = findLangMenu(box);
        var open = menu && !menu.classList.contains('hidden');
        closeLangMenus();
        if (menu && !open) {
          menu.setAttribute('data-owner', box.id || '');
          menu.addEventListener('click', function (ev) { ev.stopPropagation(); });
          document.body.appendChild(menu);
          menu.classList.remove('hidden');
          placeLangMenu(btn, menu);
          btn.setAttribute('aria-expanded', 'true');
        }
      });
    });
    document.querySelectorAll('.lang-btn').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        closeLangMenus();
        D6.I18N.set(btn.dataset.lang);
        fillLangBars();
        try { D6.I18N.apply(); } catch (eApply) { /* ignore */ }
        var u = user();
        if (u) {
          setModeUi(u);
          updateBalance(false);
          updatePayoutUi();
          renderHistory();
          fillProfile();
        }
        if ($('screenAdmin') && !$('screenAdmin').classList.contains('hidden')) renderAdmin();
      });
    });
  }

  document.addEventListener('orolado-i18n', function () {
    try { fillLangBars(); } catch (eLang) { /* ignore */ }
    try { paintDepositLabel(); } catch (eDep) { /* ignore */ }
    var u = user();
    if (u) {
      try { setModeUi(u); } catch (eMode) { /* ignore */ }
      try { updatePayoutUi(); } catch (e0) { /* ignore */ }
      try { fillProfile(); } catch (eProf) { /* ignore */ }
    }
    try { applyAndroidTradeHint(); } catch (eHint) { /* ignore */ }
    try { refreshCryptoI18n(); } catch (eCrypto) { /* ignore */ }
    try { updateWithdrawMinHint(); } catch (eWd) { /* ignore */ }
  });

  function fillCountrySelects() {
    var html = D6.CONFIG.COUNTRY_CODES.map(function (c) {
      return '<option value="' + c.code + '">' + c.flag + ' ' + c.code + '</option>';
    }).join('');
    ['loginCountry', 'regCountry', 'resetCountry', 'wdCountry', 'depCountry'].forEach(function (id) {
      var el = $(id);
      if (el) el.innerHTML = html;
    });
  }

  function setAdminBtns(u) {
    var isAdm = !!(u && D6.Auth.isAdmin(u));
    if ($('drawerAdminBlock')) $('drawerAdminBlock').classList.toggle('hidden', !isAdm);
    if ($('btnAdmin2')) $('btnAdmin2').classList.toggle('hidden', !isAdm);
  }

  function setModeUi(u) {
    if (!u) return;
    var demo = u.mode !== 'real';
    document.querySelectorAll('.mode-btn').forEach(function (el) {
      el.classList.toggle('on', el.dataset.mode === (demo ? 'demo' : 'real'));
    });
    setModeChrome(u);
  }

  function switchMode(next) {
    var u = user();
    if (!u) return;
    if (next === 'real' && !requireAccount()) {
      setModeUi(u);
      return;
    }
    u.mode = next === 'real' ? 'real' : 'demo';
    D6.Store.saveUser(u);
    try { localStorage.setItem('oro_last_mode', u.mode); } catch (eMode) { /* ignore */ }
    stake = D6.CONFIG.MIN_STAKE || 1;
    if ($('inputStake')) $('inputStake').value = stake;
    lastPaintedBalance = null;
    lastPaintedMode = null;
    setModeUi(u);
    updateBalance(true);
    updatePayoutUi();
    renderHistory();
    syncTradeButtons();
    if (D6.Chart && D6.Chart.syncAccountMode) {
      try { D6.Chart.syncAccountMode(); } catch (eChartMode) { /* ignore */ }
    }
    if (next === 'real') refreshRemoteVault();
  }

  function updateBalance(flash) {
    var u = user();
    if (!u) return;
    var isReal = u.mode === 'real';
    var demo = Number(D6.Store.demoBalance(u));
    var real = Number(D6.Store.realBalance ? D6.Store.realBalance(u) : 0);
    if (!isFinite(demo)) demo = 0;
    // Démo vide (ex. juste après l'inscription) : rechargée toute seule à 1 000 000 $, sans attendre
    // que le joueur appuie sur « + ». Jamais pendant un trade démo ouvert.
    if (!isGuest(u) && demo < (D6.CONFIG.MIN_STAKE || 1) && !(D6.Engine && D6.Engine.liveCount && D6.Engine.liveCount())) {
      var demoTarget = D6.CONFIG.DEMO_START || 1000000;
      try { D6.Store.setBalanceMode(u, 'demo', demoTarget); demo = demoTarget; } catch (eDemo) { /* ignore */ }
    }
    if (!isFinite(real)) real = 0;
    try { localStorage.setItem('oro_last_mode', isReal ? 'real' : 'demo'); } catch (eMode) { /* ignore */ }
    if (isReal) lastOfficialReal = real;
    else lastOfficialDemo = demo;
    // Réel : store = vérité serveur ; soustraire SEULEMENT les mises pas encore confirmées.
    // applyOfficialReal puis markTradeFunded puis 1 seul paint → pas de yo-yo.
    var active = isReal ? Math.max(0, real - openStakeSum('real')) : demo;
    // Réserve de mise : ne JAMAIS réafficher plus haut (évite 9 → 10 fantôme sur compte réel).
    if (isReal && D6.stakeReserve && Date.now() < D6.stakeReserve.until) {
      var onceShow = Number(D6.stakeReserve.once);
      if (isFinite(onceShow) && onceShow >= 0) active = Math.min(active, onceShow);
    }
    var modeKey = isReal ? 'real' : 'demo';
    if (lastPaintedMode && lastPaintedMode !== modeKey) lastPaintedBalance = null;
    lastPaintedMode = modeKey;
    paintBalanceNow(active, !!flash);
    if ($('profWalletBal')) {
      $('profWalletBal').textContent = D6.fmtMoney(isReal ? active : real);
    }
    if ($('balanceAlt')) {
      $('balanceAlt').textContent = '';
      $('balanceAlt').hidden = true;
    }
    setModeChrome(u);
  }

  function payoutPctOf(odds) {
    var n = Number(odds);
    var map = (D6.CONFIG && D6.CONFIG.PAYOUT_PCT) || { '1.9': 90, '5': 500, '10': 1000, '50': 5000 };
    if (n === 90) return 90;
    if (n === 88) return 88;
    if (n === 500) return 500;
    if (n === 1000) return 1000;
    if (n === 5000) return 5000;
    if (Math.abs(n - 1.9) < 0.005) return Number(map['1.9']) || 90;
    if (Math.abs(n - 1.88) < 0.005) return Number(map['1.88']) || 88;
    if (Math.abs(n - 5) < 0.02) return Number(map['5']) || 500;
    if (Math.abs(n - 10) < 0.02) return Number(map['10']) || 1000;
    if (n >= 40) return Number(map['50']) || 5000;
    if (map[String(n)] != null) return Number(map[String(n)]);
    return 90;
  }

  // Jeu équitable : le gain affiché est le gain payé (88 % partout), jamais un chiffre au hasard.
  function assetPayoutPct(assetId, basePct) {
    return basePct;
  }

  // Plein écran : l'estimation est posée en bas, DANS le cadre de la mise (jamais sur sa bordure),
  // et le « $ » au même niveau que le montant, quelle que soit la hauteur de la case sur le téléphone.
  function placeFsStakeWin() {
    var w = $('fsStakeWin');
    var inp = $('inputStake');
    if (!w || !inp || !fsTradeActive) return;
    var h = inp.offsetHeight;
    if (!h) return;
    var wh = w.offsetHeight || 12;
    var field = inp.parentNode;
    if (!field || !field.style) return;
    field.style.setProperty('--fs-win-top', Math.max(0, inp.offsetTop + h - wh - 4) + 'px');
    var pb = parseFloat(getComputedStyle(inp).paddingBottom) || 0;
    field.style.setProperty('--fs-dollar-top', Math.round(inp.offsetTop + (h - pb) / 2) + 'px');
  }

  // 2026-11-28 (propriétaire : « dans la démo, aucune marge ») : même table que le serveur (orolado_trade_demo_mult).
  function demoMultOf(m) { return Number(m); } // 2026-11-28 (propriétaire) : la démo affiche et paie comme le réel (90 %, 500 %…)
  function payMultFor(u, m) { return u && u.mode === 'real' ? Number(m) : demoMultOf(m); }
  function pctOfMult(base, eff) { return Math.abs(Number(base) - 1.9) < 0.001 ? Math.round((eff - 1) * 100) : Math.round(eff * 100); }
  function updatePayoutUi() {
    if (!document.querySelector('.asset-chip .payout-live')) return;
    var uP = user();
    var odds = currentOdds(uP);
    var pct = uP && uP.mode === 'real' ? payoutPctOf(odds) : pctOfMult(odds, demoMultOf(odds));
    document.querySelectorAll('#oddsRow .odds-chip').forEach(function (chip) {
      var lb = chip.querySelector('.odds-mult'); if (!lb) return;
      var b = Number(chip.dataset.odds), real = uP && uP.mode === 'real';
      var txt = (real ? payoutPctOf(b) : pctOfMult(b, demoMultOf(b))) + '%';
      if (lb.textContent !== txt) lb.textContent = txt;
    });
    document.querySelectorAll('.asset-chip').forEach(function (chip) {
      var el = chip.querySelector('.payout-live');
      if (!el) return;
      el.textContent = '+' + assetPayoutPct(chip.getAttribute('data-asset'), pct) + '%';
    });
    var stakeEl = $('inputStake');
    // Mise à 0 (ou vide) : gain affiché 0 $ (avant : il montrait le gain d'une mise de 1 $).
    var stakeRaw = D6.roundMoney(Number(stakeEl && stakeEl.value) || 0);
    var stake = stakeRaw > 0 ? Math.max(D6.CONFIG.MIN_STAKE, stakeRaw) : 0;
    // Comme les grandes plateformes : le carré montre le TOTAL reçu si on gagne,
    // exactement ce que le serveur crédite (mise × cote, cf. orolado_fair_credit).
    var totalWin = D6.roundMoney(stake * (payMultFor(uP, odds) || 1.9));
    if ($('previewGain')) {
      $('previewGain').textContent = D6.fmtFCFA(totalWin);
      fitGainText($('previewGain'));
    }
    fitStakeText(stakeEl);
    // Plein écran : estimation du total reçu, en petit sous la mise.
    if ($('fsStakeWin')) {
      var fsWinTxt = '≈ ' + D6.fmtFCFA(totalWin);
      $('fsStakeWin').textContent = fsWinTxt;
      // Très gros montants : texte un peu plus petit pour rester dans la case.
      placeFsStakeWin();
      fitGainText($('fsStakeWin'));
    }
    if ($('previewMult')) $('previewMult').textContent = t('payoutPreview').replace('{pct}', String(pct));
    document.querySelectorAll('.odds-chip').forEach(function (btn) {
      btn.classList.toggle('on', Math.abs(Number(btn.dataset.odds) - odds) < 0.001);
    });
  }

  function normalizePayoutMult(raw) {
    var list = (D6.CONFIG && D6.CONFIG.ODDS_MULT) || [1.9, 5, 10, 50];
    var n = Number(raw);
    // Ancien choix enregistré (88 % / ×1,88) : devient le payout de base actuel (90 %).
    if (n === 88 || n === 90 || Math.abs(n - 1.88) < 0.001) n = 1.9;
    else if (n === 500) n = 5;
    else if (n === 1000) n = 10;
    else if (n === 5000) n = 50;
    var i;
    for (i = 0; i < list.length; i++) {
      if (Math.abs(list[i] - n) < 0.001) return list[i];
    }
    return list[0];
  }

  function currentOdds(u) {
    u = u || user();
    if (selectedOddsLive) return normalizePayoutMult(selectedOddsLive);
    if (u && u.odds != null) return normalizePayoutMult(u.odds);
    var on = document.querySelector('.odds-chip.on');
    if (on && on.dataset.odds != null) return normalizePayoutMult(on.dataset.odds);
    return normalizePayoutMult((D6.CONFIG && D6.CONFIG.DEFAULT_ODDS) || 1.9);
  }

  function setOdds(mult) {
    var u = user();
    var ok = normalizePayoutMult(mult);
    selectedOddsLive = ok;
    if (u) {
      u.odds = ok;
      D6.Store.saveUser(u);
    }
    updatePayoutUi();
  }

  function scrollAssetChipIntoView(id) {
    var chip = document.querySelector('.asset-chip[data-asset="' + id + '"]');
    var bar = $('assetBar');
    if (!chip || !bar) return;
    try {
      var mid = chip.offsetLeft - (bar.clientWidth / 2) + (chip.offsetWidth / 2);
      if (typeof bar.scrollTo === 'function') bar.scrollTo({ left: Math.max(0, mid), behavior: 'smooth' });
      else bar.scrollLeft = Math.max(0, mid);
    } catch (e) {
      try { chip.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }); } catch (e2) { /* ignore */ }
    }
  }

  // v2368 (demande du propriétaire) : on retient sur ce téléphone le marché regardé et l'heure.
  // À la connexion / inscription / déconnexion / réouverture, on revient sur ce marché s'il date
  // de moins de 30 min ; sinon (ou si rien n'est retenu) : VOLATILITY.
  var VIEW_KEY = 'oro_view_asset', VIEW_TTL = 30 * 60 * 1000;
  function rememberView(id) {
    try { localStorage.setItem(VIEW_KEY, JSON.stringify({ id: id, at: Date.now() })); } catch (e) { /* ignore */ }
  }
  function recentView() {
    try {
      var o = JSON.parse(localStorage.getItem(VIEW_KEY) || 'null');
      if (o && o.id && Date.now() - Number(o.at) < VIEW_TTL) {
        var id = mapAssetId(o.id);
        if (D6.CONFIG.ASSETS[id]) return id;
      }
    } catch (e) { /* ignore */ }
    return null;
  }

  function selectAsset(rawId) {
    var id = mapAssetId(rawId);
    selectedAsset = id;
    rememberView(id);
    var u = user();
    if (u) {
      u.assetId = id;
      D6.Store.saveUser(u);
    }
    document.querySelectorAll('.asset-chip').forEach(function (el) {
      el.classList.toggle('on', el.dataset.asset === id);
    });
    var asset = D6.CONFIG.ASSETS[id];
    if (asset) {
      if ($('assetLiveName')) $('assetLiveName').textContent = asset.name;
      if ($('assetLiveTag')) $('assetLiveTag').textContent = asset.tag;
    }
    if (D6.Engine && D6.Engine.getMarket) D6.Engine.getMarket(id);
    D6.Chart.setAsset(id);
    updatePayoutUi();
    scrollAssetChipIntoView(id);
    return id;
  }

  function updateAssetUi() {
    var u = user();
    if (!u) return;
    selectAsset(recentView() || 'v100');
  }

  // Durée : à chaque ouverture / actualisation du site (et à chaque nouvelle connexion), on repart sur 5 s.
  // Le joueur peut choisir une autre durée, mais elle n'est plus gardée après une actualisation
  // (un « 10 min » oublié surprenait les joueurs).
  var durResetFor = null;
  // Gain prévu : le montant rétrécit tout seul pour toujours tenir dans son carré (même 40 millions).
  function fitGainText(el) {
    try {
      if (!el) return;
      // 2026-11-29 (propriétaire : « tic-tic » du graphique) : même texte, même largeur d'écran → déjà ajusté, on ne remesure pas
      // (avant : jusqu'à 30 recalculs de la page à chaque solde / mise, pendant que le graphique bouge).
      var fk = el.textContent + '|' + window.innerWidth + '|' + document.documentElement.classList.contains('fs-trade');
      if (el.__fitK === fk) return;
      el.style.removeProperty('font-size');
      if (!el.clientWidth) return;
      el.__fitK = fk; // seulement quand la case est visible (sinon on réessaiera)
      var fs = parseFloat(window.getComputedStyle(el).fontSize) || 17;
      var guard = 0;
      while (el.scrollWidth > el.clientWidth + 1 && fs > 8 && guard < 30) {
        fs -= 0.5;
        el.style.setProperty('font-size', fs + 'px', 'important');
        guard++;
      }
    } catch (eFit) { /* ignore */ }
  }

  // Mise : le chiffre rétrécit tout seul quand on tape un grand montant (10 000 000…), pour toujours le voir
  // en entier dans sa case (écran normal et plein écran). Mesure au canevas : un champ de saisie ne « déborde » pas.
  var fitStakeCtx = null;
  function fitStakeText(el) {
    try {
      if (!el) return;
      el.style.removeProperty('font-size');
      // 2026-11-21 (propriétaire : « la mise s'agrandit, se rétrécit ») : le retrait gauche posé par placeStakeCur pour le
      // « $ » est retiré AVANT de mesurer ; sinon la place libre changeait d'un réglage à l'autre et la taille alternait.
      el.style.removeProperty('padding-left');
      if (!el.clientWidth) return;
      var cs = window.getComputedStyle(el);
      var fs = parseFloat(cs.fontSize) || 18;
      var avail = el.clientWidth - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0) - 6;
      if (avail <= 0) return;
      var txt = String(el.value || '');
      if (!fitStakeCtx) fitStakeCtx = document.createElement('canvas').getContext('2d');
      fitStakeCtx.font = cs.fontWeight + ' ' + fs + 'px ' + cs.fontFamily;
      var w = fitStakeCtx.measureText(txt).width + (parseFloat(cs.letterSpacing) || 0) * txt.length;
      // Place réservée au « $ » posé devant le chiffre (écran normal) : le chiffre rétrécit un peu plus tôt.
      var curRoom = fs * 0.95; // v2459 : le « $ » est aussi devant le chiffre en plein écran
      if (w + curRoom > avail) {
        var nfs = Math.max(7, Math.floor(fs * avail / (w + curRoom) * 10) / 10);
        el.style.setProperty('font-size', nfs + 'px', 'important');
        w = w * nfs / fs;
        fs = nfs;
      }
      placeStakeCur(el, w, fs, cs);
    } catch (eFitS) { /* ignore */ }
  }

  // « $ » juste devant le chiffre de la mise (écran normal, tous appareils) : même couleur, même taille que le
  // chiffre (il rétrécit avec lui), petit espace entre les deux, bien droit. Le plein écran garde son « $ ».
  function placeStakeCur(el, textW, fs, cs) {
    try {
      var field = el.parentElement;
      if (!field) return;
      var cur = document.getElementById('stakeCur');
      if (!cur) {
        cur = document.createElement('span');
        cur.id = 'stakeCur';
        cur.setAttribute('aria-hidden', 'true');
        cur.textContent = '$';
        field.appendChild(cur);
      }
      if (!el.clientWidth) { cur.style.display = 'none'; return; }
      var fr = field.getBoundingClientRect();
      var ir = el.getBoundingClientRect();
      var curFs = Math.max(7, fs * 0.92);
      var curW = curFs * 0.62;
      var gap = Math.max(4, fs * 0.32);
      var center = ir.left + ir.width / 2 - fr.left;
      var left = center - textW / 2 - gap - curW;
      // v3701 (propriétaire : « en paysage le $ est collé au 1 ») : case trop étroite → le chiffre se décale à droite pour laisser
      // la place au « $ » (plus de « $ » posé sur le chiffre).
      if (left < ir.left - fr.left + 2) {
        var pad = Math.min(curW + gap, Math.max(0, ir.width - textW - 2));
        el.style.setProperty('padding-left', pad.toFixed(1) + 'px', 'important');
        center += pad / 2; left = Math.max(ir.left - fr.left, center - textW / 2 - gap - curW);
      } else if (el.style.paddingLeft) el.style.removeProperty('padding-left');
      cur.style.cssText = 'display:block;position:absolute;pointer-events:none;z-index:2;line-height:1;' +
        'left:' + left.toFixed(1) + 'px;top:' + (ir.top - fr.top + ir.height / 2).toFixed(1) + 'px;transform:translateY(-52%);' +
        'font-size:' + curFs.toFixed(1) + 'px;font-weight:' + cs.fontWeight + ';font-family:' + cs.fontFamily + ';' +
        'color:' + cs.color + ';-webkit-text-fill-color:' + cs.color + ';text-shadow:' + cs.textShadow + ';font-style:normal';
    } catch (eCur) { /* ignore */ }
  }

  function updateDurationUi() {
    var u = user();
    if (!u) return;
    var durKey = String(u.id || u.email || u.username || 'guest');
    if (durResetFor !== durKey) {
      durResetFor = durKey;
      if (Number(u.duration) !== 5) {
        u.duration = 5;
        D6.Store.saveUser(u);
      }
    }
    if (Number(u.duration) === 3) {
      u.duration = 5;
      D6.Store.saveUser(u);
    }
    document.querySelectorAll('.dur-chip').forEach(function (el) {
      el.classList.toggle('on', Number(el.dataset.dur) === u.duration);
    });
  }

  function updatePriceHud() {
    var u = user();
    if (!u) return;
    var market = D6.Engine.getMarket(assetId(u));
    var trade = D6.Engine.getTrade();
    var priceEl = $('currentPrice');
    if (priceEl) priceEl.textContent = D6.fmtPrice(market.price);
    var pnl = $('livePnl');
    if (!pnl) return;
    if (!trade) {
      pnl.textContent = '—';
      pnl.className = 'pnl-value idle';
      return;
    }
    var left = trade.timeLeft || 0;
    var panel = $('timerPanel');
    if (panel) {
      panel.hidden = false;
      panel.classList.add('active');
      panel.classList.remove('win', 'lose');
      if ($('timerSeconds')) $('timerSeconds').textContent = fmtTimerLeft(left);
      if ($('timerResult')) $('timerResult').textContent = '';
      if ($('timerProgress') && trade.duration) {
        var pct = Math.max(0, Math.min(100, (left / trade.duration) * 100));
        $('timerProgress').style.width = pct + '%';
      }
    }
    if (left <= 0.05 && D6.Engine.flushSettlements) D6.Engine.flushSettlements(u);
    // Gagnant = du bon côté de la ligne objectif (= prix d'entrée en 88 %).
    var line = trade.barrier != null ? Number(trade.barrier) : trade.entryPrice;
    var diff = market.price - line;
    var winning = (trade.side === 'call' && diff > 0) || (trade.side === 'put' && diff < 0);
    pnl.textContent = (diff >= 0 ? '+' : '') + diff.toFixed(2) + ' pts';
    pnl.className = 'pnl-value ' + (winning ? 'up' : 'down');
  }

  function isMobileLayout() {
    return !window.matchMedia('(min-width:860px)').matches;
  }

  function histLimit() {
    return 2;
  }

  function orderRow(h) {
    var stake = Number(h.stake || 0);
    var kind = resultKind(h);
    var net = h.net != null ? Number(h.net) : (kind === 'win' ? D6.roundMoney(stake * Number(h.payout || 1.88)) - stake : -stake);
    var label;
    var cls;
    if (kind === 'void') {
      label = '0';
      cls = 'void';
      net = 0;
    } else if (kind === 'win') {
      label = t('won') + ' ' + fmtOutcomeUsd(Math.abs(net));
      cls = 'win';
    } else {
      label = t('expired');
      cls = 'lose';
      net = -stake;
    }
    return '<div class="h-item ' + cls + '">' +
      '<span class="h-badge ' + h.side + '">' + (h.side === 'call' ? 'CALL' : 'PUT') + '</span>' +
      '<div><div class="h-main">' + (h.clock || '') + ' · ' + h.assetName + ' · ' + (h.duration || '') + 's</div>' +
      '<div class="h-time">' + D6.fmtFCFA(stake) + ' · ' + label + '</div></div>' +
      '<span class="h-gain ' + (kind === 'win' ? 'w' : (kind === 'void' ? '' : 'l')) + '">' +
      (kind === 'void' ? '0' : fmtOutcomeUsd(net)) + '</span></div>';
  }

  function liveOrderRow(tr) {
    var asset = D6.CONFIG.ASSETS[tr.assetId];
    var name = (asset && (asset.short || asset.name)) || tr.assetId;
    var left = Math.max(0, Number(tr.timeLeft) || 0);
    return '<div class="h-item live">' +
      '<span class="h-badge ' + tr.side + '">' + (tr.side === 'call' ? 'CALL' : 'PUT') + '</span>' +
      '<div><div class="h-main">' + name + ' · ' + (t('histOpen') || 'EN COURS') + ' · ' + fmtTimerLeft(left) + '</div>' +
      '<div class="h-time">' + D6.fmtFCFA(tr.stake) + ' · ' + (tr.duration || '') + 's</div></div>' +
      '<span class="h-gain">' + fmtTimerLeft(left) + '</span></div>';
  }

  function ordersForMode(u) {
    var mode = u && u.mode === 'real' ? 'real' : 'demo';
    var live = (D6.Engine.getTrades ? D6.Engine.getTrades(mode) : []).filter(function (t) {
      return !t.mode || t.mode === mode;
    });
    live.sort(function (a, b) { return (b.startTime || 0) - (a.startTime || 0); });
    var settled = ((u && u.positions) || []).filter(function (p) {
      return (p.mode || 'demo') === mode;
    });
    return { live: live, settled: settled };
  }

  function renderHistory() {
    var u = user();
    var feed = $('historyFeed');
    if (!feed) return;
    var orders = ordersForMode(u);
    var html = [];
    var remain = histLimit();
    var i;
    for (i = 0; i < orders.live.length && remain > 0; i++, remain--) html.push(liveOrderRow(orders.live[i]));
    for (i = 0; i < orders.settled.length && remain > 0; i++, remain--) html.push(orderRow(orders.settled[i]));
    feed.innerHTML = html.length ? html.join('') : '<div class="empty-feed">' + t('noTradesHint') + '</div>';
  }

  var histSheetMode = 'real';
  // v2517 — changement de langue pendant que l'historique est ouvert : on le réécrit (sinon « Aucune position… »
  // et les mots des lignes restaient dans l'ancienne langue jusqu'à la prochaine ouverture).
  document.addEventListener('oro:lang', function () {
    try {
      renderHistory();
      var hs = $('historySheet');
      if (hs && hs.classList.contains('active')) renderHistorySheet();
    } catch (eHl) { /* ignore */ }
  });

  function renderHistorySheet(forceMode) {
    var el = $('historySheetFeed');
    if (!el) return;
    var u = user();
    var mode = (forceMode === 'real' || forceMode === 'demo')
      ? forceMode
      : histSheetMode;
    histSheetMode = mode;
    document.querySelectorAll('.hist-tab').forEach(function (btn) {
      btn.classList.toggle('on', btn.getAttribute('data-hist-mode') === mode);
    });
    if ($('histSheetTitle')) {
      $('histSheetTitle').textContent = t('tradeHist') || 'Historique des trades';
    }
    var live = (D6.Engine.getTrades ? D6.Engine.getTrades(mode) : []).filter(function (tr) {
      return !tr.mode || tr.mode === mode;
    });
    live.sort(function (a, b) { return (b.startTime || 0) - (a.startTime || 0); });
    var settled = ((u && u.positions) || []).filter(function (p) {
      return (p.mode || 'demo') === mode;
    });
    // Compte réel : l'historique complet vient du serveur (durable, jusqu'à 2 000 trades).
    if (mode === 'real' && D6.Api && D6.Api.token && D6.Api.token()) {
      if (!tradePage.at || Date.now() - tradePage.at > 20000) loadTradePage(true);
      if (tradePage.rows.length) {
        var seenT = {};
        tradePage.rows.forEach(function (p) { seenT[p.id] = 1; });
        settled = settled.filter(function (p) { return p && p.id && !seenT[p.id]; }).concat(tradePage.rows);
        settled.sort(function (a, b) { return String(b.at || '').localeCompare(String(a.at || '')); });
      }
    }
    // Android : miroir localStorage pour guests / reseau lent (demo only).
    if (IS_ANDROID && mode === 'demo') {
      var cached = readDemoTradeCache();
      if (cached.length) {
        var seen = {};
        settled.forEach(function (p) { if (p && p.id) seen[p.id] = 1; });
        cached.forEach(function (p) {
          if (!p || !p.id || seen[p.id]) return;
          if ((p.mode || 'demo') !== 'demo') return;
          settled.push(p);
          seen[p.id] = 1;
        });
        settled.sort(function (a, b) {
          return String(b.at || '').localeCompare(String(a.at || ''));
        });
      }
    }
    var rows = [];
    function durLabel(d) {
      d = Number(d) || 0;
      if (d >= 60) return (d / 60) + ' min';
      return d + 's';
    }
    function fmtHistMoney(n) {
      return String(D6.fmtFCFA(n) || '');
    }
    // Format en cartes (lisible sur tous les écrans, sans défilement de côté) :
    // logo + simulation + sens à gauche, gain / perte à droite, bouton reçu au bout.
    function hcIcon(assetId) {
      try {
        // v2394 : le nouveau logo (globe du marché, comme sur les cases du site) ; l'ancien pictogramme en secours.
        var chip = document.querySelector('.asset-chip[data-asset="' + assetId + '"]');
        var art = chip && chip.querySelector('.mk-art');
        var im0 = art && !art.querySelector('svg') && art.querySelector('img'); // v3558 : emblème en image (indices récents)
        if (im0) return '<span class="hc-globe hc-img" style="background:none;box-shadow:none"><img src="' + im0.getAttribute('src') + '" alt="" style="width:100%;height:100%;object-fit:contain;display:block"></span>';
        if (art && art.querySelector('svg')) {
          var cs = getComputedStyle(chip);
          var p1 = (cs.getPropertyValue('--p1') || '').trim() || '#C9B8FF';
          var p2 = (cs.getPropertyValue('--p2') || '').trim() || '#3B1D8F';
          var pg = (cs.getPropertyValue('--pg') || '').trim() || 'rgba(167,139,250,.45)';
          // v2422 : dégradés renommés (sinon le logo peut apparaître gris).
          var uid = 'h' + Math.random().toString(36).slice(2, 7);
          var ih = art.innerHTML.replace(/id="([^"]+)"/g, 'id="$1_' + uid + '"').replace(/url\(#([^)]+)\)/g, 'url(#$1_' + uid + ')');
          return '<span class="hc-globe" style="--p1:' + p1 + ';--p2:' + p2 + ';--pg:' + pg + '">' + ih + '</span>';
        }
        var ico = document.querySelector('.asset-chip[data-asset="' + assetId + '"] .asset-ico');
        return ico ? ico.innerHTML : '';
      } catch (eI) { return ''; }
    }
    function hcSide(side) {
      return side === 'call' ? '<span class="hc-side call">CALL ↗</span>' : '<span class="hc-side put">PUT ↘</span>';
    }
    live.forEach(function (tr) {
      var stake = Number(tr.stake || 0);
      var left = Math.max(0, Number(tr.timeLeft) || 0);
      var asset = D6.CONFIG.ASSETS[tr.assetId];
      var name = (asset && (asset.short || asset.name)) || tr.assetId || '-';
      rows.push('<div class="hc hc-live"><div class="hc-ico">' + hcIcon(tr.assetId) + '</div>' +
        '<div class="hc-main"><div class="hc-name">' + name + ' ' + hcSide(tr.side) + '</div>' +
        '<div class="hc-meta">' + (t('histOpen') || 'En cours') + ' · ' + fmtTimerLeft(left) + ' · ' + fmtHistMoney(stake) + '</div></div>' +
        '<div class="hc-res"><div class="hc-pnl">—</div><div class="hc-st">' + durLabel(tr.duration) + '</div></div><span></span></div>');
    });
    var shown = mode === 'real' ? Math.max(50, tradePage.rows.length) : 100;
    var rcList = settled.slice(0, shown);
    rcList.forEach(function (h, rcIdx) {
      var stake = Number(h.stake || 0);
      var payoutAmt = D6.roundMoney(stake * Number(h.payout || 1.88));
      var kind = resultKind(h);
      var net = kind === 'void' ? 0 : (kind === 'win' ? (payoutAmt - stake) : -stake);
      var res = kind === 'void' ? '0' : (kind === 'win' ? t('won') : t('expired'));
      var pnlCls = net > 0 ? 'hc-pnl w' : (net < 0 ? 'hc-pnl l' : 'hc-pnl');
      var pnlTxt = (net > 0 ? '+' : (net < 0 ? '-' : '')) + fmtHistMoney(Math.abs(net));
      rows.push('<div class="hc rc-open" data-rc="' + rcIdx + '"><div class="hc-ico">' + hcIcon(h.assetId) + '</div>' +
        '<div class="hc-main"><div class="hc-name">' + (h.assetName || h.assetId || '-') + ' ' + hcSide(h.side) + '</div>' +
        '<div class="hc-meta">' + (h.clock || fmtWhen(h.at)) + ' · ' + durLabel(h.duration) + ' · ' + fmtHistMoney(stake) + '</div></div>' +
        '<div class="hc-res"><div class="' + pnlCls + '">' + pnlTxt + '</div><div class="hc-st">' + res + '</div></div>' +
        '<button type="button" class="rc-dlbtn" aria-label="receipt">' + (D6.ReceiptIcon || '') + '</button></div>');
    });
    el.innerHTML = rows.length
      ? '<div class="hc-list">' + rows.join('') + '</div>' +
        (mode === 'real' && tradePage.more ? '<button type="button" class="btn-ghost tx-more" id="histMore">' + (t('seeMore') !== 'seeMore' ? t('seeMore') : t('m_seeMore')) + '</button>' : '')
      : '<div class="empty-feed">' + (t('noTradesHint') || 'Aucun trade pour l\'instant') + '</div>';
    var histMore = $('histMore');
    if (histMore) histMore.onclick = function () { loadTradePage(false); };
    // Reçu : un clic sur la ligne (ou sur le bouton) ouvre le reçu du trade.
    el.onclick = function (ev) {
      var trR = ev.target && ev.target.closest ? ev.target.closest('[data-rc]') : null;
      if (!trR || !D6.Receipt) return;
      var hR = rcList[Number(trR.getAttribute('data-rc'))];
      if (hR) D6.Receipt.trade(hR, mode);
    };
  }

  // Trades réels terminés, lus sur le serveur 50 par 50.
  var tradePage = { rows: [], more: false, busy: false, at: 0 };

  function loadTradePage(reset) {
    if (tradePage.busy || !(D6.Api && D6.Api.token && D6.Api.token())) return;
    tradePage.busy = true;
    tradePage.at = Date.now();
    var offset = reset ? 0 : tradePage.rows.length;
    D6.Api.post('tradeHistory', { offset: offset, limit: 50 }).then(function (remote) {
      tradePage.busy = false;
      if (!(remote && remote.ok && Array.isArray(remote.rows))) return;
      var list = remote.rows.map(function (o) {
        var asset = D6.CONFIG.ASSETS[o.assetId];
        return {
          id: o.id,
          at: o.at,
          assetId: o.assetId,
          assetName: (asset && (asset.short || asset.name)) || o.assetId,
          side: o.side,
          stake: Number(o.stake) || 0,
          duration: o.duration,
          payout: Number(o.payout) || 1.88,
          net: Number(o.net) || 0,
          status: o.status,
          entryPrice: o.entryPrice,
          exitPrice: o.exitPrice,
          mode: 'real'
        };
      });
      tradePage.rows = reset ? list : tradePage.rows.concat(list);
      tradePage.more = !!remote.more;
      var sheet = $('historySheet');
      if (sheet && sheet.classList.contains('active') && histSheetMode === 'real') renderHistorySheet('real');
    }, function () { tradePage.busy = false; });
  }

  /*
   * « Astuce trading » (activer MA / BB / EMA), après 5 pertes de suite, jamais pendant un trade.
   *  - DÉMO : une seule fois ; fermée → plus jamais en démo sur cet appareil.
   *  - RÉEL : revient seulement après 60 nouveaux trades réels depuis la dernière fois, et jamais
   *    deux fois le même jour (un joueur régulier la revoit de temps en temps, sans être agacé).
   */
  var TIP_STATE_LS = 'oro_tip_state';
  var TIP_REAL_GAP = 60;
  function tipState() {
    try { return JSON.parse(localStorage.getItem(TIP_STATE_LS) || '{}') || {}; } catch (eT) { return {}; }
  }
  function saveTipState(s) {
    try { localStorage.setItem(TIP_STATE_LS, JSON.stringify(s)); } catch (eT2) { /* ignore */ }
  }
  function noteSettledForTip(mode) {
    if (mode !== 'real') return;
    var s = tipState();
    s.realCount = (s.realCount || 0) + 1;
    saveTipState(s);
  }

  function markTipClosed() {
    var s = tipState();
    if (s.lastMode !== 'real') s.demoDone = true;
    saveTipState(s);
  }

  function maybeLossStreakTip(u, mode) {
    if (!u || (u.consecutiveLosses || 0) < 5) return;
    if (D6.Engine && D6.Engine.liveCount && D6.Engine.liveCount()) return;
    mode = mode === 'real' ? 'real' : 'demo';
    var s = tipState();
    var today = new Date().toISOString().slice(0, 10);
    if (mode === 'real') {
      if (s.realShownAt != null && (s.realCount || 0) - s.realShownAt < TIP_REAL_GAP) return;
      if (s.realShownDay === today) return;
      s.realShownAt = s.realCount || 0;
      s.realShownDay = today;
    } else {
      if (s.demoDone || s.demoShownDay === today) return;
      s.demoShownDay = today;
    }
    s.lastMode = mode;
    saveTipState(s);
    openModal('tipModal');
  }

  // v2661 (propriétaire) — messages pour les VISITEURS (pas encore inscrits), comme les grandes plateformes :
  //  · « Compte réel = vrai argent » : quand il touche COMPTE RÉEL (requireAccount) ;
  //  · « Bravo, tu sais trader ! » : à chaque série de 2 trades gagnés d'affilée en démo ;
  //  · « Tu es prêt pour le réel » : après 6 trades joués (gagnés ou perdus), puis tous les 12.
  // Jamais deux à la suite (90 s d'écart), jamais pendant un trade ouvert, jamais pour un inscrit.
  var COACH_ICO = {
    user: '<svg viewBox="0 0 24 24"><circle cx="10" cy="8" r="4"/><path d="M3 20c0-4 3-6 7-6s7 2 7 6"/><path d="M19 8v6M16 11h6"/></svg>',
    card: '<svg viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M3 10.5h18M7 15h4"/></svg>',
    chart: '<svg viewBox="0 0 24 24"><path d="M4 18l5-6 4 3 7-8"/><path d="M15 7h5v5"/></svg>',
    cash: '<svg viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="2.5"/><circle cx="12" cy="12" r="3"/><path d="M6 9.5v.01M18 14.5v.01"/></svg>',
    bag: '<svg class="pi" viewBox="0 0 24 24"><path d="M4 7.5h14.5a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2V6a1.5 1.5 0 0 1 1.5-1.5H17"/><path d="M16 13.5h2.5"/><circle cx="16.2" cy="13.5" r=".6" class="pi-fill"/></svg>',
    cap: '<svg class="pi" viewBox="0 0 24 24"><path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v3M8.5 20h7M10 16h4l.6 4H9.4z"/></svg>',
    trophy: '<svg class="pi" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.8"/><circle cx="12" cy="12" r="1.6" class="pi-fill"/></svg>',
    pad: '<svg viewBox="0 0 24 24"><path d="M7 8h10a5 5 0 0 1 4.6 6.9l-.9 2.2a2.5 2.5 0 0 1-4.2.5L15 16H9l-1.5 1.6a2.5 2.5 0 0 1-4.2-.5l-.9-2.2A5 5 0 0 1 7 8z"/><path d="M8 11v3M6.5 12.5h3M15.5 12h.01M17.5 13.5h.01"/></svg>',
    coin: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M14.5 9c-.6-.8-1.5-1.2-2.5-1.2-1.6 0-2.7.8-2.7 2s1 1.7 2.7 2 2.7.8 2.7 2-1.1 2-2.7 2c-1.1 0-2-.4-2.7-1.2M12 6.5v11"/></svg>',
    yes: '<svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    no: '<svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    eye: '<svg viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/></svg>',
    shield: '<svg viewBox="0 0 24 24"><path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.2-7.5 9.5-4.3-1.3-7.5-4.9-7.5-9.5V6z"/><path d="M8.8 12.2l2.2 2.2 4.2-4.4"/></svg>'
  };
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }
  function coachState() {
    try { return JSON.parse(sessionStorage.getItem('oro_coach') || '{}') || {}; } catch (e) { return {}; }
  }
  function coachSave(s) {
    try { sessionStorage.setItem('oro_coach', JSON.stringify(s)); } catch (e) { /* ignore */ }
  }
  function coachSteps(list) {
    var h = '<div class="coach-steps">';
    list.forEach(function (it, i) {
      if (i) h += '<span class="coach-ar">›</span>';
      h += '<div class="coach-st"><i>' + COACH_ICO[it[0]] + '</i><b>' + esc(t(it[1])) + '</b></div>';
    });
    return h + '</div>';
  }
  function coachHtml(kind) {
    if (kind === 'real') {
      return '<div class="coach-big">' + COACH_ICO.bag + '</div><h2>' + esc(t('coachRealT')) + '</h2><p>' + esc(t('coachRealS')) + '</p>' +
        coachSteps([['user', 'coachStepJoin'], ['card', 'coachStepDep'], ['chart', 'coachStepPlay'], ['cash', 'coachStepOut']]) +
        '<button type="button" class="coach-go">' + esc(t('coachRealBtn')) + '</button><button type="button" class="coach-later">' + esc(t('coachLater')) + '</button>';
    }
    if (kind === 'win') {
      return '<div class="coach-big">' + COACH_ICO.cap + '</div><h2>' + esc(t('coachWinT')) + '</h2><p>' + esc(t('coachWinS')) + '</p>' +
        '<div class="coach-cmp"><div class="coach-col"><i>' + COACH_ICO.pad + '</i><div class="ct">' + esc(t('coachDemo')) + '</div>' +
        '<div class="cl no">' + COACH_ICO.no + esc(t('coachDemo1')) + '</div><div class="cl no">' + COACH_ICO.no + esc(t('coachDemo2')) + '</div></div>' +
        '<div class="coach-col real"><i>' + COACH_ICO.coin + '</i><div class="ct">' + esc(t('coachReal')) + '</div>' +
        '<div class="cl yes">' + COACH_ICO.yes + esc(t('coachReal1')) + '</div><div class="cl yes">' + COACH_ICO.yes + esc(t('coachReal2')) + '</div></div></div>' +
        '<button type="button" class="coach-go">' + esc(t('coachWinBtn')) + '</button><button type="button" class="coach-later">' + esc(t('coachKeepDemo')) + '</button>';
    }
    if (kind === 'dep') {
      return '<div class="coach-big">' + COACH_ICO.bag + '</div><h2>' + esc(t('coachDepT')) + '</h2><p>' + esc(t('coachDepS')) + '</p>' +
        coachSteps([['card', 'coachStepDep'], ['chart', 'coachStepPlay'], ['cash', 'coachStepOut']]) +
        '<button type="button" class="coach-go">' + esc(t('coachDepBtn')) + '</button><button type="button" class="coach-later">' + esc(t('coachLater')) + '</button>';
    }
    if (kind === 'calm') {
      // 2026-10-20 (propriétaire) : nombre EXACT d'indices (« {n} marchés »), compté sur la liste réelle
      var nIdx = 55;
      try { nIdx = Object.keys(D6.CONFIG.ASSETS).length || nIdx; } catch (eN) { /* garde 55 */ }
      var tip = function (ico, key) { return '<div class="coach-tip"><i>' + COACH_ICO[ico] + '</i><span>' + esc(String(t(key)).replace('{n}', nIdx)) + '</span></div>'; };
      return '<div class="coach-big">' + COACH_ICO.trophy + '</div><h2>' + esc(t('coachCalmT')) + '</h2><p>' + esc(t('coachCalmS')) + '</p>' +
        // v2678 (propriétaire) : plus de titre « Garde ton calme » ; 6 conseils utiles ; bouton « J'ai compris ».
        '<div class="coach-tips">' + tip('chart', 'coachCalm1') + tip('coin', 'coachCalm2') + tip('pad', 'coachCalm3') + tip('eye', 'coachCalm5') + tip('shield', 'coachCalm6') + tip('cap', 'coachCalm4') + '</div>' +
        '<button type="button" class="coach-go">' + esc(t('coachCalmBtn')) + '</button><button type="button" class="coach-later">' + esc(t('coachLater')) + '</button>';
    }
    return '<div class="coach-big">' + COACH_ICO.trophy + '</div><h2>' + esc(t('coachReadyT')) + '</h2><p>' + esc(t('coachReadyS')) + '</p>' +
      '<div class="coach-prog"><i></i></div><div class="coach-pl"><span>' + esc(t('coachDemo')) + '</span><span>' + esc(t('coachReal')) + '</span></div>' +
      coachSteps([['user', 'coachStep1min'], ['card', 'coachStepDep2'], ['cash', 'coachStepOut']]) +
      '<button type="button" class="coach-go">' + esc(t('coachReadyBtn')) + '</button><button type="button" class="coach-later">' + esc(t('coachLater')) + '</button>';
  }
  function coachClose() {
    var m = document.getElementById('coachModal');
    if (m) m.classList.remove('on');
  }
  // v2662 (propriétaire) — règles « anti-agacement » de TOUS les messages (par compte, ou « visiteur ») :
  // chacun au plus 1 fois / 24 h ; fermé 2 fois (« Plus tard » ou toucher à côté) → pause de 30 jours ;
  // jamais 2 messages à moins de 90 s ; jamais pendant un trade ouvert ou une autre fenêtre.
  var COACH_DAY = 86400000, COACH_PAUSE = 30 * COACH_DAY;
  function coachKey() { var u = user(); return 'oro_coach2_' + (u && !isGuest(u) ? String(u.id || 'u') : 'guest'); }
  function coachRules() { try { return JSON.parse(localStorage.getItem(coachKey()) || '{}') || {}; } catch (e) { return {}; } }
  function coachRulesSave(r) { try { localStorage.setItem(coachKey(), JSON.stringify(r)); } catch (e) { /* ignore */ } }
  function coachCan(kind) {
    var r = coachRules()[kind] || {}, now = Date.now();
    return now >= (r.pause || 0) && now - (r.last || 0) >= COACH_DAY;
  }
  function coachMark(kind, what) {
    var all = coachRules(), r = all[kind] || {};
    if (what === 'show') r.last = Date.now();
    if (what === 'dismiss') {
      r.no = (r.no || 0) + 1;
      if (r.no >= 2) { r.pause = Date.now() + COACH_PAUSE; r.no = 0; }
    }
    all[kind] = r;
    coachRulesSave(all);
  }
  function coachDeposited(u) {
    if (!u) return false;
    if ((Number(u.realDepositTotal) || 0) > 0 || (Number(u.depositTotal) || 0) > 0) return true;
    try { if (D6.Store.realBalance && D6.Store.realBalance(u) > 0) return true; } catch (e) { /* ignore */ }
    return false;
  }
  var coachKind = '';
  function coachDismiss() {
    var m = document.getElementById('coachModal');
    if (m && m.classList.contains('on') && coachKind) coachMark(coachKind, 'dismiss');
    coachClose();
  }
  function coachArmed(m, e) {
    var at = m._shownAt || 0;
    return Date.now() - at > 600 && ((m._downAt || 0) > at + 250 || (e && e.detail === 0));
  }
  // Affiche un message. force = demandé par le joueur (COMPTE RÉEL) : sans les limites.
  function coachShow(kind, onGo, force) {
    try {
      var guestKinds = { real: 1, win: 1, ready: 1 };
      if (guestKinds[kind] && !isGuest()) return false;
      if (kind === 'dep' && (isGuest() || coachDeposited(user()))) return false;
      var s = coachState();
      if (!force) {
        if (s.lastAt && Date.now() - s.lastAt < 90000) return false;
        if (!coachCan(kind)) return false;
      }
      var m = document.getElementById('coachModal');
      if (!m) {
        m = document.createElement('div');
        m.id = 'coachModal';
        m.innerHTML = '<div class="coach-dim"></div><div class="coach-card" role="dialog" aria-modal="true"><div class="coach-rays"></div><div class="coach-body"></div></div>';
        document.body.appendChild(m);
        // 2026-10-23 (propriétaire : « Recharger s'ouvre tout seul ») : ce message monte du BAS, juste au-dessus d'ACHETER /
        // VENDRE, 1,6 s après un trade : un toucher déjà en cours (ou un 2e toucher rapide) tombait sur « Recharger » (coach-go).
        // Seul un toucher COMMENCÉ sur le message, 0,6 s après son arrivée, compte.
        m.addEventListener('pointerdown', function () { m._downAt = Date.now(); }, true);
        m.addEventListener('touchstart', function () { m._downAt = Date.now(); }, { capture: true, passive: true });
        m.querySelector('.coach-dim').addEventListener('click', function (e) { if (coachArmed(m, e)) coachDismiss(); });
      }
      coachKind = kind;
      m._shownAt = Date.now();
      m.querySelector('.coach-body').innerHTML = coachHtml(kind);
      m.querySelector('.coach-later').addEventListener('click', function (e) { if (coachArmed(m, e)) coachDismiss(); });
      m.querySelector('.coach-go').addEventListener('click', function (e) {
        if (!coachArmed(m, e)) return;
        coachClose();
        if (typeof onGo === 'function') { onGo(); return; }
        if (kind === 'calm') return;
        try { leaveTradeFullscreen(); } catch (eF) { /* ignore */ }
        if (kind === 'dep') { openDeposit(); return; }
        showAuthScreen('register', { fromReal: true });
      });
      s.lastAt = Date.now();
      coachSave(s);
      coachMark(kind, 'show');
      requestAnimationFrame(function () { m.classList.add('on'); });
      return true;
    } catch (e) { return false; }
  }
  D6.Coach = { show: function (k) { return coachShow(k); }, note: function (r) { maybeConvertPrompt(r); }, close: coachClose, reset: function () { try { localStorage.removeItem(coachKey()); sessionStorage.removeItem('oro_coach'); } catch (e) { /* ignore */ } } };
  function maybeConvertPrompt(res) {
    if (!res || res.voided) return;
    var u = user();
    if (!u) return;
    var guest = isGuest(u);
    var mode = (res.trade && res.trade.mode) === 'real' ? 'real' : 'demo';
    var s = coachState();
    if (mode === 'demo') s.n = (s.n || 0) + 1;
    s.win = res.won ? (s.win || 0) + 1 : 0;
    s.loss = res.won ? 0 : (s.loss || 0) + 1;
    var kind = '';
    if (s.loss >= 3) { kind = 'calm'; s.loss = 0; }
    else if (guest && mode === 'demo' && s.win >= 3) { kind = 'win'; s.win = 0; }
    else if (guest && mode === 'demo' && s.n >= 4 && !s.readyDone) { kind = 'ready'; s.readyDone = 1; }
    else if (!guest && mode === 'demo' && s.win >= 3 && !coachDeposited(u)) { kind = 'dep'; s.win = 0; }
    coachSave(s);
    if (!kind) return;
    // Laisse voir le résultat du trade ; jamais pendant un autre trade ouvert ou une fenêtre ouverte.
    setTimeout(function () {
      if (D6.Engine && D6.Engine.liveCount && D6.Engine.liveCount()) return;
      if (document.querySelector('.modal-backdrop.active, .modal.active')) return;
      coachShow(kind);
    }, 1600);
  }
  function profitFromResult(res) {
    if (!res) return 0;
    var stake = Number((res.trade && res.trade.stake) || (res.position && res.position.stake) || 0);
    if (res.won) {
      // Montant total crédité (mise × multiplicateur), pas le net.
      if (res.position && res.position.stake) {
        return D6.roundMoney(Number(res.position.stake) * Number(res.position.payout || 1.88));
      }
      if (res.trade && res.trade.stake) {
        return D6.roundMoney(Number(res.trade.stake) * Number(res.trade.payout || 1.88));
      }
      if (res.net != null && res.position && res.position.stake) {
        return Math.abs(Number(res.net)) + Number(res.position.stake);
      }
    }
    if (stake > 0) return -D6.roundMoney(stake);
    if (res.net != null && Number(res.net) < 0) return D6.roundMoney(Number(res.net));
    return 0;
  }

  function patchHistorySoon() {
    if (histPatch) return;
    histPatch = setTimeout(function () {
      histPatch = 0;
      renderHistory();
    }, 80);
  }

  function syncTradeButtons() {
    var call = $('btnCall');
    var put = $('btnPut');
    if (call) {
      call.disabled = false;
      call.removeAttribute('disabled');
      call.classList.remove('locked', 'soft-pause');
    }
    if (put) {
      put.disabled = false;
      put.removeAttribute('disabled');
      put.classList.remove('locked', 'soft-pause');
    }
    var hint = $('tradeLockHint');
    if (hint) hint.classList.remove('on');
  }

  function applyOfficialReal(value, opts) {
    var u = user();
    if (!u || !D6.Store.setBalanceMode) return false;
    var real = Number(value);
    if (!isFinite(real) || real < 0) return false;
    // Fix solde réel : ne PAS corriger quand le serveur fait autorité (force / fromTrade).
    if (D6.correctStakeReserve && !(opts && (opts.force || opts.fromTrade))) {
      real = D6.correctStakeReserve(real);
    }
    var local = D6.Store.realBalance ? Number(D6.Store.realBalance(u)) || 0 : 0;
    var force = !!(opts && opts.force);
    var fromMe = !!(opts && opts.fromMe);
    var fromTrade = !!(opts && opts.fromTrade);
    var allowRaise = !!(opts && opts.allowRaise) || !!D6.holdDepositReal;
    var reserve = D6.stakeReserve;
    var undoingDouble = !!(reserve && Date.now() < reserve.until && Math.abs(real - reserve.once) <= 0.05 && real > local + 0.009);
    var locks = getBalanceLocks();
    var locked = locks && Date.now() < locks.until;
    var recentSettle = lastSettleAt && Date.now() - lastSettleAt < 30000;
    // Gel trade : me/poll bloqués ; place/settle (fromTrade) OK ; dépôt (holdDepositReal) OK.
    if (tradeBalanceFrozen() && !fromTrade && !D6.holdDepositReal) return false;
    // UNE CAISSE : réponse serveur (me / dépôt / trade) = vérité.
    // Seul un zéro explicite (allowZero) peut écraser un solde local positif.
    if (fromMe || fromTrade) {
      if (real <= 0.009 && local > 0.009 && !(opts && opts.allowZero)) return false;
      lastOfficialReal = real;
      D6.holdPull = true;
      D6.Store.setBalanceMode(u, 'real', real);
      D6.holdPull = false;
      return true;
    }
    if (real <= 0.009 && local > 0.009 && !(opts && opts.allowZero)) return false;
    var stalePreStake = reserve && Date.now() < reserve.until && real > local + 0.009
      && Math.abs(real - (local + Number(reserve.stake) || 0)) <= 0.09;
    if (stalePreStake && !D6.holdDepositReal && !force) return false;
    if (!force && !undoingDouble && !D6.holdDepositReal) {
      if (locked && real + 0.02 < local) return false;
      if (recentSettle && Math.abs(real - local) > 0.02) return false;
    }
    if (real > local + 0.009 && !allowRaise && !force && !undoingDouble && !D6.holdDepositReal) return false;
    lastOfficialReal = real;
    D6.holdPull = true;
    D6.Store.setBalanceMode(u, 'real', real);
    D6.holdPull = false;
    return true;
  }

  function adoptServerBook(remote) {
    var u = user();
    if (!u || !remote) return;
    var changed = false;
    if (Array.isArray(remote.positions) && remote.positions.length && D6.Store.addPosition) {
      var seen = {};
      (u.positions || []).forEach(function (p) { if (p && p.id) seen[p.id] = 1; });
      remote.positions.forEach(function (p) {
        if (!p || !p.id || seen[p.id]) return;
        u.positions = u.positions || [];
        u.positions.push(p);
        seen[p.id] = 1;
        changed = true;
      });
    }
    if (Array.isArray(remote.openOrders) && remote.openOrders.length) {
      u.openTrades = u.openTrades || [];
      var have = {};
      u.openTrades.forEach(function (t) { if (t && t.id) have[t.id] = 1; });
      remote.openOrders.forEach(function (t) {
        if (!t || !t.id || have[t.id]) return;
        u.openTrades.push(t);
        have[t.id] = 1;
        changed = true;
      });
      if (D6.Engine && D6.Engine.restoreOpen) D6.Engine.restoreOpen(u);
    }
    if (changed) D6.Store.saveUser(u);
  }

  /**
   * Même compte ouvert sur plusieurs appareils : un trade RÉEL lancé sur le téléphone apparaît
   * aussi sur le PC (et inversement) au prochain « me » (toutes les 8 s environ).
   * Garde-fous : seulement le compte réel (le serveur tient le solde et paie une seule fois),
   * jamais un trade déjà fini ici, ni un trade qui expire dans moins de 2 s.
   */
  function mirrorOtherDeviceTrades(r) {
    try {
      var u = user();
      if (!u || !r || !r.ok || !Array.isArray(r.openOrders) || !r.openOrders.length) return;
      if (isGuest(u)) return;
      var done = {};
      (u.positions || []).forEach(function (p) { if (p && p.id) done[p.id] = 1; });
      var known = {};
      (u.openTrades || []).forEach(function (t) { if (t && t.id) known[t.id] = 1; });
      var now = Date.now();
      var fresh = r.openOrders.filter(function (t) {
        if (!t || !t.id || t.mode !== 'real' || t.settled) return false;
        if (done[t.id] || known[t.id]) return false;
        var exp = Number(t.expiryTime) || 0;
        return !(exp > 0 && exp - now < 2000);
      });
      if (!fresh.length) return;
      adoptServerBook({ openOrders: fresh });
    } catch (eMirror) { /* ignore */ }
  }

  function adoptOfficialVault(vault, opts) {
    if (!vault || !user()) return false;
    if (!Object.prototype.hasOwnProperty.call(vault, 'real')) return false;
    return applyOfficialReal(vault.real, opts);
  }

  function adoptSettledVault(vault, settledMode) {
    if (!vault || !user()) return false;
    if (settledMode !== 'real') return false;
    return adoptOfficialVault(vault);
  }

  function fillProfile() {
    var u = user();
    if (!u) return;
    loadRecvCache(u);
    $('profName').textContent = isGuest(u) ? t('m_guest') : (u.displayName || 'Trader');
    paintMyAvatar(u);
    // v2777 (propriétaire) : UN SEUL identifiant partout — « R » + 3 lettres + 3 chiffres au hasard (ex. RKBT482), donné par le serveur
    if ($('profPublicId')) showMyRid(u);
    // 2026-11-12 (revue) : un invité ne voit jamais l'adresse interne « guest@orolado.local » (ligne cachée)
    var gEm = isGuest(u) || /@orolado\.local$/i.test(String(u.email || ''));
    $('profEmail').textContent = gEm ? '' : u.email;
    try { var emRow = $('profEmail').closest('.list-row'); if (emRow) emRow.hidden = gEm; } catch (eEm) { /* ignore */ }
    if ($('profSince')) $('profSince').textContent = fmtMemberSince(u.createdAt || u.created_at);
    var real = D6.Store.realBalance ? D6.Store.realBalance(u) : 0;
    if ($('profWalletBal')) $('profWalletBal').textContent = D6.fmtMoney(real);
    profRecvCoin = 'usdt';
    paintProfRecv();
    prefetchRecv('usdt');
    ['btc', 'eth', 'bnb'].forEach(function (id, i) {
      setTimeout(function () { prefetchRecv(id); }, 280 + i * 320);
    });
    setAdminBtns(u);
  }

  var profRecvCoin = 'usdt';
  var recvCache = {};
  var recvBusy = {};
  var recvFailed = {};
  var recvTimers = {};
  // Une adresse OxaPay ne sert qu'une fois (payée ou expirée = OxaPay ne la surveille plus) :
  // on ne montre une adresse que si le serveur l'a donnée il y a moins de 10 min, et jamais
  // après un dépôt crédité (le serveur en donne alors une nouvelle).
  var recvFresh = {};
  function recvIsFresh(key) { return !!recvFresh[key] && Date.now() - recvFresh[key] < 600000; }

  function recvCacheKey(u) {
    return 'oro_recv_cache_' + String((u && u.id) || 'guest');
  }

  function loadRecvCache(u) {
    try {
      var raw = sessionStorage.getItem(recvCacheKey(u));
      recvCache = raw ? (JSON.parse(raw) || {}) : {};
    } catch (e0) { recvCache = {}; }
    if (u && u.recvAddrs) {
      ['usdt', 'btc', 'eth', 'bnb'].forEach(function (k) {
        if (u.recvAddrs[k] && !recvCache[k]) recvCache[k] = u.recvAddrs[k];
      });
    }
  }

  function saveRecvCache(u) {
    try { sessionStorage.setItem(recvCacheKey(u || user()), JSON.stringify(recvCache)); } catch (e1) { /* ignore */ }
  }

  function profRecvMeta(id) {
    if (id === 'btc') return { coin: 'btc', min: 15, cache: 'btc' };
    if (id === 'eth') return { coin: 'eth', min: 15, cache: 'eth' };
    if (id === 'bnb') return { coin: 'bnb', min: 10, cache: 'bnb' }; // 2026-11-12 : TRX → BNB (coffre)
    return { coin: 'usdt_trc20', min: 5, cache: 'usdt' };
  }

  function persistRecv(id, addr) {
    if (!addr || isStaticPlatAddr(addr)) return;
    var key = profRecvMeta(id).cache;
    recvCache[key] = addr;
    recvFresh[key] = Date.now();
    var u = user();
    if (!u || isGuest(u)) return;
    u.recvAddrs = u.recvAddrs || {};
    if (u.recvAddrs[key] === addr) {
      saveRecvCache(u);
      return;
    }
    u.recvAddrs[key] = addr;
    saveRecvCache(u);
    D6.Store.saveUser(u);
    if (D6.Api && D6.Api.token()) {
      D6.Api.post('upsert', { user: u }).catch(function () { /* ignore */ });
    }
  }

  function isStaticPlatAddr(addr) {
    var a = String(addr || '').trim();
    if (!a) return false;
    var plat = String((D6.CONFIG && D6.CONFIG.USDT_TRC20_ADDRESS) || 'TD32ZDYDvhej6MGk7ZsYC5jLKDdCoJquP1').trim();
    return plat !== '' && a.toLowerCase() === plat.toLowerCase();
  }

  function assignedRecv(id) {
    var key = profRecvMeta(id).cache;
    if (!recvIsFresh(key)) return '';
    var u = user();
    var addr = '';
    if (u && u.recvAddrs && u.recvAddrs[key]) addr = String(u.recvAddrs[key] || '');
    if (!addr && recvCache[key]) addr = String(recvCache[key] || '');
    if (addr && !isStaticPlatAddr(addr)) return rawCryptoAddr(addr) || addr;
    return '';
  }

  function paintProfRecv() {
    var el = $('profWalletAddr');
    var copyBtn = $('btnCopyWallet');
    var meta = profRecvMeta(profRecvCoin);
    document.querySelectorAll('.wallet-tab').forEach(function (btn) {
      var on = btn.getAttribute('data-recv') === profRecvCoin;
      btn.classList.toggle('on', on);
      btn.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    var addr = assignedRecv(profRecvCoin);
    var busy = !!recvBusy[meta.cache];
    if (el) {
      el.textContent = addr || t('m_addrGen');
      el.title = addr;
    }
    if (copyBtn) copyBtn.disabled = !addr;
  }

  function prefetchRecv(id, force) {
    var meta = profRecvMeta(id || 'usdt');
    var existing = assignedRecv(id || 'usdt');
    if (existing && !force) {
      recvFailed[meta.cache] = false;
      paintProfRecv();
      return;
    }
    var u = user();
    if (!u || isGuest(u) || typeof postOxaInvoice !== 'function') {
      recvFailed[meta.cache] = true;
      paintProfRecv();
      return;
    }
    if (recvBusy[meta.cache]) return;
    recvBusy[meta.cache] = true;
    recvFailed[meta.cache] = false;
    paintProfRecv();
    if (recvTimers[meta.cache]) clearTimeout(recvTimers[meta.cache]);
    recvTimers[meta.cache] = setTimeout(function () {
      if (!recvIsFresh(meta.cache)) {
        recvBusy[meta.cache] = false;
        recvFailed[meta.cache] = true;
        paintProfRecv();
      }
    }, 8000);
    ensureApiToken().then(function (tok) {
      return postOxaInvoice({
        token: tok || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
        amount: meta.min,
        coin: meta.coin,
        confirmed: true
      });
    }).then(function (remote) {
      recvBusy[meta.cache] = false;
      if (recvTimers[meta.cache]) clearTimeout(recvTimers[meta.cache]);
      if (remote && remote.ok && remote.address) {
        persistRecv(id || 'usdt', String(remote.address));
        recvFailed[meta.cache] = false;
        if (meta.cache === 'usdt') liveDepositAddr = recvCache.usdt;
        if (remote.orderId && meta.cache === 'usdt') oxaInvoice = remote;
      } else if (!recvCache[meta.cache]) {
        recvFailed[meta.cache] = true;
        if (!force) {
          setTimeout(function () { prefetchRecv(id || 'usdt', true); }, 1400);
        }
      }
      paintProfRecv();
    }).catch(function () {
      recvBusy[meta.cache] = false;
      if (recvTimers[meta.cache]) clearTimeout(recvTimers[meta.cache]);
      if (!recvCache[meta.cache]) {
        recvFailed[meta.cache] = true;
        if (!force) {
          setTimeout(function () { prefetchRecv(id || 'usdt', true); }, 1400);
        }
      }
      paintProfRecv();
    });
  }

  function copyTextSilent(addr, onOk) {
    if (!addr) return;
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(addr).then(onOk).catch(function () {
        try {
          var ta = document.createElement('textarea');
          ta.value = addr;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          document.body.removeChild(ta);
          onOk();
        } catch (e) { toast(addr, ''); }
      });
      return;
    }
    toast(addr, '');
  }

  function bindWalletCard() {
    document.querySelectorAll('.wallet-tab').forEach(function (btn) {
      if (btn._oroBound) return;
      btn._oroBound = true;
      bindAndroidTap(btn, function () {
        var id = btn.getAttribute('data-recv') || 'usdt';
        profRecvCoin = id;
        paintProfRecv();
        prefetchRecv(id);
      });
    });
    if ($('btnCopyWallet') && !$('btnCopyWallet')._oroBound) {
      $('btnCopyWallet')._oroBound = true;
      bindAndroidTap($('btnCopyWallet'), function () {
        var addr = assignedRecv(profRecvCoin);
        if (!addr) {
          prefetchRecv(profRecvCoin, true);
          toast(({ fr: 'Adresse en cours de génération…', es: 'Generando la dirección…', pt: 'Gerando o endereço…', ar: 'جارٍ إنشاء العنوان…', tr: 'Adres oluşturuluyor…', vi: 'Đang tạo địa chỉ…', id: 'Membuat alamat…', ru: 'Создаём адрес…', de: 'Adresse wird erstellt…', hi: 'पता बनाया जा रहा है…', zh: '正在生成地址…' })[lang2()] || 'Generating address…', '');
          return;
        }
        var copyBtn = $('btnCopyWallet');
        copyTextSilent(addr, function () {
          copyBtn.textContent = t('copied') || 'Copied';
          copyBtn.classList.add('is-copied');
          setTimeout(function () {
            copyBtn.textContent = t('copyId') || 'Copier';
            copyBtn.classList.remove('is-copied');
          }, 1200);
        });
      });
    }
  }

  function fmtMemberSince(iso) {
    var d = iso ? new Date(iso) : null;
    if (!d || isNaN(d.getTime())) return '—';
    var lang = (D6.I18N && D6.I18N.lang) || 'fr';
    try {
      return d.toLocaleDateString(lang, { day: 'numeric', month: 'long', year: 'numeric' });
    } catch (eDt) {
      return d.toISOString().slice(0, 10);
    }
  }

  function copyText(txt, btn) {
    if (!txt || txt === '—') return;
    function ok() {
      if (!btn) return;
      btn.textContent = t('copied') || 'Copied';
      setTimeout(function () { btn.textContent = t('copyId') || 'Copier'; }, 1200);
    }
    function fallback() {
      try {
        var ta = document.createElement('textarea');
        ta.value = txt; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        document.execCommand('copy'); document.body.removeChild(ta); ok();
      } catch (e) { /* ignore */ }
    }
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(txt).then(ok).catch(fallback);
    else fallback();
  }

  // v2481 — ACHETER / VENDRE : au toucher, le bouton s'allume en VERT plein (achat) ou ROUGE plein (vente), comme sur
  // les grandes plateformes. Affichage seulement (le trade, lui, part comme avant).
  (function tradeLight() {
    var ev = window.PointerEvent ? 'pointerdown' : 'touchstart';
    document.addEventListener(ev, function (e) {
      var b = e.target && e.target.closest ? e.target.closest('#btnCall, #btnPut, .btn-trade') : null;
      if (!b) return;
      b.classList.remove('is-lit');
      void b.offsetWidth;
      b.classList.add('is-lit');
      clearTimeout(b._litT);
      b._litT = setTimeout(function () { b.classList.remove('is-lit'); }, 420);
    }, { passive: true, capture: true });
  })();

  // v2465 — « Copier » : le bouton s'allume en vert un court instant, on voit tout de suite que c'est copié.
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('.btn-copy-id, .wallet-copy') : null;
    if (!b) return;
    b.classList.remove('is-copied');
    void b.offsetWidth;
    b.classList.add('is-copied');
    clearTimeout(b._copiedT);
    b._copiedT = setTimeout(function () { b.classList.remove('is-copied'); }, 1500);
  }, true);

  function bindCopyEmail() {
    var btn = $('btnCopyEmail');
    if (!btn || btn._oroBound) return;
    btn._oroBound = true;
    btn.addEventListener('click', function () {
      copyText(($('profEmail') && $('profEmail').textContent) || '', btn);
    });
  }

  /** Changer d'adresse : code à l'adresse actuelle, puis à la nouvelle ; « autres appareils ». */
  function bindEmailChange() {
    if (!$('btnOpenEmail') || $('btnOpenEmail')._oroBound) return;
    $('btnOpenEmail')._oroBound = true;
    var step = 'new';
    var busy = false;
    var left = 0;
    var timer = null;
    var target = '';
    var sentAt = 0;
    function err(id, msg) {
      var el = $(id);
      if (!el) return;
      el.textContent = L(msg) || '';
      el.classList.toggle('on', !!msg);
    }
    function lead(msg) { if ($('emailLead')) $('emailLead').textContent = msg || ''; }
    function paintResend() {
      var link = $('btnEmailResend');
      if (!link) return;
      link.textContent = left > 0 ? t('otpResendIn').replace('{s}', String(left)) : t('otpResend');
      setResendWait(link, left > 0);
    }
    function countdown(sec) {
      left = Math.max(0, parseInt(sec, 10) || 60);
      if (timer) clearInterval(timer);
      paintResend();
      timer = setInterval(function () {
        left -= 1;
        if (left <= 0) { left = 0; clearInterval(timer); timer = null; }
        paintResend();
      }, 1000);
    }
    function setStep(s) {
      step = s;
      if ($('formEmail')) $('formEmail').setAttribute('data-step', s);
      if ($('emailStepNew')) $('emailStepNew').classList.toggle('hidden', s !== 'new');
      if ($('emailStepCode')) $('emailStepCode').classList.toggle('hidden', s === 'new');
      var btn = $('btnEmailPrimary');
      if (btn) btn.textContent = s === 'new' ? t('sendCode') : t('continueBtn');
      if (s === 'new') lead('');
      else lead(t(s === 'old' ? 'emailStepOld' : 'emailStepNew').replace('{e}', target));
      if (s !== 'new' && $('emailOtp')) {
        $('emailOtp').value = '';
        setTimeout(function () { $('emailOtp').focus(); }, 60);
      }
    }
    function reset() {
      busy = false;
      left = 0;
      if (timer) { clearInterval(timer); timer = null; }
      if ($('newEmail')) $('newEmail').value = '';
      err('err-newEmail', '');
      err('err-emailOtp', '');
      setStep('new');
    }
    function failText(res) {
      if (res && res.code === 'taken') return t('emailTaken');
      if (res && res.code === 'email') return t('emailInvalid');
      if (res && res.code === 'bad') return otpFailText();
      return (res && res.reason) || t('sessionInvalid');
    }
    async function start() {
      var mail = String(($('newEmail') && $('newEmail').value) || '').trim().toLowerCase();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(mail)) { err('err-newEmail', t('emailInvalid')); return; }
      err('err-newEmail', '');
      busy = true;
      var res;
      try { res = await D6.Api.post('emailChangeStart', { newEmail: mail }, 25000); } finally { busy = false; }
      if (!res || !res.ok) { err('err-newEmail', failText(res)); return; }
      target = res.sentTo || (user() && user().email) || '';
      sentAt = Date.now();
      setStep('old');
      countdown(res.resendIn || 60);
      toast(t('codeSent'), 'ok');
    }
    async function verify() {
      var code = String(($('emailOtp') && $('emailOtp').value) || '').replace(/\D/g, '').slice(0, 6);
      if (code.length !== 6) { err('err-emailOtp', otpFailText()); return; }
      err('err-emailOtp', '');
      busy = true;
      var res;
      try { res = await D6.Api.post('emailChangeVerify', { code: code }, 25000); } finally { busy = false; }
      if (!res || !res.ok) {
        err('err-emailOtp', failText(res));
        if (res && res.code === 'none') setStep('new');
        return;
      }
      if (res.step === 'new') {
        target = res.sentTo || target;
        sentAt = Date.now();
        setStep('newcode');
        countdown(res.resendIn || 60);
        toast(t('codeSent'), 'ok');
        return;
      }
      var u = user();
      if (u && res.email) {
        u.email = res.email;
        u.originalEmail = res.email;
        D6.Store.saveUser(u);
      }
      fillProfile();
      closeModal('emailModal');
      toast(t('emailChanged'), 'ok', 4200);
    }
    async function resend() {
      if (busy || left > 0 || step === 'new') return;
      busy = true;
      var res;
      try { res = await D6.Api.post('emailChangeResend', {}, 25000); } finally { busy = false; }
      if (res && res.ok) { countdown(res.resendIn || 60); toast(t('codeSent'), 'ok'); return; }
      if (res && res.retryIn) { countdown(res.retryIn); return; }
      err('err-emailOtp', failText(res));
    }
    $('btnOpenEmail').addEventListener('click', function () {
      if (isGuest()) { requireAccount(); return; }
      // Reprise à l'étape du code si la fenêtre a été fermée par erreur (moins de 9 min).
      if (!(step !== 'new' && Date.now() - sentAt < 9 * 60 * 1000)) reset();
      openFromProfile('emailModal');
    });
    bindAndroidTap($('closeEmail'), function () { closeModal('emailModal'); });
    bindAndroidTap($('btnEmailPrimary'), function () {
      if (busy) return;
      if (step === 'new') start(); else verify();
    });
    bindAndroidTap($('btnEmailResend'), resend);
    if ($('formEmail')) {
      $('formEmail').addEventListener('submit', function (e) {
        e.preventDefault();
        if (busy) return;
        if (step === 'new') start(); else verify();
      });
    }
    if ($('emailOtp')) {
      $('emailOtp').addEventListener('input', function () {
        var v = String($('emailOtp').value || '').replace(/\D/g, '').slice(0, 6);
        $('emailOtp').value = v;
        if (v.length === 6 && !busy) verify();
      });
    }

    // « Déconnecter mes autres appareils »
    if ($('btnLogoutOthers')) {
      $('btnLogoutOthers').addEventListener('click', function () {
        if (isGuest()) { requireAccount(); return; }
        openFromProfile('logoutOthersModal');
      });
    }
    bindAndroidTap($('btnLogoutOthersNo'), function () { closeModal('logoutOthersModal'); });
    bindAndroidTap($('btnLogoutOthersYes'), async function () {
      if (busy) return;
      busy = true;
      var res;
      try { res = await D6.Api.post('logoutOthers', {}, 20000); } finally { busy = false; }
      closeModal('logoutOthersModal');
      if (res && res.ok) toast(t('logoutOthersDone'), 'ok', 4200);
      else toast((res && res.reason) || t('sessionInvalid'), 'err');
    });
    if ($('logoutOthersModal')) {
      $('logoutOthersModal').addEventListener('click', function (e) {
        if (e.target === $('logoutOthersModal')) closeModal('logoutOthersModal');
      });
    }
  }

  // v2777 : identifiant R… du joueur (gardé en mémoire du téléphone, redemandé au serveur à chaque ouverture du profil)
  /* 2026-10-20 (propriétaire) : PHOTO DE PROFIL dans la boule du Profil. C'est la même photo que dans Social (amis, discussions,
     recherche) : elle est enregistrée sur le serveur (live.php setPhoto) et tous les amis la voient. Toucher la boule = choisir
     une photo ; un petit appareil photo doré montre qu'on peut la changer. Les visiteurs gardent les initiales. */
  var CAM_SVG = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8.5A1.5 1.5 0 0 1 5.5 7h2l1.4-2h6.2l1.4 2h2A1.5 1.5 0 0 1 20 8.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 17.5z"/><circle cx="12" cy="13" r="3.4"/></svg>';
  function myPhKey(u) { return 'oro_my_ph_' + ((u && u.id) || ''); }
  function myPhGet(u) { try { return localStorage.getItem(myPhKey(u)) || ''; } catch (e) { return ''; } }
  function myPhSet(u, ph) { try { if (ph) localStorage.setItem(myPhKey(u), ph); else localStorage.removeItem(myPhKey(u)); } catch (e) { /* ignore */ } }
  function myPhThumbGet(u, ph) { try { var o = JSON.parse(localStorage.getItem('oro_my_pht_' + ((u && u.id) || '')) || 'null'); return o && o.ph === ph && /^data:image\//.test(o.d || '') ? o.d : ''; } catch (e) { return ''; } }
  function myPhThumbSet(u, ph, d) { try { var k = 'oro_my_pht_' + ((u && u.id) || ''); if (d) localStorage.setItem(k, JSON.stringify({ ph: ph, d: d })); else localStorage.removeItem(k); } catch (e) { /* plein : on garde la photo en ligne */ } }
  function myPhThumbMake(u, ph, im) {
    try {
      var n = 240, w = im.naturalWidth, h = im.naturalHeight; if (!w || !h) return;
      var s0 = Math.min(w, h), cv = document.createElement('canvas'); cv.width = n; cv.height = n;
      cv.getContext('2d').drawImage(im, (w - s0) / 2, (h - s0) / 2, s0, s0, 0, 0, n, n);
      var d = cv.toDataURL('image/jpeg', 0.86); if (d.length < 150000) myPhThumbSet(u, ph, d);
    } catch (e) { /* image d'un autre site : on garde la photo en ligne */ }
  }
  function paintMyAvatar(u) {
    var av = $('profAvatar'); if (!av || !u) return;
    var guest = isGuest(u), ph = guest ? '' : myPhGet(u), ini = (u.displayName || 'OR').slice(0, 2).toUpperCase();
    var sig = (guest ? 'g' : 'm') + '|' + ph + '|' + ini + '|' + document.documentElement.lang + '|' + !!(D6.Social2 && D6.Social2.t);
    if (av._sig === sig) return;
    av._sig = sig;
    av.classList.toggle('has-ph', !!ph);
    av.classList.toggle('can-ph', !guest);
    // 2026-12-01 (propriétaire : « la photo du profil se charge devant le client, noire ou vide ») : la photo n'est refaite que si ELLE
    // change (avant : refaite aussi au changement de langue / chargement de Social → image vide le temps de la recharger), et une petite
    // copie gardée sur le téléphone s'affiche AUSSITÔT (sans attendre le réseau).
    var imgSig = (guest ? 'g' : 'm') + '|' + ph + '|' + ini;
    if (av._imgSig !== imgSig) {
      av._imgSig = imgSig;
      var thumb = ph ? myPhThumbGet(u, ph) : '';
      av.innerHTML = (ph ? '<img src="' + String(thumb || ph).replace(/"/g, '&quot;') + '" alt="">' : '<span class="pav-ini">' + ini.replace(/</g, '&lt;') + '</span>') +
        (guest ? '' : '<i class="pav-cam">' + CAM_SVG + '</i>');
      var im = av.querySelector('img');
      if (im) {
        im.addEventListener('error', function () { if (thumb) { myPhThumbSet(u, '', ''); av._imgSig = ''; av._sig = ''; paintMyAvatar(u); return; } myPhSet(u, ''); av._imgSig = ''; av._sig = ''; paintMyAvatar(u); });
        if (!thumb) im.addEventListener('load', function () { myPhThumbMake(u, ph, im); });
      }
    }
    if (!guest) { av.setAttribute('role', 'button'); av.setAttribute('tabindex', '0'); av.setAttribute('aria-label', D6.Social2 && D6.Social2.t ? D6.Social2.t('myPhoto') : 'Photo'); }
    else { av.removeAttribute('role'); av.removeAttribute('tabindex'); }
    // petit lien doré sous le nom : « Ajouter une photo » / « Changer la photo » (12 langues, textes de Social)
    var hint = $('profPhHint');
    if (hint) {
      var S2 = D6.Social2 && D6.Social2.t ? D6.Social2 : null;
      hint.hidden = guest || !S2;
      if (S2) hint.innerHTML = CAM_SVG + '<span>' + String(S2.t(ph ? 'photo2' : 'photoAdd')).replace(/</g, '&lt;') + '</span>';
      else if (!guest && !paintMyAvatar._later) { paintMyAvatar._later = 1; setTimeout(function () { av._sig = ''; paintMyAvatar(user()); }, 2500); }
    }
    bindMyAvatar();
  }
  function bindMyAvatar() {
    var av = $('profAvatar'); if (!av || av._oroPh) return;
    av._oroPh = true;
    var inp = document.createElement('input'); inp.type = 'file'; inp.accept = 'image/*'; inp.hidden = true; inp.id = 'profPhotoIn';
    av.parentNode.appendChild(inp);
    var pick = function () {
      var u = user(); if (!u || isGuest(u) || av.classList.contains('busy')) return;
      if (!(D6.Social2 && D6.Social2.photoPrep)) return;
      inp.click();
    };
    av.addEventListener('click', pick);
    if ($('profPhHint')) $('profPhHint').addEventListener('click', pick);
    av.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
    inp.addEventListener('change', async function () {
      var fl = inp.files && inp.files[0]; inp.value = ''; if (!fl) return;
      var u = user(); if (!u || isGuest(u)) return;
      var S = D6.Social2, d;
      try { d = await S.photoPrep(fl); } catch (e) { toast(S.t('badImg'), 'err'); return; }
      var old = av.innerHTML;
      av.classList.add('busy', 'has-ph');
      var im0 = av.querySelector('img, .pav-ini'); if (im0) im0.outerHTML = '<img src="' + d + '" alt="">';
      var j = null;
      try {
        var r = await fetch('live.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', cache: 'no-store',
          body: JSON.stringify({ action: 'setPhoto', img: d, token: (D6.Api && D6.Api.token) ? D6.Api.token() : '' }) });
        j = await r.json();
      } catch (e) { j = null; }
      av.classList.remove('busy');
      if (!j || !j.ok) { av.innerHTML = old; av.classList.toggle('has-ph', !!myPhGet(u)); toast(S.err ? S.err(j) : S.t('badImg'), 'err'); return; }
      myPhSet(u, j.ph || ''); av._sig = ''; paintMyAvatar(u);
      if (S.myPhoto) S.myPhoto(j.ph || '');
    });
  }
  // 2026-12-01 (propriétaire : « la photo ne doit jamais se charger devant le joueur ») : dès l'arrivée sur le site, la photo du
  // joueur est préparée en arrière-plan (profil encore fermé) ; quand il ouvre son profil, elle est déjà là.
  window.addEventListener('load', function () { setTimeout(function () { try { var u = user(); if (u && !isGuest(u)) paintMyAvatar(u); } catch (eP) { /* ignore */ } }, 1200); });
  document.addEventListener('oro:myphoto', function (e) { var u = user(); if (!u || isGuest(u)) return; myPhSet(u, (e.detail && e.detail.ph) || ''); var av = $('profAvatar'); if (av) av._sig = ''; paintMyAvatar(u); });

  function showMyRid(u) {
    var el = $('profPublicId'), key = 'oro_rid_' + (u.id || '');
    if (isGuest(u) || !u.id) { el.textContent = '—'; return; }
    var have = '';
    try { have = localStorage.getItem(key) || ''; } catch (e) { /* ignore */ }
    el.textContent = /^R[0-9A-Z]{6,9}$/.test(have) ? have : '…';
    fetch('live.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin', cache: 'no-store',
      body: JSON.stringify({ action: 'myid', token: (D6.Api && D6.Api.token) ? D6.Api.token() : '' }) })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok || !/^R[0-9A-Z]{6,9}$/.test(String(j.id || ''))) { if (el.textContent === '…') el.textContent = '—'; return; }
        el.textContent = j.id;
        try { localStorage.setItem(key, j.id); } catch (e) { /* ignore */ }
        if (typeof j.ph === 'string' && j.ph !== myPhGet(u)) { myPhSet(u, j.ph); var av = $('profAvatar'); if (av) av._sig = ''; paintMyAvatar(u); }
      })
      .catch(function () { if (el.textContent === '…') el.textContent = '—'; });
  }

  function bindCopyPublicId() {
    var btn = $('btnCopyPublicId');
    if (!btn || btn._oroBound) return;
    btn._oroBound = true;
    btn.addEventListener('click', function () {
      var id = ($('profPublicId') && $('profPublicId').textContent) || '';
      if (!id || id === '—') return;
      function ok() {
        var prev = btn.textContent;
        btn.textContent = t('copied') || 'Copied';
        setTimeout(function () { btn.textContent = t('copyId') || 'Copier'; }, 1200);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(id).then(ok).catch(function () {
          try {
            var ta = document.createElement('textarea');
            ta.value = id; document.body.appendChild(ta); ta.select();
            document.execCommand('copy'); document.body.removeChild(ta); ok();
          } catch (e) { /* ignore */ }
        });
      }
    });
  }

  function openDrawer() {
    closeLangMenus();
    fillProfile();
    var bd = $('drawerBackdrop');
    var dr = $('drawerProfile');
    if (bd) {
      bd.classList.add('on');
      bd.style.removeProperty('display');
      bd.style.removeProperty('pointer-events');
      bd.style.removeProperty('visibility');
    }
    if (dr) {
      dr.classList.add('on');
      dr.setAttribute('aria-hidden', 'false');
    }
    document.documentElement.classList.add('oro-profile-open');
    fitProfileDrawer();
    // 2026-11-15 : contenu qui arrive en retard (bouton admin, adresse, solde, police) → réajusté encore 3 fois
    [350, 1200, 3000].forEach(function (ms) { setTimeout(function () { var dd = $('drawerProfile'); if (dd && dd.classList.contains('on') && dd.scrollHeight > dd.clientHeight + 1) fitProfileDrawer(); }, ms); });
    closeModal('logoutModal');
  }
  function closeDrawer() {
    var bd = $('drawerBackdrop');
    var dr = $('drawerProfile');
    if (bd) bd.classList.remove('on');
    if (dr) {
      dr.classList.remove('on');
      dr.setAttribute('aria-hidden', 'true');
    }
    document.documentElement.classList.remove('oro-profile-open');
    if (D6.Chart) {
      try {
        if (D6.Chart.syncAccountMode) D6.Chart.syncAccountMode();
        else if (D6.Chart.resize) D6.Chart.resize();
      } catch (eDr) { /* ignore */ }
    }
  }

  function profileSubModalOpen() {
    return ['financeModal', 'withdrawModal', 'passModal', 'historySheet'].some(function (id) {
      var el = $(id);
      return el && el.classList.contains('active');
    });
  }

  var adminCache = {
    users: [],
    messages: [],
    withdrawals: [],
    deposits: [],
    depositsPaid: [],
    metrics: {},
    gameStats: null,
    traffic: {},
    onlineIds: {}
  };
  var adminView = 'inscrits';
  var adminSortDeposit = 'desc';
  var adminPresenceTimer = 0;
  var presenceVisBound = false;

  // 2026-11-13 (revue avant la publicité) : quand le site se rouvre dans Chrome depuis Facebook / Instagram / TikTok (Google,
  // installation), Chrome n'a pas la mémoire de l'appli : on lui passe dans le lien le code du parrain (tapé ou gardé), la
  // source de la pub et la langue (chemin /en/…). Avant, le compte était créé sans parrain et compté « direct ».
  function carryQs() {
    var q = '';
    try {
      var c = '';
      var el = document.getElementById('regCode');
      if (el && el.value) c = String(el.value).toUpperCase().replace(/[^A-Z0-9]/g, '');
      if (!c) { var o = JSON.parse(localStorage.getItem('oro_ami') || 'null'); if (o && o.c && Date.now() - (o.t || 0) < 30 * 86400000) c = String(o.c); }
      if (c.length >= 3 && c.length <= 16) q += '&ref=' + encodeURIComponent(c);
    } catch (eC) { /* ignore */ }
    try {
      var m = JSON.parse(localStorage.getItem('orolado_utm_meta') || 'null');
      if (m && m.source && m.source !== 'direct') {
        q += '&utm_source=' + encodeURIComponent(m.source);
        if (m.medium) q += '&utm_medium=' + encodeURIComponent(m.medium);
        if (m.campaign) q += '&utm_campaign=' + encodeURIComponent(m.campaign);
      }
    } catch (eU) { /* ignore */ }
    return q;
  }
  function classifyTrafficHost(host) {
    host = String(host || '').toLowerCase();
    if (!host) return '';
    if (/facebook|fb\.com|fbclid/.test(host)) return 'facebook';
    if (/instagram|ig\.me/.test(host)) return 'instagram';
    if (/tiktok|vm\.tiktok/.test(host)) return 'tiktok';
    if (/whatsapp|wa\.me/.test(host)) return 'whatsapp';
    if (/t\.me|telegram/.test(host)) return 'telegram';
    if (/youtube|youtu\.be/.test(host)) return 'youtube';
    if (/(^|\.)x\.com|twitter|t\.co/.test(host)) return 'twitter';
    if (/snapchat/.test(host)) return 'snapchat';
    if (/linkedin/.test(host)) return 'linkedin';
    if (/google|gclid/.test(host)) return 'google';
    if (/bing/.test(host)) return 'bing';
    return '';
  }
  function captureUtmSource() {
    try {
      var p = new URLSearchParams(window.location.search || '');
      var ref = '';
      try { ref = String(document.referrer || ''); } catch (eR) { ref = ''; }
      var host = '';
      try { host = ref ? new URL(ref).hostname : ''; } catch (eH) { host = ''; }
      var src = String(p.get('utm_source') || p.get('source') || '').toLowerCase().trim();
      var medium = String(p.get('utm_medium') || '').toLowerCase().trim();
      var campaign = String(p.get('utm_campaign') || '').toLowerCase().trim();
      if (p.get('fbclid')) { src = src || 'facebook'; medium = medium || 'social'; }
      if (p.get('gclid') || p.get('wbraid') || p.get('gbraid')) { src = src || 'google'; medium = medium || 'cpc'; }
      if (p.get('ttclid')) { src = src || 'tiktok'; medium = medium || 'social'; }
      // 2026-11-13 (revue avant la publicité) : seule une VRAIE trace de campagne (utm_…, fbclid, gclid, ttclid) remplace la
      // source déjà gardée. Avant, chaque nouvelle visite (appli de l'écran d'accueil, retour de Google ou d'un paiement)
      // l'écrasait en « direct » : un joueur venu d'une pub puis inscrit plus tard était compté « direct ».
      var strong = !!src;
      if (!src) src = classifyTrafficHost(host);
      var had = '';
      try { had = String(localStorage.getItem('orolado_utm_source') || ''); } catch (eS) { had = ''; }
      if (!strong && had && had !== 'direct') return;
      if (!src && had) return;
      if (!src) src = 'direct';
      src = src.replace(/[^a-z0-9_\-.]/g, '').slice(0, 40) || 'direct';
      localStorage.setItem('orolado_utm_source', src);
      localStorage.setItem('orolado_utm_meta', JSON.stringify({
        source: src,
        medium: (medium || (src === 'direct' ? 'none' : 'referral')).slice(0, 40),
        campaign: campaign.slice(0, 60),
        referrer: host.slice(0, 80)
      }));
    } catch (e) { /* ignore */ }
  }

  function pingAdminPresence() {
    if (!(D6.Api && D6.Api.token && D6.Api.token())) return;
    D6.Api.post('presence', {}).catch(function () { /* ignore */ });
    if (D6.Supabase && D6.Supabase.pingPresence) D6.Supabase.pingPresence();
  }

  function startAdminPresence() {
    pingAdminPresence();
    if (adminPresenceTimer) clearInterval(adminPresenceTimer);
    adminPresenceTimer = setInterval(pingAdminPresence, 20000);
    if (!presenceVisBound) {
      presenceVisBound = true;
      document.addEventListener('visibilitychange', function () {
        if (!document.hidden) pingAdminPresence();
      });
    }
  }

  function adminEsc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function adminEmailCell(email) {
    var e = adminEsc(email || '');
    return '<span class="admin-email" title="' + e + '">' + e + '</span>';
  }

  // v2773 (propriétaire) : l'identifiant s'affiche partout « ORO159978 » (sans tiret) ; la recherche marche avec ou sans tiret
  // v2777 : écrans admin de l'appli — le numéro interne ORO-… s'affiche sous l'identifiant unique R… (table donnée par admin.php)
  var ridMap = null, ridAsked = false;
  function oroIdShow(s) {
    s = String(s || '');
    if (!ridAsked && /^ORO-\d+$/.test(s)) {
      ridAsked = true;
      fetch('admin.php?rid_map=1', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) { if (j && typeof j === 'object') ridMap = j; }).catch(function () { /* ignore */ });
    }
    return (ridMap && ridMap[s]) || s;
  }
  D6.oroIdShow = oroIdShow;
  function adminMatchQ(blob, q) {
    if (!q) return true;
    return String(blob || '').toLowerCase().replace(/-/g, '').indexOf(String(q).replace(/-/g, '')) >= 0;
  }

  function adminUserBlob(u) {
    return [(u.publicId || ''), u.email || '', u.displayName || '', u.phone || '', (u.countryCode || '') + (u.phone || ''), u.id || ''].join(' ');
  }

  function adminIsOnlineUser(u) {
    if (adminCache.onlineIds && adminCache.onlineIds[u.id]) return true;
    var ls = u.lastSeen || '';
    if (!ls) return false;
    var t = Date.parse(ls);
    return isFinite(t) && (Date.now() - t) < 90000;
  }

  function adminActives(users) {
    return (users || []).filter(function (u) { return Number(u.totalDeposited || 0) > 0; });
  }

  function setAdminViewActive(view) {
    adminView = view || 'inscrits';
    document.querySelectorAll('.metric-btn[data-admin-view]').forEach(function (btn) {
      btn.classList.toggle('on', btn.getAttribute('data-admin-view') === adminView);
    });
  }

  function adminViewTitle(view) {
    var map = {
      online: 'En ligne',
      inscrits: 'Inscrits',
      actifs: 'Actifs (≥1 dépôt réel)',
      depositsTotal: 'Total dépôts (validés)',
      withdrawalsAll: 'Total retraits',
      net: 'NET / Soldes',
      depositsPending: 'Dépôts en attente',
      withdrawalsPending: 'Retraits en cours',
      top: 'TOP clients',
      games: 'Jeux',
      traffic: 'Trafic'
    };
    return map[view] || 'Admin';
  }

  async function refreshOnlineIds() {
    adminCache.onlineIds = {};
    var nPhp = 0;
    (adminCache.users || []).forEach(function (u) {
      if (adminIsOnlineUser(u)) {
        adminCache.onlineIds[u.id] = true;
        nPhp++;
      }
    });
    if (D6.Supabase && D6.Supabase.listOnline) {
      try {
        var rows = await D6.Supabase.listOnline();
        (rows || []).forEach(function (r) {
          if (r && r.id) adminCache.onlineIds[r.id] = true;
        });
      } catch (e) { /* ignore */ }
    }
    return Object.keys(adminCache.onlineIds).length || nPhp;
  }

  async function renderAdmin() {
    var remote = D6.Api ? await D6.Api.post('admin', {}) : null;
    if (!remote || !remote.ok) {
      adminCache.users = [];
      adminCache.messages = [];
      adminCache.withdrawals = [];
      adminCache.deposits = [];
      adminCache.depositsPaid = [];
      adminCache.metrics = {};
      adminCache.gameStats = null;
      adminCache.traffic = {};
      if ($('screenAdmin') && !$('screenAdmin').classList.contains('hidden')) {
        showScreen('screenTrade');
      }
      return false;
    }
    var m = remote.metrics || {};
    var users = remote.users || [];
    var wd = remote.withdrawals || [];
    var msgs = remote.messages || [];
    adminCache.users = users;
    adminCache.messages = msgs;
    adminCache.withdrawals = wd || [];
    adminCache.deposits = (remote && remote.ok && remote.deposits) ? remote.deposits : [];
    adminCache.depositsPaid = (remote && remote.ok && remote.depositsPaid) ? remote.depositsPaid : [];
    adminCache.metrics = m || {};
    adminCache.gameStats = (remote && remote.ok) ? (remote.gameStats || null) : null;
    adminCache.traffic = (remote && remote.ok && remote.traffic) ? remote.traffic : {};

    $('mDeposits').textContent = D6.fmtFCFA(m.deposits || 0);
    $('mPending').textContent = D6.fmtFCFA(m.withdrawals != null ? m.withdrawals : m.pending || 0);
    if ($('mExposure')) $('mExposure').textContent = D6.fmtFCFA(m.exposure || 0);
    $('mProfit').textContent = D6.fmtFCFA(m.profit != null ? m.profit : 0);
    $('mUsers').textContent = String(m.users || 0);
    // v2340 : personnes connectées en direct (VPS). Orange dès 1 500, rouge dès 2 000 → agrandir le VPS.
    if ($('mDirect')) {
      var nDir = m.direct;
      $('mDirect').textContent = nDir == null ? '—' : String(nDir);
      $('mDirect').style.color = nDir >= 2000 ? '#F43F5E' : (nDir >= 1500 ? '#F59E0B' : '');
    }
    if ($('mDepPending')) $('mDepPending').textContent = String(adminCache.deposits.length);
    if ($('mWdPending')) {
      var wp = adminCache.withdrawals.filter(function (w) { return !w.adminHidden && (w.status === 'pending' || w.status === 'review'); }).length;
      $('mWdPending').textContent = String(wp);
    }
    if ($('mOnline')) {
      $('mOnline').textContent = '…';
      var nOnline = await refreshOnlineIds();
      if (D6.Supabase && D6.Supabase.countOnline) {
        D6.Supabase.countOnline().then(function (n) {
          if ($('mOnline')) $('mOnline').textContent = String(Math.max(Number(n) || 0, nOnline));
        }).catch(function () {
          if ($('mOnline')) $('mOnline').textContent = String(nOnline);
        });
      } else {
        $('mOnline').textContent = String(nOnline);
      }
    }
    setAdminViewActive(adminView);
    renderAdminView();
    renderAdminMessagesList();
    return true;
  }

  function renderAdminMessagesList() {
    var box = $('adminMessages');
    if (!box) return;
    var msgs = adminCache.messages || [];
    if (!msgs.length) box.innerHTML = '<div class="empty-feed">Aucun message</div>';
    else {
      var mrows = msgs.map(function (msg) {
        var acts = msg.status === 'ouvert'
          ? '<button class="mini ok" data-msg="' + adminEsc(msg.id) + '">Résoudre</button>'
          : adminEsc(msg.status || 'resolu');
        return '<tr><td>' + adminEsc(oroIdShow(msg.publicId || '')) + '<div class="h-time">' + adminEmailCell(msg.email) + '</div></td><td>' + adminEsc(msg.subject || '') +
          '<div class="h-time">' + adminEsc(msg.message || '') + '</div></td><td>' + acts + '</td></tr>';
      }).join('');
      box.innerHTML = '<table class="admin-table"><thead><tr><th>User</th><th>Message</th><th></th></tr></thead><tbody>' + mrows + '</tbody></table>';
    }
  }

  function renderAdminView() {
    var panel = $('adminViewPanel');
    var title = $('adminViewTitle');
    if (!panel) return;
    if (title) title.textContent = adminViewTitle(adminView);
    var q = String(($('adminSearch') && $('adminSearch').value) || '').trim().toLowerCase();
    var html = '';
    if (adminView === 'net') {
      var m = adminCache.metrics || {};
      html = '<div class="admin-net-panel">' +
        '<div class="list-row"><span>Total dépôts</span><strong>' + D6.fmtFCFA(m.deposits || 0) + '</strong></div>' +
        '<div class="list-row"><span>Total retraits</span><strong>' + D6.fmtFCFA(m.withdrawals != null ? m.withdrawals : m.pending || 0) + '</strong></div>' +
        '<div class="list-row"><span>Soldes réels</span><strong>' + D6.fmtFCFA(m.exposure || 0) + '</strong></div>' +
        '<div class="list-row"><span>NET plateforme</span><strong>' + D6.fmtFCFA(m.profit != null ? m.profit : 0) + '</strong></div>' +
        '<p class="hint-min">Chiffres serveur inchangés (pas de recalcul).</p></div>';
      panel.innerHTML = html;
      return;
    }
    if (adminView === 'games') {
      var gs = adminCache.gameStats;
      if (!gs || !gs.total) {
        panel.innerHTML = '<div class="empty-feed">pas de data</div>';
        return;
      }
      function rowsFromMap(map) {
        return Object.keys(map || {}).sort().map(function (k) {
          return '<tr><td>' + adminEsc(k) + '</td><td>' + adminEsc(map[k]) + '</td></tr>';
        }).join('');
      }
      html = '<table class="admin-table"><thead><tr><th>Indice</th><th>Nb</th></tr></thead><tbody>' + rowsFromMap(gs.byAsset) + '</tbody></table>';
      html += '<table class="admin-table" style="margin-top:10px"><thead><tr><th>Durée (s)</th><th>Nb</th></tr></thead><tbody>' + rowsFromMap(gs.byDuration) + '</tbody></table>';
      if (gs.byAssetMode) {
        html += '<p class="hint-min" style="margin-top:10px">Réel / démo</p>';
        html += '<table class="admin-table"><thead><tr><th>Mode · Indice</th><th>Nb</th></tr></thead><tbody>';
        ['real', 'demo'].forEach(function (mode) {
          Object.keys(gs.byAssetMode[mode] || {}).forEach(function (aid) {
            html += '<tr><td>' + mode + ' · ' + adminEsc(aid) + '</td><td>' + gs.byAssetMode[mode][aid] + '</td></tr>';
          });
        });
        html += '</tbody></table>';
      }
      panel.innerHTML = html;
      return;
    }
    if (adminView === 'traffic') {
      var traf = adminCache.traffic || {};
      var keys = Object.keys(traf);
      if (!keys.length) {
        panel.innerHTML = '<div class="empty-feed">pas de data</div>';
        return;
      }
      html = '<table class="admin-table"><thead><tr><th>Source</th><th>Comptes</th></tr></thead><tbody>' +
        keys.sort().map(function (k) {
          return '<tr><td>' + adminEsc(k) + '</td><td>' + traf[k] + '</td></tr>';
        }).join('') + '</tbody></table>';
      panel.innerHTML = html;
      return;
    }
    if (adminView === 'depositsPending') {
      var deps = (adminCache.deposits || []).filter(function (d) {
        return adminMatchQ([d.publicId, d.name, d.email, d.ref, d.operator, d.txid, String(d.amount || '')].join(' '), q);
      });
      if (!deps.length) html = '<div class="empty-feed">' + t('noDeposit') + '</div>';
      else {
        var drows = deps.map(function (d) {
          var acts = '<button class="mini ok" data-dep="' + adminEsc(d.ref) + '" data-amt="' + Number(d.amount || 0) + '" data-ok="1">' + t('approve') + '</button>' +
            ' <button class="mini bad" data-dep="' + adminEsc(d.ref) + '" data-ok="0">' + t('reject') + '</button>';
          return '<tr><td>' + adminEsc(oroIdShow(d.publicId) || d.name || '') + '<div class="h-time">' + adminEmailCell(d.email) + '</div></td><td>' + D6.fmtFCFA(d.amount) +
            '</td><td>' + adminEsc(d.operator || '') + '<div class="h-time">' + adminEsc(d.txid || d.ref) + '</div></td><td>' + acts + '</td></tr>';
        }).join('');
        html = '<table class="admin-table"><thead><tr><th>Joueur</th><th>Montant</th><th>Référence</th><th></th></tr></thead><tbody>' + drows + '</tbody></table>';
      }
      panel.innerHTML = html;
      return;
    }
    if (adminView === 'withdrawalsPending' || adminView === 'withdrawalsAll') {
      var wdList = (adminCache.withdrawals || []).filter(function (w) {
        if (w.adminHidden) return false;
        if (adminView === 'withdrawalsPending' && w.status !== 'pending' && w.status !== 'review') return false;
        return adminMatchQ([w.name, w.email, w.phone, w.operator, w.id, w.userId, w.status, String(w.amount || '')].join(' '), q);
      });
      if (!wdList.length) html = '<div class="empty-feed">' + t('noWithdraw') + '</div>';
      else {
        var wrows = wdList.map(function (w) {
          var badge = w.suspect ? ' <span class="badge-suspect">' + t('suspect') + '</span>' : '';
          var dest = (w.countryCode ? w.countryCode + ' ' : '') + (w.destination || w.phone || '') + (w.beneficiary ? ' · ' + w.beneficiary : '');
          var acts = (w.status === 'pending' || w.status === 'review')
            ? ('<div class="admin-wd-acts">' +
              '<button class="mini wd-ok" data-wd="' + adminEsc(w.id) + '" data-wd-act="approve">VALIDER / PAYÉ</button>' +
              '<button class="mini wd-refund" data-wd="' + adminEsc(w.id) + '" data-wd-act="reject">REJETER</button>' +
              '<button class="mini wd-hold" data-wd="' + adminEsc(w.id) + '" data-wd-act="suspend">SUSPENDRE</button>' +
              '<button class="mini wd-silent" data-wd="' + adminEsc(w.id) + '" data-wd-act="silent">SUPPRESSION SILENCIEUSE</button>' +
              '</div>')
            : adminEsc(adminTxStatusLabel(w.status));
          return '<tr><td>' + adminEsc((w.at || w.clock || '').toString().replace('T', ' ').slice(0, 16)) +
            '</td><td>' + adminEsc(w.userId || '') + '</td><td>' + adminEmailCell(w.email) +
            '</td><td>' + adminEsc(gatewayLabel(w.operator)) + '</td><td>' + adminEsc(dest) + badge +
            '</td><td>' + D6.fmtFCFA(w.amount) + '</td><td>' + adminEsc(adminTxStatusLabel(w.status)) +
            '</td><td>' + acts + '</td></tr>';
        }).join('');
        html = '<div class="table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>ID Joueur</th><th>Email</th><th>Méthode</th><th>Coordonnées</th><th>Montant $</th><th>Statut</th><th></th></tr></thead><tbody>' + wrows + '</tbody></table></div>';
      }
      panel.innerHTML = html;
      return;
    }
    if (adminView === 'depositsTotal') {
      var paid = (adminCache.depositsPaid || []).filter(function (d) {
        return adminMatchQ([d.publicId, d.name, d.email, d.ref, d.operator, String(d.amount || ''), d.at].join(' '), q);
      });
      if (!paid.length) html = '<div class="empty-feed">Aucun dépôt validé</div>';
      else {
        html = '<table class="admin-table"><thead><tr><th>User</th><th>Montant</th><th>Opérateur</th><th>Date</th><th>Réf</th></tr></thead><tbody>' +
          paid.map(function (d) {
            return '<tr><td>' + adminEsc(oroIdShow(d.publicId) || d.name || '') + '<div class="h-time">' + adminEmailCell(d.email) + '</div></td><td>' + D6.fmtFCFA(d.amount) +
              '</td><td>' + adminEsc(d.operator || '') + '</td><td>' + adminEsc(String(d.at || '').slice(0, 19)) + '</td><td>' + adminEsc(d.ref) + '</td></tr>';
          }).join('') + '</tbody></table>';
      }
      panel.innerHTML = html;
      return;
    }

    // user-list views: online / inscrits / actifs / top
    var list = adminCache.users || [];
    if (adminView === 'online') list = list.filter(adminIsOnlineUser);
    if (adminView === 'actifs' || adminView === 'top') list = adminActives(list);
    if (adminView === 'top' || adminView === 'actifs') {
      var dir = adminSortDeposit === 'asc' ? 1 : -1;
      list = list.slice().sort(function (a, b) {
        return dir * (Number(a.totalDeposited || 0) - Number(b.totalDeposited || 0));
      });
    }
    list = list.filter(function (u) { return adminMatchQ(adminUserBlob(u), q); });
    if (!list.length) {
      panel.innerHTML = '<div class="empty-feed">' + t('noUsers') + '</div>';
      return;
    }
    if (adminView === 'online') {
      html = '<table class="admin-table"><thead><tr><th>ID</th><th>Pseudo</th><th>Tél</th><th>Solde réel</th><th>Dernière action</th></tr></thead><tbody>' +
        list.map(function (u) {
          return '<tr data-user="' + adminEsc(u.id) + '"><td>' + adminEsc(oroIdShow(u.publicId || '')) + '</td><td>' + adminEsc(u.displayName || '') +
            '</td><td>' + adminEsc((u.countryCode || '') + ' ' + (u.phone || '')) + '</td><td>' + D6.fmtFCFA(u.realBalance) +
            '</td><td>' + adminEsc(String(u.lastAction || u.lastSeen || '').slice(0, 19)) + '</td></tr>';
        }).join('') + '</tbody></table>';
    } else if (adminView === 'actifs' || adminView === 'top') {
      var sortMark = adminSortDeposit === 'asc' ? ' ↑' : ' ↓';
      html = '<table class="admin-table"><thead><tr>' +
        (adminView === 'top' ? '<th>Rang</th>' : '') +
        '<th>ID</th><th>Pseudo</th><th>Tél</th><th class="sortable" data-sort-dep="1">Total déposé' + sortMark + '</th><th>Total retiré</th><th>Solde réel</th>' +
        (adminView === 'actifs' ? '<th>Nb trades réel</th>' : '') +
        '</tr></thead><tbody>' +
        list.map(function (u, i) {
          return '<tr data-user="' + adminEsc(u.id) + '">' +
            (adminView === 'top' ? '<td>' + (i + 1) + '</td>' : '') +
            '<td>' + adminEsc(oroIdShow(u.publicId || '')) + '</td><td>' + adminEsc(u.displayName || '') +
            '</td><td>' + adminEsc((u.countryCode || '') + ' ' + (u.phone || '')) +
            '</td><td>' + D6.fmtFCFA(u.totalDeposited || 0) + '</td><td>' + D6.fmtFCFA(u.totalWithdrawn || 0) +
            '</td><td>' + D6.fmtFCFA(u.realBalance) + '</td>' +
            (adminView === 'actifs' ? '<td>' + Number(u.realTrades || 0) + '</td>' : '') +
            '</tr>';
        }).join('') + '</tbody></table>';
    } else {
      // inscrits
      html = '<table class="admin-table"><thead><tr><th>ID</th><th>Pseudo</th><th>E-mail</th><th>Tél</th><th>Date</th><th>Solde réel</th></tr></thead><tbody>' +
        list.map(function (u) {
          var d = (u.createdAt || '').slice(0, 10);
          return '<tr data-user="' + adminEsc(u.id) + '"><td>' + adminEsc(oroIdShow(u.publicId || '')) + '</td><td>' + adminEsc(u.displayName || '') +
            '</td><td>' + adminEmailCell(u.email) + '</td><td>' + adminEsc((u.countryCode || '') + ' ' + (u.phone || '')) +
            '</td><td>' + adminEsc(d) + '</td><td>' + D6.fmtFCFA(u.realBalance) + '</td></tr>';
        }).join('') + '</tbody></table>';
    }
    panel.innerHTML = html;
  }

  function renderAdminUsers(q) {
    if (arguments.length && $('adminSearch') && q != null) $('adminSearch').value = q;
    renderAdminView();
  }

  function adminTxStatusLabel(st) {
    var s = String(st || '').toUpperCase();
    if (s === 'COMPLETED' || s === 'PAID' || s === 'APPROVED' || s === 'OK' || s === 'SUCCESS') return 'Succès';
    if (s === 'PENDING' || s === 'WAITING') return 'En attente';
    if (s === 'REVIEW' || s === 'SUSPENDED') return 'Vérification de sécurité';
    if (s === 'REJECTED' || s === 'FAILED' || s === 'CANCELLED' || s === 'ERROR') return 'Échoué';
    return st ? String(st) : '—';
  }

  function adminTxTypeLabel(type) {
    var t0 = String(type || '').toLowerCase();
    if (t0 === 'deposit' || t0 === 'recharge') return 'Dépôt';
    if (t0 === 'withdraw' || t0 === 'withdrawal') return 'Retrait';
    if (t0 === 'adjust' || t0 === 'admin' || t0 === 'credit' || t0 === 'debit') return 'Ajustement Admin';
    if (t0 === 'win') return 'Gain trade';
    if (t0 === 'void') return 'Remboursement';
    return type ? String(type) : 'Transaction';
  }

  function collectPlayerFinanceRows(u) {
    var uid = String((u && u.id) || '');
    var rows = [];
    var seen = {};
    function pushRow(row) {
      if (!row) return;
      var ref = String(row.ref || '');
      var key = (ref && ref !== '—' && ref !== 'ledger')
        ? [row.type, ref, row.amount].join('|')
        : [row.at, row.type, row.amount, ref].join('|');
      if (seen[key]) return;
      seen[key] = 1;
      rows.push(row);
    }
    (adminCache.depositsPaid || []).forEach(function (d) {
      if (String(d.userId || '') !== uid) return;
      pushRow({
        at: d.at || d.paidAt || d.createdAt || '',
        type: 'deposit',
        amount: Number(d.amount) || 0,
        status: d.status || 'COMPLETED',
        ref: d.ref || d.id || (d.operator ? ('Maketou/' + d.operator) : 'Maketou')
      });
    });
    (adminCache.deposits || []).forEach(function (d) {
      if (String(d.userId || '') !== uid) return;
      pushRow({
        at: d.at || d.createdAt || '',
        type: 'deposit',
        amount: Number(d.amount) || 0,
        status: d.status || 'PENDING',
        ref: d.ref || d.id || 'Maketou'
      });
    });
    (adminCache.withdrawals || []).forEach(function (w) {
      if (String(w.userId || '') !== uid) return;
      pushRow({
        at: w.at || w.createdAt || w.clock || '',
        type: 'withdraw',
        amount: Number(w.amount) || 0,
        status: w.status || 'pending',
        ref: w.id || w.ref || (w.method || 'retrait')
      });
    });
    ((u && u.transactions) || []).forEach(function (tx) {
      var typ = String(tx.type || '').toLowerCase();
      if (typ !== 'deposit' && typ !== 'withdraw' && typ !== 'withdrawal' && typ !== 'adjust' && typ !== 'admin' && typ !== 'credit' && typ !== 'debit') {
        if (tx.mode === 'real' && (typ === 'win' || typ === 'void')) {
          /* garder gains/void réel pour audit */
        } else if (!(tx.note && /admin|bonus|correction|ajust/i.test(String(tx.note)))) {
          return;
        }
      }
      pushRow({
        at: tx.at || tx.createdAt || '',
        type: typ === 'withdrawal' ? 'withdraw' : (typ || 'adjust'),
        amount: Number(tx.amount) || 0,
        status: tx.status || 'OK',
        ref: tx.ref || tx.id || (tx.note || 'ledger')
      });
    });
    rows.sort(function (a, b) {
      return String(b.at || '').localeCompare(String(a.at || ''));
    });
    return rows.slice(0, 10);
  }

  function renderPlayerFinanceBlock(u) {
    var totalDep = Number(u.totalDeposited || 0);
    var totalWd = Number(u.totalWithdrawn || 0);
    if (!totalDep) {
      (adminCache.depositsPaid || []).forEach(function (d) {
        if (String(d.userId || '') === String(u.id || '')) totalDep += Number(d.amount) || 0;
      });
    }
    if (!totalWd) {
      (adminCache.withdrawals || []).forEach(function (w) {
        if (String(w.userId || '') === String(u.id || '') && String(w.status || '').toLowerCase() === 'approved') {
          totalWd += Number(w.amount) || 0;
        }
      });
    }
    var net = totalDep - totalWd;
    var rows = collectPlayerFinanceRows(u);
    var table = rows.length
      ? ('<div class="table-wrap admin-finance-table"><table class="hist-table"><thead><tr>' +
        '<th>Date</th><th>Type</th><th>Montant</th><th>Statut</th><th>Réf.</th></tr></thead><tbody>' +
        rows.map(function (r) {
          var dt = String(r.at || '').replace('T', ' ').slice(0, 16);
          return '<tr><td>' + adminEsc(dt || '—') + '</td><td>' + adminEsc(adminTxTypeLabel(r.type)) +
            '</td><td>' + D6.fmtFCFA(r.amount) + '</td><td>' + adminEsc(adminTxStatusLabel(r.status)) +
            '</td><td class="admin-finance-ref">' + adminEsc(String(r.ref || '—').slice(0, 28)) + '</td></tr>';
        }).join('') +
        '</tbody></table></div>')
      : '<p class="hint-min">Aucune transaction financière enregistrée pour ce joueur.</p>';
    return '<div class="admin-finance-block">' +
      '<div class="convert-title" style="font-size:.92rem;margin-top:14px">Historique Financier du Joueur</div>' +
      '<div class="list-row"><span>Total Déposé</span><strong>' + D6.fmtFCFA(totalDep) + '</strong></div>' +
      '<div class="list-row"><span>Total Retiré</span><strong>' + D6.fmtFCFA(totalWd) + '</strong></div>' +
      '<div class="list-row"><span>Bilan net</span><strong>' + D6.fmtFCFA(net) + '</strong></div>' +
      table +
      '</div>';
  }

  function closeAdminUser() {
    closeModal('adminUserModal');
    var box = $('adminUserDetail');
    if (box) box.innerHTML = '';
  }

  function openAdminUser(uid) {
    var u = (adminCache.users || []).find(function (x) { return x.id === uid; });
    var box = $('adminUserDetail');
    if (!u || !box) return;
    box.innerHTML = '<div class="convert-title">' + adminEsc(oroIdShow(u.publicId || '')) + ' · ' + adminEsc(u.displayName || '') + '</div>' +
      '<div class="h-time">' + adminEsc(u.email) + ' · ' + adminEsc((u.countryCode || '') + ' ' + (u.phone || '')) + ' · inscrit ' + adminEsc((u.createdAt || '').slice(0, 10)) + '</div>' +
      '<div class="list-row"><span>Réel</span><strong>' + D6.fmtFCFA(u.realBalance) + '</strong></div>' +
      '<div class="list-row"><span>Démo</span><strong>' + D6.fmtFCFA(u.demoBalance) + '</strong></div>' +
      '<div class="field"><label>' + t('adjustReason') + '</label><input id="adjMotif" maxlength="120" placeholder="bonus, correction…"></div>' +
      '<div class="field"><label>Montant libre ($)</label><input id="adjAmount" type="number" inputmode="decimal" min="0.01" step="0.01" value="100" placeholder="ex. 5, 50, 1000…"></div>' +
      '<div class="admin-adj-row">' +
      '<button class="mini ok" type="button" data-adj-act="credit" data-adj="' + u.id + '" data-mode="real">+ Créditer Réel</button>' +
      '<button class="mini bad" type="button" data-adj-act="debit" data-adj="' + u.id + '" data-mode="real">− Débiter Réel</button>' +
      '<button class="mini bad" type="button" data-suspend="' + u.id + '">Suspendre</button>' +
      '<button class="mini" type="button" data-adj="' + u.id + '" data-mode="demo" data-reset="1">Reset démo 1M</button>' +
      '</div>' +
      '<p class="hint-min">Le montant saisi crédite ou débite instantanément le solde RÉEL en base.</p>' +
      renderPlayerFinanceBlock(u);
    openModal('adminUserModal');
  }

  function setTradingLocked() {
    syncTradeButtons();
  }

  function applyOutcome(res) {
    if (!res) return;
    var id = res.trade && res.trade.id;
    if (id) {
      if (hudSeen[id]) return;
      hudSeen[id] = true;
    }
    var outcomeMode = (res.trade && res.trade.mode) === 'real' ? 'real' : 'demo';
    // Réel : le solde bouge seulement après settleOrder (vault). Pas de paint intermédiaire.
    if (outcomeMode !== 'real') updateBalance(true);
    if (res.voided) {
      // v2476 — égalité : pastille sur la courbe, même style que gagné / perdu (argent, rond « = »), au lieu du bandeau.
      showOutcomeTie(res.trade && res.trade.stake, id);
      playNeutralTick();
    } else {
      showOutcomeToast(resultKind(res) === 'win', profitFromResult(res), id);
      if (res.won) {
        playWinChime();
        burstSparkle();
      } else {
        playLossThud();
      }
    }
    var uSettled = user();
    if (uSettled) {
      lastSettleAt = Date.now();
      lastSettleMode = (res.trade && res.trade.mode) || (uSettled.mode === 'real' ? 'real' : 'demo');
      try {
        sessionStorage.setItem('oro_ledger', JSON.stringify({
          uid: uSettled.id,
          email: uSettled.email || '',
          real: D6.Store.realBalance ? D6.Store.realBalance(uSettled) : 0,
          demo: D6.Store.demoBalance(uSettled),
          mode: lastSettleMode,
          at: lastSettleAt
        }));
      } catch (eLed) { /* ignore */ }
      // Fix solde réel : ne PAS verrouiller le réel ici — le serveur (settleOrder) décide.
      lockBalanceOptimistic(
        D6.Store.demoBalance(uSettled),
        null,
        12000
      );
    }
    maybeConvertPrompt(res);
    noteSettledForTip(lastSettleMode);
    // v2662 : remplacé par le message « Garde ton calme » (3 pertes d'affilée, règles anti-agacement).
    patchHistorySoon();
    syncTradeButtons();
    // Le résultat vient déjà du serveur (engine.js → settleOrder). Ici on applique
    // seulement le solde officiel qu'il a renvoyé : plus aucun « j'ai gagné » envoyé.
    if (D6.Api && D6.Api.token() && id) {
      var trade = res.trade || {};
      var settleMode = trade.mode || lastSettleMode;
      function applySettledVault(remote) {
        if (watchBan(remote)) {
          D6.holdRemote = false;
          return true;
        }
        if (remote && remote.ok && remote.vault && settleMode === 'real') {
          clearStakeReserve();
          var srvReal = Number(remote.vault.real);
          if (isFinite(srvReal) && srvReal >= 0) {
            applyOfficialReal(srvReal, {
              fromMe: true,
              force: true,
              fromTrade: true,
              allowRaise: true,
              allowZero: srvReal <= 0.009
            });
            updateBalance(true);
          }
          D6.holdRemote = false;
          return true;
        }
        return false;
      }
      function forceMeReal() {
        return D6.Api.post('me', {}, 20000).then(function (meRemote) {
          if (meRemote && meRemote.ok && meRemote.vault && meRemote.vault.real != null) {
            var meReal = Number(meRemote.vault.real);
            applyOfficialReal(meReal, {
              fromMe: true,
              force: true,
              fromTrade: true,
              allowRaise: true,
              allowZero: isFinite(meReal) && meReal <= 0.009
            });
            updateBalance(true);
          }
          D6.holdRemote = false;
        }, function () { D6.holdRemote = false; });
      }
      if (settleMode === 'real' && !applySettledVault(res.remote)) forceMeReal();
      else if (settleMode !== 'real') D6.holdRemote = false;
    }
  }

  function execute(side) {
    var now = Date.now();
    var next = side === 'put' || side === 'sell' ? 'put' : 'call';
    lastExecGuard = now;
    lastExecSide = next;
    if (tradeQ.length >= (TRADE_Q_MAX || 9999)) return;
    // Chaque clic garde SA simulation, sa durée, son payout et son mode (démo / réel) au moment du
    // tap : des clics rapides encore en file ne partent plus sur une autre simulation choisie entre-temps.
    var uq = user();
    tradeQ.push({
      side: next,
      asset: uq ? assetId(uq) : '',
      dur: uq ? Number(uq.duration) : 0,
      pay: uq ? currentOdds(uq) : 0,
      mode: uq && uq.mode === 'real' ? 'real' : 'demo'
    });
    if (!IS_ANDROID || tradeQ.length === 1) playTradeOpen();
    pumpTradeQ();
  }

  function pumpTradeQ() {
    if (tradeQBusy) return;
    tradeQBusy = true;
    function tick() {
      if (!tradeQ.length) {
        tradeQBusy = false;
        return;
      }
      var u = user();
      if (!u) {
        tradeQ.length = 0;
        tradeQBusy = false;
        return;
      }
      var mode = u.mode === 'real' ? 'real' : 'demo';
      var open = D6.Engine.liveCount ? D6.Engine.liveCount(mode) : 0;
      var maxOpen = (D6.CONFIG && D6.CONFIG.MAX_OPEN) || 9999;
      if (maxOpen < 9000 && open >= maxOpen) {
        tradeQ.length = 0;
        tradeQBusy = false;
        syncTradeButtons();
        return;
      }
      var gap = Number((D6.CONFIG && D6.CONFIG.MIN_ORDER_MS) || 350);
      var wait = lastPlaceOkAt ? (gap - (Date.now() - lastPlaceOkAt)) : 0;
      if (wait > 16) {
        setTimeout(tick, Math.min(wait, 40));
        return;
      }
      var item = tradeQ.shift();
      // Mode changé (démo ↔ réel) depuis le clic : ce clic est annulé, jamais débité sur l'autre compte.
      if (item && typeof item === 'object' && item.mode !== mode) { setTimeout(tick, 0); return; }
      if (placeTradeNow(item)) lastPlaceOkAt = Date.now();
      setTimeout(tick, 0);
    }
    tick();
  }

  function placeTradeNow(item) {
    var side = item && typeof item === 'object' ? item.side : item;
    var sealed = item && typeof item === 'object' ? item : null;
    var u = user();
    if (!u) return false;
    var mode = u.mode === 'real' ? 'real' : 'demo';
    var open = D6.Engine.liveCount ? D6.Engine.liveCount(mode) : 0;
    var maxOpen = (D6.CONFIG && D6.CONFIG.MAX_OPEN) || 9999;
    if (maxOpen < 9000 && open >= maxOpen) {
      syncTradeButtons();
      return false;
    }
    var typed = D6.roundMoney(Number($('inputStake') && $('inputStake').value));
    if (!(typed >= (D6.CONFIG.MIN_STAKE || 1))) typed = D6.CONFIG.MIN_STAKE || 1;
    stake = typed;
    if ($('inputStake')) $('inputStake').value = String(stake);
    var have = availableStakeBalance(u, mode);
    if (have < stake) {
      toast(t('insufficient'), 'err', 2000);
      tradeQ.length = 0;
      return false;
    }
    var sealedDur = sealed && sealed.dur ? sealed.dur : Number(u.duration);
    var sealedPay = sealed && sealed.pay ? sealed.pay : currentOdds(u);
    var sealedAsset = sealed && sealed.asset ? sealed.asset : assetId(u);
    var realBefore = (mode === 'real' && D6.Store.realBalance) ? Number(D6.Store.realBalance(u)) : null;
    var demoBefore = (mode === 'demo' && D6.Store.demoBalance) ? Number(D6.Store.demoBalance(u)) : null;
    var res = D6.Engine.placeOrder(u, {
      side: side,
      stake: stake,
      duration: sealedDur,
      assetId: sealedAsset,
      payout: sealedPay
    });
    if (!res.ok) {
      if (isSilentTradeMsg(res.reason)) return false;
      if (/insuffisant|insufficient/i.test(String(res.reason || ''))) {
        toast(t('insufficient'), 'err', 2000);
        tradeQ.length = 0;
      } else if (res.reason) {
        // 2026-11-21 (propriétaire : « je mise et rien ne part ») : la raison est toujours montrée (avant : rien du tout).
        toast(String(res.reason), 'err', 2500);
        tradeQ.length = 0;
      }
      syncTradeButtons();
      return false;
    }
    // v2555 — applyOpenTradeVisual dessine déjà le rond tout de suite : le 2ᵉ dessin complet qui suivait (iPhone / PC)
    // doublait le travail à chaque clic (mesuré sur iPhone : 25 % d'images lentes en lançant des trades).
    var visDone = false;
    if (D6.Chart && D6.Chart.applyOpenTradeVisual && res.trade) {
      visDone = D6.Chart.applyOpenTradeVisual(res.trade) !== false;
    }
    if (!visDone && !IS_ANDROID && D6.Chart && D6.Chart.drawNow) D6.Chart.drawNow();
    updateBalance(true);
    updatePriceHud();
    patchHistorySoon();
    syncTradeButtons();
    if (mode === 'real' && realBefore != null && isFinite(realBefore) && D6.Api && D6.Api.token && D6.Api.token()) {
      // Affichage attendu après UNE mise (pas openSum ambigu) — évite le yo-yo 10→9→10.
      var reservedShow = D6.roundMoney(Math.max(0, realBefore - stake));
      armStakeReserve(reservedShow, stake, Math.max(20000, (Number(sealedDur) || 10) * 1000 + 12000));
      lockBalanceOptimistic(null, reservedShow, Math.max(15000, (Number(sealedDur) || 10) * 1000 + 8000));
    } else {
      lockBalanceOptimistic(
        mode === 'demo' ? D6.Store.demoBalance(u) : null,
        mode === 'real' ? (D6.Store.realBalance ? D6.Store.realBalance(u) : null) : null,
        Math.max(12000, (Number(sealedDur) || 10) * 1000 + 4000)
      );
    }
    if (D6.Api && D6.Api.token()) {
      // Le serveur fixe lui-même le prix d'entrée et la ligne objectif.
      var placeBody = {
        id: res.trade.id,
        stake: stake,
        side: side,
        duration: sealedDur,
        mode: mode,
        assetId: res.trade.assetId,
        payout: res.trade.payout || currentOdds(u),
        // v2359 : prix vu au clic (le serveur le prend s'il date de moins de 1,5 s) → ligne = rond, comme en démo.
        // v2831 : prix du clic demandé seulement si le téléphone sait que le serveur l'acceptera (trade.clickOk) ; sinon le
        // trade part au prix d'arrivée et s'affiche une seule fois à sa vraie place (jamais posé au clic puis déplacé).
        seenTick: (res.trade && res.trade.clickOk === false) ? 0 : res.seenTick,
        easy: (mode === 'demo' && D6.demoEasyOn && D6.demoEasyOn()) ? 1 : 0 // 2026-11-28 : démo facile en test (téléphones du propriétaire)
      };
      var placedTradeId = res.trade.id;
      function killUnfundedTrade(reason) {
        tradeQ.length = 0;
        if (D6.Engine && D6.Engine.abortOpenTrade) {
          D6.Engine.abortOpenTrade(user(), placedTradeId);
        }
        clearStakeReserve();
        if (mode === 'real' && realBefore != null && isFinite(realBefore)) {
          applyOfficialReal(realBefore, { fromTrade: true, force: true, allowZero: true });
        } else if (mode === 'demo' && demoBefore != null && isFinite(demoBefore) && D6.Store.setBalanceMode) {
          D6.holdPull = true;
          D6.Store.setBalanceMode(user(), 'demo', demoBefore);
          D6.holdPull = false;
        }
        updateBalance(true);
        syncTradeButtons();
        patchHistorySoon();
        var msg = String(reason || '');
        if (/insuffisant|insufficient/i.test(msg)) {
          toast(t('insufficient'), 'err', 2500);
        } else if (msg) {
          toast(msg, 'err', 2500);
        } else {
          toast(t('tradeFailed') || 'Mise non enregistrée', 'err', 2500);
        }
      }
      function applyPlacedVault(remote) {
        if (watchBan(remote)) return true;
        if (remote && remote.ok === false) {
          killUnfundedTrade(remote.reason || remote.error || '');
          return true;
        }
        if (!(remote && remote.ok && remote.order)) return false;
        // Ordre accepté : on s'aligne sur le vrai prix d'entrée / la ligne / l'expiration serveur.
        if (D6.Engine && D6.Engine.confirmTrade) D6.Engine.confirmTrade(placedTradeId, remote.order);
        if (mode === 'real') {
          clearStakeReserve();
          if (remote.vault && remote.vault.real != null && isFinite(Number(remote.vault.real))) {
            var srvReal = Number(remote.vault.real);
            applyOfficialReal(srvReal, { fromMe: true, force: true, allowZero: srvReal <= 0.009, fromTrade: true });
            updateBalance(true);
          } else {
            // Réponse « déjà enregistré » (retry) : relire le solde officiel.
            restoreRealFromServer();
          }
        }
        return true;
      }
      function restoreRealFromServer() {
        clearStakeReserve();
        return D6.Api.post('me', {}, 20000).then(function (meRemote) {
          if (meRemote && meRemote.ok && meRemote.vault && meRemote.vault.real != null) {
            var meReal = Number(meRemote.vault.real);
            applyOfficialReal(meReal, {
              fromMe: true,
              force: true,
              allowZero: isFinite(meReal) && meReal <= 0.009
            });
            updateBalance(true);
          } else if (realBefore != null && isFinite(realBefore)) {
            applyOfficialReal(realBefore, { fromTrade: true, force: true });
            updateBalance(true);
          }
        }, function () {
          if (realBefore != null && isFinite(realBefore)) {
            applyOfficialReal(realBefore, { fromTrade: true, force: true });
            updateBalance(true);
          }
        });
      }
      function postPlace(triesLeft) {
        var tPost = Date.now();
        return D6.Api.post('placeOrder', placeBody, 25000).then(function (remote) {
          if (remote && remote.ok === false) {
            killUnfundedTrade(remote.reason || 'Mise non enregistrée');
            return;
          }
          if (applyPlacedVault(remote)) return;
          if (triesLeft > 1) return postPlace(triesLeft - 1);
          // Succès ambigu (pas de vault) : ne pas crier « insuffisant » ni laisser un fantôme.
          killUnfundedTrade(remote && remote.reason ? remote.reason : 'Mise non enregistrée');
          if (mode === 'real') return restoreRealFromServer();
        }, function () {
          if (triesLeft > 1) return postPlace(triesLeft - 1);
          killUnfundedTrade('Mise non enregistrée');
          if (mode === 'real') return restoreRealFromServer();
        });
      }
      postPlace(3);
    }
    return true;
  }

  function checkoutUrlSafe(url, u) {
    if (!url || !/^https?:\/\//i.test(url)) return '';
    if (u && u.email) {
      var em = String(u.email).toLowerCase();
      if (url.toLowerCase().indexOf(em) >= 0) return '';
      if (url.toLowerCase().indexOf(encodeURIComponent(u.email).toLowerCase()) >= 0) return '';
    }
    return url;
  }

  // Minimum dépôt joueur = $5.00 (crypto). Carte & paiement instantané = $3.
  function minDeposit() {
    return D6.CONFIG.MIN_DEPOSIT || 5;
  }
  // 2026-11-19 (propriétaire) : GeniusPay branché → 1 $ minimum comme avant. Sans GeniusPay (Maketou) : 3 $ (Maketou
  // refuse tout paiement sous 1 600 F, vérifié sur l'API).
  var gpOn = false, gpAsked = 0;
  function minCardDeposit() {
    return 3; // 2026-12-26 (propriétaire) : retour à 3 $ ; 2026-12-16 : 2 $ ; 2026-11-28 : GeniusPay 3 $ (serveur OROLADO_DEP_MIN) ; sans GeniusPay (Maketou) : 3 $ comme avant
  }
  // Case Wave + ligne « carte bancaire » (ancien menu de dépôt direct) : montrées seulement quand GeniusPay est actif.
  function applyGpUi() {
    var m = $('depositModal');
    if (m) m.classList.toggle('gp-on', gpOn);
    ['payMomoBox', 'btnMomoDeposit', 'btnCardOnly'].forEach(function (id) {
      var el = $(id);
      if (!el) return;
      if (gpOn) { el.removeAttribute('hidden'); el.style.display = ''; } else { el.setAttribute('hidden', ''); el.style.display = 'none'; }
    });
    var min = minCardDeposit(), inp = $('depositAmt');
    if (inp) {
      var v = Number(inp.value) || 0;
      inp.min = String(min);
      inp.placeholder = String(min);
      if (v < min || v === 3) inp.value = String(min);
      var vv = Number(inp.value) || 0;
      document.querySelectorAll('.dep-amt-chip').forEach(function (chip) { var a = Number(chip.getAttribute('data-amt')); chip.hidden = a < min; chip.classList.toggle('on', a === vv); });
    }
    var hint = m ? m.querySelector('.hint-min') : null;
    if (hint) { var dmS = String(t('depositMin') || ''); hint.textContent = (dmS && dmS !== 'depositMin' && /5/.test(dmS)) ? dmS.replace('5', String(min)) : 'Minimum $\u00a0\u00a0' + min; }
    // 2026-11-23 (propriétaire : « Recharger défile, la crypto est cachée ») : les cases GeniusPay (carte + Wave) arrivent
    // APRÈS l'ouverture → on réajuste la taille à ce moment-là aussi (avant : seulement à l'ouverture → ça défilait).
    try { if (m && m.classList.contains('active')) fitSheet('depositModal'); } catch (eF) { /* ignore */ }
  }
  async function refreshGpOn() {
    if (isGuest() || !user()) return;
    if (Date.now() - gpAsked < 60000) { applyGpUi(); return; }
    gpAsked = Date.now();
    try {
      var tok = await ensureApiToken();
      if (!tok) return;
      var r = await D6.Api.post('geniuspayOn', { token: tok }, 12000);
      gpOn = !!(r && r.ok && r.on);
    } catch (eG) { /* garde l'état connu */ }
    applyGpUi();
  }

  function withdrawMinFor(method) {
    var map = (D6.CONFIG && D6.CONFIG.WITHDRAW_MINS) || {};
    var n = Number(map[method]);
    if (isFinite(n) && n > 0) return n;
    return 5;
  }

  function minWithdraw() {
    var method = ($('wdMethod') && $('wdMethod').value) || selectedOp || '';
    return withdrawMinFor(method);
  }

  function formatWdMin(min) {
    var s = t('withdrawMinDyn');
    if (!s || s === 'withdrawMinDyn') s = 'Minimum withdrawal: ${min}';
    return s.replace('${min}', D6.fmtMoney(min));
  }

  function formatWdMinErr(min) {
    var s = t('withdrawMinErrDyn');
    if (!s || s === 'withdrawMinErrDyn') s = t('withdrawMinErr') || 'The minimum withdrawal is ${min}.';
    return s.replace('${min}', D6.fmtMoney(min)).replace('$\u00a0\u00a03', D6.fmtMoney(min)).replace('$3', D6.fmtMoney(min));
  }

  function setDepositAmt(n) {
    var min = minCardDeposit(); // 2026-11-28 : vrai minimum du moment (1 $ GeniusPay / 3 $) — avant minDeposit() = 5 → le bouton $2 mettait 5
    var amt = Math.max(min, D6.roundMoney(Number(n) || min));
    if ($('depositAmt')) $('depositAmt').value = String(amt);
    return amt;
  }

  // v2757 (propriétaire) : le VISITEUR peut voir les moyens de recharge (Wave, crypto…) ;
  // dès qu'il touche quelque chose dans la page, il part vers l'inscription (rien n'est envoyé, aucun paiement possible).
  var depositPeekBound = false;
  function bindDepositPeek() {
    if (depositPeekBound || !$('depositModal')) return;
    depositPeekBound = true;
    // v2808 (propriétaire) : le visiteur peut aussi taper un montant / choisir un montant rapide (rien n'est envoyé) ;
    // toute vraie action (choisir un moyen, payer, ouvrir la crypto, valider…) ouvre l'inscription, et « Retour »
    // sur l'inscription rouvre cette page de recharge.
    var FREE = '#closeDeposit, .dep-amt-chip, input[type="number"], input[type="text"], input[type="tel"], input:not([type]), textarea';
    var signup = function () {
      closeModal('depositModal');
      authReturnFn = function () { openDeposit(); }; authReturnAt = Date.now();
      showAuthScreen('register', { fromReal: true });
    };
    var stop = function (e) {
      var m = $('depositModal');
      if (!m || !m.classList.contains('dep-peek') || !isGuest()) return;
      var t = e.target;
      if (!t || !t.closest || t === m) return;
      if (e.type === 'submit') { e.preventDefault(); e.stopPropagation(); signup(); return; }
      if (e.type === 'keydown') { if (e.key === 'Enter' && t.closest('input, textarea')) { e.preventDefault(); e.stopPropagation(); if (t.blur) t.blur(); signup(); } return; }
      if (t.closest(FREE)) return;
      if (!t.closest('button, input, select, label, a, [role="radio"], [role="button"], .pay-method-card, .pl-logo, .crypto-tile, [data-coin], [data-op]')) return;
      e.preventDefault(); e.stopPropagation();
      if (t.blur) t.blur();
      if (e.type === 'focusin') return; // le clic qui suit ouvre l'inscription (pas deux fois)
      signup();
    };
    $('depositModal').addEventListener('click', stop, true);
    $('depositModal').addEventListener('focusin', stop, true);
    $('depositModal').addEventListener('submit', stop, true);
    $('depositModal').addEventListener('keydown', stop, true);
  }
  function openDeposit(preMsg, method) {
    try { var eA0 = $('err-depositAmt'); if (eA0) { eA0.textContent = ''; eA0.classList.remove('on'); } } catch (eE) { /* ignore */ }
    var peek = isGuest();
    if (peek) { bindDepositPeek(); preMsg = ''; }
    if ($('depositModal')) $('depositModal').classList.toggle('dep-peek', peek);
    depositSendConfirmed = false;
    closeLangMenus();
    depositOp = 'wave';
    var min = minCardDeposit();
    // 2026-11-28 (propriétaire) : montant déjà rempli = le MINIMUM pour un nouveau joueur (il paie tout de suite, sans rien changer) ;
    // 5 $ pour un joueur qui a DÉJÀ déposé (il connaît le site). Tous les montants restent à un toucher.
    var pre = min; // 2026-11-28 (propriétaire) : toujours le minimum, pour tout le monde (le 5 $ proposé est retiré)
    if ($('depositAmt')) {
      $('depositAmt').value = String(pre);
      $('depositAmt').min = String(min);
      $('depositAmt').placeholder = String(min);
    }
    document.querySelectorAll('.dep-amt-chip').forEach(function (chip) {
      chip.classList.toggle('on', Number(chip.getAttribute('data-amt')) === Number(pre));
      chip.hidden = Number(chip.getAttribute('data-amt')) < min;
    });
    if (preMsg) toast(preMsg, 'err');
    var hint = $('depositModal') ? $('depositModal').querySelector('.hint-min') : null;
    if (hint) { var dmS = String(t('depositMin') || ''); hint.textContent = (dmS && dmS !== 'depositMin' && /5/.test(dmS)) ? dmS.replace('5', String(min)) : 'Minimum $\u00a0\u00a0' + min; } // 2026-11-12 (revue) : traduit
    setDepositPayMethod('card');
    paintPayLocal();
    paintLatamLogos();
    try { paintMomoMode(); } catch (eMm) { /* ignore */ }
    try { momoPrefill(); } catch (eMf) { /* ignore */ } // 2026-12-12 : numéro Mobile Money du dernier dépôt déjà rempli
    try { if (momoLink && momoLink.key !== momoKeyNow()) clearMomoLink(); scheduleMomoPrep(); } catch (eMp) { /* ignore */ } // v3021 : numéro déjà rempli
  // v2543 — mot « Banque » dans la langue du joueur (et à chaque changement de langue).
  var BANK_WORD = { fr: 'Banque', en: 'Bank', es: 'Banco', pt: 'Banco', ar: 'بنك', tr: 'Banka', vi: 'Ngân hàng', id: 'Bank', ru: 'Банк', de: 'Bank', hi: 'बैंक', zh: '银行' };
  function paintBankWord() {
    var lg = String(document.documentElement.getAttribute('data-lang') || 'fr').slice(0, 2);
    document.querySelectorAll('.pl-bank-t').forEach(function (el) { el.textContent = BANK_WORD[lg] || BANK_WORD.en; });
  }
  paintBankWord();
  document.addEventListener('oro:lang', function () { setTimeout(paintBankWord, 0); });
    resetOxaWallet();
    showDepositStep('select');
    paintDepositWagerNotes();
    closeDrawer();
    openModal('depositModal');
    try { applyGpUi(); refreshGpOn(); } catch (eGp) { /* ignore */ }
    // « Dépôt Express Crypto » : on arrive directement sur le choix de la crypto et le QR code.
    if (method === 'crypto') setDepositPayMethod('usdt');
  }

  var depositing = false;
  var depositWatch = 0;
  var payWindow = null;
  var depositApplied = false;
  var depositChecking = false;
  var depositRef = '';
  var depositReturn = null;
  var depositSendConfirmed = false;

  async function ensureApiToken() {
    if (D6.Api && D6.Api.token && D6.Api.token()) return D6.Api.token();
    try {
      if (D6.Supabase && D6.Supabase.client) {
        var sb = D6.Supabase.client();
        if (sb && sb.auth && sb.auth.getSession) {
          var sess = await sb.auth.getSession();
          var tok = sess && sess.data && sess.data.session && sess.data.session.access_token;
          if (tok && D6.Api && D6.Api.setToken) {
            D6.Api.setToken(tok);
            return tok;
          }
        }
      }
    } catch (e) {
      console.warn('OROLADO session', e);
    }
    return '';
  }

  function payLangCountry() {
    var raw = String(navigator.language || navigator.userLanguage || '').toLowerCase().replace('_', '-');
    var map = {
      'pt-br': 'BR', 'en-ng': 'NG', 'en-gh': 'GH', 'en-ke': 'KE', 'en-za': 'ZA',
      'fr-ci': 'CI', 'fr-sn': 'SN', 'fr-bf': 'BF', 'fr-ml': 'ML', 'fr-tg': 'TG', 'fr-bj': 'BJ',
      'fr-cm': 'CM', 'fr-ga': 'GA', 'fr-cg': 'CG'
    };
    if (map[raw]) return map[raw];
    var m = raw.match(/^[a-z]{2}-([a-z]{2})$/);
    if (!m) return '';
    var cc = m[1].toUpperCase();
    if (cc === 'FR' || cc === 'US' || cc === 'GB') return '';
    return cc;
  }

  function cachePayCountry(cc) {
    cc = String(cc || '').toUpperCase().replace(/[^A-Z]/g, '');
    if (cc.length !== 2 || cc === 'XX' || cc === 'T1') return '';
    try { sessionStorage.setItem('oro_pay_cc', cc); } catch (e) { /* ignore */ }
    return cc;
  }

  async function fetchPayCountryIp() {
    try {
      var hit = cachePayCountry(sessionStorage.getItem('oro_pay_cc') || '');
      if (hit) return hit;
    } catch (e0) { /* ignore */ }
    var sources = ['https://api.country.is/', 'https://ipapi.co/json/'];
    var i;
    for (i = 0; i < sources.length; i++) {
      try {
        var r = await fetch(sources[i], { cache: 'no-store', credentials: 'omit' });
        if (!r.ok) continue;
        var j = await r.json();
        var cc = String((j && (j.country_code || j.country)) || '');
        if (cc && String(cc).length <= 3) {
          var ok = cachePayCountry(cc);
          if (ok) return ok;
        }
      } catch (e1) { /* next */ }
    }
    return '';
  }

  async function detectPayCountry() {
    var ip = await fetchPayCountryIp();
    if (ip) return ip;
    var u = user() || {};
    var prof = String(u.country || u.countryIso || '').toUpperCase().replace(/[^A-Z]/g, '');
    if (prof.length === 2) return prof;
    return payLangCountry();
  }

  fetchPayCountryIp();
  // v2767 (propriétaire) : la ligne du haut s'ADAPTE dans toutes les langues — chaque mot rétrécit juste assez pour tenir
  // dans sa case, puis Connexion / Inscription rétrécissent si la ligne est trop pleine (jamais de débordement).
  (function () {
    var busy = false, t = 0;
    function fit() {
      if (busy) return; busy = true;
      try {
        var row = document.querySelector('#screenTrade .topbar-row');
        if (!row || !row.offsetWidth) return;
        ['btnPortal', 'btnCasino', 'btnHelp', 'btnProfile', 'btnGames'].forEach(function (id) {
          var b = $(id); if (!b || !b.offsetWidth) return;
          var lb = b.querySelector('.pw-lbl, .cb-lbl, .hb-txt, .pf-txt') || (id === 'btnGames' ? b.querySelector('b') : null);
          if (!lb) return;
          lb.style.removeProperty('font-size');
          var w = b.clientWidth - 2, sw = lb.scrollWidth;
          if (sw > w && w > 10) {
            var fs = parseFloat(getComputedStyle(lb).fontSize) || 10.5;
            lb.style.setProperty('font-size', Math.max(7, Math.floor(fs * w / sw * 10) / 10) + 'px', 'important');
          }
        });
        var auth = ['btnGoLogin', 'btnGoRegister'].map($).filter(function (e) { return e && e.offsetWidth; });
        auth.forEach(function (e) { e.style.removeProperty('font-size'); e.style.removeProperty('padding-left'); e.style.removeProperty('padding-right'); });
        var n = 0;
        while (auth.length && row.scrollWidth > row.clientWidth + 1 && n < 14) {
          n++;
          auth.forEach(function (e) {
            var fs = parseFloat(getComputedStyle(e).fontSize) || 12;
            var pd = parseFloat(getComputedStyle(e).paddingLeft) || 8;
            e.style.setProperty('font-size', Math.max(8.5, fs - 0.5) + 'px', 'important');
            if (pd > 4) { e.style.setProperty('padding-left', (pd - 1) + 'px', 'important'); e.style.setProperty('padding-right', (pd - 1) + 'px', 'important'); }
          });
        }
        equal(row);
      } catch (e) { /* jamais bloquant */ } finally { busy = false; }
    }
    // v2786 (propriétaire) : joueur connecté — le MÊME écart entre Cadeaux · Paris · Jeux · Social · Profil, sur tous les
    // téléphones et dans toutes les langues (on décale seulement Paris, Jeux et Social, sans toucher à la mise en page)
    function equal(row) {
      var ids = ['btnPortal', 'btnCasino', 'btnGames', 'btnHelp', 'btnProfile'];
      var els = ids.map($);
      // 2026-10-21 : pendant le plein écran la barre est cachée → on garde les écarts tels quels (sinon ils seraient faux au retour)
      if (document.documentElement.classList.contains('fs-trade')) return;
      els.forEach(function (e) { if (e) e.style.removeProperty('translate'); });
      var guest = document.documentElement.classList.contains('oro-guest') || document.body.classList.contains('oro-guest');
      if (guest || window.innerWidth > window.innerHeight || els.some(function (e) { return !e || !e.offsetWidth; })) return;
      var pairs = els.map(function (e) { return [e, e.getBoundingClientRect()]; }).sort(function (a, b) { return a[1].left - b[1].left; }); // marche aussi en arabe (de droite à gauche)
      els = pairs.map(function (p) { return p[0]; });
      var r = pairs.map(function (p) { return p[1]; });
      var sum = r.reduce(function (s, b) { return s + b.width; }, 0);
      var gap = (r[4].right - r[0].left - sum) / 4;
      if (!(gap > 0)) return;
      var x = r[0].right;
      for (var i = 1; i < 4; i++) {
        var want = x + gap, dx = Math.round((want - r[i].left) * 10) / 10;
        if (Math.abs(dx) > .5) els[i].style.setProperty('translate', dx + 'px 0');
        x = want + r[i].width;
      }
    }
    function later(ms) { clearTimeout(t); t = setTimeout(fit, ms || 120); }
    window.addEventListener('resize', function () { requestAnimationFrame(fit); later(200); }); // 2026-10-21 : recalcul dès l'image suivante (plus de saut de 200 ms)
    document.addEventListener('oro:lang', function () { later(250); setTimeout(fit, 900); });
    // 2026-10-21 (propriétaire : « en quittant le PLEIN ÉCRAN, Paris et Social sautent ») : les décalages calculés pour la
    // barre du plein écran restaient ~150 ms sur la barre normale. Quand une classe qui change la barre bascule
    // (plein écran, visiteur, Cadeaux), on recalcule TOUT DE SUITE : l'observateur passe avant le dessin de l'image
    // suivante → la barre réapparaît directement à sa place finale.
    var NOW_CLS = /(^|\s)(fs-trade|is-fullscreen|oro-guest|portal-on|gift-guest-on)(?=\s|$)/g;
    function clsKey(v) { return (String(v || '').match(NOW_CLS) || []).map(function (s) { return s.trim(); }).sort().join(' '); }
    try {
      new MutationObserver(function (list) {
        var now = false;
        for (var i = 0; i < list.length && !now; i++) {
          var m = list[i];
          if (m.attributeName === 'class' && clsKey(m.oldValue) !== clsKey(document.documentElement.className)) now = true;
        }
        if (now) fit();
        later(150);
      }).observe(document.documentElement, { attributes: true, attributeOldValue: true, attributeFilter: ['class', 'lang'] });
    } catch (eMo) { /* ignore */ }
    setTimeout(fit, 800); setTimeout(fit, 2500);
    D6.fitTopBar = fit;
  })();
  // v2762 (propriétaire) : un double-clic (ou un clic répété) sur « Retour » / « Fermer » ne fait sortir qu'UNE fois
  // (avant : deux fenêtres se fermaient d'un coup et le joueur se retrouvait tout dehors). Seulement les vrais clics.
  (function () {
    var BACK = '.btn-close,.aff-back,.auth-back,.crypto-back,.lf-back,.live-back,.cs-back,.gh-back,.rc-back,.t-back,.fs-trade-close,#btnAuthBack,.lgu-back';
    var last = 0;
    document.addEventListener('click', function (e) {
      if (!e.isTrusted || !e.target || !e.target.closest) return;
      if (!e.target.closest(BACK)) return;
      var now = Date.now();
      if (now - last < 550) { e.preventDefault(); e.stopImmediatePropagation(); return; }
      last = now;
    }, true);
  })();
  // v2509 — case « Carte & paiement instantané » : un téléphone simple et les logos des moyens de paiement
  // (les mêmes pour tout le monde). Affichage seulement.
  // v2509 → v2544 : ordre = cartes, banque / USSD / OPay, puis mobile money (Orange, MTN, M-Pesa, Airtel, Telecel, Tigo Pesa, Zamtel).
  var PAY_LOGOS =
    // 2026-11-12 (propriétaire) : Visa / Mastercard déplacés sur la ligne « PAYER PAR CARTE BANCAIRE ».
    // 2026-11-12 (propriétaire) : bloc « Mobile Money » seul (cartes, Apple Pay, Google Pay → ligne « carte bancaire »).
    // 12 moyens, tous pareils (petit logo + nom, fond blanc), 3 rangées de 4 bien remplies.
    '<i class="pl-logo pl-op2"><img src="icons/pay/orange.svg?v=2628" alt="">Orange</i>' +
    '<i class="pl-logo pl-op2"><img src="icons/pay/mtn.svg?v=2628" alt="">MTN</i>' +
    '<i class="pl-logo pl-op2"><img src="icons/pay/wave.svg?v=2790" alt="">Wave</i>' +
    '<i class="pl-logo pl-op2"><img src="icons/pay/moov.svg?v=3664" alt="">Moov</i>' +
    '<i class="pl-logo pl-op2"><img src="icons/pay/airtel.svg?v=2628" alt="">Airtel</i>' +
    '<i class="pl-logo pl-op2 pl-mpesa2"><img src="icons/pay/mpesa.svg?v=2632" alt="">M-PESA</i>' +
    '<i class="pl-logo pl-op2"><img src="icons/pay/telecel.svg?v=3664" alt="">Telecel</i>' +
    '<i class="pl-logo pl-op2"><img src="icons/pay/mobicash.svg?v=3664" alt="">Mobicash</i>' +
    '<i class="pl-logo pl-op2 pl-opay2"><img src="icons/pay/opay.svg?v=2632" alt="">OPay</i>' +
    '<i class="pl-logo pl-op2 pl-bank2"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.2 2.5 7v2.2h19V7z"/><path d="M4.5 10.4h2.4v7.4H4.5zm4.4 0h2.4v7.4H8.9zm3.8 0h2.4v7.4h-2.4zm4.4 0h2.4v7.4h-2.4z"/><path d="M2.5 19h19v2.6h-19z"/></svg><span class="pl-bank-t">Bank</span></i>' +
    '<i class="pl-logo pl-op2 pl-ussd2"><b>*#</b>USSD</i>' +
    '<i class="pl-logo pl-op2 pl-1voucher2"><b>1</b>Voucher</i>' +
    // 2026-10-25 (propriétaire) : une rangée Amérique latine (Pago Móvil, Nequi, SPEI, Mercado Pago, PIX, Yape, Bancolombia, Daviplata, Plin, Zinli). Visible seulement
    // quand le dépôt Amérique latine est ouvert (html.oro-latam ; pour l'instant le compte admin).
    // Ordre : Venezuela (Pago Móvil), Colombie (Nequi), Mexique (SPEI) d'abord, puis les plus grands de chaque pays
    // que Guardarian / El Dorado prennent (Mercado Pago, PIX, Yape, Bancolombia, Daviplata, Plin, Zinli). 2 rangées de 5.
    // 2026-11-03 (propriétaire) : comme les rangées du haut — petit logo + NOM écrit (plus de logo seul dans la case)
    '<i class="pl-logo pl-la pl-la2 pl-pmovil"><img src="icons/pay/pmovil.svg?v=3577" alt=""><span class="pl-n">Pago Móvil</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-nequi"><img src="icons/pay/nequi.svg?v=3577" alt=""><span class="pl-n">Nequi</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-spei"><img src="icons/pay/spei.svg?v=3577" alt=""><span class="pl-n">SPEI</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-mpago"><img src="icons/pay/mpago.svg?v=3577" alt=""><span class="pl-n">Mercado Pago</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-pix"><img src="icons/pay/pix.svg?v=3577" alt=""><span class="pl-n">PIX</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-yape"><img src="icons/pay/yape.svg?v=3577" alt=""><span class="pl-n">Yape</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-bancol"><img src="icons/pay/bancol.svg?v=3577" alt=""><span class="pl-n">Bancolombia</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-davi"><img src="icons/pay/davi.svg?v=3577" alt=""><span class="pl-n">Daviplata</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-plin"><img src="icons/pay/plin.svg?v=3577" alt=""><span class="pl-n">Plin</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-zinli"><img src="icons/pay/zinli.svg?v=3577" alt=""><span class="pl-n">Zinli</span></i>' +
    // 2026-11-12 : + PicPay (Brésil, paie par PIX) et PSE (Colombie, paiement bancaire en ligne) → 3 rangées de 4 bien remplies.
    '<i class="pl-logo pl-la pl-la2 pl-picpay"><img src="icons/pay/picpay.svg?v=3664" alt=""><span class="pl-n">PicPay</span></i>' +
    '<i class="pl-logo pl-la pl-la2 pl-pse"><img src="icons/pay/pse.svg?v=3664" alt=""><span class="pl-n">PSE</span></i>';
  function paintPayLocal() {
    var card = $('payMethodCard');
    if (!card || card.querySelector('.pay-local')) return;
    var box = document.createElement('span');
    box.className = 'pay-local';
    box.setAttribute('aria-hidden', 'true');
    box.innerHTML =
      '<span class="pl-phone"><svg viewBox="0 0 40 64"><rect x="2" y="2" width="36" height="60" rx="8"/><rect x="6" y="9" width="28" height="44" rx="3" class="scr"/><path d="M15 5.5h10" class="sp"/><circle cx="20" cy="31" r="8" class="ok"/><path d="m16.4 31 2.6 2.6 4.8-5" class="tick"/></svg></span>' +
      '<span class="pl-logos">' + PAY_LOGOS + '</span>';
    card.appendChild(box);
  }
  paintPayLocal();
  // 2026-11-03 : les noms longs (Bancolombia, Mercado Pago…) rapetissent juste assez pour tenir dans leur case
  (function fitPayNames() {
    var card = $('payMethodCard'); if (!card) return;
    var fit = function () {
      Array.prototype.forEach.call(card.querySelectorAll('.pl-la2'), function (c) {
        var n = c.querySelector('.pl-n'); if (!n || !c.clientWidth) return;
        n.style.fontSize = ''; var fs = parseFloat(getComputedStyle(n).fontSize) || 10, k = 0;
        while (c.scrollWidth > c.clientWidth + 0.5 && fs > 6.5 && k++ < 12) { fs -= 0.5; n.style.fontSize = fs + 'px'; }
      });
    };
    if (typeof ResizeObserver === 'function') new ResizeObserver(function () { requestAnimationFrame(fit); }).observe(card);
    try { if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit); } catch (eF) { /* ignore */ }
  })();
  // v2594 (propriétaire) — les logos de la fenêtre Retrait (Wave, Orange, MTN…) n'étaient téléchargés qu'à son
  // ouverture → ils apparaissaient l'un après l'autre devant le joueur. Ils sont maintenant préparés en avance,
  // discrètement, 2 s après la fin du chargement de la page (rien de plus pendant le chargement).
  (function preloadWdLogos() {
    function go() {
      // Copie invisible des grilles de logos, hors de l'écran, quelques secondes : le téléphone télécharge ET
      // prépare les images exactement comme à l'ouverture de Retrait, puis les garde en mémoire.
      try {
        var box = document.createElement('div');
        box.setAttribute('aria-hidden', 'true');
        box.style.cssText = 'position:fixed;left:-10000px;top:0;width:360px;visibility:hidden;pointer-events:none;contain:strict;height:600px;overflow:hidden';
        ['wdLocalGrid', 'wdBankGrid'].forEach(function (id) {
          var g = document.getElementById(id);
          if (!g) return;
          var c = g.cloneNode(true);
          c.removeAttribute('id');
          box.appendChild(c);
        });
        document.body.appendChild(box);
        setTimeout(function () { if (box.parentNode) box.parentNode.removeChild(box); }, 8000);
      } catch (ePre) { /* ignore */ }
    }
    function later() { setTimeout(go, 2000); }
    if (document.readyState === 'complete') later(); else window.addEventListener('load', later);
  })();

  function usdToCfaInt(usd) {
    var rate = Number((D6.CONFIG && D6.CONFIG.USD_FCFA_RATE) || 600) || 600;
    return Math.max(100, Math.round(Number(usd || 0) * rate));
  }




  async function postDepositInitiate(payload) {
    var ctrl = new AbortController();
    var timer = setTimeout(function () { ctrl.abort(); }, 28000);
    try {
      var r = await fetch('api/deposit/initiate', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        cache: 'no-store',
        signal: ctrl.signal
      });
      clearTimeout(timer);
      if (r.ok) {
        var json = await r.json();
        if (json) return json;
      } else {
        console.error('OROLADO deposit initiate HTTP', r.status);
      }
    } catch (e) {
      console.error('OROLADO deposit initiate', e);
    }
    clearTimeout(timer);
    return D6.Api.post('initiateDeposit', payload, 28000);
  }

  async function postVerifyCrypto(payload) {
    var ctrl = window.AbortController ? new AbortController() : null;
    var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, 20000);
    try {
      var r = await fetch('api/deposit/verify-crypto', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        cache: 'no-store',
        signal: ctrl ? ctrl.signal : undefined
      });
      if (r.ok) return await r.json();
    } catch (e) {
      console.error('OROLADO crypto verify', e);
    } finally {
      clearTimeout(timer);
    }
    return D6.Api.post('verifyCryptoDeposit', payload, 20000);
  }

  function applyUsdtCredit(remote) {
    if (!remote || !remote.ok) return false;
    if (!(remote.paid || remote.success) || !(remote.amount > 0)) return false;
    recvFresh = {};
    var u = user();
    var vault = remote.vault;
    if (!vault && remote.new_balance > 0) vault = { real: remote.new_balance };
    D6.holdDepositReal = true;
    if (vault && u) D6.Store.importRemote(u, vault);
    if (vault && vault.real != null) applyOfficialReal(vault.real, { allowRaise: true, force: true });
    u = user();
    if (u && vault) {
      var addAmt = Number(remote.amount || 0);
      u.realDepositTotal = (Number(u.realDepositTotal) || 0) + addAmt;
      var mult = (D6.CONFIG && D6.CONFIG.WAGER_MULTIPLIER) || 2;
      u.requiredWagering = Math.floor((Number(u.realDepositTotal) || 0) * mult);
      u.lastDepositAmount = addAmt;
      u.wagerLock = D6.roundMoney((Number(u.wagerLock) || 0) + addAmt);
      u.wagerNeed = D6.roundMoney((Number(u.wagerNeed) || 0) + addAmt * mult);
      if (u.totalWageredSinceDeposit == null) u.totalWageredSinceDeposit = Number(u.realStakeVolume) || 0;
      D6.Store.saveUser(u);
    }
    D6.holdDepositReal = true;
    setTimeout(function () { D6.holdDepositReal = false; }, 25000);
    if (u) {
      lockBalanceOptimistic(
        D6.Store.demoBalance(u),
        D6.Store.realBalance ? D6.Store.realBalance(u) : 0,
        20000
      );
    }
    if (D6.Supabase && D6.Supabase.queueSync) D6.Supabase.queueSync();
    if (D6.Supabase && D6.Supabase.pullVault) {
      setTimeout(function () { D6.Supabase.pullVault(); }, 1800);
    }
    updateBalance(true);
    metaTrack('Purchase', { value: Number(remote.amount) || 0, currency: 'USD' }, { eventID: String(remote.ref || remote.orderId || remote.trackId || '') });
    try { if (remote.ref && typeof window.fbq === 'function' && D6.Api && D6.Api.post) D6.Api.post('fbAck', { refs: [String(remote.ref)] }, 15000).catch(function () { /* ignore */ }); } catch (eFbA) { /* ignore */ } // déjà envoyé : pas une 2e fois (metaSendPend)
    if (typeof playWinChime === 'function') playWinChime();
    announceDepositWager(false);
    return true;
  }

  function cryptoVerifyMsg(remote) {
    var code = remote && remote.code;
    if (code === 'invalid') return t('cryptoErrInvalid');
    if (code === 'reused') return t('cryptoErrReused');
    if (code === 'min') return t('depositMinErr');
    if (code === 'txid') return t('cryptoErrTx');
    if (code === 'session') return t('sessionExpiredMsg');
    return t('cryptoErrPending');
  }

  function fmtCryptoAmt(n) {
    return D6.fmtMoney(n);
  }

  function setCryptoOkCopy(amount) {
    lastUsdtCredit = Number(amount) || 0;
    if ($('cryptoOkTitle')) $('cryptoOkTitle').textContent = t('cryptoOkTitle');
    if ($('cryptoOkCopy')) {
      $('cryptoOkCopy').textContent = lastUsdtCredit > 0
        ? t('cryptoOkCopy').replace('{amt}', fmtCryptoAmt(lastUsdtCredit))
        : t('cryptoOkCopy').replace('{amt}', '');
    }
  }

  function refreshCryptoI18n() {
    var main = $('btnConfirmDeposit');
    if (main) {
      main.textContent = depositPayMethod === 'usdt' ? t('depositProceed') : t('payCardBtn');
    }
    syncOxaLabels();
    var note = $('usdtPendingNote');
    if (note && !note.classList.contains('is-err') && !note.hidden) {
      note.textContent = t('cryptoWait');
    }
    var copyOxa = $('btnUsdtCopy');
    if (copyOxa && !copyOxa.classList.contains('is-copied') && !copyOxa.querySelector('.copy-state')) {
      copyOxa.textContent = t('cryptoCopy');
    }
    if (lastUsdtCredit > 0) setCryptoOkCopy(lastUsdtCredit);
    paintDepositWagerNotes();
  }

  async function postDepositConfirm(payload) {
    // Délai borné : la vérification rend toujours la main à l'interface.
    var ctrl = window.AbortController ? new AbortController() : null;
    var timer = setTimeout(function () { if (ctrl) ctrl.abort(); }, 20000);
    try {
      var r = await fetch('api/deposit/confirm', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        cache: 'no-store',
        signal: ctrl ? ctrl.signal : undefined
      });
      if (r.ok) return await r.json();
    } catch (e) {
      console.error('OROLADO deposit confirm', e);
    } finally {
      clearTimeout(timer);
    }
    return D6.Api.post('confirmDeposit', payload, 20000);
  }

  function stopDepositWatch() {
    if (depositWatch) {
      clearInterval(depositWatch);
      depositWatch = 0;
    }
  }

  var OP_LABELS = { wave: 'Wave', orange: 'Orange Money', mtn: 'MTN MoMo', moov: 'Moov Money' };

  function opLabel() {
    return OP_LABELS[depositOp] || 'Mobile Money';
  }

  function setWaitNote(msg, kind) {
    var el = $('depositWaitNote');
    if (!el) return;
    el.textContent = L(msg) || '';
    el.className = 'wait-note' + (kind ? ' ' + kind : '');
  }

  function setWaitBusy(on) {
    var sp = $('depositWaitSpin');
    if (sp) sp.hidden = !on;
  }

  function openDepositWait(ref) {
    depositRef = ref || '';
    if ($('depositWaitTitle')) $('depositWaitTitle').textContent = t('depositWaitTitle').replace('{op}', opLabel());
    if ($('depositWaitRef')) $('depositWaitRef').textContent = ref ? (t('m_ref') + ' ' + ref) : '';
    var btn = $('btnDepositCheck');
    if (btn) {
      btn.disabled = false;
      btn.textContent = t('depositCheckBtn').replace('{op}', opLabel());
    }
    setWaitNote('', '');
    setWaitBusy(false);
    openModal('depositWaitModal');
  }

  // Retour de paiement détecté dans l'URL : on ouvre tout de suite la modale
  // « Validation de votre dépôt en cours… » avant d'interroger le serveur.
  function openDepositVerify(ref) {
    depositRef = ref || depositRef;
    if ($('depositWaitTitle')) $('depositWaitTitle').textContent = t('depositVerifyTitle');
    if ($('depositWaitRef')) $('depositWaitRef').textContent = depositRef ? (t('m_ref') + ' ' + depositRef) : '';
    var btn = $('btnDepositCheck');
    if (btn) {
      btn.disabled = true;
      btn.textContent = t('depositChecking').replace('{op}', opLabel());
    }
    setWaitNote('', '');
    setWaitBusy(true);
    openModal('depositWaitModal');
  }

  // Clic sur « J'ai validé mon paiement » : une seule interrogation du serveur,
  // qui vérifie auprès de Maketou. Jamais de chargement infini.
  async function checkDepositNow(manual) {
    if (depositChecking) return;
    var btn = $('btnDepositCheck');
    depositChecking = true;
    if (btn) {
      btn.disabled = true;
      btn.textContent = t('depositChecking').replace('{op}', opLabel());
    }
    setWaitNote('', '');
    setWaitBusy(true);
    try {
      var ref = depositRef;
      try { if (!ref) ref = sessionStorage.getItem('oro_dep_ref') || localStorage.getItem('oro_dep_ref') || ''; } catch (e0) { ref = ''; }
      var tok = await ensureApiToken();
      var remote = await postDepositConfirm({
        token: tok || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
        ref: ref,
        manual: !!manual,
        returnStatus: (depositReturn && depositReturn.state) || '',
        returnParams: (depositReturn && depositReturn.params) || null
      });
      applyDepositPaid(remote);
      if (!depositApplied) setWaitNote(t('momoAuto'), 'warn');
    } catch (e) {
      setWaitNote(t('momoAuto'), 'warn');
    } finally {
      depositChecking = false;
      setWaitBusy(false);
      // v2623 : pas de bouton « J'ai validé », pas de référence à envoyer au support : le crédit est automatique.
      if (btn && !depositApplied) btn.hidden = true;
      if ($('depositWaitRef')) $('depositWaitRef').textContent = '';
      if (!depositApplied && $('depositWaitTitle')) {
        $('depositWaitTitle').textContent = t('depositWaitTitle').replace('{op}', opLabel());
      }
    }
  }

  function applyDepositPaid(remote) {
    if (depositApplied) return;
    // Seul le serveur peut déclarer un dépôt payé : aucun crédit sur simple
    // retour de page, clic ou fermeture de l'onglet Maketou.
    if (!remote || !remote.ok) return;
    if (!(remote.paid || remote.success) || !(remote.amount > 0)) return;
    depositApplied = true;
    depositChecking = false;
    stopDepositWatch();
    setWaitBusy(false);
    closeModal('depositWaitModal');
    try { closePayFrame(true); } catch (ePf) { /* ignore */ }
    try {
      if (payWindow && !payWindow.closed) {
        var blank = ((location && location.origin) || 'https://orolado.com') + '/pay-blank.html';
        try { payWindow.location.replace(blank); } catch (e0) { /* cross-origin */ }
        try { payWindow.close(); } catch (eClose) { /* ignore */ }
        setTimeout(function () {
          try { if (payWindow && !payWindow.closed) payWindow.close(); } catch (e1) {}
          payWindow = null;
        }, 80);
      }
    } catch (e) { /* ignore */ }
    var u = user();
    var vault = remote.vault;
    if (!vault && remote.new_balance > 0) vault = { real: remote.new_balance };
    D6.holdDepositReal = true;
    if (vault && u) D6.Store.importRemote(u, vault);
    if (vault && vault.real != null) applyOfficialReal(vault.real, { allowRaise: true, force: true });
    u = user();
    if (u) {
      var addPaid = Number(remote.amount || 0);
      u.realDepositTotal = (Number(u.realDepositTotal) || 0) + addPaid;
      var mult = (D6.CONFIG && D6.CONFIG.WAGER_MULTIPLIER) || 2;
      u.requiredWagering = Math.floor((Number(u.realDepositTotal) || 0) * mult);
      u.lastDepositAmount = addPaid;
      u.wagerLock = D6.roundMoney((Number(u.wagerLock) || 0) + addPaid);
      u.wagerNeed = D6.roundMoney((Number(u.wagerNeed) || 0) + addPaid * mult);
      if (u.totalWageredSinceDeposit == null) u.totalWageredSinceDeposit = Number(u.realStakeVolume) || 0;
      D6.Store.saveUser(u);
    }
    D6.holdDepositReal = true;
    setTimeout(function () { D6.holdDepositReal = false; }, 25000);
    if (u) {
      lockBalanceOptimistic(
        D6.Store.demoBalance(u),
        D6.Store.realBalance ? D6.Store.realBalance(u) : 0,
        20000
      );
    }
    if (D6.Supabase && D6.Supabase.queueSync) D6.Supabase.queueSync();
    if (D6.Supabase && D6.Supabase.pullVault) {
      setTimeout(function () { D6.Supabase.pullVault(); }, 1800);
    }
    updateBalance(true);
    metaTrack('Purchase', { value: Number(remote.amount) || 0, currency: 'USD' }, { eventID: String(remote.ref || remote.tx_ref || '') });
    try { if (remote.ref && typeof window.fbq === 'function' && D6.Api && D6.Api.post) D6.Api.post('fbAck', { refs: [String(remote.ref)] }, 15000).catch(function () { /* ignore */ }); } catch (eFbA) { /* ignore */ } // déjà envoyé : pas une 2e fois (metaSendPend)
    playWinChime();
    if ($('depositSuccessAmt')) $('depositSuccessAmt').textContent = D6.fmtMoney(remote.amount);
    closeModal('depositModal');
    announceDepositWager(false);
    openModal('depositSuccessModal');
    depositRef = '';
    try { sessionStorage.removeItem('oro_dep_ref'); } catch (e2) { /* ignore */ }
    try { localStorage.removeItem('oro_dep_ref'); } catch (e3) { /* ignore */ }
    if (history.replaceState) history.replaceState({}, '', location.pathname + location.hash);
  }

  // Surveillance silencieuse en arrière-plan : elle crédite si le webhook
  // Maketou arrive, sans jamais bloquer l'écran.
  function startDepositWatch(ref) {
    if (depositApplied) return;
    stopDepositWatch();
    depositRef = ref || depositRef;
    var ticks = 0;
    async function tick() {
      ticks += 1;
      if (payWindow && payWindow.closed) payWindow = null;
      var tok = await ensureApiToken();
      var remote = await D6.Api.post('depositStatus', {
        token: tok || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
        ref: ref || ''
      });
      applyDepositPaid(remote);
      if (depositApplied || ticks >= 60) stopDepositWatch();
    }
    depositWatch = setInterval(tick, 5000);
    tick();
  }

  function splitCustomerName(name) {
    var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    var first = parts[0] || 'Trader';
    var last = parts.slice(1).join(' ') || 'Orolado';
    if (last.length < 2) last = 'Orolado';
    return { first: first, last: last };
  }

  function localMaketouCheckoutUrl(fcfaAmt, op, ref, profile) {
    var base = (D6.CONFIG && D6.CONFIG.MAKETOU_CHECKOUT) || 'https://welcome-6.mymaketou.shop/products/welcome/checkout';
    var u = user() || {};
    profile = profile || {};
    var named = splitCustomerName(profile.displayName || profile.name || u.displayName || 'Trader');
    var first = String(profile.firstName || named.first).trim() || 'Trader';
    var last = String(profile.lastName || named.last).trim() || 'Orolado';
    var email = String(profile.email || u.email || '').trim().toLowerCase();
    if (!email || email.indexOf('.local') >= 0) {
      email = 'trader_' + Math.random().toString(16).slice(2, 10) + '@orolado-pay.com';
    }
    var cc = String(profile.countryCode || u.countryCode || '+225').replace(/\D/g, '') || '225';
    var phone = String(profile.phone || u.phone || '').replace(/\D/g, '');
    if (phone.indexOf(cc) === 0) phone = phone.slice(cc.length);
    if (phone.length < 8) phone = '07' + String(Math.floor(10000000 + Math.random() * 89999999));
    var origin = (location && location.origin) || 'https://orolado.com';
    var dash = origin + '/?deposit=success' + (ref ? ('&ref=' + encodeURIComponent(ref)) : '');
    var fcfa = Math.max(1, Math.round(Number(fcfaAmt) || 0));
    var fullName = (first + ' ' + last).trim();
    var q = new URLSearchParams();
    q.set('customPrice', String(fcfa));
    q.set('customerPrice', String(fcfa));
    q.set('price', String(fcfa));
    q.set('amount', String(fcfa));
    q.set('total', String(fcfa));
    q.set('totalPrice', String(fcfa));
    q.set('firstName', first);
    q.set('lastName', last);
    q.set('firstname', first);
    q.set('lastname', last);
    q.set('name', fullName);
    q.set('fullName', fullName);
    q.set('email', email);
    q.set('phone', phone);
    q.set('phoneNumber', phone);
    q.set('tel', phone);
    q.set('country', 'CI');
    q.set('countryCode', 'CI');
    q.set('currency', 'XOF');
    q.set('operator', op || 'wave');
    q.set('payment_method', op || 'wave');
    q.set('step', 'payment');
    q.set('success_url', dash);
    q.set('return_url', dash);
    q.set('redirect_url', dash);
    q.set('cancel_url', origin + '/?payment=cancel' + (ref ? '&ref=' + encodeURIComponent(ref) : ''));
    if (ref) q.set('ref', ref);
    return base + '?' + q.toString();
  }

  /**
   * Ouvre uniquement l’URL API (Moneroo / redirectUrl).
   * Jamais /products/welcome. Pas d’URL inventée.
   */
  function resolveDepositCheckoutUrl(serverUrl) {
    var url = String(serverUrl || '');
    var low = url.toLowerCase();
    if (!url || !/^https?:\/\//i.test(url)) return '';
    if (low.indexOf('/products/welcome') >= 0) return '';
    return url;
  }

  var USDT_ADDR = (D6.CONFIG && D6.CONFIG.USDT_TRC20_ADDRESS) || 'TD32ZDYDvhej6MGk7ZsYC5jLKDdCoJquP1';
  var usdtAmt = 0;
  var lastUsdtCredit = 0;
  var depositPayMethod = 'card';
  var oxaAsset = 'usdt';
  var oxaNet = 'TRC20';
  var oxaCoin = 'usdt_trc20';
  var oxaInvoice = null;
  var oxaPoll = 0;
  var oxaTimer = 0;
  var liveDepositAddr = '';
  var OXA_ASSETS = [
    // 2026-11-12 : classées de la plus connue à la moins connue (logos : /img/coins).
    { id: 'usdt', symbol: 'USDT', name: 'Tether', color: '#26A17B', mark: '₮', minUsd: 5, nets: ['TRC20', 'ERC20', 'BEP20'] },
    { id: 'btc', symbol: 'BTC', name: 'Bitcoin', color: '#F7931A', mark: '₿', minUsd: 15, networkName: 'Bitcoin Network' },
    { id: 'eth', symbol: 'ETH', name: 'Ethereum', color: '#627EEA', mark: 'Ξ', minUsd: 15, networkName: 'Ethereum Network' },
    { id: 'usdc', symbol: 'USDC', name: 'USD Coin', color: '#2775CA', mark: '$', minUsd: 5, networkName: 'Ethereum Network' },
    { id: 'bnb', symbol: 'BNB', name: 'BNB', color: '#F3BA2F', mark: 'B', minUsd: 10, networkName: 'BNB Smart Chain' },
    { id: 'trx', symbol: 'TRX', name: 'TRON', color: '#FF0013', mark: 'T', minUsd: 5, networkName: 'Tron Network' },
    { id: 'sol', symbol: 'SOL', name: 'Solana', color: '#14F195', mark: 'S', minUsd: 10, networkName: 'Solana Network' },
    { id: 'xrp', symbol: 'XRP', name: 'XRP', color: '#346AA9', mark: 'X', minUsd: 10, networkName: 'XRP Ledger' },
    { id: 'doge', symbol: 'DOGE', name: 'Dogecoin', color: '#C2A633', mark: 'Ð', minUsd: 5, networkName: 'Dogecoin Network' },
    { id: 'ltc', symbol: 'LTC', name: 'Litecoin', color: '#345D9D', mark: 'Ł', minUsd: 10, networkName: 'Litecoin Network' },
    { id: 'pol', symbol: 'POL', name: 'Polygon', color: '#8247E5', mark: 'P', minUsd: 5, networkName: 'Polygon Network' },
    { id: 'shib', symbol: 'SHIB', name: 'Shiba Inu', color: '#FFA409', mark: 'S', minUsd: 5, networkName: 'BNB Smart Chain' },
    { id: 'pepe', symbol: 'PEPE', name: 'Pepe', color: '#3D9A3A', mark: 'P', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'avax', symbol: 'AVAX', name: 'Avalanche', color: '#E84142', mark: 'A', minUsd: 5, networkName: 'Avalanche C-Chain' },
    { id: 'link', symbol: 'LINK', name: 'Chainlink', color: '#2A5ADA', mark: 'L', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'twt', symbol: 'TWT', name: 'Trust Wallet Token', color: '#3375BB', mark: 'T', minUsd: 5, networkName: 'BNB Smart Chain (BEP20)' },
    { id: 'wbtc', symbol: 'WBTC', name: 'Wrapped Bitcoin', color: '#F09242', mark: 'W', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'uni', symbol: 'UNI', name: 'Uniswap', color: '#FF007A', mark: 'U', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'dai', symbol: 'DAI', name: 'DAI', color: '#F5AC37', mark: 'D', minUsd: 5, networkName: 'Ethereum Network' },
    { id: 'arb', symbol: 'ARB', name: 'Arbitrum', color: '#28A0F0', mark: 'A', minUsd: 5, networkName: 'Arbitrum One' },
    { id: 'op', symbol: 'OP', name: 'Optimism', color: '#FF0420', mark: 'O', minUsd: 5, networkName: 'Optimism' },
    { id: 'floki', symbol: 'FLOKI', name: 'Floki', color: '#F6A11A', mark: 'F', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'babydoge', symbol: 'BABYDOGE', name: 'Baby Doge', color: '#F0B90B', mark: 'B', minUsd: 5, networkName: 'BNB Smart Chain (BEP20)' },
    { id: 'ape', symbol: 'APE', name: 'ApeCoin', color: '#0054F9', mark: 'A', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'sand', symbol: 'SAND', name: 'The Sandbox', color: '#00ADEF', mark: 'S', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'mana', symbol: 'MANA', name: 'Decentraland', color: '#FF2D55', mark: 'M', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'axs', symbol: 'AXS', name: 'Axie Infinity', color: '#0055D5', mark: 'A', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'gala', symbol: 'GALA', name: 'Gala', color: '#0E0E0E', mark: 'G', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'chz', symbol: 'CHZ', name: 'Chiliz', color: '#CD0124', mark: 'C', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'aave', symbol: 'AAVE', name: 'Aave', color: '#9A62B6', mark: 'A', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'cake', symbol: 'CAKE', name: 'PancakeSwap', color: '#D1884F', mark: 'C', minUsd: 5, networkName: 'BNB Smart Chain (BEP20)' },
    { id: 'wld', symbol: 'WLD', name: 'Worldcoin', color: '#333333', mark: 'W', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'ondo', symbol: 'ONDO', name: 'Ondo', color: '#1A1A2E', mark: 'O', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'render', symbol: 'RENDER', name: 'Render', color: '#CF1011', mark: 'R', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'fet', symbol: 'FET', name: 'Fetch.ai', color: '#1D2A4F', mark: 'F', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'imx', symbol: 'IMX', name: 'Immutable', color: '#17B5CB', mark: 'I', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'ldo', symbol: 'LDO', name: 'Lido DAO', color: '#F69988', mark: 'L', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'crv', symbol: 'CRV', name: 'Curve', color: '#3A3A99', mark: 'C', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'comp', symbol: 'COMP', name: 'Compound', color: '#00D395', mark: 'C', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'snx', symbol: 'SNX', name: 'Synthetix', color: '#00D1FF', mark: 'S', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'grt', symbol: 'GRT', name: 'The Graph', color: '#6747ED', mark: 'G', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'ens', symbol: 'ENS', name: 'ENS', color: '#5298FF', mark: 'E', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: '1inch', symbol: '1INCH', name: '1inch', color: '#1B314F', mark: '1', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'bat', symbol: 'BAT', name: 'Basic Attention', color: '#FF5000', mark: 'B', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'blur', symbol: 'BLUR', name: 'Blur', color: '#FF6B00', mark: 'B', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'qnt', symbol: 'QNT', name: 'Quant', color: '#2B2B2B', mark: 'Q', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'mkr', symbol: 'MKR', name: 'Maker', color: '#1AAB9B', mark: 'M', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'sushi', symbol: 'SUSHI', name: 'SushiSwap', color: '#D65892', mark: 'S', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'yfi', symbol: 'YFI', name: 'yearn.finance', color: '#006AE3', mark: 'Y', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'ena', symbol: 'ENA', name: 'Ethena', color: '#2A2A2A', mark: 'E', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'brett', symbol: 'BRETT', name: 'Brett', color: '#0052FF', mark: 'B', minUsd: 5, networkName: 'Base' },
    { id: 'degen', symbol: 'DEGEN', name: 'Degen', color: '#A36EFD', mark: 'D', minUsd: 5, networkName: 'Base' },
    { id: 'aero', symbol: 'AERO', name: 'Aerodrome', color: '#0433FF', mark: 'A', minUsd: 5, networkName: 'Base' },
    { id: 'toshi', symbol: 'TOSHI', name: 'Toshi', color: '#0052FF', mark: 'T', minUsd: 5, networkName: 'Base' },
    { id: 'xvs', symbol: 'XVS', name: 'Venus', color: '#F5B300', mark: 'X', minUsd: 5, networkName: 'BNB Smart Chain (BEP20)' },
    { id: 'pyusd', symbol: 'PYUSD', name: 'PayPal USD', color: '#0070E0', mark: 'P', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'fdusd', symbol: 'FDUSD', name: 'First Digital USD', color: '#00B67A', mark: 'F', minUsd: 5, networkName: 'BNB Smart Chain (BEP20)' },
    { id: 'tusd', symbol: 'TUSD', name: 'TrueUSD', color: '#2B2E7F', mark: 'T', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'usde', symbol: 'USDe', name: 'Ethena USDe', color: '#111111', mark: 'U', minUsd: 5, networkName: 'Ethereum (ERC20)' },
    { id: 'bch', symbol: 'BCH', name: 'Bitcoin Cash', color: '#8DC351', mark: 'C', minUsd: 10, networkName: 'Bitcoin Cash Network' },
    { id: 'xmr', symbol: 'XMR', name: 'Monero', color: '#FF6600', mark: 'M', minUsd: 10, networkName: 'Monero Network' },
    { id: 'gram', symbol: 'GRAM', name: 'Gram (TON)', color: '#0098EA', mark: 'G', minUsd: 5, networkName: 'TON Network' },
    { id: 'not', symbol: 'NOT', name: 'Notcoin', color: '#FFD21E', mark: 'N', minUsd: 5, networkName: 'TON Network' },
    { id: 'dogs', symbol: 'DOGS', name: 'Dogs', color: '#E8A317', mark: 'd', minUsd: 5, networkName: 'TON Network' }
  ];

  function oxaMeta(id) {
    var i;
    for (i = 0; i < OXA_ASSETS.length; i++) if (OXA_ASSETS[i].id === id) return OXA_ASSETS[i];
    return OXA_ASSETS[0];
  }

  function oxaCoinKey() {
    if (oxaAsset === 'usdt') return 'usdt_' + String(oxaNet || 'TRC20').toLowerCase();
    return oxaAsset;
  }

  function oxaMinUsd() {
    return Number(oxaMeta(oxaAsset).minUsd) || 5;
  }

  function oxaNetworkName() {
    var m = oxaMeta(oxaAsset);
    if (oxaAsset === 'usdt') {
      if (oxaNet === 'ERC20') return 'Ethereum (ERC20)';
      if (oxaNet === 'BEP20') return 'BNB Smart Chain (BEP20)';
      return 'Tron (TRC20)';
    }
    return m.networkName || m.symbol;
  }

  function enforceOxaMin() {
    usdtAmt = oxaMinUsd();
    return usdtAmt;
  }

  function styleOxaAddr(addr) {
    var a = String(addr || '');
    if (!a || a === '—' || a === '…') return a;
    if (a.length < 14) return '<span class="addr-hi">' + a + '</span>';
    return '<span class="addr-hi">' + a.slice(0, 6) + '</span><span class="addr-mid">' + a.slice(6, -6) +
      '</span><span class="addr-hi">' + a.slice(-6) + '</span>';
  }

  function closeOxaMenus() {
    if ($('oxaCoinMenu')) $('oxaCoinMenu').classList.add('hidden');
    if ($('oxaCoinBtn')) $('oxaCoinBtn').setAttribute('aria-expanded', 'false');
    document.documentElement.classList.remove('oxa-dd-open');
  }

  // 2026-11-11 (propriétaire : « chaque crypto doit avoir son logo ») : vrais logos (ceux de Trust Wallet), /img/coins/<id>.png.
  var COIN_LOGOS = ' 1inch aave aero ape arb avax axs babydoge bat bch blur bnb brett btc cake chz comp crv dai degen doge ena ens eth fdusd fet floki gala gram grt imx ldo link ltc mana mkr ondo op pepe pol pyusd qnt render sand shib snx sol sushi toshi trx tusd twt uni usdc usde usdt wbtc wld xrp xvs yfi ';
  function coinLogoHtml(m) {
    if (COIN_LOGOS.indexOf(' ' + m.id + ' ') >= 0) return '<img src="/img/coins/' + m.id + '.png?v=2" alt="" width="36" height="36" loading="lazy" decoding="async">';
    return m.mark;
  }
  function coinNetTag(m) {
    if (m.id === 'usdt') return 'TRC20·ERC20·BEP20';
    var n = String(m.networkName || '');
    if (/\(ERC20\)|^Ethereum Network$/.test(n)) return m.id === 'eth' ? 'Ethereum' : 'ERC20';
    if (/BEP20|BNB Smart Chain/.test(n)) return m.id === 'bnb' ? 'BNB Chain' : 'BEP20';
    return n.replace(/ Network$/, '').replace(' C-Chain', '').replace(' One', '');
  }
  function paintOxaCoinBtn() {
    var m = oxaMeta(oxaAsset);
    if ($('oxaCoinIco')) {
      var hasLogo = COIN_LOGOS.indexOf(' ' + m.id + ' ') >= 0;
      $('oxaCoinIco').innerHTML = coinLogoHtml(m);
      $('oxaCoinIco').style.background = hasLogo ? 'transparent' : m.color;
      $('oxaCoinIco').classList.toggle('has-logo', hasLogo);
    }
    if ($('oxaCoinName')) $('oxaCoinName').textContent = m.name;
    if ($('oxaCoinSym')) $('oxaCoinSym').textContent = m.symbol;
  }

  // 2026-11-11 (propriétaire : « on arrête OxaPay ») : quand OxaPay est arrêté, seules les cryptos du coffre OROLADO
  // sont proposées (le serveur donne la liste ; null = toutes).
  var coffreOnly = null, coffreAsked = 0;
  function loadCoffreCoins() {
    if (coffreAsked && Date.now() - coffreAsked < 300000) return;
    coffreAsked = Date.now();
    try {
      Promise.resolve(D6.Api.post('coffreCoins', {}, 10000)).then(function (r) {
        coffreOnly = (r && r.ok && Array.isArray(r.only)) ? r.only : null;
        applyCoffreCoins();
      }).catch(function () { /* garde la liste complète */ });
    } catch (e) { /* ignore */ }
  }
  function coffreAssetOk(id) {
    if (!coffreOnly) return true;
    if (id === 'usdt') return coffreOnly.some(function (c) { return c.indexOf('usdt_') === 0; });
    return coffreOnly.indexOf(id) >= 0;
  }
  function coffreNetOk(net) { return !coffreOnly || coffreOnly.indexOf('usdt_' + String(net).toLowerCase()) >= 0; }
  function applyCoffreCoins() {
    if (!coffreOnly) return;
    if (!coffreAssetOk(oxaAsset)) { oxaAsset = 'usdt'; oxaNet = 'TRC20'; oxaCoin = 'usdt_trc20'; }
    if (oxaAsset === 'usdt' && !coffreNetOk(oxaNet)) { oxaNet = 'TRC20'; oxaCoin = 'usdt_trc20'; }
    document.querySelectorAll('#oxaNets .oxa-net').forEach(function (btn) { btn.style.display = coffreNetOk(btn.getAttribute('data-net')) ? '' : 'none'; });
    try { paintOxaCoinBtn(); syncOxaNetUi(); fillOxaCoinList(''); } catch (e) { /* ignore */ }
  }
  setTimeout(loadCoffreCoins, 2500);

  function fillOxaCoinList(q) {
    var list = $('oxaCoinList');
    if (!list) return;
    loadCoffreCoins();
    q = String(q || '').toLowerCase().trim();
    list.innerHTML = OXA_ASSETS.filter(function (c) {
      if (!coffreAssetOk(c.id)) return false;
      if (!q) return true;
      return (c.symbol + ' ' + c.name + ' ' + c.id).toLowerCase().indexOf(q) >= 0;
    }).map(function (c) {
      var lg = COIN_LOGOS.indexOf(' ' + c.id + ' ') >= 0;
      return '<button type="button" class="oxa-dd-opt' + (c.id === oxaAsset ? ' on' : '') + '" data-asset="' + c.id + '">' +
        '<span class="oxa-ico' + (lg ? ' has-logo' : '') + '"' + (lg ? '' : ' style="background:' + c.color + '"') + '>' + coinLogoHtml(c) + '</span>' +
        '<span class="oxa-dd-meta"><strong>' + c.name + '</strong><small>' + c.symbol + '</small></span>' +
        '<span class="oxa-dd-tag">' + coinNetTag(c) + '</span></button>';
    }).join('') || '<div class="empty-feed">—</div>';
  }

  function syncOxaNetUi() {
    var wrap = $('oxaNetWrap');
    var m = oxaMeta(oxaAsset);
    if (wrap) wrap.classList.toggle('hidden', !(m.nets && m.nets.length));
    document.querySelectorAll('#oxaNets .oxa-net').forEach(function (btn) {
      btn.classList.toggle('on', btn.getAttribute('data-net') === oxaNet);
    });
  }

  // 2026-12-15 (propriétaire) : dépôt crypto minimum 5 $ — titre bien lisible, petite phrase, ligne verte si un petit envoi attend.
  var oxaHeld = 0;
  var OXA_MIN_TXT = {
    fr: ['Dépôt minimum {m}', 'Un envoi plus petit est gardé et crédité dès que vos envois atteignent {m}.', '{a} reçus. Encore {b} et tout sera crédité.'],
    en: ['Minimum deposit {m}', 'A smaller transfer is kept and credited once your transfers reach {m}.', '{a} received. {b} more and everything will be credited.'],
    es: ['Depósito mínimo {m}', 'Un envío menor se guarda y se acredita cuando tus envíos llegan a {m}.', '{a} recibidos. Faltan {b} y todo se acreditará.'],
    pt: ['Depósito mínimo {m}', 'Um envio menor é guardado e creditado quando seus envios chegam a {m}.', '{a} recebidos. Faltam {b} e tudo será creditado.'],
    ar: ['الحد الأدنى للإيداع {m}', 'المبلغ الأصغر يُحفظ ويُضاف عندما يصل مجموع تحويلاتك إلى {m}.', 'تم استلام {a}. أرسل {b} أخرى وسيُضاف كل شيء.'],
    tr: ['Minimum yatırım {m}', 'Daha küçük bir gönderim saklanır ve gönderimlerin {m} olunca eklenir.', '{a} alındı. {b} daha ve hepsi eklenecek.'],
    vi: ['Nạp tối thiểu {m}', 'Khoản gửi nhỏ hơn được giữ lại và cộng khi tổng đạt {m}.', 'Đã nhận {a}. Thêm {b} là tất cả được cộng.'],
    id: ['Deposit minimum {m}', 'Kiriman lebih kecil disimpan dan dikreditkan saat total kiriman mencapai {m}.', '{a} diterima. Tambah {b} dan semua dikreditkan.'],
    ru: ['Минимальный депозит {m}', 'Меньший перевод сохраняется и зачисляется, когда сумма переводов достигнет {m}.', 'Получено {a}. Ещё {b}, и всё будет зачислено.'],
    de: ['Mindesteinzahlung {m}', 'Eine kleinere Überweisung wird gespeichert und gutgeschrieben, sobald deine Überweisungen {m} erreichen.', '{a} erhalten. Noch {b}, dann wird alles gutgeschrieben.'],
    hi: ['न्यूनतम जमा {m}', 'छोटी राशि सुरक्षित रखी जाती है और कुल {m} होते ही जमा हो जाती है।', '{a} मिले। {b} और भेजें, सब जमा हो जाएगा।'],
    zh: ['最低充值 {m}', '较小的转账会被保留，累计达到 {m} 时一起入账。', '已收到 {a}。再转 {b}，全部入账。']
  };
  function oxaMoney(v, lg) { var n = Math.round(v * 100) / 100; var s0 = (n % 1 ? n.toFixed(2) : String(n)); return lg === 'fr' ? s0.replace('.', ',') + ' $' : '$' + s0; }
  function paintOxaMin() {
    var el = $('oxaMinHint'); if (!el) return;
    var lg = String(document.documentElement.lang || 'fr').slice(0, 2), T = OXA_MIN_TXT[lg] || OXA_MIN_TXT.en, min = 5;
    var m = oxaMoney(min, lg), h = Math.round((Number(oxaHeld) || 0) * 100) / 100;
    var esc0 = function (x) { return String(x).replace(/[&<>]/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;'}[c]; }); };
    el.innerHTML = '<b class="oxa-min-t">' + esc0(T[0].replace('{m}', m)) + '</b><span class="oxa-min-s">' + esc0(T[1].replace('{m}', m)) + '</span>' +
      (h > 0 && h < min ? '<span class="oxa-min-p">⏳ ' + esc0(T[2].replace('{a}', oxaMoney(h, lg)).replace('{b}', oxaMoney(min - h, lg))) + '</span>' : '');
    el.hidden = false;
  }
  window.__oxaMinTest = function (h) { oxaHeld = h; paintOxaMin(); fitMmLink(); };
  // 2026-12-15 : « Payer avec Mobile Money » sur UNE ligne, plus grande taille qui tient (ne touche plus la flèche)
  function fitMmLink() {
    var b = document.querySelector('#dcpMmLink .dcp-mm-t b'); if (!b || !b.clientWidth) return;
    var f = 16; b.style.setProperty('font-size', f + 'px', 'important');
    b.style.setProperty('white-space', 'nowrap', 'important');
    while (f > 11 && b.scrollWidth > b.clientWidth + 0.5) { f -= 0.5; b.style.setProperty('font-size', f + 'px', 'important'); }
    if (b.scrollWidth > b.clientWidth + 0.5) { b.style.setProperty('white-space', 'normal', 'important'); b.style.setProperty('line-height', '1.15', 'important'); }
    b.style.setProperty('text-overflow', 'clip', 'important');
  }
  window.addEventListener('resize', function () { setTimeout(fitMmLink, 60); });
  setInterval(function () { var b = document.querySelector('#dcpMmLink .dcp-mm-t b'); if (b && b.clientWidth && b.style.whiteSpace !== 'normal' && b.scrollWidth > b.clientWidth + 0.5) fitMmLink(); }, 700);
  function syncOxaLabels() {
    if ($('oxaMinHint')) {
      var m = oxaMeta(oxaAsset);
      var need = oxaMinUsd();
      var net = oxaAsset === 'usdt' ? (' ' + (oxaNet || 'TRC20')) : '';
      var label = m.symbol + net;
      void need; void label;
      paintOxaMin(); // 2026-12-15 (propriétaire) : cadre « Dépôt minimum 5 $ » (petits envois gardés puis crédités)
      if ($('oxaMaxHint')) $('oxaMaxHint').textContent = '';
    }
    if ($('oxaNetLabel')) {
      $('oxaNetLabel').textContent = t('cryptoPending');
    }
  }

  function cachedOxaAddr() {
    var a = recvIsFresh(oxaCoin) ? (recvCache[oxaCoin] || '') : '';
    if (!a && oxaAsset === 'usdt' && recvIsFresh('usdt')) a = recvCache.usdt || '';
    return isStaticPlatAddr(a) ? '' : a;
  }

  // v2517 — titre de l’adresse mis à jour TOUT DE SUITE au changement de crypto / réseau (avant, il gardait l’ancien
  // nom, ex. « USDT TRC20 », jusqu’à l’arrivée de la nouvelle adresse). L’adresse et le QR sont déjà vidés à ce moment.
  function paintOxaAddrLabel() {
    if (!$('oxaAddrLabel')) return;
    var nl = oxaAsset === 'usdt' ? oxaNet : oxaNetworkName();
    $('oxaAddrLabel').textContent = t('m_addrOf').replace('{c}', oxaMeta(oxaAsset).symbol + (nl ? ' ' + nl : ''));
  }
  function clearCryptoPreview() {
    liveDepositAddr = '';
    if ($('usdtAddr')) $('usdtAddr').textContent = '';
    var qr = $('usdtQr');
    if (qr) {
      qr.removeAttribute('src');
      qr.alt = '';
    }
  }

  function resetOxaWallet() {
    stopOxaPoll();
    if (oxaTimer) { clearTimeout(oxaTimer); oxaTimer = 0; }
    oxaInvoice = null;
    clearCryptoPreview();
    if ($('oxaWalletBox')) setHidden($('oxaWalletBox'), false);
    if ($('usdtBusy')) $('usdtBusy').hidden = true;
    closeOxaMenus();
  }

  function showDepositStep(step) {
    var select = $('depositStepSelect');
    var crypto = $('depositStepCrypto');
    var ok = $('depositStepCryptoOk');
    var box = $('depositBox');
    setHidden(select, step !== 'select');
    setHidden(crypto, step !== 'crypto');
    setHidden(ok, step !== 'ok');
    if (box) box.classList.toggle('is-crypto', step === 'crypto' || step === 'ok');
    setHidden($('closeDeposit'), step === 'crypto');
    paintDepositWagerNotes();
  }

  function setDepositPayMethod(method) {
    var card = $('payMethodCard');
    var usdt = $('payMethodUsdt');
    if (method === 'usdt') {
      loadCoffreCoins();
      depositPayMethod = 'usdt';
      oxaAsset = 'usdt';
      oxaNet = 'TRC20';
      oxaCoin = 'usdt_trc20';
      if (card) { card.classList.remove('on'); card.setAttribute('aria-checked', 'false'); }
      if (usdt) { usdt.classList.add('on'); usdt.setAttribute('aria-checked', 'true'); }
      paintOxaCoinBtn();
      syncOxaNetUi();
      enforceOxaMin();
      syncOxaLabels();
      showDepositStep('crypto');
      showCryptoInvoice(false);
      return;
    }
    depositPayMethod = 'card';
    if (card) { card.classList.add('on'); card.setAttribute('aria-checked', 'true'); }
    if (usdt) { usdt.classList.remove('on'); usdt.setAttribute('aria-checked', 'false'); }
    var main = $('btnConfirmDeposit');
    if (main) {
      main.hidden = false;
      main.textContent = t('payCardBtn');
    }
    resetOxaWallet();
    showDepositStep('select');
  }

  // 2026-11-16 (propriétaire) : écran « Recharger en crypto » pro (js/dep-crypto.js) : une ligne touchée ouvre directement
  // l'adresse + QR de CETTE crypto (asset, réseau) ; « toutes » ouvre la liste complète.
  D6.depPick = function (asset, net, all) {
    try {
      setDepositPayMethod('usdt');
      if (asset && asset !== 'usdt' && coffreAssetOk(asset)) {
        oxaAsset = asset; var meta = oxaMeta(asset); oxaNet = (meta.nets && meta.nets[0]) || ''; oxaCoin = oxaCoinKey();
        paintOxaCoinBtn(); syncOxaNetUi(); enforceOxaMin(); syncOxaLabels(); clearCryptoPreview(); paintOxaAddrLabel();
        var pv = cachedOxaAddr(); if (pv) paintPreviewAddr(pv); else showCryptoInvoice(false);
      } else if (asset === 'usdt' && net && net !== 'TRC20' && coffreNetOk(net)) {
        oxaNet = net; oxaCoin = oxaCoinKey(); syncOxaNetUi(); clearCryptoPreview(); paintOxaAddrLabel();
        var pv2 = cachedOxaAddr(); if (pv2) paintPreviewAddr(pv2); else showCryptoInvoice(false);
      }
      if (all && $('oxaCoinBtn')) setTimeout(function () { var m = $('oxaCoinMenu'); if (m && m.classList.contains('hidden')) { fillOxaCoinList(''); m.classList.remove('hidden'); $('oxaCoinBtn').setAttribute('aria-expanded', 'true'); document.documentElement.classList.add('oxa-dd-open'); } }, 120);
    } catch (e) { /* ignore */ }
  };

  function stopOxaPoll() {
    if (oxaPoll) {
      clearInterval(oxaPoll);
      oxaPoll = 0;
    }
  }

  function rawCryptoAddr(s) {
    var a = String(s || '').trim();
    if (!a) return '';
    if (/^https?:\/\//i.test(a)) return '';
    a = a.replace(/^[a-zA-Z][a-zA-Z0-9+.-]*:/, '');
    var q = a.indexOf('?');
    if (q >= 0) a = a.slice(0, q);
    a = a.replace(/^\/+/, '').trim();
    if (!a || /[:/?#]/.test(a)) return '';
    return a;
  }

  function setCryptoQr(addr) {
    var raw = rawCryptoAddr(addr);
    var qr = $('usdtQr');
    if (!qr || !raw) return;
    var enc = encodeURIComponent(raw);
    var sources = [
      '/api/qr.php?s=320&d=' + enc,
      'https://api.qrserver.com/v1/create-qr-code/?size=320x320&margin=8&data=' + enc,
      'https://quickchart.io/qr?size=160&margin=1&text=' + enc,
      'https://image-charts.com/chart?chs=160x160&cht=qr&chld=M|1&chl=' + enc
    ];
    var i = 0;
    qr.style.background = '#fff';
    qr.style.objectFit = 'contain';
    qr.style.display = 'block';
    qr.referrerPolicy = 'no-referrer';
    qr.alt = raw;
    function load() {
      if (i >= sources.length) return;
      qr.onerror = function () { i += 1; load(); };
      qr.onload = function () {
        if (!qr.naturalWidth) { i += 1; load(); return; }
        qr.onerror = null;
      };
      qr.src = sources[i];
    }
    load();
  }

  function paintOxaInvoice(inv) {
    oxaInvoice = inv;
    if (inv && inv.heldUsd != null) { oxaHeld = Number(inv.heldUsd) || 0; paintOxaMin(); }
    liveDepositAddr = rawCryptoAddr((inv && inv.address) || '');
    var cacheKey = String((inv && inv.coin) || oxaCoin || 'usdt_trc20');
    if (liveDepositAddr) {
      recvCache[cacheKey] = liveDepositAddr;
      recvFresh[cacheKey] = Date.now();
      if (oxaAsset === 'usdt' && (cacheKey === 'usdt_trc20' || cacheKey.indexOf('usdt_') === 0)) { recvCache.usdt = liveDepositAddr; recvFresh.usdt = Date.now(); }
    }
    var payCur = (inv && inv.payCurrency) || oxaMeta(oxaAsset).symbol;
    if ($('usdtPayAmt')) $('usdtPayAmt').textContent = '';
    if ($('usdtAddr') && liveDepositAddr) $('usdtAddr').innerHTML = styleOxaAddr(liveDepositAddr);
    if ($('oxaWalletBox')) setHidden($('oxaWalletBox'), false);
    if ($('oxaNetLabel')) {
      $('oxaNetLabel').textContent = t('cryptoPending');
    }
    if ($('oxaAddrLabel')) {
      var memo = String((inv && inv.memo) || '');
      var netLab = (inv && inv.network) || (oxaAsset === 'usdt' ? oxaNet : oxaNetworkName());
      $('oxaAddrLabel').textContent = t('m_addrOf').replace('{c}', payCur + (netLab ? ' ' + netLab : '')) + (memo ? ' · MEMO ' + memo : '');
    }
    syncOxaLabels();
    var wrap = $('oxaQrWrap');
    if (wrap) wrap.classList.remove('hidden');
    setCryptoQr(liveDepositAddr);
    var note = $('usdtPendingNote');
    if (note) {
      note.hidden = true;
      note.classList.remove('is-err');
    }
  }

  async function postOxaInvoice(payload) {
    try {
      var r = await fetch('api/oxapay/invoice', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        cache: 'no-store'
      });
      if (r.ok) return await r.json();
    } catch (e) { /* fallback */ }
    return D6.Api.post('oxapayInvoice', payload, 20000);
  }

  async function postOxaStatus(payload) {
    try {
      var r = await fetch('api/oxapay/status', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
        cache: 'no-store'
      });
      if (r.ok) return await r.json();
    } catch (e) { /* fallback */ }
    return D6.Api.post('oxapayStatus', payload, 12000);
  }

  function startOxaPoll() {
    stopOxaPoll();
    if (!oxaInvoice) return;
    oxaPoll = setInterval(async function () {
      if (!oxaInvoice) { stopOxaPoll(); return; }
      try {
        var tok = (D6.Api && D6.Api.token && D6.Api.token()) || '';
        var remote = await postOxaStatus({
          token: tok,
          orderId: oxaInvoice.orderId,
          trackId: oxaInvoice.trackId
        });
        if (remote && remote.heldUsd != null && Number(remote.heldUsd) !== oxaHeld) { oxaHeld = Number(remote.heldUsd) || 0; paintOxaMin(); }
        if (remote && remote.ok && (remote.paid || remote.success) && remote.amount > 0) {
          stopOxaPoll();
          applyUsdtCredit(remote);
          setCryptoOkCopy(remote.amount);
          showDepositStep('ok');
          try { if (D6.Latam && D6.Latam.isOpen()) D6.Latam.paid(remote.amount); } catch (eLa) { /* ignore */ }
        }
      } catch (e) { /* keep waiting */ }
    }, 6000);
  }

  function paintPreviewAddr(addr) {
    var a = rawCryptoAddr(addr);
    if (!a) return;
    if ($('usdtAddr')) $('usdtAddr').innerHTML = styleOxaAddr(a);
    if ($('oxaWalletBox')) setHidden($('oxaWalletBox'), false);
    setCryptoQr(a);
  }

  function abandonUnconfirmedDeposit() {
    if (depositSendConfirmed) return;
    var oid = oxaInvoice && (oxaInvoice.orderId || oxaInvoice.ref);
    if (!oid || !(D6.Api && D6.Api.post)) return;
    D6.Api.post('abandonDeposit', { orderId: oid }).catch(function () { /* ignore */ });
  }

  async function showCryptoInvoice(confirmed) {
    if (depositPayMethod !== 'usdt') return;
    var min = oxaMinUsd();
    var typed = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    var amt = typed >= min ? typed : min;
    usdtAmt = amt;
    lastUsdtCredit = 0;
    oxaCoin = oxaCoinKey();
    var preview = cachedOxaAddr();
    if (preview) paintPreviewAddr(preview);
    else {
      clearCryptoPreview();
    }
    stopOxaPoll();
    if ($('oxaWalletBox')) setHidden($('oxaWalletBox'), false);
    if ($('oxaQrWrap')) setHidden($('oxaQrWrap'), false);
    var note = $('usdtPendingNote');
    if (note) {
      note.hidden = true;
      note.classList.remove('is-err');
    }
    if ($('usdtBusy')) $('usdtBusy').hidden = false;
    showDepositStep('crypto');
    try {
      var tok = await ensureApiToken();
      var remote = await postOxaInvoice({
        token: tok || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
        amount: amt,
        coin: oxaCoin,
        confirmed: !!confirmed
      });
      if ((!remote || !remote.ok || !remote.address) && confirmed) {
        remote = await postOxaInvoice({
          token: tok || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
          amount: amt,
          coin: oxaCoin,
          confirmed: true
        });
      }
      if (!remote || !remote.ok || !remote.address) {
        var rawReason = String((remote && remote.reason) || '');
        var safeReason = /underPaidCover|under_paid|must be|validation/i.test(rawReason)
          ? t('cryptoErrPending')
          : (rawReason || t('sessionInvalid'));
        if (note) {
          note.hidden = false;
          note.classList.add('is-err');
          note.textContent = safeReason;
        }
        toast(safeReason, 'err', 5200);
        return;
      }
      paintOxaInvoice(remote);
      startOxaPoll();
    } catch (err) {
      if (note) {
        note.hidden = false;
        note.classList.add('is-err');
        note.textContent = t('cryptoErrPending');
      }
      toast(t('cryptoErrPending'), 'err');
    } finally {
      if ($('usdtBusy')) $('usdtBusy').hidden = true;
    }
  }

  function copyUsdtAddr() {
    var addr = rawCryptoAddr(liveDepositAddr);
    if (!addr || isStaticPlatAddr(addr)) {
      toast('Adresse en cours de génération…', '');
      showCryptoInvoice(true);
      return;
    }
    function ok() {
      toast('Adresse copiée !', 'ok');
      var btn = $('btnUsdtCopy');
      if (!btn) return;
      btn.classList.add('is-copied');
      if (!btn.querySelector('.copy-state')) {
        btn.textContent = t('cryptoCopied') || t('copied') || 'Copied';
      }
      setTimeout(function () {
        btn.classList.remove('is-copied');
        if (!btn.querySelector('.copy-state')) {
          btn.textContent = t('cryptoCopy') || t('copyId') || 'Copier';
        }
      }, 1800);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(addr).then(ok).catch(function () {
        try {
          var ta = document.createElement('textarea');
          ta.value = addr;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          document.body.removeChild(ta);
          ok();
        } catch (e) { toast(addr, ''); }
      });
      return;
    }
    toast(addr, '');
  }

  // v2621 (propriétaire) — Mobile Money par Maketou (Wave, Orange, MTN, Moov…). Le serveur crée le panier Maketou
  // (montant en FCFA, taux fixe) et renvoie son adresse ; le joueur y paie puis revient sur ?deposit=success&ref=…
  // Le crédit n'arrive QUE si Maketou confirme le paiement (vérification serveur ou message signé).
  var momoBusy = false;
  // Wave en direct par GeniusPay (2026-11-19). Flutterwave retiré du site (2026-11-28, propriétaire).
  var momoNet = 'wave';
  var momoInflight = false;
  // v2628 : case Wave toujours visible (plus de mode test, plus de cases d'opérateurs).
  function paintMomoMode() { /* rien à repeindre */ }
  // 2026-12-12 (propriétaire) : le site retient le numéro Mobile Money du dernier dépôt (sur CE téléphone, pour CE compte) ;
  // au dépôt suivant il est déjà rempli (bon pays coché) → le joueur touche Payer et c'est fini. Il peut toujours le changer.
  function momoUid() { try { var u = D6.Auth && D6.Auth.current ? D6.Auth.current() : null; return u && u.id ? String(u.id) : ''; } catch (e) { return ''; } }
  function momoRemember(dial, digits) {
    var uid = momoUid(); if (!uid || !digits) return;
    try { localStorage.setItem('oro_momo_last', JSON.stringify({ u: uid, d: String(dial), p: String(digits), at: Date.now() })); } catch (e) { /* ignore */ }
  }
  function momoPrefill() {
    var ph = $('momoPhone'); if (!ph || String(ph.value || '').replace(/\D/g, '')) return;
    var s = null; try { s = JSON.parse(localStorage.getItem('oro_momo_last') || 'null'); } catch (e) { s = null; }
    if (!s || !s.p || s.u !== momoUid()) return;
    var btn = document.querySelector('#payMomoBox .wcc[data-dial="' + String(s.d).replace(/\D/g, '') + '"]');
    if (!btn) return;
    document.querySelectorAll('#payMomoBox .wcc').forEach(function (x) { var on = x === btn; x.classList.toggle('on', on); x.setAttribute('aria-checked', on ? 'true' : 'false'); });
    if ($('momoDial')) $('momoDial').value = String(s.d);
    ph.placeholder = btn.getAttribute('data-ph') || ph.placeholder;
    ph.value = String(s.p).replace(/\D/g, '');
  }
  // 2026-12-12 : notification de relance (inscrit sans dépôt) touchée → /?dep=1 → la fenêtre Recharger s'ouvre toute seule
  (function depLink(tries) {
    var q = null; try { q = new URLSearchParams(location.search || ''); } catch (eQ) { return; }
    if (!q || q.get('dep') !== '1') return;
    var ld = document.getElementById('oroLoader'), booted = document.documentElement.classList.contains('oro-booted');
    if ((!booted || (ld && !ld.classList.contains('off'))) && tries < 60) { setTimeout(function () { depLink(tries + 1); }, 300); return; }
    try { q.delete('dep'); var qs = q.toString(); history.replaceState(history.state, '', location.pathname + (qs ? '?' + qs : '') + location.hash); } catch (eH) { /* ignore */ }
    try { if (!isGuest()) openDeposit(); } catch (eO) { /* ignore */ }
  })(0);
  async function startWaveMomo() { // Wave par GeniusPay (2026-11-19) — minimum 3 $ (2026-11-28)
    var amt = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    if (amt < 3) { showFieldError('depositAmt', t('m_minDeposit').replace('{n}', '3')); return; }
    // v2628 : indicatif choisi par le joueur (+225 / +221 / +226), pas de détection automatique.
    var dialSel = String(($('momoDial') && $('momoDial').value) || '225').replace(/\D/g, '') || '225';
    var digits = String(($('momoPhone') && $('momoPhone').value) || '').replace(/\D/g, '');
    if (digits.indexOf(dialSel) === 0 && digits.length > 10) digits = digits.slice(dialSel.length);
    // v2631 : longueur EXACTE selon le pays choisi (Côte d'Ivoire 10 chiffres, Sénégal 9) → jamais de mélange.
    var wantLen = dialSel === '221' ? 9 : dialSel === '226' ? 8 : 10; // 2026-11-20 : Burkina (+226) = 8 chiffres
    if (digits.length !== wantLen) { showFieldError('momoPhone', t('m_phoneInvalid')); if ($('momoPhone')) $('momoPhone').focus(); return; }
    momoNet = 'wave';
    var btn = $('btnMomoDeposit');
    var lab = btn && btn.querySelector('span');
    momoBusy = true;
    if (btn) { btn.disabled = true; btn.classList.add('busy'); }
    if (lab) lab.textContent = t('m_openingPay');
    var leaving = false;
    try {
      var tok = await ensureApiToken();
      if (!tok) { toast(t('sessionExpiredMsg'), 'info'); return; }
      metaTrack('InitiateCheckout', { value: amt, currency: 'USD' });
      momoInflight = true;
      // 2026-11-19 : Wave en direct par GeniusPay (avant : Flutterwave).
      var r = await D6.Api.post('geniuspayStart', { token: tok, amount: amt, mode: 'wave', phone: dialSel + digits }, 30000);
      if (r && r.code === 'off') { gpOn = false; applyGpUi(); toast(t('momoOff'), 'err', 6000); return; }
      if (r && r.code === 'phone') { showFieldError('momoPhone', t('m_phoneInvalid')); return; }
      if (!r || !r.ok) { toast(String((r && r.reason) || t('momoOff')), 'err', 7000); return; }
      var ref = String(r.ref || '');
      momoRemember(dialSel, digits);
      try { sessionStorage.setItem('oro_dep_ref', ref); } catch (e1) { /* ignore */ }
      try { localStorage.setItem('oro_dep_ref', ref); } catch (e2) { /* ignore */ }
      depositRef = ref;
      depositApplied = false;
      if (/^https:\/\//i.test(String(r.redirect || ''))) {
        // v2634 (propriétaire) : UN SEUL toucher. Le lien Wave s'ouvre tout de suite ; c'est Wave qui décide de
        // montrer ou non sa page bleue avant « Ouvrir dans Wave ? » (v2633 « OUVRIR WAVE » retiré : ça n'y changeait rien).
        leaving = true;
        window.location.href = r.redirect;
        return;
      }
      // Sans lien (Orange, MTN, Moov) : le joueur valide sur son téléphone ; le crédit arrive tout seul.
      closeModal('depositModal');
      toast(t('momoApprove'), 'info', 7000);
      startDepositWatch(ref);
    } catch (err) {
      console.error('OROLADO wave momo', err);
      toast(t('sessionInvalid'), 'err');
    } finally {
      momoBusy = false;
      momoInflight = false;
      if (btn && !leaving) { btn.disabled = false; btn.classList.remove('busy'); }
      if (lab && !leaving) lab.textContent = t('payWaveBtn');
    }
  }
  // v2628 — bouton bloqué sur « Ouverture du paiement… » au retour de Wave (page gardée en mémoire par le
  // navigateur) : on le remet à neuf dès que la page réapparaît.
  function resetPayButtons() {
    if (momoInflight) return;
    momoBusy = false;
    var b = $('btnMomoDeposit');
    if (b) { b.disabled = false; b.classList.remove('busy'); var s = b.querySelector('span'); if (s) s.textContent = momoLink ? t('openWaveBtn') : t('payWaveBtn'); }
    var c = $('btnConfirmDeposit');
    if (c && !depositing) { c.disabled = false; c.classList.remove('busy'); }
  }
  window.addEventListener('pageshow', resetPayButtons);
  // v2629 — choix du pays Wave par 2 boutons-drapeaux ; l'exemple du numéro suit le pays.
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('#payMomoBox .wcc') : null;
    if (!b) return;
    e.preventDefault();
    document.querySelectorAll('#payMomoBox .wcc').forEach(function (x) {
      var on = x === b;
      x.classList.toggle('on', on);
      x.setAttribute('aria-checked', on ? 'true' : 'false');
    });
    if ($('momoDial')) $('momoDial').value = b.getAttribute('data-dial') || '225';
    var ph = $('momoPhone');
    if (ph) { ph.placeholder = b.getAttribute('data-ph') || ''; ph.value = ''; }
  }, true); // v2700 (URGENT) : écoute en premier — la fenêtre Recharger bloque les touches (stopPropagation), le +221 ne passait jamais
  document.addEventListener('visibilitychange', function () { if (!document.hidden) setTimeout(resetPayButtons, 400); });
  // v2633 — lien Wave prêt (10 min, même numéro) : touché → ouvert TOUT DE SUITE, dans le geste du joueur.
  var momoLink = null;
  function momoKeyNow() {
    var ds = String(($('momoDial') && $('momoDial').value) || '225').replace(/\D/g, '') || '225';
    var dg = String(($('momoPhone') && $('momoPhone').value) || '').replace(/\D/g, '');
    if (dg.indexOf(ds) === 0 && dg.length > 10) dg = dg.slice(ds.length);
    var am = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    return ds + dg + '|' + am; // v3021 : le montant fait partie de la clé (lien préparé = ce montant exact)
  }
  // v3021 (propriétaire : « avant, on mettait son numéro, on touchait Payer et Wave s'ouvrait DIRECTEMENT, sans le
  // message blanc Ouvrir dans Wave ? ») : l'iPhone n'ouvre Wave directement que si le lien est ouvert DANS le toucher.
  // Le lien Wave (GeniusPay) est donc préparé en silence dès que le numéro est complet (même appel serveur qu'au toucher) ;
  // le toucher l'ouvre tout de suite. Numéro ou montant changé → lien jeté, un nouveau est préparé.
  var momoPrepTimer = 0, momoPrepKey = '';
  function momoReadyToPrep() {
    var ds = String(($('momoDial') && $('momoDial').value) || '225').replace(/\D/g, '') || '225';
    var dg = String(($('momoPhone') && $('momoPhone').value) || '').replace(/\D/g, '');
    if (dg.indexOf(ds) === 0 && dg.length > 10) dg = dg.slice(ds.length);
    var am = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    return dg.length === (ds === '221' ? 9 : ds === '226' ? 8 : 10) && am >= 3 && !isGuest() && !!user();
  }
  function scheduleMomoPrep() {
    clearTimeout(momoPrepTimer);
    momoPrepTimer = setTimeout(async function () {
      if (!gpOn || !momoReadyToPrep() || momoBusy || momoInflight || depositing) return;
      var key = momoKeyNow();
      if ((momoLink && momoLink.key === key && Date.now() - momoLink.at < 540000) || momoPrepKey === key) return;
      momoPrepKey = key;
      try {
        var tok = await ensureApiToken();
        if (!tok || momoKeyNow() !== key) return;
        var parts = key.split('|')[0], dial = String(($('momoDial') && $('momoDial').value) || '225').replace(/\D/g, '') || '225';
        var r = await D6.Api.post('geniuspayStart', { token: tok, amount: Number(key.split('|')[1]), mode: 'wave', phone: parts.slice(0, dial.length) + parts.slice(dial.length) }, 30000);
        if (r && r.ok && /^https:\/\//i.test(String(r.redirect || '')) && momoKeyNow() === key) {
          momoLink = { key: key, url: String(r.redirect), ref: String(r.ref || ''), at: Date.now() };
        }
      } catch (eP) { /* le toucher refera l'appel normal */ } finally { if (momoPrepKey === key) momoPrepKey = ''; }
    }, 700);
  }
  document.addEventListener('input', function (e) { if (e.target && (e.target.id === 'momoPhone' || e.target.id === 'depositAmt')) scheduleMomoPrep(); });
  document.addEventListener('click', function (e) { if (e.target && e.target.closest && e.target.closest('#payMomoBox .wcc')) { if (momoLink) clearMomoLink(); scheduleMomoPrep(); } });
  function clearMomoLink() {
    momoLink = null;
    var b = $('btnMomoDeposit');
    if (b) { b.classList.remove('ready'); var sp = b.querySelector('span'); if (sp && !momoBusy) sp.textContent = t('payWaveBtn'); }
  }
  document.addEventListener('input', function (e) { if (e.target && (e.target.id === 'momoPhone' || e.target.id === 'depositAmt') && momoLink && momoLink.key !== momoKeyNow()) clearMomoLink(); });
  async function startMomoDeposit() {
    if (momoLink && momoLink.key === momoKeyNow() && Date.now() - momoLink.at < 540000) {
      // v3021 : lien déjà prêt → ouvert DANS le toucher (Wave s'ouvre directement sur iPhone)
      var lk = momoLink;
      try { sessionStorage.setItem('oro_dep_ref', lk.ref); } catch (e1) { /* ignore */ }
      try { localStorage.setItem('oro_dep_ref', lk.ref); } catch (e2) { /* ignore */ }
      depositRef = lk.ref;
      depositApplied = false;
      try { metaTrack('InitiateCheckout', { value: Number(lk.key.split('|')[1]) || 0, currency: 'USD' }); } catch (eM) { /* ignore */ }
      momoLink = null;
      window.location.href = lk.url;
      return;
    }
    if (momoLink) clearMomoLink();
    if (momoBusy || depositing) return;
    if (true) {
      var uF = user();
      if (!uF || !requireAccount()) return;
      return startWaveMomo();
    }
    var u = user();
    if (!u || !requireAccount()) return;
    var amt = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    if (amt < 1) {
      showFieldError('depositAmt', t('m_minDeposit').replace('{n}', '1'));
      return;
    }
    metaTrack('InitiateCheckout', { value: amt, currency: 'USD' });
    var btn = $('btnMomoDeposit');
    var lab = btn && btn.querySelector('span');
    momoBusy = true;
    if (btn) { btn.disabled = true; btn.classList.add('busy'); }
    if (lab) lab.textContent = t('m_openingPay');
    var leaving = false;
    try {
      var tok = await ensureApiToken();
      if (!tok) { toast(t('sessionExpiredMsg'), 'info'); return; }
      depositOp = 'momo';
      var remote = await postDepositInitiate({ token: tok, amount: amt, operator: 'wave' });
      var url = resolveDepositCheckoutUrl((remote && (remote.checkout_url || remote.url)) || '');
      if (!remote || remote.ok === false || !url) {
        console.error('OROLADO maketou fail', remote);
        var why = String((remote && remote.reason) || '');
        if (remote && remote.code === 'disabled') why = t('momoOff');
        toast(why || t('momoOff'), 'err', 6000);
        return;
      }
      var ref = String(remote.ref || '');
      try { sessionStorage.setItem('oro_dep_ref', ref); } catch (e1) { /* ignore */ }
      try { localStorage.setItem('oro_dep_ref', ref); } catch (e2) { /* ignore */ }
      depositRef = ref;
      depositApplied = false;
      // v2622 (propriétaire) : la page de paiement s'ouvre DANS OROLADO (fenêtre intégrée), comme Flutterwave.
      openPayFrame(url, ref);
    } catch (err) {
      console.error('OROLADO maketou', err);
      toast(t('sessionInvalid'), 'err');
    } finally {
      momoBusy = false;
      if (btn && !leaving) { btn.disabled = false; btn.classList.remove('busy'); }
      if (lab && !leaving) lab.textContent = t('payMomoBtn');
    }
  }

  // v2622 — fenêtre de paiement intégrée. Le crédit arrive par : retour de la page de paiement (message envoyé par
  // la petite garde en tête d'index.html), surveillance toutes les 5 s, ou rattrapage serveur. Fermer la fenêtre
  // propose « J'ai validé mon paiement ».
  var payFrameOpen = false;
  function openPayFrame(url, ref) {
    // v2624 — la page de paiement s'ouvre EN PLEIN (même onglet), plus dans une fenêtre intégrée : depuis une
    // fenêtre intégrée, iPhone et Android INTERDISENT d'ouvrir l'application Wave (écran « Ouverture de
    // l'application Wave… » bloqué). Au retour, ?deposit=success&ref=… : vérification silencieuse.
    try { sessionStorage.setItem('oro_dep_ref', ref || ''); } catch (eS) { /* ignore */ }
    window.location.href = url;
  }
  function closePayFrame(silent) {
    if (!payFrameOpen) return;
    payFrameOpen = false;
    closeModal('payFrameModal');
    var fr = $('payFrame');
    if (fr) { try { fr.src = 'about:blank'; } catch (eFr) { /* ignore */ } }
  }
  window.addEventListener('message', function (e) {
    var d = e && e.data;
    if (!d || typeof d.oroPayReturn !== 'string') return;
    var okOrigin = false;
    try { okOrigin = e.origin === location.origin || /^https:\/\/(www\.)?orolado\.com$/.test(e.origin); } catch (eO) { okOrigin = false; }
    if (!okOrigin) return;
    closePayFrame(true);
    try { history.replaceState({}, '', location.pathname + d.oroPayReturn.slice(0, 600) + location.hash); } catch (eH) { /* ignore */ }
    checkDepositReturn();
  });

  // 2026-10-25 (propriétaire) — Amérique latine : « Payer par carte / Mobile Money » ouvre la page de dépôt en pesos
  // (js/latam.js : copier l'adresse USDT TRC20 du joueur, payer chez Guardarian ou El Dorado, crédit automatique).
  // Décidé par le PAYS ENREGISTRÉ à l'inscription (pas un VPN du moment) ; un compte au numéro africain (+2…) ne
  // l'a jamais. Tous les autres : GeniusPay, ou Maketou si GeniusPay est coupé (Flutterwave retiré le 2026-11-28). Ouvert pour l'instant au compte admin seulement
  // (test : ?paycc=MX, CO, PE…) ; pour tous : D6.CONFIG.LATAM_PUBLIC = true.
  var LATAM_CC = { MX: 1, CO: 1, PE: 1, AR: 1, VE: 1, BO: 1, PY: 1, DO: 1, BR: 1, CL: 1, EC: 1, GT: 1, CR: 1, HN: 1, SV: 1, NI: 1, PA: 1, UY: 1 };
  function latamAdmin() {
    var u = user();
    return !!(u && (u.role === 'admin' || u.isAdmin === true || String(u.email || '').toLowerCase() === 'admin@orolado.com'));
  }
  function latamOn() { return !!(D6.CONFIG && D6.CONFIG.LATAM_PUBLIC === true) || latamAdmin(); }
  function latamCountry() {
    if (!latamOn()) return '';
    var u = user() || {};
    if (latamAdmin()) {
      var mT = /[?&]paycc=([A-Za-z]{2})\b/.exec(location.search);
      if (mT) return LATAM_CC[mT[1].toUpperCase()] ? mT[1].toUpperCase() : '';
    }
    var cc = String(u.country || u.countryIso || '').toUpperCase().replace(/[^A-Z]/g, '');
    if (cc.length !== 2) { try { cc = String(sessionStorage.getItem('oro_pay_cc') || ''); } catch (eS) { cc = ''; } }
    if (!LATAM_CC[cc]) return '';
    var dial = String(u.countryCode || '').replace(/\s/g, '');
    if (String(u.phone || '').replace(/\D/g, '').length >= 6 && /^\+2/.test(dial)) return '';
    return cc;
  }
  function paintLatamLogos() { document.documentElement.classList.toggle('oro-latam', latamOn()); }
  var latamScript = null;
  function loadLatam() {
    if (D6.Latam) return Promise.resolve(true);
    if (latamScript) return latamScript;
    latamScript = new Promise(function (resolve) {
      var s = document.createElement('script');
      s.src = 'js/latam.js?v=3197';
      s.onload = function () { resolve(!!D6.Latam); };
      s.onerror = function () { latamScript = null; resolve(false); };
      document.head.appendChild(s);
    });
    return latamScript;
  }
  // Adresse USDT TRC20 du joueur (la même que Dépôt crypto) + suivi : le crédit arrive tout seul.
  async function latamInvoice(amt) {
    var tok = await ensureApiToken();
    stopOxaPoll();
    oxaAsset = 'usdt'; oxaNet = 'TRC20'; oxaCoin = 'usdt_trc20';
    depositSendConfirmed = true;
    var remote = await postOxaInvoice({ token: tok || '', amount: Math.max(oxaMinUsd(), Number(amt) || 0), coin: 'usdt_trc20', confirmed: true });
    if (!remote || !remote.ok || !remote.address) return { ok: false, reason: String((remote && remote.reason) || t('cryptoErrPending')) };
    paintOxaInvoice(remote);
    startOxaPoll();
    return remote;
  }
  function openLatam(cc) {
    loadLatam().then(function (ok) {
      if (!ok || !D6.Latam) { confirmDeposit(); return; }
      D6.Latam.open({
        cc: cc,
        amount: 20,
        admin: latamAdmin(),
        invoice: latamInvoice,
        toast: toast,
        fallback: function () { confirmDeposit(); }
      });
    });
  }

  function onConfirmDepositClick() {
    if (depositPayMethod !== 'usdt') {
      var lcc = latamCountry();
      if (lcc) { depositSendConfirmed = true; openLatam(lcc); return; }
    }
    if (depositPayMethod === 'usdt') {
      depositSendConfirmed = true;
      metaTrack('InitiateCheckout', { value: oxaMinUsd(), currency: 'USD' });
      showCryptoInvoice(true);
      return;
    }
    depositSendConfirmed = true;
    // 2026-11-19 (propriétaire) : GeniusPay actif → sa page de paiement (Wave, Orange, MTN, Moov, carte) ;
    // sinon Maketou comme avant (2026-11-16).
    if (gpOn) { startGeniusDeposit('checkout'); return; }
    startMaketouDeposit();
  }
  var gpBusy = false;
  async function startGeniusDeposit(mode) {
    if (gpBusy || mkBusy || depositing) return;
    var u = user();
    if (!u || !requireAccount()) return;
    var amt = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    if (amt < 3) { showFieldError('depositAmt', t('m_minDeposit').replace('{n}', '3')); return; }
    metaTrack('InitiateCheckout', { value: amt, currency: 'USD' });
    var btn = $(mode === 'card' ? 'btnCardOnly' : 'btnConfirmDeposit'), old = btn ? btn.innerHTML : '';
    gpBusy = true;
    var leaving = false;
    if (btn) { btn.disabled = true; btn.classList.add('busy'); btn.textContent = t('m_openingPay'); }
    try {
      var tok = await ensureApiToken();
      if (!tok) { toast(t('sessionExpiredMsg'), 'info'); return; }
      var r = await D6.Api.post('geniuspayStart', { token: tok, amount: amt, mode: mode }, 30000);
      if (r && r.code === 'off') { gpOn = false; applyGpUi(); gpBusy = false; if (btn) { btn.disabled = false; btn.classList.remove('busy'); btn.innerHTML = old; } startMaketouDeposit(); return; }
      if (r && r.code === 'min') { showFieldError('depositAmt', t('m_minDeposit').replace('{n}', String(r.min || 3))); return; }
      if (!r || !r.ok || !/^https:\/\//i.test(String(r.url || ''))) { toast(String((r && r.reason) || t('momoOff')), 'err', 7000); return; }
      var ref = String(r.ref || '');
      try { sessionStorage.setItem('oro_dep_ref', ref); } catch (e1) { /* ignore */ }
      try { localStorage.setItem('oro_dep_ref', ref); } catch (e2) { /* ignore */ }
      depositRef = ref;
      depositApplied = false;
      leaving = true;
      window.location.href = String(r.url); // page ouverte EN PLEIN : l'application Wave peut s'ouvrir
    } catch (err) {
      console.error('OROLADO geniuspay', err);
      toast(t('sessionInvalid'), 'err');
    } finally {
      gpBusy = false;
      if (btn && !leaving) { btn.disabled = false; btn.classList.remove('busy'); btn.innerHTML = old; }
    }
  }
  var mkBusy = false;
  var MM_MIN = { fr: 'Le minimum pour le Mobile Money est de 3 $.', en: 'The minimum for Mobile Money is $3.', es: 'El mínimo para dinero móvil es 3 $.', pt: 'O mínimo para dinheiro móvel é 3 $.', ar: 'الحد الأدنى للدفع عبر الهاتف هو 3 $.', tr: 'Mobil para için en az 3 $.', vi: 'Tối thiểu cho ví điện thoại là 3 $.', id: 'Minimal uang seluler adalah 3 $.', ru: 'Минимум для мобильных денег — 3 $.', de: 'Mindestbetrag für Mobile Money: 3 $.', hi: 'मोबाइल मनी के लिए न्यूनतम 3 $ है।', zh: '移动支付最低 3 $。' };
  // 2026-12-24 (propriétaire : « Maketou paie en 4 jours, on le supprime complètement ») : plus AUCUN dépôt Maketou.
  // Ne jamais le rebrancher. Mobile Money → GeniusPay seulement ; s'il n'est pas disponible, le joueur réessaie.
  var mkNoLoop = 0;
  async function startMaketouDeposit() {
    if (Date.now() - mkNoLoop < 8000) { toast(t('momoOff'), 'err', 7000); return; }
    mkNoLoop = Date.now();
    gpAsked = 0;
    try { await refreshGpOn(); } catch (eR) { /* ignore */ }
    if (gpOn) { startGeniusDeposit('checkout'); return; }
    toast(t('momoOff'), 'err', 7000);
    return;
  }
  async function startMaketouDepositRetire() {
    if (mkBusy || depositing) return;
    var u = user();
    if (!u || !requireAccount()) return;
    var amt = D6.roundMoney(Number($('depositAmt') && $('depositAmt').value) || 0);
    // 2026-11-17 : Maketou n'accepte pas moins de 1 600 F → 3 $ minimum pour le Mobile Money
    if (amt < 1) { showFieldError('depositAmt', t('m_minDeposit').replace('{n}', '1')); return; }
    metaTrack('InitiateCheckout', { value: amt, currency: 'USD' });
    var btn = $('btnConfirmDeposit'), old = btn ? btn.innerHTML : '';
    mkBusy = true;
    if (btn) { btn.disabled = true; btn.classList.add('busy'); btn.textContent = t('m_openingPay'); }
    try {
      var tok = await ensureApiToken();
      if (!tok) { toast(t('sessionExpiredMsg'), 'info'); return; }
      depositOp = 'momo';
      var remote = await postDepositInitiate({ token: tok, amount: amt, operator: 'wave' });
      var url = resolveDepositCheckoutUrl((remote && (remote.checkout_url || remote.url)) || '');
      if (!remote || remote.ok === false || !url) {
        console.error('OROLADO maketou fail', remote);
        var why = String((remote && remote.reason) || '');
        if (remote && remote.code === 'disabled') why = t('momoOff');
        if (remote && remote.code === 'min') { why = (MM_MIN[String(document.documentElement.lang || 'fr').slice(0, 2)] || MM_MIN.en).replace('3', String(remote.min || 3)); showFieldError('depositAmt', why); return; }
        else if (/api|key|maketou|moneroo|redirect|http|\{/i.test(why)) why = t('momoOff'); // 2026-11-17 : jamais de message technique pour le joueur
        toast(why || t('momoOff'), 'err', 6000);
        return;
      }
      var ref = String(remote.ref || '');
      try { sessionStorage.setItem('oro_dep_ref', ref); } catch (e1) { /* ignore */ }
      try { localStorage.setItem('oro_dep_ref', ref); } catch (e2) { /* ignore */ }
      depositRef = ref;
      depositApplied = false;
      openPayFrame(url, ref);
    } catch (err) {
      console.error('OROLADO maketou', err);
      toast(t('sessionInvalid'), 'err');
    } finally {
      mkBusy = false;
      if (btn) { btn.disabled = false; btn.classList.remove('busy'); btn.innerHTML = old; }
    }
  }

  // opts.cardOnly (2026-11-12, propriétaire) : ligne « carte bancaire » — Flutterwave n'affiche que le paiement par carte.
  // 2026-11-28 (propriétaire : « Flutterwave, retire-le complètement ; on garde Maketou au cas où ») : plus aucun paiement
  // Flutterwave. Carte → GeniusPay ; GeniusPay coupé → Maketou.
  async function confirmDeposit(opts) {
    if (depositing) return;
    if (!user()) { toast(t('sessionExpiredMsg'), 'info'); return; }
    if (gpOn) { startGeniusDeposit(opts && opts.cardOnly ? 'card' : 'checkout'); return; }
    startMaketouDeposit();
  }

  // Paramètres qu'un opérateur peut renvoyer au retour du paiement.
  var TX_REF_KEYS = ['ref', 'reference', 'tx_id', 'txid', 'tx_ref', 'transaction_id', 'transactionId',
    'trx_id', 'order_id', 'orderId', 'sell_id', 'sellId', 'checkout_id', 'payment_id', 'invoice_id'];
  var TX_STATE_KEYS = ['status', 'payment', 'deposit', 'payment_status', 'state', 'result'];
  var lastSilentConfirm = 0;

  function readDepositReturn() {
    var q;
    try { q = new URLSearchParams(location.search); } catch (e) { return { ref: '', fromUrl: false, canceled: false }; }
    var ref = '';
    for (var i = 0; i < TX_REF_KEYS.length && !ref; i++) {
      var raw = q.get(TX_REF_KEYS[i]) || '';
      ref = String(raw).replace(/[^a-zA-Z0-9_\-]/g, '').slice(0, 80);
    }
    var state = '';
    for (var j = 0; j < TX_STATE_KEYS.length && !state; j++) state = String(q.get(TX_STATE_KEYS[j]) || '').toLowerCase();
    // Le backend reçoit les paramètres bruts : ils servent de preuve de retour
    // et sont tracés dans le journal Maketou.
    var params = {};
    q.forEach(function (v, k) { params[String(k).slice(0, 40)] = String(v).slice(0, 200); });
    var canceled = /cancel|abort|refus|declin/.test(state);
    var success = /success|paid|complete|approved|ok|^1$/.test(state);
    return { ref: ref, state: state, params: params, fromUrl: !!ref || success || canceled, canceled: canceled };
  }

  // Nettoie l'URL immédiatement : un rechargement ne rejoue pas la même requête.
  function scrubDepositUrl() {
    if (!history.replaceState) return;
    try {
      var q = new URLSearchParams(location.search);
      TX_REF_KEYS.concat(TX_STATE_KEYS).forEach(function (k) { q.delete(k); });
      var qs = q.toString();
      history.replaceState({}, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
    } catch (e) { /* ignore */ }
  }

  async function checkDepositReturn(force) {
    var info = readDepositReturn();
    var hadUrlParams = info.fromUrl;
    if (force) info.fromUrl = true;
    var ref = info.ref;
    try { if (!ref) ref = sessionStorage.getItem('oro_dep_ref') || localStorage.getItem('oro_dep_ref') || ''; } catch (e) { /* ignore */ }
    if (hadUrlParams) scrubDepositUrl();
    if (info.canceled) {
      try { sessionStorage.removeItem('oro_dep_ref'); } catch (e0) { /* ignore */ }
      try { localStorage.removeItem('oro_dep_ref'); } catch (e1) { /* ignore */ }
      stopDepositWatch();
      return;
    }
    if (depositApplied) return;
    // v2463 — sans référence de dépôt, rien à vérifier : avant, le serveur renvoyait alors N'IMPORTE QUEL ancien
    // dépôt payé (ou un cadeau) et l'écran affichait un faux « Recharge réussie ! ».
    if (!ref) return;
    if (hadUrlParams) depositReturn = { state: info.state, params: info.params };
    if (ref) {
      depositRef = ref;
      try { sessionStorage.setItem('oro_dep_ref', ref); } catch (e2) { /* ignore */ }
      try { localStorage.setItem('oro_dep_ref', ref); } catch (e3) { /* ignore */ }
    }
    if (info.fromUrl) {
      // v2624 (propriétaire) : retour de paiement SANS fenêtre ni message. Vérification en silence ; si le paiement
      // est confirmé, seule « Recharge réussie » s'affiche. Sinon la surveillance continue (5 min) et le serveur
      // rattrape le dépôt toutes les 2 min pendant 48 h.
      try {
        var tokR = await ensureApiToken();
        var remR = await postDepositConfirm({
          token: tokR || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
          ref: ref,
          returnStatus: (depositReturn && depositReturn.state) || '',
          returnParams: (depositReturn && depositReturn.params) || null
        });
        applyDepositPaid(remR);
      } catch (eR) { /* silencieux */ }
      if (!depositApplied && ref) startDepositWatch(ref);
      return;
    }
    var now = Date.now();
    if (now - lastSilentConfirm < 30000) return;
    lastSilentConfirm = now;
    var tok = await ensureApiToken();
    var remote = await postDepositConfirm({
      token: tok || (D6.Api && D6.Api.token ? D6.Api.token() : ''),
      ref: ref,
      returnStatus: (depositReturn && depositReturn.state) || '',
      returnParams: (depositReturn && depositReturn.params) || null
    });
    applyDepositPaid(remote);
  }

  function restoreSettleLedger() {
    var u = user();
    if (!u) return;
    try {
      var raw = sessionStorage.getItem('oro_ledger');
      if (!raw) return;
      var row = JSON.parse(raw);
      if (!row || row.uid !== u.id) return;
      var at = Number(row.at) || 0;
      if (!at || Date.now() - at > 86400000) return;
      lastSettleAt = at;
      lastSettleMode = row.mode || lastSettleMode;
    } catch (eRest) { /* ignore */ }
  }

  async function refreshRemoteVault() {
    var u = user();
    if (!u) return;
    if (D6.Api && D6.Api.token && D6.Api.token()) {
      var remote = await D6.Api.post('me', {});
      if (watchBan(remote)) return;
      if (!remote || !remote.ok || !user() || !remote.vault) return;
      var localDepBefore = Number(u.realDepositTotal) || 0;
      var incomingDep = Number(remote.user && remote.user.realDepositTotal) || 0;
      var newDeposit = incomingDep > localDepBefore + 0.009;
      try { if (newDeposit) setTimeout(function () { metaSendPend(true); }, 4000); else metaSendPend(false); } catch (eFbP) { /* ignore */ }
      if (newDeposit) {
        D6.holdDepositReal = true;
        setTimeout(function () { D6.holdDepositReal = false; }, 25000);
      }
      adoptWagerBook(remote);
      try { refreshWithdrawUi(); } catch (eWd) { /* ignore */ }
      var open = openRealStake();
      var localNow = D6.Store.realBalance ? Number(D6.Store.realBalance(user())) || 0 : 0;
      var remNow = Number(remote.vault.real);
      var depositRaise = newDeposit || (isFinite(remNow) && remNow > localNow + open + 0.009);
      // Pendant un trade : seul un vrai dépôt (hausse nette) peut passer.
      if (open > 0.009 && !depositRaise) return;
      if (tradeBalanceFrozen() && !depositRaise) return;
      if ((!open || depositRaise) && remote.vault.real != null) {
        D6.holdRemote = true;
        var zero2 = !open && !depositRaise && remNow <= 0.009 && localNow > 0.009 && serverZeroConfirmed(localNow); // 2026-12-09 : vrai 0 confirmé
        if (applyOfficialReal(remote.vault.real, { fromMe: true, allowRaise: true, force: !open || depositRaise, allowZero: zero2 })) { if (zero2) D6.zeroAt = Date.now(); updateBalance(false); }
        setTimeout(function () { D6.holdRemote = false; }, 25000);
      } else {
        applyQuietVault(remote);
      }
      if (user() && user().mode === 'demo' && remote.vault.demo != null && D6.Store.setBalanceMode) {
        var demo = Number(remote.vault.demo);
        var demoOpen = 0;
        try {
          var dlist = (D6.Engine && D6.Engine.getTrades) ? D6.Engine.getTrades('demo') : [];
          var di;
          for (di = 0; di < dlist.length; di++) demoOpen += Number(dlist[di] && dlist[di].stake) || 0;
        } catch (eD) { demoOpen = 0; }
        var uDemo = user();
        var localDemo = Number(D6.Store.demoBalance(uDemo)) || 0;
        var demoFresh = !(Number(uDemo && uDemo.demoTrades) > 0) && localDemo <= 0.009;
        var demoBusy = demoOpen > 0 || !!D6.holdRemote || !!D6.holdPull
          || (lastSettleMode === 'demo' && lastSettleAt && Date.now() - lastSettleAt < 30000);
        if (!demoBusy && demoFresh && isFinite(demo) && demo > 0.009) {
          D6.holdPull = true;
          D6.Store.setBalanceMode(uDemo, 'demo', demo);
          D6.holdPull = false;
          updateBalance(false);
        }
      }
      return;
    }
    if (D6.Supabase && D6.Supabase.pullVault) {
      await D6.Supabase.pullVault();
      updateBalance(false);
    }
  }

  function realWithdrawBalance(u) {
    if (!u) return 0;
    var local = D6.Store.realBalance ? Number(D6.Store.realBalance(u)) : 0;
    if (!isFinite(local) || local < 0) local = 0;
    return local;
  }

  function refreshWithdrawUi() {
    var u = user();
    var gate = wagerStatus(u);
    if (lastServerWager && isFinite(Number(lastServerWager.required))) {
      if (Number(lastServerWager.done) > gate.done) gate.done = Number(lastServerWager.done);
      if (Number(lastServerWager.required) > 0) {
        gate.required = Number(lastServerWager.required);
        gate.left = Math.max(0, D6.roundMoney(gate.required - gate.done));
        gate.pct = gate.required > 0 ? Math.min(100, Math.round((gate.done / gate.required) * 100)) : 100;
      }
      var hasSlices = Array.isArray(lastServerWager.slices) && lastServerWager.slices.length;
      if (!hasSlices && isFinite(lastServerWager.free) && isFinite(lastServerWager.locked)) {
        gate.locked = Number(lastServerWager.locked);
        gate.free = Number(lastServerWager.free);
        gate.canWithdraw = gate.free > 0.009;
      }
    }
    var shown = gate.free != null ? gate.free : realWithdrawBalance(u);
    if ($('wdBalanceAmt')) $('wdBalanceAmt').textContent = D6.fmtFCFA(shown);
    else if ($('wdBalanceLabel')) $('wdBalanceLabel').textContent = 'Solde retirable\n' + D6.fmtFCFA(shown);
    var box = $('wdWagerBox');
    var fill = $('wdWagerFill');
    var txt = $('wdWagerText');
    var btn = $('btnSendWithdraw');
    if (box) {
      if (!(gate.locked > 0.009)) {
        box.classList.add('hidden');
        if (btn) btn.disabled = false;
      } else {
        box.classList.remove('hidden');
        if (fill) fill.style.width = String(gate.pct) + '%';
        if (txt) txt.textContent = L(gate.msg);
        if (btn) btn.disabled = !(gate.canWithdraw);
      }
    }
  }

  var wdOtpPending = false;
  var wdOtpTimer = null;
  var wdOtpLeft = 0;
  var WD_CRYPTO = { usdt: 1, btc: 1, eth: 1, trx: 1, sol: 1, ltc: 1, doge: 1, usdc: 1, ada: 1, avax: 1, matic: 1 };
  // 2026-11-10 (propriétaire : « vérifie les adresses des retraits crypto ») : réseau choisi + adresse au bon format
  // (même règle que le serveur, orolado_wd_crypto_check) — un mauvais réseau ou une faute de frappe = argent perdu.
  var WD_NETS = { usdt: ['TRC20'], usdc: ['SOL'], btc: ['BTC'], eth: ['ERC20'], trx: ['TRC20'], sol: ['SOL'], ltc: ['LTC'], doge: ['DOGE'], ada: ['ADA'], avax: ['AVAXC'], matic: ['POLYGON'], bnb: ['BEP20'] };
  var WD_NET_NAME = { TRC20: 'TRC20 (Tron)', BEP20: 'BEP20 (BNB Smart Chain)', ERC20: 'ERC20 (Ethereum)', SOL: 'Solana', BTC: 'Bitcoin', LTC: 'Litecoin', DOGE: 'Dogecoin', ADA: 'Cardano', AVAXC: 'Avalanche C-Chain', POLYGON: 'Polygon' };
  function wdAddrOk(net, a) {
    var b = '[1-9A-HJ-NP-Za-km-z]';
    if (net === 'TRC20') return new RegExp('^T' + b + '{33}$').test(a);
    if (net === 'BEP20' || net === 'ERC20' || net === 'POLYGON' || net === 'AVAXC') return /^0x[0-9a-fA-F]{40}$/.test(a);
    if (net === 'SOL') return new RegExp('^' + b + '{32,44}$').test(a) && a.charAt(0) !== 'T';
    if (net === 'BTC') return new RegExp('^(bc1[02-9ac-hj-np-z]{11,71}|[13]' + b + '{25,34})$').test(/^bc1/i.test(a) ? a.toLowerCase() : a);
    if (net === 'LTC') return new RegExp('^(ltc1[02-9ac-hj-np-z]{11,71}|[LM3]' + b + '{26,33})$').test(/^ltc1/i.test(a) ? a.toLowerCase() : a);
    if (net === 'DOGE') return new RegExp('^[DA9]' + b + '{25,34}$').test(a);
    if (net === 'ADA') return new RegExp('^(addr1[0-9a-z]{50,120}|Ae2' + b + '{50,120}|DdzFF' + b + '{50,120})$').test(a);
    return false;
  }
  function wdNetSync(method) {
    var sel = $('wdNet'), lab = $('wdNetLabel'), nets = WD_NETS[method] || [];
    if (!sel) return;
    var multi = nets.length > 1;
    sel.classList.toggle('hidden', !multi); if (lab) lab.classList.toggle('hidden', !multi);
    if (!multi) { sel.innerHTML = ''; return; }
    if (sel.getAttribute('data-for') !== method) {
      sel.setAttribute('data-for', method);
      sel.innerHTML = '<option value="">' + t('wdNetPick') + '</option>' + nets.map(function (n) { return '<option value="' + n + '">' + WD_NET_NAME[n] + '</option>'; }).join('');
    }
  }
  // Réseau deviné tout seul quand c'est sûr (adresse T… = Tron) ; une adresse 0x… peut être BEP20 ou ERC20 → le joueur choisit.
  document.addEventListener('input', function (e) {
    if (!e.target || e.target.id !== 'wdDestination') return;
    var sel = $('wdNet'); if (!sel || sel.classList.contains('hidden') || sel.value) return;
    var a = String(e.target.value || '').trim(), m = ($('wdMethod') && $('wdMethod').value) || '';
    if (/^T[1-9A-HJ-NP-Za-km-z]{33}$/.test(a) && (WD_NETS[m] || []).indexOf('TRC20') >= 0) sel.value = 'TRC20';
  });
  var WD_MOBILE = {
    opay: 1, palmpay: 1, wave: 1, orange: 1, mtn: 1, mpesa: 1, moov: 1, airtel: 1,
    tmoney: 1, celtiis: 1, vodafone: 1, mynita: 1,
    nequi: 1, gcash: 1, stcpay: 1, papara: 1, mercadopago: 1
  };
  // v2619 (propriétaire) — transferts par numéro : le numéro suffit, aucun nom demandé (un nom faux ne bloque pas
  // l'envoi). Seuls OPay et PalmPay gardent la case « Nom » : chez eux, un nom faux bloque le paiement.
  var WD_NO_NAME = {};
  Object.keys(WD_MOBILE).forEach(function (k) { if (k !== 'opay' && k !== 'palmpay') WD_NO_NAME[k] = 1; });
  var WD_EMAIL = { paypal: 1, skrill: 1, neteller: 1 };
  var WD_NAMES = {
    usdt: 'USDT TRC-20', trx: 'TRX', sol: 'SOL', bnb: 'Binance Pay', btc: 'BTC', eth: 'ETH',
    ltc: 'LTC', doge: 'DOGE', usdc: 'USDC', ada: 'ADA', avax: 'AVAX', matic: 'POL (MATIC)',
    opay: 'OPay', palmpay: 'PalmPay', wave: 'Wave', orange: 'Orange', mtn: 'MTN',
    mpesa: 'M-Pesa', moov: 'Moov', airtel: 'Airtel', pix: 'PIX', mercadopago: 'Mercado Pago',
    tmoney: 'T-Money', celtiis: 'Celtiis', vodafone: 'Vodafone', mynita: 'MyNita',
    nequi: 'Nequi', gcash: 'GCash', upi: 'UPI', stcpay: 'STC Pay', picpay: 'PicPay', papara: 'Papara',
    paypal: 'PayPal', skrill: 'Skrill', neteller: 'Neteller', payeer: 'Payeer', perfectmoney: 'Perfect Money',
    card: 'Carte bancaire', bank: 'Virement bancaire', revolut: 'Revolut'
  };
  var WD_DIAL_LOCK = {
    stcpay: '+966', nequi: '+57', opay: '+234', palmpay: '+234',
    picpay: '+55', papara: '+90', gcash: '+63'
  };
  var WD_DIAL_AFRICA = {
    wave: ['+225', '+221', '+223', '+226', '+227'],
    orange: ['+225', '+221', '+223', '+226', '+227', '+237', '+243'], // 2026-12-06 (propriétaire) : Orange Money RD Congo (+243) ajouté
    mtn: ['+234', '+233', '+225', '+256', '+250', '+27', '+241', '+242', '+243', '+227', '+229', '+237'],
    moov: ['+225', '+221', '+223', '+226', '+227', '+228'],
    airtel: ['+254', '+256', '+255', '+250', '+243', '+227', '+242'], // 2026-12-06 (propriétaire) : Airtel Congo-Brazzaville (+242) ajouté (MTN l'avait déjà)
    mpesa: ['+254', '+255', '+243', '+27', '+233', '+20', '+227'],
    // v2619 (propriétaire) : T-Money = Togo, Celtiis = Bénin, MyNita = Niger, Vodafone = Ghana / RD Congo (Vodacom).
    tmoney: ['+228'],
    celtiis: ['+229'],
    mynita: ['+227'],
    vodafone: ['+233', '+243']
  };
  /* Mercado Pago : uniquement les pays où le service existe vraiment. */
  var WD_MPAGO_COUNTRIES = [
    { code: '+54', flag: '\uD83C\uDDE6\uD83C\uDDF7', name: 'Argentine' },
    { code: '+55', flag: '\uD83C\uDDE7\uD83C\uDDF7', name: 'Br\u00e9sil' },
    { code: '+52', flag: '\uD83C\uDDF2\uD83C\uDDFD', name: 'Mexique' },
    { code: '+56', flag: '\uD83C\uDDE8\uD83C\uDDF1', name: 'Chili' },
    { code: '+57', flag: '\uD83C\uDDE8\uD83C\uDDF4', name: 'Colombie' },
    { code: '+598', flag: '\uD83C\uDDFA\uD83C\uDDFE', name: 'Uruguay' }
  ];
  var WD_DIAL_DEFAULT = {
    wave: '+225', // 2026-12-06 (propriétaire) : Wave par défaut sur la Côte d'Ivoire (la majorité des joueurs ; beaucoup oubliaient de changer depuis le Sénégal)
    orange: '+225', // 2026-12-06 (propriétaire) : Orange par défaut sur la Côte d'Ivoire (plus gros marché Orange Money + la majorité des joueurs)
    mtn: '+229',
    moov: '+228',
    mercadopago: '+54'
  };

  function showWithdrawStep(step) {
    setHidden($('wdStepGrid'), step !== 'grid');
    setHidden($('wdStepForm'), step !== 'form');
    setHidden($('btnWdBack'), step !== 'form');
    var wdBox = document.querySelector('#withdrawModal .withdraw-box');
    if (wdBox) wdBox.classList.toggle('is-wd-form', step === 'form');
    setHidden($('closeWithdraw'), step === 'form');
    fitWdForm();
  }

  // v2928 — le formulaire de retrait tient toujours dans l'écran : s'il dépasse (Virement : 4 champs,
  // petit iPhone), il est réduit juste ce qu'il faut ; le bouton « Confirmer » n'est jamais coupé.
  var wdFitObs = null;
  function fitWdForm() {
    var form = $('wdStepForm');
    var box = document.querySelector('#withdrawModal .withdraw-box');
    if (!form || !box) return;
    if (!wdFitObs && typeof MutationObserver === 'function') {
      wdFitObs = new MutationObserver(function () { fitWdForm(); });
      wdFitObs.observe(form, { attributes: true, attributeFilter: ['class'], subtree: true });
      if ($('withdrawModal')) wdFitObs.observe($('withdrawModal'), { attributes: true, attributeFilter: ['class'] });
      window.addEventListener('resize', function () { fitWdForm(); });
    }
    // v2931 — même chose pour la grille des moyens (logos) : tout s'affiche sans défiler, sur tous les téléphones
    var fit = function (el, last) {
      if (!el) return;
      el.style.zoom = '';
      if (el.classList.contains('hidden') || !last) return;
      var br = box.getBoundingClientRect();
      if (!(br.height > 0)) return;
      // bas utile = bas de la boîte moins sa marge intérieure (barre d'accueil iPhone), jamais sous l'écran
      var padB = parseFloat(getComputedStyle(box).paddingBottom) || 0;
      var limit = Math.min(br.bottom - padB, window.innerHeight || br.bottom) - 6;
      var over = last.getBoundingClientRect().bottom - limit;
      var h = el.getBoundingClientRect().height;
      if (over > 1 && h > 0) {
        var z = Math.max(0.6, (h - over - 4) / h);
        el.style.zoom = String(Math.round(z * 1000) / 1000);
      }
    };
    var run = function () {
      fit(form, $('btnSendWithdraw'));
      var grid = $('wdStepGrid');
      // 2026-12-13 (règle « tout tient ») : réseau sous le nom (« Ethereum (ERC20) ») sur UNE ligne, même taille sur toute la rangée,
      // réduit juste ce qu'il faut sur les petits téléphones (le « … » seulement en dernier recours).
      try {
        var sm = grid ? grid.querySelectorAll('#wdCryptoGrid .wd-nm small') : [];
        var rows = {};
        for (var si = 0; si < sm.length; si++) { sm[si].style.fontSize = ''; }
        for (var sj = 0; sj < sm.length; sj++) {
          var e = sm[sj], top = Math.round(e.getBoundingClientRect().top / 8);
          var r0 = rows[top] || (rows[top] = { k: 1, els: [] });
          r0.els.push(e);
          if (e.clientWidth > 0 && e.scrollWidth > e.clientWidth) r0.k = Math.min(r0.k, e.clientWidth / e.scrollWidth);
        }
        Object.keys(rows).forEach(function (rk) {
          var rw = rows[rk]; if (!(rw.k < 1)) return;
          var fs0 = parseFloat(getComputedStyle(rw.els[0]).fontSize) || 10, fs = Math.max(6.5, Math.floor(fs0 * rw.k * 10) / 10);
          rw.els.forEach(function (x) { x.style.fontSize = fs + 'px'; });
        });
      } catch (eSm) { /* ignore */ }
      var cards = grid ? grid.querySelectorAll('.wd-card') : [];
      fit(grid, cards.length ? cards[cards.length - 1] : null);
    };
    if (window.requestAnimationFrame) requestAnimationFrame(run); else run();
    setTimeout(run, 120);
    setTimeout(run, 420);
  }

  // v2934 — Profil : si le contenu dépasse la hauteur du téléphone, il est réduit juste ce qu'il faut (au plus 28 %, petit iPhone)
  // pour que tout le menu se voie, jusqu'à « Déconnecter mes autres appareils » et « Se déconnecter ».
  var profFitObs = null;
  // v2957 (propriétaire) : l'ID public et l'e-mail s'affichent EN ENTIER dans leur ligne ; trop long → le texte
  // rapetisse juste ce qu'il faut (comme les montants), jusqu'à 9 px ; au-delà seulement, « … ».
  function fitProfIds() {
    ['profEmail', 'profPublicId'].forEach(function (id) {
      var el = $(id);
      if (!el || !el.offsetParent) return;
      el.style.removeProperty('font-size');
      el.classList.remove('fit-on');
      var base = parseFloat(getComputedStyle(el).fontSize) || 14;
      var size = base;
      while (el.scrollWidth > el.clientWidth + 0.5 && size > 9) {
        size -= 0.5;
        el.style.setProperty('font-size', size + 'px', 'important');
      }
      if (size < base && el.scrollWidth <= el.clientWidth + 0.5) el.classList.add('fit-on');
    });
  }
  function fitProfileDrawer() {
    var d = $('drawerProfile');
    if (!d) return;
    var parts = Array.prototype.filter.call(d.children, function (el) { return !el.classList.contains('drawer-head'); });
    if (!profFitObs && typeof MutationObserver === 'function') {
      profFitObs = new MutationObserver(function () { fitProfileDrawer(); });
      profFitObs.observe(d, { attributes: true, attributeFilter: ['class'] });
      window.addEventListener('resize', function () { fitProfileDrawer(); });
      // 2026-11-15 (propriétaire, appli iPhone : « Se déconnecter » caché sous le bas) : le bouton « Dashboard Admin », l'adresse du
      // portefeuille ou le solde arrivent APRÈS l'ajustement et rallongeaient la liste → on réajuste dès qu'une partie change de taille.
      if (typeof ResizeObserver === 'function') {
        var rzT = 0, rzBusy = false;
        var ro = new ResizeObserver(function () {
          if (rzBusy || !d.classList.contains('on')) return;
          clearTimeout(rzT);
          rzT = setTimeout(function () {
            if (d.scrollHeight <= d.clientHeight + 1 && !d.__fitDirty) return;
            rzBusy = true; d.__fitDirty = false;
            try { fitProfileDrawer(); } catch (eF) { /* ignore */ }
            setTimeout(function () { rzBusy = false; }, 120);
          }, 120);
        });
        Array.prototype.forEach.call(d.querySelectorAll('.prof-head, .wallet-card, .drawer-admin, .drawer-nav'), function (el) { try { ro.observe(el); } catch (eO) { /* ignore */ } });
        var ad2 = $('btnAdmin2');
        if (ad2 && typeof MutationObserver === 'function') new MutationObserver(function () { d.__fitDirty = true; }).observe(ad2, { attributes: true, attributeFilter: ['class', 'style', 'hidden'] });
      }
    }
    // v2940 — on cherche la plus grande taille qui tient (mesure réelle, marche aussi sur les vieux Chrome Android),
    // puis la place qui reste en bas est donnée aux lignes du menu (Historique, Retirer, …) : plus de vide en bas.
    var items = d.querySelectorAll('.drawer-nav .drawer-item');
    var run = function () {
      parts.forEach(function (el) { el.style.zoom = ''; });
      Array.prototype.forEach.call(d.querySelectorAll('.drawer-nav .drawer-item, #profWalletCard .wallet-tab, #btnExpressCrypto, #profWalletCard .wallet-addr-row, #profWalletBal'), function (el) { el.style.removeProperty('min-height'); });
      var lgl = d.querySelector('.drawer-legal'); if (lgl) lgl.classList.remove('prof-tight');
      var nv0 = d.querySelector('.drawer-nav'); if (nv0) nv0.style.removeProperty('flex');
      if (!d.classList.contains('on')) return;
      // v2944 — mesure par la position réelle du bas du contenu (fiable aussi sur les Chrome Android) :
      // « free » = place vide sous la dernière ligne
      var last = parts[parts.length - 1];
      var padB = parseFloat(getComputedStyle(d).paddingBottom) || 0;
      var freeNow = function () {
        if (!last) return 0;
        return d.clientHeight - padB - (last.getBoundingClientRect().bottom - d.getBoundingClientRect().top + d.scrollTop);
      };
      var fits = function () { return freeNow() >= -2 && d.scrollHeight - d.clientHeight <= 1; };
      // la photo garde sa vraie taille (104 px) même quand le reste est réduit
      var av = $('profAvatar');
      // très petit écran (iPhone SE) : 84 px ; Android : 88 px (propriétaire : « un tout petit peu moins gros ») ; sinon 104 px
      var avT = d.clientHeight < 600 ? 84 : (document.documentElement.classList.contains('is-android') ? 88 : 104);
      var curZ = 1;
      var setZ = function (z) {
        curZ = z;
        parts.forEach(function (el) { el.style.zoom = z >= 1 ? '' : String(z); });
        if (av) ['width', 'height', 'min-width'].forEach(function (k) {
          if (z >= 1) av.style.removeProperty(k); else av.style.setProperty(k, Math.round(avT / z) + 'px', 'important');
        });
      };
      setZ(1);
      // 2026-12-29 (propriétaire) : 7 lignes → 5. La place libérée est partagée en 3 : 1/3 pour « Retirer des fonds »,
      // 2/3 partagés entre les autres lignes du menu (elles étaient « très maigres »). « Se déconnecter » ne change pas.
      (function () {
        var its = [].filter.call(items, function (el) { return el.id !== 'btnLogout' && el.offsetParent; });
        if (its.length < 3) return;
        var hs = its.map(function (el) { return el.getBoundingClientRect().height; });
        var row = hs.reduce(function (a, b) { return a + b; }, 0) / hs.length;
        var others = its.length - 1, freed = Math.max(0, 6 - its.length) * row; // avant : 6 lignes (sans « Se déconnecter »)
        its.forEach(function (el, i) {
          var add = el.id === 'btnWithdraw' ? freed * 0.4 : (freed * 0.6) / others; // Retirer reste le plus haut
          el.style.setProperty('min-height', Math.round(hs[i] + add) + 'px', 'important');
        });
      })();
      // 2026-10-23 : la photo est maintenant un vrai rond (avant, sur Android, un ovale moitié moins haut) ; si même la plus
      // petite taille ne tient pas (iPhone SE), la photo rapetisse un peu (jamais sous 64 px) : jamais de défilement.
      for (var tries = 0; tries < 4 && !fits(); tries++) {
        if (tries) { avT = Math.max(56, avT - 9); setZ(1); if (fits()) break; }
        var lo = 0.5, hi = 1; // 2026-11-15 : 0,5 (avant 0,66) — le Profil ne défile JAMAIS : il se réduit jusqu'à tout montrer
        for (var k = 0; k < 8; k++) {
          var mid = (lo + hi) / 2;
          setZ(mid);
          if (fits()) lo = mid; else hi = mid;
        }
        setZ(Math.round(lo * 1000) / 1000);
        if (avT <= 56) break;
      }
      // v2952 (propriétaire) : on garde la taille trouvée, puis on récupère le petit vide sous « Se déconnecter »
      // (marge de la ligne ©) et on le donne seulement à certaines cases, avec un poids :
      //  iPhone  : Recharger (surtout), case de l'adresse, solde ;  Android : case de l'adresse et Retirer des fonds (surtout), solde.
      var legal = d.querySelector('.drawer-legal');
      if (legal) legal.classList.add('prof-tight'); // sur la ligne © (pas sur le tiroir : l'observateur des classes du tiroir relancerait l'ajustement)
      var wal = $('profWalletCard');
      var isAnd = document.documentElement.classList.contains('is-android');
      var targets = [];
      var pushT = function (el, wgt) { if (el) targets.push([el, wgt]); };
      if (isAnd) {
        pushT(wal && wal.querySelector('.wallet-addr-row'), 2); pushT($('btnWithdraw'), 2); pushT($('profWalletBal'), 1);
      } else {
        // 2026-11-03 (propriétaire) : sur iPhone, Recharger un peu moins haut, la place va au SOLDE DISPONIBLE (montant plus grand)
        if (document.documentElement.classList.contains('is-ios')) { pushT($('profWalletBal'), 3); pushT(wal && wal.querySelector('.wallet-addr-row'), 2); pushT($('btnExpressCrypto'), 1); }
        else { pushT($('btnExpressCrypto'), 3); pushT(wal && wal.querySelector('.wallet-addr-row'), 2); pushT($('profWalletBal'), 1); }
      }
      // le menu (drawer-nav) s'étire pour remplir : la vraie place libre est le vide sous « Se déconnecter »
      var navEl = d.querySelector('.drawer-nav'), loEl = $('btnLogout');
      var navGap = function () {
        if (!navEl || !loEl) return 0;
        return navEl.getBoundingClientRect().bottom - loEl.getBoundingClientRect().bottom - 2;
      };
      // le menu ne s'étire plus tout seul (sinon il avale la place) : on la mesure sous la ligne ©
      if (navEl) navEl.style.setProperty('flex', '0 0 auto', 'important');
      var free = Math.max(freeNow(), navGap());
      if (targets.length && free > 4) {
        var wSum = targets.reduce(function (s2, tw) { return s2 + tw[1]; }, 0);
        var base = targets.map(function (tw) { return tw[0].getBoundingClientRect().height / curZ; });
        var apply = function (k) {
          targets.forEach(function (tw, i) {
            var add = Math.floor((free - 3) / curZ * tw[1] / wSum * k);
            if (add > 0) tw[0].style.setProperty('min-height', Math.round(base[i] + Math.min(add, 26)) + 'px', 'important');
            else tw[0].style.removeProperty('min-height');
          });
        };
        var k = 1;
        while (k > 0.1) { apply(k); if (fits() && navGap() >= -1) break; k = k / 2; }
        if (!(k > 0.1)) apply(0);
      }
    };
    // 2026-12-16 (propriétaire) : APPLICATION ANDROID SEULEMENT (écran d'accueil) : Recharger un peu moins haut, le solde
    // prend la plus grande taille qui tient sur une ligne (il était minuscule). Le site dans Chrome ne change pas.
    var andApp = function () {
      var de = document.documentElement;
      var on = de.classList.contains('is-android') && !!(window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
      de.classList.toggle('and-app', on);
      var b = $('profWalletBal');
      if (!on || !b || !d.classList.contains('on')) return;
      b.style.removeProperty('font-size');
      var w = b.clientWidth; if (!w) return;
      b.style.setProperty('white-space', 'nowrap', 'important');
      var f = 30; b.style.setProperty('font-size', f + 'px', 'important');
      while (f > 16 && b.scrollWidth > w + 0.5) { f -= 1; b.style.setProperty('font-size', f + 'px', 'important'); }
    };
    var run2 = function () { andApp(); run(); fitProfIds(); };
    if (window.requestAnimationFrame) requestAnimationFrame(run2); else run2();
    setTimeout(run2, 200);
  }

  function updateWithdrawMinHint() {
    var min = minWithdraw();
    if ($('wdMinHint')) $('wdMinHint').textContent = formatWdMin(min);
    if ($('withdrawAmt')) {
      $('withdrawAmt').min = String(min);
      $('withdrawAmt').placeholder = String(min);
    }
    if ($('wdSelectedLabel')) {
      // v2443 — le moyen choisi s'affiche avec son logo (copie de l'icône de sa case).
      var selLab = $('wdSelectedLabel');
      selLab.textContent = '';
      selLab.setAttribute('data-wd', selectedOp || '');
      try {
        var selCard = document.querySelector('#withdrawModal .wd-card[data-wd="' + selectedOp + '"]');
        if (selCard && selCard.firstElementChild) {
          var selIco = document.createElement('span');
          selIco.className = 'wd-sel-ico ' + selCard.className.replace(/\bwd-card\b|\bon\b|\bact\w*\b/g, '');
          selIco.appendChild(selCard.firstElementChild.cloneNode(true));
          selLab.appendChild(selIco);
        }
      } catch (eSel) { /* ignore */ }
      var selTxt = document.createElement('span');
      selTxt.className = 'wd-sel-name';
      selTxt.textContent = WD_NAMES[selectedOp] || selectedOp || '';
      selLab.appendChild(selTxt);
    }
  }

  // 2026-10-20 : nom du pays dans la langue du joueur (les listes de js/config.js sont en français) ;
  // le code ISO vient du drapeau, le nom du navigateur (Intl.DisplayNames). Français ou navigateur ancien : nom d'origine.
  var ccNameCache = {};
  function ccLabel(c) {
    try {
      var lg = (D6.I18N && D6.I18N.lang) || 'en';
      if (!c || lg === 'fr' || /\//.test(String(c.name || '')) || typeof Intl === 'undefined' || !Intl.DisplayNames) return c ? c.name : '';
      var m = String(c.flag || '').match(/\uD83C[\uDDE6-\uDDFF]/g);
      if (!m || m.length !== 2) return c.name;
      var iso = String.fromCharCode(65 + m[0].charCodeAt(1) - 0xDDE6, 65 + m[1].charCodeAt(1) - 0xDDE6);
      if (!ccNameCache[lg]) ccNameCache[lg] = new Intl.DisplayNames([lg], { type: 'region' });
      var nm = ccNameCache[lg].of(iso);
      return nm && nm !== iso ? nm : c.name;
    } catch (eCc) {
      return c ? c.name : '';
    }
  }

  function fillWdDial(method) {
    var sel = $('wdDial');
    var fixed = $('wdDialFixed');
    if (!sel) return;
    var lock = WD_DIAL_LOCK[method];
    var africa = WD_DIAL_AFRICA[method];
    var allowed = null;
    var list;
    if (method === 'mercadopago') {
      list = WD_MPAGO_COUNTRIES;
    } else {
      if (lock) allowed = [lock];
      else if (africa) allowed = africa;
      var codes = (D6.CONFIG && D6.CONFIG.COUNTRY_CODES) || [];
      list = allowed ? codes.filter(function (c) { return allowed.indexOf(c.code) >= 0; }) : codes;
      if (!list.length) list = codes;
    }
    sel.innerHTML = list.map(function (c) {
      return '<option value="' + c.code + '">' + c.flag + ' ' + c.code + ' · ' + ccLabel(c) + '</option>';
    }).join('');
    if (lock) sel.value = lock;
    else if (WD_DIAL_DEFAULT[method]) sel.value = WD_DIAL_DEFAULT[method];
    else if (!africa && method !== 'mercadopago') sel.value = '+1';
    sel.disabled = !!lock;
    if (method === 'opay') {
      sel.classList.add('hidden');
      sel.disabled = true;
      sel.value = '+234';
      if (fixed) {
        fixed.classList.remove('hidden');
        fixed.textContent = '🇳🇬 +234';
      }
    } else {
      sel.classList.remove('hidden');
      if (fixed) fixed.classList.add('hidden');
    }
  }

  function fillWdBankCountry() {
    var sel = $('wdBankCountry');
    if (!sel) return;
    var list = (D6.CONFIG && D6.CONFIG.WD_BANK_COUNTRIES) || [];
    if (!list.length) {
      list = [{ flag: '\uD83C\uDDFA\uD83C\uDDF8', name: '\u00c9tats-Unis (USA)' }];
    }
    var current = sel.value;
    sel.innerHTML = list.map(function (c) {
      return '<option value="' + c.name + '">' + c.flag + ' ' + ccLabel(c) + '</option>';
    }).join('');
    var usa = list[0] && list[0].name;
    if (current && list.some(function (c) { return c.name === current; })) sel.value = current;
    else sel.value = usa;
  }

  function setWithdrawMethod(op) {
    selectedOp = op || 'usdt';
    if ($('wdMethod')) $('wdMethod').value = selectedOp;
    document.querySelectorAll('.wd-card').forEach(function (el) {
      el.classList.toggle('on', el.getAttribute('data-wd') === selectedOp);
    });
    syncWithdrawDestUi();
    updateWithdrawMinHint();
    showWithdrawStep('form');
  }

  function syncWithdrawDestUi() {
    var method = ($('wdMethod') && $('wdMethod').value) || selectedOp || 'usdt';
    var label = $('wdDestLabel');
    var input = $('wdDestination');
    var destField = $('wdDestField');
    var mobileFields = $('wdMobileFields');
    var cardFields = $('wdCardFields');
    var bankFields = $('wdBankFields');
    var help = $('wdDestHelp');
    var isCrypto = !!WD_CRYPTO[method];
    wdNetSync(isCrypto ? method : '');
    var isMobile = !!WD_MOBILE[method];
    var isCard = method === 'card';
    var isBank = method === 'bank';
    var u = user();
    if (mobileFields) mobileFields.classList.toggle('hidden', !isMobile);
    if (cardFields) cardFields.classList.toggle('hidden', !isCard);
    if (bankFields) bankFields.classList.toggle('hidden', !isBank);
    if (destField) destField.classList.toggle('hidden', isMobile || isCard || isBank);
    if (method === 'revolut' || method === 'upi') {
      if (mobileFields) mobileFields.classList.add('hidden');
      if (destField) destField.classList.remove('hidden');
    }
    if (isMobile) {
      fillWdDial(method);
      var phoneLab = $('wdPhoneLabel');
      var phone = $('wdPhone');
      if (help) { help.textContent = ''; help.classList.add('hidden'); }
      if (phoneLab) { phoneLab.setAttribute('data-i18n', 'wdPhone'); phoneLab.textContent = t('wdPhone'); }
      if (phone) {
        phone.placeholder = 'Ex: 0700000000';
        phone.setAttribute('maxlength', '20');
        phone.setAttribute('inputmode', 'tel');
      }
      // v2619 (propriétaire) : le Mobile Money africain ne demande que le numéro → pas de case « Nom ».
      // OPay, PalmPay… gardent la case « Nom », vide : le joueur écrit le vrai nom du compte (avant, elle était
      // pré-remplie avec le nom du profil et l'admin ne recevait jamais le nom du compte).
      if ($('wdNameBox')) $('wdNameBox').classList.toggle('hidden', !!WD_NO_NAME[method]);
      return;
    }
    if (isCard) {
      if (help) { help.textContent = ''; help.classList.add('hidden'); }
      // v2620 (propriétaire) : case vide, le joueur écrit lui-même le nom du titulaire (avant : nom du profil, ex. « Invité »).
      return;
    }
    if (isBank) {
      if (help) { help.textContent = ''; help.classList.add('hidden'); }
      fillWdBankCountry();
      // v2620 (propriétaire) : « Nom du titulaire » vide, le joueur l'écrit lui-même (avant : nom du profil, ex. « Invité »).
      return;
    }
    if (!label || !input) return;
    if (help) { help.textContent = ''; help.classList.add('hidden'); }
    if (method === 'btc') {
      label.setAttribute('data-i18n', 'wdBtcAddr');
      label.textContent = t('wdBtcAddr');
      input.placeholder = 'Ex: bc1q...';
      input.type = 'text';
    } else if (isCrypto) {
      label.setAttribute('data-i18n', 'wdWallet');
      label.textContent = t('wdWallet');
      input.placeholder = t('m_addrPh');
      input.type = 'text';
    } else if (method === 'bnb') {
      label.setAttribute('data-i18n', 'wdBinanceId');
      label.textContent = t('wdBinanceId');
      input.placeholder = 'Ex: 284719302';
      input.type = 'text';
    } else if (method === 'perfectmoney') {
      label.setAttribute('data-i18n', 'wdPmAccount');
      label.textContent = t('wdPmAccount');
      input.placeholder = 'Ex: U12345678';
      input.type = 'text';
    } else if (method === 'payeer') {
      label.setAttribute('data-i18n', 'wdPayeerAccount');
      label.textContent = t('wdPayeerAccount');
      input.placeholder = 'Ex: P10000000';
      input.type = 'text';
    } else if (method === 'revolut') {
      label.setAttribute('data-i18n', 'wdRevolutId');
      label.textContent = t('wdRevolutId');
      input.placeholder = 'Ex: @user';
      input.type = 'text';
    } else if (WD_EMAIL[method]) {
      label.setAttribute('data-i18n', 'wdEmailAccount');
      label.textContent = t('wdEmailAccount');
      input.placeholder = t('idPh');
      input.type = 'email';
    } else if (method === 'pix' || method === 'picpay') {
      label.setAttribute('data-i18n', 'wdPix');
      label.textContent = t('wdPix');
      input.placeholder = 'Ex: 000.000.000-00';
      input.type = 'text';
    } else if (method === 'upi') {
      label.setAttribute('data-i18n', 'wdUpiId');
      label.textContent = t('wdUpiId');
      input.placeholder = 'Ex: utilisateur@upi';
      input.type = 'text';
    }
  }

  function openWithdraw() {
    if (!requireAccount()) return;
    selectedOp = '';
    if ($('wdMethod')) $('wdMethod').value = '';
    document.querySelectorAll('.wd-card').forEach(function (el) { el.classList.remove('on'); });
    if ($('withdrawAmt')) $('withdrawAmt').value = '';
    if ($('wdDestination')) $('wdDestination').value = '';
    if ($('wdOtpCode')) $('wdOtpCode').value = '';
    if ($('wdOtpField')) $('wdOtpField').classList.add('hidden');
    wdOtpPending = false;
    wdOtpLeft = 0;
    if (wdOtpTimer) { clearInterval(wdOtpTimer); wdOtpTimer = null; }
    showWithdrawStep('grid');
    syncWithdrawDestUi();
    refreshWithdrawUi();
    openFromProfile('withdrawModal');
  }

  function digitsPhone(raw) {
    return String(raw || '').replace(/\D/g, '');
  }

  var PROFILE_SUBVIEWS = {
    financeModal: 1,
    withdrawModal: 1,
    passModal: 1,
    historySheet: 1
  };
  var returnToProfile = false;

  function openFromProfile(id) {
    returnToProfile = true;
    openModal(id);
  }

  /**
   * Fenêtres où l'on saisit un code ou un formulaire : elles ne se ferment QUE par la croix.
   * (Avant : un doigt à côté, ou la fenêtre « mots de passe » du téléphone, fermait tout.)
   */
  var STICKY_MODALS = { otpModal: 1, forgotModal: 1, passModal: 1, emailModal: 1, withdrawModal: 1, wdConfirmModal: 1, depositModal: 1, helpModal: 1 };
  function isStickyModal(el) {
    return !!(el && (STICKY_MODALS[el.id] || (el.getAttribute && el.getAttribute('data-sticky') === '1')));
  }

  // v2367 — Téléphone COUCHÉ (demande du propriétaire) : les fenêtres (connexion / inscription, recharger,
  // dépôt crypto, retrait, historiques, mot de passe, aide…) sont RÉDUITES pour tenir entières à l'écran,
  // au lieu de dépasser en bas. Élargies d'abord à tout l'écran, puis réduites (jamais sous 42 %) ;
  // au-delà, le reste défile. Profil : rangé en 2 colonnes (css/app.css), puis réduit de même.
  // Téléphone debout, tablette, PC : rien ne change (aucune réduction).
  // v2795 : le Casino a sa propre mise en page couchée (jeu à gauche, mise à droite) — on ne le réduit plus ici (il sortait de 34 px à droite)
  var LS_FIT_SEL = '.modal-backdrop.active:not(#casinoModal) > .modal-box, #screenAuth:not(.hidden) .auth-card, #drawerProfile.drawer.on';
  var lsFitted = [];
  // v3704 : taille de fenêtre mémorisée (relue seulement quand elle change) — avant, chaque appel forçait un calcul de page
  var lsWin = null;
  try { window.addEventListener('resize', function () { lsWin = null; }); window.addEventListener('orientationchange', function () { lsWin = null; }); } catch (eLw) { /* ignore */ }
  function lsPhoneLandscape() {
    if (!lsWin) lsWin = [window.innerWidth || 0, window.innerHeight || 0];
    var iw = lsWin[0];
    var ih = lsWin[1];
    return iw > ih && ih > 0 && ih <= 500 && !document.documentElement.classList.contains('is-tv');
  }
  function lsUnfit(el) {
    el.style.removeProperty('zoom');
    el.style.removeProperty('max-height');
    el.style.removeProperty('width');
    el.style.removeProperty('max-width');
    el.style.removeProperty('height');
  }
  function fitLandscapeBoxes() {
    var els = [];
    try { els = Array.prototype.slice.call(document.querySelectorAll(LS_FIT_SEL)); } catch (eSel) { els = []; }
    lsFitted.forEach(function (el) { if (els.indexOf(el) < 0 || !lsPhoneLandscape()) lsUnfit(el); });
    lsFitted = [];
    if (!lsPhoneLandscape()) return;
    var avail = (window.innerHeight || 0) - 12;
    els.forEach(function (el) {
      if (!el.offsetWidth) return;
      lsUnfit(el);
      el.style.setProperty('max-height', 'none', 'important');
      var nat = el.scrollHeight;
      if (nat > avail && avail > 100) {
        // Fenêtres : d'abord élargies à tout l'écran couché (le contenu s'étale, la fenêtre est moins
        // haute), puis réduites juste ce qu'il faut. (Connexion : la carte garde sa colonne.)
        var isDrawer = el.classList.contains('drawer');
        var widen = isDrawer || el.classList.contains('modal-box');
        // Profil : il occupe tout l'écran ; réduit, il garde toute la largeur (largeur / réduction).
        var fullW = isDrawer ? (window.innerWidth || 0) : Math.min((window.innerWidth || 0) - 24, 1100);
        var z = 1;
        var k;
        for (k = 0; k < 3; k++) {
          z = Math.max(0.42, Math.floor((avail / nat) * 1000) / 1000);
          if (!widen) break;
          el.style.setProperty('width', Math.floor(fullW / z) + 'px', 'important');
          el.style.setProperty('max-width', 'none', 'important');
          el.style.setProperty('zoom', String(z));
          nat = el.scrollHeight;
          if (nat * z <= avail + 1) break;
        }
        el.style.setProperty('zoom', String(z));
        el.style.setProperty('max-height', Math.floor(avail / z) + 'px', 'important');
        // Profil (panneau fixé sur tout l'écran) : une fois réduit, il doit garder toute la hauteur.
        if (isDrawer) {
          el.style.setProperty('height', Math.floor((window.innerHeight || 0) / z) + 'px', 'important');
          el.style.setProperty('max-height', Math.floor((window.innerHeight || 0) / z) + 'px', 'important');
        }
      } else {
        el.style.removeProperty('max-height');
      }
      lsFitted.push(el);
    });
  }
  var lsFitRaf = 0;
  function scheduleLandscapeFit() {
    if (lsFitRaf) return;
    // v3704 (vieux téléphones) : téléphone debout et rien à remettre → aucun travail (avant : un balayage de toute la page
    // à CHAQUE changement de classe, des dizaines de fois par seconde)
    if (!lsFitted.length && !lsPhoneLandscape()) return;
    lsFitRaf = requestAnimationFrame(function () {
      lsFitRaf = 0;
      try { fitLandscapeBoxes(); } catch (eFit) { /* ignore */ }
    });
  }
  try {
    new MutationObserver(scheduleLandscapeFit).observe(document.documentElement, { attributes: true, attributeFilter: ['class'], subtree: true });
    window.addEventListener('resize', function () { setTimeout(scheduleLandscapeFit, 120); });
    window.addEventListener('orientationchange', function () { setTimeout(scheduleLandscapeFit, 350); });
  } catch (eObs) { /* ignore */ }

  function openModal(id) {
    var el = $(id);
    if (!el) return;
    if (el._oroOutT) { clearTimeout(el._oroOutT); el._oroOutT = 0; }
    el.classList.remove('oro-out');
    el.classList.add('active');
    el.style.removeProperty('visibility');
    el.style.setProperty('display', 'block', 'important');
    el.style.setProperty('pointer-events', 'auto', 'important');
    lockBehind();
  }
  // v2767 (propriétaire) : tant qu'une fenêtre est ouverte, la page de trading derrière ne bouge pas (on ne voit plus ACHETER / Recharger)
  // v2767 (propriétaire) : Recharger / Retirer tiennent dans l'écran SANS défiler sur tous les téléphones (petits Android compris) :
  // on part du zoom habituel (1,12) et on le réduit juste assez pour que tout rentre.
  function fitSheet(id) {
    var m = $(id), box = m && m.querySelector('.modal-box');
    if (!box || !m.classList.contains('active') || window.innerWidth >= 860) return;
    var kids = [].slice.call(box.children).filter(function (k) { return !k.classList.contains('btn-close'); });
    kids.forEach(function (k) { k.style.removeProperty('zoom'); });
    var z = parseFloat(getComputedStyle(kids[0] || box).zoom) || 1, n = 0;
    // 2026-11-23 : jusqu’à 0,66 (avant 0,8 : avec les cases GeniusPay, la crypto restait cachée en bas)
    while (box.scrollHeight > box.clientHeight + 1 && z > (id === 'depositModal' ? 0.56 : 0.66) && n < 40) { // 2026-11-28 : Recharger sans défiler même sur un très petit écran
      z = Math.round((z - 0.02) * 100) / 100; n++;
      kids.forEach(function (k) { k.style.setProperty('zoom', String(z), 'important'); });
    }
  }
  function fitSheets() { ['depositModal', 'withdrawModal'].forEach(fitSheet); }
  window.addEventListener('resize', function () { clearTimeout(fitSheets._t); fitSheets._t = setTimeout(fitSheets, 200); });
  function lockBehind() {
    if (document.querySelector('#depositModal.active, #withdrawModal.active')) { setTimeout(fitSheets, 60); setTimeout(fitSheets, 400); } try { document.documentElement.classList.toggle('oro-modal-lock', !!document.querySelector('.modal-backdrop.active')); } catch (e) { /* ignore */ } }
  // v2790 (propriétaire) — chaque page (Jeux, Paris, Social, Cadeaux, Profil…) est un MONDE À ELLE SEULE : tant qu'elle est
  // ouverte, rien derrière ne réagit ; et juste après sa fermeture, un toucher ne « traverse » plus vers le trading (0,4 s de bouclier).
  (function () {
    var shieldT = 0, asleep = false;
    function sleepTrade(v) {
      var st = $('screenTrade'); if (!st) return;
      asleep = v;
      try { st.inert = v; } catch (e) { /* ignore */ }
      if (v) st.setAttribute('aria-hidden', 'true'); else st.removeAttribute('aria-hidden');
    }
    function shield() {
      document.documentElement.classList.add('oro-shield');
      clearTimeout(shieldT);
      shieldT = setTimeout(function () { document.documentElement.classList.remove('oro-shield'); if (!document.documentElement.classList.contains('oro-modal-lock')) sleepTrade(false); }, 400);
    }
    function sync() {
      var narrow = window.innerWidth < 860;
      var on = !!document.querySelector('.modal-backdrop.active') || (narrow && !!document.querySelector('#drawerProfile.on, #drawerProfile.open'));
      var was = asleep;
      document.documentElement.classList.toggle('oro-modal-lock', on || !!document.querySelector('.modal-backdrop.active'));
      if (on) { clearTimeout(shieldT); sleepTrade(true); }
      else if (was) shield(); // le trading se réveille 0,4 s après (un toucher ne « traverse » pas)
    }
    var mo = null;
    function watch() {
      try {
        if (!mo) mo = new MutationObserver(sync);
        var added = false;
        document.querySelectorAll('.modal-backdrop, #drawerProfile').forEach(function (el) { if (el._oroW) return; el._oroW = 1; added = true; mo.observe(el, { attributes: true, attributeFilter: ['class'] }); });
        if (added) setTimeout(sync, 0); // une fenêtre créée et ouverte au même moment (1re ouverture des Jeux)
      } catch (e) { /* ignore */ }
    }
    function start() {
      watch();
      // fenêtres créées plus tard (Jeux / Paris…) : surveillées dès qu'elles arrivent (seulement les enfants directs de la page)
      try { new MutationObserver(watch).observe(document.body, { childList: true }); } catch (e) { /* ignore */ }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
  })();
  function closeModal(id) {
    var el = $(id);
    if (el) {
      // v2762 (propriétaire) : la fenêtre s'en va DOUCEMENT (fondu de 0,18 s, comme les grandes plateformes) ;
      // elle est tout de suite « fermée » pour le reste du site (plus « active », plus cliquable).
      var wasOn = el.classList.contains('active') && !document.documentElement.classList.contains('oro-lite');
      el.classList.remove('active');
      el.style.setProperty('pointer-events', 'none', 'important');
      var hide = function () {
        el._oroOutT = 0; el.classList.remove('oro-out');
        if (el.classList.contains('active')) return;
        el.style.setProperty('display', 'none', 'important');
        el.style.setProperty('visibility', 'hidden', 'important');
      };
      if (el._oroOutT) clearTimeout(el._oroOutT);
      if (wasOn) { el.classList.add('oro-out'); el._oroOutT = setTimeout(hide, 180); } else hide();
    }
    lockBehind();
    if (returnToProfile && PROFILE_SUBVIEWS[id]) {
      if ($('drawerProfile') && !$('drawerProfile').classList.contains('on')) {
        openDrawer(); // v2812 : tout de suite (avant : 80 ms où l'on voyait passer l'écran de trading)
      }
    }
  }

  function fmtWhen(iso) {
    if (!iso) return '';
    var d = new Date(iso);
    if (isNaN(d.getTime())) return String(iso);
    var loc = (D6.I18N && D6.I18N.lang) || 'en';
    return d.toLocaleString(loc, { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  }

  function financeKindLabel(kind) {
    return kind === 'deposit' ? t('txDeposit') : t('txWithdraw');
  }

  function isHiddenFinanceWithdraw(w) {
    if (!w) return true;
    var st = String(w.status || w.note || '').toLowerCase();
    if (w.adminHidden || w.playerHidden) return true;
    return st === 'silenced' || st === 'silent' || st === 'hidden' || st === 'deleted';
  }

  function normFinanceStatus(raw, kind) {
    var s = String(raw || '').toUpperCase();
    if (s === 'SILENCED' || s === 'SILENT' || s === 'HIDDEN' || s === 'DELETED') {
      return { code: 'HIDDEN', label: '', cls: 'pending' };
    }
    if (s === 'PAID' || s === 'APPROVED' || s === 'SUCCESS' || s === 'COMPLETED' || s === 'OK' || s === 'VALIDÉ' || s === 'VALIDE') {
      return { code: 'COMPLETED', label: t('txValidated'), cls: 'ok' };
    }
    if (s === 'REJECT' || s === 'REJECTED' || s === 'DENIED' || s === 'FAILED' || s === 'CANCELED' || s === 'CANCELLED') {
      // v2392 (propriétaire) : un retrait refusé l'est presque toujours à cause de coordonnées fausses →
      // on le dit clairement au joueur, avec quoi faire (affichage seulement).
      if (/withdraw/i.test(String(kind || '')) && t('txWdRejected') !== 'txWdRejected') {
        return { code: 'REJECTED', label: t('txWdRejected'), cls: 'bad', hint: t('txWdRejectedHint') };
      }
      return { code: 'REJECTED', label: t('txRejected'), cls: 'bad' };
    }
    if (s === 'UNFINISHED' || s === 'DRAFT' || s === 'ABANDONED' || s === 'INCOMPLETE') {
      return { code: 'UNFINISHED', label: t('txUnfinished') || 'Unfinished', cls: 'warn' };
    }
    if (s === 'REVIEW' || s === 'PENDING' || s === 'PROCESSING' || s === 'WAIT') {
      return { code: 'REVIEW', label: t('txPending'), cls: 'pending' };
    }
    return { code: s || 'PENDING', label: t('txPending'), cls: 'pending' };
  }

  function isPaidDepositStatus(raw) {
    var s = String(raw || '').toUpperCase();
    return s === 'PAID' || s === 'COMPLETED' || s === 'SUCCESS' || s === 'APPROVED' || s === 'OK' || s === 'VALIDÉ' || s === 'VALIDE';
  }

  function isRealWithdrawRow(w) {
    if (isHiddenFinanceWithdraw(w)) return false;
    var raw = (w && w.status && w.status.code) ? w.status.code : (w && (w.status || w.note));
    var s = String(raw || '').toUpperCase();
    if (!s || s === '[OBJECT OBJECT]') return true;
    return s !== 'DRAFT' && s !== 'UNFINISHED' && s !== 'ABANDONED' && s !== 'INCOMPLETE';
  }

  function gatewayLabel(raw) {
    var k = String(raw || '').toLowerCase().trim();
    if (!k || k === '—' || k === '-') return '—';
    if (k === 'instant pay' || k.indexOf('flutterwave') >= 0 || k === 'flw') return 'Instant Pay';
    if (k.indexOf('wave') >= 0) return 'Wave';
    if (k.indexOf('orange') >= 0 || k === 'om') return 'Orange Money';
    if (k.indexOf('mtn') >= 0 || k.indexOf('momo') >= 0) return 'MTN MoMo';
    if (k.indexOf('moov') >= 0) return 'Moov Money';
    if (k.indexOf('mpesa') >= 0) return 'M-Pesa';
    if (k.indexOf('airtel') >= 0) return 'Airtel';
    if (k.indexOf('paypal') >= 0) return 'PayPal';
    if (k === 'bank' || k.indexOf('virement') >= 0) return t('wdMethodBank');
    if (k.indexOf('crypto') >= 0 || k.indexOf('btc') >= 0 || k.indexOf('eth') >= 0 || k.indexOf('sol') >= 0 || k.indexOf('trx') >= 0 || k.indexOf('bnb') >= 0 || k.indexOf('ltc') >= 0 || k.indexOf('doge') >= 0 || k.indexOf('usdc') >= 0 || k === 'ada' || k.indexOf('avax') >= 0 || k.indexOf('matic') >= 0 || k.indexOf('oxapay') >= 0 || k.indexOf('usdt') >= 0) return 'Crypto';
    if (k.indexOf('card') >= 0 || k.indexOf('visa') >= 0) return t('wdMethodCard');
    // v2518 — noms propres des moyens de retrait (avant : « opay », « palmpay », « mercadopago »… en minuscules).
    var NAMES = { tmoney: 'T-Money', celtiis: 'Celtiis', vodafone: 'Vodafone', mynita: 'MyNita', opay: 'OPay', palmpay: 'PalmPay', pix: 'PIX', mercadopago: 'Mercado Pago', nequi: 'Nequi', gcash: 'GCash', upi: 'UPI', stcpay: 'STC Pay', picpay: 'PicPay', papara: 'Papara', payeer: 'Payeer', perfectmoney: 'Perfect Money', skrill: 'Skrill', neteller: 'Neteller', revolut: 'Revolut', bnb: 'Binance Pay' };
    if (NAMES[k]) return NAMES[k];
    return String(raw);
  }

  var financeCache = { at: 0, html: '', userId: '' };

  function renderFinanceRows(tx, rows) {
    var seen = {};
    rows = rows.filter(function (r) {
      if (!r) return false;
      if (isHiddenFinanceWithdraw(r) || (r.status && r.status.code === 'HIDDEN')) return false;
      var kind = String(r.label || r.kind || '').toLowerCase();
      var isDep = kind.indexOf('d\u00e9p') >= 0 || kind.indexOf('dep') >= 0 || r.kind === 'deposit';
      var code = String((r.status && r.status.code) || r.status || '').toUpperCase();
      if (isDep && !isPaidDepositStatus(code)) return false;
      if (!isDep && !isRealWithdrawRow(r)) return false;
      if (!(Math.abs(Number(r.amount) || 0) > 0)) return false;
      var ref = String(r.ref || '');
      var k = (ref && ref !== '—' && ref !== 'ledger')
        ? (String(r.kind || r.label || '') + '|' + ref + '|' + r.amount)
        : (ref + '|' + r.amount + '|' + (r.at || '') + '|' + r.label);
      if (seen[k]) return false;
      seen[k] = 1;
      return true;
    });
    rows.sort(function (a, b) { return String(b.at).localeCompare(String(a.at)); });
    rows = rows.slice(0, 20);
    var html = rows.length ? '<div class="hc-list fx-list">' + rows.map(function (r, rcfIdx) {
      var st = r.status || { label: t('txPending'), cls: 'pending' };
      return financeRowHtml(r, st, rcfIdx);
    }).join('') + '</div>' : '<div class="empty-feed">' + t('txEmpty') + '</div>';
    tx.innerHTML = html;
    bindFinanceReceipts(tx, rows);
    return html;
  }

  // v2951 — Historique financier au même style que l'historique des trades (cartes) : icône à gauche
  // (dépôt / retrait / bonus), type + date · moyen, montant et statut à droite, bouton reçu au bout.
  var FX_ICO = {
    deposit: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0-4.5-4.5M12 15l4.5-4.5M5 19h14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    withdraw: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V8m0 0-4.5 4.5M12 8l4.5 4.5M5 4h14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
    bonus: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-1.5-3-5-3.5-5-1.2C7 7 9.5 7 12 7zm0 0c1.5-3 5-3.5 5-1.2C17 7 14.5 7 12 7z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>'
  };
  // 2026-12-01 (propriétaire : « je ne veux pas qu'on voie mes agrégateurs, je les change souvent ; pas de "admin" chez les joueurs ») :
  // dans l'historique financier du JOUEUR, on montre seulement un moyen GÉNÉRAL (Wave, Orange Money, Crypto…), « OROLADO » pour ce que
  // l'équipe a crédité, et rien pour un prestataire (GeniusPay, Maketou…). L'admin garde les vrais noms.
  function publicGateway(g) {
    var raw = String(g || '').trim(), k = raw.toLowerCase();
    if (!k || k === '—' || k === '-') return '';
    if (/admin|orolado|team|équipe|bonus|defi|défi/.test(k)) return 'OROLADO';
    if (/genius|maketou|cinet|feda|paydunya|kkiapay|pawapay|hub2|bizao|lygos|notch|campay|monetbil|intouch|touchpay|stripe|paystack|flutter|flw/.test(k)) return '';
    if (/oxa|usdt|crypto|btc|eth|trx|sol|bnb|ton|ltc|binance|nowpay|coinpay/.test(k)) return 'Crypto';
    var L = gatewayLabel(raw);
    if (L === raw && raw === k) return ''; // nom inconnu en minuscules (= nom technique d'un prestataire) : on ne l'affiche pas
    return L === '—' ? '' : L;
  }
  function financeRowHtml(r, st, idx) {
    var kind = r.kind === 'withdraw' ? 'withdraw' : (r.kind === 'bonus' ? 'bonus' : 'deposit');
    var amt = Number(r.amount) || 0;
    return '<div class="hc fx rc-open" data-rcf="' + idx + '">' +
      '<div class="hc-ico"><span class="fx-ico fx-' + kind + '">' + FX_ICO[kind] + '</span></div>' +
      '<div class="hc-main"><div class="hc-name">' + r.label + '</div>' +
      '<div class="hc-meta">' + fmtWhen(r.at) + (publicGateway(r.gateway) ? ' · ' + adminEsc(publicGateway(r.gateway)) : '') + '</div>' +
      (st.hint && st.hint !== 'txWdRejectedHint' ? '<div class="tx-hint">' + st.hint + '</div>' : '') + '</div>' +
      '<div class="hc-res"><div class="hc-pnl ' + (amt >= 0 ? 'w' : 'l') + '">' + (amt >= 0 ? '+' : '') + D6.fmtFCFA(amt) + '</div>' +
      '<div class="hc-st"><span class="tx-st ' + st.cls + '">' + st.label + '</span></div></div>' +
      '<button type="button" class="rc-dlbtn" aria-label="receipt">' + (D6.ReceiptIcon || '') + '</button></div>';
  }

  // Reçu d'une opération (dépôt, retrait, bonus) : moyen résumé (Crypto / Instant), jamais le détail.
  function bindFinanceReceipts(tx, rows) {
    tx.onclick = function (ev) {
      var rowEl = ev.target && ev.target.closest ? ev.target.closest('[data-rcf]') : null;
      if (!rowEl || !D6.Receipt) return;
      var r = rows[Number(rowEl.getAttribute('data-rcf'))];
      if (!r) return;
      var gw = String(r.gateway || '');
      var method = /instant/i.test(gw) ? 'Instant' : (/usdt|btc|eth|trx|sol|bnb|ton|ltc|xrp|doge|matic|link|avax|ada|crypto|oxa|binance/i.test(gw + ' ' + (r.ref || '')) ? 'Crypto' : '');
      D6.Receipt.money({ kind: r.kind, amount: r.amount, at: r.at, ref: r.ref, method: r.kind === 'bonus' || r.xfer ? '' : method, statusLabel: r.kind === 'withdraw' && r.status && !r.xfer ? r.status.label : '', title: r.xfer ? r.title : '' });
    };
  }

  function collectLocalFinanceRows() {
    var rows = [];
    var u = user();
    if (u && u.transactions) {
      (u.transactions || []).forEach(function (x) {
        if (x.type !== 'deposit' && x.type !== 'withdraw') return;
        var rawSt = x.status || x.note || '';
        if (x.type === 'deposit' && !isPaidDepositStatus(rawSt)) return;
        if (x.type === 'withdraw' && !isRealWithdrawRow(x)) return;
        rows.push({
          at: x.at || '',
          ref: x.id || '—',
          amount: Number(x.amount) || 0,
          status: normFinanceStatus(rawSt, x.type),
          label: financeKindLabel(x.type),
          kind: x.type,
          gateway: /^flw_/i.test(String(x.id || '')) ? 'Instant Pay' : gatewayLabel(x.operator || '')
        });
      });
    }
    (D6.Store.listWithdrawals ? D6.Store.listWithdrawals() : []).forEach(function (w) {
      if (!u || w.userId !== u.id) return;
      if (isHiddenFinanceWithdraw(w)) return;
      rows.push({
        at: w.at || '',
        ref: w.id || '—',
        amount: -Math.abs(Number(w.amount) || 0),
        status: normFinanceStatus(w.status, 'withdraw'),
        label: t('txWithdraw'),
        kind: 'withdraw',
        gateway: gatewayLabel(w.operator || '')
      });
    });
    return rows;
  }

  // Historique financier DURABLE : lu par le serveur dans la base (dépôts, bonus, retraits),
  // 50 lignes à la fois, « Voir plus » jusqu'à 2 000. Le téléphone ne sert plus que de secours.
  var financePage = { rows: [], total: 0, busy: false };

  // 2026-11-20 (propriétaire) : transfert entre joueurs — « Transfert reçu de X » / « Transfert envoyé à X » (X = nom ou ID).
  function xferLabel(dir, peer) {
    var k = dir === 'in' ? 'txXferIn' : 'txXferOut', s = t(k);
    if (!s || s === k) s = dir === 'in' ? 'Transfer received from {n}' : 'Transfer sent to {n}';
    return s.replace('{n}', String(peer || '').trim() || '?');
  }

  function financeRowFromServer(r) {
    if (r.kind === 'xfer_in' || r.kind === 'xfer_out') {
      var xin = r.kind === 'xfer_in', xk = xin ? 'deposit' : 'withdraw', title = xferLabel(xin ? 'in' : 'out', r.peer);
      return {
        at: r.at || '',
        ref: 'TRF-' + String(r.ref || '').replace(/^adm_xf_/i, '').slice(0, 8).toUpperCase(),
        amount: Number(r.amount) || 0,
        status: normFinanceStatus(r.status || 'COMPLETED', xk),
        label: adminEsc(title),
        title: title,
        kind: xk,
        xfer: true,
        gateway: 'OROLADO'
      };
    }
    var kind = r.kind === 'withdraw' ? 'withdraw' : (r.kind === 'bonus' ? 'bonus' : 'deposit');
    var ref = String(r.ref || '—');
    // Bonus : référence affichée « BONUS-XXXXXXXX » (l'identifiant interne adm_… reste en base).
    if (kind === 'bonus') ref = 'BONUS-' + ref.replace(/^adm_/i, '').slice(0, 8).toUpperCase();
    // Dépôt crédité par l'équipe (identifiant interne adm_…) : affiché « OROLADO · DEP-XXXXXXXX » (affichage seulement).
    var byTeam = kind === 'deposit' && /^adm_/i.test(String(r.ref || ''));
    if (byTeam) ref = 'DEP-' + ref.replace(/^adm_/i, '').slice(0, 8).toUpperCase();
    return {
      at: r.at || '',
      ref: ref,
      amount: Number(r.amount) || 0,
      status: normFinanceStatus(r.status, kind),
      label: kind === 'bonus' ? (t('txBonus') !== 'txBonus' ? t('txBonus') : 'Bonus') : financeKindLabel(kind),
      kind: kind,
      gateway: (kind === 'bonus' || byTeam) ? 'OROLADO' : (/^flw_/i.test(String(r.ref || '')) ? 'Instant Pay' : gatewayLabel(r.gateway || ''))
    };
  }

  function paintFinancePage(tx) {
    var rows = financePage.rows;
    var html = rows.length ? '<div class="hc-list fx-list">' + rows.map(function (r, rcfIdx) {
      var st = r.status || { label: t('txPending'), cls: 'pending' };
      return financeRowHtml(r, st, rcfIdx);
    }).join('') + '</div>' : '<div class="empty-feed">' + t('txEmpty') + '</div>';
    if (rows.length < financePage.total) {
      html += '<button type="button" class="btn-ghost tx-more" id="txMore">' + (t('seeMore') !== 'seeMore' ? t('seeMore') : t('m_seeMore')) + '</button>';
    }
    tx.innerHTML = html;
    bindFinanceReceipts(tx, rows);
    var more = $('txMore');
    if (more) more.onclick = function () { loadFinancePage(tx, false); };
    financeCache.html = html;
    financeCache.at = Date.now();
  }

  function loadFinancePage(tx, reset) {
    if (financePage.busy || !(D6.Api && D6.Api.token && D6.Api.token())) return Promise.resolve(false);
    financePage.busy = true;
    var offset = reset ? 0 : financePage.rows.length;
    return D6.Api.post('financeHistory', { offset: offset, limit: 50 }).then(function (remote) {
      financePage.busy = false;
      if (!(remote && remote.ok && Array.isArray(remote.rows))) return false;
      var list = remote.rows.map(financeRowFromServer).filter(function (r) {
        return r.status.code !== 'HIDDEN' && Math.abs(r.amount) > 0;
      });
      financePage.rows = reset ? list : financePage.rows.concat(list);
      financePage.total = Number(remote.total) || financePage.rows.length;
      if ($('txFeed') === tx) paintFinancePage(tx);
      return true;
    }, function () {
      financePage.busy = false;
      return false;
    });
  }

  async function fillFinanceHistory() {
    var tx = $('txFeed');
    if (!tx) return;
    var u = user();
    var uid = u ? u.id : '';
    // v2517 — la mémoire de 60 s tient compte de la langue (avant : rouvert dans une autre langue, l'historique
    // restait dans l'ancienne : « Retrait », « Retrait refusé… » en français sur un téléphone en anglais).
    var finLang = (D6.I18N && D6.I18N.lang) || '';
    if (financeCache.html && financeCache.userId === uid && financeCache.lang === finLang && (Date.now() - financeCache.at) < 60000) {
      tx.innerHTML = financeCache.html;
      var moreC = $('txMore');
      if (moreC) moreC.onclick = function () { loadFinancePage(tx, false); };
      return;
    }
    financeCache.userId = uid;
    financeCache.lang = finLang;
    // Affichage immédiat avec ce que le téléphone connaît, puis la version serveur (la vraie).
    financeCache.html = renderFinanceRows(tx, collectLocalFinanceRows());
    financeCache.at = 0;
    var ok = await loadFinancePage(tx, true);
    if (!ok) financeCache.at = Date.now();
  }
  function bindAuth() {
    var authScreen = $('screenAuth');
    if (authScreen && !authScreen._oroNoScroll) {
      authScreen._oroNoScroll = true;
      authScreen.addEventListener('touchmove', function (e) {
        if (e.target && e.target.closest && e.target.closest('input,textarea,select,.terms-body')) return;
        if (e.cancelable) e.preventDefault();
      }, { passive: false });
      authScreen.addEventListener('wheel', function (e) {
        if (e.cancelable) e.preventDefault();
      }, { passive: false });
    }
    var eyeSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
    var eyeOffSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/><path d="M9.9 5.1A10.6 10.6 0 0 1 12 5c6.5 0 10 7 10 7a17.6 17.6 0 0 1-3.1 3.9"/><path d="M6.1 6.1A17.5 17.5 0 0 0 2 12s3.5 7 10 7a10.3 10.3 0 0 0 4.2-.9"/></svg>';
    document.querySelectorAll('.pass-toggle').forEach(function (btn) {
      if (btn._oroEye) return;
      btn._oroEye = true;
      // Réagit dès que le doigt touche (pointerdown), SANS retirer le clavier : avant, le 1er
      // toucher fermait le clavier, la page bougeait et il fallait taper 2 à 4 fois.
      var lastEye = 0;
      function toggleEye(e) {
        if (e && e.cancelable) e.preventDefault();
        var now = Date.now();
        if (now - lastEye < 350) return;
        lastEye = now;
        var id = btn.getAttribute('data-pass');
        var input = id && $(id);
        if (!input) return;
        var focused = document.activeElement === input;
        var pos = focused && typeof input.selectionStart === 'number' ? input.selectionStart : null;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = show ? eyeOffSvg : eyeSvg;
        btn.setAttribute('aria-label', show ? t('hidePass') : t('showPass'));
        if (focused) {
          try { input.focus({ preventScroll: true }); if (pos != null) input.setSelectionRange(pos, pos); } catch (eFocus) { /* ignore */ }
        }
      }
      btn.addEventListener('pointerdown', toggleEye);
      btn.addEventListener('click', toggleEye);
    });
    bindCopyPublicId();
    bindWalletCard();
    document.querySelectorAll('.auth-tab').forEach(function (tab) {
      tab.addEventListener('click', function () {
        document.querySelectorAll('.auth-tab').forEach(function (tEl) { tEl.classList.remove('on'); });
        tab.classList.add('on');
        var isReg = tab.dataset.tab === 'register';
        setHidden($('formLogin'), tab.dataset.tab !== 'login');
        setHidden($('formRegister'), !isReg);
        // 2026-10-31 : bannière « Apprendre à trader » retirée de l'inscription (gardée sur connexion),
        // puis on réajuste pour que tout tienne sans défiler avec la place rendue.
        var scr = $('screenAuth');
        if (scr) { scr.classList.toggle('auth-tab-register', isReg); scr.classList.toggle('auth-tab-login', !isReg); }
        if (D6.ppFit) D6.ppFit(false); // même image que le changement de formulaire : rien ne bouge ensuite
        clearErrors();
        if (typeof pcAuthFit === 'function') { setTimeout(pcAuthFit, 20); setTimeout(pcAuthFit, 260); }
        if (isReg) metaTrack('Lead');
      });
    });
    $('formLogin').addEventListener('submit', async function (e) {
      e.preventDefault();
      clearErrors();
      // Retour immédiat au clic : le bouton passe en « Connexion… » et ne peut pas être recliqué.
      var loginBtn = $('formLogin') && $('formLogin').querySelector('button[type="submit"]');
      if (loginBtn && loginBtn.disabled) return;
      var loginLabel = loginBtn ? loginBtn.textContent : '';
      if (loginBtn) { loginBtn.disabled = true; loginBtn.classList.add('busy'); loginBtn.textContent = t('loginBusy'); }
      var res;
      try {
        res = await D6.Auth.login({ identifier: String($('loginId').value || '').trim().toLowerCase(), password: $('loginPass').value });
      } finally {
        if (loginBtn) { loginBtn.disabled = false; loginBtn.classList.remove('busy'); loginBtn.textContent = loginLabel; }
      }
      if (!res.ok) { showFieldError(res.field || 'loginId', res.reason); return; }
      setTimeout(function () { enterApp({ openFullscreen: true }); authReturnDone(); }, 80);
    });
    // v2395 — « Continuer avec Google » (Connexion et Inscription).
    document.querySelectorAll('[data-google-login]').forEach(function (gBtn) {
      bindAndroidTap(gBtn, async function () {
        clearErrors();
        // Inscription : même case « J'ai plus de 18 ans » que le bouton orange.
        if (gBtn.closest('#formRegister') && $('regAge') && !$('regAge').checked) {
          showFieldError('regAge', 'Vous devez confirmer avoir plus de 18 ans');
          return;
        }
        if (googleInApp()) {
          // Android : on rouvre le site dans Chrome, qui lance Google tout seul (?google=1).
          if (IS_ANDROID) {
            var gt = '';
            try { if (sessionStorage.getItem('oro_gtest') === '1') gt = '&gtest=1'; } catch (eGt) { /* ignore */ }
            location.href = 'intent://' + location.host + location.pathname + '?google=1' + gt + carryQs() + '#Intent;scheme=https;package=com.android.chrome;end';
            return;
          }
          toast(t('googleInApp'), 'err', 6000);
          return;
        }
        document.querySelectorAll('[data-google-login]').forEach(function (b) { b.disabled = true; b.classList.add('busy'); });
        var res = await D6.Auth.googleStart();
        if (!res || !res.ok) {
          document.querySelectorAll('[data-google-login]').forEach(function (b) { b.disabled = false; b.classList.remove('busy'); });
          toast(t('googleFail'), 'err', 4000);
        }
      });
    });
    setupGoogleOfficial();
    // Retour arrière depuis la page Google : boutons de nouveau cliquables.
    window.addEventListener('pageshow', function () {
      document.querySelectorAll('[data-google-login]').forEach(function (b) { b.disabled = false; b.classList.remove('busy'); });
    });
    $('regPass2').addEventListener('input', function () {
      if ($('regPass').value && this.value && $('regPass').value !== this.value) showFieldError('regPass2', t('passMismatch'));
      else { $('err-regPass2').textContent = ''; $('err-regPass2').classList.remove('on'); }
    });
    $('formRegister').addEventListener('submit', async function (e) {
      e.preventDefault();
      clearErrors();
      if ($('regPass').value !== $('regPass2').value) { showFieldError('regPass2', t('passMismatch')); return; }
      var submitBtn = $('formRegister').querySelector('button[type="submit"]');
      if (submitBtn) submitBtn.disabled = true;
      var res;
      try {
        res = await D6.Auth.register({
          displayName: $('regName').value, email: $('regEmail').value,
          phone: '',
          countryCode: '+225',
          password: $('regPass').value, passwordConfirm: $('regPass2').value,
          acceptTerms: $('regAge').checked
        });
      } finally {
        if (submitBtn) submitBtn.disabled = false;
      }
      if (!res.ok) {
        if (res.cooldown && (res.pendingOtp || res.email)) {
          openOtpModal({
            email: res.email || String(($('regEmail') && $('regEmail').value) || '').trim().toLowerCase(),
            displayName: String(($('regName') && $('regName').value) || '').trim(),
            resendIn: res.resendIn || res.retryIn || 60
          });
          setOtpError('Patientez une minute avant de relancer.', {
            wait: res.retryIn || res.resendIn || 60
          });
          return;
        }
        showFieldError(res.field || 'regName', res.reason);
        return;
      }
      if (res.pendingOtp) {
        openOtpModal(res);
        return;
      }
      metaTrack('CompleteRegistration');
      enterApp({ openFullscreen: true });
      authReturnDone();
      welcomeCard();
      setTimeout(function () { if ($('toast')) placeToast($('toast')); }, 80);
    });
    var forgotOtpToken = '';
    var forgotTimer = null;
    var forgotLeft = 0;
    var forgotBusy = false;
    var forgotStep = 'email';

    function setForgotStep(step) {
      forgotStep = step;
      var form = $('formReset');
      if (form) form.setAttribute('data-step', step);
      if ($('forgotStepEmail')) $('forgotStepEmail').classList.remove('hidden');
      if ($('forgotStepOtp')) $('forgotStepOtp').classList.toggle('hidden', step === 'email');
      if ($('forgotStepNew')) $('forgotStepNew').classList.toggle('hidden', step !== 'password');
      if ($('forgotStepConfirm')) $('forgotStepConfirm').classList.toggle('hidden', step !== 'password');
      var btn = $('btnForgotPrimary');
      if (btn) {
        var key = step === 'otp' ? 'otpResend' : (step === 'password' ? 'save' : 'sendCode');
        btn.setAttribute('data-i18n', key);
        btn.textContent = t(key);
        btn.type = 'button';
      }
      tickForgotTimer();
    }
    function resetForgotModal() {
      forgotOtpToken = '';
      forgotBusy = false;
      if (forgotTimer) { clearInterval(forgotTimer); forgotTimer = null; }
      forgotLeft = 0;
      setForgotStep('email');
      if ($('resetId')) $('resetId').readOnly = false;
      if ($('resetOtp')) $('resetOtp').value = '';
      if ($('resetPass')) $('resetPass').value = '';
      if ($('resetPass2')) $('resetPass2').value = '';
      tickForgotTimer();
    }
    function tickForgotTimer() {
      var waiting = forgotLeft > 0;
      var link = $('btnForgotResend');
      if (link) {
        link.textContent = waiting
          ? t('otpResendIn').replace('{s}', String(forgotLeft))
          : t('otpResend');
        link.setAttribute('data-i18n', waiting ? 'otpResendIn' : 'otpResend');
        setResendWait(link, waiting);
      }
      var primary = $('btnForgotPrimary');
      if (primary && forgotStep === 'otp') {
        primary.textContent = waiting
          ? t('otpResendIn').replace('{s}', String(forgotLeft))
          : t('otpResend');
        primary.setAttribute('data-i18n', waiting ? 'otpResendIn' : 'otpResend');
        setResendWait(primary, waiting);
      } else if (primary) {
        setResendWait(primary, false);
      }
      var wait = $('forgotOtpTimer');
      if (wait) wait.textContent = '';
    }
    function startForgotCountdown(seconds) {
      forgotLeft = Math.max(0, parseInt(seconds, 10) || 60);
      if (forgotTimer) clearInterval(forgotTimer);
      tickForgotTimer();
      if (forgotLeft <= 0) return;
      forgotTimer = setInterval(function () {
        forgotLeft -= 1;
        if (forgotLeft <= 0) { clearInterval(forgotTimer); forgotTimer = null; forgotLeft = 0; }
        tickForgotTimer();
      }, 1000);
    }
    async function sendForgotCode() {
      if (forgotBusy) return;
      if (forgotLeft > 0 && forgotStep === 'otp') return;
      clearErrors();
      var email = String(($('resetId') && $('resetId').value) || '').trim().toLowerCase();
      if (!email) { showFieldError('resetId', t('enterEmail')); return; }
      forgotBusy = true;
      var res;
      try {
        res = await D6.Auth.forgotOtpStart(email);
      } finally {
        forgotBusy = false;
      }
      var wait = cooldownSeconds(res);
      if (res && !res.ok && wait > 0) {
        setForgotStep('otp');
        startForgotCountdown(wait);
        if ($('resetOtp')) $('resetOtp').focus();
        return;
      }
      if (!res || !res.ok) {
        if (isWaitReason(res && res.reason)) {
          setForgotStep('otp');
          startForgotCountdown(wait || 60);
          return;
        }
        // Adresse inconnue ou remplacée : le serveur le dit clairement (plus de faux « code envoyé »).
        showFieldError('resetId', (res && res.reason && !/^(unable|invalid)/i.test(res.reason)) ? res.reason : otpFailText());
        return;
      }
      setForgotStep('otp');
      startForgotCountdown(res.resendIn || 60);
      if ($('resetOtp')) { $('resetOtp').value = ''; $('resetOtp').focus(); }
      toast(t('codeSent'), 'ok');
    }
    async function verifyForgotCode() {
      if (forgotBusy) return;
      var code = String(($('resetOtp') && $('resetOtp').value) || '').replace(/\D/g, '').slice(0, 6);
      if (code.length !== 6) return;
      var email = String(($('resetId') && $('resetId').value) || '').trim().toLowerCase();
      forgotBusy = true;
      var res;
      try {
        res = await D6.Auth.forgotOtpVerify(email, code);
      } finally {
        forgotBusy = false;
      }
      if (!res || !res.ok) { showFieldError('resetOtp', otpFailText()); return; }
      clearErrors();
      forgotOtpToken = res.otpToken || 'ok';
      if (forgotTimer) { clearInterval(forgotTimer); forgotTimer = null; }
      forgotLeft = 0;
      tickForgotTimer();
      if ($('resetId')) $('resetId').readOnly = true;
      setForgotStep('password');
      if ($('resetPass')) $('resetPass').focus();
    }
    $('btnForgot').addEventListener('click', function () {
      clearErrors();
      resetForgotModal();
      $('resetId').value = $('loginId').value;
      openModal('forgotModal');
    });
    bindAndroidTap($('btnForgotPrimary'), function () {
      if (forgotStep === 'email') sendForgotCode();
      else if (forgotStep === 'otp') sendForgotCode();
      else if (forgotStep === 'password' && $('formReset')) {
        $('formReset').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
      }
    });
    bindAndroidTap($('btnForgotResend'), function () { sendForgotCode(); });
    if ($('resetOtp')) {
      $('resetOtp').addEventListener('input', function () {
        var code = String(this.value || '').replace(/\D/g, '').slice(0, 6);
        this.value = code;
        var err = $('err-resetOtp');
        if (err) { err.textContent = ''; err.classList.remove('on'); }
        if (code.length === 6) verifyForgotCode();
      });
    }
    $('formReset').addEventListener('submit', async function (e) {
      e.preventDefault();
      if (forgotStep !== 'password') {
        if (forgotStep === 'email') sendForgotCode();
        else if (forgotStep === 'otp') sendForgotCode();
        return;
      }
      clearErrors();
      if ($('resetPass').value !== $('resetPass2').value) {
        showFieldError('resetPass2', t('passMismatch'));
        return;
      }
      var res = await D6.Auth.forgotPasswordSet(
        String(($('resetId') && $('resetId').value) || '').trim().toLowerCase(),
        $('resetPass').value,
        $('resetPass2').value,
        forgotOtpToken
      );
      if (!res.ok) { showFieldError(res.field || 'resetPass', res.reason); return; }
      resetForgotModal();
      closeModal('forgotModal');
      toast(t('passUpdated'), 'ok');
    });
    $('closeForgot').addEventListener('click', function () {
      resetForgotModal();
      closeModal('forgotModal');
    });
    bindOtpModal();
  }

  var otpPending = null;
  var otpResendTimer = null;
  var otpResendLeft = 0;
  var otpWaitTimer = null;
  var otpWaitLeft = 0;

  function setOtpError(msg, opts) {
    opts = opts || {};
    var el = $('err-otpCode');
    if (!el) return;
    if (otpWaitTimer) {
      clearInterval(otpWaitTimer);
      otpWaitTimer = null;
    }
    otpWaitLeft = 0;
    var wait = parseInt(opts.wait, 10);
    if (!(wait > 0) && msg) {
      var m = String(msg).match(/(\d+)\s*seconde/i);
      if (m) wait = parseInt(m[1], 10);
    }
    if (wait > 0) {
      otpWaitLeft = wait;
      el.classList.add('on', 'otp-wait-live');
      function paintWait() {
        var s = Math.max(0, otpWaitLeft);
        el.textContent = s > 0 ? t('m_waitSec').replace('{n}', s) : '';
        el.classList.toggle('on', s > 0);
        if (s <= 0) {
          el.classList.remove('otp-wait-live');
          if (otpWaitTimer) { clearInterval(otpWaitTimer); otpWaitTimer = null; }
        }
      }
      paintWait();
      otpWaitTimer = setInterval(function () {
        otpWaitLeft -= 1;
        paintWait();
      }, 1000);
      // Aligner le bouton renvoi en bas sur le même compteur.
      try { startOtpResendCountdown(wait); } catch (eCd) { /* ignore */ }
      return;
    }
    el.classList.remove('otp-wait-live');
    el.textContent = L(msg) || '';
    el.classList.toggle('on', !!msg);
  }

  function updateOtpResendUi() {
    var btn = $('btnOtpResend');
    if (!btn) return;
    var waiting = otpResendLeft > 0;
    btn.textContent = waiting
      ? t('otpResendIn').replace('{s}', String(otpResendLeft))
      : t('otpResend');
    btn.setAttribute('data-i18n', waiting ? 'otpResendIn' : 'otpResend');
    setResendWait(btn, waiting);
  }

  function startOtpResendCountdown(seconds) {
    otpResendLeft = Math.max(0, parseInt(seconds, 10) || 60);
    if (otpResendTimer) clearInterval(otpResendTimer);
    updateOtpResendUi();
    if (otpResendLeft <= 0) return;
    otpResendTimer = setInterval(function () {
      otpResendLeft -= 1;
      if (otpResendLeft <= 0) {
        clearInterval(otpResendTimer);
        otpResendTimer = null;
        otpResendLeft = 0;
      }
      updateOtpResendUi();
    }, 1000);
  }

  function openOtpModal(pending) {
    otpPending = pending || null;
    if (!$('otpModal') || !otpPending) return;
    // v2644 : retenu 15 min. Le joueur part dans Gmail chercher le code ; souvent le navigateur de
    // Facebook (ou le téléphone) recharge la page à son retour → avant, l'écran du code avait disparu
    // et il devait tout recommencer (39 inscriptions commencées, jamais finies, le 14/10).
    try { localStorage.setItem('oro_reg_otp', JSON.stringify({ email: otpPending.email || '', displayName: otpPending.displayName || '', at: otpPending.at || Date.now() })); } catch (eKeep) { /* ignore */ }
    if ($('otpEmailLabel')) $('otpEmailLabel').textContent = otpPending.email || '';
    if ($('otpCode')) $('otpCode').value = '';
    setOtpError('');
    openModal('otpModal');
    startOtpResendCountdown(otpPending.resendIn || 60);
    setTimeout(function () {
      if ($('otpCode')) $('otpCode').focus();
    }, 80);
  }

  function closeOtpModal() {
    try { localStorage.removeItem('oro_reg_otp'); } catch (eKeep) { /* ignore */ }
    closeModal('otpModal');
    if (otpResendTimer) {
      clearInterval(otpResendTimer);
      otpResendTimer = null;
    }
    otpPending = null;
    setOtpError('');
  }

  function bindOtpModal() {
    if (!$('otpModal')) return;
    // v2644 : retour sur le site avec une inscription en attente du code (moins de 15 min) → la fenêtre
    // du code se rouvre toute seule, une fois l'écran de chargement parti. Jamais si déjà connecté.
    (function reopenPendingOtp(tries) {
      var saved = null;
      try { saved = JSON.parse(localStorage.getItem('oro_reg_otp') || 'null'); } catch (eR) { saved = null; }
      if (!saved || !saved.email || !(Date.now() - Number(saved.at || 0) < 30 * 60 * 1000)) { // 2026-12-12 (propriétaire) : 30 min (avant 15 min) ; croix = le joueur l'enlève
        try { localStorage.removeItem('oro_reg_otp'); } catch (eR2) { /* ignore */ }
        return;
      }
      var ld = document.getElementById('oroLoader');
      var booted = document.documentElement.classList.contains('oro-booted');
      if ((!booted || (ld && !ld.classList.contains('off'))) && tries < 40) {
        setTimeout(function () { reopenPendingOtp(tries + 1); }, 300);
        return;
      }
      var u = D6.Auth && D6.Auth.current ? D6.Auth.current() : null;
      if (u && !isGuest(u)) { try { localStorage.removeItem('oro_reg_otp'); } catch (eR3) { /* ignore */ } return; }
      if (otpPending) return;
      openOtpModal({ email: saved.email, displayName: saved.displayName || '', resendIn: 0, at: Number(saved.at) });
    })(0);
    if ($('closeOtp')) {
      $('closeOtp').addEventListener('click', function () { closeOtpModal(); });
    }
    if ($('otpCode')) {
      $('otpCode').addEventListener('input', function () {
        this.value = String(this.value || '').replace(/\D/g, '').slice(0, 6);
        setOtpError('');
      });
    }
    if ($('formOtp')) {
      $('formOtp').addEventListener('submit', async function (e) {
        e.preventDefault();
        if (!otpPending || !otpPending.email) {
          setOtpError(otpFailText());
          return;
        }
        var code = $('otpCode') ? $('otpCode').value : '';
        var btn = $('btnOtpVerify');
        if (btn) btn.disabled = true;
        var res;
        try {
          res = await D6.Auth.verifyRegisterOtp(otpPending.email, code, otpPending.password);
        } finally {
          if (btn) btn.disabled = false;
        }
        if (!res.ok) {
          // v2658 : message vrai (avant : toujours « Code expiré », même pour un code mal tapé).
          setOtpError(res.net ? t('otpNet') : (res.expired ? t('codeExpiredOtp') : t('codeWrongOtp')));
          return;
        }
        closeOtpModal();
        metaTrack('CompleteRegistration');
        enterApp({ openFullscreen: true });
        authReturnDone();
        welcomeCard();
        setTimeout(function () { if ($('toast')) placeToast($('toast')); }, 80);
      });
    }
    if ($('btnOtpResend')) {
      bindAndroidTap($('btnOtpResend'), async function () {
        if (!otpPending || !otpPending.email || otpResendLeft > 0) return;
        var btn = $('btnOtpResend');
        setResendWait(btn, true);
        var res;
        try {
          res = await D6.Auth.resendRegisterOtp(otpPending.email, otpPending);
        } catch (eResend) {
          res = null;
        }
        var wait = cooldownSeconds(res);
        if (res && res.ok) {
          setOtpError('');
          toast(t('codeSent'), 'ok');
          startOtpResendCountdown(res.resendIn || 60);
          if ($('otpCode')) {
            $('otpCode').value = '';
            $('otpCode').focus();
          }
          return;
        }
        if (wait > 0) {
          startOtpResendCountdown(wait);
          return;
        }
        setOtpError(otpFailText());
        setResendWait(btn, false);
      });
    }
  }

  function bindGlobalTradeClicks() {
    function hook(el, fn) {
      if (!el || typeof fn !== 'function') return;
      el.onclick = function () {
        try { fn(); } catch (err) { try { console.warn(err); } catch (e0) { /* ignore */ } }
      };
    }
    hook($('btnOpenDeposit'), function () { openDeposit(); });
    // (v2364 : clic ignoré s'il suit un doigt déjà compté sur ce bouton, voir plus bas.)
    hook($('btnCall'), function () { if (Date.now() - ($('btnCall').__oroTouchAt || 0) < 700) return; execute('call'); });
    // Retour visuel immédiat sur ACHETER / VENDRE (n'empêche aucun clic, même répété).
    ['btnCall', 'btnPut'].forEach(function (bid) {
      var b = $(bid);
      if (!b || b.__oroSent) return;
      b.__oroSent = true;
      b.addEventListener('pointerdown', function () {
        b.classList.remove('btn-sent');
        void b.offsetWidth;
        b.classList.add('btn-sent');
        clearTimeout(b.__oroSentT);
        b.__oroSentT = setTimeout(function () { b.classList.remove('btn-sent'); }, 500);
      }, { passive: true });
    });
    hook($('btnPut'), function () { if (Date.now() - ($('btnPut').__oroTouchAt || 0) < 700) return; execute('put'); });
    // v2364 : ACHETER / VENDRE au doigt qui se lève. Deux pouces sur l'écran en même temps (ACHETER puis
    // VENDRE très vite) : le navigateur n'envoie pas de « clic » (geste à deux doigts) → le trade était perdu.
    // Le « clic » qui suit un doigt déjà compté est ignoré (jamais deux trades pour une touche).
    [['btnCall', 'call'], ['btnPut', 'put']].forEach(function (pair) {
      var b = $(pair[0]);
      if (!b || b.__oroTouch) return;
      b.__oroTouch = true;
      b.addEventListener('touchend', function (e) {
        var tch = e.changedTouches && e.changedTouches[0];
        if (!tch) return;
        var r = b.getBoundingClientRect();
        if (tch.clientX < r.left || tch.clientX > r.right || tch.clientY < r.top || tch.clientY > r.bottom) return;
        b.__oroTouchAt = Date.now();
        try { if (e.cancelable) e.preventDefault(); } catch (eP) { /* ignore */ }
        try { execute(pair[1]); } catch (eX) { try { console.warn(eX); } catch (e0) { /* ignore */ } }
      }, { passive: false });
    });
    document.querySelectorAll('.asset-chip').forEach(function (chip) {
      hook(chip, function () {
        var u = user();
        if (u) selectAsset(chip.dataset.asset);
      });
    });
    document.querySelectorAll('.dur-chip').forEach(function (chip) {
      hook(chip, function () {
        var u2 = user();
        if (!u2) return;
        u2.duration = Number(chip.dataset.dur);
        D6.Store.saveUser(u2);
        updateDurationUi();
      });
    });
    document.querySelectorAll('.odds-chip').forEach(function (chip) {
      hook(chip, function () { setOdds(chip.dataset.odds); });
    });
    window.oroUi = {
      deposit: function () { try { openDeposit(); } catch (e) { /* ignore */ } },
      // v2414 — bouton « Jouer en démo » du Top 25 (Portail).
      mode: function (m) { try { switchMode(m === 'real' ? 'real' : 'demo'); } catch (e) { /* ignore */ } },
      call: function () { try { execute('call'); } catch (e) { /* ignore */ } },
      put: function () { try { execute('put'); } catch (e) { /* ignore */ } },
      asset: function (el) {
        try {
          var n = el && el.closest ? el.closest('[data-asset]') : el;
          var id = n && n.getAttribute && n.getAttribute('data-asset');
          if (id && user()) selectAsset(id);
        } catch (e) { /* ignore */ }
      },
      dur: function (el) {
        try {
          var n = el && el.closest ? el.closest('[data-dur]') : el;
          var u2 = user();
          if (!u2 || !n) return;
          u2.duration = Number(n.getAttribute('data-dur'));
          D6.Store.saveUser(u2);
          updateDurationUi();
        } catch (e) { /* ignore */ }
      },
      odds: function (el) {
        try {
          var n = el && el.closest ? el.closest('[data-odds]') : el;
          if (n) setOdds(n.getAttribute('data-odds'));
        } catch (e) { /* ignore */ }
      }
    };
  }

  // v2452 — Nouveau terminal (téléphone debout) : ◀ ▶ font tourner les durées 5s → 10s → 30s → 1 min → 5 min → 10 min.
  document.addEventListener('click', function (e) {
    var nav = e.target && e.target.closest ? e.target.closest('.dur-nav') : null;
    if (!nav) return;
    e.preventDefault();
    try {
      var chips = Array.prototype.slice.call(document.querySelectorAll('#tradeWrap .dur-row .dur-chip'));
      if (!chips.length) return;
      var cur = chips.findIndex(function (c) { return c.classList.contains('on'); });
      if (cur < 0) cur = 0;
      var step = Number(nav.getAttribute('data-step')) || 1;
      var next = chips[(cur + step + chips.length) % chips.length];
      if (window.oroUi && window.oroUi.dur) window.oroUi.dur(next);
      nav.classList.add('hit');
      setTimeout(function () { nav.classList.remove('hit'); }, 160);
    } catch (eNav) { /* ignore */ }
  });

  function bindTrade() {
    function onClick(el, fn) {
      if (!el || typeof fn !== 'function') return;
      el.addEventListener('click', function (e) {
        try { fn(e); } catch (err) { try { console.warn(err); } catch (e0) { /* ignore */ } }
      });
    }
    onClick($('modeDemo'), function () { switchMode('demo'); });
    onClick($('modeReal'), function () { switchMode('real'); });
    onClick($('fsBtnDemo'), function () { switchMode('demo'); });
    onClick($('fsBtnReal'), function () {
      // Non inscrit : on quitte d'abord le plein écran (sinon il reste par-dessus l'inscription sur téléphone).
      if (isGuest()) { leaveTradeFullscreen(); requireAccount(); return; }
      switchMode('real');
    });
    document.querySelectorAll('.asset-chip').forEach(function (chip) {
      chip.addEventListener('click', function (e) {
        e.preventDefault();
        var u = user();
        if (!u) return;
        selectAsset(chip.dataset.asset);
      });
    });
    document.querySelectorAll('.dur-chip').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var u = user();
        if (!u) return;
        u.duration = Number(chip.dataset.dur); D6.Store.saveUser(u); updateDurationUi();
      });
    });
    document.querySelectorAll('.odds-chip').forEach(function (chip) {
      chip.addEventListener('click', function () {
        setOdds(chip.dataset.odds);
      });
    });
    document.querySelectorAll('.qbtn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.classList.contains('stake-preset')) {
          var preset = D6.roundMoney(Number(btn.dataset.stake) || 0);
          if (preset > 0) {
            var u0 = user();
            var cap0 = D6.Store.balanceOf(u0);
            stake = Math.min(preset, cap0 > 0 ? cap0 : preset);
            var min0 = D6.CONFIG.MIN_STAKE || 1;
            if (stake < min0) stake = min0;
            if ($('inputStake')) $('inputStake').value = stake;
            btn.classList.add('hit');
            setTimeout(function () { btn.classList.remove('hit'); }, 160);
            updatePayoutUi();
          }
          return;
        }
        var add = Number(btn.dataset.add || 0);
        var a = btn.dataset.a;
        var u = user();
        var cap = D6.Store.balanceOf(u);
        var min = D6.CONFIG.MIN_STAKE || 1;
        var stakeEl = $('inputStake');
        stake = Math.max(0, D6.roundMoney(Number(stakeEl ? stakeEl.value : stake) || stake || 0));
        if (a === 'back') {
          var digits = String(Math.floor(stake || 0));
          digits = digits.length <= 1 ? '0' : digits.slice(0, -1);
          stake = D6.roundMoney(Number(digits) || 0);
        } else if (add) {
          // Strict +N depuis la valeur affichée (0 ou vide → 1, pas 2).
          stake = D6.roundMoney((stake || 0) + add);
        } else if (a === 'x2') {
          stake = D6.roundMoney(Math.max(min, stake || min) * 2);
        } else if (a === 'half') {
          stake = Math.max(D6.roundMoney(Math.max(stake, min) / 2), min);
        }
        if (a !== 'back') {
          if (cap > 0 && stake > cap) stake = cap;
          // « − » descend jusqu'à 0 comme la touche effacer ; les autres boutons gardent la mise minimum.
          if (add < 0) { if (stake < 0) stake = 0; }
          else if (stake < min) stake = min;
        }
        if (stakeEl) stakeEl.value = stake;
        btn.classList.add('hit');
        setTimeout(function () { btn.classList.remove('hit'); }, 180);
        updatePayoutUi();
      });
    });
    if ($('inputStake')) {
      var stakeLastGood = D6.CONFIG.MIN_STAKE || 1;
      $('inputStake').addEventListener('input', function () {
        stake = Math.max(0, D6.roundMoney(Number(this.value) || 0));
        if (stake > 0) stakeLastGood = stake;
        updatePayoutUi();
      });
      // La case de mise ne reste jamais vide : clavier effacé, ou virgule refusée par l'iPhone (« 1,5 ») →
      // en quittant la case, on remet la dernière mise valable (sinon la mise minimum).
      var stakeRefill = function () {
        var el = $('inputStake');
        if (!el) return;
        var bad = el.validity && el.validity.badInput;
        if (String(el.value).trim() !== '' && !bad) return;
        stake = stakeLastGood || D6.CONFIG.MIN_STAKE || 1;
        el.value = stake;
        updatePayoutUi();
      };
      $('inputStake').addEventListener('blur', stakeRefill);
      $('inputStake').addEventListener('change', stakeRefill);
      // v2551 — clavier refermé (iPhone surtout) : l'écran restait remonté et il fallait actualiser. On le remet
      // à sa place tout seul, seulement sur l'écran de trading et seulement s'il n'y a plus de case en saisie.
      var kbBackT = 0;
      var kbBack = function () {
        clearTimeout(kbBackT);
        kbBackT = setTimeout(function () {
          try {
            var ae = document.activeElement;
            if (ae && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName)) return;
            var st = $('screenTrade');
            if (!st || st.classList.contains('hidden')) return;
            if (document.querySelector('.modal-backdrop.active')) return;
            if (window.scrollY || window.pageYOffset || document.documentElement.scrollTop || document.body.scrollTop) {
              window.scrollTo(0, 0);
              document.documentElement.scrollTop = 0;
              document.body.scrollTop = 0;
            }
            ['screenTrade', 'tradeWrap', 'fsTradeOverlay'].forEach(function (id) {
              var el = $(id);
              if (el && el.scrollTop) el.scrollTop = 0;
            });
            var shell = document.querySelector('.trade-shell');
            if (shell && shell.scrollTop) shell.scrollTop = 0;
          } catch (eKb) { /* ignore */ }
        }, 120);
      };
      $('inputStake').addEventListener('blur', function () { kbBack(); setTimeout(kbBack, 400); });
      if (window.visualViewport) {
        var vvLastH = window.visualViewport.height;
        window.visualViewport.addEventListener('resize', function () {
          var h = window.visualViewport.height;
          if (h > vvLastH + 60) kbBack();
          vvLastH = h;
        });
      }
      // Passage plein écran / rotation : la case change de largeur → on réajuste la taille du chiffre.
      try {
        if (window.ResizeObserver) {
          var stakeRoW = 0;
          // 2026-11-21 (propriétaire : « la mise et le gain vibrent, deviennent flous ») : on suit la largeur EXTÉRIEURE
          // de la case. Avant : contentRect (sans le retrait) → placeStakeCur change le retrait à gauche, la largeur intérieure
          // change, l'observateur relançait le réglage ≈ 40 fois par seconde (taille du chiffre qui saute entre 2 valeurs).
          new ResizeObserver(function () {
            var w = Math.round($('inputStake').offsetWidth || 0);
            if (w === stakeRoW) return;
            stakeRoW = w;
            fitStakeText($('inputStake'));
          }).observe($('inputStake'));
        }
      } catch (eRoS) { /* ignore */ }
    }
    function tap(el, fn) {
      if (!el) return;
      var last = 0;
      el.addEventListener('click', function () {
        var now = Date.now();
        if (now - last < 280) return;
        last = now;
        try { fn(); } catch (eTap) { try { console.warn(eTap); } catch (e1) { /* ignore */ } }
      });
    }
    /* BUY/SELL : un seul branchement (hook dans bindGlobalTradeClicks). */
    try { paintDepositLabel(); } catch (eDepBtn) { /* ignore */ }
    onClick($('btnOpenDeposit'), function () { openDeposit(); });
    onClick($('balanceCard'), function (e) {
      if (e && e.target && e.target.closest && e.target.closest('#btnDemoTopup, .bal-plus')) return;
      refreshRemoteVault();
    });
    onClick($('fsTopBalance'), function () { refreshRemoteVault(); });
    onClick($('btnProfile'), function (e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      returnToProfile = false;
      openDrawer();
    });
    onClick($('btnCloseDrawer'), closeDrawer);
    onClick($('drawerBackdrop'), function () {
      if (profileSubModalOpen()) return;
      closeDrawer();
    });
    function openHistorySheet(forceMode) {
      renderHistorySheet(forceMode);
      openModal('historySheet');
    }
    function bindHistDrawer(btn, mode) {
      if (!btn) return;
      var last = 0;
      function go() {
        var now = Date.now();
        if (now - last < 400) return;
        last = now;
        returnToProfile = true;
        openHistorySheet(typeof mode === 'function' ? mode() : mode);
      }
      btn.addEventListener('click', function (e) {
        if (e) { e.preventDefault(); e.stopPropagation(); }
        go();
      });
      if (IS_ANDROID) {
        btn.addEventListener('touchend', function (e) {
          if (e && e.cancelable) e.preventDefault();
          go();
        }, { passive: false });
      }
    }
    // v2520 — l'historique s'ouvre sur le mode où joue le joueur (avant : toujours « Réel », même en démo).
    bindHistDrawer($('btnHistTrade'), function () { var hu = user(); return hu && hu.mode === 'real' ? 'real' : 'demo'; });
    document.querySelectorAll('.hist-tab').forEach(function (btn) {
      if (btn._oroBound) return;
      btn._oroBound = true;
      bindAndroidTap(btn, function () {
        renderHistorySheet(btn.getAttribute('data-hist-mode') || 'real');
      });
    });
  }

  function bindModals() {
    function openTerms(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      openModal('termsModal');
      if (window.oroInstSlots) window.oroInstSlots(); // bouton « Installer » du bas : à jour (langue, appli déjà installée…)
    }
    if ($('btnOpenTerms')) {
      $('btnOpenTerms').addEventListener('click', openTerms);
      $('btnOpenTerms').addEventListener('pointerdown', function (e) { e.stopPropagation(); });
    }
    if ($('btnHelpTerms')) bindAndroidTap($('btnHelpTerms'), openTerms);
    // v2605 — « Confidentialité » (Aide) : la page publique dans la langue du joueur, dans un onglet à part
    // (le jeu reste ouvert derrière).
    function openPrivacy(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      var lg = (D6.I18N && D6.I18N.lang) || 'fr';
      var url = '/confidentialite/?lang=' + encodeURIComponent(lg);
      var w = null;
      try { w = window.open(url, '_blank'); } catch (eP) { w = null; }
      if (!w) location.href = url;
    }
    if ($('btnHelpPrivacy')) bindAndroidTap($('btnHelpPrivacy'), openPrivacy);
    if ($('btnOpenPrivacy')) {
      // Dans la case « 18 ans » : ouvrir la page sans cocher / décocher la case.
      $('btnOpenPrivacy').addEventListener('click', openPrivacy);
      $('btnOpenPrivacy').addEventListener('pointerdown', function (e) { e.stopPropagation(); });
    }
    if ($('closeTerms')) bindAndroidTap($('closeTerms'), function () { closeModal('termsModal'); });
    // v2602 (propriétaire) — fenêtre des Conditions ouverte : l'adresse du navigateur devient /conditions/ (la vraie page
    // publique, à copier et envoyer) ; fermée, l'adresse d'avant revient. Rien d'autre ne change (même fenêtre).
    (function termsUrl() {
      var tm = $('termsModal');
      if (!tm || !window.history || !history.replaceState || !window.MutationObserver) return;
      var before = null, home = null;
      function isOpen() { return tm.classList.contains('active') && tm.style.getPropertyValue('display') !== 'none'; }
      function putBack() {
        // Le bouton « retour » du téléphone (js/back.js) ajoute / retire sa propre étape d'historique : on remet
        // l'adresse d'avant sur l'étape où l'on se retrouve, à plusieurs moments (juste après et après son retour).
        if (isOpen() || !home) return;
        try { if (location.pathname === '/conditions/') history.replaceState(history.state, '', home); } catch (eB) { /* ignore */ }
      }
      function sync() {
        var open = isOpen();
        try {
          if (open && before === null) {
            before = location.pathname + location.search + location.hash;
            home = before;
            history.replaceState(history.state, '', '/conditions/');
          } else if (!open && before !== null) {
            before = null;
            putBack();
            setTimeout(putBack, 120);
            setTimeout(putBack, 450);
          }
        } catch (eU) { /* ignore */ }
      }
      window.addEventListener('popstate', function () { setTimeout(putBack, 0); });
      new MutationObserver(sync).observe(tm, { attributes: true, attributeFilter: ['class', 'style'] });
    })();
    bindAndroidTap($('closeHistorySheet'), function () { closeModal('historySheet'); });
    $('btnOpenPass').addEventListener('click', function () {
      // Fermée par erreur alors qu'un code est en cours (moins de 9 min) : on reprend à la même
      // étape, sans renvoyer de code ni effacer ce qui était saisi.
      if (!(passStep !== 'email' && Date.now() - passSentAt < 9 * 60 * 1000)) resetPassModal();
      openFromProfile('passModal');
    });
    bindAndroidTap($('closePass'), function () { closeModal('passModal'); });
    bindCopyEmail();
    bindEmailChange();
    var passOtpToken = '';
    var passTimer = null;
    var passLeft = 0;
    var passBusy = false;
    var passStep = 'email';
    var passSentAt = 0;

    function setPassStep(step) {
      passStep = step;
      var form = $('formPassword');
      if (form) form.setAttribute('data-step', step);
      if ($('passStepOtp')) $('passStepOtp').classList.toggle('hidden', step === 'email');
      if ($('passStepNew')) $('passStepNew').classList.toggle('hidden', step !== 'password');
      if ($('passStepConfirm')) $('passStepConfirm').classList.toggle('hidden', step !== 'password');
      var btn = $('btnPassPrimary');
      if (btn) {
        var key = step === 'otp' ? 'otpResend' : (step === 'password' ? 'save' : 'sendCode');
        btn.setAttribute('data-i18n', key);
        btn.textContent = t(key);
        btn.type = 'button';
      }
      tickPassTimer();
    }
    function setPassOtpError(msg) {
      var el = $('err-passOtp');
      if (!el) return;
      el.textContent = L(msg) || '';
      el.classList.toggle('on', !!msg);
    }
    function tickPassTimer() {
      var waiting = passLeft > 0;
      var link = $('btnPassResend');
      if (link) {
        link.textContent = waiting
          ? t('otpResendIn').replace('{s}', String(passLeft))
          : t('otpResend');
        link.setAttribute('data-i18n', waiting ? 'otpResendIn' : 'otpResend');
        setResendWait(link, waiting);
      }
      var primary = $('btnPassPrimary');
      if (primary && passStep === 'otp') {
        primary.textContent = waiting
          ? t('otpResendIn').replace('{s}', String(passLeft))
          : t('otpResend');
        primary.setAttribute('data-i18n', waiting ? 'otpResendIn' : 'otpResend');
        setResendWait(primary, waiting);
      } else if (primary) {
        setResendWait(primary, false);
      }
      var wait = $('passOtpTimer');
      if (wait) wait.textContent = '';
    }
    function startPassCountdown(seconds) {
      passLeft = Math.max(0, parseInt(seconds, 10) || 60);
      if (passTimer) clearInterval(passTimer);
      tickPassTimer();
      if (passLeft <= 0) return;
      passTimer = setInterval(function () {
        passLeft -= 1;
        if (passLeft <= 0) { clearInterval(passTimer); passTimer = null; passLeft = 0; }
        tickPassTimer();
      }, 1000);
    }
    function resetPassModal() {
      passOtpToken = '';
      passBusy = false;
      if (passTimer) { clearInterval(passTimer); passTimer = null; }
      passLeft = 0;
      var u = user();
      if ($('passEmail')) $('passEmail').value = (u && u.email) || '';
      if ($('curPass')) $('curPass').value = '';
      if ($('passOtp')) $('passOtp').value = '';
      if ($('newPass')) $('newPass').value = '';
      if ($('newPass2')) $('newPass2').value = '';
      setPassStep('email');
      setPassOtpError('');
      tickPassTimer();
    }
    async function sendPassCode() {
      if (passBusy) return;
      if (passLeft > 0 && passStep === 'otp') return;
      var u = user();
      if (!u) return;
      passBusy = true;
      var res;
      try {
        res = await D6.Auth.requestPasswordOtp(u);
      } finally {
        passBusy = false;
      }
      var wait = cooldownSeconds(res);
      if (res && !res.ok && wait > 0) {
        setPassStep('otp');
        startPassCountdown(wait);
        if ($('passOtp')) $('passOtp').focus();
        return;
      }
      if (!res || !res.ok) {
        if (isWaitReason(res && res.reason)) {
          setPassStep('otp');
          startPassCountdown(wait || 60);
          return;
        }
        setPassOtpError(otpFailText());
        return;
      }
      setPassStep('otp');
      passSentAt = Date.now();
      startPassCountdown(res.resendIn || 60);
      setPassOtpError('');
      if ($('passOtp')) { $('passOtp').value = ''; $('passOtp').focus(); }
      toast(t('codeSent'), 'ok');
    }
    async function verifyPassCode() {
      if (passBusy) return;
      var code = String(($('passOtp') && $('passOtp').value) || '').replace(/\D/g, '').slice(0, 6);
      if (code.length !== 6) return;
      passBusy = true;
      var res;
      try {
        res = await D6.Auth.verifyPasswordOtp(user(), code);
      } finally {
        passBusy = false;
      }
      if (!res || !res.ok) { setPassOtpError(otpFailText()); return; }
      setPassOtpError('');
      passOtpToken = res.otpToken || 'ok';
      if (passTimer) { clearInterval(passTimer); passTimer = null; }
      passLeft = 0;
      tickPassTimer();
      setPassStep('password');
      if ($('newPass')) $('newPass').focus();
    }
    bindAndroidTap($('btnPassPrimary'), function () {
      if (passStep === 'email') sendPassCode();
      else if (passStep === 'otp') sendPassCode();
      else if (passStep === 'password' && $('formPassword')) {
        $('formPassword').dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
      }
    });
    bindAndroidTap($('btnPassResend'), function () { sendPassCode(); });
    if ($('passOtp')) {
      $('passOtp').addEventListener('input', function () {
        var code = String(this.value || '').replace(/\D/g, '').slice(0, 6);
        this.value = code;
        setPassOtpError('');
        if (code.length === 6) verifyPassCode();
      });
    }
    $('formPassword').addEventListener('submit', async function (e) {
      e.preventDefault();
      if (passStep !== 'password') {
        if (passStep === 'email') sendPassCode();
        else if (passStep === 'otp') sendPassCode();
        return;
      }
      if (!passOtpToken) { toast(t('passOtpNeed') || 'Validate the email code', 'err'); return; }
      if ($('newPass2') && $('newPass').value !== $('newPass2').value) {
        toast(t('passMismatch'), 'err');
        return;
      }
      var res = await D6.Auth.changePassword(user(), '', $('newPass').value, passOtpToken);
      if (!res.ok) { toast(res.reason, 'err'); return; }
      resetPassModal();
      closeModal('passModal');
      toast(t('passUpdated') || 'Password updated successfully', 'ok');
    });
    $('btnFinance').addEventListener('click', openFinance);
    // 2026-12-30 (propriétaire) : compte démo affilié — conversion « ≈ … » dans la monnaie choisie par l'admin, sous le solde
    (function () {
      var bal = $('profWalletBal'), loc = $('profWalletLoc');
      if (!bal || !loc || !D6.Api) return;
      var R = { XOF: [600, 'FCFA'], XAF: [600, 'FCFA'], NGN: [1550, 'NGN'], GHS: [15, 'GHS'], KES: [129, 'KES'], UGX: [3700, 'UGX'], TZS: [2600, 'TZS'], CDF: [2850, 'CDF'], GNF: [8600, 'GNF'], MAD: [9.9, 'MAD'], EGP: [50, 'EGP'], ZAR: [18.5, 'ZAR'], IDR: [16300, 'IDR'], INR: [85, 'INR'], PHP: [58, 'PHP'], VND: [25500, 'VND'], TRY: [35, 'TRY'], RUB: [95, 'RUB'], BRL: [5.8, 'BRL'], EUR: [0.92, 'EUR'] };
      var CC = { '+225': 'XOF', '+221': 'XOF', '+226': 'XOF', '+223': 'XOF', '+228': 'XOF', '+229': 'XOF', '+227': 'XOF', '+245': 'XOF', '+237': 'XAF', '+241': 'XAF', '+242': 'XAF', '+236': 'XAF', '+235': 'XAF', '+240': 'XAF', '+234': 'NGN', '+233': 'GHS', '+254': 'KES', '+256': 'UGX', '+255': 'TZS', '+243': 'CDF', '+224': 'GNF', '+212': 'MAD', '+20': 'EGP', '+27': 'ZAR', '+62': 'IDR', '+91': 'INR', '+63': 'PHP', '+84': 'VND', '+90': 'TRY', '+7': 'RUB', '+55': 'BRL', '+33': 'EUR', '+32': 'EUR', '+49': 'EUR', '+34': 'EUR', '+39': 'EUR', '+351': 'EUR' };
      var cur = '';
      // aussi sur l'écran principal : sous « COMPTE RÉEL » (en haut) et en plein écran
      var tops = [['modeRealAmt', 'modeReal'], ['fsRealAmt', 'fsBtnReal']].map(function (pr) {
        var a = $(pr[0]), btn = $(pr[1]); if (!a || !btn) return null;
        var s = document.createElement('span'); s.className = 'mb-loc'; s.hidden = true; a.insertAdjacentElement('afterend', s);
        return [a, s];
      }).filter(Boolean);
      var fmt = function (usd, r) {
        var v = usd * r[0];
        return '≈ ' + (v >= 100 ? Math.round(v).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '\u00a0') : v.toFixed(2)) + '\u00a0' + r[1];
      };
      var num = function (el) { return parseFloat(String(el.textContent || '').replace(/[^0-9.]/g, '')) || 0; };
      var paint = function () {
        var r = R[cur];
        document.documentElement.classList.toggle('aff-cur', !!r);
        if (!r) { loc.hidden = true; loc.textContent = ''; tops.forEach(function (t) { t[1].hidden = true; t[1].textContent = ''; }); return; }
        loc.textContent = fmt(num(bal), r); loc.hidden = false;
        tops.forEach(function (t) { var x = fmt(num(t[0]), r); if (t[1].textContent !== x) t[1].textContent = x; t[1].hidden = false; });
      };
      D6.affCurSet = function (c) { cur = R[c] ? c : ''; paint(); }; // essais
      try { var mo = new MutationObserver(paint); mo.observe(bal, { childList: true, characterData: true, subtree: true }); tops.forEach(function (t) { mo.observe(t[0], { childList: true, characterData: true, subtree: true }); }); } catch (eM) { /* ignore */ }
      var ask = function () {
        var u = user(); if (!u || isGuest(u)) { cur = ''; paint(); return; }
        D6.Api.post('affCur', {}, 15000).then(function (j) {
          var c = j && j.cur || 'off';
          if (c === 'auto') c = CC[String((j && j.cc) || (u.countryCode || ''))] || '';
          cur = R[c] ? c : ''; paint();
        }).catch(function () { /* ignore */ });
      };
      ask(); setTimeout(ask, 4000);
      document.addEventListener('visibilitychange', function () { if (!document.hidden) ask(); });
      if ($('btnProfile')) $('btnProfile').addEventListener('click', function () { setTimeout(ask, 300); });
    })();
    // 2026-12-29 (propriétaire) : profil — « Historique » et « Sécurité du compte » ouvrent 2 choix (mêmes pages qu'avant).
    [['btnAcctSec', 'secPickModal']].forEach(function (pr) {
      var b = $(pr[0]), m = $(pr[1]);
      if (!b || !m) return;
      b.addEventListener('click', function () {
        openModal(pr[1]);
        // chaque choix sur UNE ligne : le texte rapetisse juste assez (jamais superposé, jamais coupé)
        requestAnimationFrame(function () {
          m.querySelectorAll('.prof-pick-list .di-label').forEach(function (l) { l.style.removeProperty('font-size'); });
          m.querySelectorAll('.prof-pick-list .di-label').forEach(function (l) {
            var f = parseFloat(getComputedStyle(l).fontSize) || 15, n = 0;
            while (l.scrollWidth > l.clientWidth + 0.5 && f > 10 && n++ < 30) { f -= 0.5; l.style.setProperty('font-size', f + 'px', 'important'); }
          });
        });
      });
      m.addEventListener('click', function (ev) {
        if (ev.target === m || ev.target.closest('.prof-pick-list button, .prof-pick-x')) setTimeout(function () { closeModal(pr[1]); }, 0);
      });
    });
    (function () {
      var nb = $('btnNotifRow'), sub = $('notifSub');
      if (!nb || !sub) return;
      var P = function () { return window.D6 && D6.Push; };
      var paint = function (st) {
        nb.classList.toggle('on', st === 'on');
        nb.setAttribute('aria-checked', st === 'on' ? 'true' : 'false');
        var key = st === 'on' ? 'notifOn' : st === 'off' ? 'notifOff' : st === 'blocked' ? 'notifBlocked' : 'notifInstall';
        sub.setAttribute('data-i18n', key); sub.textContent = t(key);
        sub.classList.toggle('di-inst', st === 'install'); // petit logo « télécharger » devant « Installe… »
        // la petite ligne tient TOUJOURS sur une ligne : elle rapetisse juste assez (jamais coupée, jamais sur le titre)
        sub.style.removeProperty('font-size');
        requestAnimationFrame(function () {
          if (!sub.clientWidth) return;
          var f = parseFloat(getComputedStyle(sub).fontSize) || 11, n = 0;
          while (sub.scrollWidth > sub.clientWidth + 0.5 && f > 8 && n++ < 30) { f -= 0.25; sub.style.setProperty('font-size', f + 'px', 'important'); }
        });
      };
      var refresh = function () {
        var p = P();
        if (!p || !p.isApp || !p.isApp()) { paint('install'); return; }
        if ('Notification' in window && Notification.permission === 'denied') { paint('blocked'); return; }
        p.on().then(function (v) { paint(v ? 'on' : 'off'); });
      };
      nb.addEventListener('click', function () {
        var p = P();
        if (!p || !p.isApp || !p.isApp()) { try { if (D6.install) D6.install(); } catch (e) { /* ignore */ } return; }
        if (nb.classList.contains('on')) { paint('off'); p.disable().then(refresh); }
        else { paint('on'); p.enable().then(refresh); }
      });
      refresh(); setTimeout(refresh, 1500);
      if ($('btnProfile')) $('btnProfile').addEventListener('click', function () { setTimeout(refresh, 450); });
      document.addEventListener('oro:lang', refresh);
      document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
    })();
    $('btnFinance').addEventListener('pointerup', openFinance);
    function openFinance(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      if (openFinance._lock && Date.now() - openFinance._lock < 400) return;
      openFinance._lock = Date.now();
      openFromProfile('financeModal');
      fillFinanceHistory();
    }
    bindAndroidTap($('closeFinance'), function () { closeModal('financeModal'); });
    $('btnWithdraw').addEventListener('click', function () { openWithdraw(); });
    bindAndroidTap($('closeWithdraw'), function () { closeModal('withdrawModal'); });
    bindAndroidTap($('closeDeposit'), function () {
      abandonUnconfirmedDeposit();
      resetOxaWallet();
      depositSendConfirmed = false;
      closeModal('depositModal');
    });
    if ($('payMethodCard')) $('payMethodCard').addEventListener('click', function () { setDepositPayMethod('card'); });
    if ($('btnCardOnly')) $('btnCardOnly').addEventListener('click', function () { if (gpOn) { startGeniusDeposit('card'); return; } if (!depositing) confirmDeposit({ cardOnly: true }); });
    if ($('payMethodUsdt')) $('payMethodUsdt').addEventListener('click', function () { setDepositPayMethod('usdt'); });
    if ($('btnExpressCrypto')) bindAndroidTap($('btnExpressCrypto'), function () { openDeposit(); }); // v2758 : « Recharger » ouvre la page de recharge (Wave, cartes, crypto…)
    if ($('oxaCoinBtn')) {
      bindAndroidTap($('oxaCoinBtn'), function () {
        var menu = $('oxaCoinMenu');
        var open = menu && menu.classList.contains('hidden');
        if (open) {
          fillOxaCoinList(($('oxaCoinSearch') && $('oxaCoinSearch').value) || '');
          menu.classList.remove('hidden');
          $('oxaCoinBtn').setAttribute('aria-expanded', 'true');
          // 2026-11-12 (propriétaire) : la liste couvre proprement tout l'écran du dessous (réseaux, adresse cachés derrière)
          document.documentElement.classList.add('oxa-dd-open');
          if ($('oxaCoinSearch')) $('oxaCoinSearch').focus();
        } else closeOxaMenus();
      });
    }
    // v2758 (propriétaire) : une croix « × » bien visible pour vider les champs de recherche
    ['oxaCoinSearch', 'affSearch'].forEach(function (id) {
      var inp = $(id);
      if (!inp || inp.getAttribute('data-clear')) return;
      inp.setAttribute('data-clear', '1');
      var w = document.createElement('span'); w.className = 'srch-wrap';
      inp.parentNode.insertBefore(w, inp); w.appendChild(inp);
      var x = document.createElement('button'); x.type = 'button'; x.className = 'srch-x'; x.setAttribute('aria-label', '×'); x.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17"/></svg>';
      w.appendChild(x);
      var sync = function () { w.classList.toggle('has-v', !!inp.value); };
      inp.addEventListener('input', sync);
      x.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); inp.value = ''; inp.dispatchEvent(new Event('input', { bubbles: true })); inp.focus(); });
      sync();
    });
    if ($('oxaCoinSearch')) {
      $('oxaCoinSearch').addEventListener('input', function () { fillOxaCoinList(this.value); });
    }
    if ($('oxaCoinList')) {
      $('oxaCoinList').addEventListener('click', function (e) {
        var opt = e.target && e.target.closest ? e.target.closest('[data-asset]') : null;
        if (!opt) return;
        oxaAsset = opt.getAttribute('data-asset') || 'usdt';
        var meta = oxaMeta(oxaAsset);
        oxaNet = (meta.nets && meta.nets[0]) || '';
        oxaCoin = oxaCoinKey();
        paintOxaCoinBtn();
        syncOxaNetUi();
        enforceOxaMin();
        syncOxaLabels();
        closeOxaMenus();
        clearCryptoPreview();
        paintOxaAddrLabel();
        var preview = cachedOxaAddr();
        if (preview) paintPreviewAddr(preview);
        else showCryptoInvoice(false);
      });
    }
    document.querySelectorAll('#oxaNets .oxa-net').forEach(function (btn) {
      bindAndroidTap(btn, function () {
        oxaNet = btn.getAttribute('data-net') || 'TRC20';
        oxaCoin = oxaCoinKey();
        syncOxaNetUi();
        clearCryptoPreview();
        paintOxaAddrLabel();
        var preview = cachedOxaAddr();
        if (preview) paintPreviewAddr(preview);
        else showCryptoInvoice(false);
      });
    });
    document.addEventListener('click', function (e) {
      if (!$('oxaPickWrap') || $('oxaPickWrap').classList.contains('hidden')) return;
      if (e.target && e.target.closest && (e.target.closest('#oxaPickWrap') || e.target.closest('#oxaCoinBtn') || e.target.closest('#oxaCoinMenu'))) return; // 2026-11-12 : la flèche referme bien la liste
      closeOxaMenus();
    }, true);
    // 2026-11-12 (propriétaire) : liste ouverte → un toucher en dehors de la liste (et du bouton) la ferme, sans quitter la page.
    document.addEventListener('pointerdown', function (e) {
      var menu = $('oxaCoinMenu');
      if (!menu || menu.classList.contains('hidden')) return;
      var tgt = e.target;
      if (tgt && tgt.closest && (tgt.closest('#oxaCoinMenu') || tgt.closest('#oxaCoinBtn'))) return;
      closeOxaMenus();
      closeOxaMenus.at = Date.now(); // le « clic » qui suit (ex. sur Retour) ne doit pas quitter la page
    }, true); // v2469 — capture : sur Android la fenêtre arrête les clics (le menu des cryptos ne se fermait pas).
    if ($('btnUsdtCopy')) bindAndroidTap($('btnUsdtCopy'), function () { copyUsdtAddr(); });
    if ($('btnUsdtBack')) bindAndroidTap($('btnUsdtBack'), function () {
      // 2026-11-12 (propriétaire) : liste des cryptos ouverte → « Retour » ferme seulement la liste (on reste sur l'adresse)
      if ($('oxaCoinMenu') && !$('oxaCoinMenu').classList.contains('hidden')) { closeOxaMenus(); return; }
      if (closeOxaMenus.at && Date.now() - closeOxaMenus.at < 700) return;
      abandonUnconfirmedDeposit();
      resetOxaWallet();
      depositSendConfirmed = false;
      setDepositPayMethod('card');
    });
    if ($('btnUsdtOk')) $('btnUsdtOk').addEventListener('click', function (e) {
      e.preventDefault();
      stopOxaPoll();
      closeModal('depositModal');
      showDepositStep('select');
    });
    if ($('btnDepositCheck')) $('btnDepositCheck').addEventListener('click', function () { checkDepositNow(true); });
    if ($('btnDepositWaitClose')) {
      bindAndroidTap($('btnDepositWaitClose'), function () { closeModal('depositWaitModal'); });
    }
    // v2676 : « Live » ouvre la page Live (actualités + conversation) ; l'ancien formulaire reste pour l'e-mail.
    if ($('btnHelp')) $('btnHelp').addEventListener('click', function () { if (D6.Live && D6.Live.open) D6.Live.open(); else openModal('helpModal'); });
    if ($('closeHelp')) bindAndroidTap($('closeHelp'), function () { closeModal('helpModal'); });
    if ($('formHelp')) {
      $('formHelp').addEventListener('submit', async function (e) {
        e.preventDefault();
        var email = ($('helpEmail') && $('helpEmail').value) || '';
        var subject = ($('helpSubject') && $('helpSubject').value) || '';
        var message = ($('helpMessage') && $('helpMessage').value) || '';
        if (!email || !subject || !message) return;
        // Avec ou sans compte : le message part toujours (le serveur limite les abus).
        var res = D6.Api ? await D6.Api.post('supportMessage', { email: email, subject: subject, message: message }) : null;
        if (!res || !res.ok) { toast((res && res.reason) || (t('helpRetry') !== 'helpRetry' ? t('helpRetry') : 'Envoi impossible pour le moment, réessayez dans un instant.'), 'err'); return; }
        closeModal('helpModal');
        if ($('helpEmail')) $('helpEmail').value = '';
        $('helpSubject').value = '';
        $('helpMessage').value = '';
        toast(t('helpSent'), 'ok');
      });
    }
    if ($('closeDepositSuccess')) bindAndroidTap($('closeDepositSuccess'), function () { closeModal('depositSuccessModal'); });
    if ($('btnDepositSuccessOk')) bindAndroidTap($('btnDepositSuccessOk'), function () { closeModal('depositSuccessModal'); });
    bindImmediateClose($('closeTip'), function () { markTipClosed(); closeModal('tipModal'); });
    bindImmediateClose($('btnTipOk'), function () { markTipClosed(); closeModal('tipModal'); });
    if ($('closeForgot')) bindAndroidTap($('closeForgot'), function () { closeModal('forgotModal'); });
    if ($('closeIosInstall')) bindAndroidTap($('closeIosInstall'), function () { closeModal('iosInstallModal'); });
    if ($('btnIosInstallOk')) bindAndroidTap($('btnIosInstallOk'), function () { closeModal('iosInstallModal'); });

    // Android : tap sur l'overlay ferme la modale (sans toucher au contenu).
    if (IS_ANDROID) {
      document.querySelectorAll('.modal-backdrop').forEach(function (bd) {
        function closeIfOverlay(e) {
          if (!e || e.target !== bd) return;
          if (isStickyModal(bd)) return;
          if (e.cancelable) e.preventDefault();
          if (bd.id) closeModal(bd.id);
        }
        bd.addEventListener('click', closeIfOverlay);
        bd.addEventListener('touchend', closeIfOverlay, { passive: false });
        var box = bd.querySelector('.modal-box');
        if (box) {
          box.addEventListener('click', function (e) { e.stopPropagation(); });
          box.addEventListener('touchend', function (e) { e.stopPropagation(); }, { passive: true });
        }
      });
    }

    if ($('depositAmt')) {
      $('depositAmt').addEventListener('input', function () {
        this.value = String(this.value || '').replace(/[^\d.]/g, '');
        // 2026-11-12 (revue) : le message « dépôt minimum » disparaît dès qu'on corrige le montant
        var eA = $('err-depositAmt'); if (eA && Number(this.value) >= 1) { eA.textContent = ''; eA.classList.remove('on'); }
        var n = Number(this.value);
        document.querySelectorAll('.dep-amt-chip').forEach(function (chip) {
          chip.classList.toggle('on', Number(chip.getAttribute('data-amt')) === n);
        });
      });
    }
    document.querySelectorAll('.dep-amt-chip').forEach(function (chip) {
      chip.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        setDepositAmt(chip.getAttribute('data-amt'));
        document.querySelectorAll('.dep-amt-chip').forEach(function (c) {
          c.classList.toggle('on', c === chip);
        });
      });
    });
    if ($('btnWdBack')) {
      $('btnWdBack').addEventListener('click', function (e) {
        if (e) {
          e.preventDefault();
          e.stopPropagation();
          if (e.stopImmediatePropagation) e.stopImmediatePropagation();
        }
        selectedOp = '';
        if ($('wdMethod')) $('wdMethod').value = '';
        document.querySelectorAll('.wd-card').forEach(function (el) { el.classList.remove('on'); });
        showWithdrawStep('grid');
      });
      $('btnWdBack').addEventListener('touchstart', function (e) {
        if (e && e.cancelable) e.preventDefault();
        if (e) e.stopPropagation();
        selectedOp = '';
        if ($('wdMethod')) $('wdMethod').value = '';
        document.querySelectorAll('.wd-card').forEach(function (el) { el.classList.remove('on'); });
        showWithdrawStep('grid');
      }, { passive: false });
    }
    $('btnConfirmDeposit').addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      onConfirmDepositClick();
    });
    if ($('closePayFrame')) {
      $('closePayFrame').addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closePayFrame(false);
      });
    }
    if ($('btnMomoDeposit')) {
      $('btnMomoDeposit').addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        startMomoDeposit();
      });
    }
    document.querySelectorAll('.wd-card').forEach(function (card) {
      card.addEventListener('click', function () {
        setWithdrawMethod(card.getAttribute('data-wd') || 'usdt');
      });
    });
    if ($('wdCardNumber')) {
      $('wdCardNumber').addEventListener('input', function () {
        this.value = String(this.value || '').replace(/\D/g, '').slice(0, 16);
      });
    }
    if ($('wdOtpCode')) {
      $('wdOtpCode').addEventListener('input', function () {
        this.value = String(this.value || '').replace(/\D/g, '').slice(0, 6);
      });
    }
    if ($('btnWdOtpResend')) {
      bindAndroidTap($('btnWdOtpResend'), function () { resendWithdrawOtp(); });
    }
    if ($('closeWdConfirm')) $('closeWdConfirm').addEventListener('click', function () { closeModal('wdConfirmModal'); });
    if ($('btnWdConfirmOk')) $('btnWdConfirmOk').addEventListener('click', function () { closeModal('wdConfirmModal'); });
    function wdOtpUiSeconds(sent) {
      var n = Number(sent && (sent.resendIn != null ? sent.resendIn : sent.retryIn));
      if (!isFinite(n) || n <= 0) n = 60;
      if (n > 60) n = 60;
      return n;
    }
    function updateWdOtpResendUi() {
      var btn = $('btnWdOtpResend');
      if (!btn) return;
      var waiting = wdOtpPending && wdOtpLeft > 0;
      btn.textContent = waiting
        ? t('otpResendIn').replace('{s}', String(wdOtpLeft))
        : t('otpResend');
      btn.setAttribute('data-i18n', waiting ? 'otpResendIn' : 'otpResend');
      btn.disabled = !!waiting;
      if (typeof setResendWait === 'function') setResendWait(btn, waiting);
    }
    function refreshWdOtpHint() {
      var hint = $('wdOtpHint');
      if (hint) hint.textContent = t('wdOtpHint');
      updateWdOtpResendUi();
    }
    function showWdOtpField() {
      if ($('wdOtpField')) $('wdOtpField').classList.remove('hidden');
      refreshWdOtpHint();
    }
    function tickWdOtp() {
      if (wdOtpLeft <= 0) {
        if (wdOtpTimer) { clearInterval(wdOtpTimer); wdOtpTimer = null; }
        refreshWdOtpHint();
        return;
      }
      wdOtpLeft -= 1;
      refreshWdOtpHint();
    }
    var wdResending = false;
    async function resendWithdrawOtp() {
      if (wdResending) return;
      wdResending = true;
      try { await resendWithdrawOtpNow(); } finally { wdResending = false; }
    }
    async function resendWithdrawOtpNow() {
      if (wdOtpLeft > 0) return;
      var btn = $('btnWdOtpResend');
      if (btn && typeof setResendWait === 'function') setResendWait(btn, true);
      var sent = await D6.Api.post('withdrawOtp', {});
      if (watchBan(sent)) return;
      if (sent && sent.needDep) { needDepCard(); return; } // 2026-10-25 : jamais déposé
      if (!sent || !sent.ok) {
        if (sent && sent.cooldown) {
          wdOtpPending = true;
          wdOtpLeft = wdOtpUiSeconds(sent);
          showWdOtpField();
          if (wdOtpTimer) clearInterval(wdOtpTimer);
          wdOtpTimer = setInterval(tickWdOtp, 1000);
          return;
        }
        toast((sent && sent.reason) || t('wdOtpErr'), 'err');
        updateWdOtpResendUi();
        return;
      }
      wdOtpPending = true;
      wdOtpLeft = wdOtpUiSeconds(sent);
      showWdOtpField();
      if (wdOtpTimer) clearInterval(wdOtpTimer);
      wdOtpTimer = setInterval(tickWdOtp, 1000);
      toast(t('wdOtpSent'), 'ok');
      if ($('wdOtpCode')) $('wdOtpCode').focus();
    }
    function showWithdrawConfirm(id, amount) {
      if ($('wdConfirmId')) $('wdConfirmId').textContent = id || '—';
      if ($('wdConfirmAmt')) $('wdConfirmAmt').textContent = D6.fmtFCFA(amount || 0);
      if ($('wdConfirmStatus')) $('wdConfirmStatus').textContent = t('wdConfirmStatus');
      openModal('wdConfirmModal');
    }
    // 2026-11-13 (revue avant la publicité) : un double toucher envoyait 2 demandes (2 codes par e-mail, 2 retraits → message
    // d'erreur par-dessus « Demande reçue »). Le bouton est bloqué tant que la demande est en cours.
    var wdSending = false;
    $('btnSendWithdraw').addEventListener('click', async function () {
      if (wdSending) return;
      var bW = this; wdSending = true; bW.disabled = true;
      try { await sendWithdrawNow(); } finally { wdSending = false; bW.disabled = false; }
    });
    async function sendWithdrawNow() {
      var u = user();
      if (!u || !requireAccount()) return;
      var amount = D6.roundMoney(Number($('withdrawAmt').value) || 0);
      var method = ($('wdMethod') && $('wdMethod').value) || selectedOp || 'usdt';
      selectedOp = method;
      var isMobile = !!WD_MOBILE[method];
      var destination = '';
      var name = (u.displayName || 'Client').trim();
      var dial = WD_DIAL_LOCK[method] || '+1';
      if (isMobile) {
        destination = String(($('wdPhone') && $('wdPhone').value) || '').trim();
        if (!WD_NO_NAME[method]) name = String(($('wdFullName') && $('wdFullName').value) || '').trim();
        dial =String(($('wdDial') && $('wdDial').value) || WD_DIAL_LOCK[method] || '+1');
      } else if (method === 'upi') {
        dial = '+91';
        destination = String(($('wdDestination') && $('wdDestination').value) || '').trim();
      } else if (method === 'card') {
        destination = String(($('wdCardNumber') && $('wdCardNumber').value) || '').replace(/\D/g, '');
        name = String(($('wdCardName') && $('wdCardName').value) || '').trim();
      } else if (method === 'bank') {
        var bankCountry = String(($('wdBankCountry') && $('wdBankCountry').value) || '').trim();
        var bankName = String(($('wdBankName') && $('wdBankName').value) || '').trim();
        var iban = String(($('wdIban') && $('wdIban').value) || '').trim();
        name = String(($('wdBankHolder') && $('wdBankHolder').value) || '').trim();
        destination = [bankCountry, bankName, iban].filter(Boolean).join(' · ');
        dial = bankCountry || dial;
      } else {
        destination = String(($('wdDestination') && $('wdDestination').value) || '').trim();
      }
      var real = realWithdrawBalance(u);
      if (D6.Api && D6.Api.token && D6.Api.token()) {
        try {
          var liveMe = await D6.Api.post('me', {});
          if (watchBan(liveMe)) return;
          if (liveMe && liveMe.ok && liveMe.vault && liveMe.vault.real != null) {
            var liveReal = Number(liveMe.vault.real);
            if (isFinite(liveReal) && liveReal >= 0) {
              applyOfficialReal(liveReal, { fromMe: true, force: true });
              u = user() || u;
              refreshWithdrawUi();
              real = liveReal;
            }
          }
        } catch (eLive) { /* garde le solde local, le serveur revérifie */ }
      }
      var minWd = minWithdraw();
      var gate = wagerStatus(u);
      var free = u && u.partner ? real : (Number(gate.free != null ? gate.free : real) || 0); // v3628 : compte partenaire
      // 2026-11-12 (revue) : la VRAIE raison d'abord (moyen, minimum, solde), le message « mise 2× ton dépôt » seulement s'il s'applique
      if (!method) { toast(t('wdMethod'), 'err'); return; }
      if (amount < minWd) { toast(formatWdMinErr(minWd), 'err'); return; }
      if (amount > real + 0.009) { toast(t('insufficient'), 'err'); return; }
      if (amount > free + 0.009) { toast(gate.msg, 'err', 5000); return; }
      if (method === 'card') {
        if (destination.length !== 16) { toast(t('wdCardErr'), 'err'); return; }
        if (name.length < 2) { toast(t('wdCardHolder'), 'err'); return; }
      } else if (method === 'bank') {
        if (!String(($('wdBankCountry') && $('wdBankCountry').value) || '').trim()
          || String(($('wdBankName') && $('wdBankName').value) || '').trim().length < 2
          || String(($('wdIban') && $('wdIban').value) || '').trim().length < 8
          || name.length < 2) {
          toast(t('wdDestErr'), 'err');
          return;
        }
      } else if (destination.length < 4) {
        toast(t('wdDestErr'), 'err');
        return;
      }
      var wdNetwork = '';
      if (WD_CRYPTO[method]) {
        destination = destination.replace(/\s+/g, '');
        var nets = WD_NETS[method] || [];
        wdNetwork = nets.length > 1 ? String(($('wdNet') && $('wdNet').value) || '') : (nets[0] || '');
        if (!wdNetwork) { toast(t('wdNetPick'), 'err'); if ($('wdNet')) $('wdNet').focus(); return; }
        if (!wdAddrOk(wdNetwork, destination)) { toast(t('wdAddrBad', { net: WD_NET_NAME[wdNetwork] || wdNetwork }), 'err', 5000); return; }
      }
      if (isMobile && !WD_NO_NAME[method] && name.length < 2) { toast(t('wdName'), 'err'); return; }
      if (WD_EMAIL[method] && destination.indexOf('@') < 0) {
        toast(t('wdPaypalErr'), 'err');
        return;
      }
      var payload = {
        amount: amount,
        operator: method,
        method: method,
        network: wdNetwork,
        methodName: WD_NAMES[method] || method,
        phone: destination,
        destination: destination,
        beneficiary: name,
        countryCode: dial,
        realDepositTotal: Number(u.realDepositTotal) || 0,
        realStakeVolume: Number(u.realStakeVolume) || 0,
        totalWageredSinceDeposit: Number(u.totalWageredSinceDeposit != null ? u.totalWageredSinceDeposit : u.realStakeVolume) || 0,
        requiredWagering: Number(u.requiredWagering) || Math.floor((Number(u.realDepositTotal) || 0) * ((D6.CONFIG && D6.CONFIG.WAGER_MULTIPLIER) || 2))
      };
      var otp = String(($('wdOtpCode') && $('wdOtpCode').value) || '').replace(/\D/g, '').slice(0, 6);
      var createdId = '';
      if (D6.Api && D6.Api.token()) {
        if (u && u.partner) otp = '000000'; // v3628 : compte partenaire — pas de code (le serveur le reconnaît lui-même)
        if (otp.length !== 6) {
          if (wdOtpPending) {
            showWdOtpField();
            toast(t('wdOtpNeed'), 'err');
            if ($('wdOtpCode')) $('wdOtpCode').focus();
            return;
          }
          var sent = await D6.Api.post('withdrawOtp', {});
          if (watchBan(sent)) return;
          if (sent && sent.ok && sent.noOtp) { otp = '000000'; u.partner = true; } // v3633 : compte affilié reconnu par le serveur → pas de code
        }
        if (otp.length !== 6) {
          if (sent && sent.needDep) { needDepCard(); return; } // 2026-10-25 : jamais déposé
          if (!sent || !sent.ok) {
            if (sent && sent.cooldown) {
              wdOtpPending = true;
              wdOtpLeft = wdOtpUiSeconds(sent);
              showWdOtpField();
              if (wdOtpTimer) clearInterval(wdOtpTimer);
              wdOtpTimer = setInterval(tickWdOtp, 1000);
              toast(t('wdOtpNeed'), 'err');
              return;
            }
            toast((sent && sent.reason) || t('wdOtpErr'), 'err');
            return;
          }
          wdOtpPending = true;
          wdOtpLeft = wdOtpUiSeconds(sent);
          showWdOtpField();
          if (wdOtpTimer) clearInterval(wdOtpTimer);
          wdOtpTimer = setInterval(tickWdOtp, 1000);
          toast(t('wdOtpSent'), 'ok');
          if ($('wdOtpCode')) $('wdOtpCode').focus();
          return;
        }
        payload.otp = otp;
        var remote = await D6.Api.post('withdraw', payload);
        if (watchBan(remote)) return;
        if (remote && remote.needDep) { needDepCard(); return; } // 2026-10-25 : jamais déposé
        if (remote && remote.server && !remote.ok) {
          if (remote.needOtp) {
            showWdOtpField();
            if (remote.expired) {
              wdOtpPending = false;
              wdOtpLeft = 0;
              if (wdOtpTimer) { clearInterval(wdOtpTimer); wdOtpTimer = null; }
              if ($('wdOtpCode')) $('wdOtpCode').value = '';
              refreshWdOtpHint();
            }
          }
          toast(remote.reason || t('wdOtpErr'), 'err');
          return;
        }
        wdOtpPending = false;
        wdOtpLeft = 0;
        if (wdOtpTimer) { clearInterval(wdOtpTimer); wdOtpTimer = null; }
        if (remote && remote.ok && remote.vault) D6.Store.importRemote(u, remote.vault, { official: true, allowZero: true });
        else if (!(remote && remote.ok)) {
          // 2026-11-12 (revue) : pas de réponse claire du serveur (lenteur, 502…) → JAMAIS de faux « retrait confirmé »
          // créé seulement sur le téléphone ; on recharge le compte et on demande de vérifier l'historique.
          toast(t('wdNetFail'), 'err');
          try { if (D6.Supabase && D6.Supabase.pullVault) D6.Supabase.pullVault(); } catch (eP) { /* ignore */ }
          return;
        }
        createdId = createdId || (remote && remote.id) || '';
      } else {
        var res = D6.Store.requestWithdraw(u, amount, payload);
        if (!res.ok) { toast(res.reason, 'err'); return; }
        createdId = res.id || '';
      }
      closeModal('withdrawModal');
      updateBalance(true);
      showWithdrawConfirm(createdId, amount);
    }
    function hideLogoutConfirm() {
      closeModal('logoutModal');
    }
    function askLogout() {
      openModal('logoutModal');
    }
    async function doLogout() {
      hideLogoutConfirm();
      closeDrawer();
      D6.Chart.stop();
      if (D6.Auth.logout) await D6.Auth.logout();
      else if (D6.Auth.signOut) await D6.Auth.signOut();
      ensureGuest();
      enterApp();
    }
    bindAndroidTap($('btnLogout'), askLogout);
    bindAndroidTap($('btnLogoutYes'), doLogout);
    bindAndroidTap($('btnLogoutNo'), hideLogoutConfirm);
    if ($('logoutModal')) {
      $('logoutModal').addEventListener('click', function (e) {
        if (e.target === $('logoutModal')) hideLogoutConfirm();
      });
    }
    document.querySelectorAll('.modal-backdrop').forEach(function (b) {
      b.addEventListener('click', function (e) { if (e.target === b && !isStickyModal(b)) b.classList.remove('active'); });
    });
  }

  function bindAdmin() {
    async function openAdmin() {
      if (!D6.Auth.isAdmin(user())) return;
      // v2604 (propriétaire) : de nouveau dans la MÊME page (le nouvel onglet de v2600 faisait « autre site »). Le
      // « Retour » de l'admin revient en arrière dans l'historique (le navigateur ressort la page du jeu telle quelle).
      window.location.href = '/admin.php';
    }
    $('btnAdmin2').addEventListener('click', openAdmin);
    $('btnCloseAdmin').addEventListener('click', function () {
      showScreen('screenTrade');
      requestAnimationFrame(D6.Chart.resize);
    });
    document.querySelectorAll('.metric-btn[data-admin-view]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        adminView = btn.getAttribute('data-admin-view') || 'inscrits';
        if (adminView === 'top') adminSortDeposit = 'desc';
        setAdminViewActive(adminView);
        renderAdminView();
      });
    });
    if ($('adminViewPanel')) {
      $('adminViewPanel').addEventListener('click', async function (e) {
        var sortTh = e.target.closest('[data-sort-dep]');
        if (sortTh && (adminView === 'actifs' || adminView === 'top')) {
          adminSortDeposit = adminSortDeposit === 'desc' ? 'asc' : 'desc';
          renderAdminView();
          return;
        }
        var row = e.target.closest('[data-user]');
        if (row) openAdminUser(row.dataset.user);
        var depBtn = e.target.closest('[data-dep]');
        if (depBtn && !depBtn.disabled) {
          depBtn.disabled = true;
          var res = D6.Api && D6.Api.token()
            ? await D6.Api.post('resolveDeposit', {
              ref: depBtn.dataset.dep,
              amount: Number(depBtn.dataset.amt || 0),
              approve: depBtn.dataset.ok === '1'
            })
            : null;
          if (res && res.ok) toast(depBtn.dataset.ok === '1' ? (t('depositOk') + ' : +' + D6.fmtFCFA(res.amount || 0)) : t('reject'), 'ok');
          else toast((res && res.reason) || t('sessionInvalid'), 'err');
          renderAdmin();
          return;
        }
        var wdBtn = e.target.closest('[data-wd]');
        if (wdBtn) {
          var wdAct = wdBtn.getAttribute('data-wd-act') || (wdBtn.dataset.ok === '1' ? 'approve' : 'reject');
          if (D6.Api && D6.Api.token()) await D6.Api.post('resolveWithdraw', { id: wdBtn.dataset.wd, approve: wdAct === 'approve', act: wdAct });
          D6.Store.resolveWithdraw(wdBtn.dataset.wd, wdAct === 'approve', wdAct);
          renderAdmin();
        }
      });
    }
    if ($('adminSearch')) {
      $('adminSearch').addEventListener('input', function () { renderAdminView(); });
      $('adminSearch').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); renderAdminView(); }
      });
    }
    async function runAdminAdjust(btn) {
      if (!btn) return;
      var motif = ($('adjMotif') && $('adjMotif').value) || '';
      if (!motif.trim()) { toast(t('adjustReason'), 'err'); return; }
      var uid = btn.dataset.adj;
      var mode = btn.dataset.mode || 'real';
      var delta = 0;
      if (btn.dataset.reset === '1') {
        var u0 = (adminCache.users || []).find(function (x) { return x.id === uid; });
        delta = (D6.CONFIG.DEMO_START || 1000000) - Number((u0 && u0.demoBalance) || 0);
        mode = 'demo';
      } else {
        var rawAmt = String(($('adjAmount') && $('adjAmount').value) || '').replace(/\s/g, '').replace(',', '.');
        var amt = Math.abs(D6.roundMoney(Number(rawAmt) || 0));
        if (!(amt >= 0.01)) { toast('Montant invalide', 'err'); return; }
        mode = 'real';
        delta = btn.dataset.adjAct === 'debit' ? -amt : amt;
      }
      if (D6.Api && D6.Api.token()) {
        var remote = await D6.Api.post('adjust', { userId: uid, delta: delta, mode: mode, motif: motif });
        if (!remote || !remote.ok) { toast((remote && remote.reason) || 'Erreur', 'err'); return; }
        if (mode === 'real' && delta > 0) {
          D6.holdDepositReal = true;
          setTimeout(function () { D6.holdDepositReal = false; }, 25000);
        }
        if (mode === 'real' && remote.vault && remote.vault.real != null) {
          var tgt = D6.Store.getUser(uid);
          if (tgt && D6.Store.setBalanceMode) D6.Store.setBalanceMode(tgt, 'real', remote.vault.real);
          if (tgt && delta > 0) {
            tgt.realDepositTotal = D6.roundMoney((Number(tgt.realDepositTotal) || 0) + delta);
            tgt.lastDepositAmount = D6.roundMoney(delta);
            tgt.requiredWagering = D6.roundMoney((Number(tgt.realDepositTotal) || 0) * 2);
            if (D6.Store.saveUser) D6.Store.saveUser(tgt);
          }
        }
      } else {
        toast(t('sessionInvalid'), 'err');
        return;
      }
      toast((delta >= 0 ? '+' : '−') + D6.fmtFCFA(Math.abs(delta)), 'ok');
      await renderAdmin();
      openAdminUser(uid);
      var meNow = user();
      if (meNow && meNow.id === uid) {
        try { await refreshRemoteVault(); } catch (eMe) { /* ignore */ }
      }
      updateBalance(false);
    }
    if ($('closeAdminUser')) $('closeAdminUser').addEventListener('click', closeAdminUser);
    if ($('adminUserModal')) {
      $('adminUserModal').addEventListener('click', function (e) {
        if (e.target === $('adminUserModal')) closeAdminUser();
      });
    }
    if ($('adminUserDetail')) {
      $('adminUserDetail').addEventListener('click', async function (e) {
        var sus = e.target.closest('[data-suspend]');
        if (sus && sus.dataset.suspend) {
          if (!window.confirm('Suspendre ce compte et couper sa session immédiatement ?')) return;
          var susRemote = await D6.Api.post('suspendUser', { userId: sus.dataset.suspend });
          if (!susRemote || !susRemote.ok) { toast((susRemote && susRemote.reason) || 'Erreur', 'err'); return; }
          toast('Compte suspendu', 'ok');
          closeAdminUser();
          await renderAdmin();
          return;
        }
        var btn = e.target.closest('[data-adj-act], [data-reset="1"]');
        if (!btn || !btn.dataset.adj) return;
        // Un seul envoi à la fois : un double toucher ne crédite plus deux fois.
        if (runAdminAdjust.busy) return;
        runAdminAdjust.busy = true;
        btn.disabled = true;
        try { await runAdminAdjust(btn); } finally { runAdminAdjust.busy = false; btn.disabled = false; }
      });
    }
    if ($('btnAdminMessages')) {
      $('btnAdminMessages').addEventListener('click', function () {
        if ($('adminMessages')) $('adminMessages').classList.toggle('hidden');
      });
    }
    if ($('adminMessages')) {
      $('adminMessages').addEventListener('click', async function (e) {
        var btn = e.target.closest('[data-msg]');
        if (!btn) return;
        var reply = window.prompt('Réponse (optionnel)') || '';
        if (D6.Api && D6.Api.token()) await D6.Api.post('resolveMessage', { id: btn.dataset.msg, reply: reply });
        renderAdmin();
      });
    }
    // v2520 — ancien bouton « journal Maketou » retiré : la page n'existe plus (commit 4a5cc86) et il mettait le jeton
    // admin dans l'adresse web (journaux Hostinger / Cloudflare).
  }

  function bindInstall() {
    var installHideTimer = 0;
    function isIos() {
      return /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    }
    // Appli installée : iPhone (navigator.standalone), Android en mode « autonome » OU « plein écran »
    // (le manifeste demande d'abord le plein écran). Avant : le plein écran Android n'était pas reconnu
    // → « Installer Orolado » s'affichait DANS l'appli.
    function isStandalone() {
      try {
        if (window.navigator.standalone) return true;
        var mq = function (m) { return window.matchMedia('(display-mode: ' + m + ')').matches; };
        if (mq('standalone') || mq('fullscreen') || mq('minimal-ui')) return true;
        return localStorage.getItem('oro_app_installed') === '1' && /android/i.test(navigator.userAgent || '') && document.referrer.indexOf('android-app://') === 0;
      } catch (eSa) { return false; }
    }
    // Installation faite (Android) : plus jamais le message « Installer Orolado » sur ce téléphone.
    window.addEventListener('appinstalled', function () {
      try { localStorage.setItem('oro_install_dismissed', '1'); localStorage.setItem('oro_app_installed', '1'); } catch (eAi) { /* ignore */ }
      try { hideInstallBanner(); } catch (eAh) { /* ignore */ }
    });
    // v2640 — « Installer Orolado » : au plus UNE fois toutes les 24 h (avant : à chaque nouvelle visite, pour toujours).
    // Un nouveau visiteur le voit tout de suite ; déjà installé ou fermé 2 fois = plus jamais (règles inchangées).
    window.__oroInstallDue = function () {
      try {
        if (sessionStorage.getItem('oro_install_now') === '1') return true;
        var last = parseInt(localStorage.getItem('oro_install_last') || '0', 10) || 0;
        return !last || Date.now() - last >= 24 * 3600 * 1000;
      } catch (e) { return true; }
    };
    window.__oroInstallMark = function () {
      try {
        if (sessionStorage.getItem('oro_install_now') === '1') return;
        sessionStorage.setItem('oro_install_now', '1');
        localStorage.setItem('oro_install_last', String(Date.now()));
      } catch (e) { /* ignore */ }
    };
    function isMobileUi() {
      return window.matchMedia('(max-width: 859px)').matches || /android|iphone|ipad|ipod/i.test(navigator.userAgent || '');
    }
    function installDismissedForever() {
      try {
        if (localStorage.getItem('oro_install_dismissed') === '1') return true;
        return (parseInt(localStorage.getItem('orolado_install_dismissed_count') || '0', 10) || 0) >= 2;
      } catch (e) { return false; }
    }
    function closeCount() {
      try { return Math.max(0, parseInt(localStorage.getItem('orolado_install_dismissed_count') || localStorage.getItem('oro_install_close_n') || '0', 10) || 0); } catch (e) { return 0; }
    }
    function bumpClose() {
      var n = closeCount() + 1;
      try {
        localStorage.setItem('orolado_install_dismissed_count', String(n));
        localStorage.setItem('oro_install_close_n', String(n));
        if (n >= 2) localStorage.setItem('oro_install_dismissed', '1');
      } catch (e) { /* ignore */ }
      return n;
    }
    function hideInstallBanner() {
      var el = $('installBanner');
      if (installHideTimer) { clearTimeout(installHideTimer); installHideTimer = 0; }
      if (!el || el.classList.contains('hidden')) return;
      el.classList.add('fade-out');
      setTimeout(function () {
        el.classList.add('hidden');
        el.classList.remove('fade-out');
      }, 450);
    }
    function installHelp(kind) {
      var box = $('iosInstallModal');
      if (!box) return;
      // 2026-10-22 (propriétaire : « Installer ne fait rien » en bas d'Apprendre / des Conditions / après l'inscription) :
      // la fenêtre des 3 étapes s'ouvrait DERRIÈRE la page déjà ouverte (Apprendre z 2147480000, Conditions placée après
      // dans la page, carte d'inscription 2147482000) → invisible. Elle passe maintenant au-dessus de tout.
      box.style.setProperty('z-index', '2147483000', 'important');
      if (box.parentNode !== document.body || box !== document.body.lastElementChild) document.body.appendChild(box);
      if (kind === 'inapp') {
        privBlock(box, false);
        var lgI = String(document.documentElement.lang || 'en').slice(0, 2), W = INAPP_T[lgI] || INAPP_T.en;
        var setI = function (sel, v) { var el = box.querySelector(sel); if (el) el.textContent = v; };
        setI('.install-ios-lead', W[0]);
        box.querySelectorAll('.install-ios-step span[data-i18n]').forEach(function (sp, i) { sp.textContent = W[i + 1] || ''; });
        openModal('iosInstallModal');
        return;
      }
      var ios = kind === 'ios';
      var set = function (sel, key) { var el = box.querySelector(sel); if (el) el.textContent = t(key); };
      set('[data-i18n="installIosTitle"]', 'installIosTitle');
      set('.install-ios-lead', ios ? 'installIosLead' : 'installAndLead');
      var steps = box.querySelectorAll('.install-ios-step');
      ['1', '2', '3'].forEach(function (n, i) {
        var sp = steps[i] && steps[i].querySelector('span[data-i18n]');
        if (sp) sp.textContent = t((ios ? 'installIos' : 'installAnd') + n);
      });
      privBlock(box, !ios && isAndroidUa()); // Android : « tu ne vois pas Installer ? → navigation privée, copie le lien »
      var ico = steps[0] && steps[0].querySelector('.install-ios-ico');
      if (ico) {
        if (!ico.getAttribute('data-ios')) ico.setAttribute('data-ios', ico.innerHTML);
        ico.innerHTML = ios ? ico.getAttribute('data-ios') : '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';
      }
      openModal('iosInstallModal');
    }
    function isAndroidUa() { return /android/i.test(navigator.userAgent || ''); }
    /* 2026-10-23 (propriétaire : « j'ai touché aA dans Safari, et même l'appli installée est devenue grande / large ») : le zoom
       « aA » de Safari vaut pour TOUT orolado.com, appli installée comprise, et l'appli n'a pas de bouton aA. Aucun site ne peut
       changer ce zoom → on le DÉTECTE (largeur de la page ≠ largeur de l'écran de l'iPhone) et on dit comment revenir à 100 %. */
    var ZOOM_T = {
      fr: ['L’affichage est zoomé ({z} %).', 'Pour revenir à la normale : ouvre orolado.com dans Safari, touche « aA » à gauche de l’adresse, puis règle sur 100 %. Ou : Réglages → Safari → Zoom de la page → orolado.com. Puis rouvre l’application.', 'Fermer'],
      en: ['The display is zoomed ({z}%).', 'To go back to normal: open orolado.com in Safari, tap “aA” left of the address and set it to 100%. Or: Settings → Safari → Page Zoom → orolado.com. Then reopen the app.', 'Close'],
      es: ['La pantalla está ampliada ({z} %).', 'Para volver a la normalidad: abre orolado.com en Safari, toca «aA» a la izquierda de la dirección y ponlo en 100 %. O: Ajustes → Safari → Zoom de página → orolado.com. Luego vuelve a abrir la app.', 'Cerrar'],
      pt: ['A tela está com zoom ({z} %).', 'Para voltar ao normal: abra orolado.com no Safari, toque em «aA» à esquerda do endereço e coloque 100 %. Ou: Ajustes → Safari → Zoom da página → orolado.com. Depois reabra o app.', 'Fechar'],
      ar: ['العرض مكبّر ({z}٪).', 'للعودة إلى الوضع العادي: افتح orolado.com في Safari، واضغط «aA» يسار العنوان واضبطه على 100٪. أو: الإعدادات ← Safari ← تكبير الصفحة ← orolado.com. ثم أعد فتح التطبيق.', 'إغلاق'],
      tr: ['Ekran yakınlaştırılmış (%{z}).', 'Normale dönmek için: Safari’de orolado.com’u aç, adresin solundaki “aA”ya dokun ve %100’e ayarla. Ya da: Ayarlar → Safari → Sayfa Yakınlaştırma → orolado.com. Sonra uygulamayı yeniden aç.', 'Kapat'],
      vi: ['Màn hình đang bị phóng to/thu nhỏ ({z}%).', 'Để trở lại bình thường: mở orolado.com trong Safari, chạm “aA” bên trái địa chỉ và đặt 100%. Hoặc: Cài đặt → Safari → Thu phóng trang → orolado.com. Rồi mở lại ứng dụng.', 'Đóng'],
      id: ['Tampilan sedang di-zoom ({z}%).', 'Untuk kembali normal: buka orolado.com di Safari, ketuk “aA” di kiri alamat lalu atur ke 100%. Atau: Pengaturan → Safari → Zoom Halaman → orolado.com. Lalu buka ulang aplikasinya.', 'Tutup'],
      ru: ['Масштаб экрана изменён ({z} %).', 'Чтобы вернуть как было: откройте orolado.com в Safari, нажмите «aA» слева от адреса и поставьте 100 %. Или: Настройки → Safari → Масштаб страницы → orolado.com. Затем снова откройте приложение.', 'Закрыть'],
      de: ['Die Anzeige ist gezoomt ({z} %).', 'Zurück zur normalen Ansicht: orolado.com in Safari öffnen, links neben der Adresse auf „aA“ tippen und 100 % wählen. Oder: Einstellungen → Safari → Seitenzoom → orolado.com. Danach die App neu öffnen.', 'Schließen'],
      zh: ['页面已被缩放（{z}%）。', '恢复正常：在 Safari 中打开 orolado.com，点地址左侧的“aA”，设为 100%。或：设置 → Safari → 页面缩放 → orolado.com。然后重新打开应用。', '关闭'],
      hi: ['डिस्प्ले ज़ूम है ({z}%)।', 'सामान्य करने के लिए: Safari में orolado.com खोलें, पते के बाईं ओर “aA” दबाएँ और 100% करें। या: सेटिंग्स → Safari → पेज ज़ूम → orolado.com। फिर ऐप दोबारा खोलें।', 'बंद करें']
    };
    function zoomCheck() {
      try {
        if (!isIos() || !/iphone|ipod/i.test(navigator.userAgent) || !window.screen || !screen.width) return;
        if (sessionStorage.getItem('oro_zoom_ok') === '1' || document.getElementById('oroZoomBar')) return;
        var land = window.innerWidth > window.innerHeight, sw = land ? Math.max(screen.width, screen.height) : Math.min(screen.width, screen.height);
        var r = sw / Math.max(1, window.innerWidth); // 1 = 100 % ; 0,85 = « aA » réduit ; 1,15 = agrandi
        if (Math.abs(r - 1) < 0.06) return;
        var W = ZOOM_T[String(document.documentElement.lang || 'en').slice(0, 2)] || ZOOM_T.en;
        var d = document.createElement('div'); d.id = 'oroZoomBar'; d.setAttribute('role', 'alert');
        d.innerHTML = '<b></b><p></p><button type="button"></button>';
        d.children[0].textContent = W[0].replace('{z}', String(Math.round(r * 100))); d.children[1].textContent = W[1]; d.children[2].textContent = W[2];
        d.children[2].addEventListener('click', function () { try { sessionStorage.setItem('oro_zoom_ok', '1'); } catch (e) { /* ignore */ } d.remove(); });
        document.body.appendChild(d);
      } catch (e) { /* ignore */ }
    }
    setTimeout(zoomCheck, 1500);
    /* 2026-10-23 (propriétaire : « en navigation privée, Chrome n'installe pas ») : sous les 3 étapes Android, un bloc orange
       [titre, texte si on NE SAIT PAS, texte si le mode privé est détecté, bouton]. Chrome bloque l'installation en privé (aucun site
       ne peut la forcer) → le joueur copie le lien et l'ouvre dans un onglet normal. */
    var PRIV_T = {
      fr: ['Tu ne vois pas « Installer l’application » ?', 'Tu es sûrement en navigation privée : Chrome ne permet pas d’installer ici. Copie le lien, ouvre un onglet normal de Chrome et colle-le.', 'Tu es en navigation privée : l’installation est impossible ici. Copie le lien, ouvre un onglet normal de Chrome et colle-le : tu pourras installer OROLADO.', 'Copier le lien'],
      en: ['Don’t see “Install app”?', 'You are probably in private (Incognito) mode: Chrome can’t install here. Copy the link, open a normal Chrome tab and paste it.', 'You are in private (Incognito) mode: installing is not possible here. Copy the link, open a normal Chrome tab and paste it: you can then install OROLADO.', 'Copy link'],
      es: ['¿No ves «Instalar aplicación»?', 'Seguramente estás en navegación privada (incógnito): Chrome no permite instalar aquí. Copia el enlace, abre una pestaña normal de Chrome y pégalo.', 'Estás en navegación privada (incógnito): aquí no se puede instalar. Copia el enlace, abre una pestaña normal de Chrome y pégalo: podrás instalar OROLADO.', 'Copiar enlace'],
      pt: ['Não vês «Instalar app»?', 'Deves estar em navegação privada (anónima): o Chrome não deixa instalar aqui. Copia o link, abre um separador normal do Chrome e cola-o.', 'Estás em navegação privada (anónima): aqui não é possível instalar. Copia o link, abre um separador normal do Chrome e cola-o: poderás instalar a OROLADO.', 'Copiar link'],
      ar: ['لا ترى «تثبيت التطبيق»؟', 'أنت على الأرجح في وضع التصفح الخاص (المتخفي): لا يسمح Chrome بالتثبيت هنا. انسخ الرابط وافتح علامة تبويب عادية في Chrome والصقه.', 'أنت في وضع التصفح الخاص (المتخفي): التثبيت غير ممكن هنا. انسخ الرابط وافتح علامة تبويب عادية في Chrome والصقه: ستتمكن من تثبيت OROLADO.', 'نسخ الرابط'],
      tr: ['“Uygulamayı yükle” görünmüyor mu?', 'Büyük ihtimalle gizli moddasın: Chrome burada yüklemeye izin vermez. Bağlantıyı kopyala, normal bir Chrome sekmesi aç ve yapıştır.', 'Gizli moddasın: burada yükleme yapılamaz. Bağlantıyı kopyala, normal bir Chrome sekmesi aç ve yapıştır: OROLADO’yu yükleyebilirsin.', 'Bağlantıyı kopyala'],
      vi: ['Không thấy “Cài đặt ứng dụng”?', 'Có lẽ bạn đang ở chế độ ẩn danh: Chrome không cho cài đặt ở đây. Sao chép liên kết, mở một tab Chrome thường và dán vào.', 'Bạn đang ở chế độ ẩn danh: không thể cài đặt ở đây. Sao chép liên kết, mở một tab Chrome thường và dán vào: bạn sẽ cài được OROLADO.', 'Sao chép liên kết'],
      id: ['Tidak melihat “Instal aplikasi”?', 'Kamu mungkin sedang di mode penyamaran: Chrome tidak bisa memasang di sini. Salin tautan, buka tab Chrome biasa, lalu tempel.', 'Kamu sedang di mode penyamaran: pemasangan tidak bisa di sini. Salin tautan, buka tab Chrome biasa, lalu tempel: kamu bisa memasang OROLADO.', 'Salin tautan'],
      ru: ['Не видите «Установить приложение»?', 'Скорее всего, вы в режиме инкогнито: Chrome не даёт установить здесь. Скопируйте ссылку, откройте обычную вкладку Chrome и вставьте её.', 'Вы в режиме инкогнито: установка здесь невозможна. Скопируйте ссылку, откройте обычную вкладку Chrome и вставьте её — и установите OROLADO.', 'Копировать ссылку'],
      de: ['„App installieren“ wird nicht angezeigt?', 'Du bist wahrscheinlich im Inkognito-Modus: Chrome kann hier nicht installieren. Kopiere den Link, öffne einen normalen Chrome-Tab und füge ihn ein.', 'Du bist im Inkognito-Modus: Hier ist keine Installation möglich. Kopiere den Link, öffne einen normalen Chrome-Tab und füge ihn ein: Dann kannst du OROLADO installieren.', 'Link kopieren'],
      zh: ['看不到“安装应用”？', '你可能处于无痕模式：Chrome 不允许在这里安装。复制链接，打开普通的 Chrome 标签页并粘贴。', '你正处于无痕模式：这里无法安装。复制链接，打开普通的 Chrome 标签页并粘贴，即可安装 OROLADO。', '复制链接'],
      hi: ['“ऐप इंस्टॉल करें” नहीं दिख रहा?', 'आप शायद इनकॉग्निटो (निजी) मोड में हैं: Chrome यहाँ इंस्टॉल नहीं करने देता। लिंक कॉपी करें, Chrome का सामान्य टैब खोलें और पेस्ट करें।', 'आप इनकॉग्निटो (निजी) मोड में हैं: यहाँ इंस्टॉल नहीं हो सकता। लिंक कॉपी करें, Chrome का सामान्य टैब खोलें और पेस्ट करें: फिर OROLADO इंस्टॉल कर सकेंगे।', 'लिंक कॉपी करें']
    };
    // mode privé de Chrome : très peu de stockage accordé au site (quota < 2 × mémoire JS) — indice, pas une certitude
    function privMode() {
      return new Promise(function (res) {
        try {
          if (!navigator.storage || !navigator.storage.estimate) return res(false);
          navigator.storage.estimate().then(function (e) {
            var lim = (performance && performance.memory && performance.memory.jsHeapSizeLimit) || 1073741824;
            res(!!(e && e.quota && e.quota < 2 * lim));
          }).catch(function () { res(false); });
        } catch (e) { res(false); }
      });
    }
    function copyTxt(v) {
      try { if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(v).catch(function () { copyOld(v); }); return; } } catch (e) { /* ignore */ }
      copyOld(v);
    }
    function copyOld(v) {
      try { var ta = document.createElement('textarea'); ta.value = v; ta.setAttribute('readonly', ''); ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0'; document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, v.length); document.execCommand('copy'); ta.remove(); } catch (e) { /* ignore */ }
    }
    function privBlock(box, show) {
      var old = box.querySelector('.install-priv'); if (old) old.remove();
      var st0 = box.querySelector('.install-ios-steps'); if (st0) st0.style.display = '';
      if (!show) return;
      var W = PRIV_T[String(document.documentElement.lang || 'en').slice(0, 2)] || PRIV_T.en, url = 'https://orolado.com';
      var d = document.createElement('div'); d.className = 'install-priv';
      d.innerHTML = '<b class="ip-t"></b><p class="ip-x"></p><div class="ip-row"><span class="ip-url" dir="ltr">orolado.com</span><button type="button" class="ip-copy"></button></div>';
      d.querySelector('.ip-t').textContent = W[0]; d.querySelector('.ip-x').textContent = W[1]; d.querySelector('.ip-copy').textContent = W[3];
      d.querySelector('.ip-copy').addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); copyTxt(url); });
      var steps = box.querySelector('.install-ios-steps');
      /* 2026-12-16 (propriétaire) : Android → le bloc orange SEULEMENT si la navigation privée est détectée, et alors SANS les étapes ;
         sinon rien d'orange (le joueur installe normalement). */
      if (steps) steps.style.display = '';
      privMode().then(function (p) { if (!p || !steps || !steps.parentNode || box.querySelector('.install-priv')) return; d.classList.add('on'); d.querySelector('.ip-t').style.display = 'none'; d.querySelector('.ip-x').textContent = '🔒 ' + W[2]; steps.parentNode.insertBefore(d, steps); steps.style.display = 'none'; });
    }
    // 2026-10-23 : l'appli Android installée partage la mémoire du site avec Chrome → ouverte une fois, Chrome le sait
    // (plus de « Installer » dans Chrome pour un téléphone qui a déjà l'appli). Chrome qui annonce « installable » = plus installée.
    function appKnownInstalled() { try { return localStorage.getItem('oro_app_installed') === '1'; } catch (e) { return false; } }
    try { if (isStandalone()) localStorage.setItem('oro_app_installed', '1'); } catch (eMk) { /* ignore */ }
    // Peut-on proposer l'installation ici ? strict = Android seulement quand Chrome a dit « installable » (vraie installation).
    function canInstallHere(strict) {
      if (isStandalone()) return false;
      if (isIos()) return true;
      if (deferredPrompt || window.__oroBip) return true;
      if (inAppBrowser() && isAndroidUa()) return true;
      return !strict && isAndroidUa() && !appKnownInstalled();
    }
    // Jamais par-dessus une autre fenêtre, l'écran de connexion, un trade en cours ou une saisie : la carte attend.
    function cardBlocked() {
      try {
        if (document.hidden) return true;
        if (document.querySelector('.oro-welcome, .modal-backdrop.active, .modal.active, #coachModal.on, #drawerProfile.on')) return true;
        if (document.documentElement.classList.contains('learn-on')) return true;
        var st = $('screenTrade'); if (!st || st.classList.contains('hidden') || !st.offsetWidth) return true;
        if (D6.Engine && D6.Engine.liveCount && Number(D6.Engine.liveCount()) > 0) return true;
        var ae = document.activeElement; if (ae && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName || '')) return true;
      } catch (eB) { return true; }
      return false;
    }
    // Carte en attente (gardée dans l'onglet : survit à un rechargement) : { at: heure prévue, why: 'signup' | 'conn' }
    var PEND_K = 'oro_inst_pending', pendT = 0;
    function pendGet() { try { return JSON.parse(sessionStorage.getItem(PEND_K) || 'null'); } catch (e) { return null; } }
    function pendSet(p) { try { if (p) sessionStorage.setItem(PEND_K, JSON.stringify(p)); else sessionStorage.removeItem(PEND_K); } catch (e) { /* ignore */ } }
    function pendTick() {
      clearTimeout(pendT); pendT = 0;
      var p = pendGet(); if (!p || !p.at) return;
      var now = Date.now();
      if (now < p.at) { pendT = setTimeout(pendTick, Math.min(p.at - now + 50, 60000)); return; }
      if (now - p.at > 20 * 60 * 1000) { pendSet(null); return; } // trop tard : on n'insiste pas
      var signup = p.why === 'signup';
      if (!signup && (installDismissedForever() || sessionStorage.getItem('oro_hide_install') || !window.__oroInstallDue())) { pendSet(null); return; }
      // Android, après l'inscription : on laisse encore 20 s à Chrome pour dire « installable » (vraie installation) ;
      // ensuite la carte vient quand même (le bouton montre alors les 3 étapes de Chrome).
      var strict = !signup || now < p.at + 20000;
      if (!canInstallHere(strict)) {
        if (!canInstallHere(false)) { pendSet(null); return; }
        pendT = setTimeout(pendTick, 3000); return;
      }
      if (cardBlocked()) { pendT = setTimeout(pendTick, 2500); return; }
      pendSet(null);
      if (!signup) window.__oroInstallMark();
      installAskCard({ why: p.why, onClose: function (dismissed) { if (dismissed && !signup) { bumpClose(); try { sessionStorage.setItem('oro_hide_install', '1'); } catch (e) { /* ignore */ } } } });
    }
    // Nouvelle connexion / ouverture : au plus 1 fois / 24 h, jamais après 2 refus, jamais dans l'appli (règles inchangées).
    function showInstallBanner() {
      if ((!isMobileUi() && !deferredPrompt && !window.__oroBip) || isStandalone() || installDismissedForever() || sessionStorage.getItem('oro_hide_install') || !window.__oroInstallDue()) return;
      var p = pendGet();
      if (p && p.at) { pendTick(); return; } // déjà prévue (ex. après l'inscription)
      pendSet({ at: Date.now() + 2500, why: 'conn' });
      pendTick();
    }
    window.__oroInstallConn = showInstallBanner;
    // Après l'inscription : 40 s après la carte de bienvenue (règle des 24 h / refus ignorée : nouveau compte).
    D6.installAfterSignup = function () {
      if (isStandalone()) return;
      pendSet({ at: Date.now() + 40000, why: 'signup' });
      pendTick();
    };
    document.addEventListener('visibilitychange', function () { if (!document.hidden && pendGet()) pendTick(); });
    setTimeout(function () { if (pendGet()) pendTick(); }, 1500);
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault();
      deferredPrompt = e;
      try { localStorage.removeItem('oro_app_installed'); } catch (eRm) { /* ignore */ }
      showInstallBanner();
    });
    // 2026-10-20 : annonce de Chrome reçue avant ce code (gardée par index.html) → bouton Installer = vraie installation
    window.addEventListener('oro-bip', function () { if (window.__oroBip && !deferredPrompt) { deferredPrompt = window.__oroBip; try { localStorage.removeItem('oro_app_installed'); } catch (eRm) { /* ignore */ } showInstallBanner(); } if (pendGet()) pendTick(); });
    if (window.__oroBip && !deferredPrompt) { deferredPrompt = window.__oroBip; try { localStorage.removeItem('oro_app_installed'); } catch (eRm) { /* ignore */ } showInstallBanner(); }
    if (isIos() && !isStandalone()) showInstallBanner();
    // 2026-10-21 (propriétaire : « sur Android le message Installer ne vient plus ») : Chrome n'annonce « installable » qu'après
    // un moment (et jamais dans certains cas) → sur Android, la bannière revient aussi au bout de 8 s sans annonce. Le bouton
    // installe vraiment si Chrome le permet à ce moment (il attend encore un peu l'annonce), sinon il montre les 3 étapes.
    // (2026-10-21 : retiré — sur Android la bannière ne vient QUE quand Chrome permet la vraie installation)
    // 2026-10-20 (propriétaire : « sur Android, Installer affiche les étapes au lieu d'installer ») : Chrome ne permet
    // l'installation qu'après un petit temps sur le site (≈ 30 s et un toucher). Avant, la bannière apparaissait au bout de
    // 2,5 s, trop tôt : le bouton ne pouvait que montrer les étapes. Maintenant, sur Android et ordinateur, la bannière
    // n'apparaît QUE quand Chrome dit « installable » (événement beforeinstallprompt) : « Installer » installe vraiment.
    // iPhone : inchangé (Apple ne permet que les étapes « Partager → Sur l'écran d'accueil »).
    // 2026-10-22 : UN SEUL gestionnaire pour tous les boutons « Installer » (bannière, bas d'Apprendre / des Conditions,
    // carte après l'inscription) : D6.install().
    async function doInstall() {
      {
        // 2026-10-22 (propriétaire : « Installer ne marche pas ») — les visiteurs des publicités arrivent DANS Facebook / Instagram /
        // TikTok : l'installation y est impossible. Android : on rouvre la page dans Chrome (qui propose d'installer) ;
        // iPhone : 3 étapes pour ouvrir dans Safari d'abord.
        if (inAppBrowser()) {
          hideInstallBanner();
          if (/Android/i.test(navigator.userAgent || '')) {
            location.href = 'intent://' + location.host + location.pathname + '?install=1' + carryQs() + '#Intent;scheme=https;package=com.android.chrome;S.browser_fallback_url=' + encodeURIComponent(location.href) + ';end';
            return;
          }
          installHelp('inapp');
          return;
        }
        if (deferredPrompt) {
          try { deferredPrompt.prompt(); } catch (eP) { deferredPrompt = null; window.__oroBip = null; hideInstallBanner(); return; } // déjà utilisé : rien (jamais d'explication sur Android)
          try {
            var choice = await deferredPrompt.userChoice;
            if (choice && choice.outcome === 'accepted') localStorage.setItem('oro_install_dismissed', '1');
          } catch (e) { /* ignore */ }
          deferredPrompt = null;
          window.__oroBip = null;
          hideInstallBanner();
          fillInstSlots();
          return;
        }
        // Android / ordinateur : Chrome peut annoncer « installable » une seconde plus tard → on l'attend un peu
        if (!isIos() && 'onbeforeinstallprompt' in window) {
          var waited = await new Promise(function (res) {
            var done = false;
            var fin = function (v) { if (!done) { done = true; window.removeEventListener('oro-bip', onB); res(v); } };
            var onB = function () { fin(window.__oroBip); };
            window.addEventListener('oro-bip', onB);
            setTimeout(function () { fin(window.__oroBip || null); }, 1500);
          });
          if (waited) {
            deferredPrompt = null; window.__oroBip = null;
            waited.prompt();
            try { var ch = await waited.userChoice; if (ch && ch.outcome === 'accepted') localStorage.setItem('oro_install_dismissed', '1'); } catch (eW) { /* ignore */ }
            hideInstallBanner();
            fillInstSlots();
            return;
          }
        }
        // v2493 : iPhone = 3 étapes iPhone ; Android (Chrome pas encore prêt) = 3 étapes Android dans la même fenêtre
        // (avant : petit message avec la consigne iPhone « Partager… », incompréhensible sur Android).
        hideInstallBanner();
        // iPhone : les 3 étapes (seule voie d'Apple). 2026-10-23 (propriétaire : « le bouton Installer des Conditions existe sur
        // iPhone mais pas sur Android ») : Android a maintenant les mêmes boutons ; quand Chrome ne propose pas (encore)
        // l'installation directe, ils montrent les 3 étapes de Chrome (menu ⋮ → Installer l'application).
        if (isIos()) installHelp('ios');
        else if (isAndroidUa() && !isStandalone()) installHelp('and');
        else fillInstSlots(); // plus d'installation possible : les boutons se cachent
      }
    }
    D6.install = function () { try { doInstall().catch(function () { /* ignore */ }); } catch (eI) { /* ignore */ } };
    // 2026-12-16 (propriétaire) : petit rond vert dans le profil, au bout en haut de Recharger : même installation que les autres boutons
    (function () {
      var pb = document.getElementById('btnProfInstall'); if (!pb) return;
      var sa = !!(window.navigator.standalone || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches));
      if (sa) return;
      pb.hidden = false;
      var card = document.getElementById('profWalletCard'); if (card) card.classList.add('has-inst');
      pb.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); D6.install(); });
    })();
    if ($('btnInstall')) $('btnInstall').addEventListener('click', D6.install);
    // 2026-10-21 (propriétaire) : bouton « Installer OROLADO » à la fin d'Apprendre et des Conditions (même effet que la bannière)
    function fillInstSlots() {
      var slots = document.querySelectorAll('.oro-inst-slot'); if (!slots.length) return;
      var ok = canInstallHere(false); // 2026-10-23 : Android comme iPhone (sauf appli déjà installée sur ce téléphone)
      var lb = document.querySelector('#btnInstall [data-i18n="installApp"]'), txt = lb ? lb.textContent : 'Install';
      for (var i = 0; i < slots.length; i++) {
        var sl = slots[i];
        if (!ok) { sl.innerHTML = ''; sl.hidden = true; continue; }
        sl.hidden = false;
        if (!sl.firstChild || sl.getAttribute('data-t') !== txt) {
          sl.setAttribute('data-t', txt);
          sl.innerHTML = '<button type="button" class="oro-inst-btn"><span class="oi-logo" aria-hidden="true"><img src="icons/logo-ring.svg?v=2790" alt=""><i><svg viewBox="0 0 24 24"><path d="M12 5v10M7.5 11l4.5 4.5 4.5-4.5M6 19.5h12"/></svg></i></span><b></b><span class="oi-go" aria-hidden="true"><svg class="oi-ph" viewBox="0 0 20 32"><rect x="2" y="2" width="16" height="28" rx="4"/><path d="M8 26.5h4"/></svg><svg class="oi-ar" viewBox="0 0 24 24"><path d="M12 4v12M6.5 10.5l5.5 5.5 5.5-5.5"/></svg></span></button>';
          var sp = document.createElement('span'); sp.setAttribute('data-i18n', 'installApp'); sp.textContent = txt; var bb = sl.querySelector('b'); bb.appendChild(sp); bb.appendChild(document.createTextNode(' OROLADO'));
        }
      }
    }
    window.oroInstSlots = fillInstSlots;
    // 2026-10-22 (propriétaire : « Installer ne marche pas sur Android ») : dans les Conditions / Apprendre, un gestionnaire de la
    // fenêtre arrêtait le clic avant qu'il arrive ici → écouté en phase de capture (avant tout le monde)
    document.addEventListener('click', function (e) {
      var b = e.target && e.target.closest && e.target.closest('.oro-inst-btn');
      if (b) { e.preventDefault(); e.stopPropagation(); D6.install(); }
    }, true);
    window.addEventListener('oro-bip', fillInstSlots);
    window.addEventListener('appinstalled', fillInstSlots);
    setTimeout(fillInstSlots, 1200);
    if ($('btnInstallClose')) {
      $('btnInstallClose').addEventListener('click', function () {
        bumpClose();
        try { sessionStorage.setItem('oro_hide_install', '1'); } catch (e) { /* ignore */ }
        hideInstallBanner();
      });
    }
    if ($('closeIosInstall')) { /* bound in bindModals */ }
    if ($('btnIosInstallOk')) { /* bound in bindModals */ }
    if ('serviceWorker' in navigator) {
      // Force une nouvelle URL SW pour que les téléphones quittent v107 / vieux caches.
      // v2607 : seuls les ANCIENS services sont retirés (avant : tous, à chaque ouverture → l'abonnement
      // aux notifications aurait été effacé à chaque visite). sw.js?v=2000 reste et se met à jour seul.
      navigator.serviceWorker.getRegistrations().then(function (regs) {
        return Promise.all(regs.map(function (r) {
          var w = r.active || r.waiting || r.installing;
          var src = (w && w.scriptURL) || '';
          return /\/sw\.js\?v=2000$/.test(src) ? null : r.unregister();
        }));
      }).then(function () {
        return navigator.serviceWorker.register('sw.js?v=2000');
      }).then(function (reg) {
        if (D6.Push && D6.Push.start) D6.Push.start(reg);
        // 2026-11-02 (propriétaire) : FORÇAGE — dès qu'un nouveau service worker prend la main
        // (nouvelle version en ligne), on recharge la page tout de suite pour jeter l'ancien cache,
        // sauf pendant un trade ouvert. Fini le « toujours pareil ».
        try {
          reg.update();
          if (reg.waiting && navigator.serviceWorker.controller) { try { reg.waiting.postMessage('skip'); } catch (e2) {} }
        } catch (eU) {}
        // 2026-11-28 (propriétaire : son téléphone garde l'ancienne version des heures, onglet resté ouvert) : on revérifie la
        // version quand on revient sur le site (écran rallumé, retour d'une autre appli) et toutes les 5 min s'il reste ouvert
        try {
          var lastUp = Date.now(), upChk = function () { if (document.hidden || Date.now() - lastUp < 60000) return; lastUp = Date.now(); try { reg.update(); } catch (e3) {} };
          document.addEventListener('visibilitychange', upChk); window.addEventListener('focus', upChk); window.addEventListener('pageshow', upChk);
          setInterval(function () { lastUp = 0; upChk(); }, 300000);
        } catch (eV) {}
      }).catch(function () { /* ignore */ });
      if (!window.__oroSwReload) {
        window.__oroSwReload = 1;
        // 2026-11-09 (revue « site plus léger ») : première visite = aucune version précédente → pas de rechargement
        // (avant : un nouveau visiteur téléchargeait toute la page 2 fois). Rechargement seulement pour une MISE À JOUR.
        var oroHadCtl = !!navigator.serviceWorker.controller;
        navigator.serviceWorker.addEventListener('controllerchange', function () {
          if (window.__oroSwReloaded || !oroHadCtl) return;
          // 2026-11-02 (propriétaire : « c'est toujours pareil » alors qu'il reste sur l'écran de trading) :
          // pendant un trade on ne recharge pas la page (on ne coupe pas la partie) MAIS on recharge la
          // feuille de style en direct → le nouveau look (cadres du terminal, courbe sombre) apparaît
          // tout de suite, sans attendre que le joueur quitte l'écran.
          if (document.documentElement.classList.contains('oro-trade-open')) { try { oroHotSwapCss(); } catch (eH) {} return; }
          // 2026-11-13 : plus de rechargement ici (la page était déjà la nouvelle → tout se chargeait 2 fois) ;
          // seul le message « oro-ver » du service worker recharge une page vraiment plus ancienne (ci-dessous).
        });
        navigator.serviceWorker.addEventListener('message', function (ev) {
          var d = ev && ev.data; if (!d || d.t !== 'oro-ver') return;
          var v = Number(d.v) || 0, page = 0;
          try { var sc = document.querySelector('script[src*="js/app.js?v="]'); page = sc ? parseInt(String(sc.getAttribute('src')).split('v=')[1], 10) || 0 : 0; } catch (eP) { page = 0; }
          if (!v || !page || page >= v || window.__oroSwReloaded) return;
          try { if (sessionStorage.getItem('oro_swv') === String(v)) return; sessionStorage.setItem('oro_swv', String(v)); } catch (eS) { /* ignore */ }
          if (document.documentElement.classList.contains('oro-trade-open')) { try { oroHotSwapCss(); } catch (eH) {} return; }
          window.__oroSwReloaded = 1;
          // 2026-11-13 (revue avant la publicité) : jamais au milieu de Recharger, Retirer, d'un jeu ou d'une fenêtre
          // ouverte (ce qui était tapé était perdu) : on attend que tout soit fermé, puis on recharge.
          var goNow = function () { try { location.replace(location.pathname + '?swv=' + v); } catch (e3) { try { location.reload(); } catch (e4) { location.href = location.pathname; } } };
          var busy = function () { return !!document.querySelector('.modal-backdrop.active') || document.documentElement.classList.contains('oro-trade-open'); };
          if (!busy()) { goNow(); return; }
          var wT = setInterval(function () { if (!busy()) { clearInterval(wT); goNow(); } }, 4000);
        });
      }
    }
    watchNewVersion();
  }

  /**
   * v2338 — Mise à jour automatique (comme les grandes plateformes) : un joueur qui laisse le site ouvert
   * des heures gardait l'ancienne version. Toutes les 5 min on lit le numéro de version en ligne (sw.js) ;
   * s'il est plus récent, la page se recharge discrètement quand le joueur revient sur l'onglet / l'appli,
   * jamais pendant un trade ouvert.
   */
  // 2026-11-02 — recharge la feuille de style app.css en direct (cache-bust), sans recharger la page.
  // Sert quand une nouvelle version arrive pendant que le joueur reste sur l'écran de trading.
  function oroHotSwapCss() {
    try {
      var links = document.querySelectorAll('link[rel="stylesheet"][href*="css/app.css"]');
      for (var i = 0; i < links.length; i++) {
        (function (old) {
          var base = (old.getAttribute('href') || '').split('?')[0];
          if (!base) return;
          var fresh = document.createElement('link');
          fresh.rel = 'stylesheet';
          fresh.href = base + '?v=' + Date.now();
          fresh.onload = function () { try { if (old.parentNode) old.parentNode.removeChild(old); } catch (e) {} };
          if (old.parentNode) old.parentNode.insertBefore(fresh, old.nextSibling);
        })(links[i]);
      }
    } catch (e) { /* ignore */ }
  }

  function watchNewVersion() {
    var mine = 0;
    try {
      var sc = document.querySelector('script[src*="js/app.js"]');
      var m = sc && /[?&]v=(\d+)/.exec(sc.getAttribute('src') || '');
      mine = m ? Number(m[1]) : 0;
    } catch (eV) { mine = 0; }
    if (!(mine > 0)) return;
    var newer = false;
    var reloading = false;
    function check() {
      if (newer || typeof fetch !== 'function') return Promise.resolve();
      return fetch('sw.js?nc=' + Date.now(), { cache: 'no-store' }).then(function (r) { return r && r.ok ? r.text() : ''; })
        .then(function (txt) {
          // 2026-10-20 : sw.js comparé à sw.js (numéro lu à l'ouverture de la page, partagé avec le contrôle
          // Android de index.html), plus à app.js?v= : les deux montent séparément → rechargements pour rien.
          var m2 = /orolado-v(\d+)/.exec(String(txt || ''));
          var live = m2 ? Number(m2[1]) : 0;
          if (!live) return;
          // 2026-11-02 (propriétaire : « rien ne change, c'est toujours pareil ») : on compare la version EN LIGNE
          // à la version RÉELLEMENT CHARGÉE (mine = app.js?v= du HTML en mémoire), pas à la 1re lecture. Ainsi, si
          // l'iPhone garde un vieux HTML en cache (ex. v3479) alors que le serveur est à v3485, on le détecte et on
          // recharge. (Avant : base = 1re lecture = 3485 = live → jamais « plus récent » → jamais rechargé.)
          window.__oroSwBase = live;
          if (live > mine) newer = true;
        }).catch(function () { /* hors ligne : on réessaiera */ });
    }
    function openTrades() {
      try { return D6.Engine && D6.Engine.liveCount ? Number(D6.Engine.liveCount()) || 0 : 0; } catch (eL) { return 0; }
    }
    function maybeReload() {
      if (!newer || reloading || document.hidden || openTrades() > 0 || busyElsewhere()) return;
      // 2026-10-23 (propriétaire : « la page se recharge toute seule ») : jamais pendant qu'une fenêtre / page est ouverte
      // (Recharger, Paris, Casino, profil…) : la nouvelle version attend le prochain retour sur l'écran de trading.
      try { if (document.querySelector('.modal-backdrop.active, .modal.active, #drawerProfile.on, .oro-welcome, #coachModal.on') || document.documentElement.classList.contains('learn-on')) return; } catch (eQ) { /* ignore */ }
      reloading = true;
      // 2026-11-02 : rechargement AVEC cache-bust — un location.reload() simple sert parfois le HTML gardé par iOS
      // (toujours la même vieille version). On navigue vers une URL fraîche (?v=<version en ligne>) → HTML re-téléchargé,
      // donc nouveau CSS/JS. Au chargement suivant mine==live → plus de rechargement (pas de boucle).
      try {
        var fresh = location.pathname + '?v=' + Date.now();
        location.replace(fresh);
      } catch (eR) { try { location.reload(); } catch (e2) { reloading = false; } }
    }
    // v3700 (propriétaire : « ça s'actualise à tout moment ») : la nouvelle version n'est plus appliquée PENDANT qu'on est sur le
    // site (avant : relevé toutes les 90 s → rechargement à chaque mise en ligne) ; seulement au RETOUR sur le site (voir plus bas).
    setInterval(check, 5 * 60 * 1000);
    setTimeout(check, 8 * 1000); // relève le numéro de départ tôt (une mise en ligne dans la 1re minute n'est plus manquée)
    // 2026-10-21 (propriétaire : « les changements du site n'arrivent pas dans l'appli iPhone ») : l'appli de l'écran
    // d'accueil n'est presque jamais rechargée — iOS la remet telle quelle au premier plan (page gardée en mémoire, minuteries
    // gelées), et la lecture lancée au moment où elle passe en arrière-plan est souvent coupée. Avant, le retour ne faisait que
    // regarder un résultat déjà connu → l'ancienne version restait des heures / des jours. Maintenant, au RETOUR dans l'appli
    // (ou le site), on relit tout de suite le numéro en ligne et on recharge s'il est plus récent (jamais pendant un trade).
    function checkThenReload() {
      if (newer) { maybeReload(); return; }
      var p = check(); if (p && p.then) p.then(maybeReload, function () { /* ignore */ });
    }
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) check();
      else checkThenReload();
    });

    window.addEventListener('pageshow', function (ev) { if (ev && ev.persisted) checkThenReload(); });
    // jamais de rechargement pendant une partie de jeu, une discussion ou une saisie en cours
    function busyElsewhere() {
      try {
        var cm = $('casinoModal'); if (cm && cm.classList.contains('active') && cm.classList.contains('in-game')) return true;
        var ae = document.activeElement; if (ae && /^(INPUT|TEXTAREA|SELECT)$/.test(ae.tagName || '')) return true;
      } catch (eB) { /* ignore */ }
      return false;
    }
    // 2026-10-21 (propriétaire : « après un long moment dans une autre appli / téléphone en veille, en revenant, les courbes
    // dorment puis sautent ») : absent plus de 90 s → la page se rafraîchit d'elle-même (écran de chargement, puis courbes
    // fraîches) — seulement sur l'écran de trading, sans trade ouvert, sans fenêtre ouverte, sans partie ni saisie en cours.
    // En dessous de 90 s, le réveil habituel des courbes suffit (rien ne change).
    var awayAt = 0;
    function backFromAway() {
      var gone = awayAt ? Date.now() - awayAt : 0; awayAt = 0;
      if (gone < 15 * 60000 || reloading || openTrades() > 0 || busyElsewhere()) return;
      try {
        var st = $('screenTrade'); if (!st || st.classList.contains('hidden') || !st.offsetWidth) return;
        if (document.querySelector('.modal-backdrop.active, #drawerProfile.on, .oro-welcome')) return;
        if (document.documentElement.classList.contains('fs-trade')) return;
      } catch (eA) { return; }
      reloading = true;
      try { var L = $('oroLoader'); if (L) L.classList.remove('off'); } catch (eL) { /* ignore */ }
      try { location.reload(); } catch (eR2) { reloading = false; }
    }
    document.addEventListener('visibilitychange', function () { if (document.hidden) awayAt = Date.now(); else backFromAway(); });
    window.addEventListener('pagehide', function () { if (!awayAt) awayAt = Date.now(); });
    window.addEventListener('pageshow', function (ev) { if (ev && ev.persisted) backFromAway(); });
  }

  function lockGestures() { /* no global capture / stopPropagation */ }

  function enterApp(opts) {
    opts = opts || {};
    clearAuthTabIntent();
    markBootReady();
    try {
      var u = user();
      if (u && !isGuest(u)) {
        try { sessionStorage.removeItem('oro_demo_preview'); } catch (eClr) { /* ignore */ }
      }
      if (u) migrateLegacyDemo(u);
      if (u && !isGuest(u)) {
        if (D6.Auth && D6.Auth.seedFreshDemo) D6.Auth.seedFreshDemo(u);
        else {
          var demoNow = Number(D6.Store.demoBalance(u) || 0);
          if (demoNow <= 0 && !(Number(u.demoTrades) > 0)) {
            D6.Store.setBalanceMode(u, 'demo', D6.CONFIG.DEMO_START || 1000000);
          }
        }
      }
      restoreSettleLedger();
      stake = D6.CONFIG.MIN_STAKE || 1;
      if ($('inputStake')) $('inputStake').value = stake;
      setModeUi(u);
      setAdminBtns(u);
      syncAuthQuick();
      setModeChrome(u);
      updateAssetUi();
      updateDurationUi();
      if (u && D6.Engine.restoreOpen) D6.Engine.restoreOpen(u);
      if (u && D6.Engine.flushSettlements) D6.Engine.flushSettlements(u);
      if (D6.Chart && D6.Chart.applyOpenTradeVisual && D6.Engine.getTrades) {
        var bootMode = u && u.mode === 'real' ? 'real' : 'demo';
        D6.Engine.getTrades(bootMode).forEach(function (t) { D6.Chart.applyOpenTradeVisual(t); });
      }
      if (u && u.mode === 'real') {
        var bootReal = Number(D6.Store.realBalance ? D6.Store.realBalance(u) : 0);
        if (bootReal > 0) updateBalance(false);
      } else {
        updateBalance(false);
      }
      renderHistory();
      D6.I18N.apply();
      showScreen('screenTrade');
      try {
        if (D6.Chart && D6.Chart.setAsset) D6.Chart.setAsset(assetId(u));
      } catch (eAsset) { try { console.warn(eAsset); } catch (eA) { /* ignore */ } }
      try {
        if (D6.Chart && D6.Chart.start) D6.Chart.start();
      } catch (eStart) { try { console.warn(eStart); } catch (eS) { /* ignore */ } }
      requestAnimationFrame(function () {
        try {
          if (D6.Chart && D6.Chart.resize) D6.Chart.resize();
          requestAnimationFrame(function () {
            try { if (D6.Chart && D6.Chart.resize) D6.Chart.resize(); } catch (eR) { /* ignore */ }
          });
          setTimeout(function () { try { if (D6.Chart && D6.Chart.resize) D6.Chart.resize(); } catch (e1) { /* ignore */ } }, 120);
          setTimeout(function () { try { if (D6.Chart && D6.Chart.resize) D6.Chart.resize(); } catch (e2) { /* ignore */ } }, 400);
          setTimeout(function () {
            try {
              if (D6.Chart && D6.Chart.resize) D6.Chart.resize();
              if (D6.Chart && D6.Chart.flushOpenTradeVisuals) D6.Chart.flushOpenTradeVisuals();
            } catch (e3) { /* ignore */ }
          }, 600);
          // 2026-10-20 (propriétaire) : plus jamais de plein écran forcé après inscription / connexion — le joueur arrive sur
          // l'écran normal et choisit lui-même (le bouton PLEIN ÉCRAN clignote légèrement pour être vu).
          if (false && opts.openFullscreen) {
            setTimeout(function () {
              try {
                enterTradeFullscreen();
                bumpChartLayout();
              } catch (eFs) { try { console.warn('Mobile display fallback:', eFs); } catch (e4) { /* ignore */ } }
            }, 400);
          }
        } catch (eBootFs) {
          try { console.warn('Mobile display fallback:', eBootFs); } catch (e5) { /* ignore */ }
        }
      });
      refreshRemoteVault();
      startBanWatch();
      checkDepositReturn();
      syncTradeButtons();
      startAdminPresence();
      // 2026-10-23 : nouvelle connexion → grande carte « Installer OROLADO » (avant : petite pastille sur le graphique, 10 s,
      // souvent invisible). Mêmes règles : 1 fois / 24 h, jamais après 2 refus, jamais dans l'appli ; Android : quand Chrome peut installer.
      setTimeout(function () { try { if (window.__oroInstallConn) window.__oroInstallConn(); } catch (eInst) { /* ignore */ } }, 1800);
      if (u && !isGuest(u) && D6.Supabase && D6.Supabase.startRealtime) {
        try { D6.Supabase.startRealtime(u.id); } catch (eRt) { /* ignore */ }
      }
    } catch (err) {
      try { console.warn('Mobile display fallback:', err); } catch (eW) { /* ignore */ }
      try { showScreen('screenTrade'); } catch (eS) { /* ignore */ }
    }
  }

  function loopParticles() {
    if (window.matchMedia('(max-width: 859px)').matches) return;
    var pCanvas = $('particlesCanvas');
    var pCtx = pCanvas.getContext('2d');
    var particles = [];
    // Réaffecter width/height réalloue et efface le canvas plein écran. Sous
    // une rafale de redimensionnement, le faire à chaque événement coûtait
    // plus cher que l'animation elle-même.
    function resizeP() {
      var wP = window.innerWidth;
      var hP = window.innerHeight;
      if (pCanvas.width === wP && pCanvas.height === hP) return;
      pCanvas.width = wP;
      pCanvas.height = hP;
    }
    window.addEventListener('resize', resizeP);
    resizeP();
    var i;
    for (i = 0; i < 8; i++) {
      particles.push({ x: Math.random() * pCanvas.width, y: Math.random() * pCanvas.height, s: Math.random() * 1.6 + 0.4, vy: Math.random() * 0.7 + 0.2, vx: (Math.random() - 0.5) * 0.25, a: Math.random() * 0.22 + 0.06, col: Math.random() > 0.45 ? '#FFA000' : '#FFD700' });
    }
    function loop() {
      if (document.hidden) { requestAnimationFrame(loop); return; }
      pCtx.clearRect(0, 0, pCanvas.width, pCanvas.height);
      particles.forEach(function (p) {
        p.y += p.vy; p.x += p.vx;
        if (p.y > pCanvas.height) { p.y = -6; p.x = Math.random() * pCanvas.width; }
        pCtx.globalAlpha = p.a; pCtx.fillStyle = p.col;
        pCtx.beginPath(); pCtx.arc(p.x, p.y, p.s, 0, Math.PI * 2); pCtx.fill();
      });
      pCtx.globalAlpha = 1;
      requestAnimationFrame(loop);
    }
    loop();
  }

  var chartBumpTimers = [];
  var chartBumpRaf = 0;
  var CHART_BUMP_DELAYS = [50, 120, 280, 500];

  function bumpChartLayout() {
    if (!(D6.Chart && D6.Chart.resize)) return;
    // Chaque événement de redimensionnement programmait cinq recalculs du
    // graphique. Sous rafale, des centaines de timers orphelins s'empilaient et
    // redessinaient le canvas bien après coup : on purge la salve précédente et
    // on ne garde qu'une passe par frame.
    while (chartBumpTimers.length) clearTimeout(chartBumpTimers.pop());
    if (chartBumpRaf) return;
    function once() {
      try {
        D6.Chart.resize();
        if (D6.Chart.drawNow) D6.Chart.drawNow();
      } catch (e) { /* ignore */ }
    }
    chartBumpRaf = requestAnimationFrame(function () {
      chartBumpRaf = 0;
      once();
      CHART_BUMP_DELAYS.forEach(function (ms) { chartBumpTimers.push(setTimeout(once, ms)); });
    });
  }

  var fsTradeHome = null;
  var fsTradeActive = false;

  function preferCssFullscreenOnly() {
    return true;
  }

  function isNativeFullscreen() {
    try {
      return !!(document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement);
    } catch (e) {
      return false;
    }
  }

  function requestFsEl(el) {
    // Mobile Android/iOS : jamais d'API native (crash / écran noir).
    if (preferCssFullscreenOnly()) return Promise.resolve();
    if (!el) return Promise.resolve();
    try {
      if (el.requestFullscreen) {
        return el.requestFullscreen({ navigationUI: 'hide' }).catch(function (err) {
          try { console.warn(err); } catch (eW) { /* ignore */ }
          try {
            return el.requestFullscreen();
          } catch (e2) {
            try { console.warn(e2); } catch (e3) { /* ignore */ }
            return Promise.resolve();
          }
        }).catch(function (err2) {
          try { console.warn(err2); } catch (e4) { /* ignore */ }
          return Promise.resolve();
        });
      }
      if (el.webkitRequestFullscreen) {
        try { el.webkitRequestFullscreen(); } catch (eWfs) { try { console.warn(eWfs); } catch (e5) { /* ignore */ } }
        return Promise.resolve();
      }
      if (el.webkitRequestFullScreen) {
        try { el.webkitRequestFullScreen(); } catch (eWfs2) { try { console.warn(eWfs2); } catch (e6) { /* ignore */ } }
        return Promise.resolve();
      }
      if (el.msRequestFullscreen) {
        try { el.msRequestFullscreen(); } catch (eMs) { try { console.warn(eMs); } catch (e7) { /* ignore */ } }
        return Promise.resolve();
      }
    } catch (e) {
      try { console.warn(e); } catch (e8) { /* ignore */ }
      return Promise.resolve();
    }
    return Promise.resolve();
  }

  function exitFsNative() {
    if (preferCssFullscreenOnly()) return Promise.resolve();
    try {
      if (document.exitFullscreen) return document.exitFullscreen().catch(function (err) {
        try { console.warn(err); } catch (e) { /* ignore */ }
      });
      if (document.webkitExitFullscreen) {
        try { document.webkitExitFullscreen(); } catch (eW) { try { console.warn(eW); } catch (e2) { /* ignore */ } }
        return Promise.resolve();
      }
      if (document.msExitFullscreen) {
        try { document.msExitFullscreen(); } catch (eM) { try { console.warn(eM); } catch (e3) { /* ignore */ } }
        return Promise.resolve();
      }
    } catch (e) {
      try { console.warn(e); } catch (e4) { /* ignore */ }
    }
    return Promise.resolve();
  }

  function isFsDesktop() {
    try { return window.matchMedia('(min-width: 860px)').matches; } catch (e) { return false; }
  }
  function syncFsCapsule() {
    var mid = $('fsTopMid');
    var home = $('fsTopMidHome');
    var pad = $('fsPadCapsule');
    if (!mid || !home || !pad) return;
    // Design Galaxy : DÉMO / COMPTE RÉEL restent en haut du plein écran, sur PC comme sur téléphone
    // (dans la colonne de droite ils étaient écrasés entre ACHETER et VENDRE).
    var desktop = false;
    if (desktop) {
      if (mid.parentNode !== pad) pad.appendChild(mid);
    } else if (mid.parentNode !== home) {
      home.appendChild(mid);
    }
  }

  function mountTradeFullscreen() {
    var wrap = $('tradeWrap');
    var slot = $('fsTradeSlot');
    var overlay = $('fsTradeOverlay');
    if (!wrap || !slot || !overlay || fsTradeActive) return false;
    try {
      fsTradeHome = { parent: wrap.parentNode, next: wrap.nextSibling };
      slot.appendChild(wrap);
      overlay.classList.add('on');
      overlay.removeAttribute('hidden');
      overlay.style.removeProperty('display');
      overlay.style.removeProperty('pointer-events');
      overlay.style.removeProperty('visibility');
      overlay.setAttribute('aria-hidden', 'false');
      document.documentElement.classList.add('fs-trade');
      document.documentElement.classList.add('is-fullscreen');
      document.body.classList.add('is-fullscreen');
      document.body.style.overflow = 'hidden';
      fsTradeActive = true;
      syncFsCapsule();
      try { setTimeout(placeFsStakeWin, 60); setTimeout(placeFsStakeWin, 400); } catch (ePl) { /* ignore */ }
      var enterBtn = $('btnChartFs');
      if (enterBtn) {
        enterBtn.setAttribute('aria-pressed', 'true');
        enterBtn.title = t('fsExit') || 'Quitter le plein écran';
      }
      bumpChartLayout();
      return true;
    } catch (eMount) {
      try { console.warn(eMount); } catch (eW) { /* ignore */ }
      return false;
    }
  }

  function unmountTradeFullscreen() {
    var wrap = $('tradeWrap');
    var overlay = $('fsTradeOverlay');
    if (!wrap || !fsTradeActive) return;
    try {
      if (fsTradeHome && fsTradeHome.parent) {
        if (fsTradeHome.next && fsTradeHome.next.parentNode === fsTradeHome.parent) {
          fsTradeHome.parent.insertBefore(wrap, fsTradeHome.next);
        } else {
          fsTradeHome.parent.appendChild(wrap);
        }
      }
      fsTradeHome = null;
      fsTradeActive = false;
      if (overlay) {
        overlay.classList.remove('on');
        overlay.setAttribute('hidden', '');
        overlay.setAttribute('aria-hidden', 'true');
      }
      document.documentElement.classList.remove('fs-trade');
      document.documentElement.classList.remove('is-fullscreen');
      document.body.classList.remove('is-fullscreen');
      document.body.style.overflow = '';
      var stage = document.querySelector('.chart-stage');
      if (stage) {
        stage.style.height = '';
        stage.style.minHeight = '';
      }
      var enterBtn = $('btnChartFs');
      if (enterBtn) {
        enterBtn.setAttribute('aria-pressed', 'false');
        enterBtn.title = t('fsEnter') || 'PLEIN ÉCRAN';
        enterBtn.setAttribute('aria-label', t('fsEnter') || 'PLEIN ÉCRAN');
      }
      bumpChartLayout();
      syncFsCapsule();
    } catch (eUn) {
      try { console.warn(eUn); } catch (eW) { /* ignore */ }
      fsTradeActive = false;
    }
  }

  function enterTradeFullscreen() {
    var trade = $('screenTrade');
    if (!trade || trade.classList.contains('hidden')) return;
    try {
      closeDrawer();
      if (!mountTradeFullscreen()) return;
      // Mobile : CSS only. Desktop : native optionnel, jamais bloquant.
      if (!preferCssFullscreenOnly()) {
        var overlay = $('fsTradeOverlay');
        requestFsEl(overlay || document.documentElement)
          .then(function () { bumpChartLayout(); })
          .catch(function (err) {
            try { console.warn(err); } catch (e) { /* ignore */ }
            bumpChartLayout();
          });
      } else {
        bumpChartLayout();
      }
    } catch (eEnter) {
      try { console.warn(eEnter); } catch (eW) { /* ignore */ }
    }
  }

  function leaveTradeFullscreen() {
    try {
      unmountTradeFullscreen();
      setTimeout(function () { fillSafariGap(true); }, 350);
      if (isNativeFullscreen()) {
        Promise.resolve(exitFsNative()).catch(function (err) {
          try { console.warn(err); } catch (e) { /* ignore */ }
        });
      }
      bumpChartLayout();
    } catch (eLeave) {
      try { console.warn(eLeave); } catch (eW) { /* ignore */ }
    }
  }

  function bindAssetColumnArrows() {
    // Plein écran couché : la colonne des indices a deux flèches (haut / bas) quand tout ne tient pas.
    // Utile sur télé (pointeur de télécommande) et partout ailleurs ; le défilement au doigt reste possible.
    var bar = document.querySelector('#fsTradeOverlay .asset-bar') || $('assetBar');
    var ov = $('fsTradeOverlay');
    if (!ov || ov.__oroArrows) return;
    ov.__oroArrows = true;
    function mk(dir) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'fs-col-arrow fs-col-' + dir;
      b.setAttribute('aria-label', dir === 'up' ? 'Up' : 'Down');
      b.innerHTML = dir === 'up' ? '&#9650;' : '&#9660;';
      b.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var col = document.querySelector('#fsTradeOverlay .asset-bar');
        if (!col) return;
        try { col.scrollBy({ top: (dir === 'up' ? -1 : 1) * Math.max(80, col.clientHeight * 0.6), behavior: 'smooth' }); }
        catch (eS) { col.scrollTop += (dir === 'up' ? -1 : 1) * 120; }
      });
      ov.appendChild(b);
      return b;
    }
    var up = mk('up');
    var down = mk('down');
    function sync() {
      var col = document.querySelector('#fsTradeOverlay .asset-bar');
      var on = !!(col && ov.classList.contains('on') && col.scrollHeight > col.clientHeight + 4 && col.clientWidth < col.clientHeight);
      if (on) {
        var r = col.getBoundingClientRect();
        up.style.left = down.style.left = (r.left + r.width / 2 - 18) + 'px';
        up.style.top = (r.top + 2) + 'px';
        down.style.top = (r.bottom - 30) + 'px';
        up.classList.toggle('dim', col.scrollTop <= 2);
        down.classList.toggle('dim', col.scrollTop + col.clientHeight >= col.scrollHeight - 2);
      }
      up.style.display = down.style.display = on ? 'flex' : 'none';
    }
    setInterval(sync, 400);
    document.addEventListener('scroll', sync, true);
  }

  function bindFullscreenTrade() {
    var enter = $('btnChartFs');
    var exit = $('btnChartFsExit');
    try { bindAssetColumnArrows(); } catch (eArr) { /* ignore */ }
    if (IS_TV) {
      // Télé : la vue plein écran (actifs à gauche, graphique, gros boutons à droite) est la plus adaptée ;
      // elle s'ouvre toute seule une fois. « QUITTER » ramène à la vue normale (profil, inscription…).
      var tvTries = 0;
      var tvTimer = setInterval(function () {
        tvTries++;
        var tr = $('screenTrade');
        if (tr && !tr.classList.contains('hidden') && !fsTradeActive) {
          clearInterval(tvTimer);
          try { enterTradeFullscreen(); } catch (eTvFs) { /* ignore */ }
        } else if (fsTradeActive || tvTries > 40) {
          clearInterval(tvTimer);
        }
      }, 500);
    }
    if (enter) {
      enter.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (fsTradeActive) leaveTradeFullscreen();
        else enterTradeFullscreen();
      });
    }
    if (exit) {
      exit.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        leaveTradeFullscreen();
      });
    }
    function onFsChange() {
      try {
        if (!isNativeFullscreen() && fsTradeActive && !preferCssFullscreenOnly()) {
          unmountTradeFullscreen();
        }
        if (fsTradeActive) bumpChartLayout();
      } catch (eFs) {
        try { console.warn(eFs); } catch (eW) { /* ignore */ }
      }
    }
    document.addEventListener('fullscreenchange', onFsChange);
    document.addEventListener('webkitfullscreenchange', onFsChange);
    document.addEventListener('MSFullscreenChange', onFsChange);
    window.addEventListener('orientationchange', function () {
      try {
        if (!fsTradeActive) return;
        setTimeout(function () {
          try { bumpChartLayout(); } catch (eB) { try { console.warn(eB); } catch (e) { /* ignore */ } }
        }, 220);
      } catch (eO) { try { console.warn(eO); } catch (e) { /* ignore */ } }
    });
    window.addEventListener('resize', function () {
      try { syncFsCapsule(); } catch (eC) { /* ignore */ }
      try { setTimeout(placeFsStakeWin, 120); } catch (ePw) { /* ignore */ }
      try { setTimeout(syncTopBtnHeight, 120); } catch (eTh) { /* ignore */ }
      try { bumpChartLayout(); } catch (eR) { try { console.warn(eR); } catch (e) { /* ignore */ } }
    });
  }

  D6.App = {
    // v2676 — pour js/live.js
    openModal: function (id) { openModal(id); },
    closeModal: function (id) { closeModal(id); },
    toast: function (m, k, ms) { toast(m, k, ms); },
    showAuth: function (w) { try { showAuthScreen(w || 'register'); } catch (e) { /* ignore */ } },
    authReturn: function (fn) {
      authReturnFn = typeof fn === 'function' ? fn : null; authReturnAt = Date.now();
      // la page encore ouverte (avant que la section se ferme) : pour y revenir même après un rechargement (Google)
      authReturnRoute = null;
      try { if (authReturnFn && D6.Route && D6.Route.get) authReturnRoute = D6.Route.get(); } catch (eRg) { authReturnRoute = null; }
    },
    openDeposit: function () { try { openDeposit(); } catch (e) { /* ignore */ } }, // v2689 — roue / jauge (js/gifts-home.js)
    refreshVault: function () { try { return refreshRemoteVault(); } catch (e) { /* ignore */ } }, // v2690 — casino (js/casino.js)
    // 2026-12-09 (propriétaire : joueur qui mise ses 3 $ sur un coupon, l'appli remontre 3 $) : solde RÉEL renvoyé par le serveur
    // juste après une mise Paris / Casino (réponse du débit = vrai solde) → adopté tout de suite, 0 compris (sans trade ouvert).
    serverRealAfterPlay: function (bal) {
      try {
        var v = Number(bal);
        if (!user() || !isFinite(v) || v < 0 || openRealStake() > 0.009 || openLiveRealStake() > 0.009) return;
        if (applyOfficialReal(v, { fromTrade: true, force: true, allowZero: true })) { if (v <= 0.009) D6.zeroAt = Date.now(); updateBalance(false); }
      } catch (e) { /* ignore */ }
    },
    onRemoteAccount: function () {
      updateBalance(false);
      fillProfile();
      patchHistorySoon();
    },
    updateBalance: updateBalance,
    getBalanceLocks: getBalanceLocks,
    tradeBalanceFrozen: tradeBalanceFrozen,
    boot: function () {
      if (D6.App._booted) return;
      D6.App._booted = true;
      try {
        try { unlockPointerLayers(); } catch (eUnlock) { /* ignore */ }
        try { if (window.oroPurgeDeadOverlays) window.oroPurgeDeadOverlays(); } catch (ePurge) { /* ignore */ }
        try { forceClickableTree(); } catch (eForce0) { /* ignore */ }
        try { captureUtmSource(); } catch (e0) { try { console.warn(e0); } catch (e) { /* ignore */ } }
        try { lockGestures(); } catch (e1) { try { console.warn('Mobile display fallback:', e1); } catch (e) { /* ignore */ } }
        try { fillLangBars(); } catch (e2) { /* ignore */ }
        try { paintDepositLabel(); } catch (eDep0) { /* ignore */ }
        try { fillCountrySelects(); } catch (e3) { /* ignore */ }
        try { D6.I18N.apply(); } catch (e4) { /* ignore */ }
        try { if (D6.I18N.refineFromGeo) D6.I18N.refineFromGeo(); } catch (e4b) { /* ignore */ }
        try { applyAndroidTradeHint(); } catch (e5) { /* ignore */ }
        try { bindAuth(); } catch (e6) { try { console.warn(e6); } catch (e) { /* ignore */ } }
        try { bindTrade(); } catch (e7) { try { console.warn(e7); } catch (e) { /* ignore */ } }
        try { bindGlobalTradeClicks(); } catch (e7b) { /* ignore */ }
        try { bindModals(); } catch (e9) { /* ignore */ }
        try { bindFullscreenTrade(); } catch (e10) { try { console.warn('Mobile display fallback:', e10); } catch (e) { /* ignore */ } }
        try { bindAdmin(); } catch (e11) { /* ignore */ }
        try { bindInstall(); } catch (e12) { /* ignore */ }
        try { loopParticles(); } catch (e13) { /* ignore */ }
      window.addEventListener('message', function (ev) {
        var d = ev && ev.data;
        if (!d || d.orolado !== 'deposit-done') return;
        // v2463 — seulement notre propre page (pay-blank.html), jamais un autre site.
        if (ev.origin && location.origin && ev.origin !== location.origin) return;
        var ref = d.ref || '';
        if (ref) {
          try { localStorage.setItem('oro_dep_ref', ref); } catch (e) {}
          depositRef = ref;
        }
        // pay-blank.html n'est atteinte qu'au bout du parcours Maketou :
        // c'est une preuve de retour, transmise au serveur pour le journal.
        depositReturn = { state: 'success', params: Object.assign({ source: 'pay-blank' }, d.params || {}) };
        checkDepositReturn(true);
      });
      document.addEventListener('orolado-deposit-completed', function (ev) {
        var ref = (ev && ev.detail && ev.detail.ref) || '';
        try { if (!ref) ref = sessionStorage.getItem('oro_dep_ref') || localStorage.getItem('oro_dep_ref') || ''; } catch (e) { ref = ref || ''; }
        if (ref && !depositApplied) startDepositWatch(ref);
        else checkDepositReturn();
      });
      D6.Engine.onSettled = applyOutcome;
      var tapEv = window.PointerEvent ? 'pointerdown' : 'touchstart';
      document.addEventListener(tapEv, function (e) {
        unlockAudio();
        if ($('screenTrade') && $('screenTrade').classList.contains('hidden')) return;
        if (e.target && e.target.closest && e.target.closest('button, .qbtn, .dur-chip, .mode-btn, .asset-chip')) {
          if (e.target.closest('#btnCall, #btnPut')) return;
          if (e.target.closest('#casinoModal')) return; // v2832 : le casino a ses propres sons (js/sfx.js) — pas de « tap » ni de vibration à chaque bouton
          playTap();
        }
      }, { passive: true });
      document.addEventListener('touchstart', unlockAudio, { passive: true });
      document.addEventListener('click', unlockAudio, { passive: true });
      var lastHud = 0;
      try {
        if ($('chartCanvas') && D6.Chart && D6.Chart.attach) {
          D6.Chart.attach($('chartCanvas'), function (ts) {
            try {
              if (!$('screenTrade') || $('screenTrade').classList.contains('hidden') || document.hidden) return;
              if (ts - lastHud < 80) return;
              lastHud = ts;
              updatePriceHud();
            } catch (eHud) { /* ignore */ }
          });
        }
      } catch (eChart) {
        try { console.warn('Mobile display fallback:', eChart); } catch (e) { /* ignore */ }
      }
      setInterval(function () {
        try {
          var u = user();
          if (u && D6.Engine.flushSettlements) D6.Engine.flushSettlements(u);
          patchHistorySoon();
          syncTradeButtons();
        } catch (eTick) { /* ignore */ }
      }, 1000);
      document.addEventListener('click', closeLangMenus);
      window.addEventListener('resize', closeLangMenus);
      document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
          closeLangMenus();
          closeDrawer();
        }
      });
      function persistLiveTrades() {
        var uLive = user();
        if (uLive && D6.Engine.flushSettlements) {
          try { D6.Engine.flushSettlements(uLive); } catch (eF) { /* ignore */ }
        }
      }
      document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
          persistLiveTrades();
          return;
        }
        unlockAudio();
        resumeAfterSleep();
      });
      window.addEventListener('pagehide', persistLiveTrades);
      window.addEventListener('freeze', persistLiveTrades);
      window.addEventListener('pageshow', function () {
        if (document.hidden) return;
        resumeAfterSleep();
      });
      document.addEventListener('resume', function () {
        if (!document.hidden) resumeAfterSleep();
      });
      setInterval(updatePayoutUi, 2500);
      if (location.hash.indexOf('#preview') === 0) {
        (async function () {
          var existing = D6.Store.findByEmail('preview@orolado.local');
          if (existing) D6.Store.setSession({ userId: existing.id, at: D6.nowIso() });
          else await D6.Auth.register({ displayName: 'Preview', email: 'preview@orolado.local', phone: '0700000001', countryCode: '+225', password: 'preview1', passwordConfirm: 'preview1', acceptTerms: true });
          enterApp();
        })();
        return;
      }
      function finishBoot() {
        try {
          if (D6.Auth.current() && !isGuest(D6.Auth.current())) {
            enterApp();
            return;
          }
          var wantAuth = '';
          try { wantAuth = sessionStorage.getItem('oro_auth_tab') || ''; } catch (eWant) { wantAuth = ''; }
          // v2565 — liens de la page orolado.online : « ?inscription=1 » / « ?connexion=1 » ouvrent le bon écran.
          try { if (/[?&]inscription=1\b/.test(location.search)) wantAuth = 'register'; else if (/[?&]connexion=1\b/.test(location.search)) wantAuth = 'login'; } catch (eQ) { /* ignore */ }
          // 2026-11-16 (propriétaire) : orolado.com/?partenaire=1 (pub pour recruter des affiliés) → inscription + message clair ;
          // juste après l'inscription, js/portal.js ouvre la page Partenaire (son lien, ses gains).
          var wantPartner = false; try { wantPartner = /[?&]partenaire=1\b/.test(location.search); } catch (eP) { /* ignore */ }
          if (wantPartner) wantAuth = 'register';
          if (wantAuth === 'register' || wantAuth === 'login') {
            showAuthScreen(wantAuth);
            if (wantPartner) setTimeout(function () { toast(t('partnerJoin'), 'ok', 7000); }, 600);
            return;
          }
          try { sessionStorage.setItem('oro_demo_preview', '1'); } catch (ePrev) { /* ignore */ }
          ensureGuest();
          enterApp();
        } catch (eFin) {
          try { console.warn('Mobile display fallback:', eFin); } catch (e) { /* ignore */ }
          try { ensureGuest(); enterApp(); } catch (e2) { /* ignore */ }
        }
      }
      if ($('btnGoLogin')) $('btnGoLogin').addEventListener('click', function () { showAuthScreen('login'); });
      if ($('btnGoRegister')) $('btnGoRegister').addEventListener('click', function () { showAuthScreen('register'); });
      if ($('brandLockup')) $('brandLockup').addEventListener('click', function () {
        try { sessionStorage.setItem('oro_demo_preview', '1'); } catch (eB) { /* ignore */ }
        authReturnClear(); // le logo = « aller à l'accueil » : plus de retour vers la page d'avant
        if (D6.Auth.current() && !isGuest(D6.Auth.current())) { enterApp(); return; }
        ensureGuest();
        enterApp();
      });
      if ($('btnAuthBack')) $('btnAuthBack').addEventListener('click', function () {
        var pitch = $('authRealPitch');
        if (pitch) pitch.classList.add('hidden');
        try { sessionStorage.setItem('oro_demo_preview', '1'); } catch (ePrev) { /* ignore */ }
        // v2767 (propriétaire) : on rouvre la page d'avant (jeu, Paris, Social, Cadeaux) EN PREMIER, avant d'enlever
        // l'inscription : le joueur ne voit plus l'écran de trading passer entre les deux.
        var back = authReturnArmed; authReturnClear();
        if (back) { try { back(); } catch (eBk) { /* ignore */ } }
        ensureGuest();
        enterApp();
      });
      function onBalancePlusClick() {
        var u = user();
        if (!u || isGuest(u)) { openDeposit(); return; } // v2808 : le visiteur voit la vraie page de recharge (aperçu)
        if (u.mode === 'real') {
          openDeposit();
          return;
        }
        var target = D6.CONFIG.DEMO_START || 1000000;
        var cur = D6.Store.demoBalance(u);
        // Démo déjà pleine : rien ne se passe (plus de message « Démo déjà rechargé », à la demande du propriétaire).
        if (cur >= target) return;
        D6.Store.setBalanceMode(u, 'demo', target);
        updateBalance(true);
        // Plus de message « Démo rechargée : 1 000 000 $ » (le solde qui remonte suffit, à la demande du propriétaire).
      }
      if ($('btnDemoTopup')) $('btnDemoTopup').addEventListener('click', onBalancePlusClick);
      if ($('btnFsTopup')) $('btnFsTopup').addEventListener('click', onBalancePlusClick);
      if ($('btnFsMidPlus')) $('btnFsMidPlus').addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        // v2808 : non inscrit → on quitte le plein écran et il voit la vraie page de recharge (aperçu, inscription au 1er geste).
        if (isGuest()) { leaveTradeFullscreen(); openDeposit(); return; }
        openDeposit();
      });
      if ($('closeTip')) { /* bound in bindModals */ }
      if ($('btnTipOk')) { /* bound in bindModals */ }
      (async function bootSession() {
        try {
          // v2395 — retour de Google (?code=…) : on finit la connexion avant tout le reste.
          if (D6.Auth.googleReturning && D6.Auth.googleReturning()) {
            var g = null;
            try { g = await D6.Auth.googleFinish(); } catch (eG) { g = null; }
            if (g && g.ok && D6.Auth.current() && !isGuest()) {
              if (g.isNew) metaTrack('CompleteRegistration');
              if (g.isNew) { try { if (D6.installAfterSignup) D6.installAfterSignup(); } catch (eIg) { /* ignore */ } } // 2026-10-23 : inscription Google aussi
              enterApp();
              authReturnDone();
              return;
            }
            finishBoot();
            if (g && g.reason) toast(g.reason, 'err', 4000);
            else if (g) toast(t('googleFail'), 'err', 4000);
            return;
          }
          if (/[?&]google=1(&|$)/.test(location.search) && !googleInApp()) {
            try {
              var gu = new URL(location.href);
              gu.searchParams.delete('google');
              history.replaceState(null, '', gu.pathname + gu.search + gu.hash);
            } catch (eGu) { /* ignore */ }
            // v2399 : plus de départ automatique vers l'ancienne page Google ; on ouvre la connexion,
            // le joueur touche le bouton officiel Google.
            if (!D6.Auth.current() || isGuest()) {
              setTimeout(function () { if ($('btnGoLogin')) $('btnGoLogin').click(); }, 900);
            }
          }
          var cloud = null;
          if (D6.Supabase && D6.Supabase.restore) {
            try { cloud = await D6.Supabase.restore(); } catch (e) { cloud = null; }
          }
          if (cloud && cloud.ok && D6.Auth.current() && !isGuest()) {
            enterApp();
            return;
          }
          // 2026-10-23 (propriétaire : « que les joueurs ne soient pas déconnectés facilement ») : Safari (iPhone) efface la
          // mémoire du site après 7 jours sans visite, mais garde le cookie de connexion posé par le serveur (5 ans). Avant, le
          // joueur se retrouvait déconnecté alors que sa connexion était encore valable : on la reprend avec ce cookie.
          try {
            var ckTok = D6.Api && D6.Api.token ? D6.Api.token() : '';
            if (ckTok && ckTok.indexOf('eyJ') !== 0 && (!D6.Auth.current() || isGuest())) {
              var meR = await D6.Api.post('me', {}, 6000);
              if (meR && meR.ok && meR.user && meR.user.id && !meR.user.guest && String(meR.user.email || '').indexOf('@orolado.local') < 0 && D6.Api.token() === ckTok && (!D6.Auth.current() || isGuest())) {
                D6.Store.importRemote(meR.user, meR.vault, { official: true });
                D6.Api.setToken(ckTok);
                D6.Store.setSession({ userId: meR.user.id, at: D6.nowIso(), exp: Date.now() + 100 * 365 * 24 * 60 * 60 * 1000 });
                if (D6.Auth.current() && !isGuest()) { enterApp(); return; }
              }
            }
          } catch (eCk) { /* ignore */ }
          finishBoot();
        } catch (eBoot) {
          try { console.warn('Mobile display fallback:', eBoot); } catch (e) { /* ignore */ }
          try { finishBoot(); } catch (e2) {
            try { enterApp(); } catch (e3) { /* ignore */ }
          }
        }
      })();
      } catch (errBoot) {
        try { console.warn('Mobile display fallback:', errBoot); } catch (e) { /* ignore */ }
        try { finishBoot(); } catch (e2) {
          try { enterApp(); } catch (e3) { /* ignore */ }
        }
      }
    }
  };

  try { bindGlobalTradeClicks(); } catch (eWire) { /* ignore */ }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', D6.App.boot);
  } else {
    D6.App.boot();
  }
})(window.D6 = window.D6 || {});

/* 2026-10-21 (propriétaire : « quand on maintient le + ou le −, ça doit monter / descendre vite, de plus en plus vite ») —
   boutons + / − de la mise du trading (écran normal et plein écran) et des jeux : doigt gardé appuyé = le bouton se
   répète tout seul et accélère ; au trading, les pas grandissent aussi (1 → 5 → 10 $). Un simple toucher ne change pas. */
(function () {
  'use strict';
  var SEL = '.stake-pm, #casinoModal .cg-step';
  var btn = null, tm = 0, n = 0, gap = 0;
  function stop() {
    clearTimeout(tm);
    if (btn && btn.__add0 != null) { btn.dataset.add = btn.__add0; btn.__add0 = null; }
    btn = null;
  }
  function rep() {
    if (!btn || !btn.isConnected || btn.disabled) { stop(); return; }
    n++;
    if (btn.classList.contains('stake-pm')) {
      if (btn.__add0 == null) btn.__add0 = btn.dataset.add;
      var sg = Number(btn.__add0) < 0 ? -1 : 1;
      btn.dataset.add = String(sg * (n > 40 ? 10 : n > 15 ? 5 : 1));
    }
    try { btn.click(); } catch (e) { stop(); return; }
    gap = Math.max(45, gap * 0.85);
    tm = setTimeout(rep, gap);
  }
  document.addEventListener('pointerdown', function (e) {
    if (e.button > 0) return;
    var b = e.target && e.target.closest ? e.target.closest(SEL) : null;
    if (!b) return;
    stop(); btn = b; n = 0; gap = 170;
    tm = setTimeout(rep, 420);
  }, true);
  ['pointerup', 'pointercancel'].forEach(function (ev) { window.addEventListener(ev, stop, true); });
  window.addEventListener('blur', function (e) { if (e.target === window) stop(); }); // (pas le « blur » d'un bouton)
  document.addEventListener('pointerout', function (e) { if (btn && e.target && (e.target === btn || btn.contains(e.target)) && !(e.relatedTarget && btn.contains(e.relatedTarget))) stop(); }, true);
  document.addEventListener('visibilitychange', stop);
  document.addEventListener('contextmenu', function (e) { if (e.target && e.target.closest && e.target.closest(SEL)) e.preventDefault(); }, true);
})();

// 2026-11-12 (propriétaire : « Mercado Pago déborde de son carré ») — chaque case de moyen de paiement : si le nom est plus
// large que sa case (Mercado Pago, Bancolombia, Daviplata, langues longues…), il rétrécit un peu. Jamais de débordement.
(function () {
  function fitPayLogos() {
    var pills = document.querySelectorAll('#payMethodCard .pl-logo');
    for (var i = 0; i < pills.length; i++) {
      var p = pills[i]; if (!p.clientWidth) continue;
      var lab = p.querySelector('.pl-n') || p;
      [p, lab].forEach(function (e) { e.style.removeProperty('font-size'); e.style.removeProperty('letter-spacing'); });
      var fs = parseFloat(getComputedStyle(lab).fontSize) || 12, guard = 0;
      var need = function () { var w = 0; for (var k = 0; k < p.children.length; k++) w += p.children[k].getBoundingClientRect().width; var r = document.createRange(); r.selectNodeContents(p); var tw = r.getBoundingClientRect().width; return Math.max(w, tw) > p.clientWidth - 12 || p.scrollWidth > p.clientWidth + 1; };
      while (need() && fs > 8 && guard++ < 12) { fs -= 0.5; [p, lab].forEach(function (e) { e.style.setProperty('font-size', fs + 'px', 'important'); e.style.setProperty('letter-spacing', '-0.01em', 'important'); }); }
    }
  }
  function arm() {
    var c = document.getElementById('payMethodCard');
    if (!c) return;
    if (window.ResizeObserver) { var t; new ResizeObserver(function () { clearTimeout(t); t = setTimeout(fitPayLogos, 60); }).observe(c); }
    setTimeout(fitPayLogos, 300);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', arm); else arm();
})();

/* 2026-11-13 (propriétaire : « même sur iPhone, l'enregistrement vidéo devient lent ; vieux Android : ça rame ») — MODE CALME.
   Après 8 s sans toucher l'écran, les animations DÉCORATIVES qui tournent en boucle sans fin (reflets des boutons, planètes,
   vagues, halos) se mettent en pause ; elles reprennent au premier toucher. La courbe, les prix, les chronos et les animations
   courtes (messages, gains) ne sont jamais touchés. Mesuré : moins d'images d'écran redessinées quand on regarde la courbe. */
(function () {
  if (typeof document.getAnimations !== 'function') return;
  var paused = [], calm = false, t = 0;
  function isLoop(a) {
    try {
      var tm = a.effect && a.effect.getTiming && a.effect.getTiming(); if (!(tm && tm.iterations === Infinity && a.playState === 'running')) return false;
      // seulement le décor de l'écran de trading / barre du haut (jamais une fenêtre ouverte : sablier de dépôt, chargement…)
      var el = a.effect.target; if (!el || !el.closest) return false;
      return !!el.closest('#screenTrade,#fsTradeOverlay,.topbar') && !el.closest('.modal-backdrop,#oroLoader,.toast,.oro-toast');
    } catch (e) { return false; }
  }
  function goCalm() {
    if (calm || document.hidden) return;
    calm = true; paused = [];
    try { document.getAnimations().forEach(function (a) { if (isLoop(a)) { try { a.pause(); paused.push(a); } catch (e1) { /* ignore */ } } }); } catch (e) { /* ignore */ }
  }
  function wake() {
    clearTimeout(t); t = setTimeout(goCalm, 8000);
    if (!calm) return;
    calm = false;
    var list = paused; paused = [];
    list.forEach(function (a) { try { if (a.playState === 'paused') a.play(); } catch (e2) { /* ignore */ } });
  }
  ['pointerdown', 'touchstart', 'keydown', 'wheel'].forEach(function (ev) { document.addEventListener(ev, wake, { capture: true, passive: true }); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) wake(); });
  t = setTimeout(goCalm, 12000);
})();

/* 2026-11-13 (test de fluidité) : l'appli iPhone utilisait des règles CSS « :has() » sur toute la page (fenêtre ouverte ?) —
   recalculées à CHAQUE changement de la page. Remplacées par 3 classes posées ici, seulement quand une fenêtre s'ouvre / se ferme. */
(function () {
  var R = document.documentElement, mo = null, seen = typeof WeakSet === 'function' ? new WeakSet() : null;
  function sync() {
    if (!R.classList.contains('ios-app')) return;
    var any = false, any2 = false, live = false;
    var list = document.querySelectorAll('.modal-backdrop.active, #liveModal.active');
    for (var i = 0; i < list.length; i++) { var m = list[i]; if (m.id === 'liveModal') live = true; if (m.classList.contains('modal-backdrop')) { any = true; if (m.id !== 'historySheet' && m.id !== 'financeModal') any2 = true; } }
    if (R.classList.contains('oro-mopen') !== any) R.classList.toggle('oro-mopen', any);
    if (R.classList.contains('oro-mopen2') !== any2) R.classList.toggle('oro-mopen2', any2);
    if (R.classList.contains('oro-mlive') !== live) R.classList.toggle('oro-mlive', live);
  }
  function hook() {
    if (!R.classList.contains('ios-app')) return;
    if (!mo && window.MutationObserver) mo = new MutationObserver(sync);
    document.querySelectorAll('.modal-backdrop, #liveModal').forEach(function (m) { if (seen && seen.has(m)) return; if (seen) seen.add(m); if (mo) mo.observe(m, { attributes: true, attributeFilter: ['class'] }); });
    sync();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hook); else hook();
  setInterval(hook, 2000);
  // 2026-11-16 (propriétaire, appli iPhone : « Paris monte, descend, vibre avant de se placer ») : une fenêtre créée APRÈS le
  // dernier passage n'était vue qu'au passage suivant (jusqu'à 2 s) → la fenêtre changeait de taille sous les yeux. On revérifie
  // tout de suite après chaque toucher / clic (et au cadre suivant).
  function soon() { setTimeout(hook, 0); try { requestAnimationFrame(hook); } catch (e) { /* ignore */ } }
  document.addEventListener('click', soon, true);
  document.addEventListener('touchend', soon, { capture: true, passive: true });
  try { if (window.MutationObserver && document.body) new MutationObserver(hook).observe(document.body, { childList: true }); } catch (eB) { /* ignore */ }
})();

/* 2026-11-23 (propriétaire : « quand on touche une photo dans les messages, l'écran devient noir ») — VISIONNEUSE DE PHOTOS,
   comme WhatsApp : la photo s'ouvre en grand PAR-DESSUS l'écran (position fixe, jamais en haut d'une liste défilée), un toucher
   zoome ×2 (on peut alors la faire glisser), ✕ ou toucher le fond ferme. Pour : Écris-nous (équipe), groupes, Social. */
(function () {
  var st = document.createElement('style');
  // 2026-11-23 : la croix est dans une BARRE en haut (jamais sur la photo, même une longue capture) ; la photo dessous
  var TOP = 'calc(env(safe-area-inset-top,0px) + 58px)';
  st.textContent = '#oroImgV{position:fixed;inset:0;z-index:2147483000;display:flex;align-items:center;justify-content:center;padding-top:' + TOP + ';box-sizing:border-box;background:rgba(0,0,0,.96);overflow:auto;-webkit-overflow-scrolling:touch;overscroll-behavior:contain}' +
    '#oroImgV[hidden]{display:none!important}#oroImgV img{max-width:100vw;max-height:calc(100dvh - 70px);object-fit:contain;display:block;margin:auto;transition:none}' +
    '#oroImgV.z{display:block}#oroImgV.z img{max-width:none;max-height:none;width:200vw;height:auto}' +
    '#oroImgV .bar{position:fixed;left:0;right:0;top:0;height:' + TOP + ';background:#000;z-index:2;pointer-events:none}' +
    '#oroImgV .x{position:fixed;top:calc(env(safe-area-inset-top,0px) + 8px);right:12px;width:42px;height:42px;border:0;border-radius:50%;background:rgba(255,255,255,.16);color:#fff;font:700 22px/42px system-ui;text-align:center;z-index:3;pointer-events:auto}' +
    '#oroImgV .ld{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);color:#ddd;font:600 14px system-ui}';
  (document.head || document.documentElement).appendChild(st);
  var box = null;
  function close() { if (!box) return; box.hidden = true; box.classList.remove('z'); box.innerHTML = ''; }
  function show(src) {
    if (!src) return;
    if (!box) {
      box = document.createElement('div'); box.id = 'oroImgV'; box.hidden = true; box.setAttribute('role', 'dialog');
      document.body.appendChild(box);
      box.addEventListener('click', function (e) {
        if (e.target.closest('.x')) { close(); return; }
        if (e.target.tagName === 'IMG') { box.classList.toggle('z'); return; } // toucher la photo : zoom ×2 / normal
        close();
      });
    }
    box.innerHTML = '<span class="bar"></span><span class="ld">…</span><img alt=""><button type="button" class="x" aria-label="✕">✕</button>';
    var im = box.querySelector('img');
    im.onload = function () { var l = box.querySelector('.ld'); if (l) l.remove(); };
    im.onerror = function () { var l = box.querySelector('.ld'); if (l) l.textContent = '⚠'; };
    im.src = src; box.hidden = false; box.classList.remove('z'); box.scrollTop = 0;
  }
  window.D6 = window.D6 || {}; D6.imgView = show;
  document.addEventListener('click', function (e) {
    var im = e.target && e.target.closest ? e.target.closest('.lv-m img, img.lv-pimg, .sx-b img') : null;
    if (!im || im.closest('#oroImgV')) return;
    e.preventDefault(); e.stopPropagation();
    show(im.currentSrc || im.getAttribute('src'));
  }, true);
  // bouton retour du téléphone : ferme la photo d'abord
  window.addEventListener('popstate', function () { if (box && !box.hidden) close(); });
})();
