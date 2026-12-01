<?php
declare(strict_types=1);
/**
 * 2026-11-29 (propriétaire : « un site partenaires tout fini, bien fait, avec tout le nécessaire ») — SITE PARTENAIRES
 * (dossier partenaires/). Statistiques JOUR PAR JOUR d'un affilié, en LECTURE SEULE, à partir des mêmes données que le
 * portail de l'appli (aff_lib.php / aff_rev_lib.php) : clics, inscriptions, premiers dépôts, dépôts (nombre et montant),
 * gains versés (part de revenu 60 % + anciens gains 5 %). Rien n'est versé ni modifié ici : les versements restent faits
 * par orolado_aff_status (appelé juste avant par l'API, comme le portail de l'appli).
 */

/** Clics par jour (Ymd => n) de toutes les fiches de la personne (compteur ajouté le 2026-11-29 dans orolado_aff_click). */
function orolado_partner_click_days(string $uid, ?array $db = null): array {
  $out = [];
  foreach (orolado_aff_group_ids($uid, $db) as $id) {
    $own = orolado_aff_read(orolado_aff_owner_name($id));
    foreach ((array) ($own['clkDay'] ?? []) as $d => $n) {
      $d = (string) $d;
      if (preg_match('/^\d{8}$/', $d)) $out[$d] = ($out[$d] ?? 0) + (int) $n;
    }
  }
  return $out;
}

/** Clics par code promo (code => n) de toutes les fiches (compteur ajouté le 2026-11-29 dans orolado_aff_click). */
function orolado_partner_click_codes(string $uid, ?array $db = null): array {
  $out = [];
  foreach (orolado_aff_group_ids($uid, $db) as $id) {
    $own = orolado_aff_read(orolado_aff_owner_name($id));
    foreach ((array) ($own['clkCode'] ?? []) as $c => $n) { $c = (string) $c; $out[$c] = ($out[$c] ?? 0) + (int) $n; }
  }
  return $out;
}

/**
 * Lignes jour par jour (les $days derniers jours, à l'heure du téléphone : $tz = minutes à AJOUTER à l'heure UTC)
 * + totaux de la période et de tout le temps.
 */
