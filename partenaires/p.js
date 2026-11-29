/* OROLADO Partenaires — 2026-11-29. Site à part (dossier partenaires/), mêmes comptes et mêmes chiffres que le portail de
   l'appli : affStatus (lien, codes, joueurs, gains 60 %) et affDaily (statistiques jour par jour, partners_lib.php). */
(function () {
  'use strict';
  var API = '/api.php';
  var SITE = 'https://orolado.com';
  var LANGS = ['fr', 'en', 'es', 'pt', 'ar', 'tr', 'vi', 'id', 'ru', 'de', 'hi', 'zh'];
  var I = window.PT_I18N || {};
  var app = document.getElementById('app');
  var S = { token: '', user: null, lang: 'fr', st: null, dy: null, page: 'dash', per: 'month', sDays: 30, pf: 'all', pq: '', pShow: 60, loading: false, err: '' };

  /* ---------- outils ---------- */
  function ls(k, v) { try { if (v === undefined) return localStorage.getItem(k); if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) { return null; } return v; }
  function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function t(k, o) { var d = I[S.lang] || I.fr || {}; var s = d[k]; if (s == null) s = (I.en && I.en[k]) || (I.fr && I.fr[k]) || k; if (o) for (var p in o) s = s.split('{' + p + '}').join(o[p]); return s; }
  function loc() { return { fr: 'fr-FR', en: 'en-US', es: 'es-ES', pt: 'pt-BR', ar: 'ar', tr: 'tr-TR', vi: 'vi-VN', id: 'id-ID', ru: 'ru-RU', de: 'de-DE', hi: 'hi-IN', zh: 'zh-CN' }[S.lang] || 'fr-FR'; }
  function money(v) { // comme sur OROLADO : « 12,50 $ » (ou « $12.50 » en anglais, chinois, hindi)
    v = Number(v) || 0; var n;
    try { n = new Intl.NumberFormat(loc(), { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Math.abs(v)); } catch (e) { n = Math.abs(v).toFixed(2); }
    return (v < 0 ? '−' : '') + (['en', 'zh', 'hi'].indexOf(S.lang) >= 0 ? '$' + n : n + '\u00a0$');
  }
  function int(v) { try { return new Intl.NumberFormat(loc()).format(Number(v) || 0); } catch (e) { return String(v); } }
  function pct(a, b) { if (!b) return '0 %'; var p = a / b * 100; try { return new Intl.NumberFormat(loc(), { maximumFractionDigits: 1 }).format(p) + ' %'; } catch (e) { return p.toFixed(1) + ' %'; } }
  function dstr(ts, withTime) { if (!ts) return '—'; var d = new Date(ts * 1000); try { return d.toLocaleDateString(loc(), { day: '2-digit', month: '2-digit', year: 'numeric' }) + (withTime ? ' ' + d.toLocaleTimeString(loc(), { hour: '2-digit', minute: '2-digit' }) : ''); } catch (e) { return d.toISOString().slice(0, 10); } }
  function dayLabel(iso) { var p = iso.split('-'); var d = new Date(Date.UTC(+p[0], +p[1] - 1, +p[2], 12)); try { return d.toLocaleDateString(loc(), { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' }); } catch (e) { return iso; } }
  function dev() { var d = ls('oro_dev'); if (!d || !/^d[a-f0-9]{16,40}$/.test(d)) { var a = new Uint8Array(12); (window.crypto || window.msCrypto).getRandomValues(a); d = 'd' + Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); ls('oro_dev', d); } return d; }
  var toastT = 0;
  function toast(msg) { var el = document.getElementById('toast'); if (!el) { el = document.createElement('div'); el.id = 'toast'; el.className = 'toast'; document.body.appendChild(el); } el.textContent = msg; el.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(function () { el.classList.remove('on'); }, 2200); }
  function copy(txt) {
    var ok = function () { toast('✓ ' + t('copied')); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(txt).then(ok, fallback); else fallback();
    function fallback() { var ta = document.createElement('textarea'); ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); ok(); } catch (e) { /* ignore */ } document.body.removeChild(ta); }
  }
  function share(txt, url) { if (navigator.share) { navigator.share({ text: txt, url: url }).catch(function () {}); } else copy(url ? (txt ? txt + ' ' : '') + url : txt); }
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
      ext: '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3"/>'
    };
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' + (P[name] || '') + '</svg>';
  }

  /* ---------- API ---------- */
  async function api(action, data, ms) {
    var ctrl = new AbortController(); var tm = setTimeout(function () { ctrl.abort(); }, ms || 20000);
    try {
      var body = Object.assign({ action: action, token: action === 'login' ? '' : S.token, dev: dev(), lang: S.lang }, data || {});
      var r = await fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(body), cache: 'no-store', credentials: 'same-origin', signal: ctrl.signal });
      clearTimeout(tm);
      var j = null; try { j = await r.json(); } catch (e) { j = null; }
      if (j && j.ok === false && /session invalide|invalid session/i.test(String(j.reason || '')) && action !== 'login') { logout(true); return null; }
      return j;
    } catch (e) { clearTimeout(tm); return null; }
  }
  async function load(force) {
    if (S.loading) return; S.loading = true; S.err = '';
    if (force || !S.st) render();
    var tz = -new Date().getTimezoneOffset();
    var res = await Promise.all([api('affStatus', { tz: tz }, 30000), api('affDaily', { tz: tz, days: 90 }, 30000)]);
    S.loading = false;
    if (!S.token) return;
    if (!res[0] || res[0].ok === false) { S.err = t('errLoad'); render(); return; }
    S.st = res[0]; S.dy = res[1] && res[1].ok ? res[1] : null; S.at = Date.now();
    render();
  }

  /* ---------- langue / thème ---------- */
  function pickLang() {
    var q = /[?&]lang=([a-z]{2})/.exec(location.search); var l = q ? q[1] : ls('pt_lang');
    if (!l) { var n = (navigator.language || 'fr').slice(0, 2).toLowerCase(); l = n; }
    if (LANGS.indexOf(l) < 0 || !I[l]) l = I.fr ? 'fr' : 'en';
    setLang(l, true);
  }
  function setLang(l, silent) {
    if (!I[l]) l = 'fr'; S.lang = l; ls('pt_lang', l);
    document.documentElement.lang = l; document.documentElement.dir = (I[l] && I[l].dir) || 'ltr';
    document.title = 'OROLADO ' + t('brandSub');
    if (!silent) render();
  }
  function langSelect(cls) {
    var h = '<select class="sel ' + (cls || '') + '" data-act="lang" aria-label="' + esc(t('lang')) + '">';
    LANGS.forEach(function (l) { if (I[l]) h += '<option value="' + l + '"' + (l === S.lang ? ' selected' : '') + '>' + esc(I[l].langName || l) + '</option>'; });
    return h + '</select>';
  }
  function theme() { return document.documentElement.getAttribute('data-theme') || 'dark'; }
  function toggleTheme() { var n = theme() === 'dark' ? 'light' : 'dark'; document.documentElement.setAttribute('data-theme', n); ls('pt_theme', n); var m = document.querySelector('meta[name=theme-color]'); if (m) m.content = n === 'dark' ? '#0E0D0A' : '#F4F2EC'; render(); }

  /* ---------- connexion ---------- */
  function viewLogin() {
    return '<div class="login">' +
      '<section class="login-hero"><div class="login-brand"><img src="/icons/icon-192.png" alt="" width="56" height="56"><div><b>OROLADO</b><small>' + esc(t('brandSub')) + '</small></div></div>' +
      '<h1>' + esc(t('loginSub')) + '</h1>' +
      '<div class="feats">' + [['heroA', 'heroAs'], ['heroB', 'heroBs'], ['heroC', 'heroCs'], ['heroD', 'heroDs']].map(function (f) { return '<div class="feat"><b>' + esc(t(f[0])) + '</b><span>' + esc(t(f[1])) + '</span></div>'; }).join('') + '</div></section>' +
      '<section class="login-side"><div class="login-top">' + langSelect() + '<button class="icon-btn" data-act="theme" aria-label="' + esc(t('theme')) + '">' + svg(theme() === 'dark' ? 'sun' : 'moon') + '</button></div>' +
      '<form class="login-box" id="loginForm" autocomplete="on"><h2>' + esc(t('loginTitle')) + '</h2><p class="sub">' + esc(t('loginSameAccount')) + '</p>' +
      '<label class="fld"><span>' + esc(t('email')) + '</span><input class="inp" id="lgMail" type="email" autocomplete="username" required inputmode="email"></label>' +
      '<label class="fld"><span>' + esc(t('password')) + '</span><input class="inp" id="lgPass" type="password" autocomplete="current-password" required></label>' +
      '<div class="msg" id="lgMsg"></div><button class="btn btn-gold btn-block" id="lgBtn" type="submit">' + esc(t('loginBtn')) + '</button>' +
      '<div class="login-links"><a href="' + SITE + '/?connexion=1" target="_blank" rel="noopener">' + esc(t('forgot')) + '</a><span>' + esc(t('noAccount')) + ' <a href="' + SITE + '/?inscription=1" target="_blank" rel="noopener">' + esc(t('createAccount')) + '</a></span></div>' +
      '</form></section></div>';
  }
  async function doLogin(e) {
    e.preventDefault();
    var m = document.getElementById('lgMail').value.trim(), p = document.getElementById('lgPass').value, msg = document.getElementById('lgMsg'), b = document.getElementById('lgBtn');
    if (!m || !p) return;
    b.disabled = true; b.textContent = t('loginWait'); msg.textContent = '';
    var j = await api('login', { email: m, password: p }, 25000);
    b.disabled = false; b.textContent = t('loginBtn');
    if (!j) { msg.textContent = t('netErr'); return; }
    if (!j.ok || !j.token) { msg.textContent = (j.reason && S.lang === 'fr') ? j.reason : t('loginErr'); return; }
    S.token = j.token; S.user = j.user || null; ls('pt_token', j.token); ls('pt_out', null); ls('pt_user', JSON.stringify(S.user || {}));
    S.st = null; S.dy = null; go('dash'); load(true);
  }
  function logout(expired) {
    S.token = ''; S.user = null; S.st = null; S.dy = null; ls('pt_token', null); ls('pt_user', null); if (!expired) ls('pt_out', '1');
    render(); if (expired) setTimeout(function () { var m = document.getElementById('lgMsg'); if (m) m.textContent = t('sessionOut'); }, 30);
  }

  /* ---------- coquille ---------- */
  var NAV = [['dash', 'nDash'], ['links', 'nLinks'], ['codes', 'nCodes'], ['promo', 'nPromo'], ['stats', 'nStats'], ['players', 'nPlayers'], ['pay', 'nPay']];
  var NAV2 = [['faq', 'nFaq'], ['contact', 'nContact'], ['terms', 'nTerms']];
  function go(p) { if (location.hash !== '#' + p) history.replaceState(null, '', '#' + p); S.page = p; closeDrawer(); render(); window.scrollTo(0, 0); }
  function closeDrawer() { var s = document.querySelector('.side'), b = document.querySelector('.drawer-bg'); if (s) s.classList.remove('on'); if (b) b.classList.remove('on'); }
  function rev() { return (S.st && S.st.rev) || {}; }
  function shell(inner) {
    var name = (S.user && (S.user.name || S.user.displayName || (S.user.email || '').split('@')[0])) || '';
    var navH = NAV.map(function (n) { return '<button class="nav-i' + (S.page === n[0] ? ' on' : '') + '" data-go="' + n[0] + '">' + svg(n[0]) + '<span class="ell">' + esc(t(n[1])) + '</span></button>'; }).join('') +
      '<div class="nav-sep"></div>' + NAV2.map(function (n) { return '<button class="nav-i' + (S.page === n[0] ? ' on' : '') + '" data-go="' + n[0] + '">' + svg(n[0]) + '<span class="ell">' + esc(t(n[1])) + '</span></button>'; }).join('') +
      '<div class="nav-sep"></div><button class="nav-i" data-act="logout">' + svg('out') + '<span class="ell">' + esc(t('logout')) + '</span></button>';
    var title = (NAV.concat(NAV2).filter(function (n) { return n[0] === S.page; })[0] || ['', 'nDash'])[1];
    var bn = [['menu', 'nMenu', 'menu'], ['dash', 'nDashS', 'dash'], ['links', 'nLinks', 'links'], ['stats', 'nStats', 'stats'], ['pay', 'nPayS', 'pay']]; // libellés courts (barre du bas)
    return '<div class="shell">' +
      '<aside class="side"><div class="side-head"><img src="/icons/icon-192.png" alt="" width="38" height="38"><div class="brand">ORO<span>LADO</span><small>' + esc(t('brandSub')) + '</small></div></div>' +
      '<nav class="side-nav">' + navH + '</nav><div class="side-foot">' + langSelect() + '<button class="icon-btn" data-act="theme" aria-label="' + esc(t('theme')) + '">' + svg(theme() === 'dark' ? 'sun' : 'moon') + '</button>' + (name ? '<span class="ell" style="font-size:.8rem;color:var(--muted)">' + esc(name) + '</span>' : '') + '</div></aside>' +
      '<div class="drawer-bg" data-act="close"></div>' +
      '<header class="top"><div class="top-brand"><img src="/icons/icon-192.png" alt="" width="34" height="34"><div class="brand">ORO<span>LADO</span><small>' + esc(t('brandSub')) + '</small></div></div>' +
      '<div class="top-title ell">' + esc(t(title)) + '</div>' +
      '<div class="top-kpi"><div><small>' + esc(t('revShare')) + '</small><b>' + esc(String((rev().pct || (S.st && S.st.pct) || 60))) + ' %</b></div><div><small>' + esc(t('balance')) + '</small><b class="g num">' + money(rev().paid != null ? rev().paid : (S.st ? S.st.earned : 0)) + '</b></div></div></header>' +
      '<main class="main">' + inner + '</main>' +
      '<nav class="bnav">' + bn.map(function (n) { return '<button class="' + (S.page === n[0] ? 'on' : '') + '" ' + (n[0] === 'menu' ? 'data-act="menu"' : 'data-go="' + n[0] + '"') + '>' + svg(n[2]) + '<span>' + esc(t(n[1])) + '</span></button>'; }).join('') + '</nav>' +
      '</div>';
  }

  /* ---------- chiffres ---------- */
  function sumRows(n) {
    var o = { clicks: 0, reg: 0, ftd: 0, depN: 0, dep: 0, income: 0 };
    if (!S.dy) return o;
    if (n === 'all') return S.dy.all;
    S.dy.rows.slice(0, n).forEach(function (r) { for (var k in o) o[k] += Number(r[k]) || 0; });
    return o;
  }
  function perN() { return { day: 1, week: 7, month: 30, all: 'all' }[S.per]; }
  function myLink() { var c = (S.st && (S.st.code || (S.st.codes && S.st.codes['default']))) || ''; return c ? SITE + '/r/' + c : SITE; }
  function chartBars(rows, keys, cls, money_) {
    var W = 720, H = 190, pad = 22, n = rows.length; if (!n) return '';
    var max = 0; rows.forEach(function (r) { keys.forEach(function (k) { max = Math.max(max, Number(r[k]) || 0); }); });
    if (max <= 0) max = 1;
    var bw = (W - pad) / n, g = '<line class="axis" x1="' + pad + '" y1="' + (H - 18) + '" x2="' + W + '" y2="' + (H - 18) + '"/>';
    rows.forEach(function (r, i) {
      keys.forEach(function (k, j) {
        var v = Number(r[k]) || 0, h = Math.max(v > 0 ? 2 : 0, (H - 30) * v / max), w = Math.max(2, bw / keys.length - 2);
        var x = pad + i * bw + j * (bw / keys.length) + 1;
        g += '<rect class="' + cls[j] + '" x="' + x.toFixed(1) + '" y="' + (H - 18 - h).toFixed(1) + '" width="' + w.toFixed(1) + '" height="' + h.toFixed(1) + '" rx="2"><title>' + esc(dayLabel(r.d)) + ' ' + (money_ ? money(v) : int(v)) + '</title></rect>';
      });
      if (i % Math.ceil(n / 6) === 0) g += '<text x="' + (pad + i * bw).toFixed(1) + '" y="' + (H - 4) + '">' + esc(r.d.slice(8, 10) + '/' + r.d.slice(5, 7)) + '</text>';
    });
    g += '<text x="0" y="10">' + esc(money_ ? money(max) : int(max)) + '</text>';
    return '<svg class="chart" viewBox="0 0 ' + W + ' ' + H + '" preserveAspectRatio="none">' + g + '</svg>';
  }

  /* ---------- pages ---------- */
  function pageDash() {
    var st = S.st, r = rev(), s = sumRows(perN()), name = (S.user && (S.user.name || S.user.displayName)) || '';
    var segs = [['day', 'pDay'], ['week', 'pWeek'], ['month', 'pMonth'], ['all', 'pAll']];
    var h = '<div class="page-h"><div><h1>' + esc(name ? t('hello', { name: name.split(' ')[0] }) : t('nDash')) + '</h1><p>' + esc(t('dashSub')) + '</p></div>' +
      '<div class="seg">' + segs.map(function (x) { return '<button data-per="' + x[0] + '" class="' + (S.per === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div></div>';
    h += '<div class="income"><small>' + esc(t('income')) + '</small><b class="num">' + money(s.income) + '</b><span>' + esc(t('incomeSub')) + '</span>' +
      '<div class="inc-side"><small>' + esc(t('pending')) + '</small><b class="num">' + money(r.pending || 0) + '</b><span>' + esc(t('pendingSub')) + '</span></div></div>';
    var k = [
      ['clicks', int(s.clicks)], ['regs', int(s.reg)], ['ftd', int(s.ftd)], ['avgIncome', money(s.ftd ? s.income / s.ftd : 0)],
      ['depN', int(s.depN)], ['depSum', money(s.dep)], ['click2reg', pct(s.reg, s.clicks)], ['reg2dep', pct(s.ftd, s.reg)]
    ];
    h += '<div class="grid g4 mt">' + k.map(function (x, i) { return '<div class="kpi' + (i === 3 ? ' gold' : '') + '"><small>' + esc(t(x[0])) + '</small><b class="num">' + x[1] + '</b></div>'; }).join('') + '</div>';
    h += '<div class="grid g4 mt">' + [['staked', money(r.staked || 0)], ['active', int(r.active || st.played || 0)], ['online', int(st.online || 0)], ['act7', int(st.act7 || 0)]].map(function (x) { return '<div class="kpi"><small>' + esc(t(x[0])) + '</small><b class="num">' + x[1] + '</b></div>'; }).join('') + '</div>';
    if (S.dy) {
      var rows30 = S.dy.rows.slice(0, 30).reverse();
      h += '<div class="grid g2 mt"><div class="card"><h3>' + esc(t('chartIncome')) + '</h3>' + chartBars(rows30, ['income'], ['bar'], true) + '</div>' +
        '<div class="card"><h3>' + esc(t('chartRegs')) + '</h3>' + chartBars(rows30, ['reg', 'ftd'], ['bar', 'bar2'], false) +
        '<div class="legend"><span><i style="background:var(--gold)"></i>' + esc(t('regs')) + '</span><span><i style="background:var(--blue)"></i>' + esc(t('ftd')) + '</span></div></div></div>';
    }
    h += '<div class="grid g2 mt"><div class="card"><h3>' + esc(t('yourLink')) + '</h3><div class="linkbox mt"><code>' + esc(myLink().replace('https://', '')) + '</code><button class="btn btn-gold btn-sm" data-copy="' + esc(myLink()) + '">' + svg('copy') + esc(t('copy')) + '</button><button class="btn btn-ghost btn-sm" data-share="' + esc(myLink()) + '" aria-label="' + esc(t('share')) + '">' + svg('share') + '</button></div>' +
      '<p class="note">' + esc(t('codesSub')) + '</p></div>' +
      '<div class="card"><h3>' + esc(t('quickStart')) + '</h3><ol class="steps mt"><li>' + esc(t('qs1')) + '</li><li>' + esc(t('qs2')) + '</li><li>' + esc(t('qs3')) + '</li><li>' + esc(t('qs4')) + '</li></ol></div></div>';
    h += '<p class="note">' + esc(t('clicksNote')) + (S.at ? ' ' + esc(t('updated', { t: new Date(S.at).toLocaleTimeString(loc(), { hour: '2-digit', minute: '2-digit' }) })) : '') + ' <button class="btn btn-ghost btn-sm" data-act="refresh" style="height:28px">' + svg('refresh') + '</button></p>';
    return h;
  }
  function pageLinks() {
    var code = (S.st && S.st.code) || '', main = myLink();
    var h = '<div class="page-h"><div><h1>' + esc(t('linksTitle')) + '</h1><p>' + esc(t('linksSub')) + '</p></div></div>';
    h += '<div class="card"><h3>' + esc(t('mainLink')) + '</h3><div class="linkbox mt"><code>' + esc(main.replace('https://', '')) + '</code><button class="btn btn-gold btn-sm" data-copy="' + esc(main) + '">' + svg('copy') + esc(t('copy')) + '</button><button class="btn btn-ghost btn-sm" data-share="' + esc(main) + '" aria-label="' + esc(t('share')) + '">' + svg('share') + '</button></div></div>';
    h += '<div class="grid g2 mt"><div class="card"><h3>' + esc(t('langLinks')) + '</h3><p class="sub">' + esc(t('langLinksSub')) + '</p><div class="lang-links mt">' +
      LANGS.map(function (l) { var u = SITE + (l === 'fr' ? '/' : '/' + l + '/') + '?ref=' + code; return '<div class="ll"><b>' + l + '</b><span>' + esc(u.replace('https://', '')) + '</span><button class="btn btn-ghost btn-sm" data-copy="' + esc(u) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button></div>'; }).join('') + '</div></div>' +
      '<div class="card"><h3>' + esc(t('qrTitle')) + '</h3><p class="sub">' + esc(t('qrSub')) + '</p><div class="qr" id="qrBox"></div><button class="btn btn-ghost" data-act="qrdl">' + svg('dl') + esc(t('qrDl')) + '</button></div></div>';
    h += '<div class="tip mt"><div><b>' + esc(t('linkTip')) + '</b><br>' + esc(t('linkTipText')) + '</div></div>';
    return h;
  }
  function afterLinks() {
    var box = document.getElementById('qrBox'); if (!box) return;
    var draw = function () { if (!window.QRCode) return false; box.innerHTML = ''; new window.QRCode(box, { text: myLink(), width: 360, height: 360, correctLevel: window.QRCode.CorrectLevel.M }); return true; };
    if (!draw()) { var n = 0, iv = setInterval(function () { if (draw() || ++n > 40) clearInterval(iv); }, 150); }
  }
  function pageCodes() {
    var c = (S.st && S.st.codes) || {}, def = c['default'] || (S.st && S.st.code) || '', list = c.custom || [], max = c.max || 5;
    var h = '<div class="page-h"><div><h1>' + esc(t('codesTitle')) + '</h1><p>' + esc(t('codesSub')) + '</p></div></div>';
    h += '<div class="grid g2"><div class="card"><h3>' + esc(t('defCode')) + '</h3><div class="code-row"><span class="code-tag">' + esc(def) + '</span><span class="ell">' + esc((SITE + '/r/' + def).replace('https://', '')) + '</span><button class="btn btn-ghost btn-sm" data-copy="' + esc(def) + '">' + svg('copy') + '</button></div>' +
      '<h3 class="mt2">' + esc(t('newCode')) + '</h3><p class="sub">' + esc(t('codeRules', { max: max })) + '</p><form class="form-row mt" id="codeForm"><input class="inp" id="codeIn" maxlength="16" placeholder="' + esc(t('codePh')) + '" autocomplete="off" autocapitalize="characters"><button class="btn btn-gold" type="submit">' + esc(t('create')) + '</button></form><div class="msg" id="codeMsg"></div></div>' +
      '<div class="card"><h3>' + esc(t('myCodes')) + ' <span class="badge">' + list.length + ' / ' + max + '</span></h3>' +
      (list.length ? list.map(function (x) { var u = SITE + '/r/' + x; return '<div class="code-row"><span class="code-tag">' + esc(x) + '</span><span class="ell">' + esc(u.replace('https://', '')) + '</span><button class="btn btn-ghost btn-sm" data-copy="' + esc(u) + '" aria-label="' + esc(t('copy')) + '">' + svg('copy') + '</button><button class="btn btn-ghost btn-sm" data-del="' + esc(x) + '" aria-label="' + esc(t('del')) + '">' + svg('trash') + '</button></div>'; }).join('') : '<p class="empty">' + esc(t('noCodes')) + '</p>') + '</div></div>';
    return h;
  }
  async function codeAction(action, code) {
    var msg = document.getElementById('codeMsg');
    var j = await api(action, { code: code });
    if (!j) { if (msg) msg.textContent = t('netErr'); return; }
    if (j.codes && S.st) S.st.codes = j.codes;
    if (j.ok === false) {
      var why = j.reason === 'max' ? t('codeMax', { max: (S.st.codes && S.st.codes.max) || 5 }) : (j.reason === 'taken' || j.reason === 'default' || j.reason === 'reserved') ? t('codeTaken') : j.reason === 'bad' ? t('codeBad') : t('codeErr');
      render(); var m2 = document.getElementById('codeMsg'); if (m2) m2.textContent = why; return;
    }
    render(); if (action === 'affCodeNew') { var m3 = document.getElementById('codeMsg'); if (m3) { m3.className = 'msg ok'; m3.textContent = '✓ ' + t('codeOk', { c: String(code).toUpperCase() }); } }
  }
  function pageProm() {
    var link = myLink();
    var bl = S.lang === 'fr' ? 'fr' : 'en'; // bannières en français ou en anglais
    var bans = [['banners/b1-' + bl + '.jpg', 'Casino 1200×630', ''], ['banners/b2-' + bl + '.jpg', 'Sport 1200×630', ''], ['banners/b3-' + bl + '.jpg', 'Trading 1200×630', ''], ['banners/b4-' + bl + '.jpg', 'Story 1080×1920', 'story'], ['/icons/og-card.png', 'Logo 1200×630', ''], ['/icons/og-logo-square.png', 'Logo 1200×1200', 'sq']];
    var h = '<div class="page-h"><div><h1>' + esc(t('promoTitle')) + '</h1><p>' + esc(t('promoSub')) + '</p></div></div>';
    h += '<div class="card"><h3>' + esc(t('banners')) + '</h3><div class="grid g3 mt">' + bans.map(function (b) { return '<div class="ban ' + b[2] + '" data-ban="' + esc(b[0]) + '"><img src="' + esc(b[0]) + '" alt="" loading="lazy" onerror="this.closest(\'.ban\').hidden=true"><div><span class="ell">' + esc(b[1]) + '</span><a class="btn btn-ghost btn-sm" href="' + esc(b[0]) + '" download>' + svg('dl') + esc(t('dl')) + '</a></div></div>'; }).join('') + '</div></div>';
    h += '<div class="card mt"><h3>' + esc(t('texts')) + '</h3><p class="sub">' + esc(t('textsSub')) + '</p><div class="grid g2 mt">' + [1, 2, 3, 4].map(function (i) { var full = t('tx' + i) + ' 👉 ' + link; return '<div class="txt"><h4>' + esc(t('tx' + i + 't')) + '</h4><p>' + esc(full) + '</p><div class="acts"><button class="btn btn-gold btn-sm" data-copy="' + esc(full) + '">' + svg('copy') + esc(t('copy')) + '</button><button class="btn btn-ghost btn-sm" data-share-t="' + esc(t('tx' + i)) + '" data-share="' + esc(link) + '">' + svg('share') + esc(t('share')) + '</button></div></div>'; }).join('') + '</div></div>';
    h += '<div class="card mt"><h3>' + esc(t('rules')) + '</h3><ul class="rules">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('rule' + i)) + '</li>'; }).join('') + '</ul></div>';
    return h;
  }
  function pageStats() {
    var segs = [[7, 'pWeek'], [30, 'pMonth'], [90, 'p90']];
    var h = '<div class="page-h"><div><h1>' + esc(t('statsTitle')) + '</h1><p>' + esc(t('statsSub')) + '</p></div><div class="seg">' + segs.map(function (x) { return '<button data-sd="' + x[0] + '" class="' + (S.sDays === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div></div>';
    if (!S.dy) return h + '<div class="err-box">' + esc(t('errLoad')) + '<br><button class="btn btn-ghost" data-act="refresh">' + esc(t('retry')) + '</button></div>';
    var rows = S.dy.rows.slice(0, S.sDays), p = sumRows(S.sDays), a = S.dy.all;
    var cols = ['clicks', 'regs', 'ftd', 'depN', 'depSum', 'income'];
    var cell = function (r) { return [int(r.clicks), int(r.reg), int(r.ftd), int(r.depN), money(r.dep), money(r.income)]; };
    var tr = function (lbl, r, cls) { return '<tr class="' + (cls || '') + '"><td>' + esc(lbl) + '</td>' + cell(r).map(function (v, i) { var z = !(Number(i === 4 ? r.dep : i === 5 ? r.income : [r.clicks, r.reg, r.ftd, r.depN][i]) > 0); return '<td class="' + (z ? 'z' : i === 5 ? 'gd' : '') + '">' + v + '</td>'; }).join('') + '</tr>'; };
    h += '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>' + esc(t('date')) + '</th>' + cols.map(function (c) { return '<th>' + esc(t(c)) + '</th>'; }).join('') + '</tr></thead><tbody>' +
      tr(t('allTime'), a, 'sum') + tr(t('periodRow'), p, 'sum') + rows.map(function (r, i) { return tr(i === 0 ? t('today') : i === 1 ? t('yesterday') : dayLabel(r.d), r); }).join('') + '</tbody></table></div>';
    h += '<div class="toolbar mt"><button class="btn btn-ghost" data-act="csv">' + svg('dl') + esc(t('csv')) + '</button></div><p class="note">' + esc(t('statsNote')) + ' ' + esc(t('clicksNote')) + '</p>';
    return h;
  }
  function csv() {
    if (!S.dy) return;
    var L = [[t('date'), t('clicks'), t('regs'), t('ftd'), t('depN'), t('depSum'), t('income')].join(';')];
    S.dy.rows.slice(0, S.sDays).forEach(function (r) { L.push([r.d, r.clicks, r.reg, r.ftd, r.depN, String(r.dep).replace('.', ','), String(r.income).replace('.', ',')].join(';')); });
    var blob = new Blob(['﻿' + L.join('\n')], { type: 'text/csv;charset=utf-8' }), a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = 'orolado-partenaires-' + new Date().toISOString().slice(0, 10) + '.csv'; document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }
  function plState(p) { var now = Date.now() / 1000; if (p.on) return 'on'; if (p.seen && now - p.seen < 7 * 86400) return 'act'; if (!(p.deposit > 0)) return 'new'; return 'idle'; }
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
    var h = '<div class="page-h"><div><h1>' + esc(t('playersTitle')) + ' <span class="badge">' + int(S.st ? S.st.friends : 0) + '</span></h1><p>' + esc(t('playersSub')) + '</p></div></div>';
    h += '<div class="toolbar"><input class="inp" id="plQ" placeholder="' + esc(t('search')) + '" value="' + esc(S.pq) + '" autocomplete="off"><div class="seg">' + fs.map(function (x) { return '<button data-pf="' + x[0] + '" class="' + (S.pf === x[0] ? 'on' : '') + '">' + esc(t(x[1])) + '</button>'; }).join('') + '</div></div>';
    if (!f.length) return h + '<div class="card empty">' + esc(t('noPlayers')) + '</div>';
    var stL = { on: ['stOnline', 'on'], act: ['stActive', 'act'], idle: ['stIdle', ''], 'new': ['stNew', ''] };
    h += '<div class="pl-list">' + f.slice(0, S.pShow).map(function (p) {
      var s = plState(p);
      return '<div class="pl"><div class="pid"><i class="dot ' + (s === 'on' ? 'on' : s === 'act' ? 'act' : '') + '"></i><div class="ell"><span class="ell">' + esc(p.id) + '</span><small>' + esc(t('joined')) + ' ' + esc(dstr(p.at)) + '</small></div></div>' +
        '<div><small>' + esc(t('deposited')) + '</small><div class="v num" style="text-align:inherit">' + money(p.deposit) + '</div></div>' +
        '<div class="hide-m"><small>' + esc(t('nDeps')) + '</small><div class="v num" style="text-align:inherit">' + int(p.n) + '</div></div>' +
        '<div class="hide-m"><small>' + esc(t('playStatus')) + '</small><span class="badge ' + stL[s][1] + '">' + esc(t(stL[s][0])) + '</span></div>' +
        '<div><small style="text-align:end">' + esc(t('earnedOn')) + '</small><div class="v g num">' + money(p.gift) + '</div></div></div>';
    }).join('') + '</div>';
    h += '<p class="note">' + esc(t('showing', { n: int(Math.min(S.pShow, f.length)) })) + '</p>' + (f.length > S.pShow ? '<button class="btn btn-ghost mt" data-act="more">' + esc(t('more')) + '</button>' : '');
    return h;
  }
  function pagePay() {
    var r = rev(), log = r.log || [], carry = Number(r.balance) < 0 ? -Number(r.balance) : 0;
    var h = '<div class="page-h"><div><h1>' + esc(t('payTitle')) + '</h1><p>' + esc(t('paySub')) + '</p></div><a class="btn btn-gold" href="' + SITE + '/?connexion=1" target="_blank" rel="noopener">' + svg('ext') + esc(t('withdrawBtn')) + '</a></div>';
    h += '<div class="grid g3"><div class="income"><small>' + esc(t('totalPaid')) + '</small><b class="num">' + money(r.paid || 0) + '</b><span>' + esc(t('revShare')) + ' ' + esc(String(r.pct || 60)) + ' %</span></div>' +
      '<div class="kpi"><small>' + esc(t('pendingPay')) + '</small><b class="num">' + money(r.pending || 0) + '</b><em>' + esc(t('pendingPaySub')) + '</em></div>' +
      '<div class="kpi"><small>' + esc(t('carry')) + '</small><b class="num">' + money(carry) + '</b><em>' + esc(t('carrySub')) + '</em></div></div>';
    h += '<div class="grid g2 mt"><div class="card"><h3>' + esc(t('lastPays')) + '</h3><div class="pay-log mt">' + (log.length ? log.map(function (l) { return '<div><span>' + esc(dstr(l.t, true)) + '</span><b class="num">+' + money(l.a) + '</b></div>'; }).join('') : '<p class="empty">' + esc(t('noPays')) + '</p>') + '</div></div>' +
      '<div class="card"><h3>' + esc(t('howPaid')) + '</h3><ol class="how">' + [1, 2, 3, 4].map(function (i) { return '<li>' + esc(t('hp' + i)) + '</li>'; }).join('') + '</ol></div></div>';
    return h;
  }
  function pageFaq() {
    return '<div class="page-h"><div><h1>' + esc(t('faqTitle')) + '</h1></div></div><div class="faq">' + [1, 2, 3, 4, 5, 6, 7, 8].map(function (i) { return '<details' + (i === 1 ? ' open' : '') + '><summary>' + esc(t('q' + i)) + '</summary><p>' + esc(t('a' + i)) + '</p></details>'; }).join('') + '</div>';
  }
  function pageContact() {
    return '<div class="page-h"><div><h1>' + esc(t('contactTitle')) + '</h1><p>' + esc(t('contactSub')) + '</p></div></div><div class="grid g2">' +
      '<div class="card"><h3>' + esc(t('cChat')) + '</h3><p class="sub">' + esc(t('cChatSub')) + '</p><a class="btn btn-gold mt" href="' + SITE + '/" target="_blank" rel="noopener">' + svg('ext') + esc(t('cOpen')) + '</a></div>' +
      '<div class="card"><h3>' + esc(t('cBig')) + '</h3><p class="sub">' + esc(t('cBigSub')) + '</p></div></div>';
  }
  function pageTerms() {
    return '<div class="page-h"><div><h1>' + esc(t('termsTitle')) + '</h1></div></div><div class="card terms">' + [1, 2, 3, 4, 5, 6, 7].map(function (i) { return '<h3>' + esc(t('t' + i + 't')) + '</h3><p>' + esc(t('t' + i)) + '</p>'; }).join('') + '</div>';
  }
  function pageOff() {
    return '<div class="card" style="max-width:560px;margin:30px auto;text-align:center"><img src="/icons/icon-192.png" alt="" width="72" height="72" style="margin:0 auto 10px"><h2>' + esc(t('offTitle')) + '</h2><p class="sub mt">' + esc(t('offText')) + '</p><a class="btn btn-gold mt" href="' + SITE + '/" target="_blank" rel="noopener">' + esc(t('cOpen')) + '</a></div>';
  }

  /* ---------- rendu ---------- */
  function render() {
    if (!S.token) { app.className = ''; app.innerHTML = viewLogin(); return; }
    var inner;
    if (!S.st) inner = S.err ? '<div class="err-box">' + esc(S.err) + '<br><button class="btn btn-ghost" data-act="refresh">' + esc(t('retry')) + '</button></div>' : '<div class="spin"></div>';
    else if (S.st.enabled === false) inner = pageOff();
    else inner = ({ dash: pageDash, links: pageLinks, codes: pageCodes, promo: pageProm, stats: pageStats, players: pagePlayers, pay: pagePay, faq: pageFaq, contact: pageContact, terms: pageTerms }[S.page] || pageDash)();
    app.className = ''; app.innerHTML = shell(inner);
    if (S.page === 'links' && S.st) afterLinks();
  }

  /* ---------- événements ---------- */
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-go],[data-act],[data-copy],[data-share],[data-per],[data-sd],[data-pf],[data-del]'); if (!el) return;
    if (el.hasAttribute('data-go')) { go(el.getAttribute('data-go')); return; }
    if (el.hasAttribute('data-per')) { S.per = el.getAttribute('data-per'); render(); return; }
    if (el.hasAttribute('data-sd')) { S.sDays = +el.getAttribute('data-sd'); render(); return; }
    if (el.hasAttribute('data-pf')) { S.pf = el.getAttribute('data-pf'); S.pShow = 60; render(); return; }
    if (el.hasAttribute('data-del')) { var c = el.getAttribute('data-del'); if (confirm(t('codeDelQ', { c: c }))) codeAction('affCodeDel', c); return; }
    if (el.hasAttribute('data-share')) { share(el.getAttribute('data-share-t') || '', el.getAttribute('data-share')); return; }
    if (el.hasAttribute('data-copy')) { copy(el.getAttribute('data-copy')); return; }
    var a = el.getAttribute('data-act');
    if (a === 'theme') toggleTheme();
    else if (a === 'logout') logout();
    else if (a === 'refresh') load(true);
    else if (a === 'csv') csv();
    else if (a === 'more') { S.pShow += 120; render(); }
    else if (a === 'menu') { document.querySelector('.side').classList.add('on'); document.querySelector('.drawer-bg').classList.add('on'); }
    else if (a === 'close') closeDrawer();
    else if (a === 'qrdl') { var im = document.querySelector('#qrBox img, #qrBox canvas'); if (!im) return; var href = im.tagName === 'CANVAS' ? im.toDataURL('image/png') : im.src; var dl = document.createElement('a'); dl.href = href; dl.download = 'orolado-qr.png'; document.body.appendChild(dl); dl.click(); dl.remove(); }
  });
  document.addEventListener('change', function (e) { if (e.target.matches('[data-act="lang"]')) setLang(e.target.value); });
  document.addEventListener('submit', function (e) {
    if (e.target.id === 'loginForm') doLogin(e);
    else if (e.target.id === 'codeForm') { e.preventDefault(); var v = document.getElementById('codeIn').value.toUpperCase().replace(/[^A-Z0-9]/g, ''); if (v.length < 4 || v.length > 16) { document.getElementById('codeMsg').textContent = t('codeBad'); return; } codeAction('affCodeNew', v); }
  });
  var qT = 0;
  document.addEventListener('input', function (e) { if (e.target.id === 'plQ') { clearTimeout(qT); var v = e.target.value; qT = setTimeout(function () { S.pq = v; S.pShow = 60; render(); var i = document.getElementById('plQ'); if (i) { i.focus(); i.setSelectionRange(v.length, v.length); } }, 250); } });
  window.addEventListener('hashchange', function () { var p = location.hash.slice(1); if (p && p !== S.page) { S.page = p; render(); } });
  document.addEventListener('visibilitychange', function () { if (!document.hidden && S.token && S.at && Date.now() - S.at > 5 * 60000) load(false); });

  /* ---------- démarrage ---------- */
  pickLang();
  S.token = ls('pt_token') || (ls('pt_out') ? '' : ls('oro_token')) || ''; // même site : déjà connecté sur OROLADO → déjà connecté ici (sauf après « Se déconnecter »)
  try { S.user = JSON.parse(ls('pt_user') || ls('oro_user') || 'null'); } catch (e) { S.user = null; }
  var h0 = location.hash.slice(1); if (h0) S.page = h0;
  render();
  if (S.token) load(true);
})();
