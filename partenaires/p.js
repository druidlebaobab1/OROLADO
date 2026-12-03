/* OROLADO Partenaires — 2026-11-29 (propriétaire : « un produit fini, simple, qui marche aussi en appli Android et iPhone »).
   Site à part (dossier partenaires/), mêmes comptes et mêmes chiffres que le portail de l'appli :
   - visiteur : page d'accueil (calculateur), inscription avec code e-mail, connexion, mot de passe oublié ;
   - partenaire : affStatus (lien, codes, joueurs, gains 60 %) et affDaily (jour par jour + par code, partners_lib.php). */
(function () {
  'use strict';
  var API = '/api.php';
  var SITE = 'https://orolado.com';
  var LANGS = ['fr', 'en', 'es', 'pt', 'ar', 'tr', 'vi', 'id', 'ru', 'de', 'hi', 'zh'];
  var PUBLIC = ['home', 'login', 'join', 'forgot', 'faq', 'terms'];
  var PRIVATE = ['dash', 'links', 'codes', 'banners', 'promo', 'stats', 'players', 'wd', 'team', 'rules', 'faq', 'contact', 'terms'];
  var I = window.PT_I18N || {};
  var app = document.getElementById('app');
  var S = {
    token: '', user: null, lang: 'fr', st: null, dy: null, page: 'home', per: 'day', sDays: 1, pf: 'all', pq: '', pShow: 60,
    loading: false, err: '', at: 0, sheet: '', sv: 'day', lc: '', welcome: false, pro: null, can: '', w: null, subs: null, payForm: false, lk: { list: null, code: '', dest: 'home' }, bn: { code: '', fmt: 'sq' },
    reg: { step: 'form', email: '', name: '', until: 0 }, fg: { step: 'mail', email: '' }, calc: { p: 50, l: 20 }
  };
  var installEv = null;

  /* ---------- outils ---------- */
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } return v; }
  function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function t(k, o) { var d = I[S.lang] || I.fr || {}; var s = d[k]; if (s == null) s = (I.en && I.en[k]) || (I.fr && I.fr[k]) || k; if (o) for (var p in o) s = s.split('{' + p + '}').join(o[p]); return s; }
  function loc() { return { fr: 'fr-FR', en: 'en-US', es: 'es-ES', pt: 'pt-BR', ar: 'ar-u-nu-latn', tr: 'tr-TR', vi: 'vi-VN', id: 'id-ID', ru: 'ru-RU', de: 'de-DE', hi: 'hi-IN-u-nu-latn', zh: 'zh-CN' }[S.lang] || 'fr-FR'; }
  function dollar(n) { return ['en', 'zh', 'hi'].indexOf(S.lang) >= 0 ? '$' + n : n + ' $'; }
  function money(v) { // comme sur OROLADO : « 12,50 $ » (ou « $12.50 » en anglais, chinois, hindi)
    v = Number(v) || 0; var n;
    try { n = new Intl.NumberFormat(loc(), { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Math.abs(v)); } catch (e) { n = Math.abs(v).toFixed(2); }
    return (v < 0 ? '−' : '') + dollar(n);
  }
  function money0(v) { v = Math.round(Number(v) || 0); var n; try { n = new Intl.NumberFormat(loc()).format(v); } catch (e) { n = String(v); } return dollar(n); }
  function int(v) { try { return new Intl.NumberFormat(loc()).format(Number(v) || 0); } catch (e) { return String(v); } }
  function pct(a, b) { if (!b) return '0 %'; var p = a / b * 100; try { return new Intl.NumberFormat(loc(), { maximumFractionDigits: 1 }).format(p) + ' %'; } catch (e) { return p.toFixed(1) + ' %'; } }
  function dstr(ts, withTime) { if (!ts) return '—'; var d = new Date(ts * 1000); try { return d.toLocaleDateString(loc(), { day: '2-digit', month: '2-digit', year: 'numeric' }) + (withTime ? ' ' + d.toLocaleTimeString(loc(), { hour: '2-digit', minute: '2-digit' }) : ''); } catch (e) { return d.toISOString().slice(0, 10); } }
  function dayLabel(iso) { var p = iso.split('-'); var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2], 12)); try { return d.toLocaleDateString(loc(), { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }); } catch (e) { return iso; } }
  function dev() { var d = ls('oro_dev'); if (!d || !/^d[a-f0-9]{16,40}$/.test(d)) { var a = new Uint8Array(12); (window.crypto || window.msCrypto).getRandomValues(a); d = 'd' + Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); ls('oro_dev', d); } return d; }
  async function sha(pw) { // même empreinte que l'appli OROLADO (js/auth.js hashPassword)
    var payload = 'orolado|' + pw;
    if (window.crypto && crypto.subtle) { var buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(payload)); return Array.from(new Uint8Array(buf)).map(function (b) { return b.toString(16).padStart(2, '0'); }).join(''); }
    return btoa(unescape(encodeURIComponent(payload)));
  }
  var toastT = 0;
  function toast(msg) { var el = document.getElementById('toast'); if (!el) { el = document.createElement('div'); el.id = 'toast'; el.className = 'toast'; el.setAttribute('role', 'status'); document.body.appendChild(el); } el.textContent = msg; el.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(function () { el.classList.remove('on'); }, 2200); }
  function copy(txt) {
    var ok = function () { toast('✓ ' + t('copied')); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(txt).then(ok, fallback); else fallback();
    function fallback() { var ta = document.createElement('textarea'); ta.value = txt; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); ok(); } catch (e) { /* ignore */ } document.body.removeChild(ta); }
  }
  function share(txt, url) { if (navigator.share) { navigator.share({ text: txt || undefined, url: url }).catch(function () {}); } else copy(url ? (txt ? txt + ' ' : '') + url : txt); }
  function standalone() { try { return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true; } catch (e) { return false; } }
  function isIos() { return /iphone|ipad|ipod/i.test(navigator.userAgent || ''); }
  function svg(name) {
    var P = {
      dash: '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
      links: '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
      codes: '<path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
      promo: '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>',
      stats: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
      players: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
      pay: '<rect x="2" y="6" width="20" height="13" rx="2"/><path d="M2 10h20M16 15h2"/><path d="M6 6V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v1"/>',
      faq: '<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>',
      contact: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
      terms: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
      menu: '<path d="M3 6h18M3 12h18M3 18h18"/>',
      out: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
      sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
      moon: '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
      copy: '<rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
      share: '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/>',
      dl: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
      refresh: '<path d="M21 12a9 9 0 1 1-3-6.7L21 8M21 3v5h-5"/>',
      trash: '<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>',
      ext: '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>',
      app: '<rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18h2"/>',
      user: '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
      bolt: '<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>', chart: '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 6-6"/>', globe: '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
      wallet: '<path d="M20 12V8H6a2 2 0 0 1 0-4h12v4"/><path d="M4 6v12a2 2 0 0 0 2 2h14v-4"/><path d="M18 12a2 2 0 0 0 0 4h4v-4z"/>', gift: '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v9H5v-9M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
      tools: '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
      texts: '<path d="M4 6h16M4 12h16M4 18h10"/>', team: '<circle cx="12" cy="7" r="3"/><circle cx="5" cy="17" r="2.5"/><circle cx="19" cy="17" r="2.5"/><path d="M12 10v3M12 13l-5 2.5M12 13l5 2.5"/>',
      shield: '<path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5z"/>', check: '<path d="M20 6 9 17l-5-5"/>', eye: '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8S1 12 1 12z"/><circle cx="12" cy="12" r="3"/>'
    };
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' + (P[name] || '') + '</svg>';
  }

  /* ---------- API ---------- */
  var NOTOK = { login: 1, registerStart: 1, registerVerify: 1, registerResend: 1, forgotOtpStart: 1, forgotOtpVerify: 1, forgotPasswordSet: 1 };
  async function api(action, data, ms) {
    var ctrl = new AbortController(); var tm = setTimeout(function () { ctrl.abort(); }, ms || 20000);
    try {
      var body = Object.assign({ action: action, token: NOTOK[action] ? '' : S.token, dev: dev(), lang: S.lang }, data || {});
      var r = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body), cache: 'no-store', credentials: 'same-origin', signal: ctrl.signal });
      clearTimeout(tm);
      var j = null; try { j = await r.json(); } catch (e) { j = null; }
      if (j && j.ok === false && /session invalide|invalid session/i.test(String(j.reason || '')) && S.token && body.token) { logout(true); return null; }
      return j;
    } catch (e) { clearTimeout(tm); return null; }
  }
  async function load(force) {
    if (S.loading) return; S.loading = true; S.err = '';
    if (force || !S.st) render();
    var tz = -new Date().getTimezoneOffset();
    // compte partenaire pro (compte à part) : un compte NEUF devient pro tout seul ; un compte joueur est refusé (pas de mélange)
    // 2026-12-01 (propriétaire : « accélérer le chargement ») : les 3 demandes partent EN MÊME TEMPS (avant : l'une après l'autre)
    var pStat = api('affStatus', { tz: tz }, 30000), pDay = api('affDaily', { tz: tz, days: 90 }, 30000);
    var pi = await api('proInfo', {}, 30000);
    if (pi && pi.ok && !pi.pro && pi.can === '') { var mg = ls('pt_mgr') || ''; pi = await api('proSetup', { mgr: mg }, 30000); if (pi && pi.ok) ls('pt_mgr', null); }
    if (!S.token) { S.loading = false; return; }
    if (!pi || !('pro' in pi)) { S.loading = false; S.err = t('errLoad'); render(); return; }
    S.pro = !!pi.pro; S.can = pi.can || ''; S.w = pi.wallet || null;
    if (!S.pro) { S.loading = false; S.st = { enabled: true }; render(); return; }
    var res = await Promise.all([pStat, pDay]);
    S.loading = false;
    if (!S.token) return;
    if (!res[0] || res[0].ok === false) { S.err = t('errLoad'); render(); return; }
    S.st = res[0]; S.dy = res[1] && res[1].ok ? res[1] : null; S.at = Date.now();
    if (S.dy && S.dy.me) { S.user = Object.assign({}, S.user || {}, S.dy.me); ls('pt_user', JSON.stringify(S.user)); }
    if (!S.lc || allCodes().indexOf(S.lc) < 0) S.lc = defCode();
    cacheSave();
    render();
  }
  /* 2026-12-01 (propriétaire : « quand il clique, ça doit montrer que ça s'actualise ») : la flèche tourne pendant le chargement
     (au moins 0,45 s), même si un chargement automatique était déjà en cours ; plus de petit message noir (propriétaire). */
  async function refreshNow() {
    if (S.refreshing) return; S.refreshing = true; render();
    var t0 = Date.now();
    while (S.loading && Date.now() - t0 < 30000) await new Promise(function (r) { setTimeout(r, 150); });
    await load(true);
    var rest = 450 - (Date.now() - t0); if (rest > 0) await new Promise(function (r) { setTimeout(r, rest); });
    S.refreshing = false; render();
  }
  /* Dernières données gardées sur le téléphone : à la réouverture, le tableau de bord s'affiche AUSSITÔT, puis se met à jour. */
  function cacheKey() { return 'pt_cache_' + String(S.token || '').slice(-12); }
  function cacheSave() { try { var j = JSON.stringify({ at: S.at, st: S.st, dy: S.dy, w: S.w, pro: S.pro }); if (j.length < 1500000) ls(cacheKey(), j); } catch (eC) { /* ignore */ } }
  function cacheLoad() { try { var c = JSON.parse(ls(cacheKey()) || 'null'); if (c && c.st && c.pro && Date.now() - (c.at || 0) < 7 * 86400000) { S.st = c.st; S.dy = c.dy; S.w = c.w; S.pro = true; S.at = c.at; if (!S.lc) S.lc = defCode(); } } catch (eC) { /* ignore */ } }
  function signedIn(tok, user) {
    S.token = tok; S.user = user || null; ls('pt_token', tok); ls('pt_user', JSON.stringify(S.user || {})); ls('pt_out', null);
    S.st = null; S.dy = null; S.pro = null; S.w = null; S.subs = null; S.page = 'dash'; history.replaceState(null, '', '#dash'); window.scrollTo(0, 0); load(true);
  }

  /* ---------- langue / thème ---------- */
  function pickLang() {
    var q = /[?&]lang=([a-z]{2})/.exec(location.search); var l = q ? q[1] : ls('pt_lang'), chosen = !!l;
    if (!l) { var nl = (navigator.languages && navigator.languages.length ? navigator.languages : [navigator.language || '']).map(function (x) { return String(x).slice(0, 2).toLowerCase(); }); for (var i = 0; i < nl.length; i++) if (LANGS.indexOf(nl[i]) >= 0 && I[nl[i]]) { l = nl[i]; break; } }
    if (!l || LANGS.indexOf(l) < 0 || !I[l]) l = I.fr ? 'fr' : 'en';
    S.lang = l; document.documentElement.lang = l; document.documentElement.dir = (I[l] && I[l].dir) || 'ltr';
    // langue du téléphone pas parmi les 12 : celle du PAYS de la connexion (ex. Espagne → espagnol)
    var nav0 = String(navigator.language || '').slice(0, 2).toLowerCase();
    if (!chosen && LANGS.indexOf(nav0) < 0) { try { fetch('/geo.php', { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) { var g = CC_LANG[String((j && j.cc) || '').toUpperCase()]; if (g && g !== S.lang && I[g] && !ls('pt_lang')) { S.lang = g; document.documentElement.lang = g; document.documentElement.dir = (I[g] && I[g].dir) || 'ltr'; render(); } }).catch(function () {}); } catch (eG) { /* ignore */ } }
  }
  function setLang(l, silent) {
    if (!I[l]) l = 'fr'; S.lang = l; ls('pt_lang', l); if (S.sheet === 'lang') S.sheet = '';
    document.documentElement.lang = l; document.documentElement.dir = (I[l] && I[l].dir) || 'ltr';
    if (S.token) document.title = 'OROLADO ' + t('brandSub'); // 2026-12-01 : la page d'accueil garde le titre choisi par le propriétaire (Google)
    if (!silent) render();
  }
  // 2026-12-01 (propriétaire) : langue = drapeau + code court (jamais de débordement) ; la liste s'ouvre dans une fenêtre.
  var FLAG = { fr: '🇫🇷', en: '🇬🇧', es: '🇪🇸', pt: '🇧🇷', ar: '🇸🇦', tr: '🇹🇷', vi: '🇻🇳', id: '🇮🇩', ru: '🇷🇺', de: '🇩🇪', hi: '🇮🇳', zh: '🇨🇳' };
  function langSelect(full) {
    return '<button type="button" class="lang-b' + (full ? ' full' : '') + '" data-sheet="lang" aria-label="' + esc(t('lang')) + '"><i class="flag">' + (FLAG[S.lang] || '🌐') + '</i><span>' + esc(full ? (I[S.lang] && I[S.lang].langName) || S.lang : S.lang.toUpperCase()) + '</span><svg class="icon chev" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg></button>';
  }
  var CC_LANG = { FR: 'fr', SN: 'fr', CI: 'fr', ML: 'fr', BF: 'fr', NE: 'fr', TG: 'fr', BJ: 'fr', GN: 'fr', CM: 'fr', GA: 'fr', CG: 'fr', CD: 'fr', MG: 'fr', BE: 'fr', CH: 'fr', CA: 'fr', HT: 'fr', TD: 'fr', CF: 'fr', BI: 'fr', RW: 'fr', DJ: 'fr', KM: 'fr', MU: 'fr', MA: 'fr', DZ: 'fr', TN: 'fr',
    ES: 'es', MX: 'es', AR: 'es', CO: 'es', PE: 'es', CL: 'es', VE: 'es', EC: 'es', BO: 'es', GQ: 'es', BR: 'pt', PT: 'pt', AO: 'pt', MZ: 'pt', CV: 'pt', GW: 'pt', ST: 'pt',
    SA: 'ar', AE: 'ar', EG: 'ar', QA: 'ar', KW: 'ar', OM: 'ar', BH: 'ar', JO: 'ar', LB: 'ar', IQ: 'ar', SY: 'ar', YE: 'ar', LY: 'ar', SD: 'ar', MR: 'ar', TR: 'tr', VN: 'vi', ID: 'id', RU: 'ru', BY: 'ru', KZ: 'ru',
    DE: 'de', AT: 'de', IN: 'hi', CN: 'zh', TW: 'zh', HK: 'zh', SG: 'zh' };
  function theme() { return document.documentElement.getAttribute('data-theme') || 'dark'; }
  function themeBtn() { return '<button class="icon-btn" data-act="theme" aria-label="' + esc(t('theme')) + '">' + svg(theme() === 'dark' ? 'sun' : 'moon') + '</button>'; }
  function toggleTheme() { var n = theme() === 'dark' ? 'light' : 'dark'; document.documentElement.setAttribute('data-theme', n); ls('pt_theme', n); var m = document.querySelector('meta[name=theme-color]'); if (m) m.content = n === 'dark' ? '#0B0A08' : '#F4F2EC'; render(); }

  /* ---------- partie publique ---------- */
  function feats() { return [['heroA', 'heroAs', 'gift'], ['heroB', 'heroBs', 'user'], ['heroC', 'heroCs', 'bolt'], ['heroD', 'heroDs', 'chart']].map(function (f) { return '<div class="feat">' + svg(f[2]) + '<div><b>' + esc(t(f[0])) + '</b><span>' + esc(t(f[1])) + '</span></div></div>'; }).join(''); }
  function calcOut() { var m = S.calc.p * S.calc.l * ((S.w && S.w.pct) ? S.w.pct / 100 : 0.6); return { m: m, y: m * 12 }; }
  // 2026-12-01 (propriétaire : « le calculateur ne doit pas s'arrêter à 500, il doit aller jusqu'à 1 million de joueurs ») :
  // curseur progressif (précis au début, de 1 à 1 000 000 au bout) ; chiffres ronds selon la taille.
  var CALC_MAXP = 1000000;
  // calculateur manager : ce que chaque partenaire gagne PAR JOUR, de 1 $ à 10 000 $ (curseur progressif)
  function mgE(v) { var x = Math.pow(10, (+v / 1000) * 4); var st = x < 20 ? 1 : x < 100 ? 5 : x < 1000 ? 10 : 100; return Math.max(1, Math.min(10000, Math.round(x / st) * st)); }
  function mgEV(e) { return Math.round(Math.log10(Math.max(1, e)) / 4 * 1000); }
  function mgCalcState() { if (!S.mgc || S.mgc.v !== 2) S.mgc = { v: 2, n: 10, e: 100 }; return S.mgc; }
  function calcP(v) { var x = Math.round(Math.pow(10, (+v / 1000) * Math.log10(CALC_MAXP))); var st = x < 100 ? 1 : x < 1000 ? 10 : x < 10000 ? 50 : x < 100000 ? 500 : 5000; return Math.max(1, Math.min(CALC_MAXP, Math.round(x / st) * st)); }
  function calcV(p) { return Math.round(Math.log10(Math.max(1, p)) / Math.log10(CALC_MAXP) * 1000); }
  function viewLogin() {
    return authLayout('<form class="auth-box" id="loginForm" autocomplete="on" novalidate><h1>' + esc(t('loginTitle')) + '</h1><p class="sub">' + esc(t('loginSameAccount')) + '</p>' +
      field('lgMail', t('email'), 'email', 'username', ' inputmode="email" autocapitalize="off" spellcheck="false"') + field('lgPass', t('password'), 'password', 'current-password') +
      '<div class="msg" id="lgMsg" role="alert"></div><button class="btn btn-gold btn-block btn-lg" id="lgBtn" type="submit">' + esc(t('loginBtn')) + '</button>' +
      '<div class="auth-links"><button type="button" class="lnk" data-go="forgot">' + esc(t('forgot')) + '</button><span>' + esc(t('noAccount')) + ' <button type="button" class="lnk" data-go="join">' + esc(t('navJoin')) + '</button></span></div></form>');
  }
  function viewForgot() {
    if (S.fg.step === 'code') {
      return authLayout('<form class="auth-box" id="fgCodeForm" novalidate><h1>' + esc(t('fgTitle')) + '</h1><p class="sub">' + esc(t('codeSub', { email: S.fg.email })) + '</p>' +
        '<label class="fld"><span>' + esc(t('codeLbl')) + '</span><input class="inp otp" id="fgCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*" placeholder="••••••"></label>' +
        field('fgPass', t('newPass'), 'password', 'new-password', ' minlength="6"') +
        '<div class="msg" id="fgMsg" role="alert"></div><button class="btn btn-gold btn-block btn-lg" id="fgBtn2" type="submit">' + esc(t('fgSave')) + '</button>' +
        '<p class="hint">' + esc(t('checkSpam')) + '</p><div class="auth-links"><button type="button" class="lnk" data-act="fgBack">' + esc(t('back')) + '</button></div></form>');
    }
    return authLayout('<form class="auth-box" id="fgForm" novalidate><h1>' + esc(t('fgTitle')) + '</h1><p class="sub">' + esc(t('fgSub')) + '</p>' +
      field('fgMail', t('email'), 'email', 'username', ' inputmode="email" autocapitalize="off" spellcheck="false"') +
      '<div class="msg" id="fgMsg" role="alert"></div><button class="btn btn-gold btn-block btn-lg" id="fgBtn" type="submit">' + esc(t('fgBtn')) + '</button>' +
      '<div class="auth-links"><button type="button" class="lnk" data-go="login">' + esc(t('back')) + '</button></div></form>');
  }
  var msgT = {};
  function setMsg(id, txt, ok) {
    var m = document.getElementById(id); if (!m) return;
    m.className = 'msg' + (ok ? ' ok' : ''); m.textContent = txt || '';
    // 2026-12-01 (propriétaire : « le message rouge reste trop ») : les messages des codes s'effacent tout seuls
    clearTimeout(msgT[id]); if (txt && id === 'codeMsg') msgT[id] = setTimeout(function () { var x = document.getElementById(id); if (x) x.textContent = ''; }, ok ? 3500 : 5000);
  }
  function busy(id, on, label) { var b = document.getElementById(id); if (b) { b.disabled = on; if (label) b.textContent = label; } }
  function srvMsg(j, fallback) { return (j && j.reason && S.lang === 'fr') ? j.reason : fallback; }
  function val(id) { var e = document.getElementById(id); return e ? String(e.value || '').trim() : ''; }
  var MAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  async function doLogin() {
    var m = val('lgMail').toLowerCase(), p = document.getElementById('lgPass').value;
    if (!MAIL.test(m)) return setMsg('lgMsg', t('errMail'));
    if (!p) return setMsg('lgMsg', t('loginErr'));
    busy('lgBtn', true, t('loginWait')); setMsg('lgMsg', '');
    var j = await api('login', { email: m, password: p }, 25000);
    busy('lgBtn', false, t('loginBtn'));
    if (!j) return setMsg('lgMsg', t('netErr'));
    if (!j.ok || !j.token) return setMsg('lgMsg', srvMsg(j, t('loginErr')));
    signedIn(j.token, j.user);
  }
  async function doRegister() {
    var n = val('rgName'), m = val('rgMail').toLowerCase(), p = document.getElementById('rgPass').value, p2 = document.getElementById('rgPass2').value;
    if (n.length < 2 || n.length > 32) return setMsg('rgMsg', t('errName'));
    if (!MAIL.test(m)) return setMsg('rgMsg', t('errMail'));
    if (p.length < 6) return setMsg('rgMsg', t('errPass'));
    if (p !== p2) return setMsg('rgMsg', t('errConfirm'));
    if (!document.getElementById('rgOk').checked) return setMsg('rgMsg', t('errAccept'));
    busy('rgBtn', true, t('loading')); setMsg('rgMsg', '');
    var j = await api('registerStart', { displayName: n, email: m, phone: '', countryCode: '', passwordHash: await sha(p), trafficSource: 'partenaires', trafficMedium: 'partner-site', trafficCampaign: '', trafficReferrer: (document.referrer || '').slice(0, 200) }, 25000);
    busy('rgBtn', false, t('regBtn'));
    if (!j) return setMsg('rgMsg', t('netErr'));
    if (!j.ok && !(j.pendingOtp || j.cooldown)) return setMsg('rgMsg', /existe déjà|already/i.test(String(j.reason || '')) ? t('errExists') : srvMsg(j, t('errSend')));
    S.reg = { step: 'code', email: m, name: n, until: Date.now() + 1000 * (parseInt(j.resendIn || j.retryIn, 10) || 60) };
    render(); var c = document.getElementById('rgCode'); if (c) c.focus();
  }
  var resendT = 0;
  function tickResend() {
    clearTimeout(resendT);
    var b = document.getElementById('rgResend'); if (!b) return;
    var s = Math.ceil((S.reg.until - Date.now()) / 1000);
    if (s > 0) { b.disabled = true; b.textContent = t('resendIn', { s: s }); resendT = setTimeout(tickResend, 1000); } else { b.disabled = false; b.textContent = t('resend'); }
  }
  var verifying = false;
  async function doRegVerify() {
    if (verifying) return;
    var c = val('rgCode').replace(/\D/g, '');
    if (c.length !== 6) return setMsg('rgMsg', t('errCode'));
    verifying = true; busy('rgBtn2', true, t('loading'));
    var j = await api('registerVerify', { email: S.reg.email, code: c }, 25000);
    verifying = false; busy('rgBtn2', false, t('verifyBtn'));
    if (!j) return setMsg('rgMsg', t('netErr'));
    if (!j.ok || !j.token) return setMsg('rgMsg', srvMsg(j, t('errCode')));
    S.welcome = true; S.reg = { step: 'form', email: '', name: '', until: 0 };
    signedIn(j.token, j.user);
  }
  async function doResend() {
    var j = await api('registerResend', { email: S.reg.email }, 25000);
    if (j && j.ok) { S.reg.until = Date.now() + 1000 * (parseInt(j.resendIn, 10) || 60); tickResend(); setMsg('rgMsg', '✓', true); }
    else if (j && j.retryIn) { S.reg.until = Date.now() + 1000 * parseInt(j.retryIn, 10); tickResend(); }
    else setMsg('rgMsg', j ? srvMsg(j, t('errSend')) : t('netErr'));
  }
  async function doForgot() {
    var m = val('fgMail').toLowerCase();
    if (!MAIL.test(m)) return setMsg('fgMsg', t('errMail'));
    busy('fgBtn', true, t('loading'));
    var j = await api('forgotOtpStart', { email: m }, 25000);
    busy('fgBtn', false, t('fgBtn'));
    if (!j) return setMsg('fgMsg', t('netErr'));
    if (!j.ok) return setMsg('fgMsg', j.field === 'resetId' ? t('fgNoAccount') : srvMsg(j, t('errSend')));
    S.fg = { step: 'code', email: m }; render(); var c = document.getElementById('fgCode'); if (c) c.focus();
  }
  async function doForgotSet() {
    var c = val('fgCode').replace(/\D/g, ''), p = document.getElementById('fgPass').value;
    if (c.length !== 6) return setMsg('fgMsg', t('errCode'));
    if (p.length < 6) return setMsg('fgMsg', t('errPass'));
    busy('fgBtn2', true, t('loading'));
    var v = await api('forgotOtpVerify', { email: S.fg.email, code: c }, 25000);
    if (!v || !v.ok || !v.otpToken) { busy('fgBtn2', false, t('fgSave')); return setMsg('fgMsg', v ? t('errCode') : t('netErr')); }
    var s = await api('forgotPasswordSet', { email: S.fg.email, otpToken: v.otpToken, newPassword: p }, 25000);
    if (!s || !s.ok) { busy('fgBtn2', false, t('fgSave')); return setMsg('fgMsg', s ? srvMsg(s, t('errSend')) : t('netErr')); }
    var j = await api('login', { email: S.fg.email, password: p }, 25000);
    busy('fgBtn2', false, t('fgSave'));
    S.fg = { step: 'mail', email: '' };
    toast('✓ ' + t('fgDone'));
    if (j && j.ok && j.token) signedIn(j.token, j.user); else go('login');
  }
  function logout(expired) {
    try { ls(cacheKey(), null); } catch (eC) { /* ignore */ }
    S.lk = { list: null, code: '', dest: 'home' };
    S.token = ''; S.user = null; S.st = null; S.dy = null; S.pro = null; S.w = null; S.subs = null; ls('pt_token', null); ls('pt_user', null); if (!expired) ls('pt_out', '1');
    S.page = 'login'; history.replaceState(null, '', '#login'); closeDrawer(); closeSheet(); render();
    if (expired) setTimeout(function () { setMsg('lgMsg', t('sessionOut')); }, 30);
  }

  /* ---------- espace partenaire ---------- */
  var NAV = [['dash', 'nDash'], ['wd', 'nWd'], ['links', 'nLinks'], ['codes', 'nCodes'], ['banners', 'nBanners'], ['promo', 'nTexts'], ['stats', 'nStats'], ['players', 'nPlayers'], ['team', 'nTeam']];
  var NAV2 = [['rules', 'nRules'], ['faq', 'nFaq'], ['contact', 'nContact'], ['terms', 'nTerms']];
  function go(p) { S.sheet = ''; closeSheet(); if (location.hash !== '#' + p) history.pushState(null, '', '#' + p); S.page = p; closeDrawer(); render(); window.scrollTo(0, 0); }
  function closeDrawer() { var s = document.querySelector('.side'), b = document.querySelector('.drawer-bg'); if (s) s.classList.remove('on'); if (b) b.classList.remove('on'); document.body.classList.remove('lock'); }
  function rev() { return (S.st && S.st.rev) || {}; }
  function defCode() { return (S.st && ((S.st.codes && S.st.codes['default']) || S.st.code)) || ''; }
  function allCodes() { var c = (S.st && S.st.codes) || {}; return [defCode()].concat(c.custom || []).filter(Boolean); }
  function linkFor(kind, code) {
    code = code || S.lc || defCode();
    if (!code) return SITE;
    if (kind === 'home') return SITE + '/r/' + code;
    var q = { reg: '&inscription=1', sport: '&paris=1', games: '&casino=1', casino: '&casino=1', virt: '&virt=1', trade: '&trade=1' }[kind] || '';
    return SITE + '/?ref=' + code + q;
  }
  function myLink() { return linkFor('home', defCode()); }
  function uname() { return (S.user && (S.user.displayName || S.user.name || (S.user.email || '').split('@')[0])) || ''; }

  /* ---------- chiffres ---------- */
  function sumRows(n) {
    var o = { clicks: 0, reg: 0, ftd: 0, ftdSum: 0, depN: 0, depU: 0, dep: 0, income: 0 };
    if (!S.dy) return o;
    if (n === 'all') return S.dy.all;
    S.dy.rows.slice(0, n).forEach(function (r) { for (var k in o) o[k] += Number(r[k]) || 0; });
    return o;
  }
  function perN() { return { day: 1, week: 7, month: 30, all: 'all' }[S.per]; }
  function chartBars(rows, keys, cls, isMoney) {
    var W = 720, H = 190, n = rows.length; if (!n) return '';
    var max = 0; rows.forEach(function (r) { keys.forEach(function (k) { max = Math.max(max, Number(r[k]) || 0); }); });
    var empty = max <= 0; if (empty) max = 1;
    var bw = W / n, g = '<line class="axis" x1="0" y1="' + (H - 18) + '" x2="' + W + '" y2="' + (H - 18) + '"/>';
    rows.forEach(function (r, i) {
      keys.forEach(function (k, j) {
        var v = Number(r[k]) || 0, h = Math.max(v > 0 ? 2 : 0, (H - 30) * v / max), w = Math.max(2, bw / keys.length - 2);
        var x = i * bw + j * (bw / keys.length) + 1;
        g += '<rect class="' + cls[j] + '" x="' + x.toFixed(1) + '" y="' + (H - 18 - h).toFixed(1) + '" width="' + w.toFixed(1) + '" height="' + h.toFixed(1) + '" rx="2"><title>' + esc(dayLabel(r.d)) + ' ' + (isMoney ? money(v) : int(v)) + '</title></rect>';
      });
    });
    var lbl = rows.filter(function (r, i) { return i % Math.ceil(n / 5) === 0; }).map(function (r) { return '<span>' + esc(r.d.slice(8, 10) + '/' + r.d.slice(5, 7)) + '</span>'; }).join('');
    return '<div class="chart-w"><span class="chart-max num">' + esc(empty ? '' : (isMoney ? money(max) : int(max))) + '</span><svg class="chart" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none" role="img">' + g + '</svg><div class="chart-x">' + lbl + '</div></div>';
  }
  function linkBox(url, big) {
    return '<div class="linkbox' + (big ? ' big' : '') + '"><code>' + esc(url.replace('https://', '')) + '</code><div class="lb-acts"><button class="btn btn-gold btn-sm" data-copy="' + esc(url) + '">' + svg('copy') + '<span>' + esc(t('copy')) + '</span></button><button class="btn btn-ghost btn-sm sq" data-share="' + esc(url) + '" aria-label="' + esc(t('share')) + '">' + svg('share') + '</button></div></div>';
  }

  /* ---------- pages ---------- */
  function codePicker() {
    var cs = allCodes(); if (cs.length < 2) return '';
    return '<label class="pick"><span>' + esc(t('forCode')) + '</span><select class="sel" data-act="lc">' + cs.map(function (c, i) { return '<option value="' + esc(c) + '"' + (c === S.lc ? ' selected' : '') + '>' + esc(c) + (i === 0 ? ' (' + esc(t('campDef')) + ')' : '') + '</option>'; }).join('') + '</select></label>';
  }
  async function codeAction(action, code) {
    var j = await api(action, { code: code });
    if (!j) { setMsg('codeMsg', t('netErr')); return; }
    if (j.codes && S.st) S.st.codes = j.codes;
    if (j.ok === false) {
      var why = j.reason === 'max' ? t('codeMax', { max: (S.st.codes && S.st.codes.max) || 5 }) : (j.reason === 'taken' || j.reason === 'default' || j.reason === 'reserved') ? t('codeTaken') : j.reason === 'bad' ? t('codeBad') : t('codeErr');
      render(); setMsg('codeMsg', why); return;
    }
    if (allCodes().indexOf(S.lc) < 0) S.lc = defCode();
    render(); if (action === 'affCodeNew') setMsg('codeMsg', '✓ ' + t('codeOk', { c: String(code).toUpperCase() }), true);
    api('affDaily', { tz: -new Date().getTimezoneOffset(), days: 90 }, 30000).then(function (d) { if (d && d.ok) S.dy = d; });
  }
  function csv() {
    if (!S.dy) return;
    var n2 = function (v) { return String(Math.round((Number(v) || 0) * 100) / 100).replace('.', ','); };
    var L = [[t('date'), t('clicks'), t('regs'), t('ftd'), t('ftdSumT'), t('depUT'), t('depN'), t('depSum'), t('colGain')].join(';')];
    S.dy.rows.slice(0, S.sDays).forEach(function (r) { L.push([r.d, r.clicks, r.reg, r.ftd, n2(r.ftdSum), r.depU || 0, r.depN, n2(r.dep), n2(r.income)].join(';')); });
    var blob = new Blob(['﻿' + L.join('\n')], { type: 'text/csv;charset=utf-8' }), a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = 'orolado-partenaires-' + new Date().toISOString().slice(0, 10) + '.csv'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }
  function plState(p) { var now = Date.now() / 1000; if (p.on) return 'on'; if (p.seen && now - p.seen < 7 * 86400) return 'act'; if (!(p.deposit > 0)) return 'new'; return 'idle'; }

  /* ---------- compte partenaire pro : retraits, managers, règles, bannières ---------- */
  function wdMsg(id, j) {
    if (!j) return setMsg(id, t('netErr'));
    var r = j.reason || '', a = money(j.available || 0);
    setMsg(id, t('wdErr_' + r, { m: money((S.w && S.w.min) || 10), a: a }) !== 'wdErr_' + r ? t('wdErr_' + r, { m: money((S.w && S.w.min) || 10), a: a }) : t('errLoad'));
  }
  async function doPayTo() {
    var m = val('pyMail').toLowerCase(), p = document.getElementById('pyPass').value;
    if (!MAIL.test(m)) return setMsg('pyMsg', t('payErr_email'));
    busy('pyBtn', true, t('loading'));
    var j = await api('proPayTo', { email: m, password: p }, 25000);
    busy('pyBtn', false, t('paySave'));
    if (!j) return setMsg('pyMsg', t('netErr'));
    if (!j.ok) return setMsg('pyMsg', t('payErr_' + (j.reason || 'bad')) !== 'payErr_' + (j.reason || 'bad') ? t('payErr_' + (j.reason || 'bad')) : t('errLoad'));
    if (j.wallet) S.w = j.wallet; S.payForm = false; render(); toast('✓ ' + t('payOk'));
  }
  async function doWithdraw() {
    var a = parseFloat(String(val('wdAmt')).replace(',', '.')) || 0, w = S.w || {};
    if (!w.pay) { setMsg('wdMsg', t('wdErr_nopay')); openSheet('payacc'); return; }
    if (a < (w.min || 10)) return setMsg('wdMsg', t('wdErr_min', { m: money(w.min || 10) }));
    if (a > (w.available || 0) + 0.001) return setMsg('wdMsg', t('wdErr_max', { a: money(w.available || 0) }));
    busy('wdBtn', true, t('wdGo'));
    var j = await api('proWithdraw', { amount: a }, 30000);
    busy('wdBtn', false, t('wdBtn'));
    if (j && j.wallet) S.w = j.wallet;
    if (!j || !j.ok) { render(); return wdMsg('wdMsg', j); }
    render(); setMsg('wdMsg', '✓ ' + t('wdOk', { a: money(j.amount), to: (j.to && j.to.email) || '' }), true); toast('✓ ' + money(j.amount));
  }
  async function doAuto() {
    var on = !(S.w && S.w.auto);
    var j = await api('proAuto', { on: on ? 1 : 0 }, 25000);
    if (j && j.wallet) S.w = j.wallet;
    render(); if (!j || !j.ok) setMsg('auMsg', t('errLoad'));
  }
  async function loadSubs() { var j = await api('proSubs', {}, 30000); S.subs = j && j.ok ? j : { rows: [], wallet: {} }; if (S.page === 'team') render(); }
  function siteUrl() { return location.origin + location.pathname.replace(/index\.html$/, ''); }
  var bnT = 0;
  // 2026-12-01 (propriétaire) : le code des bannières est TOUJOURS un des codes du partenaire (jamais un mot inventé)
  function bnCode() { var cs = allCodes(), c = String(S.bn.code || ls('pt_bncode') || '').toUpperCase(); return cs.indexOf(c) >= 0 ? c : (cs[0] || 'OROLADO'); }
  function bnTexts(it) { var gn = I[S.lang] && I[S.lang]['gn_' + it.k]; return { title: it.t ? t(it.t) : (gn || it.name), sub: t(it.s || 'bnGameS'), code: t('bnCode'), cta: t('bnCta'), age: '18+' }; }
  function bnList() { var B = window.PTBanners; var cat = S.bn.cat || 'reg'; return B.list.map(function (it, i) { return [it, i]; }).filter(function (x) { return x[0].c === cat; }); }
  function afterBanners() {
    var B = window.PTBanners; if (!B) return;
    var f = S.bn.fmt, code = bnCode(), sc = f === 'fb' ? 0.3 : f === 'st' ? 0.2 : 0.3, list = document.querySelectorAll('[data-bn]'), i = 0;
    (function next() { if (i >= list.length || S.page !== 'banners' || S.bn.fmt !== f) return; var cv = list[i++]; B.draw(cv, B.list[+cv.getAttribute('data-bn')], f, code, bnTexts(B.list[+cv.getAttribute('data-bn')]), sc).then(function () { setTimeout(next, 0); }); })();
  }
  function bnRedraw() { var B = window.PTBanners; if (!B) return; var f = S.bn.fmt, code = bnCode(), sc = f === 'fb' ? 0.3 : f === 'st' ? 0.2 : 0.3; document.querySelectorAll('[data-bn]').forEach(function (cv) { var it = B.list[+cv.getAttribute('data-bn')]; B.draw(cv, it, f, code, bnTexts(it), sc); }); }
  async function bnDownload(i, btn) {
    var B = window.PTBanners, it = B.list[i], f = S.bn.fmt, code = bnCode(), cv = document.createElement('canvas');
    if (btn) { btn.disabled = true; }
    await B.draw(cv, it, f, code, bnTexts(it), 1);
    var name = 'orolado-' + it.k + '-' + f + '-' + code + '.jpg';
    cv.toBlob(async function (blob) {
      if (btn) btn.disabled = false;
      if (!blob) return;
      try { var file = new File([blob], name, { type: 'image/jpeg' }); if (isIos() && navigator.canShare && navigator.canShare({ files: [file] })) { await navigator.share({ files: [file] }); return; } } catch (eS) { /* téléchargement normal */ }
      var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
    }, 'image/jpeg', 0.92);
  }

  function pubShell(inner, cls) {
    var join = S.page === 'join';
    return '<div class="pub ' + (cls || '') + '"><header class="pub-top"><button class="pub-brand" data-go="home" aria-label="OROLADO"><img src="/icons/icon-192.png" alt="" width="36" height="36"><span class="brand">ORO<span>LADO</span><small>' + esc(t('brandSub')) + '</small></span></button>' +
      '<div class="pub-acts">' + langSelect() + (S.page !== 'login' && !join ? '<button class="btn btn-ghost btn-sm hide-xs" data-go="login">' + esc(t('navLogin')) + '</button>' : '') +
      '<button class="btn btn-gold btn-sm cta" data-go="' + (join ? 'login' : 'join') + '"><span>' + esc(join ? t('navLogin') : t('navJoin')) + '</span></button></div></header>' +
      '<div class="pub-body">' + inner + '</div></div>';
  }
  /* 2026-12-01 (propriétaire, proposition A « Quatre univers ») : la première page montre tout OROLADO d'un coup — 4 écrans
     dessinés (Trading, Casino, Paris, Virtuels), nets et lisibles, sans défilement. Noms d'équipes qui ne se traduisent pas. */
  var HA_ICO = {
    trade: '<svg class="hA-i" viewBox="0 0 24 24"><path d="M3 20h18"/><path d="M6 15V9M6 17v-2M6 9V7"/><rect x="4.5" y="9" width="3" height="6" rx=".6"/><path d="M12 12V6M12 16v-2M12 6V4"/><rect x="10.5" y="6" width="3" height="8" rx=".6"/><path d="M18 9V4M18 13v-1M18 4V3"/><rect x="16.5" y="4" width="3" height="8" rx=".6"/></svg>',
    casino: '<svg class="hA-i" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4.5"/><path d="M12 3v3.5M12 17.5V21M3 12h3.5M17.5 12H21M5.6 5.6l2.5 2.5M15.9 15.9l2.5 2.5M5.6 18.4l2.5-2.5M15.9 8.1l2.5-2.5"/></svg>',
    sport: '<svg class="hA-i" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m12 7.5 4 2.9-1.5 4.7h-5L8 10.4z"/><path d="M12 3v4.5M20.6 9.5 16 10.4M17.3 19.3l-2.8-4.2M6.7 19.3l2.8-4.2M3.4 9.5 8 10.4"/></svg>',
    virt: '<svg class="hA-i" viewBox="0 0 24 24"><path d="M7 8h10a5 5 0 0 1 4.8 6.3l-.6 2.4a2.6 2.6 0 0 1-4.4 1.1L15 16H9l-1.8 1.8a2.6 2.6 0 0 1-4.4-1.1l-.6-2.4A5 5 0 0 1 7 8z"/><path d="M8 11v3M6.5 12.5h3"/><circle cx="15.5" cy="11.5" r=".9" fill="currentColor"/><circle cx="17.5" cy="13.5" r=".9" fill="currentColor"/></svg>'
  };
  var HA_GAMES = ['crash', 'roulette', 'trenchdef', 'zombiesiege', 'wheel', 'lotto', 'champagne', 'mines', 'chicken', 'blackjack', 'tankbattle', 'moneywheel', 'penalty', 'neontokyo', 'sniper', 'baccarat', 'jetpack', 'koi', 'dogfight', 'cashrain', 'airstrike', 'viking', 'medusa', 'subwaydash', 'scarab', 'goldrush2', 'samurai'];
  function hAmatch(lg, a, b, od, sa, sb, pick) {
    return '<div class="hA-m"><div class="hA-lg">' + lg + '</div><div class="hA-tm"><span>' + esc(a) + '</span>' + (sa != null ? '<b>' + sa + '</b>' : '') + '</div><div class="hA-tm"><span>' + esc(b) + '</span>' + (sb != null ? '<b>' + sb + '</b>' : '') + '</div>' +
      '<div class="hA-od">' + od.map(function (o, i) { return '<i' + (i === pick ? ' class="on"' : '') + '>' + o + '</i>'; }).join('') + '</div></div>';
  }
  function viewHome() {
    var live = function (m) { return '<i class="hA-lv"></i>' + esc(t('hA_live')) + ' ' + m + '’'; };
    var ph = function (ico, title, body, foot, cls) { return '<div class="hA-ph ' + (cls || '') + '"><div class="hA-hd">' + HA_ICO[ico] + '<span>' + esc(title) + '</span></div><div class="hA-bd">' + body + '</div><div class="hA-ft">' + esc(foot) + '</div></div>'; };
    var trade = '<div class="hA-m"><div class="hA-lg">VOLATILITY 75</div><div class="hA-px num">19 120,45</div></div>' +
      '<svg class="hA-chart" viewBox="0 0 80 110" preserveAspectRatio="xMidYMid meet"><g stroke-width="1.2">' +
      [[8, 70, 96, 76, 14, 0], [18, 72, 100, 82, 12, 0], [28, 78, 104, 84, 14, 1], [38, 60, 90, 66, 20, 1], [48, 50, 74, 56, 10, 0], [58, 34, 66, 40, 22, 1], [68, 16, 46, 20, 22, 1]].map(function (c) { var col = c[5] ? '#22C55E' : '#EF4444'; return '<line x1="' + c[0] + '" y1="' + c[1] + '" x2="' + c[0] + '" y2="' + c[2] + '" stroke="' + col + '"/><rect x="' + (c[0] - 3) + '" y="' + c[3] + '" width="6" height="' + c[4] + '" fill="' + col + '"/>'; }).join('') +
      '</g><line x1="0" y1="20" x2="80" y2="20" stroke="#F59E0B" stroke-dasharray="2 2" stroke-width=".8"/></svg>' +
      '<div class="hA-m"><div class="hA-lg">5 s ' + esc(t('hA_stake')) + '</div><div class="hA-px gd num">+9,00 $</div></div>' +
      '<div class="hA-bs"><i class="b">' + esc(t('hA_buy')) + '</i><i class="s">' + esc(t('hA_sell')) + '</i></div>';
    var casino = '<div class="hA-gg">' + HA_GAMES.map(function (k) { return '<img src="/img/games/' + k + '.webp" alt="" decoding="async" onload="this.style.opacity=1">'; }).join('') + '</div><div class="hA-more">' + esc(t('hA_games')) + '</div>';
    var sport = hAmatch(live(67), 'Real Madrid', 'Barcelona', ['1.45', '4.10', '6.80'], 2, 1) + hAmatch('PREMIER LEAGUE', 'Arsenal', 'Chelsea', ['1.95', '3.60', '3.85'], null, null, 0) +
      hAmatch('LIGUE 1', 'PSG', 'Marseille', ['1.52', '4.40', '5.60']) + hAmatch('SERIE A', 'Juventus', 'Inter', ['2.40', '3.10', '2.95']);
    var virt = hAmatch(esc(t('hA_league')), 'Barcelona', 'Portugal', ['1.93', '3.22', '2.85']) + hAmatch(live(52), 'Milan', 'Argentina', ['2.60', '2.90', '3.10'], 1, 1, 1) +
      hAmatch(esc(t('hA_in7')), 'Chelsea', 'Brasil', ['2.75', '3.30', '2.20']) + hAmatch(esc(t('hA_in7')), 'Real Madrid', 'Uruguay', ['1.71', '3.34', '3.40']);
    var h = '<div class="hA">' +
      '<span class="hA-pill">' + svg('check') + '<span>' + esc(t('hA_tag')) + '</span></span>' +
      '<h1 class="hA-h1">' + esc(t('hA_t1')) + ' <em>' + esc(t('hA_t2')) + '</em></h1><p class="hA-sub">' + esc(t('hA_sub')) + '</p>' +
      '<div class="hA-cta"><button class="btn btn-dark btn-lg" data-go="join"><span>' + esc(t('lCta1')) + '</span></button><button class="btn btn-ghost btn-lg" data-go="login"><span>' + esc(t('navLogin')) + '</span></button></div>' +
      '<div class="hA-uni">' + ph('trade', t('hA_trade'), trade, t('hA_gain')) + ph('casino', t('hA_casino'), casino, t('hA_casinoS')) + ph('sport', t('hA_sport'), sport, t('hA_sportS')) + ph('virt', t('hA_virt'), virt, t('hA_virtS'), 'v') + '</div>' +
      '<div class="hA-stats"><div><b class="o num">60 %</b><span>' + esc(t('hA_rev')) + '</span></div><div><b class="num">' + esc(dollar('10')) + '</b><span>' + esc(t('hA_min')) + '</span></div><div><b class="num">1 400+</b><span>' + esc(t('hA_jeux')) + '</span></div><div><b class="num">12</b><span>' + esc(t('hA_langs')) + '</span></div></div>' +
      '<div class="tiles t4 hA-tiles">' + tile('how', 'tools', t('lHowT')) + tile('calc', 'chart', t('tCalc')) + tile('why', 'gift', t('tWhy')) + tile('faq', 'faq', t('tFaq')) + '</div>' +
      '</div>'; // 2026-12-01 (propriétaire) : plus de ligne « 18+ / risques / Conditions » en bas de l'accueil (site partenaires, place libérée)
    return pubShell(h, 'is-home is-hA');
  }
  /* Dans les 4 écrans : une carte qui ne tient pas en entier est cachée (jamais de carte coupée), les jeux remplissent le reste. */
  function hAfit() {
    document.querySelectorAll('.hA-bd').forEach(function (bd) {
      var kids = Array.prototype.slice.call(bd.children); kids.forEach(function (k) { k.style.display = ''; });
      var bot = bd.getBoundingClientRect().bottom - 2;
      var gg = bd.querySelector('.hA-gg');
      if (gg) { var imgs = gg.querySelectorAll('img'); Array.prototype.forEach.call(imgs, function (im) { im.style.display = ''; }); var more = bd.querySelector('.hA-more'), lim = bot - (more ? more.getBoundingClientRect().height + 4 : 0); Array.prototype.forEach.call(imgs, function (im) { if (im.getBoundingClientRect().bottom > lim) im.style.display = 'none'; }); return; }
      kids.forEach(function (k) { if (k.classList.contains('hA-m') && k.getBoundingClientRect().bottom > bot && kids.indexOf(k) > 0) k.style.display = 'none'; });
    });
  }
  function authLayout(form) {
    return pubShell('<div class="auth"><aside class="auth-side"><div class="big60"><b>60<span>%</span></b><small>' + esc(t('revShare')) + '</small></div><h2>' + esc(t('loginSub')) + '</h2><div class="feats">' + feats() + '</div></aside><div class="auth-main">' + form + '</div></div>');
  }
  function field(id, label, type, ac, extra) {
    var pw = type === 'password';
    return '<label class="fld"><span>' + esc(label) + '</span><span class="inp-w"><input class="inp" id="' + id + '" type="' + type + '" autocomplete="' + ac + '" placeholder="' + esc(label) + '"' + (extra || '') + '>' + (pw ? '<button type="button" class="eye" data-eye="' + id + '" aria-label="' + esc(t('showPass')) + '">' + svg('eye') + '</button>' : '') + '</span></label>';
  }
  function viewJoin() {
    if (S.reg.step === 'code') {
      return authLayout('<form class="auth-box" id="regCodeForm" novalidate><h1>' + esc(t('codeTitle')) + '</h1><p class="sub">' + esc(t('codeSub', { email: S.reg.email })) + '</p>' +
        '<label class="fld"><span>' + esc(t('codeLbl')) + '</span><input class="inp otp" id="rgCode" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*" placeholder="••••••"></label>' +
        '<div class="msg" id="rgMsg" role="alert"></div><button class="btn btn-gold btn-block btn-lg" id="rgBtn2" type="submit">' + esc(t('verifyBtn')) + '</button>' +
        '<p class="hint">' + esc(t('checkSpam')) + '</p><div class="auth-links"><button type="button" class="lnk" id="rgResend" data-act="resend"></button><button type="button" class="lnk" data-act="regBack">' + esc(t('back')) + '</button></div></form>');
    }
    return authLayout('<form class="auth-box" id="regForm" novalidate><h1>' + esc(t('regTitle')) + '</h1><p class="sub">' + esc(t('regSub')) + '</p>' +
      field('rgName', t('name'), 'text', 'nickname', ' maxlength="32"') + field('rgMail', t('email'), 'email', 'email', ' inputmode="email" autocapitalize="off" spellcheck="false"') +
      field('rgPass', t('password'), 'password', 'new-password', ' minlength="6"') + field('rgPass2', t('confirm'), 'password', 'new-password', ' minlength="6"') +
      '<label class="chk"><input type="checkbox" id="rgOk"><span>' + esc(t('accept')) + ' <button type="button" class="lnk" data-sheet="terms">' + esc(t('nTerms')) + '</button></span></label>' +
      '<div class="msg" id="rgMsg" role="alert"></div><button class="btn btn-gold btn-block btn-lg" id="rgBtn" type="submit">' + esc(t('regBtn')) + '</button>' +
      '<div class="auth-links"><span>' + esc(t('haveAccount')) + ' <button type="button" class="lnk" data-go="login">' + esc(t('navLogin')) + '</button></span></div></form>');
  }
  function shell(inner) {
    var name = uname(), email = (S.user && S.user.email) || '', pid = (S.user && S.user.publicId) || '';
    var ICO = { wd: 'pay', banners: 'promo', promo: 'texts', team: 'team', rules: 'terms', terms: 'shield' };
    var SH = { wd: 'nWdS', banners: 'nBanners', promo: 'nTexts', stats: 'nStats', players: 'nPlayers', dash: 'nDashS' };
    var item = function (n) { return '<button class="nav-i' + (S.page === n[0] ? ' on' : '') + '" data-go="' + n[0] + '">' + svg(ICO[n[0]] || n[0]) + '<span>' + esc(t(n[0] === 'faq' ? 'tFaq' : n[1])) + '</span></button>'; };
    var navH = NAV.map(item).join('') + '<div class="nav-sep"></div>' + NAV2.map(item).join('') + '<div class="nav-sep"></div>' +
      // 2026-12-01 (propriétaire) : « Installer l'application » disparaissait une fois l'appli installée → un trou dans la grille.
      // À sa place, toujours là : « Calculateur » (propriétaire, 2026-12-01, 2e choix). L'installation passe en petit lien sous la langue (si pas installée).
      '<button class="nav-i" data-sheet="calc">' + svg('chart') + '<span>' + esc(t('tCalc')) + '</span></button>' +
      '<button class="nav-i" data-act="logout">' + svg('out') + '<span>' + esc(t('logout')) + '</span></button>';
    var title = (NAV.concat(NAV2).filter(function (n) { return n[0] === S.page; })[0] || ['', 'nDash'])[1];
    var bn = [['menu', 'nMenu', 'menu'], ['dash', 'nDashS', 'dash'], ['links', 'nLinks', 'links'], ['stats', 'nStats', 'stats'], ['wd', 'nWdS', 'pay']];
    return '<div class="shell">' +
      '<aside class="side" aria-label="' + esc(t('nMenu')) + '"><div class="side-head"><img src="/icons/icon-192.png" alt="" width="38" height="38"><span class="brand">ORO<span>LADO</span><small>' + esc(t('brandSub')) + '</small></span><button class="x side-x" data-act="close" aria-label="' + esc(t('close')) + '">×</button></div>' +
      (name || email ? '<div class="acct"><span class="av">' + esc((name || email).charAt(0).toUpperCase()) + '</span><div><b>' + esc(name) + '</b><small>' + esc(email) + '</small>' + (pid ? '<small class="pid-l">' + esc(t('idLbl')) + ' <b>' + esc(pid) + '</b></small>' : '') + '</div></div>' : '') +
      '<nav class="side-nav">' + navH + '</nav><div class="side-foot">' + langSelect(true) + (standalone() ? '' : '<button type="button" class="inst-l" data-act="install">' + svg('app') + '<span>' + esc(t('install')) + '</span></button>') + '</div></aside>' +
      '<div class="drawer-bg" data-act="close"></div>' +
      '<header class="top' + (S.page === 'dash' ? ' is-dash' : '') + '"><div class="top-brand"><img src="/icons/icon-192.png" alt="" width="34" height="34"><span class="brand">ORO<span>LADO</span><small>' + esc(t('brandSub')) + '</small></span></div>' +
      '<div class="top-title ell">' + esc(t(title)) + '</div>' +
      '<div class="top-kpi"><div class="kp1"><small>' + esc(t('revShare')) + '</small><b>' + esc(String(((S.w && S.w.pct) || 60))) + ' %</b></div><button class="tk-av" data-go="wd"><small>' + esc(t('tAvailS')) + '</small><b class="g num">' + money(S.w ? S.w.available : 0) + '</b></button></div></header>' +
      '<main class="main" id="main">' + inner + '</main>' +
      '<nav class="bnav" aria-label="' + esc(t('nMenu')) + '">' + bn.map(function (n) { return '<button class="' + (S.page === n[0] ? 'on' : '') + '" ' + (n[0] === 'menu' ? 'data-act="menu"' : 'data-go="' + n[0] + '"') + '>' + svg(n[2]) + '<span>' + esc(t(n[1])) + '</span></button>'; }).join('') + '</nav>' +
      '</div>';
  }
  function tile(key, icon, label, extra, act) { return '<button class="tile" ' + (act ? act : 'data-sheet="' + key + '"') + '>' + svg(icon) + '<b>' + esc(label) + '</b>' + (extra || '') + '</button>'; }
  function pgH(title, sub, right) { return '<div class="page-h' + (right ? '' : ' bare') + '"><div class="ph-t"><h1>' + title + '</h1>' + (sub ? '<p>' + esc(sub) + '</p>' : '') + '</div>' + (right || '') + '</div>'; }
  function pageDash() {
    var st = S.st, r = rev(), s = sumRows(perN());
    var segs = [['day', 'pDay'], ['week', 'pWeek'], ['month', 'pMonth'], ['all', 'pAll']];
    var w = S.w || { available: 0, earned: 0, pending: 0, min: 10 };
    var h = '<div class="pg dash">';
    h += '<div class="dash-top"><div class="seg">' + segs.map(function (x) { return '<button data-per="' + x[0] + '" class="' + (S.per === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div><button class="btn btn-ghost btn-sm sq' + (S.refreshing ? ' busy' : '') + '" data-act="refresh" aria-label="' + esc(t('retry')) + '">' + svg('refresh') + '</button></div>';
    h += '<div class="income dinc"><div class="inc-main"><small>' + esc(t('avail')) + '</small><b class="num">' + money(w.available) + '</b></div><button class="btn btn-dark btn-sm" data-go="wd"><span>' + esc(t('walletGo')) + '</span></button>' +
      '<div class="inc-row"><span><small>' + esc(t('pending')) + '</small><b class="num">' + money(w.pending || 0) + '</b></span><span><small>' + esc(t('earnedTot')) + '</small><b class="num">' + money(w.earned) + '</b></span></div></div>';
    // 2026-12-01 (propriétaire : « inscrit avec mon code, rien dans mon tableau ») : une inscription NON comptée (même téléphone…)
    // s'annonce par une fine ligne (jusqu'à ce qu'il l'ouvre) ; la feuille explique la raison exacte.
    var rf = (st && st.refused) || [], rfNew = rf.length && String(rf[0].at || '') > String(ls('pt_refseen') || '');
    if (rfNew) h += '<button class="ref-bar" data-sheet="refused">' + svg('faq') + '<span>' + esc(t('refBar')) + '</span></button>';
    // 2026-12-01 (propriétaire : « les carreaux sont trop gros, divise et ajoute ce dont les partenaires ont besoin ;
    // retire le code ») : 9 petites cases comme les grandes plateformes (clics, inscriptions, 1ers dépôts et leur montant,
    // déposants, dépôts, montant, dépôt moyen, vos gains), avec le taux de conversion sous les inscriptions et les 1ers dépôts.
    var k = [
      ['clicks', int(s.clicks), ''], ['regs', int(s.reg), pct(s.reg, s.clicks)], ['ftd', int(s.ftd), pct(s.ftd, s.reg)],
      ['ftdSumT', money(s.ftdSum || 0), ''], ['depUT', int(s.depU || 0), ''], ['depN', int(s.depN), ''],
      ['depSum', money(s.dep), ''], ['avgDep', money(s.depN ? s.dep / s.depN : 0), ''], ['colGain', money(s.income || 0), '']
    ];
    h += '<div class="grid kgrid k9">' + k.map(function (x, i) { return '<div class="kpi' + (i === 8 ? ' gold' : '') + '"><small>' + esc(t(x[0])) + '</small><b class="num">' + x[1] + '</b>' + (x[2] ? '<em class="num">' + esc(x[2]) + '</em>' : '') + '</div>'; }).join('') + '</div>';
    var onl = ((st && st.list) || []).filter(function (p) { return p.on; }).length || st.online || 0;
    // 2026-12-01 (propriétaire : « en ligne bien grand, avec un clignotement vert ») : case pleine largeur
    h += '<button class="onl-card' + (onl ? ' live' : '') + '" data-sheet="online"><span class="pulse"><i></i></span><span class="onl-tx"><span class="onl-t">' + esc(t('onlineT')) + '</span><small>' + esc(t('hA_live')) + '</small></span><b class="onl-n num">' + int(onl) + '</b><span class="onl-go">' + svg('players') + '</span></button>';
    h += '<div class="tiles t3 dt">' + tile('prod', 'chart', t('tProd')) + tile('charts', 'stats', t('tCharts')) + tile('guide', 'check', t('tGuide')) + '</div>';
    return h + '</div>';
  }
  /* 2026-12-01 (propriétaire : « ils doivent pouvoir créer des liens, vers la page qu'ils veulent ») : créateur de liens
     (nom, un de SES codes, page d'arrivée) ; liste enregistrée sur le serveur, à vie, 50 au plus. */
  var DEST = [['home', 'dHome', 'dash'], ['reg', 'lkReg', 'user'], ['sport', 'dSport', 'globe'], ['casino', 'lkCasino', 'gift'], ['virt', 'lkVirt', 'app'], ['trade', 'lkTrade', 'chart']];
  function pageLinks() {
    var code = S.lk.code && allCodes().indexOf(S.lk.code) >= 0 ? S.lk.code : defCode(), dest = S.lk.dest || 'home', url = linkFor(dest, code);
    var h = '<div class="pg">' + pgH(esc(t('linksTitle')), t('linksSub'));
    h += '<div class="card lk-new"><h3>' + esc(t('lkNew')) + '</h3>' +
      '<div class="lk-lbl">' + esc(t('lkDest')) + '</div><div class="lk-dest">' + DEST.map(function (d) { return '<button class="' + (dest === d[0] ? 'on' : '') + '" data-lkd="' + d[0] + '">' + svg(d[2]) + '<span>' + esc(t(d[1])) + '</span></button>'; }).join('') + '</div>' +
      '<div class="lk-lbl">' + esc(t('lkCode')) + '</div><div class="bn-chips">' + allCodes().map(function (c) { return '<button class="bn-chip' + (c === code ? ' on' : '') + '" data-lkc="' + esc(c) + '">' + esc(c) + '</button>'; }).join('') + '<button class="bn-chip add" data-go="codes">+ ' + esc(t('bnNewCode')) + '</button></div>' +
      '<div class="lk-prev"><code>' + esc(url.replace('https://', '')) + '</code><button class="btn btn-ghost btn-sm sq" data-copy="' + esc(url) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button><button class="btn btn-ghost btn-sm sq" data-share="' + esc(url) + '" aria-label="' + esc(t('share')) + '">' + svg('share') + '</button></div>' +
      '<form class="form-row" id="lkForm" novalidate><input class="inp" id="lkName" maxlength="40" placeholder="' + esc(t('lkName')) + '" autocomplete="off"><button class="btn btn-gold" type="submit"><span>' + esc(t('lkSave')) + '</span></button></form><div class="msg" id="lkMsg" role="alert"></div></div>';
    var L = S.lk.list ? S.lk.list.filter(function (x) { return x.dest !== 'mgr'; }) : null; // les liens manager sont dans la page Managers
    h += '<div class="card lst"><h3>' + esc(t('lkMine')) + ' <span class="badge">' + (L ? L.length : 0) + ' / 50</span></h3><div class="scr">' +
      (!L ? '<div class="spin"></div>' : !L.length ? '<p class="empty">' + esc(t('lkNone')) + '</p>' : L.map(function (x) {
        var u = linkFor(x.dest, x.code), dl = (DEST.filter(function (d) { return d[0] === x.dest; })[0] || DEST[0]);
        return '<div class="lk-row"><div class="lk-t"><b>' + esc(x.name || t(dl[1])) + '</b><small><span class="code-tag sm">' + esc(x.code) + '</span> ' + esc(t(dl[1])) + '</small><span class="lk-u">' + esc(u.replace('https://', '')) + '</span></div>' +
          '<button class="btn btn-gold btn-sm sq" data-copy="' + esc(u) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button><button class="btn btn-ghost btn-sm sq" data-lkdel="' + esc(x.id) + '" aria-label="' + esc(t('del')) + '">' + svg('trash') + '</button></div>';
      }).join('')) + '</div></div>';
    h += '<div class="tiles t3 lk-tiles">' + tile('langs', 'globe', t('tLangs')) + tile('qr', 'app', t('qrTitle')) + tile('tip', 'bolt', t('linkTip')) + '</div>';
    return h + '</div>';
  }
  async function loadLinks(op, body) {
    var j = await api('proLinks', Object.assign({ op: op || 'list' }, body || {}), 25000);
    if (j && j.links) S.lk.list = j.links; else if (!S.lk.list) S.lk.list = [];
    S.lk.loading = 0;
    if (S.sheet === 'mgLinks') { drawSheet(false); if (j && j.ok === false && j.reason) setMsg('mgLkMsg', t('lkErr_' + j.reason) !== 'lkErr_' + j.reason ? t('lkErr_' + j.reason) : t('errLoad')); else if (op === 'add' && j && j.ok) setMsg('mgLkMsg', '✓ ' + t('lkOk'), true); }
    else if (S.page === 'team') render();
    if (S.page === 'links') { render(); if (j && j.ok === false && j.reason) setMsg('lkMsg', t('lkErr_' + j.reason) !== 'lkErr_' + j.reason ? t('lkErr_' + j.reason) : t('errLoad')); else if (op === 'add' && j && j.ok) setMsg('lkMsg', '✓ ' + t('lkOk'), true); }
    if (!j) setMsg('lkMsg', t('netErr'));
  }
  function pageCodes() {
    var c = (S.st && S.st.codes) || {}, def = defCode(), list = c.custom || [], max = c.max || 5;
    var h = '<div class="pg">' + pgH(esc(t('codesTitle')), t('codesSub'));
    h += '<div class="card"><div class="code-row first"><span class="code-tag">' + esc(def) + '</span><span class="ell">' + esc(t('defCode')) + '</span><button class="btn btn-ghost btn-sm sq" data-copy="' + esc(def) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button></div>' +
      '<form class="form-row" id="codeForm" novalidate><input class="inp" id="codeIn" maxlength="16" placeholder="' + esc(t('codePh')) + '" autocomplete="off" autocapitalize="characters" spellcheck="false"><button class="btn btn-gold" type="submit"><span>' + esc(t('create')) + '</span></button></form><div class="msg" id="codeMsg" role="alert"></div><p class="hint">' + esc(t('codeRules', { max: max })) + '</p></div>';
    h += '<div class="card lst"><h3>' + esc(t('myCodes')) + ' <span class="badge">' + esc(t('codesUsed', { a: list.length, b: max })) + '</span></h3><div class="scr">' +
      (list.length ? list.map(function (x) { var u = SITE + '/r/' + x; return '<div class="code-row"><span class="code-tag">' + esc(x) + '</span><span class="ell">' + esc(u.replace('https://', '')) + '</span><button class="btn btn-ghost btn-sm sq" data-copy="' + esc(u) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button><button class="btn btn-ghost btn-sm sq" data-del="' + esc(x) + '" aria-label="' + esc(t('del')) + '">' + svg('trash') + '</button></div>'; }).join('') : '<p class="empty">' + esc(t('noCodes')) + '</p><p class="note">' + esc(t('campS')) + '</p>') +
      // 2026-12-01 (propriétaire : « tout à vie ») : codes supprimés gardés, réservés au partenaire, rétablissables
      ((c.off || []).length ? '<h4 class="off-t">' + esc(t('codesOffT')) + '</h4>' + c.off.map(function (x) { return '<div class="code-row off"><span class="code-tag">' + esc(x) + '</span><span class="ell">' + esc(t('codesOffS')) + '</span><button class="btn btn-ghost btn-sm" data-restore="' + esc(x) + '">' + esc(t('restore')) + '</button></div>'; }).join('') : '') + '</div></div>';
    return h + '</div>';
  }
  function pageProm() {
    var link = myLink();
    var h = '<div class="pg">' + pgH(esc(t('nTexts')), t('textsSub'));
    h += '<div class="tiles t2">' + tile('', 'promo', t('bnTitle'), '', 'data-go="banners"') + tile('adrules', 'terms', t('nRules')) + '</div>';
    h += '<div class="card lst"><h3>' + esc(t('texts')) + '</h3><div class="scr"><div class="grid g2">' + [1, 2, 3, 4].map(function (i) { var full = t('tx' + i) + ' 👉 ' + link + '\n' + t('tCodeLine', { c: defCode() }); return '<div class="txt"><h4>' + esc(t('tx' + i + 't')) + '</h4><p>' + esc(full) + '</p><div class="acts"><button class="btn btn-gold btn-sm" data-copy="' + esc(full) + '">' + svg('copy') + '<span>' + esc(t('copy')) + '</span></button><button class="btn btn-ghost btn-sm" data-share-t="' + esc(t('tx' + i)) + '" data-share="' + esc(link) + '">' + svg('share') + '<span>' + esc(t('share')) + '</span></button></div></div>'; }).join('') + '</div></div></div>';
    return h + '</div>';
  }
  function pageStats() {
    var segs = [[1, 'pDay'], [7, 'pWeek'], [30, 'pMonth'], [90, 'p90']], sv = S.sv || 'day';
    var h = '<div class="pg">' + pgH(esc(t('statsTitle')), t('statsSub'));
    h += '<div class="stat-ctl"><div class="seg">' + [['day', 'tByDay'], ['code', 'tByCode']].map(function (x) { return '<button data-sv="' + x[0] + '" class="' + (sv === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div>' +
      (sv === 'day' ? '<div class="seg">' + segs.map(function (x) { return '<button data-sd="' + x[0] + '" class="' + (S.sDays === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div><button class="btn btn-ghost btn-sm sq" data-act="csv" aria-label="' + esc(t('csv')) + '">' + svg('dl') + '</button>' : '') + '</div>';
    if (!S.dy) return h + '<div class="err-box">' + esc(t('errLoad')) + '<br><button class="btn btn-ghost" data-act="refresh">' + esc(t('retry')) + '</button></div></div>';
    if (sv === 'day') {
      var rows = S.dy.rows.slice(0, S.sDays), p = sumRows(S.sDays), a = S.dy.all;
      // 2026-12-01 (propriétaire) : colonnes des grandes plateformes — conversion, 1ers dépôts (nombre et montant), déposants, dépôt moyen
      var cols = ['clicks', 'regs', 'click2reg', 'ftd', 'ftdSumT', 'reg2dep', 'depUT', 'depN', 'depSum', 'avgDep', 'colGain'];
      var cell = function (r) { var av = r.depN > 0 ? r.dep / r.depN : 0; return [[int(r.clicks), r.clicks], [int(r.reg), r.reg], [pct(r.reg, r.clicks), r.clicks ? r.reg : 0], [int(r.ftd), r.ftd], [money(r.ftdSum || 0), r.ftdSum], [pct(r.ftd, r.reg), r.reg ? r.ftd : 0], [int(r.depU || 0), r.depU], [int(r.depN), r.depN], [money(r.dep), r.dep], [money(av), av], [money(r.income), r.income]]; };
      var tr = function (lbl, r, cls) { return '<tr class="' + (cls || '') + '"><td>' + esc(lbl) + '</td>' + cell(r).map(function (v, i) { return '<td class="' + (!(Number(v[1]) > 0) ? 'z' : i === 10 ? 'gd' : '') + '">' + v[0] + '</td>'; }).join('') + '</tr>'; };
      h += '<div class="tbl-wrap scr"><table class="tbl"><thead><tr><th>' + esc(t('date')) + '</th>' + cols.map(function (c) { return '<th>' + esc(t(c)) + '</th>'; }).join('') + '</tr></thead><tbody>' +
        tr(t('allTime'), a, 'sum') + tr(t('periodRow'), p, 'sum') + rows.map(function (r, i) { return tr(i === 0 ? t('today') : i === 1 ? t('yesterday') : dayLabel(r.d), r); }).join('') + '</tbody></table><p class="note tnote">' + esc(t('statsNote')) + ' ' + esc(t('clicksNote')) + '</p></div>';
      return h + '</div>';
    }
    var cr = S.dy.codes || [], hasGen = cr.some(function (c) { return c.gen !== null && c.gen !== undefined; });
    if (!cr.length) return h + '<div class="card empty">' + esc(t('campNone')) + '</div></div>';
    h += '<div class="tbl-wrap scr"><table class="tbl"><thead><tr><th>' + esc(t('campCode')) + '</th><th>' + esc(t('clicks')) + '</th><th>' + esc(t('regs')) + '</th><th>' + esc(t('ftd')) + '</th><th>' + esc(t('reg2dep')) + '</th><th>' + esc(t('depSum')) + '</th>' + (hasGen ? '<th>' + esc(t('campGen')) + '</th>' : '') + '</tr></thead><tbody>' +
      cr.map(function (c) { return '<tr><td><span class="code-tag sm">' + esc(c.code) + '</span>' + (c.def ? ' <small class="muted">' + esc(t('campDef')) + '</small>' : '') + '</td><td class="' + (c.clicks ? '' : 'z') + '">' + int(c.clicks) + '</td><td class="' + (c.reg ? '' : 'z') + '">' + int(c.reg) + '</td><td class="' + (c.ftd ? '' : 'z') + '">' + int(c.ftd) + '</td><td class="' + (c.reg ? '' : 'z') + '">' + pct(c.ftd, c.reg) + '</td><td class="' + (c.dep > 0 ? '' : 'z') + '">' + money(c.dep) + '</td>' + (hasGen ? '<td class="' + (c.gen > 0 ? 'gd' : 'z') + '">' + money(c.gen || 0) + '</td>' : '') + '</tr>'; }).join('') + '</tbody></table><p class="note tnote">' + esc(t('campS')) + '</p></div>';
    return h + '</div>';
  }
  function pagePlayers() {
    var all = (S.st && S.st.list) || [], q = S.pq.toUpperCase().replace(/[^A-Z0-9]/g, '');
    var f = all.filter(function (p) {
      var s = plState(p);
      if (S.pf === 'dep' && !(p.deposit > 0)) return false;
      if (S.pf === 'active' && !(s === 'on' || s === 'act')) return false;
      if (S.pf === 'idle' && (s === 'on' || s === 'act')) return false;
      if (q && String(p.id).toUpperCase().replace(/[^A-Z0-9]/g, '').indexOf(q) < 0) return false;
      return true;
    });
    var fs = [['all', 'fAll'], ['dep', 'fDep'], ['active', 'fActive'], ['idle', 'fIdle']];
    var h = '<div class="pg">' + pgH(esc(t('playersTitle')) + ' <span class="badge">' + int(S.st ? S.st.friends : 0) + '</span>', t('playersSub'));
    h += '<div class="toolbar"><input class="inp" id="plQ" type="search" placeholder="' + esc(t('search')) + '" value="' + esc(S.pq) + '" autocomplete="off" spellcheck="false"><div class="seg">' + fs.map(function (x) { return '<button data-pf="' + x[0] + '" class="' + (S.pf === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div></div>';
    if (!f.length) return h + '<div class="card empty">' + esc(t('noPlayers')) + '</div></div>';
    var stL = { on: ['stOnline', 'on'], act: ['stActive', 'act'], idle: ['stIdle', ''], 'new': ['stNew', ''] };
    h += '<div class="scr"><div class="pl-list">' + f.slice(0, S.pShow).map(function (p) {
      var s = plState(p);
      return '<div class="pl"><div class="pid"><i class="dot ' + (s === 'on' ? 'on' : s === 'act' ? 'act' : '') + '"></i><div class="ell"><span class="ell b">' + esc(p.id) + '</span><small>' + esc(t('joined')) + ' ' + esc(dstr(p.at)) + '</small></div></div>' +
        '<div class="cell"><small>' + esc(t('deposited')) + '</small><span class="v num">' + money(p.deposit) + '</span></div>' +
        '<div class="cell hide-m"><small>' + esc(t('nDeps')) + '</small><span class="v num">' + int(p.n) + '</span></div>' +
        '<div class="cell hide-m"><small>' + esc(t('playStatus')) + '</small><span class="badge ' + stL[s][1] + '">' + esc(t(stL[s][0])) + '</span></div>' +
        '<div class="cell"><small>' + esc(t('earnedOn')) + '</small><span class="v g num">' + money(p.gift) + '</span></div></div>';
    }).join('') + '</div>';
    h += '<p class="note">' + esc(t('showing', { n: int(Math.min(S.pShow, f.length)) })) + '</p>' + (f.length > S.pShow ? '<button class="btn btn-ghost btn-block mt" data-act="more">' + esc(t('more')) + '</button>' : '');
    return h + '</div></div>';
  }
  function faqList() { return '<div class="faq">' + [1, 2, 3, 4, 5, 6, 7, 8].map(function (i) { return '<details' + (i === 1 ? ' open' : '') + '><summary>' + esc(t('q' + i)) + '</summary><p>' + esc(t('a' + i)) + '</p></details>'; }).join('') + '</div>'; }
  function pageFaq() { return '<div class="pg">' + pgH(esc(t('faqTitle'))) + '<div class="scr">' + faqList() + '</div></div>'; }
  function pageContact() {
    return '<div class="pg">' + pgH(esc(t('contactTitle')), t('contactSub')) + '<div class="scr"><div class="grid g2">' +
      '<div class="card"><h3>' + esc(t('cChat')) + '</h3><p class="sub">' + esc(t('cChatSub')) + '</p><a class="btn btn-gold mt" href="' + SITE + '/" target="_blank" rel="noopener">' + svg('ext') + '<span>' + esc(t('cOpen')) + '</span></a></div>' +
      '<div class="card"><h3>' + esc(t('cBig')) + '</h3><p class="sub">' + esc(t('cBigSub')) + '</p></div></div></div></div>';
  }
  function termsBody() { return '<div class="card terms">' + [1, 2, 3, 4, 5, 6, 7].map(function (i) { return '<h3>' + esc(t('t' + i + 't')) + '</h3><p>' + esc(t('t' + i)) + '</p>'; }).join('') + '</div>'; }
  function pageTerms() { return '<div class="pg">' + pgH(esc(t('termsTitle'))) + '<div class="scr">' + termsBody() + '</div></div>'; }
  function pageOff() {
    return '<div class="pg center"><div class="card off"><img src="/icons/icon-192.png" alt="" width="72" height="72"><h2>' + esc(t('offTitle')) + '</h2><p class="sub mt">' + esc(t('offText')) + '</p><a class="btn btn-gold mt" href="' + SITE + '/" target="_blank" rel="noopener">' + esc(t('cOpen')) + '</a></div></div>';
  }
  function pagePlayerAcc() {
    var bl = S.can === 'blocked';
    return '<div class="pg center"><div class="card off"><img src="/icons/icon-192.png" alt="" width="72" height="72"><h2>' + esc(t(bl ? 'blockedT' : 'plT')) + '</h2><p class="sub mt">' + esc(t(bl ? 'blockedS' : 'plS')) + '</p>' +
      (bl ? '' : '<button class="btn btn-gold mt" data-act="toJoin">' + esc(t('plBtn')) + '</button>') + '<button class="btn btn-ghost mt" data-act="logout">' + esc(t('logout')) + '</button></div></div>';
  }
  /* e-mail en 2 morceaux (nom / @domaine) : sur une ligne d'habitude ; sur 2 lignes seulement s'il ne tient vraiment pas */
  function emParts(m) { var i = m.lastIndexOf('@'); return i > 0 ? '<span class="em-p">' + esc(m.slice(0, i)) + '</span><span class="em-p">' + esc(m.slice(i)) + '</span>' : esc(m); }
  function payCard() {
    var w = S.w || {}, p = w.pay;
    var h = '<p class="sub">' + esc(t('payS')) + '</p>';
    if (p && !S.payForm) h += '<div class="pay-acc"><span class="av">' + svg('user') + '</span><div class="ell"><b class="ell">' + emParts(p.email || '') + '</b><small class="ell">' + esc((p.name || '') + (p.pid ? ' ' + p.pid : '')) + '</small></div><button class="btn btn-ghost btn-sm" data-act="payForm">' + esc(t('payChange')) + '</button></div>';
    else if (!S.payForm) h += '<p class="empty sm">' + esc(t('payNone')) + '</p><button class="btn btn-gold btn-block" data-act="payForm">' + esc(t('payAdd')) + '</button><p class="hint">' + esc(t('payNoAcc')) + ' <a href="' + SITE + '/?inscription=1" target="_blank" rel="noopener">' + esc(t('payCreate')) + '</a></p>';
    else h += '<form id="payForm" class="mt" novalidate>' + field('pyMail', t('payEmail'), 'email', 'off', ' inputmode="email" autocapitalize="off" spellcheck="false"') + field('pyPass', t('payPass'), 'password', 'current-password') +
      '<p class="hint">' + esc(t('payWhy')) + '</p><div class="msg" id="pyMsg" role="alert"></div><div class="row2"><button class="btn btn-gold" id="pyBtn" type="submit">' + esc(t('paySave')) + '</button><button class="btn btn-ghost" type="button" data-act="payCancel">' + esc(t('back')) + '</button></div>' +
      '<p class="hint">' + esc(t('payNoAcc')) + ' <a href="' + SITE + '/?inscription=1" target="_blank" rel="noopener">' + esc(t('payCreate')) + '</a></p></form>';
    return h + '<p class="note">' + esc(t('payNote')) + '</p>';
  }
  function pageWd() {
    var w = S.w || { available: 0, min: 10, mgr: {} }, mn = money(w.min || 10);
    var h = '<div class="pg">' + pgH(esc(t('wdTitle')), t('wdSub'));
    h += '<div class="income one wd-card"><div class="inc-main"><small>' + esc(t('avail')) + '</small><b class="num">' + money(w.available) + '</b>' +
      (w.mgr && w.mgr.available > 0 ? '<span>' + esc(t('mgrPart', { a: money(w.mgr.available) })) + '</span>' : '') + '<span class="pill">' + esc(t('minWd', { m: mn })) + '</span></div>' +
      // 2026-12-01 (propriétaire) : le RevShare du partenaire, dans la carte orange (réglé par l'admin pour lui : 60, 65, 70 %…)
      '<div class="wd-rs"><small>' + esc(t('revShare')) + '</small><b class="num">' + esc(String(w.pct || 60)) + ' %</b></div></div>';
    // 2026-12-01 (propriétaire : « comme 1win, le bouton Retirer doit toujours être là ») : compte de réception en haut,
    // puis montant + Retirer TOUJOURS visibles ; sans compte de réception, Retirer ouvre l'ajout du compte.
    h += '<div class="card wd-box"><button type="button" class="wd-acc' + (w.pay ? '' : ' none') + '" data-sheet="payacc"><small>' + esc(t('tPayAcc')) + '</small><b>' + esc(w.pay ? (w.pay.email || '') : t('payAdd')) + '</b>' + svg(w.pay ? 'user' : 'ext') + '</button>' +
      '<form id="wdForm" novalidate><div class="wd-row"><span class="inp-w"><input class="inp num" id="wdAmt" type="number" inputmode="decimal" min="' + (w.min || 10) + '" step="0.01" placeholder="' + esc(t('amountLbl')) + '" aria-label="' + esc(t('amountLbl')) + '"><button type="button" class="eye all" data-act="wdAll">' + esc(t('allBtn')) + '</button></span>' +
      '<button class="btn btn-gold" id="wdBtn" type="submit"><span>' + esc(t('wdBtn')) + '</span>' + svg('pay') + '</button></div><div class="msg" id="wdMsg" role="alert"></div></form></div>';
    h += '<div class="card sw-card"><div class="sw-row"><div><h3>' + esc(t('autoT')) + '</h3><p class="sub">' + esc(w.pay ? t(w.auto ? 'autoOn' : 'autoOff') : t('autoNeedPay')) + '</p></div><button class="sw' + (w.auto ? ' on' : '') + '" role="switch" aria-checked="' + (w.auto ? 'true' : 'false') + '" data-act="auto" aria-label="' + esc(t('autoT')) + '"' + (w.pay ? '' : ' disabled') + '><i></i></button></div><div class="msg" id="auMsg"></div></div>';
    h += '<div class="tiles t3 wdt">' + tile('payacc', 'user', t('tPayAcc'), '<small class="' + (w.pay ? '' : 'warn') + '">' + esc(w.pay ? (w.pay.email || '') : '!') + '</small>') + tile('hist', 'refresh', t('tHist'), '<i class="tb">' + int((w.wd || []).length) + '</i>') + tile('totals', 'wallet', t('tTotals')) + '</div>';
    return h + '</div>';
  }
  /* 2026-12-01 (propriétaire : « la page manager est trop simple ; 10 % ; des boutons qui ouvrent des pages ») */
  function mgrPct() { return ((S.w && S.w.mgr && S.w.mgr.pct) || 10); }
  function pageTeam() {
    var w = S.w || { mgr: {} }, m = w.mgr || {}, pc = mgrPct() + ' %';
    // 2026-12-01 (propriétaire : « pas de choix de code pour un manager ; il peut créer ses liens, 5 au plus ») : un seul lien manager,
    // et le bouton « Mes liens » (feuille) pour en créer jusqu'à 5 par thème, sans encombrer la page.
    var link = siteUrl() + '?m=' + defCode(); if (!S.lk.list && !S.lk.loading) { S.lk.loading = 1; loadLinks('list'); }
    var h = '<div class="pg">' + pgH(esc(t('teamTitle')), t('teamSub', { p: pc }));
    h += '<div class="card mg-top"><div class="mg-pct"><b class="num">' + esc(pc) + '</b><span>' + esc(t('mgPctS')) + '</span></div>' +
      '<div class="lk-lbl mg-lh"><span>' + esc(t('teamLink')) + '</span><button class="btn btn-ghost btn-sm mg-lb" data-sheet="mgLinks">' + svg('links') + '<span>' + esc(t('mgLinks')) + ' ' + mgLinks().length + '/5</span></button></div><div class="lk-prev"><code>' + esc(link.replace(/^https?:\/\//, '')) + '</code><button class="btn btn-gold btn-sm sq" data-copy="' + esc(link) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button><button class="btn btn-ghost btn-sm sq" data-share="' + esc(link) + '" aria-label="' + esc(t('share')) + '">' + svg('share') + '</button></div></div>';
    h += '<div class="grid g3 k3">' + [['teamN', int(m.subs || 0)], ['teamEarn', money(m.earned || 0)], ['teamAvail', money(m.available || 0)]].map(function (x, i) { return '<div class="kpi' + (i === 2 ? ' gold' : '') + '"><small>' + esc(t(x[0])) + '</small><b class="num">' + x[1] + '</b></div>'; }).join('') + '</div>';
    h += '<div class="tiles t4 mg-tiles">' + tile('mgHow', 'tools', t('mgHowT')) + tile('mgCalc', 'chart', t('tCalc')) + tile('mgTexts', 'texts', t('mgTextsT')) + tile('mgRules', 'terms', t('nRules')) + '</div>';
    var rows = (S.subs && S.subs.rows) || null;
    h += '<div class="card lst"><h3>' + esc(t('mgList')) + ' <span class="badge">' + int(m.subs || 0) + '</span></h3><div class="scr">';
    if (!rows) h += '<div class="spin"></div>';
    else if (!rows.length) h += '<p class="empty">' + esc(t('teamNone')) + '</p>';
    else h += '<div class="pl-list">' + rows.map(function (r) { return '<div class="pl"><div class="pid"><span class="av sm hide-m">' + esc((r.name || r.id || '?').charAt(0).toUpperCase()) + '</span><div class="ell"><span class="nm">' + esc(r.name || r.id) + '</span><small>' + esc(r.id) + ' ' + esc(dstr(r.at)) + '</small></div></div>' +
      '<div class="cell hide-m"><small>' + esc(t('teamPlayers')) + '</small><span class="v num">' + int(r.players) + '</span></div><div class="cell"><small>' + esc(t('teamPaid')) + '</small><span class="v num">' + money(r.paid) + '</span></div>' +
      '<div class="cell"><small>' + esc(t('teamMine')) + '</small><span class="v g num">' + money(r.mine) + '</span></div><div class="cell hide-m"></div></div>'; }).join('') + '</div>';
    return h + '</div></div></div>';
  }
  function mgLinks() { return (S.lk.list || []).filter(function (x) { return x.dest === 'mgr'; }); }
  function pageRules() {
    var o = { p: ((S.w && S.w.pct) || 60) + ' %', m: money((S.w && S.w.min) || 10), n: String(((S.st && S.st.codes && S.st.codes.max) || 25)), q: mgrPct() + ' %' };
    return '<div class="pg">' + pgH(esc(t('rulesTitle')), t('rulesSub')) + '<div class="scr"><div class="rules-l">' +
      [1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map(function (i) { return '<div class="card rule"><span class="rn">' + i + '</span><div><h3>' + esc(t('r' + i + 't')) + '</h3><p class="sub">' + esc(t('r' + i, o)) + '</p></div></div>'; }).join('') + '</div></div></div>';
  }
  function pageBanners() {
    var B = window.PTBanners; if (!B) return '<div class="spin"></div>';
    var f = S.bn.fmt, fs = [['sq', 'bnFmtSq'], ['fb', 'bnFmtFb'], ['st', 'bnFmtSt']], cur = bnCode(), cat = S.bn.cat || 'reg';
    var h = '<div class="pg">' + pgH(esc(t('bnTitle')) + ' <span class="badge">' + esc(t('bnCount', { n: B.list.length * 3 })) + '</span>', t('bnSub'));
    // 1) choisir SON code (puce) — 2) catégorie — 3) format
    h += '<div class="card bn-ctl"><div class="bn-codes"><span class="bn-lbl">' + esc(t('bnPick')) + '</span><div class="bn-chips">' + allCodes().map(function (c) { return '<button class="bn-chip' + (c === cur ? ' on' : '') + '" data-bnc="' + esc(c) + '">' + (c === cur ? svg('check') : '') + '<span>' + esc(c) + '</span></button>'; }).join('') +
      '<button class="bn-chip add" data-go="codes">+ ' + esc(t('bnNewCode')) + '</button></div></div>' +
      '<div class="bn-cats">' + B.cats.map(function (x) { return '<button data-bncat="' + x[0] + '" class="' + (cat === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div>' +
      '<div class="seg">' + fs.map(function (x) { return '<button data-bnf="' + x[0] + '" class="' + (f === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div></div>';
    h += '<div class="scr"><div class="bn-grid ' + f + '">' + bnList().map(function (x) { var it = x[0], i = x[1]; return '<div class="bn-item"><canvas data-bn="' + i + '"></canvas><div class="bn-bar"><span class="ell">' + esc(bnTexts(it).title) + '</span><button class="btn btn-gold btn-sm" data-bndl="' + i + '">' + svg('dl') + '<span>' + esc(t('bnDl')) + '</span></button></div></div>'; }).join('') + '</div><p class="hint">' + esc(t('bnTip')) + '</p></div>';
    return h + '</div>';
  }

  /* ---------- FENÊTRES (2026-11-29 soir, propriétaire : « les pages ne défilent pas, tout rentre, comme une appli ; s'il faut des
     boutons qui ouvrent d'autres pages, c'est encore mieux »). Chaque bouton (tuile) ouvre une fenêtre par-dessus la page ;
     seul l'intérieur de la fenêtre peut défiler s'il est long (FAQ, conditions, historique…). ---------- */
  var SHEETS = {
    how: function () { return [t('lHowT'), '<div class="steps-l">' + [1, 2, 3].map(function (i) { return '<div class="step"><span class="step-n">' + i + '</span><div><h3>' + esc(t('lHow' + i + 't')) + '</h3><p class="sub">' + esc(t('lHow' + i)) + '</p></div></div>'; }).join('') + '</div><div class="who-l">' + [1, 2, 3, 4].map(function (i) { return '<div class="who">' + svg('check') + '<span>' + esc(t('who' + i)) + '</span></div>'; }).join('') + '</div>' + (S.token ? '' : '<button class="btn btn-gold btn-block mt" data-go="join"><span>' + esc(t('lCta1')) + '</span></button>')]; },
    calc: function () {
      var c = calcOut();
      return [t('lCalcT'), '<p class="sub">' + esc(t('lCalcS')) + '</p>' +
        '<label class="rng"><span><b>' + esc(t('lCalcP')) + '</b><output id="cP" class="num">' + int(S.calc.p) + '</output></span><input type="range" min="0" max="1000" step="1" value="' + calcV(S.calc.p) + '" data-calc="p" aria-label="' + esc(t('lCalcP')) + '"></label>' +
        '<label class="rng"><span><b>' + esc(t('lCalcL')) + '</b><output id="cL" class="num">' + money0(S.calc.l) + '</output></span><input type="range" min="1" max="200" step="1" value="' + S.calc.l + '" data-calc="l" aria-label="' + esc(t('lCalcL')) + '"></label>' +
        '<div class="calc-r"><small>' + esc(t('lCalcR')) + '</small><b id="cM" class="num">' + money0(c.m) + '</b><span>' + esc(t('lCalcY')) + ' <strong id="cY" class="num">' + money0(c.y) + '</strong></span>' +
        (S.token ? '' : '<button class="btn btn-dark btn-block" data-go="join"><span>' + esc(t('lCta1')) + '</span></button>') + '<em>' + esc(t('lCalcNote')) + '</em></div>'];
    },
    why: function () { var W = [['bolt', 'w1'], ['chart', 'w2'], ['gift', 'w3'], ['wallet', 'w4'], ['globe', 'w5'], ['tools', 'w6']]; return [t('lWhyT'), '<div class="why-l">' + W.map(function (w) { return '<div class="why"><span class="why-i">' + svg(w[0]) + '</span><div><h3>' + esc(t(w[1] + 't')) + '</h3><p class="sub">' + esc(t(w[1])) + '</p></div></div>'; }).join('') + '</div>']; },
    faq: function () { return [t('faqTitle'), faqList()]; },
    terms: function () { return [t('termsTitle'), termsBody()]; },
    welcome: function () { var n = uname().split(' ')[0]; return [t('welcomeT', { name: n }) + ' 🎉', '<p class="sub">' + esc(t('welcomeS')) + '</p>' + linkBox(myLink(), true) + '<ol class="steps mt">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('qs' + i)) + '</li>'; }).join('') + '</ol>']; },
    guide: function () { return [t('quickStart'), '<ol class="steps">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('qs' + i)) + '</li>'; }).join('') + '</ol><div class="code-inline"><small>' + esc(t('yourCode')) + '</small><span class="code-tag">' + esc(defCode()) + '</span><button class="btn btn-ghost btn-sm" data-copy="' + esc(defCode()) + '">' + svg('copy') + '<span>' + esc(t('copyCode')) + '</span></button></div>' + linkBox(myLink())]; },
    refused: function () {
      var rf = ((S.st && S.st.refused) || []); if (rf.length) ls('pt_refseen', String(rf[0].at || ''));
      setTimeout(function () { document.querySelectorAll('.ref-bar').forEach(function (b) { b.remove(); }); fitSoon(); }, 0); // lue : la fine ligne disparaît
      return [t('refT'), '<div class="ref-l">' + rf.map(function (r) { var d = new Date(r.at); return '<div class="ref-i"><small>' + esc(isNaN(d) ? '' : d.toLocaleString(loc(), { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })) + (r.c ? ' ' + esc(r.c) : '') + '</small><p>' + esc(t('ref_' + (r.w || 'other')) || t('ref_other')) + '</p></div>'; }).join('') + '</div><p class="note">' + esc(t('refTip')) + '</p>'];
    },
    online: function () {
      var st = S.st || {}, onl = (st.list || []).filter(function (p) { return p.on; });
      return [t('onlineT'), '<p class="sub"><i class="dot on"></i> ' + int(st.online || onl.length) + '</p>' + (onl.length ? '<div class="onl">' + onl.map(function (p) { return '<span class="onl-i"><i class="dot on"></i>' + esc(p.id) + '</span>'; }).join('') + '</div>' : '<p class="empty">' + esc(t('onlineNone')) + '</p>') +
        '<p class="note">' + esc(t('act7')) + ' ' + int(st.act7 || 0) + '</p><button class="btn btn-ghost btn-block mt" data-go="players">' + svg('players') + '<span>' + esc(t('nPlayers')) + '</span></button>'];
    },
    prod: function () {
      var pr = S.dy && S.dy.products, ptot = pr ? (pr.t.staked + pr.c.staked + pr.s.staked) : 0;
      return [t('prodT'), '<p class="sub">' + esc(t('prodS')) + '</p>' + (pr ? [['t', 'pTrade', 'chart'], ['c', 'pCasino', 'gift'], ['s', 'pSport', 'globe']].map(function (x) { var v = pr[x[0]], pc = ptot > 0 ? v.staked / ptot * 100 : 0; return '<div class="prod"><div class="prod-t">' + svg(x[2]) + '<b>' + esc(t(x[1])) + '</b><span class="num">' + money(v.staked) + '</span></div><div class="bar-bg"><i style="width:' + pc.toFixed(1) + '%"></i></div><small>' + esc(t('prodPl', { n: int(v.players) })) + '</small></div>'; }).join('') : '<p class="note">—</p>')];
    },
    charts: function () {
      var s = sumRows(perN()), r = rev(), st = S.st || {};
      var tt = (S.dy && S.dy.tot) || null;
      var k = [['depN', int(s.depN)], ['ftdSumT', money(s.ftdSum || 0)], ['depUT', int(s.depU || 0)], ['avgDep', money(s.depN ? s.dep / s.depN : 0)], ['click2reg', pct(s.reg, s.clicks)], ['reg2dep', pct(s.ftd, s.reg)], ['active', int(r.active || st.played || 0)], ['colGain', money(s.income || 0)]]
        .concat(tt ? [['totStaked', money(tt.staked)], ['totNgr', money(tt.ngr)]] : []);
      var h = '<div class="grid g4 k4">' + k.map(function (x) { return '<div class="kpi"><small>' + esc(t(x[0])) + '</small><b class="num">' + x[1] + '</b></div>'; }).join('') + '</div>';
      if (S.dy) {
        var rows30 = S.dy.rows.slice(0, 30).reverse();
        h += '<h3 class="mt2">' + esc(t('chartIncome')) + '</h3>' + chartBars(rows30, ['income'], ['bar'], true) +
          '<h3 class="mt2">' + esc(t('chartRegs')) + '</h3>' + chartBars(rows30, ['reg', 'ftd'], ['bar', 'bar2'], false) +
          '<div class="legend"><span><i style="background:var(--gold)"></i>' + esc(t('regs')) + '</span><span><i style="background:var(--blue)"></i>' + esc(t('ftd')) + '</span></div>';
      }
      return [t('statsMore'), h + '<p class="note">' + esc(t('clicksNote')) + (S.at ? ' ' + esc(t('updated', { t: new Date(S.at).toLocaleTimeString(loc(), { hour: '2-digit', minute: '2-digit' }) })) : '') + '</p><button class="btn btn-ghost btn-block mt" data-go="stats">' + svg('stats') + '<span>' + esc(t('nStats')) + '</span></button>'];
    },
    deep: function () {
      var code = S.lc || defCode(), D = [['reg', 'dReg', 'dRegS', true], ['home', 'dHome', 'dHomeS'], ['sport', 'dSport', 'dSportS'], ['games', 'dGames', 'dGamesS']];
      return [t('deepT'), '<p class="sub">' + esc(t('deepS')) + '</p><div class="deep mt">' + D.map(function (d) { return '<div class="deep-i"><div class="deep-t"><b>' + esc(t(d[1])) + (d[3] ? ' <span class="badge act">' + esc(t('best')) + '</span>' : '') + '</b><small>' + esc(t(d[2])) + '</small></div>' + linkBox(linkFor(d[0], code)) + '</div>'; }).join('') + '</div>'];
    },
    mgHow: function () { var p = mgrPct(), ex = function (a) { return money(a * p / 100); };
      return [t('mgHowT'), '<ol class="steps">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('mgS' + i, { p: p + ' %' })) + '</li>'; }).join('') + '</ol>' +
        '<div class="mg-ex"><b>' + esc(t('mgExT')) + '</b>' + [[1000, 'mgEx1'], [5000, 'mgEx2'], [20000, 'mgEx3']].map(function (x) { return '<div><span>' + esc(t(x[1], { a: money(x[0]) })) + '</span><b class="num">+' + ex(x[0]) + '</b></div>'; }).join('') + '</div><p class="note">' + esc(t('mgNote')) + '</p>']; },
    // 2026-12-01 (propriétaire) : jusqu'à 1 000 000 de partenaires, ce que chacun GAGNE par jour, résultat par jour / par mois / sur 12 mois
    mgCalc: function () { var c = mgCalcState(), day = c.n * c.e * mgrPct() / 100;
      return [t('tCalc'), '<p class="sub">' + esc(t('mgCalcS')) + '</p>' +
        '<label class="rng"><span><b>' + esc(t('mgCalcN')) + '</b><output id="mgN" class="num">' + int(c.n) + '</output></span><input type="range" min="0" max="1000" step="1" value="' + calcV(c.n) + '" data-mgcalc="n"></label>' +
        '<label class="rng"><span><b>' + esc(t('mgCalcE')) + '</b><output id="mgE" class="num">' + money0(c.e) + '</output></span><input type="range" min="0" max="1000" step="1" value="' + mgEV(c.e) + '" data-mgcalc="e"></label>' +
        '<div class="calc-r mg-r3"><small>' + esc(t('mgCalcR')) + '</small><div class="mg-r3g"><div><span>' + esc(t('mgCalcD')) + '</span><b id="mgD" class="num">' + money0(day) + '</b></div><div><span>' + esc(t('mgCalcM')) + '</span><b id="mgR" class="num">' + money0(day * 30) + '</b></div><div><span>' + esc(t('mgCalcY')) + '</span><b id="mgY" class="num">' + money0(day * 365) + '</b></div></div></div>']; },
    mgLinks: function () { var L = mgLinks(), base = siteUrl() + '?m=' + defCode();
      var row = function (name, u, id) { return '<div class="mg-lk"><div class="ell"><b class="ell">' + esc(name) + '</b><small class="ell">' + esc(u.replace(/^https?:\/\//, '')) + '</small></div><button class="btn btn-gold btn-sm sq" data-copy="' + esc(u) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button><button class="btn btn-ghost btn-sm sq" data-share="' + esc(u) + '" aria-label="' + esc(t('share')) + '">' + svg('share') + '</button>' + (id ? '<button class="btn btn-ghost btn-sm sq" data-lkdel="' + esc(id) + '" aria-label="' + esc(t('del')) + '">' + svg('trash') + '</button>' : '') + '</div>'; };
      return [t('mgLinks'), '<p class="sub">' + esc(t('mgLinksS')) + '</p><div class="mg-lks">' + row(t('teamLink'), base, '') + L.map(function (x) { return row(x.name || t('mgLinks'), base + '&t=' + x.id, x.id); }).join('') + '</div>' +
        (L.length < 5 ? '<form class="form-row mt" id="mgLkForm" novalidate><input class="inp" id="mgLkName" maxlength="40" placeholder="' + esc(t('mgLinkName')) + '" autocomplete="off"><button class="btn btn-gold" type="submit"><span>' + esc(t('create')) + '</span></button></form>' : '<p class="note">' + esc(t('mgLinkMax')) + '</p>') +
        '<div class="msg" id="mgLkMsg" role="alert"></div>']; },
    mgTexts: function () { var link = siteUrl() + '?m=' + defCode();
      return [t('mgTextsT'), [1, 2, 3].map(function (i) { var full = t('mgTx' + i) + ' 👉 ' + link; return '<div class="txt mt"><p>' + esc(full) + '</p><div class="acts"><button class="btn btn-gold btn-sm" data-copy="' + esc(full) + '">' + svg('copy') + '<span>' + esc(t('copy')) + '</span></button><button class="btn btn-ghost btn-sm" data-share-t="' + esc(t('mgTx' + i)) + '" data-share="' + esc(link) + '">' + svg('share') + '<span>' + esc(t('share')) + '</span></button></div></div>'; }).join('')]; },
    mgRules: function () { return [t('nRules'), '<ul class="rules">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('mgR' + i, { p: mgrPct() + ' %' })) + '</li>'; }).join('') + '</ul>']; },
    langs: function () {
      var code = S.lc || defCode();
      return [t('langLinks'), '<p class="sub">' + esc(t('langLinksSub')) + '</p><div class="lang-links mt">' + LANGS.map(function (l) { var u = SITE + (l === 'fr' ? '/' : '/' + l + '/') + '?ref=' + code; return '<div class="ll"><b>' + l + '</b><span>' + esc(u.replace('https://', '')) + '</span><button class="btn btn-ghost btn-sm sq" data-copy="' + esc(u) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button></div>'; }).join('') + '</div>'];
    },
    qr: function () { return [t('qrTitle'), '<p class="sub">' + esc(t('qrSub')) + '</p><div class="qr" id="qrBox"></div><button class="btn btn-gold btn-block" data-act="qrdl">' + svg('dl') + '<span>' + esc(t('qrDl')) + '</span></button>']; },
    lang: function () { return [t('lang'), '<div class="lang-l">' + LANGS.filter(function (l) { return I[l]; }).map(function (l) { return '<button class="lang-o' + (l === S.lang ? ' on' : '') + '" data-lang="' + l + '"><i class="flag">' + FLAG[l] + '</i><span>' + esc(I[l].langName || l) + '</span></button>'; }).join('') + '</div>']; },
    tip: function () { return [t('linkTip'), '<div class="tip"><div>' + esc(t('linkTipText')) + '</div></div>']; },
    adrules: function () { return [t('rules'), '<ul class="rules">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('rule' + i)) + '</li>'; }).join('') + '</ul><button class="btn btn-ghost btn-block mt" data-go="rules">' + svg('terms') + '<span>' + esc(t('nRules')) + '</span></button>']; },
    payacc: function () { return [t('payT'), payCard()]; },
    hist: function () {
      var hist = (S.w && S.w.wd) || [];
      return [t('histT'), '<div class="pay-log">' + (hist.length ? hist.map(function (x) { return '<div><span>' + esc(dstr(x.at, true)) + (x.auto ? ' <span class="badge">' + esc(t('histAuto')) + '</span>' : '') + '<small>' + esc(t('toLbl')) + ' ' + esc(x.to || '') + '</small></span><b class="num">' + money(x.a) + '</b></div>'; }).join('') : '<p class="empty">' + esc(t('histNone')) + '</p>') + '</div>'];
    },
    totals: function () {
      var w = S.w || {}, mn = money(w.min || 10);
      return [t('tTotals'), '<div class="grid g2 k2">' + [['earnedTot', money(w.earned || 0)], ['wdTot', money(w.withdrawn || 0)], ['pending', money(w.pending || 0)], ['carry', money(w.carry || 0)]].map(function (x) { return '<div class="kpi"><small>' + esc(t(x[0])) + '</small><b class="num">' + x[1] + '</b></div>'; }).join('') + '</div>' +
        '<h3 class="mt2">' + esc(t('autoT')) + '</h3><p class="sub">' + esc(t('autoS', { m: mn })) + '</p><h3 class="mt2">' + esc(t('nextT')) + '</h3><p class="sub">' + esc(t('nextS')) + '</p>'];
    }
  };
  function openSheet(k) { if (!SHEETS[k]) return; S.sheet = k; drawSheet(true); }
  function closeSheet() { S.sheet = ''; var e = document.getElementById('sheet'); if (e) e.remove(); }
  function drawSheet(fresh) {
    var f = SHEETS[S.sheet]; if (!f) { closeSheet(); return; }
    var r = f(), el = document.getElementById('sheet'), top = 0;
    if (!el) { el = document.createElement('div'); el.id = 'sheet'; document.body.appendChild(el); fresh = true; }
    else { var ob = el.querySelector('.sh-b'); if (ob && !fresh) top = ob.scrollTop; }
    el.innerHTML = '<div class="sh-bg" data-act="shclose"></div><div class="sh' + (fresh ? ' in' : '') + '" role="dialog" aria-modal="true" aria-labelledby="shT"><div class="sh-h"><h2 id="shT">' + esc(r[0]) + '</h2><button class="x" data-act="shclose" aria-label="' + esc(t('close')) + '">×</button></div><div class="sh-b">' + r[1] + '</div></div>';
    var nb = el.querySelector('.sh-b'); if (nb && top) nb.scrollTop = top;
    if (S.sheet === 'qr') drawQr();
    fitSoon();
  }
  function drawQr() {
    var box = document.getElementById('qrBox'); if (!box) return;
    var url = linkFor('reg');
    var draw = function () { if (!window.QRCode) return false; box.innerHTML = ''; new window.QRCode(box, { text: url, width: 400, height: 400, correctLevel: window.QRCode.CorrectLevel.M }); return true; };
    if (!draw()) { var n = 0, iv = setInterval(function () { if (draw() || ++n > 60) clearInterval(iv); }, 150); }
  }

  /* ---------- appli (installation) ---------- */
  function installModal() {
    closeModal();
    var can = !!installEv, ios = isIos();
    var w = document.createElement('div'); w.id = 'modal';
    w.innerHTML = '<div class="modal-bg" data-act="mclose"></div><div class="modal" role="dialog" aria-modal="true" aria-labelledby="mT"><button class="x" data-act="mclose" aria-label="' + esc(t('close')) + '">×</button><img src="/icons/icon-192.png" alt="" width="64" height="64"><h2 id="mT">' + esc(t('installT')) + '</h2>' +
      '<p class="sub">' + esc(ios ? t('installIos') : t('installAnd')) + '</p>' + (can ? '<button class="btn btn-gold btn-block mt" data-act="doInstall">' + esc(t('installBtn')) + '</button>' : '') + '</div>';
    document.body.appendChild(w);
  }
  function closeModal() { var m = document.getElementById('modal'); if (m) m.remove(); }
  /* 2026-12-01 (propriétaire : « pas un petit message de Google ») : fenêtre de confirmation aux couleurs du site. */
  var askCb = null;
  function ask(msg, okLabel, cb, ico) {
    closeModal(); askCb = cb;
    var w = document.createElement('div'); w.id = 'modal';
    w.innerHTML = '<div class="modal-bg" data-act="mclose"></div><div class="modal ask" role="alertdialog" aria-modal="true"><span class="ask-i">' + svg(ico || 'trash') + '</span><p>' + esc(msg) + '</p><div class="ask-b"><button class="btn btn-ghost" data-act="mclose">' + esc(t('tCancel')) + '</button><button class="btn btn-danger" data-act="askok">' + esc(okLabel) + '</button></div></div>';
    document.body.appendChild(w);
  }

  /* ---------- RÈGLE DU PROPRIÉTAIRE (2026-11-29, comme l'admin) : chaque chiffre, bouton et onglet prend la PLUS GRANDE taille
     qui tient sur une ligne dans sa case, quel que soit le nombre de chiffres et le téléphone. Dans une même rangée (cases d'une
     grille, onglets, barre du bas), tous ont la même taille. Jamais de débordement, jamais de texte coupé en « … » si ça peut tenir. */
  function overW(e) {
    var r = document.createRange(); r.selectNodeContents(e);
    var cs = getComputedStyle(e), w = e.getBoundingClientRect().width - (parseFloat(cs.paddingLeft) || 0) - (parseFloat(cs.paddingRight) || 0);
    return w > 0 && r.getBoundingClientRect().width > w + 0.5;
  }
  function fitGroup(els, minPx) {
    els = Array.prototype.filter.call(els, function (e) { return e && e.offsetParent !== null; });
    if (!els.length) return;
    els.forEach(function (e) { e.style.fontSize = ''; });
    var fs = Math.max.apply(null, els.map(function (e) { return parseFloat(getComputedStyle(e).fontSize) || 14; }));
    var min = minPx || 10;
    if (!els.some(overW)) return;
    for (var i = 0; i < 60 && fs > min; i++) { fs = Math.max(min, fs - 0.5); els.forEach(function (e) { e.style.fontSize = fs + 'px'; }); if (!els.some(overW)) break; }
  }
  function fitAll() { ['app', 'sheet'].forEach(function (id) { var r = document.getElementById(id); if (r) fitIn(r); }); }
  function fitIn(root) {
    // 2026-12-03 (propriétaire) : la phrase sous le titre de l'accueil fait TOUJOURS 2 lignes pleines sur téléphone (jamais 1 et demie
    // ni 2 et demie) : on prend la plus grande taille qui tient en 2 lignes.
    root.querySelectorAll('.hA-sub').forEach(function (e) {
      if (e.offsetParent === null) return;
      e.style.fontSize = '';
      var lines = function () { var lh = parseFloat(getComputedStyle(e).lineHeight) || 20; return Math.round(e.getBoundingClientRect().height / lh); };
      var fs = Math.min(17, Math.max(12, window.innerWidth * 0.045));
      e.style.fontSize = fs + 'px';
      while (lines() > 2 && fs > 10) { fs -= 0.25; e.style.fontSize = fs + 'px'; }
    });
    root.querySelectorAll('.tiles').forEach(function (g) { fitGroup(g.querySelectorAll('.tile > b'), g.classList.contains('hA-tiles') ? 8.5 : 10); });
    root.querySelectorAll('.inc-row').forEach(function (g) { fitGroup(g.querySelectorAll('b'), 10); });
    root.querySelectorAll('.onl-t, .lang-o span, .onl-n').forEach(function (e) { fitGroup([e], 11); });
    // 2026-12-01 (propriétaire) : l'e-mail du compte de réception tient TOUJOURS sur une ligne, en entier (même très long)
    root.querySelectorAll('.pay-acc b, .pay-acc small, .wd-acc b').forEach(function (e) { e.classList.remove('two'); fitGroup([e], 10); if (overW(e)) { var sp = e.querySelectorAll('.em-p'); if (sp.length === 2) { e.style.fontSize = ''; e.classList.add('two'); fitGroup(sp, 7); } else fitGroup([e], 7); } });
    root.querySelectorAll('.hA-stats').forEach(function (g) { fitGroup(g.querySelectorAll('b'), 10); });
    root.querySelectorAll('.hA-cta').forEach(function (g) { fitGroup(g.querySelectorAll('.btn > span'), 10); });
    root.querySelectorAll('.bn-cats').forEach(function (g) { fitGroup(g.querySelectorAll('button'), 9.5); });
    root.querySelectorAll('.lk-dest').forEach(function (g) { fitGroup(g.querySelectorAll('span'), 9); });
    root.querySelectorAll('.top-title').forEach(function (e) { fitGroup([e], 8.5); });
    root.querySelectorAll('.sh-h h2').forEach(function (e) { fitGroup([e], 12); });
    root.querySelectorAll('.grid').forEach(function (g) {
      var bs = g.querySelectorAll(':scope > .kpi > b');
      if (!g.classList.contains('k9')) { fitGroup(bs, 11); return; }
      for (var ri = 0; ri < bs.length; ri += 3) fitGroup(Array.prototype.slice.call(bs, ri, ri + 3), 7.5); // tableau de bord : même taille par rangée
    });
    root.querySelectorAll('.inc-main b, .inc-side b, .calc-r b, .big60 b, .wd-card .inc-main b, .wd-rs b, .rng output').forEach(function (e) { fitGroup([e], 10); });
    root.querySelectorAll('.mg-r3g').forEach(function (g) { fitGroup(g.querySelectorAll('b'), 8); }); // jour / mois / 12 mois : même taille, tout tient
    // 2026-12-01 : haut de l'écran (RevShare + Disponible) : même taille pour les deux chiffres, jusqu'à 7,5 px pour des montants énormes
    root.querySelectorAll('.top-kpi').forEach(function (g) { fitGroup(g.querySelectorAll('b'), 7.5); fitGroup(g.querySelectorAll('small'), 7.5); });
    root.querySelectorAll('.pl').forEach(function (row) { fitGroup(row.querySelectorAll('.cell .v'), 10); });
    root.querySelectorAll('.pay-log b, .prod-t span, .code-tag, .onl-i, .chart-max').forEach(function (e) { fitGroup([e], 10); });
    root.querySelectorAll('.pid .b').forEach(function (e) { fitGroup([e], 10); });
    root.querySelectorAll('.seg').forEach(function (g) { fitGroup(g.querySelectorAll('button'), 10); });
    var bn = root.querySelector('.bnav'); if (bn) fitGroup(bn.querySelectorAll('span'), 9);
    var sn = root.querySelector('.side-nav'); if (sn) { var its = sn.querySelectorAll('.nav-i > span'); if (getComputedStyle(sn).display !== 'grid') fitGroup(its, 11); else Array.prototype.forEach.call(its, function (e) { e.style.fontSize = ''; }); }
    root.querySelectorAll('.feat b, .why h3, .step h3, .deep-t b').forEach(function (e) { e.style.overflowWrap = 'anywhere'; });
    root.querySelectorAll('.btn > span, .bn-bar .ell, .lb-acts .btn-gold span').forEach(function (e) { fitGroup([e], 10); });
  }
  var fitT = 0;
  function fitSoon() { cancelAnimationFrame(fitT); fitT = requestAnimationFrame(function () { try { fitAll(); } catch (e) { /* jamais bloquant */ } }); }
  window.addEventListener('resize', function () { clearTimeout(fitSoon._r); fitSoon._r = setTimeout(function () { fitSoon(); if (!S.token && S.page === 'home') hAfit(); }, 120); });
  try { if (document.fonts && document.fonts.ready) document.fonts.ready.then(fitSoon); } catch (eF) { /* ignore */ }

  /* ---------- rendu ---------- */
  function render() {
    closeModal();
    app.className = ''; // enlève l'écran de chargement (logo centré)
    if (!S.token) {
      if (PUBLIC.indexOf(S.page) < 0) S.page = 'home';
      var v = S.page;
      app.innerHTML = v === 'login' ? viewLogin() : v === 'join' ? viewJoin() : v === 'forgot' ? viewForgot() :
        v === 'faq' ? pubShell('<div class="pg pub-pg">' + pgH(esc(t('faqTitle'))) + '<div class="scr">' + faqList() + '</div></div>') :
        v === 'terms' ? pubShell('<div class="pg pub-pg">' + pgH(esc(t('termsTitle'))) + '<div class="scr">' + termsBody() + '</div></div>') : viewHome();
      if (v === 'join' && S.reg.step === 'code') tickResend();
      if (S.sheet) drawSheet(); fitSoon();
      if (v === 'home') { requestAnimationFrame(hAfit); setTimeout(function () { hAfit(); fitSoon(); }, 400); setTimeout(function () { hAfit(); fitSoon(); }, 1500); try { document.fonts.ready.then(function () { hAfit(); fitSoon(); }); } catch (eH) { /* ignore */ } }
      return;
    }
    if (PRIVATE.indexOf(S.page) < 0) S.page = 'dash';
    var inner;
    if (!S.st) inner = S.err ? '<div class="err-box">' + esc(S.err) + '<br><button class="btn btn-ghost" data-act="refresh">' + esc(t('retry')) + '</button></div>' : '<div class="pg center"><div class="ldr in" role="progressbar" aria-label="' + esc(t('loading')) + '"><img src="/icons/icon-192.png" alt="" width="72" height="72"><div class="ldr-n">ORO<span>LADO</span></div><div class="ldr-s">PARTNERS</div><div class="ldr-b"><i></i></div></div></div>';
    else if (S.st.enabled === false) inner = pageOff();
    else if (S.pro === false) inner = pagePlayerAcc();
    else inner = ({ dash: pageDash, wd: pageWd, team: pageTeam, rules: pageRules, banners: pageBanners, links: pageLinks, codes: pageCodes, promo: pageProm, stats: pageStats, players: pagePlayers, faq: pageFaq, contact: pageContact, terms: pageTerms }[S.page] || pageDash)();
    app.innerHTML = shell(inner);
    if (S.page === 'banners' && S.pro) afterBanners();
    if (S.page === 'team' && S.pro && !S.subs) loadSubs();
    if (S.page === 'links' && S.pro && !S.lk.list && !S.lk.busy) { S.lk.busy = 1; loadLinks('list').then(function () { S.lk.busy = 0; }); }
    if (S.welcome && S.pro && S.st && !S.sheet) { S.welcome = false; S.sheet = 'welcome'; }
    if (S.sheet) drawSheet(); fitSoon();
  }

  /* ---------- événements ---------- */
  // 2026-12-01 (propriétaire : « la croix ne ferme pas » sur iPhone) : la croix et le fond sombre ferment aussi au TOUCHER
  // (sans attendre le « clic » que l'iPhone ne déclenche pas toujours), et la touche Échap ferme sur ordinateur.
  function closeTop(e) {
    var x = e.target && e.target.closest && e.target.closest('[data-act="shclose"],[data-act="mclose"]'); if (!x) return;
    e.preventDefault(); if (x.getAttribute('data-act') === 'mclose') closeModal(); else closeSheet();
  }
  document.addEventListener('touchend', closeTop, { passive: false });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { if (document.getElementById('sheet')) closeSheet(); else if (typeof closeModal === 'function') closeModal(); } });
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-mgc],[data-lkd],[data-lkc],[data-lkdel],[data-restore],[data-bnc],[data-bncat],[data-lang],[data-go],[data-act],[data-copy],[data-share],[data-per],[data-sd],[data-sv],[data-pf],[data-del],[data-eye],[data-bnf],[data-bndl],[data-sheet]'); if (!el) return;
    if (el.hasAttribute('data-lang')) { closeSheet(); setLang(el.getAttribute('data-lang')); return; }
    if (el.hasAttribute('data-sheet')) { e.preventDefault(); openSheet(el.getAttribute('data-sheet')); return; }
    if (el.hasAttribute('data-sv')) { S.sv = el.getAttribute('data-sv'); render(); return; }
    if (el.hasAttribute('data-bnf')) { S.bn.fmt = el.getAttribute('data-bnf'); render(); return; }
    if (el.hasAttribute('data-bnc')) { S.bn.code = el.getAttribute('data-bnc'); ls('pt_bncode', S.bn.code); render(); return; }
    if (el.hasAttribute('data-bncat')) { S.bn.cat = el.getAttribute('data-bncat'); render(); var sc0 = document.querySelector('.pg .scr'); if (sc0) sc0.scrollTop = 0; return; }
    if (el.hasAttribute('data-bndl')) { bnDownload(+el.getAttribute('data-bndl'), el); return; }
    if (el.tagName === 'SELECT') return;
    if (el.hasAttribute('data-go')) { e.preventDefault(); go(el.getAttribute('data-go')); return; }
    if (el.hasAttribute('data-eye')) { var pi = document.getElementById(el.getAttribute('data-eye')); if (pi) { pi.type = pi.type === 'password' ? 'text' : 'password'; el.classList.toggle('on'); } return; }
    if (el.hasAttribute('data-per')) { S.per = el.getAttribute('data-per'); render(); return; }
    if (el.hasAttribute('data-sd')) { S.sDays = +el.getAttribute('data-sd'); render(); return; }
    if (el.hasAttribute('data-pf')) { S.pf = el.getAttribute('data-pf'); S.pShow = 60; render(); return; }
    if (el.hasAttribute('data-mgc')) { S.mg = el.getAttribute('data-mgc'); render(); return; }
    if (el.hasAttribute('data-lkd')) { S.lk.dest = el.getAttribute('data-lkd'); render(); return; }
    if (el.hasAttribute('data-lkc')) { S.lk.code = el.getAttribute('data-lkc'); render(); return; }
    if (el.hasAttribute('data-lkdel')) { var lid = el.getAttribute('data-lkdel'); ask(t('lkDelQ'), t('del'), function () { loadLinks('del', { id: lid }); }); return; }
    if (el.hasAttribute('data-restore')) { codeAction('affCodeNew', el.getAttribute('data-restore')); return; }
    if (el.hasAttribute('data-del')) { var c = el.getAttribute('data-del'); ask(t('codeDelQ', { c: c }), t('del'), function () { codeAction('affCodeDel', c); }); return; }
    if (el.hasAttribute('data-share')) { share(el.getAttribute('data-share-t') || '', el.getAttribute('data-share')); return; }
    if (el.hasAttribute('data-copy')) { copy(el.getAttribute('data-copy')); return; }
    var a = el.getAttribute('data-act');
    if (a === 'theme') toggleTheme();
    else if (a === 'logout') { ask(t('logoutQ'), t('logout'), function () { closeDrawer(); logout(); }, 'out'); } // 2026-12-01 (propriétaire) : la question s'affiche SUR le menu, « Annuler » y reste
    else if (a === 'refresh') refreshNow();
    else if (a === 'csv') csv();
    else if (a === 'more') { S.pShow += 120; render(); }
    else if (a === 'menu') { document.querySelector('.side').classList.add('on'); document.querySelector('.drawer-bg').classList.add('on'); document.body.classList.add('lock'); }
    else if (a === 'close') closeDrawer();
    else if (a === 'hideWelcome') { S.welcome = false; render(); }
    else if (a === 'resend') doResend();
    else if (a === 'regBack') { S.reg.step = 'form'; render(); }
    else if (a === 'fgBack') { S.fg.step = 'mail'; render(); }
    else if (a === 'install') { closeDrawer(); installModal(); }
    else if (a === 'toJoin') { logout(); S.page = 'join'; history.replaceState(null, '', '#join'); render(); }
    else if (a === 'payForm') { S.payForm = true; if (S.sheet !== 'payacc') S.sheet = 'payacc'; render(); var pm = document.getElementById('pyMail'); if (pm) pm.focus(); }
    else if (a === 'payCancel') { S.payForm = false; render(); }
    else if (a === 'wdAll') { var wa = document.getElementById('wdAmt'); if (wa && S.w) wa.value = (Math.floor((S.w.available || 0) * 100) / 100).toFixed(2); }
    else if (a === 'auto') doAuto();
    else if (a === 'mclose') closeModal();
    else if (a === 'askok') { var cbA = askCb; askCb = null; closeModal(); if (cbA) cbA(); }
    else if (a === 'shclose') closeSheet();
    else if (a === 'doInstall') { if (installEv) { installEv.prompt(); installEv.userChoice.finally(function () { installEv = null; closeModal(); }); } }
    else if (a === 'qrdl') { var im = document.querySelector('#qrBox canvas') || document.querySelector('#qrBox img'); if (!im) return; var href = im.tagName === 'CANVAS' ? im.toDataURL('image/png') : im.src; var dl = document.createElement('a'); dl.href = href; dl.download = 'orolado-qr-' + (S.lc || defCode()) + '.png'; document.body.appendChild(dl); dl.click(); dl.remove(); }
  });
  document.addEventListener('change', function (e) {
    if (e.target.matches('[data-act="lang"]')) setLang(e.target.value);
    else if (e.target.matches('[data-act="lc"]')) { S.lc = e.target.value; render(); }
  });
  document.addEventListener('submit', function (e) {
    var id = e.target.id; if (!id) return; e.preventDefault();
    if (id === 'loginForm') doLogin();
    else if (id === 'regForm') doRegister();
    else if (id === 'regCodeForm') doRegVerify();
    else if (id === 'fgForm') doForgot();
    else if (id === 'fgCodeForm') doForgotSet();
    else if (id === 'payForm') doPayTo();
    else if (id === 'lkForm') { var code0 = S.lk.code && allCodes().indexOf(S.lk.code) >= 0 ? S.lk.code : defCode(); loadLinks('add', { link: { name: val('lkName'), code: code0, dest: S.lk.dest || 'home' } }); }
    else if (id === 'mgLkForm') { var nm = val('mgLkName'); if (!nm) { setMsg('mgLkMsg', t('mgLinkName')); return; } loadLinks('add', { link: { name: nm, code: defCode(), dest: 'mgr' } }); }
    else if (id === 'wdForm') doWithdraw();
    else if (id === 'codeForm') { var v = document.getElementById('codeIn').value.toUpperCase().replace(/[^A-Z0-9]/g, ''); if (v.length < 4 || v.length > 16) { setMsg('codeMsg', t('codeBad')); return; } setMsg('codeMsg', ''); codeAction('affCodeNew', v); }
  });
  var qT = 0;
  document.addEventListener('input', function (e) {
    var tg = e.target;
    if (tg.id === 'plQ') { clearTimeout(qT); var v = tg.value; qT = setTimeout(function () { S.pq = v; S.pShow = 60; render(); var i = document.getElementById('plQ'); if (i) { i.focus(); try { i.setSelectionRange(v.length, v.length); } catch (eS) { /* ignore */ } } }, 250); }
    else if (tg.hasAttribute('data-mgcalc')) {
      var mcs = mgCalcState(), mk = tg.getAttribute('data-mgcalc'); if (mk === 'n') mcs.n = calcP(tg.value); else mcs.e = mgE(tg.value); var tt = mcs.n * mcs.e * mgrPct() / 100;
      var st2 = function (id, x) { var q = document.getElementById(id); if (q) q.textContent = x; };
      st2('mgN', int(mcs.n)); st2('mgE', money0(mcs.e)); st2('mgD', money0(tt)); st2('mgR', money0(tt * 30)); st2('mgY', money0(tt * 365)); fitSoon();
    }
    else if (tg.hasAttribute('data-calc')) {
      var ck = tg.getAttribute('data-calc'); S.calc[ck] = ck === 'p' ? calcP(tg.value) : +tg.value; var c = calcOut();
      var set = function (id, txt) { var x = document.getElementById(id); if (x) x.textContent = txt; };
      set('cP', int(S.calc.p)); set('cL', money0(S.calc.l)); set('cM', money0(c.m)); set('cY', money0(c.y)); fitSoon();
    }
    else if (tg.id === 'bnCode') { var bc = tg.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 16); if (bc !== tg.value) tg.value = bc; S.bn.code = bc; ls('pt_bncode', bc); clearTimeout(bnT); bnT = setTimeout(bnRedraw, 250); }
    else if (tg.id === 'codeIn') { var cv = tg.value.toUpperCase().replace(/[^A-Z0-9]/g, ''); if (cv !== tg.value) tg.value = cv; var cm = document.getElementById('codeMsg'); if (cm && cm.textContent && !cm.classList.contains('ok')) cm.textContent = ''; }
    else if (tg.classList.contains('otp')) { tg.value = tg.value.replace(/\D/g, '').slice(0, 6); if (tg.value.length === 6 && tg.id === 'rgCode') doRegVerify(); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModal(); closeDrawer(); closeSheet(); } });
  window.addEventListener('popstate', function () { closeSheet(); var p = location.hash.slice(1) || (S.token ? 'dash' : 'home'); if (p !== S.page) { S.page = p; render(); window.scrollTo(0, 0); } });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && S.token && S.at && Date.now() - S.at > 15000) load(false); });
  setInterval(function () { if (!document.hidden && S.token && S.pro && (S.page === 'dash' || S.page === 'wd') && !S.sheet && !S.payForm && Date.now() - S.at > 20000 && !(document.activeElement && document.activeElement.matches('input'))) load(false); }, 10000); // joueurs en ligne, gains (2026-12-01 : toutes les 20 s, nouvelles inscriptions vite visibles)
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); installEv = e; });
  window.addEventListener('appinstalled', function () { installEv = null; toast('✓ ' + t('installOk')); });
  if ('serviceWorker' in navigator) window.addEventListener('load', function () { navigator.serviceWorker.register('sw-p.js', { scope: './' }).catch(function () { /* ignore */ }); });

  /* ---------- démarrage ---------- */
  pickLang();
  S.token = ls('pt_token') || ''; // compte partenaire À PART : jamais la session du site joueurs
  try { var mq = /[?&]m=([A-Za-z0-9]{3,16})\b/.exec(location.search); if (mq) ls('pt_mgr', mq[1].toUpperCase()); } catch (eM) { /* ignore */ }
  try { S.user = JSON.parse(ls('pt_user') || 'null'); } catch (e) { S.user = null; }
  var h0 = location.hash.slice(1); if (h0 === 'pay') h0 = 'wd'; S.page = h0 || (S.token ? 'dash' : 'home');
  if (ls('pt_mgr') && !S.token && !h0) S.page = 'join';
  if (/[?&](inscription|join)=1\b/.test(location.search) && !S.token) S.page = 'join';
  if (S.token) cacheLoad();
  render();
  if (S.token) load(!S.st);
})();
