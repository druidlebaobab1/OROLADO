/* OROLADO Partenaires — STUDIO DE BANNIÈRES (2026-11-29, propriétaire : « une cinquantaine de bannières des jeux les plus
   joués, où le partenaire écrit son code et le télécharge »). Tout est dessiné dans le téléphone (canvas), rien n'est envoyé :
   18 visuels × 3 formats (carré 1080, Facebook 1200×628, story 1080×1920), avec le code tapé par le partenaire. */
(function () {
  'use strict';
  var G = [ // jeux dont le nom exact est connu (img/games/<clé>.webp, 512×512)
    ['champagne', 'Champagne Gold', 'c'], ['mines', 'Mines', 'c'], ['penalty', 'Penalty', 'a'], ['neontokyo', 'Neon Tokyo', 'c'],
    ['subwaydash', 'Subway Dash', 'a'], ['tokyodash', 'Tokyo Dash', 'a'], ['trenchdef', 'Trench Defense', 'a'], ['commando', 'Commando Run', 'a'],
    ['zombiesiege', 'Zombie Siege', 'a'], ['cashrain', 'Cash Rain', 'a'], ['crash', 'Sky Rush', 'c'], ['roulette', 'Roulette', 'c'],
    ['blackjack', 'Blackjack', 'c'], ['diamondrain', 'Diamond Rain', 'a'], ['goldrush2', 'Gold Rush West', 'a'], ['jetpack', 'Jet Pack', 'a']
  ];
  var LIST = [{ k: 'trading', shot: 'banners/shot-trading.jpg', t: 'trade' }, { k: 'sport', shot: 'banners/shot-sport.jpg', t: 'sport' }]
    .concat(G.map(function (g) { return { k: g[0], img: '/img/games/' + g[0] + '.webp', name: g[1], t: g[2] }; }));
  var FMT = { sq: [1080, 1080], fb: [1200, 628], st: [1080, 1920] };
  var cache = {};
  function img(src) {
    if (cache[src]) return cache[src];
    cache[src] = new Promise(function (res) { var i = new Image(); i.decoding = 'async'; i.onload = function () { res(i); }; i.onerror = function () { res(null); }; i.src = src; });
    return cache[src];
  }
  var fontsReady = null;
  function fonts() {
    if (fontsReady) return fontsReady;
    fontsReady = (document.fonts && document.fonts.load) ? Promise.all([document.fonts.load('800 60px "Plus Jakarta Sans"'), document.fonts.load('600 30px "Plus Jakarta Sans"')]).catch(function () {}) : Promise.resolve();
    return fontsReady;
  }
  var F = '"Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
  function rr(c, x, y, w, h, r) { c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
  function fit(c, txt, max, size, weight) { var s = size; c.font = weight + ' ' + s + 'px ' + F; while (s > 12 && c.measureText(txt).width > max) { s -= 2; c.font = weight + ' ' + s + 'px ' + F; } return s; }
  function wrap(c, txt, max) { var words = String(txt).split(' '), lines = [], cur = ''; words.forEach(function (w) { var t = cur ? cur + ' ' + w : w; if (c.measureText(t).width > max && cur) { lines.push(cur); cur = w; } else cur = t; }); if (cur) lines.push(cur); return lines; }
  function gold(c, x0, y0, x1, y1) { var g = c.createLinearGradient(x0, y0, x1, y1); g.addColorStop(0, '#FDE68A'); g.addColorStop(0.5, '#F59E0B'); g.addColorStop(1, '#D97706'); return g; }

  /* Dessine une bannière. T : textes déjà traduits { title, sub, code, cta, age }. Retour : promesse. */
  function draw(cv, item, fmt, code, T, scale) {
    var W = FMT[fmt][0], H = FMT[fmt][1]; scale = scale || 1;
    cv.width = Math.round(W * scale); cv.height = Math.round(H * scale);
    var c = cv.getContext('2d');
    return Promise.all([fonts(), img(item.shot || item.img), img('/icons/icon-192.png')]).then(function (r) {
      var art = r[1], logo = r[2];
      c.setTransform(scale, 0, 0, scale, 0, 0);
      // fond
      var bg = c.createRadialGradient(W * 0.75, H * 0.2, 10, W * 0.6, H * 0.4, Math.max(W, H)); bg.addColorStop(0, '#3D2908'); bg.addColorStop(0.55, '#120E07'); bg.addColorStop(1, '#070604');
      c.fillStyle = bg; c.fillRect(0, 0, W, H);
      var land = fmt === 'fb', story = fmt === 'st', side = fmt === 'sq' && !!item.shot; // carré + capture : téléphone à droite, texte à gauche
      // visuel
      var ax, ay, aw, ah;
      if (item.shot) { // capture d'écran dans un téléphone
        ah = land ? H * 0.9 : story ? H * 0.5 : H * 0.84; aw = ah * 860 / 1760;
        ax = land ? W - aw - 90 : side ? W - aw - 70 : (W - aw) / 2; ay = land ? H * 0.05 : story ? 110 : H * 0.08;
        c.save(); c.translate(ax + aw / 2, ay + ah / 2); c.rotate(land || side ? 0.05 : 0); c.translate(-aw / 2, -ah / 2);
        c.shadowColor = 'rgba(0,0,0,.6)'; c.shadowBlur = 50; rr(c, -10, -10, aw + 20, ah + 20, 46); c.fillStyle = '#2A2418'; c.fill(); c.shadowBlur = 0;
        rr(c, 0, 0, aw, ah, 38); c.save(); c.clip(); if (art) c.drawImage(art, 0, 0, aw, ah); c.restore(); c.restore();
      } else {
        if (land) { ah = H; aw = H; ax = W - aw; ay = 0; } else if (story) { aw = W; ah = W; ax = 0; ay = 0; } else { aw = W; ah = H * 0.62; ax = 0; ay = 0; }
        if (art) { var s = Math.max(aw / art.width, ah / art.height); var dw = art.width * s, dh = art.height * s; c.save(); c.beginPath(); c.rect(ax, ay, aw, ah); c.clip(); c.drawImage(art, ax + (aw - dw) / 2, ay + (ah - dh) / 2, dw, dh); c.restore(); }
        var fd = land ? c.createLinearGradient(ax, 0, ax + aw * 0.55, 0) : c.createLinearGradient(0, ay + ah * 0.45, 0, ay + ah);
        fd.addColorStop(0, land ? 'rgba(10,8,5,1)' : 'rgba(10,8,5,0)'); fd.addColorStop(1, land ? 'rgba(10,8,5,0)' : 'rgba(10,8,5,1)');
        c.fillStyle = fd; c.fillRect(ax, ay, aw, ah);
      }
      // texte
      var px = land ? 64 : 70, maxW = land ? W * 0.5 : side ? W * 0.45 : W - 140, y;
      var sq = !land && !story;
      if (land) y = 64; else if (story) y = item.shot ? 110 + H * 0.5 + 80 : W * 0.92; else y = side ? H * 0.2 : H * 0.47;
      // logo + nom
      var lg = land ? 60 : story ? 92 : 60;
      if (logo) c.drawImage(logo, px, y, lg, lg);
      c.fillStyle = '#FFFFFF'; c.font = '800 ' + Math.round(lg * 0.52) + 'px ' + F; c.textBaseline = 'middle';
      c.fillText('ORO', px + lg + 14, y + lg / 2); var ow = c.measureText('ORO').width; c.fillStyle = '#F59E0B'; c.fillText('LADO', px + lg + 14 + ow, y + lg / 2);
      y += lg + (land ? 22 : sq ? 20 : 30);
      c.textBaseline = 'top';
      var ts = fit(c, T.title, maxW, land ? 60 : story ? 104 : 72, 800); c.fillStyle = gold(c, px, y, px + maxW, y + ts); c.fillText(T.title, px, y); y += ts * 1.12;
      c.font = '600 ' + (land ? 26 : story ? 42 : 32) + 'px ' + F; c.fillStyle = '#E7DCC5';
      var lines = wrap(c, T.sub, maxW).slice(0, sq && !side ? 1 : 2); lines.forEach(function (l) { c.fillText(l, px, y); y += (land ? 26 : story ? 42 : 32) * 1.25; });
      y += land ? 12 : sq ? 16 : 24;
      // code promo
      var cs = land ? 52 : story ? 96 : 60, lab = land ? 18 : story ? 32 : 22;
      c.font = '800 ' + cs + 'px ' + F; var cw = Math.min(maxW, Math.max(c.measureText(code).width + (land ? 60 : 90), land ? 300 : 420));
      var ch = cs + lab + (land ? 36 : sq ? 46 : 60);
      rr(c, px, y, cw, ch, land ? 18 : 26); c.fillStyle = 'rgba(245,158,11,.10)'; c.fill(); c.lineWidth = land ? 3 : 5; c.setLineDash([land ? 12 : 18, land ? 8 : 12]); c.strokeStyle = '#F59E0B'; c.stroke(); c.setLineDash([]);
      c.fillStyle = '#E7DCC5'; c.font = '700 ' + lab + 'px ' + F; c.fillText(T.code.toUpperCase(), px + (land ? 24 : 36), y + (land ? 14 : 22));
      fit(c, code, cw - (land ? 48 : 72), cs, 800); c.fillStyle = '#FFFFFF'; c.fillText(code, px + (land ? 24 : 36), y + lab + (land ? 22 : 34));
      y += ch + (land ? 16 : sq ? 20 : 30);
      // bouton
      c.font = '800 ' + (land ? 24 : story ? 40 : 30) + 'px ' + F; var bt = T.cta, bw = Math.min(maxW, c.measureText(bt).width + (land ? 50 : 80)), bh = land ? 52 : story ? 92 : 62;
      if (y + bh < H - 20) { rr(c, px, y, bw, bh, bh / 2); c.fillStyle = gold(c, px, y, px + bw, y + bh); c.fill(); c.fillStyle = '#1A1206'; c.textBaseline = 'middle'; fit(c, bt, bw - (land ? 30 : 50), land ? 24 : story ? 40 : 30, 800); c.fillText(bt, px + (land ? 25 : 40), y + bh / 2); }
      // 18+
      var ar = land ? 22 : 30; c.textBaseline = 'middle'; c.lineWidth = 3; c.strokeStyle = 'rgba(231,220,197,.7)'; c.beginPath(); c.arc(W - ar - 24, H - ar - 24, ar, 0, Math.PI * 2); c.stroke();
      c.fillStyle = 'rgba(231,220,197,.85)'; c.font = '800 ' + Math.round(ar * 0.62) + 'px ' + F; var at = T.age || '18+'; c.fillText(at, W - ar - 24 - c.measureText(at).width / 2, H - ar - 24);
      c.setTransform(1, 0, 0, 1, 0, 0);
      return cv;
    });
  }
  window.PTBanners = { list: LIST, formats: FMT, draw: draw };
})();