function orolado_partner_daily(array $db, array $user, int $tz = 0, int $days = 30): array {
  $sessUid = (string) ($user['id'] ?? '');
  if ($sessUid === '' || !function_exists('orolado_aff_allowed') || !orolado_aff_allowed($user)) return ['ok' => false, 'reason' => 'off'];
  $grp = orolado_aff_group($db, $sessUid);
  $uid = $grp['home'] !== '' ? $grp['home'] : $sessUid;
  $tz = max(-840, min(840, $tz));
  $days = max(1, min(366, $days));
  $dayOf = static function (int $ts) use ($tz): string { return gmdate('Ymd', $ts + $tz * 60); };
  $today = $dayOf(time());
  $keys = [];
  for ($i = 0; $i < $days; $i++) $keys[] = gmdate('Ymd', strtotime(substr($today, 0, 4) . '-' . substr($today, 4, 2) . '-' . substr($today, 6, 2) . ' 12:00:00 UTC') - $i * 86400);
  // 2026-12-01 (propriétaire : « remplir les statistiques comme les grandes plateformes ») : + montant des premiers dépôts (ftdSum)
  // et joueurs différents qui ont déposé ce jour-là (depU).
  $blank = ['clicks' => 0, 'reg' => 0, 'ftd' => 0, 'ftdSum' => 0.0, 'depN' => 0, 'depU' => 0, 'dep' => 0.0, 'income' => 0.0];
  $rows = array_fill_keys($keys, $blank);
  $all = $blank;

  // Clics : par jour (compteur du serveur, jour UTC) ; le total de tout le temps vient du compteur général.
  foreach (orolado_partner_click_days($uid, $db) as $d => $n) if (isset($rows[$d])) $rows[$d]['clicks'] += $n;
  $all['clicks'] = (int) (orolado_aff_own_all($uid, $db)['clicks'] ?? 0);

  // Par code promo (comme les « sub-ID » des grandes plateformes) : quel réseau rapporte le plus.
  $defCode = function_exists('orolado_aff_codes') ? (string) orolado_aff_codes($uid, $db)['default'] : ''; // 2026-12-01 : code court du partenaire pro
  $cBlank = ['clicks' => 0, 'reg' => 0, 'ftd' => 0, 'depN' => 0, 'dep' => 0.0, 'gen' => 0.0];
  $codes = [];
  foreach (orolado_partner_click_codes($uid, $db) as $c => $n) { $codes[$c] = $codes[$c] ?? $cBlank; $codes[$c]['clicks'] += $n; }
  $codeOf = static function (array $f) use ($defCode): string { $c = strtoupper((string) ($f['code'] ?? '')); return $c !== '' ? $c : $defCode; };

  // Inscriptions, premiers dépôts, dépôts (nombre et montant) : amis de toutes ses fiches.
  orolado_aff_build_indexes($db);
  try {
    // Gains générés par ami (part de revenu sur sa marge réelle) : seulement pour un affilié de taille normale (calcul déjà
    // gardé en mémoire par ami) ; au-delà de OROLADO_AFF_BIG amis, la colonne n'est pas affichée.
    $genBy = null;
    $prod = ['t' => ['staked' => 0.0, 'kept' => 0.0, 'players' => 0], 'c' => ['staked' => 0.0, 'kept' => 0.0, 'players' => 0], 's' => ['staked' => 0.0, 'kept' => 0.0, 'players' => 0]];
    $friendsAll = orolado_aff_friends($uid, $db);
    if (function_exists('orolado_aff_rev_aggregate') && count($friendsAll) <= (defined('OROLADO_AFF_BIG') ? OROLADO_AFF_BIG : 1500)) {
      $pctG = function_exists('orolado_aff_rev_pct_for') ? orolado_aff_rev_pct_for($uid) : (function_exists('orolado_aff_rev_pct') ? orolado_aff_rev_pct() : 0.6);
      $genBy = [];
      foreach ((array) (orolado_aff_rev_aggregate($db, $uid)['friends'] ?? []) as $fr) {
        $genBy[(string) ($fr['uid'] ?? '')] = $pctG * (float) ($fr['ngr'] ?? 0);
        // par produit (trading / casino-jeux / paris) : misé, gardé par la maison, joueurs — affichage seulement
        foreach ((array) ($fr['byP'] ?? []) as $pk => $sc) {
          if (!isset($prod[$pk]) || !is_array($sc)) continue;
          $prod[$pk]['staked'] += (float) ($sc[0] ?? 0); $prod[$pk]['kept'] += (float) ($sc[0] ?? 0) - (float) ($sc[1] ?? 0);
          if ((float) ($sc[0] ?? 0) > 0) $prod[$pk]['players']++;
        }
      }
    }
    foreach ($friendsAll as $f) {
      $fu = (string) ($f['uid'] ?? '');
      $t = (int) strtotime((string) ($f['at'] ?? ''));
      $ck = $codeOf($f);
      $codes[$ck] = $codes[$ck] ?? $cBlank;
      $codes[$ck]['reg']++;
      if ($genBy !== null) $codes[$ck]['gen'] += (float) ($genBy[$fu] ?? 0);
      $all['reg']++;
      if ($t > 0) { $d = $dayOf($t); if (isset($rows[$d])) $rows[$d]['reg']++; }
      $deps = $fu !== '' ? orolado_aff_real_deposits($db, $fu) : [];
      if (!$deps) {
        // Ancien ami sans dépôt lisible ici : on garde au moins ce que sa fiche d'invitation a noté (tout le temps seulement).
        if (!empty($f['paid'])) {
          $all['ftd']++; $all['depN'] += max(1, (int) ($f['n'] ?? 0)); $all['dep'] += (float) ($f['deposit'] ?? 0);
          $codes[$ck]['ftd']++; $codes[$ck]['depN'] += max(1, (int) ($f['n'] ?? 0)); $codes[$ck]['dep'] += (float) ($f['deposit'] ?? 0);
        }
        continue;
      }
      $all['ftd']++;
      $codes[$ck]['ftd']++; $codes[$ck]['depN'] += count($deps); foreach ($deps as $dpc) $codes[$ck]['dep'] += (float) $dpc['amount'];
      $first = true; $seenD = [];
      foreach ($deps as $dp) {
        $all['depN']++; $all['dep'] += (float) $dp['amount'];
        if ($first) { $all['ftdSum'] += (float) $dp['amount']; $codes[$ck]['ftdSum'] = ($codes[$ck]['ftdSum'] ?? 0.0) + (float) $dp['amount']; }
        if ($dp['ts'] > 0) {
          $d = $dayOf((int) $dp['ts']);
          if (isset($rows[$d])) {
            $rows[$d]['depN']++; $rows[$d]['dep'] += (float) $dp['amount'];
            if ($first) { $rows[$d]['ftd']++; $rows[$d]['ftdSum'] += (float) $dp['amount']; }
            if (!isset($seenD[$d])) { $seenD[$d] = true; $rows[$d]['depU']++; }
          }
        }
        $first = false;
      }
      $all['depU']++;
    }
  } finally {
    orolado_aff_clear_indexes();
  }

  // Gains versés : part de revenu (60 %) + anciens gains (5 %), au jour du versement.
  $logs = function_exists('orolado_aff_rev_log_all') ? orolado_aff_rev_log_all($uid, $db) : [];
  foreach ((array) (orolado_aff_own_all($uid, $db)['log'] ?? []) as $l) $logs[] = $l;
  foreach ($logs as $l) {
    if (!is_array($l)) continue;
    $a = (float) ($l['amount'] ?? 0);
    $ts = (int) strtotime((string) ($l['at'] ?? ''));
    if ($a <= 0) continue;
    $all['income'] += $a;
    if ($ts > 0) { $d = $dayOf($ts); if (isset($rows[$d])) $rows[$d]['income'] += $a; }
  }

  $period = $blank;
  $outRows = [];
  foreach ($rows as $d => $r) {
    foreach ($blank as $k => $_) $period[$k] += $r[$k];
    $r['dep'] = orolado_money($r['dep']); $r['income'] = orolado_money($r['income']); $r['ftdSum'] = orolado_money($r['ftdSum']);
    $d = (string) $d; // clés « 20261129 » lues comme des nombres par PHP
    $outRows[] = ['d' => substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2)] + $r;
  }
  $period['dep'] = orolado_money($period['dep']); $period['income'] = orolado_money($period['income']); $period['ftdSum'] = orolado_money($period['ftdSum']);
  $all['dep'] = orolado_money($all['dep']); $all['income'] = orolado_money($all['income']); $all['ftdSum'] = orolado_money($all['ftdSum']);
  if ($defCode !== '' && !isset($codes[$defCode])) $codes[$defCode] = $cBlank;
  $codeRows = [];
  foreach ($codes as $c => $r) {
    $codeRows[] = ['code' => (string) $c, 'def' => (string) $c === $defCode, 'clicks' => $r['clicks'], 'reg' => $r['reg'], 'ftd' => $r['ftd'], 'ftdSum' => orolado_money($r['ftdSum'] ?? 0), 'depN' => $r['depN'],
      'dep' => orolado_money($r['dep']), 'gen' => $genBy === null ? null : orolado_money($r['gen'])];
  }
  usort($codeRows, static fn($a, $b) => [$b['def'] ? 1 : 0, $b['reg'], $b['clicks']] <=> [$a['def'] ? 1 : 0, $a['reg'], $a['clicks']]);
  $products = null;
  $tot = null;
  if ($genBy !== null) { $products = []; $tot = ['staked' => 0.0, 'ngr' => 0.0]; foreach ($prod as $pk => $pv) { $products[$pk] = ['staked' => orolado_money($pv['staked']), 'kept' => orolado_money($pv['kept']), 'players' => $pv['players']]; $tot['staked'] += $pv['staked']; $tot['ngr'] += $pv['kept']; } $tot = ['staked' => orolado_money($tot['staked']), 'ngr' => orolado_money($tot['ngr'])]; }
  return ['ok' => true, 'days' => $days, 'rows' => $outRows, 'period' => $period, 'all' => $all, 'codes' => $codeRows, 'products' => $products, 'tot' => $tot];
}

