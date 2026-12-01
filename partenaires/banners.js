/* OROLADO Partenaires — STUDIO DE BANNIÈRES, refait le 2026-12-01 (propriétaire : « catégories, beaucoup plus de jeux populaires,
   rien de coupé, le code bien centré, des phrases complètes, en blanc et orange »). Tout est dessiné dans le téléphone (canvas) :
   chaque bannière existe en 3 formats (carré 1080, paysage 1200×628, vertical 1080×1920), avec le code choisi par le partenaire
   parmi SES codes. Les images des jeux sont montrées EN ENTIER (jamais recadrées), les textes passent à la ligne et rapetissent
   au lieu d'être coupés, et le code rapetisse pour tenir au centre de son cadre. */
(function () {
  'use strict';
  var IMG = function (k) { return '/img/games/' + k + '.webp'; };
  var SHOT = function (k) { return 'banners/shot-' + k + '.jpg'; };
  // [clé, nom, catégorie]
  var CASINO = [['champagne', 'Champagne Gold'], ['mines', 'Mines'], ['roulette', 'Roulette'], ['blackjack', 'Blackjack'], ['crash', 'Sky Rush'], ['neontokyo', 'Neon Tokyo'],
    ['baccarat', 'Baccara'], ['dragon', 'Dragon Tigre'], ['wheel', 'Roue de la fortune'], ['slots', 'Machine à sous'], ['coin', 'Pile ou face'], ['tower', 'La Tour'],
    ['scarab', 'Scarab Sun'], ['kraken', 'Kraken Deep'], ['koi', 'Koi Fortune'], ['viking', 'Viking Raid'], ['rubymine', 'Ruby Mine'], ['medusa', 'Medusa'],
    ['samurai', 'Samurai'], ['mermaid', 'Mermaid Lagoon'], ['holdem', 'Casino Hold’em'], ['craps', 'Craps'], ['moneywheel', 'Money Wheel'], ['baccaratlive', 'Baccara Live'],
    ['dtlive', 'Dragon Tigre Live'], ['hilo', 'Hi-Lo'], ['balloon', 'Ballon'], ['apple', 'Verger'], ['scratch', 'Grattage'], ['lotto', 'Loto'], ['andar', 'Andar Bahar']];
  var ACTION = [['chicken', 'Chicken Road'], ['trenchdef', 'Trench Defense'], ['zombiesiege', 'Zombie Siege'], ['subwaydash', 'Subway Dash'], ['tokyodash', 'Tokyo Dash'],
    ['jetpack', 'Jet Pack'], ['cashrain', 'Cash Rain'], ['diamondrain', 'Diamond Rain'], ['goldrush2', 'Gold Rush West'], ['hamster', 'Hamster Run'], ['spacerun', 'Space Runner'],
    ['knifehit', 'Star Blades'], ['basket', 'Basket Shot'], ['archer', 'Star Archer'], ['slicer', 'Fruit Slicer'], ['highway', 'Highway Rush'], ['jungledash', 'Jungle Dash'],
    ['metrodash', 'Metro Dash'], ['airstrike', 'Air Strike'], ['sniper', 'Sniper'], ['tankbattle', 'Tank Battle'], ['dogfight', 'Dogfight'], ['commando', 'Commando Run'], ['gunship', 'Gunship']];
  var LIST = [
    // inscription : textes tournés vers l'inscription avec le code
    { k: 'reg1', c: 'reg', t: 'bnR1', s: 'bnR1s', grid: ['champagne', 'crash', 'roulette', 'mines'] },
    { k: 'reg2', c: 'reg', t: 'bnR2', s: 'bnR2s', grid: ['neontokyo', 'chicken', 'blackjack', 'trenchdef', 'koi', 'subwaydash', 'baccarat', 'jetpack', 'scarab'] },
    { k: 'reg3', c: 'reg', t: 'bnR3', s: 'bnR3s', shot: SHOT('casino') },
    { k: 'reg4', c: 'reg', t: 'bnR4', s: 'bnR4s', shot: SHOT('trading') },
    { k: 'reg5', c: 'reg', t: 'bnR1', s: 'bnR2s', shot: SHOT('sport') },
    { k: 'reg6', c: 'reg', t: 'bnR1', s: 'bnR1s', grid: ['zombiesiege', 'goldrush2', 'medusa', 'viking'] },
    { k: 'reg7', c: 'reg', t: 'bnR2', s: 'bnR3s', grid: ['trenchdef', 'chicken', 'moneywheel', 'lotto'] },
    { k: 'reg8', c: 'reg', t: 'bnR4', s: 'bnR1s', grid: ['penalty', 'football', 'roulette', 'crash'] },
    { k: 'trading', c: 'trade', t: 'bnTrade', s: 'bnTradeS', shot: SHOT('trading') },
    { k: 'trading2', c: 'trade', t: 'bnTrade', s: 'bnR4s', shot: SHOT('trading') },
    { k: 'trading3', c: 'trade', t: 'bnR1', s: 'bnTradeS', shot: SHOT('trading') },
    { k: 'trading4', c: 'trade', t: 'bnR3', s: 'bnR3s', shot: SHOT('trading') },
    { k: 'sport', c: 'sport', t: 'bnSport', s: 'bnSportS', shot: SHOT('sport') },
    { k: 'penalty', c: 'sport', name: 'Penalty', s: 'bnGameS', img: IMG('penalty') },
    { k: 'football', c: 'sport', name: 'Football', s: 'bnGameS', img: IMG('football') },
    { k: 'sport2', c: 'sport', t: 'bnR1', s: 'bnSportS', shot: SHOT('sport') },
    { k: 'virtual', c: 'virt', t: 'bnVirt', s: 'bnVirtS', shot: SHOT('virtual') },
    { k: 'footmatch', c: 'virt', t: 'bnVirt', s: 'bnVirtS', img: IMG('footmatchlive') },
    { k: 'virtual2', c: 'virt', t: 'bnR1', s: 'bnVirtS', shot: SHOT('virtual') },
    { k: 'virtual3', c: 'virt', t: 'bnVirt', s: 'bnR3s', shot: SHOT('virtual') },
    { k: 'casino', c: 'casino', t: 'bnCasinoT', s: 'bnCasinoTs', shot: SHOT('casino') }
  ].concat(CASINO.map(function (g) { return { k: g[0], c: 'casino', name: g[1], s: 'bnGameS', img: IMG(g[0]) }; }))
   .concat(ACTION.map(function (g) { return { k: g[0], c: 'action', name: g[1], s: 'bnActionS', img: IMG(g[0]) }; }));
  var CATS = [['reg', 'bnCatReg'], ['trade', 'bnCatTrade'], ['casino', 'bnCatCasino'], ['sport', 'bnCatSport'], ['virt', 'bnCatVirt'], ['action', 'bnCatAction']];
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
    fontsReady = (document.fonts && document.fonts.load) ? Promise.all([document.fonts.load('800 60px "Plus Jakarta Sans"'), document.fonts.load('600 30px "Plus Jakarta Sans"'), document.fonts.load('700 30px "Plus Jakarta Sans"')]).catch(function () {}) : Promise.resolve();
    return fontsReady;
  }
  var F = '"Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", sans-serif';
  var INK = '#1A1206', SUB = '#5B5140', OR = '#F59E0B', OR2 = '#D97706';
  function rr(c, x, y, w, h, r) { c.beginPath(); c.moveTo(x + r, y); c.arcTo(x + w, y, x + w, y + h, r); c.arcTo(x + w, y + h, x, y + h, r); c.arcTo(x, y + h, x, y, r); c.arcTo(x, y, x + w, y, r); c.closePath(); }
  function wrap(c, txt, max) {
    var words = String(txt).split(/\s+/), lines = [], cur = '';
    words.forEach(function (w) { var tt = cur ? cur + ' ' + w : w; if (c.measureText(tt).width > max && cur) { lines.push(cur); cur = w; } else cur = tt; });
    if (cur) lines.push(cur);
    // langues sans espaces (chinois) : coupe au caractère si une ligne dépasse encore
    var out = [];
    lines.forEach(function (l) { if (c.measureText(l).width <= max) { out.push(l); return; } var s = ''; Array.from(l).forEach(function (ch) { if (c.measureText(s + ch).width > max && s) { out.push(s); s = ch; } else s += ch; }); if (s) out.push(s); });
    return out;
  }
  /* Texte sur au plus maxL lignes : la taille baisse jusqu'à ce que TOUT tienne (jamais coupé). */
  function fitLines(c, txt, maxW, maxL, size, min, weight) {
    var s = size, lines;
    for (;;) { c.font = weight + ' ' + s + 'px ' + F; lines = wrap(c, txt, maxW); if ((lines.length <= maxL && lines.every(function (l) { return c.measureText(l).width <= maxW; })) || s <= min) break; s -= 2; }
    return { s: s, lines: lines };
  }
  function fitOne(c, txt, maxW, size, min, weight) { var s = size; c.font = weight + ' ' + s + 'px ' + F; while (s > min && c.measureText(txt).width > maxW) { s -= 1; c.font = weight + ' ' + s + 'px ' + F; } return s; }
  function gold(c, x0, y0, x1, y1) { var g = c.createLinearGradient(x0, y0, x1, y1); g.addColorStop(0, '#FBBF24'); g.addColorStop(1, '#F59E0B'); return g; }
  function cover(c, im, x, y, w, h) { var s = Math.max(w / im.width, h / im.height), dw = im.width * s, dh = im.height * s; c.drawImage(im, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh); }
  function contain(c, im, x, y, w, h) { var s = Math.min(w / im.width, h / im.height), dw = im.width * s, dh = im.height * s; c.drawImage(im, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh); }

  /* Visuel dans le cadre (x, y, w, h) : image de jeu entière, grille de jeux, ou capture dans un téléphone. */
  function drawArt(c, item, ims, x, y, w, h, scale) {
    c.save();
    if (item.shot && ims[0]) { // téléphone avec capture d'écran (rien de coupé : la capture garde sa forme)
      var ph = h, pw = ph * 860 / 1760; if (pw > w) { pw = w; ph = pw * 1760 / 860; }
      var px = x + (w - pw) / 2, py = y + (h - ph) / 2, fr = Math.max(8, pw * 0.045);
      c.shadowColor = 'rgba(26,18,6,.28)'; c.shadowBlur = 40 * scale; c.shadowOffsetY = 14 * scale;
      rr(c, px - fr, py - fr, pw + fr * 2, ph + fr * 2, pw * 0.13); c.fillStyle = '#1A1206'; c.fill(); c.shadowColor = 'transparent';
      rr(c, px, py, pw, ph, pw * 0.1); c.save(); c.clip(); c.drawImage(ims[0], px, py, pw, ph); c.restore();
    } else if (item.grid) { // grille de jeux (2×2 ou 3×3), chaque image entière
      var n = Math.round(Math.sqrt(item.grid.length)), side = Math.min(w, h), gap = side * 0.035, cell = (side - gap * (n - 1)) / n, gx = x + (w - side) / 2, gy = y + (h - side) / 2;
      item.grid.forEach(function (k, i) { var im = ims[i]; var cx = gx + (i % n) * (cell + gap), cy = gy + Math.floor(i / n) * (cell + gap);
        c.save(); c.shadowColor = 'rgba(26,18,6,.22)'; c.shadowBlur = 20 * scale; c.shadowOffsetY = 6 * scale; rr(c, cx, cy, cell, cell, cell * 0.16); c.fillStyle = '#fff'; c.fill(); c.restore();
        if (im) { c.save(); rr(c, cx, cy, cell, cell, cell * 0.16); c.clip(); contain(c, im, cx, cy, cell, cell); c.restore(); } });
    } else if (ims[0]) { // une image de jeu, entière, dans un cadre arrondi
      var sd = Math.min(w, h), ax = x + (w - sd) / 2, ay = y + (h - sd) / 2;
      c.shadowColor = 'rgba(26,18,6,.25)'; c.shadowBlur = 40 * scale; c.shadowOffsetY = 14 * scale;
      rr(c, ax, ay, sd, sd, sd * 0.12); c.fillStyle = '#fff'; c.fill(); c.shadowColor = 'transparent';
      c.save(); rr(c, ax, ay, sd, sd, sd * 0.12); c.clip(); contain(c, ims[0], ax, ay, sd, sd); c.restore();
      c.lineWidth = Math.max(3, sd * 0.012); c.strokeStyle = 'rgba(245,158,11,.9)'; rr(c, ax, ay, sd, sd, sd * 0.12); c.stroke();
    }
    c.restore();
  }
  /* Bloc texte : logo, titre, phrase, cadre du code, bouton. Tout centré dans la colonne (cx, largeur maxW) entre y0 et y1. */
  function drawText(c, T, code, logo, cx, maxW, y0, y1, k, align, dry) {
    var left = align === 'left', x0 = left ? cx : cx - maxW / 2;
    c.textAlign = 'left'; c.setLineDash([]);
    var lg = 54 * k;
    // logo + OROLADO
    c.textBaseline = 'middle';
    c.font = '800 ' + Math.round(lg * 0.6) + 'px ' + F;
    var wO = c.measureText('ORO').width, wL = c.measureText('LADO').width, bw = lg + 14 * k + wO + wL, bx = left ? x0 : cx - bw / 2;
    if (!dry) { if (logo) c.drawImage(logo, bx, y0, lg, lg);
    c.fillStyle = INK; c.fillText('ORO', bx + lg + 14 * k, y0 + lg / 2); c.fillStyle = OR2; c.fillText('LADO', bx + lg + 14 * k + wO, y0 + lg / 2); }
    var y = y0 + lg + 26 * k;
    c.textBaseline = 'top'; c.textAlign = left ? 'left' : 'center';
    var tx = left ? x0 : cx;
    // titre (1 ou 2 lignes) et phrase (jusqu'à 3 lignes) : jamais coupés
    var ti = fitLines(c, T.title, maxW, 2, Math.round(74 * k), Math.round(34 * k), 800);
    c.fillStyle = INK; c.font = '800 ' + ti.s + 'px ' + F; ti.lines.forEach(function (l) { if (!dry) c.fillText(l, tx, y); y += ti.s * 1.12; });
    y += 10 * k;
    var su = fitLines(c, T.sub, maxW, 3, Math.round(36 * k), Math.round(20 * k), 600);
    c.fillStyle = SUB; c.font = '600 ' + su.s + 'px ' + F; su.lines.forEach(function (l) { if (!dry) c.fillText(l, tx, y); y += su.s * 1.3; });
    y += 26 * k;
    // cadre du code : le code rapetisse pour tenir au centre, jamais sur le bord
    var labS = Math.round(24 * k), codeS0 = Math.round(84 * k), padX = 46 * k, boxW = Math.min(maxW, Math.max(460 * k, 0)), boxH = labS + codeS0 + 64 * k, bxx = left ? x0 : cx - boxW / 2;
    var by = y;
    var ctaH = Math.round(34 * k) + 40 * k;
    if (dry) return by + boxH + 22 * k + ctaH;
    c.save(); c.shadowColor = 'rgba(26,18,6,.25)'; c.shadowBlur = 24 * k; c.shadowOffsetY = 8 * k; rr(c, bxx, by, boxW, boxH, 26 * k); c.fillStyle = INK; c.fill(); c.restore();
    c.lineWidth = 4 * k; c.setLineDash([16 * k, 10 * k]); c.strokeStyle = OR; rr(c, bxx + 10 * k, by + 10 * k, boxW - 20 * k, boxH - 20 * k, 18 * k); c.stroke(); c.setLineDash([]);
    c.textAlign = 'center'; c.fillStyle = '#FDE68A'; c.font = '700 ' + labS + 'px ' + F; c.fillText(String(T.code).toUpperCase(), bxx + boxW / 2, by + 24 * k);
    var cs = fitOne(c, code, boxW - padX * 2, codeS0, Math.round(28 * k), 800);
    c.fillStyle = '#FFFFFF'; c.font = '800 ' + cs + 'px ' + F; c.textBaseline = 'middle'; c.fillText(code, bxx + boxW / 2, by + 24 * k + labS + (boxH - 24 * k - labS - 14 * k) / 2);
    y = by + boxH + 22 * k;
    // bouton
    var ctaS = fitOne(c, T.cta, maxW - 80 * k, Math.round(34 * k), Math.round(18 * k), 800), cw = Math.min(maxW, c.measureText(T.cta).width + 80 * k), ch = ctaS + 40 * k, cxx = left ? x0 : cx - cw / 2;
    if (y + ch <= y1) { rr(c, cxx, y, cw, ch, ch / 2); c.fillStyle = gold(c, cxx, y, cxx + cw, y + ch); c.fill(); c.fillStyle = INK; c.font = '800 ' + ctaS + 'px ' + F; c.textAlign = 'center'; c.textBaseline = 'middle'; c.fillText(T.cta, cxx + cw / 2, y + ch / 2 + 1); }
    c.textAlign = 'left';
  }
  /* Texte à la plus grande taille qui tient entre y0 et y1 (k baisse jusqu'à ce que tout rentre). */
  function drawTextFit(c, T, code, logo, cx, maxW, y0, y1, k, align) {
    var kk = k; for (var i = 0; i < 40 && kk > 0.3; i++) { if (drawText(c, T, code, logo, cx, maxW, y0, y1, kk, align, true) <= y1) break; kk -= 0.03; }
    var used = drawText(c, T, code, logo, cx, maxW, y0, y1, kk, align, true) - y0, off = align === 'left' ? Math.max(0, (y1 - y0 - used) / 2) : Math.max(0, (y1 - y0 - used) / 2);
    drawText(c, T, code, logo, cx, maxW, y0 + off, y1, kk, align, false);
  }
  /* Dessine une bannière. T : textes déjà traduits { title, sub, code, cta, age }. Retour : promesse. */
  function draw(cv, item, fmt, code, T, scale) {
    var W = FMT[fmt][0], H = FMT[fmt][1]; scale = scale || 1;
    cv.width = Math.round(W * scale); cv.height = Math.round(H * scale);
    var c = cv.getContext('2d');
    var srcs = item.grid ? item.grid.map(IMG) : [item.shot || item.img];
    return Promise.all([fonts(), img('/icons/icon-192.png')].concat(srcs.map(img))).then(function (r) {
      var logo = r[1], ims = r.slice(2);
      c.setTransform(scale, 0, 0, scale, 0, 0);
      // fond blanc chaud + touches d'orange
      c.fillStyle = '#FFFBF4'; c.fillRect(0, 0, W, H);
      var g1 = c.createRadialGradient(W * 0.9, H * 0.08, 10, W * 0.9, H * 0.08, Math.max(W, H) * 0.7); g1.addColorStop(0, 'rgba(245,158,11,.30)'); g1.addColorStop(1, 'rgba(245,158,11,0)'); c.fillStyle = g1; c.fillRect(0, 0, W, H);
      var g2 = c.createRadialGradient(W * 0.05, H, 10, W * 0.05, H, Math.max(W, H) * 0.55); g2.addColorStop(0, 'rgba(217,119,6,.18)'); g2.addColorStop(1, 'rgba(217,119,6,0)'); c.fillStyle = g2; c.fillRect(0, 0, W, H);
      c.fillStyle = OR; c.fillRect(0, H - 14, W, 14);
      if (fmt === 'fb') { // paysage : visuel à gauche, texte à droite
        var aw = item.shot ? 360 : 500;
        drawArt(c, item, ims, 50, 50, aw, H - 100, 1);
        var tx = 50 + aw + 60, tw = W - tx - 60;
        drawTextFit(c, T, code, logo, tx, tw, 40, H - 40, 0.72, 'left');
      } else if (fmt === 'st') { // vertical : grand visuel en haut, texte en dessous
        drawArt(c, item, ims, 70, 110, W - 140, item.shot ? 980 : W - 140, 1.4);
        drawTextFit(c, T, code, logo, W / 2, W - 150, item.shot ? 1150 : 1100, H - 80, 1.6, 'center');
      } else { // carré
        if (item.shot) { drawArt(c, item, ims, 610, 60, 420, H - 120, 1); drawTextFit(c, T, code, logo, 70, 510, 70, H - 70, 1.05, 'left'); }
        else { drawArt(c, item, ims, (W - 470) / 2, 50, 470, 470, 1); drawTextFit(c, T, code, logo, W / 2, W - 140, 545, H - 50, 1.0, 'center'); }
      }
      // 18+
      var ar = fmt === 'fb' ? 22 : 30, ax = W - ar - 26, ay = H - ar - 34;
      c.textBaseline = 'middle'; c.textAlign = 'center'; c.lineWidth = 3; c.strokeStyle = 'rgba(91,81,64,.75)'; c.beginPath(); c.arc(ax, ay, ar, 0, Math.PI * 2); c.stroke();
      c.fillStyle = 'rgba(91,81,64,.9)'; c.font = '800 ' + Math.round(ar * 0.62) + 'px ' + F; c.fillText(T.age || '18+', ax, ay); c.textAlign = 'left';
      c.setTransform(1, 0, 0, 1, 0, 0);
      return cv;
    });
  }
  window.PTBanners = { list: LIST, cats: CATS, formats: FMT, draw: draw };
})();
