<?php
declare(strict_types=1);
if (!function_exists('admin_ts')) { function admin_ts(string $s): int { $s = trim($s); if ($s === '') return 0; if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/', $s)) $s .= ' UTC'; return (int) (strtotime($s) ?: 0); } } // 2026-11-15 : date sans fuseau = UTC (voir admin_lib.php)
/**
 * v2426 — Tableau admin, rubrique « F · Cadeaux » : suivre l'Invitation (affiliés et amis invités),
 * le Tournoi démo (cette semaine et la semaine dernière, avec l'e-mail pour récompenser les gagnants),
 * le Bonus dépôt et le Défi du jour.
 * LECTURE SEULE pour les vues : les cadeaux sont décidés et payés par aff_lib, top_lib, bonus_lib et defi_lib.
 * Seule exception (2026-10-21, propriétaire) : « Payer tout le monde » du Tournoi démo (admin_top_pay_*, plus bas),
 * qui verse de petits montants décroissants aux classés par le même crédit que « Ajuster » (admin_credit_player,
 * passé en paramètre), avec un registre data/top_paid_<semaine>.json pour ne jamais payer deux fois.
 */
foreach (['aff_lib.php', 'top_lib.php', 'defi_lib.php', 'bonus_lib.php', 'bonus_kick_lib.php'] as $giftLib) {
  if (is_file(__DIR__ . '/' . $giftLib)) require_once __DIR__ . '/' . $giftLib;
}

/** Lit un petit fichier JSON d'état (sans verrou : simple lecture). */
function admin_gift_json(string $file): array {
  if (!is_file($file)) return [];
  $j = json_decode((string) @file_get_contents($file), true);
  return is_array($j) ? $j : [];
}

/** Fiche courte d'un joueur : numéro ORO, nom, e-mail. */
function admin_gift_who(array $db, string $uid): array {
  $u = $db['users'][$uid] ?? [];
  if (!is_array($u)) $u = [];
  return [
    'id' => (string) ($u['publicId'] ?? '') !== '' ? (string) $u['publicId'] : '—',
    'name' => trim((string) ($u['name'] ?? $u['displayName'] ?? '')) ?: '—',
    'email' => (string) ($u['email'] ?? ''),
    'sb' => (string) ($u['sbId'] ?? ''),
    'uid' => is_array($db['users'][$uid] ?? null) ? $uid : '', // 2026-11-21 : fiche locale (toujours retrouvable par la fiche admin)
  ];
}

function admin_gift_date($t): string {
  $ts = is_numeric($t) ? (int) $t : (int) strtotime((string) $t);
  return $ts > 0 ? date('d/m/Y H:i', $ts) : '—';
}

/** Les vues de la rubrique Cadeaux. */
function admin_gift_payload(string $view, array $req, array $people): array {
  $db = load_db();
  // La liste des joueurs peut être un tableau ou un OroladoMap (parcourable comme un tableau).
  $users = $db['users'] ?? [];
  if (!is_iterable($users)) $users = [];
  $rows = [];
  $cols = [];
  $summary = '';
  // Adresse IP d'inscription (fiches Supabase), par e-mail : pour repérer quelqu'un qui s'invite lui-même.
  $ipByEmail = [];
  foreach ($people as $p) {
    $e = strtolower(trim((string) ($p['email'] ?? '')));
    if ($e !== '' && !empty($p['ip'])) $ipByEmail[$e] = (string) $p['ip'];
  }
  $row = static function (array $cells, array $who) {
    // 2026-11-21 : id Supabase, sinon l'id de la fiche locale (avant : le numéro ORO-…, parfois celui d'une autre fiche du
    // même joueur → fiche admin vide). admin_profile_payload retrouve la personne à partir de n'importe lequel.
    return ['cells' => $cells, 'userId' => $who['sb'] !== '' ? $who['sb'] : (($who['uid'] ?? '') !== '' ? $who['uid'] : $who['id'])];
  };

  if ($view === 'gift_aff' || $view === 'gift_friends') {
    $all = [];
    $friendsAll = [];
    // 2026-11-08 (propriétaire : « change tout l'ancien système ») : chiffres du système ACTUEL — 60 % de ce que les amis
    // perdent en argent réel (part de revenu), + l'ancien 5 % déjà versé. Même calcul que l'espace de l'affilié.
    $rev60 = function_exists('orolado_aff_rev_enabled') && orolado_aff_rev_enabled() && function_exists('orolado_aff_rev_wallet');
    $pct60 = $rev60 && function_exists('orolado_aff_rev_pct') ? orolado_aff_rev_pct() : 0.0;
    if ($rev60 && function_exists('orolado_aff_build_indexes')) orolado_aff_build_indexes($db);
    $homesSeen = [];
    foreach ($users as $uid => $u) {
      if (!function_exists('orolado_aff_owner_name')) break;
      if (!is_file(orolado_aff_dir() . DIRECTORY_SEPARATOR . orolado_aff_owner_name((string) $uid) . '.json')) continue;
      // 2026-11-21 : une seule ligne par personne, avec les amis de TOUTES ses fiches (fiche maison, voir aff_lib.php).
      if (function_exists('orolado_aff_home')) $uid = orolado_aff_home($db, (string) $uid);
      if (isset($homesSeen[(string) $uid])) continue;
      $homesSeen[(string) $uid] = true;
      $friends = function_exists('orolado_aff_own_all') ? orolado_aff_friends((string) $uid, $db) : orolado_aff_friends((string) $uid);
      $own = function_exists('orolado_aff_own_all') ? orolado_aff_own_all((string) $uid, $db) : orolado_aff_read(orolado_aff_owner_name((string) $uid));
      if (!$friends && empty($own['clicks'])) continue;
      $w60 = $rev60 && $friends ? orolado_aff_rev_wallet_view($db, (string) $uid) : null;
      $byF = [];
      foreach ((array) ($w60['friends'] ?? []) as $fr) $byF[(string) ($fr['uid'] ?? '')] = $fr;
      $who = admin_gift_who($db, (string) $uid);
      $myIp = $ipByEmail[strtolower($who['email'])] ?? '';
      $ipSeen = [];
      $alerts = 0;
      $dep = 0; $total = 0.0;
      foreach ($friends as $f) {
        $fip = (string) ($f['ip'] ?? '');
        $flag = '';
        if ($fip !== '' && $fip === $myIp) $flag = '⚠ même IP que celui qui invite';
        elseif ($fip !== '' && isset($ipSeen[$fip])) $flag = '⚠ même IP qu’un autre ami';
        if ($fip !== '') $ipSeen[$fip] = true;
        if ($flag !== '') $alerts++;
        if (!empty($f['paid'])) $dep++;
        $total += (float) ($f['deposit'] ?? 0);
        $fw = admin_gift_who($db, (string) ($f['uid'] ?? ''));
        $friendsAll[] = ['t' => (int) admin_ts((string) ($f['at'] ?? '')), 'cells' => [
          $fw['id'], $fw['email'] !== '' ? $fw['email'] : '—', $who['id'], $who['email'] !== '' ? $who['email'] : '—',
          admin_gift_date($f['at'] ?? ''), admin_money($f['deposit'] ?? 0),
          admin_money($byF[(string) ($f['uid'] ?? '')]['staked'] ?? 0),
          admin_money(max(0.0, (float) ($byF[(string) ($f['uid'] ?? '')]['ngr'] ?? 0))),
          admin_money(max(0.0, $pct60 * (float) ($byF[(string) ($f['uid'] ?? '')]['ngr'] ?? 0)) + (float) ($f['gift'] ?? 0)),
          $flag !== '' ? $flag : '—',
        ], 'who' => $fw];
      }
      $old5 = (float) ($own['earned'] ?? 0);
      $paid60 = (float) ($w60['withdrawn'] ?? 0);
      $earnedAll = $paid60 + $old5;
      $all[] = ['earned' => $earnedAll, 'pend' => (float) ($w60['pending'] ?? 0), 'cells' => [
        $who['id'], $who['name'], $who['email'] !== '' ? $who['email'] : '—', (string) (int) ($own['clicks'] ?? 0),
        (string) count($friends), (string) $dep, admin_money($total), admin_money($w60['staked'] ?? 0),
        admin_money(max(0.0, (float) ($w60['ngr'] ?? 0))), admin_money($earnedAll), admin_money($w60['pending'] ?? 0),
        $alerts > 0 ? '⚠ ' . $alerts . ' ami(s) à vérifier' : '—',
      ], 'who' => $who];
    }
    if (function_exists('orolado_aff_clear_indexes')) orolado_aff_clear_indexes();
    if ($view === 'gift_aff') {
      usort($all, static fn($a, $b) => $b['earned'] <=> $a['earned']);
      $pctTxt = (int) round(($pct60 ?: 0.6) * 100);
      $cols = ['ID', 'Nom', 'E-mail', 'Clics', 'Amis inscrits', 'Amis qui ont déposé', 'Déposé par ses amis', 'Misé par ses amis', 'Perdu par ses amis', 'Versé à l’affilié', 'En attente (24 h)', 'Alerte'];
      $sum = 0.0; $sumP = 0.0;
      foreach ($all as $a) { $rows[] = $row($a['cells'], $a['who']); $sum += $a['earned']; $sumP += (float) ($a['pend'] ?? 0); }
      $summary = count($all) . ' joueur(s) qui invitent · ' . admin_money($sum) . ' versés aux affiliés (argent libre, retirable) · '
        . admin_money($sumP) . ' en attente · règle : ' . $pctTxt . ' % de ce que leurs amis perdent en argent réel, versé tout seul 24 h après';
    } else {
      usort($friendsAll, static fn($a, $b) => $b['t'] <=> $a['t']);
      $cols = ['Ami (ID)', 'E-mail de l’ami', 'Invité par (ID)', 'E-mail de l’affilié', 'Inscrit le', 'Déposé', 'Misé', 'Perdu', 'Gagné par l’affilié', 'Alerte'];
      foreach ($friendsAll as $f) $rows[] = $row($f['cells'], $f['who']);
      $summary = count($friendsAll) . ' ami(s) invité(s) — « même IP » = peut-être la même personne : à vérifier avant de payer un retrait';
    }
  }

  // 2026-11-29 (propriétaire) : PARTENAIRES PRO du site partenaires (orolado.com/partenaires/) — tout suivre d'un coup d'œil.
  if ($view === 'gift_pro' && function_exists('orolado_pro_wallet')) {
    $all = []; $seen = []; $sumE = 0.0; $sumW = 0.0; $sumA = 0.0;
    if (function_exists('orolado_aff_build_indexes')) orolado_aff_build_indexes($db);
    foreach ($users as $uid => $u) {
      $uid = (string) $uid;
      if (!is_file(orolado_aff_dir() . DIRECTORY_SEPARATOR . orolado_aff_pro_name($uid) . '.json')) continue;
      $home = function_exists('orolado_aff_home') ? orolado_aff_home($db, $uid) : $uid;
      if (isset($seen[$home])) continue; $seen[$home] = true;
      $pro = orolado_aff_pro_get($home);
      if (empty($pro['pro'])) continue;
      try { $w = orolado_pro_wallet($db, $home); } catch (Throwable $e) { continue; }
      $fr = orolado_aff_friends($home, $db); $dep = 0;
      foreach ($fr as $f) if (!empty($f['paid'])) $dep++;
      $who = admin_gift_who($db, $home);
      $pt = (string) ($pro['payTo'] ?? ''); $ptW = $pt !== '' ? admin_gift_who($db, $pt) : null;
      $mg = (string) ($pro['mgr'] ?? ''); $mgW = $mg !== '' ? admin_gift_who($db, $mg) : null;
      $earned = (float) $w['earned'] + (float) ($w['mgr']['earned'] ?? 0);
      $sumE += $earned; $sumW += (float) $w['withdrawn'] + (float) ($w['mgr']['paid'] ?? 0); $sumA += (float) $w['available'];
      $all[] = ['earned' => $earned, 'who' => $who, 'cells' => [
        $who['id'], $who['name'], $who['email'] !== '' ? $who['email'] : '—', admin_gift_date($pro['at'] ?? ''),
        (string) count($fr), (string) $dep, admin_money($earned), admin_money((float) $w['withdrawn'] + (float) ($w['mgr']['paid'] ?? 0)),
        admin_money($w['available']), admin_money($w['pending']),
        $ptW ? $ptW['id'] . ($ptW['email'] !== '' ? ' ' . $ptW['email'] : '') : '⚠ pas encore choisi',
        !empty($pro['auto']) ? 'Oui' : 'Non', (string) (int) ($w['mgr']['subs'] ?? 0), $mgW ? $mgW['id'] : '—',
      ]];
    }
    if (function_exists('orolado_aff_clear_indexes')) orolado_aff_clear_indexes();
    usort($all, static fn($a, $b) => $b['earned'] <=> $a['earned']);
    $cols = ['ID', 'Nom', 'E-mail', 'Partenaire depuis', 'Joueurs amenés', 'Ont déposé', 'Gagné', 'Retiré', 'Disponible', 'En attente (24 h)', 'Compte de réception', 'Retrait auto', 'Partenaires invités', 'Invité par'];
    foreach ($all as $a) $rows[] = $row($a['cells'], $a['who']);
    $summary = count($all) . ' partenaire(s) pro · ' . admin_money($sumE) . ' gagnés · ' . admin_money($sumW) . ' retirés vers leur compte de réception · '
      . admin_money($sumA) . ' disponibles · leurs retraits apparaissent dans Retraits avec l’étiquette « partenaire pro »';
  }

  if ($view === 'gift_top' || $view === 'gift_top_prev') {
    if (function_exists('orolado_top_week')) {
      $wk = orolado_top_week($view === 'gift_top' ? time() : time() - 7 * 86400);
      $st = orolado_top_scan($db, $wk);
      // 2026-10-26 (propriétaire) — c'est un Top 50 : l'admin ne garde QUE les 50 premiers (rang 1 → 50), comme la liste
      // que voient les joueurs. Avant, la vue montrait TOUS les qualifiés (≥ 20 trades) : « ça ajoutait des personnes ».
      $rankAll = orolado_top_rank($db, $st);
      $rank = array_slice($rankAll, 0, OROLADO_TOP_SHOW);
      $cols = ['Rang', 'ID', 'Nom', 'E-mail', 'Points ORO', 'Trades démo', 'Gagnés', 'Misé (démo)', 'Gain net (démo)', 'Payé'];
      $paid = admin_top_paid_read($wk['key']);
      $nPaid = 0; $sumPaid = 0.0;
      foreach ($rank as $r) {
        $who = admin_gift_who($db, (string) $r['uid']);
        $a = $st['users'][$r['uid']] ?? [];
        $pe = $paid[(string) $r['uid']] ?? null;
        if (is_array($pe) && !empty($pe['ok'])) { $nPaid++; $sumPaid += (float) ($pe['amount'] ?? 0); }
        $rows[] = $row([(string) $r['rank'], $who['id'], $who['name'], $who['email'] !== '' ? $who['email'] : '—', (string) $r['points'],
          (string) $r['trades'], (string) $r['wins'], admin_money($a['stake'] ?? 0), admin_money($a['net'] ?? 0), admin_top_paid_label($pe)], $who);
      }
      $summary = 'Semaine ' . $wk['key'] . ' (' . date('d/m', $wk['start']) . ' → ' . date('d/m', $wk['end']) . ') · Top '
        . OROLADO_TOP_SHOW . ' : ' . count($rank) . ' joueur(s) classés' . (count($rankAll) > count($rank) ? ' (sur ' . count($rankAll) . ' qualifiés ≥ 20 trades démo ; seuls les ' . OROLADO_TOP_SHOW . ' premiers sont récompensés)' : ' (20 trades démo minimum)')
        . ' · Points = 1000 × gain net ÷ total misé · ' . $nPaid . ' déjà payé(s)'
        . ($sumPaid > 0 ? ' (' . admin_money($sumPaid) . ' par le bouton)' : '');
    }
  }

  if ($view === 'gift_bon') {
    $cols = ['ID', 'Nom', 'E-mail', 'Semaine', 'Activé le', 'Dépôt', 'Bonus prévu', 'Déjà versé', 'Misé depuis le dépôt', 'État'];
    $sumPaid = 0.0; $n = 0;
    $list = [];
    foreach ($users as $uid => $u) {
      if (!function_exists('orolado_bonus_file')) break;
      $st = admin_gift_json(orolado_bonus_file((string) $uid));
      foreach ((array) ($st['weeks'] ?? []) as $key => $w) {
        if (!is_array($w) || empty($w['activatedAt'])) continue;
        $credited = (float) ($w['credited'] ?? 0);
        $target = (float) ($w['target'] ?? 0);
        $state = empty($w['depositId']) ? 'En attente du dépôt' : ($credited + 0.009 >= $target ? 'Plein' : ((int) ($w['until'] ?? 0) < time() ? 'Délai fini' : 'Se remplit'));
        $sumPaid += $credited; $n++;
        $who = admin_gift_who($db, (string) $uid);
        $list[] = ['t' => (int) $w['activatedAt'], 'cells' => [$who['id'], $who['name'], $who['email'] !== '' ? $who['email'] : '—', (string) $key,
          admin_gift_date($w['activatedAt']), empty($w['depositAmount']) ? '—' : admin_money($w['depositAmount']), admin_money($target),
          admin_money($credited), admin_money($w['staked'] ?? 0), $state], 'who' => $who];
      }
    }
    usort($list, static fn($a, $b) => $b['t'] <=> $a['t']);
    foreach ($list as $l) $rows[] = $row($l['cells'], $l['who']);
    $summary = $n . ' bonus activé(s) · ' . admin_money($sumPaid) . ' déjà versés · +1 $ par 30 $ misés, jusqu’à +10 % du dépôt (100 $ minimum), 7 jours';
  }

  if ($view === 'gift_defi') {
    // 2026-10-20 : le Défi tourne sur TOUS les marchés (10 d'origine + indices.json) → noms actuels (avant : liste figée,
    // COBRA affiché « ZUL », ZUL « PYTHON », nouveaux indices en identifiant brut).
    $mkName = static function (string $id): string {
      if (function_exists('admin_asset_name')) return admin_asset_name($id);
      $n = function_exists('orolado_feed_asset_name') ? orolado_feed_asset_name($id) : '';
      return $n !== '' ? $n : strtoupper($id);
    };
    $cols = ['ID', 'Nom', 'E-mail', 'Marché du défi', 'Commencé le', 'Série', 'État', 'Cadeau du jour', 'Défis gagnés', 'Cadeaux reçus (total)'];
    $list = [];
    $today = 0; $paidToday = 0.0;
    foreach ($users as $uid => $u) {
      if (!function_exists('orolado_defi_file')) break;
      $st = admin_gift_json(orolado_defi_file((string) $uid));
      if (empty($st['activatedAt'])) continue;
      $hist = (array) ($st['history'] ?? []);
      $wonN = 0; $sum = 0.0;
      foreach ($hist as $h) if (!empty($h['won'])) { $wonN++; $sum += (float) ($h['reward'] ?? 0); }
      $running = empty($st['finished']) && time() <= (float) ($st['expiresAt'] ?? 0);
      $state = $running ? 'En cours' : (!empty($st['won']) ? 'Gagné' : 'Perdu');
      if (date('Y-m-d', (int) $st['activatedAt']) === date('Y-m-d')) { $today++; if (!empty($st['won'])) $paidToday += (float) ($st['reward'] ?? 0); }
      $who = admin_gift_who($db, (string) $uid);
      $mk = (string) ($st['market'] ?? '');
      $list[] = ['t' => (int) $st['activatedAt'], 'cells' => [$who['id'], $who['name'], $who['email'] !== '' ? $who['email'] : '—',
        $mk !== '' ? $mkName($mk) : '—', admin_gift_date($st['activatedAt']), (int) ($st['streak'] ?? 0) . ' / 5', $state,
        !empty($st['won']) ? admin_money($st['reward'] ?? 0) : '—', (string) $wonN, admin_money($sum)], 'who' => $who];
    }
    usort($list, static fn($a, $b) => $b['t'] <=> $a['t']);
    foreach ($list as $l) $rows[] = $row($l['cells'], $l['who']);
    $summary = $today . ' défi(s) commencé(s) aujourd’hui · ' . admin_money($paidToday) . ' de cadeaux versés aujourd’hui · cadeau = plus petite mise des 5 victoires × 3';
  }

  // Recherche (champ de recherche de l'admin) : ID, e-mail, nom…
  $q = strtolower(trim((string) ($req['q'] ?? '')));
  if ($q !== '') $rows = array_values(array_filter($rows, static fn($r) => str_contains(strtolower(implode(' ', $r['cells'])), $q)));
  [$slice, $total, $page, $pages] = admin_page($rows, $req);
  return ['ok' => true, 'cols' => $cols, 'rows' => $slice, 'total' => $total, 'page' => $page, 'pages' => $pages, 'summary' => $summary, 'actions' => false];
}

/* ─────────────────────────────────────────────────────────────────────────────────────────────────────────────
 * 2026-10-21 (propriétaire) — Tournoi démo : « Payer tout le monde ».
 * Un clic paie TOUS les classés (à partir du rang « fromRank », 1 par défaut ; les rangs déjà payés à la main se
 * marquent avant avec « Marquer comme déjà payés ») : un petit bonus qui descend en ligne droite du « premier »
 * (0,90 $) au « dernier » (0,20 $ = au moins deux mises minimum de 0,10 $), arrondi au cent INFÉRIEUR, jamais sous
 * le minimum. Chaque versement est un bonus admin ordinaire (admin_credit_player = action « adjust », motif
 * « Bonus tournoi démo — semaine … — rang … », mêmes règles de retrait que les autres bonus admin) et est
 * inscrit dans data/top_paid_<semaine>.json AVANT de passer au suivant :
 *   { uid: { rank, amount, at, ok, [mail: sent|failed|none], [manual], [pending], [error] } }
 * L'e-mail au joueur est CELUI du crédit à la main (orolado_notify_player, appelé par admin_credit_player) ; s'il ne
 * part pas, le crédit reste fait (« mail: failed » dans le registre). Un appel paie un petit paquet (5) et répond
 * « more » : la page rappelle jusqu'à la fin ; page fermée en cours → re-cliquer reprend où c'était, sans double paiement.
 * - ok = true          → déjà payé (bouton ou « à la main ») : jamais repayé ;
 * - pending = true     → paiement commencé mais pas terminé (coupure) : jamais repayé tout seul, à vérifier ;
 * - ok = false + error → le crédit a été refusé : sera retenté au prochain clic.
 * ───────────────────────────────────────────────────────────────────────────────────────────────────────────── */

const ADMIN_TOP_PAY_MAX_CAP = 5.0; // jamais plus de 5 $ par joueur (le minimum de retrait) par ce bouton

function admin_top_pay_week(string $week, ?int $now = null): array {
  $now = $now ?? time();
  return orolado_top_week($week === 'prev' ? $now - 7 * 86400 : $now);
}

function admin_top_paid_file(string $key): string {
  return rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'top_paid_' . preg_replace('/[^0-9W-]/', '', $key) . '.json';
}

function admin_top_paid_read(string $key): array {
  return admin_gift_json(admin_top_paid_file($key));
}

/** Lecture-modification-écriture du registre, sous verrou (fichier écrit en entier, puis vidé sur disque). */
function admin_top_paid_with(string $key, callable $fn) {
  return admin_gift_led_with(admin_top_paid_file($key), $fn);
}

/** Registre (fichier JSON) lu-modifié-écrit sous verrou. */
function admin_gift_led_with(string $file, callable $fn) {
  $fp = @fopen($file, 'c+');
  if (!$fp) throw new RuntimeException('Registre des paiements illisible : ' . basename($file));
  flock($fp, LOCK_EX);
  try {
    $led = json_decode(stream_get_contents($fp) ?: '', true);
    if (!is_array($led)) $led = [];
    $out = $fn($led);
    $json = json_encode($led, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    rewind($fp);
    ftruncate($fp, 0);
    if ($json === false || fwrite($fp, $json) !== strlen($json)) throw new RuntimeException('Registre des paiements : écriture impossible');
    fflush($fp);
    return $out;
  } finally {
    flock($fp, LOCK_UN);
    fclose($fp);
  }
}

function admin_top_paid_label($e): string {
  if (!is_array($e)) return '—';
  if (!empty($e['pending'])) return '⚠ À vérifier (paiement interrompu)';
  if (!empty($e['ok'])) return !empty($e['manual']) ? 'Oui (à la main)' : 'Oui · ' . admin_money($e['amount'] ?? 0)
    . (($e['mail'] ?? '') === 'sent' ? ' · e-mail envoyé' : (($e['mail'] ?? '') === 'failed' ? ' · ⚠ e-mail non parti' : (($e['mail'] ?? '') === 'none' ? ' · sans e-mail' : '')));
  return '✗ Erreur : ' . (string) ($e['error'] ?? '?');
}

/**
 * Montants pour $n joueurs : du premier ($max) au dernier ($min) en ligne droite, arrondis au cent inférieur.
 * Calcul en cents entiers (aucune erreur d'arrondi) : a(i) = ⌊ (max·(n−1) − (max−min)·i) ÷ (n−1) ⌋ cents.
 */
function admin_top_pay_amounts(int $n, float $max, float $min): array {
  if ($n <= 0) return [];
  $maxC = (int) round($max * 100);
  $minC = (int) round($min * 100);
  if ($n === 1) return [$maxC / 100];
  $out = [];
  for ($i = 0; $i < $n; $i++) {
    $c = intdiv($maxC * ($n - 1) - ($maxC - $minC) * $i, $n - 1);
    $c = max($minC, min($maxC, $c));
    $out[] = $c / 100;
  }
  return $out;
}

/**
 * Barème PAR PALIERS du paiement AUTOMATIQUE du tournoi (propriétaire, 2026-12-06) :
 * seules les 10 premières places comptent — dégressif en ligne droite du 1er ($max) au
 * 10e ($mid) ; de la 11e à la 50e place, montant fixe très bas ($min). S'il y a moins de
 * 10 joueurs classés, la descente $max → $mid se répartit sur ceux présents. Le formulaire
 * manuel de l'admin garde, lui, l'ancien barème en ligne droite (admin_top_pay_amounts).
 */
function admin_top_pay_amounts_tiered(int $n, float $max, float $mid, float $min, int $tierN = 10): array {
  if ($n <= 0) return [];
  $maxC = (int) round($max * 100);
  $midC = (int) round($mid * 100);
  $minC = (int) round($min * 100);
  if ($midC > $maxC) $midC = $maxC;
  if ($midC < $minC) $midC = $minC;
  if ($tierN < 1) $tierN = 1;
  $top = min($tierN, $n);
  $span = $top - 1;
  $out = [];
  for ($i = 0; $i < $n; $i++) {
    $rank = $i + 1;
    if ($rank <= $top) {
      $c = ($span <= 0) ? $maxC : intdiv($maxC * ($span - ($rank - 1)) + $midC * ($rank - 1), $span);
      $c = max($midC, min($maxC, $c));
    } else {
      $c = $minC;
    }
    $out[] = $c / 100;
  }
  return $out;
}

/** Paramètres du formulaire, vérifiés (vides → valeurs par défaut 1 / 0,90 / 0,20). */
function admin_top_pay_params(array $req): array {
  $num = static fn(string $k, $def) => (isset($req[$k]) && $req[$k] !== '' && is_numeric(str_replace(',', '.', (string) $req[$k])))
    ? (float) str_replace(',', '.', (string) $req[$k]) : $def;
  $week = (string) ($req['week'] ?? 'cur') === 'prev' ? 'prev' : 'cur';
  $from = (int) $num('fromRank', 1);
  $max = round((float) $num('max', 0.90), 2);
  $min = round((float) $num('min', 0.20), 2);
  if ($from < 1 || $from > 100000) return ['ok' => false, 'reason' => 'Rang de départ invalide'];
  if ($min < 0.01) return ['ok' => false, 'reason' => 'Le montant du dernier doit être d’au moins 0,01 $'];
  if ($max < $min) return ['ok' => false, 'reason' => 'Le montant du premier doit être au moins égal à celui du dernier'];
  if ($max > ADMIN_TOP_PAY_MAX_CAP) return ['ok' => false, 'reason' => 'Montant du premier trop grand (5 $ au plus)'];
  return ['ok' => true, 'week' => $week, 'fromRank' => $from, 'max' => $max, 'min' => $min];
}

/**
 * Le plan : tous les classés à partir de fromRank, avec leur montant (calculé sur TOUTE la liste, payés compris,
 * pour que les montants ne bougent pas quand certains sont déjà payés), leur état dans le registre, et une
 * empreinte « sig » (semaine + paramètres + rang/joueur/montant) qui change si le classement bouge.
 */
function admin_top_pay_plan(array $db, array $p, ?int $now = null): array {
  if (!function_exists('orolado_top_week')) return ['ok' => false, 'reason' => 'Tournoi indisponible'];
  $wk = admin_top_pay_week($p['week'], $now);
  $st = orolado_top_scan($db, $wk);
  // 2026-10-26 (propriétaire) — Top 50 : on ne paie QUE les 50 premiers (rang 1 → 50), jamais au-delà, même si plus de
  // joueurs sont qualifiés. On garde d'abord le Top 50, puis on applique le rang de départ choisi.
  $rankAll = orolado_top_rank($db, $st);
  $top = array_slice($rankAll, 0, OROLADO_TOP_SHOW);
  $rank = array_values(array_filter($top, static fn($r) => (int) $r['rank'] >= $p['fromRank']));
  $amounts = (!empty($p['tiered']))
    ? admin_top_pay_amounts_tiered(count($rank), $p['max'], (float) ($p['mid'] ?? (defined('OROLADO_TOP_AUTO_MID') ? OROLADO_TOP_AUTO_MID : 0.10)), $p['min'], (int) ($p['tier'] ?? (defined('OROLADO_TOP_TIER') ? OROLADO_TOP_TIER : 10)))
    : admin_top_pay_amounts(count($rank), $p['max'], $p['min']);
  $led = admin_top_paid_read($wk['key']);
  $rows = [];
  $sig = [$wk['key'], $p['fromRank'], sprintf('%.2f', $p['max']), sprintf('%.2f', $p['min'])];
  $total = 0.0; $count = 0; $already = 0; $check = 0;
  foreach ($rank as $i => $r) {
    $uid = (string) $r['uid'];
    $who = admin_gift_who($db, $uid);
    $u = is_array($db['users'][$uid] ?? null) ? $db['users'][$uid] : [];
    $e = $led[$uid] ?? null;
    $state = 'todo';
    if (is_array($e) && !empty($e['pending'])) { $state = 'check'; $check++; }
    elseif (is_array($e) && !empty($e['ok'])) { $state = 'paid'; $already++; }
    $amt = $amounts[$i];
    if ($state === 'todo') { $total += $amt; $count++; }
    $sig[] = $r['rank'] . ':' . $uid . ':' . sprintf('%.2f', $amt);
    $rows[] = [
      'rank' => (int) $r['rank'], 'uid' => $uid,
      'payId' => $who['sb'] !== '' ? $who['sb'] : $uid,
      'id' => $who['id'], 'name' => $who['name'], 'email' => $who['email'],
      'publicId' => (string) ($u['publicId'] ?? ''),
      'points' => (int) $r['points'], 'amount' => $amt, 'state' => $state, 'paid' => admin_top_paid_label($e),
    ];
  }
  return [
    'ok' => true, 'week' => $wk['key'], 'weekStart' => $wk['start'], 'weekEnd' => $wk['end'], 'running' => time() <= $wk['end'],
    'fromRank' => $p['fromRank'], 'max' => $p['max'], 'min' => $p['min'],
    'rows' => $rows, 'count' => $count, 'total' => round($total, 2), 'already' => $already, 'check' => $check,
    'qualified' => count($rankAll), 'places' => count($top),
    'sig' => substr(hash('sha256', implode('|', $sig)), 0, 16),
  ];
}

/** Référence fixe d'un paiement du tournoi (semaine + joueur) : la caisse ne la crédite qu'une fois. */
function admin_top_ref(string $week, string $uid): string { return 'top_' . substr(hash('sha256', 'top|' . $week . '|' . $uid), 0, 24); }

/** Aperçu (rien n'est payé). */
function admin_top_pay_preview(array $req, ?array $db = null): array {
  $p = admin_top_pay_params($req);
  if (empty($p['ok'])) return $p;
  return admin_top_pay_plan($db ?? load_db(), $p);
}

/**
 * Paie, un par un, les joueurs « à payer » du plan. $pay($payId, $amount, $motif, $hint) doit renvoyer
 * ['ok' => true, …] ou ['ok' => false, 'reason' => …] (dans l'admin : admin_credit_player).
 * $limit > 0 : au plus $limit versements par appel (l'écran rappelle jusqu'à la fin, pour montrer l'avancement).
 * S'arrête au PREMIER refus. Jamais deux paiements en même temps (verrou), jamais deux fois le même joueur (registre).
 */
function admin_top_pay_run(array $req, callable $pay, int $limit = 0, ?array $db = null): array {
  if ((string) ($req['confirm'] ?? '') !== 'PAYER') return ['ok' => false, 'reason' => 'Confirmation manquante : tapez PAYER'];
  $p = admin_top_pay_params($req);
  if (empty($p['ok'])) return $p;
  $plan = admin_top_pay_plan($db ?? load_db(), $p);
  if (empty($plan['ok'])) return $plan;
  if (!empty($req['sig']) && (string) $req['sig'] !== $plan['sig']) {
    return ['ok' => false, 'reason' => 'Le classement ou les montants ont changé depuis l’aperçu : refaites « Aperçu » avant de payer.', 'changed' => true];
  }
  $key = $plan['week'];
  $lk = @fopen(admin_top_paid_file($key) . '.run.lock', 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) {
    if ($lk) fclose($lk);
    return ['ok' => false, 'reason' => 'Un paiement du tournoi est déjà en cours (autre onglet ?). Attendez qu’il finisse.'];
  }
  // 2026-12-01 (propriétaire : « le tournoi a payé 48 personnes seulement, ça doit payer les 50 ») — mode « skipFail » (paiement
  // automatique) : un joueur refusé par la caisse ne bloque plus les suivants. Il est noté (essais), réessayé aux paquets
  // suivants, et après 3 refus il est laissé de côté et signalé à l'admin (à payer à la main).
  $skipFail = !empty($req['skipFail']);
  if ($skipFail) {
    // Coupure pendant un crédit (paquet trop long, serveur relancé) : la ligne restait « en attente » et n'était JAMAIS payée.
    // Avec la référence fixe (top_…), la caisse ne crédite qu'une fois : après 15 min, on la remet « à payer » sans risque.
    admin_top_paid_with($key, static function (array &$led): void {
      foreach ($led as $u => $e) {
        if (!is_array($e) || empty($e['pending']) || empty($e['ref'])) continue;
        if ((int) strtotime((string) ($e['at'] ?? '')) > time() - 900) continue;
        $led[$u] = ['rank' => $e['rank'] ?? 0, 'amount' => $e['amount'] ?? 0, 'at' => date('c'), 'ok' => false, 'error' => 'coupure pendant le paiement, nouvel essai', 'tries' => (int) ($e['tries'] ?? 0) + 1];
      }
    });
    $plan = admin_top_pay_plan($db ?? load_db(), $p);
  }
  $led0 = $skipFail ? admin_top_paid_read($key) : [];
  $paid = 0; $sum = 0.0; $skipped = 0; $errors = []; $done = []; $mailFailed = []; $gaveUp = [];
  try {
    foreach ($plan['rows'] as $r) {
      if ($r['state'] !== 'todo') { $skipped++; continue; }
      if ($limit > 0 && $paid >= $limit) break;
      $uid = $r['uid'];
      $tries = (int) (($led0[$uid]['tries'] ?? 0));
      if ($skipFail && $tries >= 3) { $gaveUp[] = ['rank' => $r['rank'], 'id' => $r['id'], 'email' => $r['email'], 'amount' => (float) $r['amount'], 'reason' => (string) ($led0[$uid]['error'] ?? '')]; continue; }
      $amt = (float) $r['amount'];
      // Réservation dans le registre AVANT de payer (relu sous verrou : déjà payé entre-temps → on saute).
      $go = admin_top_paid_with($key, static function (array &$led) use ($uid, $r, $amt, $key): bool {
        $e = $led[$uid] ?? null;
        if (is_array($e) && (!empty($e['ok']) || !empty($e['pending']))) return false;
        $led[$uid] = ['rank' => $r['rank'], 'amount' => $amt, 'at' => date('c'), 'ok' => false, 'pending' => true, 'ref' => admin_top_ref($key, $uid), 'tries' => (int) ($e['tries'] ?? 0)];
        return true;
      });
      if (!$go) { $skipped++; continue; }
      $motif = 'Bonus tournoi démo — semaine ' . $key . ' — rang ' . $r['rank'];
      $GLOBALS['OROLADO_NOTIFY_LAST'] = null;
      try {
        $res = $pay($r['payId'], $amt, $motif, ['email' => $r['email'], 'publicId' => $r['publicId'], 'ref' => admin_top_ref($key, $uid)]);
      } catch (Throwable $e) {
        // Plantage pendant le crédit : on ne sait pas s'il est passé → la ligne reste « à vérifier » (jamais repayée seule).
        $errors[] = ['rank' => $r['rank'], 'id' => $r['id'], 'email' => $r['email'], 'amount' => $amt,
          'reason' => 'Erreur pendant le paiement (' . $e->getMessage() . ') : vérifiez le solde du joueur, puis marquez-le payé'];
        break;
      }
      $ok = is_array($res) && !empty($res['ok']);
      $reason = $ok ? '' : (string) (is_array($res) ? ($res['reason'] ?? 'Échec') : 'Échec');
      // E-mail au joueur (le même que pour un crédit à la main, envoyé par admin_credit_player) : noté, jamais bloquant.
      $nl = $GLOBALS['OROLADO_NOTIFY_LAST'] ?? null;
      $mail = $ok ? (is_array($nl) ? (string) ($nl['mail'] ?? 'none') : 'none') : '';
      admin_top_paid_with($key, static function (array &$led) use ($uid, $r, $amt, $ok, $reason, $mail, $tries): void {
        $led[$uid] = ['rank' => $r['rank'], 'amount' => $amt, 'at' => date('c'), 'ok' => $ok] + ($ok ? ['mail' => $mail] : ['error' => $reason, 'tries' => $tries + 1]);
      });
      if ($ok && $mail === 'failed') $mailFailed[] = $r['rank'];
      if (!$ok) {
        $errors[] = ['rank' => $r['rank'], 'id' => $r['id'], 'email' => $r['email'], 'amount' => $amt, 'reason' => $reason];
        if ($skipFail) continue; // automatique : on passe au suivant
        break; // à la main : on s'arrête au premier refus
      }
      $paid++; $sum += $amt;
      $done[] = ['rank' => $r['rank'], 'id' => $r['id'], 'amount' => $amt];
    }
  } finally {
    flock($lk, LOCK_UN);
    fclose($lk);
  }
  if (function_exists('admin_bust_cache')) admin_bust_cache();
  $left = admin_top_pay_plan($db ?? load_db(), $p);
  if ($skipFail) {
    $ledN = admin_top_paid_read($key); $todo = 0; $gaveUp = [];
    foreach ((array) ($left['rows'] ?? []) as $lr) {
      if ($lr['state'] !== 'todo') continue;
      if ((int) ($ledN[$lr['uid']]['tries'] ?? 0) >= 3) $gaveUp[] = ['rank' => $lr['rank'], 'id' => $lr['id'], 'email' => $lr['email'], 'amount' => (float) $lr['amount'], 'reason' => (string) ($ledN[$lr['uid']]['error'] ?? '')];
      else $todo++;
    }
    return [
      'ok' => true, 'week' => $key, 'paid' => $paid, 'total' => round($sum, 2), 'skipped' => $skipped, 'errors' => $errors, 'gaveUp' => $gaveUp,
      'done' => $done, 'remaining' => $todo, 'more' => $todo > 0, 'mailFailed' => $mailFailed,
      'qualified' => (int) ($left['qualified'] ?? 0), 'places' => (int) ($left['places'] ?? 0),
      'paidAll' => count(array_filter($left['rows'] ?? [], static fn($x) => $x['state'] === 'paid')), 'reason' => '',
    ];
  }
  return [
    'ok' => !$errors, 'week' => $key, 'paid' => $paid, 'total' => round($sum, 2), 'skipped' => $skipped, 'errors' => $errors,
    'done' => $done, 'remaining' => (int) ($left['count'] ?? 0), 'remainingTotal' => (float) ($left['total'] ?? 0),
    'more' => !$errors && (int) ($left['count'] ?? 0) > 0, 'mailFailed' => $mailFailed,
    'reason' => $errors ? ('Arrêt au rang ' . $errors[0]['rank'] . ' (' . $errors[0]['id'] . ') : ' . $errors[0]['reason']) : '',
  ];
}

/** Marque des rangs comme « déjà payés à la main » (sans rien verser) : ils ne seront jamais payés par le bouton. */
function admin_top_pay_mark(array $req, ?array $db = null): array {
  $week = (string) ($req['week'] ?? 'cur') === 'prev' ? 'prev' : 'cur';
  $ranks = array_values(array_unique(array_filter(array_map('intval', (array) ($req['ranks'] ?? [])), static fn($n) => $n >= 1)));
  if (!$ranks) return ['ok' => false, 'reason' => 'Aucun rang à marquer'];
  $db = $db ?? load_db();
  $wk = admin_top_pay_week($week);
  $byRank = [];
  // Top 50 seulement : on ne marque que des rangs réellement récompensés (1 → 50).
  foreach (array_slice(orolado_top_rank($db, orolado_top_scan($db, $wk)), 0, OROLADO_TOP_SHOW) as $r) $byRank[(int) $r['rank']] = (string) $r['uid'];
  $marked = []; $already = []; $missing = [];
  admin_top_paid_with($wk['key'], static function (array &$led) use ($ranks, $byRank, &$marked, &$already, &$missing): void {
    foreach ($ranks as $n) {
      $uid = $byRank[$n] ?? '';
      if ($uid === '') { $missing[] = $n; continue; }
      $e = $led[$uid] ?? null;
      if (is_array($e) && !empty($e['ok'])) { $already[] = $n; continue; }
      $led[$uid] = ['rank' => $n, 'amount' => 0, 'at' => date('c'), 'ok' => true, 'manual' => true]
        + (is_array($e) && !empty($e['pending']) ? ['wasPending' => true] : []);
      $marked[] = $n;
    }
  });
  if (function_exists('admin_bust_cache')) admin_bust_cache();
  return ['ok' => true, 'week' => $wk['key'], 'marked' => $marked, 'already' => $already, 'missing' => $missing];
}

/* -------------------------------------------------------------------------------------------------------------------
 * 2026-10-22 (propriétaire) — « 🎁 Bonus à tous » : le même petit bonus (ex. 0,20 $) à TOUS les joueurs, par le même
 * crédit que « Ajuster » (admin_credit_player : solde réel + e-mail « Vous avez reçu … » dans sa langue).
 * Registre data/bonus_all_<jour>-<cents>.json : un même jour, un même montant n'est JAMAIS versé deux fois au même joueur
 * (double clic, page rechargée, deux onglets). Exclus : comptes de la maison / admin, suspendus, bannis, supprimés.
 * ------------------------------------------------------------------------------------------------------------------- */
const ADMIN_ALL_PAY_MAX = 5.0;

function admin_all_paid_file(string $key): string {
  return rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'bonus_all_' . preg_replace('/[^0-9a-z-]/', '', $key) . '.json';
}

function admin_all_pay_params(array $req, ?int $now = null): array {
  $raw = str_replace(',', '.', trim((string) ($req['amount'] ?? '')));
  if ($raw === '' || !is_numeric($raw)) return ['ok' => false, 'reason' => 'Montant invalide'];
  $amt = round((float) $raw, 2);
  if ($amt < 0.01) return ['ok' => false, 'reason' => 'Le montant doit être d’au moins 0,01 $'];
  if ($amt > ADMIN_ALL_PAY_MAX) return ['ok' => false, 'reason' => 'Montant trop grand (5 $ au plus par joueur)'];
  // 2026-12-27 (propriétaire) : « Bonus spécial francophones » (fêtes) — registre à part : même jour + même montant = jamais 2 fois.
  $group = (string) ($req['group'] ?? '') === 'fr' ? 'fr' : 'all';
  return ['ok' => true, 'amount' => $amt, 'group' => $group, 'key' => gmdate('Ymd', $now ?? time()) . '-' . (int) round($amt * 100) . ($group === 'fr' ? '-fr' : '')];
}

/** Joueurs à qui verser : [['id' => uuid, 'email', 'name', 'publicId']] ; $players = liste des profils (admin_profiles()). */
function admin_all_pay_players(array $players, callable $isHouse, ?array &$why = null, string $group = 'all'): array {
  // 2026-11-28 (propriétaire : « 3046 inscrits mais 2183 à payer, pourquoi ? ») : chaque compte laissé de côté est COMPTÉ
  // par raison ($why), et l'Aperçu l'affiche. Rien ne change sur qui est payé.
  $out = []; $seen = []; $why = ['house' => 0, 'role' => 0, 'noid' => 0, 'partner' => 0, 'dup' => 0];
  $loc = function_exists('admin_local_db') ? (admin_local_db()['users'] ?? []) : [];
  // 2026-11-28 : un joueur payé quand il n'avait pas encore de caisse (id u_…) reçoit alors un id de caisse (UUID) : on garde
  // les deux noms (« alt ») pour ne JAMAIS le compter « pas encore payé » et le payer deux fois.
  $sb2u = []; foreach ($loc as $lid => $lu) if (is_array($lu) && !empty($lu['sbId'])) $sb2u[(string) $lu['sbId']] = (string) $lid;
  foreach ($players as $p) {
    if (!is_array($p)) continue;
    $id = (string) ($p['id'] ?? '');
    $em = strtolower(trim((string) ($p['email'] ?? '')));
    if ($isHouse($id, $p) || ($em !== '' && function_exists('orolado_is_reserved_admin_email') && orolado_is_reserved_admin_email($em))) { $why['house']++; continue; }
    if (in_array(strtolower((string) ($p['role'] ?? '')), ['suspended', 'banned', 'deleted', 'admin'], true)) { $why['role']++; continue; }
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
      // 2026-11-28 (propriétaire) : un joueur inscrit par e-mail qui n'a JAMAIS déposé n'a pas encore de caisse (id u_…, créée au
      // 1er dépôt) : il reçoit AUSSI le bonus — admin_credit_player lui crée sa caisse au moment du crédit.
      if (is_array($loc[$id] ?? null) && !empty($loc[$id]['partner'])) { $why['partner']++; continue; }
      if (!str_starts_with($id, 'u_') || !is_array($loc[$id] ?? null) || !filter_var($em, FILTER_VALIDATE_EMAIL) || str_ends_with($em, '.local') || str_ends_with($em, '.invalid')) { $why['noid']++; continue; }
    }
    if ($group === 'fr' && !(function_exists('admin_profile_is_fr') && admin_profile_is_fr($p))) { $why['notfr'] = ($why['notfr'] ?? 0) + 1; continue; } // jamais « tout le monde » par erreur
    if (isset($seen[$id])) { $why['dup']++; continue; }
    $seen[$id] = 1;
    $alt = str_starts_with($id, 'u_') ? (string) ($loc[$id]['sbId'] ?? '') : (string) ($sb2u[$id] ?? '');
    $out[] = ['id' => $id, 'email' => $em, 'name' => trim((string) ($p['name'] ?? '')), 'publicId' => (string) ($p['publicId'] ?? ''), 'alt' => $alt];
  }
  return $out;
}

/** Aperçu : combien de joueurs, total, déjà payés aujourd'hui avec ce montant. */
function admin_all_pay_preview(array $req, array $players, ?int $now = null, array $why = []): array {
  $p = admin_all_pay_params($req, $now);
  if (empty($p['ok'])) return $p;
  $led = admin_gift_json(admin_all_paid_file($p['key']));
  $todo = 0; $paid = 0; $check = 0; $mail = 0; $skip = 0;
  foreach ($players as $r) {
    $e = $led[$r['id']] ?? (($r['alt'] ?? '') !== '' ? ($led[$r['alt']] ?? null) : null);
    if (is_array($e) && !empty($e['pending'])) $check++;
    elseif (is_array($e) && !empty($e['ok'])) $paid++;
    elseif (is_array($e) && !empty($e['skip'])) $skip++;
    else { $todo++; if ($r['email'] !== '') $mail++; }
  }
  return ['ok' => true, 'key' => $p['key'], 'amount' => $p['amount'], 'group' => $p['group'], 'players' => count($players), 'count' => $todo, 'withMail' => $mail,
    'total' => round($todo * $p['amount'], 2), 'already' => $paid, 'check' => $check, 'skip' => $skip, 'why' => $why];
}

/**
 * Verse, un par un, au plus $limit joueurs (l'écran rappelle tant que « more »). Réservation dans le registre AVANT le
 * crédit ; plantage pendant le crédit → « à vérifier », jamais reversé tout seul. S'arrête au premier refus.
 */
/** 2026-11-28 (propriétaire : « plus rapide ») : l'envoi en arrière-plan tourne sur ADMIN_ALL_LANES voies en même temps ;
 *  chaque joueur appartient toujours à la même voie (crc32 de son id). Le registre (réservation sous verrou) garantit qu'un
 *  joueur n'est jamais payé deux fois, même si deux voies le voyaient. */
const ADMIN_ALL_LANES = 16; // 2026-12-07 (propriétaire : « moins de 10 minutes ») : 16 voies en même temps (avant 4)
function admin_all_lane_of(string $id): int { return (int) (sprintf('%u', crc32($id)) % ADMIN_ALL_LANES); }
function admin_all_pay_run(array $req, array $players, callable $pay, int $limit = 5, ?int $now = null, int $maxSec = 20, int $lane = -1): array {
  if ((string) ($req['confirm'] ?? '') !== 'PAYER') return ['ok' => false, 'reason' => 'Confirmation manquante : tapez PAYER'];
  $p = admin_all_pay_params($req, $now);
  if (empty($p['ok'])) return $p;
  $key = $p['key']; $amt = $p['amount']; $file = admin_all_paid_file($key);
  if ($lane >= 0) $players = array_values(array_filter($players, static fn($r) => admin_all_lane_of((string) $r['id']) === $lane));
  $lk = @fopen($file . '.run.lock' . ($lane >= 0 ? '.' . $lane : ''), 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) {
    if ($lk) fclose($lk);
    return ['ok' => false, 'busy' => true, 'reason' => 'Un envoi du bonus est déjà en cours (autre onglet ?). Attendez qu’il finisse.'];
  }
  $paid = 0; $errors = []; $mailFailed = 0; $t0 = microtime(true);
  $GLOBALS['OROLADO_BONUS_KIND'] = (string) ($req['style'] ?? '') === 'fete' ? 'fete' : 'bonus'; // 2026-12-27 : e-mail « Cadeau de fête 🎉 »
  $GLOBALS['OROLADO_BULK_CREDIT'] = true; // v3556 : pas de rechargement de toute la liste après chaque joueur
  try {
    // 2026-11-28 : registre lu UNE fois par paquet (avant : relu sous verrou pour chaque joueur, même déjà payé → de plus en
    // plus lent, puis presque bloqué vers 2 400 joueurs). La réservation sous verrou reste là pour les joueurs à payer.
    $seenLed = admin_gift_json($file);
    foreach ($players as $r) {
      if ($paid >= $limit || microtime(true) - $t0 > $maxSec) break;
      $uid = $r['id']; $alt = (string) ($r['alt'] ?? '');
      if (isset($seenLed[$uid]) || ($alt !== '' && isset($seenLed[$alt]))) continue;
      $go = admin_gift_led_with($file, static function (array &$led) use ($uid, $amt, $alt): bool {
        if (isset($led[$uid]) || ($alt !== '' && isset($led[$alt]))) return false;
        $led[$uid] = ['amount' => $amt, 'at' => date('c'), 'ok' => false, 'pending' => true];
        return true;
      });
      if (!$go) continue;
      $GLOBALS['OROLADO_NOTIFY_LAST'] = null;
      try {
        $res = $pay($uid, $amt, 'Bonus offert à tous', ['email' => $r['email'], 'publicId' => $r['publicId']]);
      } catch (Throwable $e) {
        $errors[] = ['id' => $uid, 'email' => $r['email'], 'reason' => 'Erreur pendant le crédit (' . $e->getMessage() . ') : vérifiez le solde du joueur'];
        break;
      }
      $ok = is_array($res) && !empty($res['ok']);
      $reason = $ok ? '' : (string) (is_array($res) ? ($res['reason'] ?? 'Échec') : 'Échec');
      $nl = $GLOBALS['OROLADO_NOTIFY_LAST'] ?? null;
      $mail = $ok ? (is_array($nl) ? (string) ($nl['mail'] ?? 'none') : 'none') : '';
      $soft = !$ok && !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uid); // 2026-11-28 : caisse impossible à créer pour un non-déposant → on passe au suivant
      admin_gift_led_with($file, static function (array &$led) use ($uid, $amt, $ok, $reason, $mail, $soft): void {
        if ($ok) $led[$uid] = ['amount' => $amt, 'at' => date('c'), 'ok' => true, 'mail' => $mail];
        elseif ($soft) $led[$uid] = ['amount' => $amt, 'at' => date('c'), 'ok' => false, 'skip' => true, 'reason' => mb_substr($reason, 0, 120)]; // rien versé ; retenté un autre jour
        else unset($led[$uid]); // refusé (rien versé) : pourra être retenté
      });
      if ($soft) continue;
      if (!$ok) { $errors[] = ['id' => $uid, 'email' => $r['email'], 'reason' => $reason]; break; }
      if ($mail === 'failed') $mailFailed++;
      $paid++;
    }
  } finally {
    if (function_exists('admin_bulk_json_flush')) admin_bulk_json_flush(); // 2026-12-07 : copie locale écrite d'un coup (voir admin.php)
    $GLOBALS['OROLADO_BULK_CREDIT'] = false;
    unset($GLOBALS['OROLADO_BONUS_KIND']);
    unset($GLOBALS['OROLADO_BULK_DB']);
    flock($lk, LOCK_UN);
    fclose($lk);
  }
  if (function_exists('admin_bust_cache')) admin_bust_cache();
  $left = admin_all_pay_preview($req, $players, $now); // (voie : seulement ses joueurs)
  return ['ok' => !$errors, 'paid' => $paid, 'total' => round($paid * $amt, 2), 'mailFailed' => $mailFailed, 'errors' => $errors,
    'remaining' => (int) ($left['count'] ?? 0), 'more' => !$errors && (int) ($left['count'] ?? 0) > 0, 'lane' => $lane,
    'reason' => $errors ? ('Arrêt (' . ($errors[0]['email'] ?: $errors[0]['id']) . ') : ' . $errors[0]['reason']) : ''];
}

/*
 * Envoi EN ARRIÈRE-PLAN (propriétaire : « je ne peux pas rester sur la page ») : l'admin lance, peut fermer la page.
 * data/bonus_all_job.json garde l'envoi en cours ; le serveur s'appelle lui-même (127.0.0.1, jeton secret de l'envoi)
 * par paquets de ~15 s jusqu'à la fin. Si la chaîne s'arrête (redémarrage…), la page admin la relance (état > 60 s).
 */
function admin_all_job_file(): string {
  return rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'bonus_all_job.json';
}
function admin_all_job_read(): array { return admin_gift_json(admin_all_job_file()); }
function admin_all_job_update(callable $fn) { return admin_gift_led_with(admin_all_job_file(), $fn); }

/** Nouvel envoi (refusé si un autre tourne encore). */
function admin_all_job_start(array $req, string $adminUid, string $adminEmail, ?int $now = null): array {
  if ((string) ($req['confirm'] ?? '') !== 'PAYER') return ['ok' => false, 'reason' => 'Confirmation manquante : tapez PAYER'];
  $p = admin_all_pay_params($req, $now);
  if (empty($p['ok'])) return $p;
  $now = $now ?? time();
  $token = bin2hex(random_bytes(16));
  $busy = admin_all_job_update(static function (array &$j) use ($p, $now, $token, $adminUid, $adminEmail): bool {
    if (!empty($j['active']) && (int) ($j['lastAt'] ?? 0) > $now - 120) return true;
    $j = ['key' => $p['key'], 'amount' => $p['amount'], 'group' => $p['group'], 'style' => (string) ($req['style'] ?? '') === 'fete' ? 'fete' : 'bonus', 'token' => $token, 'active' => true, 'uid' => $adminUid, 'by' => $adminEmail,
      'startedAt' => $now, 'lastAt' => $now, 'paid' => 0, 'total' => 0.0, 'mailFailed' => 0, 'reason' => '', 'finishedAt' => 0];
    return false;
  });
  if ($busy) return ['ok' => false, 'reason' => 'Un envoi du bonus est déjà en cours. Attendez qu’il finisse (ou mettez-le en pause).'];
  if (function_exists('orolado_bonus_all_marker')) @touch(orolado_bonus_all_marker());
  return ['ok' => true, 'token' => $token];
}

/** État pour la page (sans le jeton). */
function admin_all_job_status(): array {
  $j = admin_all_job_read();
  if (!$j) return ['job' => false];
  $tokHash = hash('sha256', (string) ($j['token'] ?? ''));
  unset($j['token'], $j['uid']);
  // compteur en direct : lu dans le registre (avance joueur par joueur, pas seulement à la fin d'un paquet)
  $led = admin_gift_json(admin_all_paid_file((string) ($j['key'] ?? '')));
  $ok = 0; $pend = 0; foreach ($led as $e) { if (is_array($e) && !empty($e['ok'])) $ok++; elseif (is_array($e) && !empty($e['pending'])) $pend++; }
  // 2026-12-07 (propriétaire : « 3 374 inscrits mais il en reste 184 ? ») : « il en reste » = TOUS les joueurs pas encore traités,
  // comptés sur la liste complète de l'envoi (avant : le reste d'UNE seule voie sur 16, donc ~16 fois trop petit).
  $snap = rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'bonus_all_players.json';
  $sj = is_file($snap) ? json_decode((string) @file_get_contents($snap), true) : null;
  if (is_array($sj) && hash_equals((string) ($sj['tok'] ?? ''), $tokHash) && is_array($sj['list'] ?? null)) {
    $left = 0;
    foreach ($sj['list'] as $r) {
      $id = (string) ($r['id'] ?? ''); $alt = (string) ($r['alt'] ?? '');
      if ($id !== '' && !isset($led[$id]) && ($alt === '' || !isset($led[$alt]))) $left++;
    }
    $j['remaining'] = $left;
    $j['eligible'] = count($sj['list']);
  }
  $j['paid'] = max((int) ($j['paid'] ?? 0), $ok);
  $j['check'] = $pend;
  $j['total'] = round(max((float) ($j['total'] ?? 0), $ok * (float) ($j['amount'] ?? 0)), 2);
  return ['job' => true] + $j;
}

/** Un paquet en arrière-plan ; renvoie 'next' (relancer), 'busy', 'done', 'stop' ou 'bad'. */
function admin_all_job_step(string $token, array $players, callable $pay, ?int $now = null, int $limit = 200, int $maxSec = 10, int $lane = -1): string { // 2026-11-28 : paquets bornés par le TEMPS (10 s), plus par 10 joueurs
  $j = admin_all_job_read();
  if (!$j || empty($j['active']) || !hash_equals((string) ($j['token'] ?? ''), $token)) return 'bad';
  admin_all_job_update(static function (array &$x) use ($token): void { if (hash_equals((string) ($x['token'] ?? ''), $token)) $x['lastAt'] = time(); });
  if (function_exists('orolado_bonus_all_marker')) @touch(orolado_bonus_all_marker());
  $r = admin_all_pay_run(['amount' => (string) $j['amount'], 'group' => (string) ($j['group'] ?? 'all'), 'style' => (string) ($j['style'] ?? 'bonus'), 'confirm' => 'PAYER'], $players, $pay, $limit, $now, $maxSec, $lane);
  // voie finie : la tâche n'est finie que si TOUS les joueurs sont payés (les autres voies peuvent encore travailler)
  $allLeft = $lane >= 0 && empty($r['more']) && !empty($r['ok']) ? (int) (admin_all_pay_preview(['amount' => (string) $j['amount'], 'group' => (string) ($j['group'] ?? 'all')], $players, $now)['count'] ?? 0) : null;
  if ($allLeft !== null && $allLeft > 0) {
    admin_all_job_update(static function (array &$x) use ($token, $r): void { if (hash_equals((string) ($x['token'] ?? ''), $token)) { $x['paid'] = (int) ($x['paid'] ?? 0) + (int) $r['paid']; $x['total'] = round((float) ($x['total'] ?? 0) + (float) $r['total'], 2); $x['lastAt'] = time(); } });
    return 'idle';
  } // v3557 : paquets COURTS (une demande trop longue est coupée par l'hébergeur en plein versement)
  if (!empty($r['busy'])) return 'busy';
  $out = 'next';
  admin_all_job_update(static function (array &$x) use ($token, $r, &$out): void {
    if (!hash_equals((string) ($x['token'] ?? ''), $token)) { $out = 'bad'; return; }
    $x['paid'] = (int) ($x['paid'] ?? 0) + (int) $r['paid'];
    $x['total'] = round((float) ($x['total'] ?? 0) + (float) $r['total'], 2);
    $x['mailFailed'] = (int) ($x['mailFailed'] ?? 0) + (int) $r['mailFailed'];
    $x['remaining'] = (int) $r['remaining'];
    $x['lastAt'] = time();
    if (empty($r['ok'])) { $x['active'] = false; $x['reason'] = 'Arrêt : ' . (string) $r['reason']; $out = 'stop'; }
    elseif (empty($r['more'])) { $x['active'] = false; $x['finishedAt'] = time(); $x['reason'] = 'Terminé : tout le monde a reçu.'; $out = 'done'; }
    elseif (empty($x['active'])) $out = 'stop'; // mis en pause pendant le paquet
  });
  if (function_exists('orolado_bonus_all_marker')) { if ($out === 'next') @touch(orolado_bonus_all_marker()); elseif ($out !== 'busy') @unlink(orolado_bonus_all_marker()); }
  return $out;
}

/**
 * 2026-11-09 (propriétaire : « un signe bien visible pour reconnaître les joueurs venus par affiliation ») —
 * qui est affilié (a invité des amis) et qui est venu par affiliation (et invité par qui), retrouvé quel que soit
 * l'identifiant utilisé par la liste (id local u_…, id Supabase ou e-mail). Lecture seule, gardé 60 s en cache.
 * Retour : ['aff' => [clé => nb d'amis], 'ref' => [clé => ['by' => ID public du parrain, 'byId' => id à ouvrir]]]
 */
function admin_aff_marks(): array {
  $c = admin_cache_get('aff_marks_v1', 60);
  if (is_array($c) && isset($c['aff'], $c['ref'])) return $c;
  $out = ['aff' => [], 'ref' => []];
  if (!function_exists('orolado_aff_read') || !function_exists('orolado_aff_owner_name')) return $out;
  $db = admin_local_db();
  $users = $db['users'] ?? [];
  if (!is_iterable($users)) $users = [];
  $keysOf = static function (string $uid, array $u): array {
    $k = [$uid];
    if (!empty($u['sbId'])) $k[] = (string) $u['sbId'];
    $em = strtolower(trim((string) ($u['email'] ?? '')));
    if ($em !== '') $k[] = 'mail:' . $em;
    return $k;
  };
  $dir = function_exists('orolado_aff_dir') ? orolado_aff_dir() : '';
  $nAff = 0; $nRef = 0;
  foreach ($users as $uid => $u) {
    $uid = (string) $uid;
    if (!is_array($u)) continue;
    if ($dir !== '' && !is_file($dir . DIRECTORY_SEPARATOR . orolado_aff_owner_name($uid) . '.json')) continue;
    $friends = [];
    if (function_exists('orolado_aff_fr_lines')) { orolado_aff_migrate($uid); foreach (orolado_aff_fr_lines($uid) as $l) $friends[] = ['uid' => (string) $l['u']]; }
    if (!$friends) continue;
    $nAff++; $nRef += count($friends);
    foreach ($keysOf($uid, $u) as $k) $out['aff'][$k] = count($friends);
    $by = (string) ($u['publicId'] ?? '') !== '' ? (string) $u['publicId'] : ((string) ($u['email'] ?? '') ?: $uid);
    $byId = (string) ($u['sbId'] ?? '') !== '' ? (string) $u['sbId'] : $uid;
    foreach ($friends as $f) {
      $fu = (string) ($f['uid'] ?? '');
      if ($fu === '') continue;
      $fr = is_array($users[$fu] ?? null) ? $users[$fu] : [];
      foreach ($keysOf($fu, $fr) as $k) $out['ref'][$k] = ['by' => $by, 'byId' => $byId];
    }
  }
  $out['nAff'] = $nAff; $out['nRef'] = $nRef;
  admin_cache_set('aff_marks_v1', $out);
  return $out;
}

/** Le signe affiliation d'un joueur (id de la liste + son e-mail si connu), ou null. */
function admin_aff_tag(array $marks, string $id, string $email = ''): ?array {
  $keys = [$id];
  $em = strtolower(trim($email));
  if ($em !== '') $keys[] = 'mail:' . $em;
  $t = [];
  foreach ($keys as $k) {
    if ($k === '' || $k === 'mail:') continue;
    if (!isset($t['aff']) && isset($marks['aff'][$k])) $t['aff'] = (int) $marks['aff'][$k];
    if (!isset($t['ref']) && isset($marks['ref'][$k])) $t['ref'] = $marks['ref'][$k];
  }
  return $t ?: null;
}

/*
 * 2026-12-01 (propriétaire : « un gros bouton sérieux dans mon admin pour suivre tous mes partenaires, les managers, un peu de tout ») —
 * page « 🏆 Partenaires » : chiffres de tout le programme (aujourd'hui, 7 jours, 30 jours, depuis le début), chaque partenaire
 * (codes, liens, clics, inscrits, déposants, 1ers dépôts, dépôts, mises, revenu maison, gagné, retiré, disponible), les managers
 * et leurs partenaires, et les derniers joueurs amenés. Lecture seule.
 */
function admin_ptx_payload(array $req): array {
  if (!function_exists('orolado_pro_wallet') || !function_exists('orolado_partner_daily')) return ['ok' => false, 'reason' => 'Site partenaires absent'];
  $db = load_db();
  $users = $db['users'] ?? [];
  if (!is_iterable($users)) $users = [];
  $Z = ['clicks' => 0, 'reg' => 0, 'ftd' => 0, 'ftdSum' => 0.0, 'depN' => 0, 'dep' => 0.0];
  $T = ['today' => $Z, 'd7' => $Z, 'd30' => $Z, 'all' => $Z + ['staked' => 0.0, 'ngr' => 0.0]];
  $money = ['earned' => 0.0, 'withdrawn' => 0.0, 'available' => 0.0, 'pending' => 0.0, 'mgrEarned' => 0.0];
  $partners = []; $managers = []; $recent = []; $seen = []; $nCodes = 0; $nLinks = 0; $noPay = 0; $auto = 0;
  if (function_exists('orolado_aff_build_indexes')) orolado_aff_build_indexes($db);
  foreach ($users as $uid => $u) {
    $uid = (string) $uid;
    if (!is_file(orolado_aff_dir() . DIRECTORY_SEPARATOR . orolado_aff_pro_name($uid) . '.json')) continue;
    $home = function_exists('orolado_aff_home') ? orolado_aff_home($db, $uid) : $uid;
    if (isset($seen[$home])) continue; $seen[$home] = true;
    $pro = orolado_aff_pro_get($home);
    if (empty($pro['pro'])) continue;
    $user = is_array($db['users'][$home] ?? null) ? $db['users'][$home] : (is_array($u) ? $u : []);
    $user['id'] = $home;
    try { $w = orolado_pro_wallet($db, $home); $st = orolado_partner_daily($db, $user, 0, 30); } catch (Throwable $e) { continue; }
    if (empty($st['ok'])) continue;
    $p = ['today' => $Z, 'd7' => $Z, 'd30' => $Z];
    foreach ((array) $st['rows'] as $i => $r) {
      foreach ($Z as $k => $_) {
        $v = $r[$k] ?? 0;
        if ($i === 0) $p['today'][$k] += $v;
        if ($i < 7) $p['d7'][$k] += $v;
        $p['d30'][$k] += $v;
      }
    }
    $all = (array) $st['all'];
    foreach (['today', 'd7', 'd30'] as $k) foreach ($Z as $kk => $_) $T[$k][$kk] += $p[$k][$kk];
    foreach ($Z as $kk => $_) $T['all'][$kk] += $all[$kk] ?? 0;
    $T['all']['staked'] += (float) ($st['tot']['staked'] ?? 0); $T['all']['ngr'] += (float) ($st['tot']['ngr'] ?? 0);
    $codes = orolado_aff_codes($home, $db);
    $nc = 1 + count($codes['custom']); $nCodes += $nc;
    $nl = count(array_filter((array) ($pro['links'] ?? []), static fn($x) => is_array($x) && empty($x['off']))); $nLinks += $nl;
    $earned = (float) $w['earned'] + (float) ($w['mgr']['earned'] ?? 0);
    $wdn = (float) $w['withdrawn'] + (float) ($w['mgr']['paid'] ?? 0);
    $money['earned'] += $earned; $money['withdrawn'] += $wdn; $money['available'] += (float) $w['available'];
    $money['pending'] += (float) $w['pending']; $money['mgrEarned'] += (float) ($w['mgr']['earned'] ?? 0);
    $who = admin_gift_who($db, $home);
    $pt = (string) ($pro['payTo'] ?? ''); if ($pt === '') $noPay++;
    if (!empty($pro['auto'])) $auto++;
    $mg = (string) ($pro['mgr'] ?? ''); $mgW = $mg !== '' ? admin_gift_who($db, $mg) : null;
    $partners[] = [
      'userId' => $who['sb'] !== '' ? $who['sb'] : $who['id'], 'id' => $who['id'], 'name' => $who['name'], 'email' => $who['email'],
      'since' => admin_gift_date($pro['at'] ?? ''), 'sinceTs' => (int) strtotime((string) ($pro['at'] ?? '')),
      'code' => (string) $codes['default'], 'codes' => $nc, 'codesOff' => count($codes['off']), 'links' => $nl,
      'clicks' => (int) ($all['clicks'] ?? 0), 'reg' => (int) ($all['reg'] ?? 0), 'ftd' => (int) ($all['ftd'] ?? 0),
      'ftdSum' => (float) ($all['ftdSum'] ?? 0), 'dep' => (float) ($all['dep'] ?? 0), 'reg30' => $p['d30']['reg'], 'ftd30' => $p['d30']['ftd'], 'dep30' => orolado_money($p['d30']['dep']),
      'staked' => (float) ($st['tot']['staked'] ?? 0), 'ngr' => (float) ($st['tot']['ngr'] ?? 0),
      'earned' => orolado_money($earned), 'withdrawn' => orolado_money($wdn), 'available' => (float) $w['available'], 'pending' => (float) $w['pending'],
      'payTo' => $pt !== '' ? (admin_gift_who($db, $pt)['id'] ?? '') : '', 'auto' => !empty($pro['auto']),
      'pct' => (int) ($w['pct'] ?? 60), 'uid' => $home,
      'subs' => (int) ($w['mgr']['subs'] ?? 0), 'mgrEarned' => (float) ($w['mgr']['earned'] ?? 0), 'by' => $mgW ? $mgW['id'] . ($mgW['name'] !== '' ? ' ' . $mgW['name'] : '') : '',
    ];
    if ((int) ($w['mgr']['subs'] ?? 0) > 0) {
      $sv = orolado_pro_subs_view($db, $home);
      $managers[] = ['id' => $who['id'], 'name' => $who['name'], 'userId' => $who['sb'] !== '' ? $who['sb'] : $who['id'], 'pct' => (int) $sv['pct'],
        'earned' => (float) $sv['wallet']['earned'], 'paid' => (float) $sv['wallet']['paid'], 'available' => (float) $sv['wallet']['available'], 'subs' => $sv['rows']];
    }
    foreach (array_slice(orolado_aff_friends($home, $db), -60) as $f) {
      $fw = admin_gift_who($db, (string) $f['uid']);
      $recent[] = ['t' => (int) strtotime((string) $f['at']), 'at' => admin_gift_date($f['at']), 'player' => $fw['id'], 'pname' => $fw['name'] !== '' ? $fw['name'] : (string) $f['name'],
        'userId' => $fw['sb'] !== '' ? $fw['sb'] : $fw['id'], 'partner' => $who['id'] . ($who['name'] !== '' ? ' ' . $who['name'] : ''), 'code' => (string) $f['code'],
        'paid' => !empty($f['paid']), 'dep' => (float) $f['deposit']];
    }
  }
  if (function_exists('orolado_aff_clear_indexes')) orolado_aff_clear_indexes();
  usort($partners, static fn($a, $b) => [$b['earned'], $b['reg']] <=> [$a['earned'], $a['reg']]);
  usort($managers, static fn($a, $b) => $b['earned'] <=> $a['earned']);
  usort($recent, static fn($a, $b) => $b['t'] <=> $a['t']);
  $recent = array_slice($recent, 0, 100);
  foreach ($T as $k => $v) { foreach (['ftdSum', 'dep', 'staked', 'ngr'] as $mk) if (isset($T[$k][$mk])) $T[$k][$mk] = orolado_money($T[$k][$mk]); }
  foreach ($money as $k => $v) $money[$k] = orolado_money($v);
  $new7 = 0; foreach ($partners as $p) if ($p['sinceTs'] > time() - 7 * 86400) $new7++;
  return ['ok' => true, 'at' => date('d/m/Y H:i'), 'n' => count($partners), 'new7' => $new7, 'nMgr' => count($managers), 'codes' => $nCodes, 'links' => $nLinks,
    'noPay' => $noPay, 'auto' => $auto, 'periods' => $T, 'money' => $money, 'partners' => $partners, 'managers' => $managers, 'recent' => $recent,
    'pct' => 60, 'mgrPct' => (int) round(OROLADO_PRO_MGR_PCT * 100)];
}

/*
 * 2026-12-01 (propriétaire : « quand je clique sur un partenaire, je veux voir toute sa fiche : tous ses codes, ses liens, ses
 * joueurs… pour le suivre de près et éviter les triches ») — fiche complète d'UN partenaire pro (lecture seule).
 */
/* 2026-12-01 (propriétaire) : « Pourquoi ce joueur n'est pas relié ? » — l'admin tape l'e-mail du joueur : on dit à qui il est relié,
   ou, pour chaque code actif du partenaire, la raison exacte du refus (vérification seulement, rien n'est écrit). */
function admin_ptx_why(array $req): array {
  if (!function_exists('orolado_aff_attach')) return ['ok' => false, 'reason' => 'Site partenaires absent'];
  $db = load_db();
  $uid = (string) ($req['uid'] ?? '');
  $em = strtolower(trim((string) ($req['email'] ?? '')));
  $pl = $em !== '' ? find_user_any($db, $em) : null;
  if (!is_array($pl)) return ['ok' => true, 'msg' => 'Aucun compte joueur avec cet e-mail.'];
  $pid = (string) ($pl['id'] ?? '');
  foreach (orolado_aff_live_ids($db, $pid) as $nid) {
    $inv = (string) (orolado_aff_read(orolado_aff_inv_name($nid))['inviter'] ?? '');
    if ($inv !== '') { $w = admin_gift_who($db, $inv); $mine = in_array($inv, orolado_aff_group($db, $uid, false)['ids'] ?: [$uid], true);
      return ['ok' => true, 'msg' => $mine ? 'Ce joueur EST relié à ce partenaire (code ' . (string) (orolado_aff_read(orolado_aff_inv_name($nid))['code'] ?? '?') . ').' : 'Ce joueur est déjà relié à un AUTRE parrain : ' . ($w ? $w['name'] . ' ' . $w['email'] : $inv) . '.']; }
  }
  $cs = orolado_aff_codes($uid, $db); $codes = array_values(array_filter(array_merge([(string) ($cs['default'] ?? '')], (array) ($cs['custom'] ?? [])), static fn($c) => $c !== ''));
  $txt = ['device' => 'refusé : créé sur le MÊME TÉLÉPHONE que le partenaire ou que son compte de réception (protection : un partenaire ne peut pas s’amener lui-même)', 'same' => 'refusé : MÊME PERSONNE que le partenaire (même e-mail, comptes liés)', 'already' => 'refusé : ce joueur (une autre de ses fiches) est déjà relié', 'other' => 'refusé : compte du partenaire bloqué ou non autorisé', 'off' => 'code supprimé', 'nocode' => 'code inconnu', 'ok' => 'ACCEPTÉ : avec ce code, ce joueur serait relié'];
  $out = [];
  $GLOBALS['OROLADO_AFF_DRY'] = true;
  try { foreach ($codes as $c) { orolado_aff_attach($db, $pid, (string) $c); $out[] = $c . ' → ' . ($txt[$GLOBALS['OROLADO_AFF_WHY'] ?? ''] ?? (string) ($GLOBALS['OROLADO_AFF_WHY'] ?? '?')); } }
  finally { unset($GLOBALS['OROLADO_AFF_DRY']); }
  return ['ok' => true, 'msg' => 'Ce joueur n’est relié à personne.' . ($out ? "\n" . implode("\n", $out) : "\nCe partenaire n’a aucun code actif.")];
}

function admin_ptx_one(array $req): array {
  if (!function_exists('orolado_pro_wallet') || !function_exists('orolado_partner_daily')) return ['ok' => false, 'reason' => 'Site partenaires absent'];
  $db = load_db();
  $uid = (string) ($req['uid'] ?? '');
  if ($uid === '' || !is_array($db['users'][$uid] ?? null)) return ['ok' => false, 'reason' => 'Partenaire introuvable'];
  $home = orolado_aff_home($db, $uid);
  $pro = orolado_aff_pro_get($home);
  if (empty($pro['pro'])) return ['ok' => false, 'reason' => 'Ce compte n’est pas partenaire'];
  if (function_exists('orolado_aff_build_indexes')) orolado_aff_build_indexes($db);
  try {
    $user = $db['users'][$home] ?? $db['users'][$uid]; $user['id'] = $home;
    $st = orolado_partner_daily($db, $user, 0, 30);
    $w = orolado_pro_wallet($db, $home);
    $codes = orolado_aff_codes($home, $db);
    $who = admin_gift_who($db, $home);
    $off = array_flip((array) $codes['off']);
    $cRows = [];
    foreach ((array) ($st['codes'] ?? []) as $c) $cRows[] = $c + ['off' => isset($off[$c['code']])];
    // tous ses codes, même sans activité (code par défaut, codes perso, codes supprimés)
    foreach (array_merge([(string) $codes['default']], (array) $codes['custom'], (array) $codes['off']) as $c) {
      $seen = false; foreach ($cRows as $r) if ($r['code'] === $c) $seen = true;
      if (!$seen && $c !== '') $cRows[] = ['code' => $c, 'def' => $c === (string) $codes['default'], 'clicks' => 0, 'reg' => 0, 'ftd' => 0, 'dep' => 0, 'off' => isset($off[$c])];
    }
    $links = [];
    foreach ((array) ($pro['links'] ?? []) as $l) if (is_array($l)) $links[] = ['name' => (string) ($l['name'] ?? ''), 'code' => (string) ($l['code'] ?? ''), 'dest' => (string) ($l['dest'] ?? ''), 'at' => admin_gift_date($l['at'] ?? ''), 'off' => !empty($l['off'])];
    $players = [];
    foreach (array_reverse(orolado_aff_friends($home, $db)) as $f) {
      $fw = admin_gift_who($db, (string) $f['uid']);
      $fu = $db['users'][(string) $f['uid']] ?? [];
      $seenT = (int) strtotime((string) ($fu['lastSeen'] ?? ''));
      $players[] = ['id' => $fw['id'], 'name' => $fw['name'] !== '' ? $fw['name'] : (string) ($f['name'] ?? ''), 'userId' => $fw['sb'] !== '' ? $fw['sb'] : $fw['id'],
        'at' => admin_gift_date($f['at'] ?? ''), 'code' => (string) ($f['code'] ?? ''), 'ip' => (string) ($f['ip'] ?? ''), 'dep' => (float) ($f['deposit'] ?? 0),
        'paid' => !empty($f['paid']), 'on' => $seenT > 0 && time() - $seenT < 180, 'seen' => $seenT > 0 ? date('d/m/Y H:i', $seenT) : '—'];
      if (count($players) >= 300) break;
    }
    // même adresse IP pour plusieurs joueurs amenés : signal à vérifier (pas une preuve)
    $ipN = []; foreach ($players as $p) if ($p['ip'] !== '') $ipN[$p['ip']] = ($ipN[$p['ip']] ?? 0) + 1;
    foreach ($players as &$p) $p['sameIp'] = $p['ip'] !== '' && ($ipN[$p['ip']] ?? 0) > 1; unset($p);
    $payHist = []; foreach (array_reverse((array) ($pro['hist'] ?? [])) as $h) { $tw = (string) ($h['to'] ?? '') !== '' ? admin_gift_who($db, (string) $h['to']) : null; $payHist[] = ['at' => admin_gift_date($h['at'] ?? ''), 'to' => $tw ? $tw['id'] . ' ' . $tw['email'] : '—']; }
    $rateHist = []; foreach (array_reverse((array) ($pro['rateHist'] ?? [])) as $h) $rateHist[] = ['at' => admin_gift_date($h['at'] ?? ''), 'from' => (int) ($h['from'] ?? 60), 'to' => (int) ($h['to'] ?? 60), 'by' => (string) ($h['by'] ?? '')];
    $wd = []; foreach ((array) ($w['wd'] ?? []) as $x) $wd[] = ['at' => !empty($x['at']) ? date('d/m/Y H:i', (int) $x['at']) : '—', 'a' => (float) ($x['a'] ?? 0), 'auto' => !empty($x['auto']), 'to' => (string) ($x['pid'] ?? '') . ' ' . (string) ($x['to'] ?? '')];
    return ['ok' => true, 'uid' => $uid, 'id' => $who['id'], 'name' => $who['name'], 'email' => $who['email'], 'userId' => $who['sb'] !== '' ? $who['sb'] : $who['id'],
      'since' => admin_gift_date($pro['at'] ?? ''), 'pct' => (int) $w['pct'], 'all' => $st['all'] ?? [], 'tot' => $st['tot'] ?? null,
      'codes' => $cRows, 'maxCodes' => (int) ($codes['max'] ?? 0), 'links' => $links, 'players' => $players, 'nPlayers' => count(orolado_aff_friends($home, $db)),
      'payHist' => $payHist, 'rateHist' => $rateHist, 'wd' => $wd,
      'refused' => array_map(static function ($v) use ($db) { $u = (string) ($v['u'] ?? ''); $wh = admin_gift_who($db, $u); return ['at' => admin_gift_date($v['a'] ?? ''), 'w' => (string) ($v['w'] ?? ''), 'c' => (string) ($v['c'] ?? ''), 'who' => $wh ? trim($wh['name'] . ' ' . $wh['email']) : $u]; }, function_exists('orolado_aff_refused_list') ? orolado_aff_refused_list($db, $uid, 50) : []),
      'money' => ['earned' => (float) $w['earned'], 'withdrawn' => (float) $w['withdrawn'], 'available' => (float) $w['available'], 'pending' => (float) $w['pending']]];
  } finally {
    if (function_exists('orolado_aff_clear_indexes')) orolado_aff_clear_indexes();
  }
}