/* =====================================================================================================================
 * 2026-11-29 (propriétaire : « copier le programme des grands, mais plus simple ») — PARTENAIRE PRO du site partenaires.
 *   - Compte partenaire À PART : créé sur le site partenaires (inscription normale + code e-mail), puis marqué « pro ».
 *   - Ses gains (60 %, même calcul qu'avant) RESTENT sur le site partenaires : jamais versés tout seuls sur son compte.
 *   - Il choisit le compte joueur OROLADO qui reçoit ses retraits (e-mail d'un compte qui existe ; modifiable avec son mot
 *     de passe). Bouton « Retirer » (10 $ minimum) → l'argent arrive AUSSITÔT sur ce compte, en argent libre (aucun dépôt,
 *     aucune mise demandés), puis il le retire comme d'habitude (Wave, Orange, MTN, USDT…). Option : retrait automatique
 *     toutes les 24 h.
 *   - MANAGER : un partenaire qui en invite d'autres touche 10 % (2026-12-01 ; avant 5 %) de ce que SES partenaires retirent, payé par OROLADO en plus
 *     (rien n'est enlevé à ses partenaires).
 * ARGENT : chaque versement a une référence unique notée AVANT d'être envoyé (« en cours ») ; la caisse ne paie jamais deux
 * fois la même référence (orolado_trade_credit_once) ; un versement resté « en cours » est terminé au passage suivant avec la
 * MÊME référence, vers le MÊME compte. Un seul retrait à la fois par partenaire (même verrou que le calcul des gains).
 * ===================================================================================================================== */
const OROLADO_PRO_MIN_WD = 10.0;   // retrait minimum (propriétaire : « 10 $, c'est déjà très bon »)
const OROLADO_PRO_MGR_PCT = 0.10;  // part du manager sur ce que GAGNENT les partenaires qu'il a invités, au fur et à mesure (propriétaire, 2026-12-01 : 10 % ; avant : sur leurs retraits)
const OROLADO_PRO_AUTO_S = 86400;  // retrait automatique : au plus une fois toutes les 24 h

function orolado_pro_mgr_name(string $uid): string { return 'mgr_' . hash('sha256', 'aff-mgr|' . $uid); }
function orolado_pro_lock(string $home) {
  $lk = @fopen(sys_get_temp_dir() . '/oro_affrev_' . substr(hash('sha256', $home), 0, 24) . '.lock', 'c'); // même verrou que orolado_aff_rev_run
  if (!$lk) return null;
  $t0 = microtime(true);
  while (!flock($lk, LOCK_EX | LOCK_NB)) { if (microtime(true) - $t0 > 8) { fclose($lk); return null; } usleep(100000); }
  return $lk;
}
function orolado_pro_unlock($lk): void { if ($lk) { flock($lk, LOCK_UN); fclose($lk); } }
function orolado_pro_mask(string $email): string {
  $p = strpos($email, '@'); if ($p === false) return $email;
  $n = substr($email, 0, $p); $keep = max(1, min(3, (int) floor(strlen($n) / 2)));
  return substr($n, 0, $keep) . str_repeat('•', max(2, strlen($n) - $keep)) . substr($email, $p);
}

/** Le compte peut-il devenir partenaire pro ? Seulement un compte NEUF (aucun ami, aucun dépôt) : on ne mélange pas un compte joueur. */
function orolado_pro_can_setup(array $db, array $user): string {
  $uid = (string) ($user['id'] ?? '');
  if ($uid === '') return 'login';
  if (function_exists('orolado_user_block_kind') && orolado_user_block_kind($db, $uid) !== '') return 'blocked';
  if (!empty($user['partner'])) return 'player'; // compte démo d'affilié (autre système)
  if (orolado_aff_is_pro($uid, $db)) return '';
  if (function_exists('orolado_is_admin_user') && orolado_is_admin_user($user)) return ''; // essais du propriétaire
  if (orolado_aff_friends($uid, $db)) return 'player';
  if (function_exists('orolado_user_deposit_total') && orolado_user_deposit_total($db, $uid, $user) > 0.009) return 'player';
  $created = (int) strtotime((string) ($user['createdAt'] ?? ''));
  if ($created > 0 && time() - $created > 7 * 86400) return 'player';
  return '';
}

/** Marque le compte « partenaire pro » (une fois). $mgrCode : code (ou lien) du manager qui l'a invité, facultatif. */
function orolado_pro_setup(array $db, array $user, string $mgrCode = ''): array {
  $why = orolado_pro_can_setup($db, $user);
  if ($why !== '') return ['ok' => false, 'reason' => $why];
  $uid = orolado_aff_home($db, (string) $user['id']);
  $mgr = '';
  $mc = orolado_aff_norm_code($mgrCode);
  if ($mc !== '') {
    $owner = (string) (orolado_aff_read('code_' . $mc)['uid'] ?? '');
    if ($owner !== '') {
      $owner = orolado_aff_home($db, $owner);
      // le manager doit être un partenaire pro, et pas la même personne (sinon il se paierait 5 % sur lui-même)
      if ($owner !== $uid && orolado_aff_is_pro($owner, $db) && !orolado_aff_same_person($db, $owner, $uid)) $mgr = $owner;
    }
  }
  $new = false;
  orolado_aff_with(orolado_aff_pro_name($uid), static function (&$st) use ($mgr, &$new) {
    if (!empty($st['pro'])) return;
    $new = true;
    $st = ['pro' => 1, 'at' => date('c'), 'mgr' => $mgr, 'payTo' => '', 'auto' => false, 'autoAt' => 0, 'hist' => [], 'wd' => []];
  });
  if ($new && $mgr !== '') {
    orolado_aff_with(orolado_pro_mgr_name($mgr), static function (&$st) use ($uid) {
      if (!isset($st['subs']) || !is_array($st['subs'])) $st['subs'] = [];
      if (!in_array($uid, $st['subs'], true)) $st['subs'][] = $uid;
    });
  }
  orolado_aff_register_code($uid);
  orolado_pro_short_code($uid); // 2026-12-01 : code par défaut de 4 caractères
  return ['ok' => true, 'new' => $new];
}

/**
 * 2026-12-01 (propriétaire) — ADMIN : règle le taux (RevShare) d'un partenaire pro, de 30 à 85 %. Jamais rétroactif : ce qui est déjà
 * gagné reste au taux d'avant (base notée sous verrou), le nouveau taux s'applique à la marge à partir de maintenant.
 */
function orolado_pro_set_rate(array $db, string $uid, float $pctIn, string $by = ''): array {
  $home = orolado_aff_home($db, $uid);
  if (!orolado_aff_is_pro($home, $db)) return ['ok' => false, 'reason' => 'notpro'];
  $pct = round($pctIn > 1 ? $pctIn / 100 : $pctIn, 4);
  if ($pct < 0.30 || $pct > 0.85) return ['ok' => false, 'reason' => 'range'];
  $lk = orolado_pro_lock($home);
  if (!$lk) return ['ok' => false, 'reason' => 'busy'];
  try {
    $w = orolado_aff_rev_wallet($db, $home); // gagné jusqu'ici, au taux en vigueur
    $agg = orolado_aff_rev_aggregate($db, $home);
    $base = (float) $w['entitled']; $baseAll = $base + (float) $w['pending'];
    $old = (int) $w['pct'];
    orolado_aff_with(orolado_aff_pro_name($home), static function (&$st) use ($pct, $base, $baseAll, $agg, $by, $old) {
      $st['rate'] = ['pct' => $pct, 'base' => $base, 'ngrBase' => (float) $agg['ngr'], 'baseAll' => $baseAll, 'ngrAllBase' => (float) $agg['ngrAll'], 'at' => date('c')];
      if (!isset($st['rateHist']) || !is_array($st['rateHist'])) $st['rateHist'] = [];
      $st['rateHist'][] = ['at' => date('c'), 'from' => $old, 'to' => (int) round($pct * 100), 'by' => $by];
      $st['rateHist'] = array_slice($st['rateHist'], -50);
    });
    return ['ok' => true, 'pct' => (int) round($pct * 100), 'from' => $old];
  } finally {
    orolado_pro_unlock($lk);
  }
}

/** Choisit (ou change) le compte joueur qui reçoit les retraits. Mot de passe du compte partenaire demandé (sécurité). */
/** Compte déjà utilisé pour jouer : au moins un dépôt, ou 10 ordres (ou plus) en argent réel. */
function orolado_pro_payto_played(array $db, string $uid): bool {
  $u = is_array($db['users'][$uid] ?? null) ? $db['users'][$uid] : [];
  if (function_exists('orolado_user_deposit_total') && orolado_user_deposit_total($db, $uid, $u) > 0.009) return true;
  $ids = function_exists('orolado_linked_balance_ids') ? (orolado_linked_balance_ids($db, $uid) ?: [$uid]) : [$uid];
  $n = 0;
  foreach (($db['orders'] ?? []) as $o) {
    if (!is_array($o) || ($o['mode'] ?? '') !== 'real' || !in_array((string) ($o['userId'] ?? ''), $ids, true)) continue;
    if (++$n >= 10) return true;
  }
  return false;
}

function orolado_pro_set_payto(array $db, array $me, string $email, string $password): array {
  $uid = orolado_aff_home($db, (string) ($me['id'] ?? ''));
  if (!orolado_aff_is_pro($uid, $db)) return ['ok' => false, 'reason' => 'notpro'];
  $u = $db['users'][(string) ($me['id'] ?? '')] ?? $me;
  $stored = function_exists('orolado_stored_password_hash') ? orolado_stored_password_hash(is_array($u) ? $u : []) : '';
  $isAdm = function_exists('orolado_is_admin_user') && orolado_is_admin_user($me);
  // 2026-12-01 (propriétaire : « trop de modifications, réessayez demain : on va perdre des partenaires ») : plus de limite par jour.
  // Seuls les MAUVAIS mots de passe sont limités (10 par heure), pour qu'on ne puisse pas deviner le mot de passe.
  if (!$isAdm && ($stored === '' || !orolado_password_ok($password, $stored))) {
    if (!orolado_rate_ok('pro_payto_pw', $uid, 10, 3600)) return ['ok' => false, 'reason' => 'slow'];
    return ['ok' => false, 'reason' => 'password'];
  }
  $email = strtolower(trim($email));
  if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'reason' => 'email'];
  $target = '';
  foreach (orolado_users_by_email($db, $email) as $id => $tu) { if (!is_array($tu)) continue; $target = (string) ($tu['id'] ?? $id); break; }
  if ($target === '') { // même adresse écrite autrement (majuscules, points ou « + » de Gmail) : retrouvée quand même
    $key = orolado_aff_email_key($email);
    if ($key !== '') foreach (($db['users'] ?? []) as $id => $tu) { if (is_array($tu) && orolado_aff_email_key((string) ($tu['email'] ?? '')) === $key) { $target = (string) ($tu['id'] ?? $id); break; } }
  }
  if ($target === '') return ['ok' => false, 'reason' => 'notfound'];
  $mine = orolado_aff_group_ids($uid, $db) ?: [$uid];
  // 2026-12-01 (propriétaire : « beaucoup n'ont qu'une adresse e-mail ») : la MÊME adresse que le compte partenaire est acceptée
  // (les gains arrivent alors sur ce même compte, qui sert de compte joueur de réception).
  $isSelf = in_array($target, $mine, true) || $target === (string) ($me['id'] ?? '');
  if (!$isSelf && orolado_aff_is_pro($target, $db)) return ['ok' => false, 'reason' => 'pro'];
  $tUser = $db['users'][$target] ?? [];
  if (!empty($tUser['partner']) || (function_exists('orolado_is_admin_user') && orolado_is_admin_user($tUser + ['id' => $target]) && !$isAdm)) return ['ok' => false, 'reason' => 'bad'];
  if (function_exists('orolado_user_block_kind') && orolado_user_block_kind($db, $target) !== '') return ['ok' => false, 'reason' => 'blocked'];
  foreach (orolado_aff_friends($uid, $db) as $f) if ((string) ($f['uid'] ?? '') === $target) return ['ok' => false, 'reason' => 'friend']; // un joueur qu'il a amené : non
  // 2026-12-01 (propriétaire : « le compte qui reçoit les gains ne doit jamais servir à jouer, c'est la règle de toutes les
  // plateformes ») : un compte qui a déjà rechargé, ou joué en argent réel plusieurs fois, est refusé (une petite erreur, 1 à 9
  // ordres en réel sans aucun dépôt, est tolérée).
  if (orolado_pro_payto_played($db, $target)) return ['ok' => false, 'reason' => 'played'];
  if (orolado_aff_pay_uuid($db, $target) === '') return ['ok' => false, 'reason' => 'nowallet'];
  $info = ['email' => orolado_pro_mask($email), 'name' => (string) ($tUser['displayName'] ?? ''), 'pid' => (string) ($tUser['publicId'] ?? '')];
  orolado_aff_with(orolado_aff_pro_name($uid), static function (&$st) use ($target, $info) {
    $old = (string) ($st['payTo'] ?? '');
    $st['payTo'] = $target; $st['pay'] = $info; $st['payAt'] = date('c');
    if (!isset($st['hist']) || !is_array($st['hist'])) $st['hist'] = [];
    $st['hist'][] = ['at' => date('c'), 'from' => $old, 'to' => $target];
    $st['hist'] = array_slice($st['hist'], -50);
  });
  return ['ok' => true, 'pay' => $info];
}

function orolado_pro_set_auto(array $db, array $me, bool $on): array {
  $uid = orolado_aff_home($db, (string) ($me['id'] ?? ''));
  if (!orolado_aff_is_pro($uid, $db)) return ['ok' => false, 'reason' => 'notpro'];
  orolado_aff_with(orolado_aff_pro_name($uid), static function (&$st) use ($on) { $st['auto'] = $on; });
  if ($on) { try { orolado_pro_auto($db, $uid); } catch (Throwable $e) { /* le passage suivant réessaie */ } }
  return ['ok' => true, 'auto' => $on];
}

/** Part du manager (propriétaire, 2026-12-01 : « le manager gagne en même temps que ses partenaires, pas quand ils retirent ») :
 *  10 % de ce que GAGNENT ses partenaires (leur part déjà acquise, après le délai de 24 h), qu'ils retirent ou non, payé EN PLUS par
 *  OROLADO (rien n'est enlevé aux partenaires), moins ce qui lui est déjà versé. Ce qui est encore dans le délai compte « en attente ».
 *  Jamais repris : si un partenaire redescend, le manager attend simplement que ça remonte (disponible jamais négatif). */
function orolado_pro_mgr_wallet(array $db, string $home): array {
  $m = orolado_aff_read(orolado_pro_mgr_name($home));
  $subs = array_values(array_filter((array) ($m['subs'] ?? []), 'is_string'));
  $base = 0.0; $pend = 0.0;
  foreach ($subs as $s) { $ws = orolado_aff_rev_wallet($db, $s); $base += max(0.0, (float) $ws['entitled']); $pend += max(0.0, (float) ($ws['pending'] ?? 0)); }
  $earned = orolado_money(floor(OROLADO_PRO_MGR_PCT * $base * 100) / 100);
  $paid = orolado_money($m['paid'] ?? 0);
  return ['subs' => $subs, 'base' => orolado_money($base), 'earned' => $earned, 'paid' => $paid, 'pending' => orolado_money(floor(OROLADO_PRO_MGR_PCT * $pend * 100) / 100),
    'available' => orolado_money(max(0.0, floor(($earned - $paid) * 100) / 100))];
}

/** Note un versement reçu sur le compte joueur (pour : retrait sans dépôt ni mise, pas de signal « suspect »). */
function orolado_pro_rcv_note(string $to, string $ref, float $amt, string $from): void {
  orolado_aff_with(orolado_aff_rcv_name($to), static function (&$st) use ($ref, $amt, $from) {
    if (!isset($st['log']) || !is_array($st['log'])) $st['log'] = [];
    foreach ($st['log'] as $l) if (($l['ref'] ?? '') === $ref) return;
    $st['total'] = orolado_money(($st['total'] ?? 0) + $amt);
    $st['log'][] = ['ref' => $ref, 'amount' => $amt, 'from' => $from, 'at' => date('c')];
    $st['log'] = array_slice($st['log'], -500);
  });
}

/** Termine les versements restés « en cours » (même référence, même compte). Appelé sous le verrou. Retour : false si l'un échoue encore. */
function orolado_pro_finish_pending(array $db, string $home): bool {
  $ok = true;
  $rev = orolado_aff_read(orolado_aff_rev_name($home));
  $p = is_array($rev['pending'] ?? null) ? $rev['pending'] : null;
  if ($p && (string) ($p['ref'] ?? '') !== '') {
    $ref = (string) $p['ref']; $amt = orolado_money($p['amount'] ?? 0); $to = (string) ($p['to'] ?? $home);
    $done = false; foreach ((array) ($rev['log'] ?? []) as $l) if (is_array($l) && ($l['ref'] ?? '') === $ref) { $done = true; break; }
    if ($done || $amt < 0.01) orolado_aff_with(orolado_aff_rev_name($home), static function (&$st) use ($ref) { if ((string) ($st['pending']['ref'] ?? '') === $ref) unset($st['pending']); });
    elseif (orolado_aff_pay_inviter($db, $to, $amt, $ref, 'Gains partenaire')) { orolado_aff_with(orolado_aff_rev_name($home), orolado_aff_rev_note_paid($ref, $amt)); if ($to !== $home) orolado_pro_rcv_note($to, $ref, $amt, $home); }
    else $ok = false;
  }
  $m = orolado_aff_read(orolado_pro_mgr_name($home));
  $q = is_array($m['pending'] ?? null) ? $m['pending'] : null;
  if ($q && (string) ($q['ref'] ?? '') !== '') {
    $ref = (string) $q['ref']; $amt = orolado_money($q['amount'] ?? 0); $to = (string) ($q['to'] ?? '');
    $done = false; foreach ((array) ($m['log'] ?? []) as $l) if (is_array($l) && ($l['ref'] ?? '') === $ref) { $done = true; break; }
    if ($done || $amt < 0.01 || $to === '') orolado_aff_with(orolado_pro_mgr_name($home), static function (&$st) use ($ref) { if ((string) ($st['pending']['ref'] ?? '') === $ref) unset($st['pending']); });
    elseif (orolado_aff_pay_inviter($db, $to, $amt, $ref, 'Gains manager')) { orolado_aff_with(orolado_pro_mgr_name($home), orolado_pro_mgr_note_paid($ref, $amt)); orolado_pro_rcv_note($to, $ref, $amt, $home); }
    else $ok = false;
  }
  return $ok;
}
function orolado_pro_mgr_note_paid(string $ref, float $amt): callable {
  return static function (&$st) use ($ref, $amt) {
    if (!isset($st['log']) || !is_array($st['log'])) $st['log'] = [];
    if ((string) ($st['pending']['ref'] ?? '') === $ref) unset($st['pending']);
    foreach ($st['log'] as $l) if (($l['ref'] ?? '') === $ref) return;
    $st['paid'] = orolado_money(($st['paid'] ?? 0) + $amt);
    $st['log'][] = ['ref' => $ref, 'amount' => $amt, 'at' => date('c')];
    $st['log'] = array_slice($st['log'], -500);
  };
}

/** Portefeuille complet du partenaire pro (lecture seule). */
function orolado_pro_wallet(array $db, string $uid): array {
  $home = orolado_aff_home($db, $uid);
  $w = orolado_aff_rev_wallet($db, $home);
  $m = orolado_pro_mgr_wallet($db, $home);
  $pro = orolado_aff_pro_get($home);
  $affAv = orolado_money(max(0.0, floor(((float) $w['entitled'] - (float) $w['withdrawn']) * 100) / 100));
  return [
    'pct' => (int) $w['pct'], 'holdH' => (int) $w['holdH'],
    'earned' => orolado_money($w['entitled']), 'withdrawn' => orolado_money($w['withdrawn']), 'pending' => orolado_money($w['pending'] ?? 0),
    'carry' => orolado_money(max(0.0, (float) $w['withdrawn'] - (float) $w['entitled'])),
    'affAvailable' => $affAv, 'mgr' => ['pct' => (int) round(OROLADO_PRO_MGR_PCT * 100), 'subs' => count($m['subs']), 'earned' => $m['earned'], 'paid' => $m['paid'], 'available' => $m['available']],
    'available' => orolado_money($affAv + $m['available']), 'min' => OROLADO_PRO_MIN_WD,
    'pay' => ($pro['payTo'] ?? '') !== '' ? ($pro['pay'] ?? null) : null, 'auto' => !empty($pro['auto']), 'autoAt' => (int) ($pro['autoAt'] ?? 0),
    'wd' => array_slice(array_reverse((array) ($pro['wd'] ?? [])), 0, 30), 'mgrOf' => (string) ($pro['mgr'] ?? '') !== '',
  ];
}

/**
 * RETRAIT du partenaire pro vers son compte joueur. $amount <= 0 : tout le disponible. D'abord les gains de partenaire, puis la
 * part de manager. Rien n'est versé si le compte de réception n'est pas choisi, sous le minimum, ou au-dessus du disponible.
 */
function orolado_pro_withdraw(array $db, string $uid, float $amount, bool $auto = false): array {
  $home = orolado_aff_home($db, $uid);
  if (!orolado_aff_is_pro($home, $db)) return ['ok' => false, 'reason' => 'notpro'];
  if (function_exists('orolado_user_block_kind') && orolado_user_block_kind($db, $home) !== '') return ['ok' => false, 'reason' => 'blocked'];
  $pro = orolado_aff_pro_get($home);
  $to = (string) ($pro['payTo'] ?? '');
  if ($to === '') return ['ok' => false, 'reason' => 'nopay'];
  if (!isset($db['users'][$to]) || (function_exists('orolado_user_block_kind') && orolado_user_block_kind($db, $to) !== '')) return ['ok' => false, 'reason' => 'paybad'];
  if (!$auto && !orolado_rate_ok('pro_wd', $home, 12, 3600)) return ['ok' => false, 'reason' => 'slow'];
  $lk = orolado_pro_lock($home);
  if (!$lk) return ['ok' => false, 'reason' => 'busy'];
  try {
    if (!orolado_pro_finish_pending($db, $home)) return ['ok' => false, 'reason' => 'retry'];
    $w = orolado_aff_rev_wallet($db, $home);
    $affAv = orolado_money(max(0.0, floor(((float) $w['entitled'] - (float) $w['withdrawn']) * 100) / 100));
    $m = orolado_pro_mgr_wallet($db, $home);
    $total = orolado_money($affAv + $m['available']);
    $amount = $amount <= 0 ? $total : orolado_money(floor($amount * 100) / 100);
    if ($amount < OROLADO_PRO_MIN_WD - 0.001) return ['ok' => false, 'reason' => 'min', 'available' => $total];
    if ($amount > $total + 0.001) return ['ok' => false, 'reason' => 'max', 'available' => $total];
    $affPart = orolado_money(min($amount, $affAv));
    $mgrPart = orolado_money(max(0.0, $amount - $affPart));
    $refs = [];
    $pendAff = 0.0; $pendMgr = 0.0;
    // Ligne d'historique écrite AVANT l'envoi : si la caisse ne répond pas, le versement reste « en cours » et sera fini au
    // passage suivant (même référence) — la ligne est donc déjà là, une seule fois.
    $info = $pro['pay'] ?? [];
    orolado_aff_with(orolado_aff_pro_name($home), static function (&$st) use ($amount, $auto, $info) {
      if (!isset($st['wd']) || !is_array($st['wd'])) $st['wd'] = [];
      $st['wd'][] = ['at' => time(), 'a' => $amount, 'auto' => $auto ? 1 : 0, 'to' => (string) ($info['email'] ?? ''), 'pid' => (string) ($info['pid'] ?? '')];
      $st['wd'] = array_slice($st['wd'], -300);
      if ($auto) $st['autoAt'] = time();
    });
    if ($affPart >= 0.01) {
      $rev = orolado_aff_read(orolado_aff_rev_name($home));
      $newTot = orolado_money((float) $w['withdrawn'] + $affPart);
      $ownAfter = orolado_money(orolado_money($rev['withdrawn'] ?? 0) + $affPart);
      $ref = 'affpro_' . substr(hash('sha256', $home . '|' . $to . '|' . number_format($newTot, 2, '.', '')), 0, 20);
      orolado_aff_with(orolado_aff_rev_name($home), static function (&$st) use ($ref, $affPart, $newTot, $ownAfter, $to) {
        $st['pending'] = ['ref' => $ref, 'amount' => $affPart, 'total' => $newTot, 'own' => $ownAfter, 'to' => $to, 'at' => date('c')];
      });
      $pendAff = $affPart; // noté dans l'historique même si la caisse ne répond qu'au passage suivant
      if (!orolado_aff_pay_inviter($db, $to, $affPart, $ref, 'Gains partenaire')) return ['ok' => false, 'reason' => 'retry'];
      orolado_aff_with(orolado_aff_rev_name($home), orolado_aff_rev_note_paid($ref, $affPart));
      orolado_pro_rcv_note($to, $ref, $affPart, $home);
      $refs[] = $ref;
    }
    if ($mgrPart >= 0.01) {
      $newPaid = orolado_money($m['paid'] + $mgrPart);
      $ref = 'affmgr_' . substr(hash('sha256', $home . '|' . $to . '|' . number_format($newPaid, 2, '.', '')), 0, 20);
      orolado_aff_with(orolado_pro_mgr_name($home), static function (&$st) use ($ref, $mgrPart, $to) { $st['pending'] = ['ref' => $ref, 'amount' => $mgrPart, 'to' => $to, 'at' => date('c')]; });
      $pendMgr = $mgrPart;
      if (!orolado_aff_pay_inviter($db, $to, $mgrPart, $ref, 'Gains manager')) return ['ok' => false, 'reason' => 'retry', 'partial' => $affPart];
      orolado_aff_with(orolado_pro_mgr_name($home), orolado_pro_mgr_note_paid($ref, $mgrPart));
      orolado_pro_rcv_note($to, $ref, $mgrPart, $home);
      $refs[] = $ref;
    }
    return ['ok' => true, 'amount' => $amount, 'to' => $info];
  } finally {
    orolado_pro_unlock($lk);
  }
}

/** Retrait automatique (s'il l'a allumé) : au plus une fois toutes les 24 h, dès que le disponible atteint le minimum. */
function orolado_pro_auto(array $db, string $uid): void {
  $home = orolado_aff_home($db, $uid);
  $pro = orolado_aff_pro_get($home);
  if (empty($pro['pro']) || empty($pro['auto']) || (string) ($pro['payTo'] ?? '') === '') return;
  if (time() - (int) ($pro['autoAt'] ?? 0) < OROLADO_PRO_AUTO_S) return;
  orolado_pro_withdraw($db, $home, 0, true);
}

/** Partenaires invités par ce manager (affichage) : ID, date, joueurs, retiré, part du manager. */
function orolado_pro_subs_view(array $db, string $uid): array {
  $home = orolado_aff_home($db, $uid);
  $m = orolado_pro_mgr_wallet($db, $home);
  $rows = [];
  foreach ($m['subs'] as $s) {
    $u = $db['users'][$s] ?? [];
    $paid = max(0.0, (float) orolado_aff_rev_wallet($db, $s)['entitled']); // 2026-12-01 : ce que le partenaire a GAGNÉ (pas retiré)
    $rows[] = ['id' => (string) ($u['publicId'] ?? 'ORO-??????'), 'name' => (string) ($u['displayName'] ?? ''), 'at' => (int) strtotime((string) (orolado_aff_pro_get($s)['at'] ?? '')),
      'players' => count(orolado_aff_group_fr_lines($s, $db)), 'paid' => orolado_money($paid), 'earned' => orolado_money($paid), 'mine' => orolado_money(floor(OROLADO_PRO_MGR_PCT * $paid * 100) / 100)];
  }
  usort($rows, static fn($a, $b) => $b['at'] <=> $a['at']);
  return ['rows' => $rows, 'wallet' => $m, 'pct' => (int) round(OROLADO_PRO_MGR_PCT * 100)];
}

/*
 * 2026-12-01 (propriétaire : « ils doivent pouvoir créer des liens vers la page qu'ils veulent, et tout doit rester à vie ») —
 * LIENS ENREGISTRÉS du partenaire pro : nom, code (un de SES codes), page d'arrivée. Gardés dans sa fiche pro (dossier data/aff,
 * jamais effacé par une mise en ligne). 50 liens au plus (pas de surcharge). Un lien supprimé est rangé (« off »), jamais effacé.
 */
const OROLADO_PRO_LINKS_MAX = 50;
const OROLADO_PRO_LINK_DEST = ['home', 'reg', 'sport', 'casino', 'virt', 'trade', 'mgr']; // 'mgr' = lien MANAGER (oroladopartners.com/?m=CODE), 5 au plus
const OROLADO_PRO_MGR_LINKS_MAX = 5;
function orolado_pro_links(array $db, string $uid, string $op, array $in, string $id): array {
  $home = orolado_aff_home($db, $uid);
  if (!orolado_aff_is_pro($home, $db)) return ['ok' => false, 'reason' => 'notpro'];
  $err = '';
  if ($op === 'add') {
    $name = trim(preg_replace('/[\x00-\x1F<>]/u', '', mb_substr((string) ($in['name'] ?? ''), 0, 40)) ?? '');
    $code = orolado_aff_norm_code((string) ($in['code'] ?? ''));
    $dest = (string) ($in['dest'] ?? 'home');
    $codes = orolado_aff_codes($uid, $db);
    if ($dest === 'mgr') $code = (string) $codes['default']; // 2026-12-01 (propriétaire) : un lien manager n'a pas à choisir de code
    if (!in_array($dest, OROLADO_PRO_LINK_DEST, true)) $err = 'dest';
    elseif ($code === '' || !in_array($code, array_merge([$codes['default']], $codes['custom']), true)) $err = 'code';
    if ($err === '') {
      orolado_aff_with(orolado_aff_pro_name($home), static function (&$st) use ($name, $code, $dest, &$err) {
        $l = array_values(array_filter((array) ($st['links'] ?? []), static fn($x) => empty($x['off'])));
        if (count($l) >= OROLADO_PRO_LINKS_MAX) { $err = 'max'; return; }
        if ($dest === 'mgr' && count(array_filter($l, static fn($x) => ($x['dest'] ?? '') === 'mgr')) >= OROLADO_PRO_MGR_LINKS_MAX) { $err = 'mgrmax'; return; }
        foreach ($l as $x) if (($x['code'] ?? '') === $code && ($x['dest'] ?? '') === $dest && ($x['name'] ?? '') === $name) { $err = 'dup'; return; }
        $st['links'][] = ['id' => bin2hex(random_bytes(5)), 'name' => $name, 'code' => $code, 'dest' => $dest, 'at' => date('c')];
      });
    }
  } elseif ($op === 'del' && preg_match('/^[a-f0-9]{10}$/', $id)) {
    orolado_aff_with(orolado_aff_pro_name($home), static function (&$st) use ($id) {
      foreach ((array) ($st['links'] ?? []) as $i => $x) if (($x['id'] ?? '') === $id) { $st['links'][$i]['off'] = 1; $st['links'][$i]['offAt'] = date('c'); }
    });
  }
  $all = array_values(array_filter((array) (orolado_aff_pro_get($home)['links'] ?? []), static fn($x) => empty($x['off'])));
  return ['ok' => $err === '', 'reason' => $err, 'links' => array_reverse($all), 'max' => OROLADO_PRO_LINKS_MAX];
}
