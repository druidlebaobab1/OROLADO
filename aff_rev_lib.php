<?php
declare(strict_types=1);
/**
 * AFFILIATION — PART DE REVENU (« revenue share / NGR »), v1 — accord du propriétaire (2026-10-31).
 *
 * Remplace, quand OROLADO_AFF_REV=1, le calcul de gain de l'affilié (celui qui invite) :
 *   - AVANT : 5 % de CHAQUE dépôt de l'ami (aff_lib.php).
 *   - MAINTENANT : 60 % de ce qu'OROLADO a VRAIMENT gardé sur les amis (leur marge réelle).
 *
 * La règle, en une phrase :
 *   Solde affilié = PCT × Σ_amis min( marge_pariée_ami , dépôts_nets_réglés_ami ) − déjà_retiré
 * où « marge pariée » = mises réglées − gains rendus (ce que la caisse a gagné sur ses paris),
 * et « dépôts nets réglés » = dépôts réels (âgés ≥ HOLD) − retraits (plafond anti-chargeback).
 *
 * POURQUOI C'EST INVOLABLE (sans aucune détection) :
 *   - On ne compte QUE l'argent réellement gagné par la caisse (marge réalisée), jamais l'argent
 *     que l'ami possède encore. Donc on ne peut JAMAIS verser plus que PCT × (ce que la maison a gardé).
 *   - On additionne TOUS les amis d'un affilié ensemble, avec report négatif (un ami qui gagne fait
 *     baisser le compteur). Le « surebet » (parier l'opposé sur 2 comptes) laisse la marge à la maison :
 *     le groupe perd la marge, l'affilié n'en touche qu'une part → le tricheur perd toujours (1−PCT).
 *   - Le plafond « dépôts nets réglés » empêche de payer sur de l'argent pas encore confirmé (≥ HOLD h),
 *     ce qui couvre les annulations bancaires (chargebacks).
 *
 * ARGENT : ce fichier ne CALCULE que. Il ne touche à aucun chemin de paiement et ne verse rien tant que
 * l'affilié ne réclame pas (orolado_aff_rev_claim, via l'API), versement idempotent par référence unique.
 * Données à part, sous verrou : data/aff/ (mêmes helpers que aff_lib.php).
 *
 * Liaison ami↔parrain, codes, clics : TOUJOURS gérés par aff_lib.php (inchangé). Ici, SEUL le gain change.
 */

require_once __DIR__ . '/aff_lib.php';
// 2026-11-10 (propriétaire : « son ami a perdu, je ne vois rien ») : les parties casino / Live / Action et les paris
// sportifs ne comptaient que si casino_lib / sports_lib étaient DÉJÀ chargés. Dans l'admin ils ne l'étaient pas → Misé 0,
// Perdu 0, gain 0. Le calcul les charge maintenant lui-même, partout.
if (!function_exists('casino_round_user_file') && is_file(__DIR__ . '/casino_lib.php')) require_once __DIR__ . '/casino_lib.php';
if (!function_exists('sp_with') && is_file(__DIR__ . '/sports_lib.php')) require_once __DIR__ . '/sports_lib.php';

const OROLADO_AFF_REV_PCT_DEFAULT  = 0.60; // part versée à l'affilié sur la marge réelle
const OROLADO_AFF_REV_HOLD_H_DEF   = 24;   // heures avant qu'un dépôt/pari compte (anti-chargeback)

function orolado_aff_rev_enabled(): bool {
  // 2026-11-09 (propriétaire : « retirer les anciens systèmes, les 5 % ») : la part de revenu est le SEUL système,
  // toujours active. L'ancien 5 % n'existe plus (aucun réglage ne peut le rallumer).
  return true;
}

/** Pourcentage versé à l'affilié (réglable sans toucher au code : OROLADO_AFF_REV_PCT=60). */
function orolado_aff_rev_pct(): float {
  $v = getenv('OROLADO_AFF_REV_PCT');
  if ($v === false || $v === '') $v = $_ENV['OROLADO_AFF_REV_PCT'] ?? '';
  $p = is_numeric($v) ? (float) $v : OROLADO_AFF_REV_PCT_DEFAULT * 100;
  $p = max(0.0, min(90.0, $p)); // garde-fou : jamais ≥ 100 %, sinon la caisse pourrait perdre
  return $p / 100.0;
}

/**
 * 2026-12-01 (propriétaire : « pouvoir donner 65 %, 70 %… à certains partenaires depuis mon admin ») — TAUX PROPRE à un partenaire pro.
 * Jamais rétroactif : au changement, on note ce qui était déjà gagné (base) et la marge à ce moment (ngrBase) ; ensuite
 * gagné = base + nouveau taux × (marge − ngrBase). Sans réglage : le taux de tout le monde (orolado_aff_rev_pct, 60 %).
 */
function orolado_aff_rev_rate(string $uid): array {
  $g = orolado_aff_rev_pct();
  $pro = ($uid !== '' && function_exists('orolado_aff_pro_get')) ? orolado_aff_pro_get($uid) : [];
  $r = (!empty($pro['pro']) && is_array($pro['rate'] ?? null)) ? $pro['rate'] : null;
  if (!$r || !isset($r['pct'])) return ['pct' => $g, 'base' => 0.0, 'ngrBase' => 0.0, 'baseAll' => 0.0, 'ngrAllBase' => 0.0, 'own' => false];
  // 2026-12-04 (propriétaire : « EMSO touche plus que 65 % ») : si, au moment du changement de taux, le partenaire n'avait encore
  // RIEN gagné (gains à 0 ou négatifs : ses joueurs gagnaient), le nouveau taux s'applique depuis le début (photo remise à zéro).
  // Avant : la photo négative faisait payer le nouveau taux sur la « remontée » → plus que le pourcentage. Les partenaires qui
  // avaient déjà gagné quelque chose gardent leur photo (rien ne change pour eux, rien n'est repris).
  $b = (float) ($r['base'] ?? 0); $bA = (float) ($r['baseAll'] ?? 0);
  return ['pct' => max(0.0, min(0.9, (float) $r['pct'])), 'base' => $b > 0 ? $b : 0.0, 'ngrBase' => $b > 0 ? (float) ($r['ngrBase'] ?? 0) : 0.0,
    'baseAll' => $bA > 0 ? $bA : 0.0, 'ngrAllBase' => $bA > 0 ? (float) ($r['ngrAllBase'] ?? 0) : 0.0, 'own' => true];
}
function orolado_aff_rev_pct_for(string $uid): float { return orolado_aff_rev_rate($uid)['pct']; }

/** Délai (heures) avant qu'un dépôt ou un pari soit pris en compte. Réglable : OROLADO_AFF_REV_HOLD_H=48. */
function orolado_aff_rev_hold_h(): int {
  $v = getenv('OROLADO_AFF_REV_HOLD_H');
  if ($v === false || $v === '') $v = $_ENV['OROLADO_AFF_REV_HOLD_H'] ?? '';
  $h = is_numeric($v) ? (int) $v : OROLADO_AFF_REV_HOLD_H_DEF;
  return max(0, min(24 * 30, $h));
}

function orolado_aff_rev_name(string $uid): string { return 'rev_' . hash('sha256', 'aff-rev|' . $uid); }

/**
 * 2026-11-21 : déjà versé à la PERSONNE = somme des fiches rev_… de toutes ses fiches (groupe, voir orolado_aff_group dans
 * aff_lib.php). Chaque versement n'est noté que sur UNE fiche (la maison au moment du versement) : la somme ne compte donc
 * jamais deux fois, et rien de ce qui a été versé avant ne peut être oublié (le groupe ne fait que grandir).
 */
function orolado_aff_rev_paid_all(string $uid, ?array $db = null): float {
  $sum = 0.0;
  foreach (orolado_aff_group_ids($uid, $db) as $id) $sum += (float) (orolado_aff_read(orolado_aff_rev_name($id))['withdrawn'] ?? 0);
  return orolado_money($sum);
}

/** Journal des versements 60 % de toute la personne (sans doublon de référence), du plus ancien au plus récent. */
function orolado_aff_rev_log_all(string $uid, ?array $db = null): array {
  $out = []; $seen = [];
  foreach (orolado_aff_group_ids($uid, $db) as $id) {
    foreach ((array) (orolado_aff_read(orolado_aff_rev_name($id))['log'] ?? []) as $l) {
      if (!is_array($l)) continue;
      $r = (string) ($l['ref'] ?? '');
      if ($r !== '' && isset($seen[$r])) continue;
      if ($r !== '') $seen[$r] = true;
      $out[] = $l;
    }
  }
  usort($out, static fn($a, $b) => strcmp((string) ($a['at'] ?? ''), (string) ($b['at'] ?? '')));
  return $out;
}

/** Somme des vrais dépôts d'un joueur, réglés depuis ≥ HOLD heures (bonus/défi/admin exclus). */
function orolado_aff_rev_settled_deposits(array $db, string $friendUid, int $cutTs): float {
  $sum = 0.0;
  foreach (orolado_aff_real_deposits($db, $friendUid) as $d) {
    if (($d['ts'] ?? 0) > 0 && (int) $d['ts'] <= $cutTs) $sum += (float) ($d['amount'] ?? 0);
  }
  return orolado_money($sum);
}

/** Somme des retraits PAYÉS/validés d'un joueur (et de ses comptes liés). */
function orolado_aff_rev_withdrawals(array $db, array $ids): float {
  $wd = 0.0;
  $seen = [];
  $src = $db['withdrawals'] ?? [];
  if (isset($GLOBALS['OROLADO_AFF_WDIDX']) && is_array($GLOBALS['OROLADO_AFF_WDIDX'])) { $src = []; foreach ($ids as $one) foreach ($GLOBALS['OROLADO_AFF_WDIDX'][(string) $one] ?? [] as $w) $src[] = $w; }
  foreach ($src as $w) {
    if (!is_array($w)) continue;
    $owner = (string) ($w['userId'] ?? $w['user_id'] ?? '');
    if ($owner === '' || !in_array($owner, $ids, true)) continue;
    $st = strtolower((string) ($w['status'] ?? ''));
    if (!in_array($st, ['approved', 'paid', 'completed', 'success'], true)) continue;
    $wid = (string) ($w['id'] ?? '');
    if ($wid !== '' && isset($seen[$wid])) continue;
    if ($wid !== '') $seen[$wid] = true;
    $wd += orolado_money($w['amount'] ?? 0);
  }
  return orolado_money($wd);
}

/**
 * Marge réelle gagnée par OROLADO sur les paris RÉELS et RÉGLÉS d'un joueur (âgés ≥ HOLD) :
 *   marge = Σ mises − Σ gains rendus (gain si gagné, mise rendue si annulé).
 * Positive quand le joueur perd, négative quand il gagne. UNIQUEMENT le résultat des paris : les cadeaux
 * et crédits admin n'y entrent pas (une perte financée par bonus est déjà écartée par le plafond
 * « dépôts nets réglés » dans orolado_aff_rev_friend).
 */
function orolado_aff_rev_bet_margin(array $db, array $ids, int $cutTs): float {
  $t = orolado_aff_rev_bet_totals($db, $ids, $cutTs);
  return orolado_money($t['s'] - $t['c']);
}

/**
 * 2026-11-08 (tableau de bord affilié) : en UN passage, mises et gains rendus des paris RÉELS réglés de l'ami :
 *   s / c = comptés (réglés depuis ≥ HOLD) ; sAll / cAll = tous, y compris les plus récents (« en attente »).
 */
function orolado_aff_rev_bet_totals(array $db, array $ids, int $cutTs): array {
  $stakes = 0.0;
  $credits = 0.0;
  $stakesAll = 0.0;
  $creditsAll = 0.0;
  $tS = 0.0; $tC = 0.0;
  $seen = [];
  // 2026-11-11 : avec l'index de la requête, seulement les ordres de CE joueur (avant : toute la liste du site, à chaque ami).
  $dbO = $db;
  if (isset($GLOBALS['OROLADO_AFF_ORDIDX']) && is_array($GLOBALS['OROLADO_AFF_ORDIDX'])) {
    $mine = [];
    foreach ($ids as $one) foreach ($GLOBALS['OROLADO_AFF_ORDIDX'][(string) $one] ?? [] as $o) $mine[] = $o;
    $dbO = ['orders' => $mine, 'ordersArchCut' => $db['ordersArchCut'] ?? 0];
  }
  foreach (orolado_orders_recent($dbO, $ids, 'real', true) as $o) { // 2026-11-08 (revue) : TOUT l'historique (avant : ~2 jours, puis les trades sortaient du calcul)
    if (!is_array($o)) continue;
    $owner = (string) ($o['userId'] ?? $o['user_id'] ?? '');
    if ($owner === '' || !in_array($owner, $ids, true)) continue;
    if (strtolower((string) ($o['mode'] ?? $o['accountType'] ?? 'demo')) !== 'real') continue;
    $st = strtolower((string) ($o['status'] ?? ''));
    if (!in_array($st, ['won', 'lost', 'void', 'closed'], true)) continue; // réglés seulement (pas 'open')
    $oid = (string) ($o['id'] ?? '');
    if ($oid !== '' && isset($seen[$oid])) continue;
    if ($oid !== '') $seen[$oid] = true;
    // Âge : le pari doit être réglé depuis ≥ HOLD (sinon on attend, anti-annulation).
    $ts = 0;
    foreach (['settledAt', 'closedAt', 'resolvedAt', 'at', 'updatedAt', 'createdAt'] as $k) {
      if (!empty($o[$k])) { $ts = (int) strtotime((string) $o[$k]); if ($ts > 0) break; }
    }
    $stake = orolado_money($o['stake'] ?? 0);
    if ($stake <= 0.009) continue;
    $voided = $st === 'void' || !empty($o['voided']);
    $won = !$voided && ($st === 'won' || !empty($o['won']));
    $payout = (float) ($o['payout'] ?? $o['payoutMult'] ?? 1.88);
    $cr = $voided ? $stake : ($won ? orolado_money($stake * $payout) : 0.0);
    $stakesAll += $stake; $creditsAll += $cr;
    $tS += $stake; $tC += $cr; // 2026-11-29 : trading seul (statistiques du site partenaires)
    if ($ts > 0 && $ts > $cutTs) continue; // trop récent : pas encore compté (seulement « en attente »)
    $stakes += $stake; $credits += $cr;
  }
  // 2026-11-08 (propriétaire : « mes amis ont joué, rien n'arrive ») — AVANT : seuls les TRADES comptaient. Les parties de
  // CASINO / LIVE / ACTION (journal des parties, argent réel) et les PARIS SPORTIFS réglés comptent maintenant aussi.
  [$cs, $cc, $csA, $ccA] = orolado_aff_rev_casino_margin($ids, $cutTs);
  [$ss, $sc, $ssA, $scA] = orolado_aff_rev_sports_margin($ids, $cutTs);
  $stakes += $cs + $ss; $credits += $cc + $sc;
  $stakesAll += $csA + $ssA; $creditsAll += $ccA + $scA;
  // 2026-11-29 : par produit (misé / gains rendus, tout compris) — AFFICHAGE seulement, ne change aucun calcul de gains
  $byP = ['t' => [orolado_money($tS), orolado_money($tC)], 'c' => [orolado_money($csA), orolado_money($ccA)], 's' => [orolado_money($ssA), orolado_money($scA)]];
  return ['s' => $stakes, 'c' => $credits, 'sAll' => $stakesAll, 'cAll' => $creditsAll, 'byP' => $byP];
}

/** Parties réelles (Casino, Live, Action) du journal du joueur, terminées depuis ≥ HOLD : [mises, gains rendus]. */
function orolado_aff_rev_casino_margin(array $ids, int $cutTs): array {
  $st = 0.0; $cr = 0.0; $stA = 0.0; $crA = 0.0;
  if (!function_exists('casino_round_user_file')) return [0.0, 0.0, 0.0, 0.0];
  foreach (array_unique($ids) as $id) {
    $f = casino_round_user_file((string) $id);
    if (!is_file($f) || !($fh = @fopen($f, 'r'))) continue;
    while (($line = fgets($fh)) !== false) {
      $line = trim($line);
      if ($line === '' || $line[0] !== '{') continue;
      $r = json_decode($line, true);
      if (!is_array($r) && ($p = strrpos($line, '{"t":')) > 0) $r = json_decode(substr($line, $p), true);
      if (!is_array($r) || ($r['m'] ?? '') !== 'real') continue;
      $t = (float) ($r['t'] ?? 0);
      $s = (float) ($r['s'] ?? 0);
      if ($t <= 0 || $s <= 0) continue;
      $w = !empty($r['v']) ? $s : (float) ($r['w'] ?? 0);
      $stA += $s; $crA += $w;
      if ($t > $cutTs) continue; // trop récent : compté après le délai (« en attente »)
      $st += $s; $cr += $w;
    }
    fclose($fh);
  }
  return [$st, $cr, $stA, $crA];
}

/** Paris sportifs réels réglés depuis ≥ HOLD : [mises, gains rendus]. Fichier des paris lu une seule fois par requête. */
function orolado_aff_rev_sports_bets(): array {
  static $bets = null;
  if ($bets === null) {
    $bets = [];
    if (function_exists('sp_with')) {
      foreach ((array) (sp_with('bets.json', static fn(array &$s) => $s['b'] ?? []) ?: []) as $b) {
        if (!is_array($b) || ($b['mode'] ?? '') !== 'real') continue;
        $u = (string) ($b['uid'] ?? ''); if ($u === '') continue;
        $bets[$u][] = $b;
      }
    }
  }
  return $bets;
}

function orolado_aff_rev_sports_margin(array $ids, int $cutTs): array {
  $bets = orolado_aff_rev_sports_bets();
  $st = 0.0; $cr = 0.0; $stA = 0.0; $crA = 0.0;
  foreach (array_unique($ids) as $id) {
    foreach ($bets[(string) $id] ?? [] as $b) {
      $status = (string) ($b['status'] ?? '');
      if (!in_array($status, ['won', 'lost', 'void'], true)) continue;
      $done = (int) ($b['done'] ?? 0);
      $s = (float) ($b['stake'] ?? 0);
      if ($done <= 0 || $s <= 0) continue;
      $w = $status === 'void' ? $s : (float) ($b['win'] ?? 0);
      $stA += $s; $crA += $w;
      if ($done > $cutTs) continue;
      $st += $s; $cr += $w;
    }
  }
  return [$st, $cr, $stA, $crA];
}

/**
 * NGR d'un ami pour l'affiliation :
 *   ngr = min( marge_pariée , dépôts_nets_réglés )
 * Le plafond « dépôts nets réglés » (dépôts ≥ HOLD − retraits) garantit qu'on ne paie jamais sur de
 * l'argent non confirmé. Peut être négatif (ami qui gagne) → report négatif au niveau de l'affilié.
 */
function orolado_aff_rev_friend(array $db, string $friendUid): array {
  // 2026-11-11 (grande échelle) : résultat gardé en mémoire (fichier rc_…) tant que RIEN n'a bougé chez cet ami
  // (dépôts, retraits, ordres, parties, paris : leur « empreinte » est comparée). Un ami qui a joué il y a moins de
  // HOLD h est recalculé au plus toutes les 10 min (ses parties passent de « en attente » à « compté » avec le temps).
  $sig = orolado_aff_rev_sig($db, $friendUid);
  $cf = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'rc_' . hash('sha256', 'aff-rc|' . $friendUid) . '.json';
  $c = json_decode((string) @file_get_contents($cf), true);
  $now = time();
  if (is_array($c) && ($c['sig'] ?? '') === $sig['h'] && is_array($c['res'] ?? null) && (array_key_exists('byP', $c['res']) || empty($c['res']['staked']))) { // 2026-11-29 : ancien résultat sans « byP » (ami qui a joué) → recalculé une fois
    $calm = (int) ($c['at'] ?? 0) - $sig['last'] > orolado_aff_rev_hold_h() * 3600 + 120; // tout était déjà « compté »
    if ($calm || $now - (int) ($c['at'] ?? 0) < 600) return $c['res'];
  }
  $res = orolado_aff_rev_friend_calc($db, $friendUid);
  @file_put_contents($cf, json_encode(['sig' => $sig['h'], 'at' => $now, 'res' => $res]), LOCK_EX);
  return $res;
}

/** Empreinte de tout ce qui compte pour un ami + date de sa dernière activité. */
function orolado_aff_rev_sig(array $db, string $friendUid): array {
  $ids = function_exists('orolado_linked_balance_ids') ? orolado_linked_balance_ids($db, $friendUid) : [$friendUid];
  if (!$ids) $ids = [$friendUid];
  $parts = [implode(',', $ids), orolado_aff_is_partner_memo($db, $friendUid) ? 'P' : '', orolado_aff_rev_hold_h()];
  $last = 0;
  foreach (orolado_aff_real_deposits($db, $friendUid) as $d) { $parts[] = $d['id'] . ':' . $d['amount'] . ':' . $d['ts']; $last = max($last, (int) $d['ts']); }
  $wsrc = [];
  if (isset($GLOBALS['OROLADO_AFF_WDIDX']) && is_array($GLOBALS['OROLADO_AFF_WDIDX'])) { foreach ($ids as $one) foreach ($GLOBALS['OROLADO_AFF_WDIDX'][(string) $one] ?? [] as $w) $wsrc[] = $w; }
  else foreach (($db['withdrawals'] ?? []) as $w) if (is_array($w) && in_array((string) ($w['userId'] ?? $w['user_id'] ?? ''), $ids, true)) $wsrc[] = $w;
  foreach ($wsrc as $w) if (is_array($w)) $parts[] = 'w' . ($w['id'] ?? '') . ':' . ($w['status'] ?? '') . ':' . ($w['amount'] ?? '');
  $osrc = [];
  if (isset($GLOBALS['OROLADO_AFF_ORDIDX']) && is_array($GLOBALS['OROLADO_AFF_ORDIDX'])) { foreach ($ids as $one) foreach ($GLOBALS['OROLADO_AFF_ORDIDX'][(string) $one] ?? [] as $o) $osrc[] = $o; }
  else foreach (($db['orders'] ?? []) as $o) if (is_array($o) && in_array((string) ($o['userId'] ?? $o['user_id'] ?? ''), $ids, true)) $osrc[] = $o;
  foreach ($osrc as $o) {
    if (!is_array($o)) continue;
    $parts[] = 'o' . ($o['id'] ?? '') . ':' . ($o['status'] ?? '') . ':' . ($o['stake'] ?? '');
    foreach (['settledAt', 'closedAt', 'resolvedAt', 'at', 'updatedAt', 'createdAt'] as $k) if (!empty($o[$k])) { $t = is_numeric($o[$k]) ? (int) $o[$k] : (int) strtotime((string) $o[$k]); $last = max($last, $t); break; }
  }
  foreach ($ids as $one) {
    $files = [];
    if (function_exists('orolado_orders_user_file')) { $files[] = orolado_orders_user_file((string) $one, 'real'); $files[] = orolado_orders_user_file((string) $one, 'x'); }
    if (function_exists('casino_round_user_file')) $files[] = casino_round_user_file((string) $one);
    foreach ($files as $f) { clearstatcache(true, $f); if (is_file($f)) { $m = (int) filemtime($f); $parts[] = 'f' . $m . ':' . filesize($f); $last = max($last, $m); } }
    foreach (orolado_aff_rev_sports_bets()[(string) $one] ?? [] as $b) { $parts[] = 's' . ($b['id'] ?? '') . ':' . ($b['status'] ?? '') . ':' . ($b['done'] ?? ''); $last = max($last, (int) ($b['done'] ?? 0)); }
  }
  return ['h' => sha1(implode('|', $parts)), 'last' => $last];
}

/** Compte partenaire ? (gardé pendant la requête : avant, recherché 2 fois par ami). */
function orolado_aff_is_partner_memo(array $db, string $uid): bool {
  if (!function_exists('orolado_is_partner')) return false;
  if (isset($GLOBALS['OROLADO_AFF_DEPIDX'])) {
    if (!isset($GLOBALS['OROLADO_AFF_PARTNER'][$uid])) $GLOBALS['OROLADO_AFF_PARTNER'][$uid] = orolado_is_partner($db, $uid);
    return $GLOBALS['OROLADO_AFF_PARTNER'][$uid];
  }
  return orolado_is_partner($db, $uid);
}

function orolado_aff_rev_friend_calc(array $db, string $friendUid): array {
  if (orolado_aff_is_partner_memo($db, $friendUid)) return ['uid' => $friendUid, 'margin' => 0.0, 'settledIn' => 0.0, 'deposits' => 0.0, 'withdrawals' => 0.0, 'ngr' => 0.0]; // v3628 : compte partenaire = pas de commission
  $ids = function_exists('orolado_linked_balance_ids') ? orolado_linked_balance_ids($db, $friendUid) : [$friendUid];
  if (!$ids) $ids = [$friendUid];
  $cutTs = time() - orolado_aff_rev_hold_h() * 3600;
  $dep = orolado_aff_rev_settled_deposits($db, $friendUid, $cutTs);
  $wd = orolado_aff_rev_withdrawals($db, $ids);
  $settledIn = orolado_money($dep - $wd);
  $tot = orolado_aff_rev_bet_totals($db, $ids, $cutTs);
  $margin = orolado_money($tot['s'] - $tot['c']);
  $ngr = orolado_money(min($margin, $settledIn));
  // 2026-11-08 (tableau de bord) : « en attente » = ce qui comptera après le délai (parties / dépôts de moins de HOLD h).
  $depAll = orolado_aff_rev_settled_deposits($db, $friendUid, PHP_INT_MAX);
  $marginAll = orolado_money($tot['sAll'] - $tot['cAll']);
  $ngrAll = orolado_money(min($marginAll, orolado_money($depAll - $wd)));
  return ['uid' => $friendUid, 'margin' => $margin, 'settledIn' => $settledIn, 'deposits' => $dep, 'withdrawals' => $wd, 'ngr' => $ngr,
    'staked' => orolado_money($tot['sAll']), 'ngrAll' => $ngrAll, 'depAll' => orolado_money($depAll), 'byP' => $tot['byP'] ?? null];
}

/** Agrégat de TOUS les amis d'un affilié (report négatif inclus : la somme peut être négative). */
function orolado_aff_rev_aggregate(array $db, string $inviterUid): array {
  $inviterUid = orolado_aff_home($db, $inviterUid); // 2026-11-21 : fiche maison de la personne (tous ses amis)
  // Pendant une même requête (index actifs), calculé une seule fois (la page l'utilisait 3 fois).
  if (isset($GLOBALS['OROLADO_AFF_DEPIDX'], $GLOBALS['OROLADO_AFF_AGG'][$inviterUid])) return $GLOBALS['OROLADO_AFF_AGG'][$inviterUid];
  $res = orolado_aff_rev_aggregate_calc($db, $inviterUid);
  if (isset($GLOBALS['OROLADO_AFF_DEPIDX'])) $GLOBALS['OROLADO_AFF_AGG'][$inviterUid] = $res;
  return $res;
}

function orolado_aff_rev_aggregate_calc(array $db, string $inviterUid): array {
  // 2026-11-21 : amis de TOUTES les fiches de la personne. Un ami qui aurait deux fiches reliées (même id Supabase / même
  // e-mail) n'est compté qu'UNE fois (sinon ses pertes seraient payées deux fois).
  $friends = array_map(static fn($l) => ['uid' => (string) $l['u']], orolado_aff_group_fr_lines($inviterUid, $db));
  $sum = 0.0; $sumAll = 0.0; $staked = 0.0; $active = 0;
  $rows = [];
  $seen = [];
  foreach ($friends as $f) {
    $fu = (string) ($f['uid'] ?? '');
    if ($fu === '' || isset($seen[$fu])) continue;
    $fids = [$fu];
    $fr0 = $db['users'][$fu] ?? null;
    if (is_array($fr0)) {
      if (orolado_aff_is_uuid((string) ($fr0['sbId'] ?? ''))) $fids[] = strtolower((string) $fr0['sbId']);
      $fe = strtolower(trim((string) ($fr0['email'] ?? '')));
      if ($fe !== '') $fids[] = 'e:' . $fe;
    }
    if (orolado_aff_is_uuid($fu)) $fids[] = strtolower($fu);
    $dup = false;
    foreach ($fids as $x) if (isset($seen[$x])) { $dup = true; break; }
    foreach ($fids as $x) $seen[$x] = true;
    $seen[$fu] = true;
    if ($dup) continue;
    $r = orolado_aff_rev_friend($db, $fu);
    $sum += $r['ngr'];
    $sumAll += (float) ($r['ngrAll'] ?? $r['ngr']);
    $staked += (float) ($r['staked'] ?? 0);
    if ((float) ($r['staked'] ?? 0) > 0) $active++;
    $rows[] = $r;
  }
  return ['ngr' => orolado_money($sum), 'ngrAll' => orolado_money($sumAll), 'staked' => orolado_money($staked), 'active' => $active, 'friends' => $rows, 'count' => count($rows)];
}

/**
 * Portefeuille d'affiliation (part de revenu), séparé du solde de jeu :
 *   entitled (dû total) = PCT × agrégat NGR, jamais arrondi vers le haut ;
 *   balance (solde affilié) = dû − déjà_retiré  (peut être négatif, comme le −115 $ de 1win) ;
 *   withdrawable = max(0, balance)  (rien à retirer tant que le compteur est sous zéro).
 * Le dû ne peut JAMAIS dépasser PCT × (marge réelle gardée par la caisse) : la caisse garde toujours ≥ (1−PCT).
 */
function orolado_aff_rev_wallet(array $db, string $inviterUid): array {
  $inviterUid = orolado_aff_home($db, $inviterUid); // 2026-11-21 : fiche maison de la personne
  $rate = orolado_aff_rev_rate($inviterUid); // 2026-12-01 : taux propre au partenaire (sinon 60 %), jamais rétroactif
  $pct = $rate['pct'];
  $agg = orolado_aff_rev_aggregate($db, $inviterUid);
  $entitled = orolado_money(floor(($rate['base'] + $pct * ($agg['ngr'] - $rate['ngrBase'])) * 100) / 100); // arrondi vers le bas
  $entitledAll = orolado_money(floor(($rate['baseAll'] + $pct * ($agg['ngrAll'] - $rate['ngrAllBase'])) * 100) / 100);
  $withdrawn = orolado_aff_rev_paid_all($inviterUid, $db); // tout ce qui a déjà été versé à la personne (toutes ses fiches)
  $balance = orolado_money($entitled - $withdrawn);
  $minW = function_exists('orolado_min_withdraw') ? orolado_min_withdraw() : 1.0;
  return [
    'pct' => (int) round($pct * 100),
    'pctOwn' => $rate['own'],
    'holdH' => orolado_aff_rev_hold_h(),
    'ngr' => $agg['ngr'],
    'entitled' => $entitled,
    'withdrawn' => $withdrawn, // = total déjà versé à l'affilié (argent libre)
    'balance' => $balance,
    'withdrawable' => orolado_money(max(0.0, $balance)),
    'minWithdraw' => orolado_money($minW),
    'friendsCount' => $agg['count'],
    'friends' => $agg['friends'],
    // 2026-11-08 (tableau de bord) : en attente (comptera après le délai), volume misé par les amis, amis qui jouent
    'pending' => orolado_money(max(0.0, $entitledAll - $entitled)),
    'staked' => $agg['staked'],
    'active' => (int) $agg['active'],
    'log' => array_slice(array_reverse(orolado_aff_rev_log_all($inviterUid, $db)), 0, 10),
  ];
}

/** Seuil « gros dépôt » pour le signal admin (réglable : OROLADO_AFF_BIG_DEP=500). Info seulement. */
function orolado_aff_rev_big_dep(): float {
  $v = getenv('OROLADO_AFF_BIG_DEP');
  if ($v === false || $v === '') $v = $_ENV['OROLADO_AFF_BIG_DEP'] ?? '';
  return is_numeric($v) ? max(0.0, (float) $v) : 500.0;
}

/**
 * SUIVI ADMIN (info seulement, JAMAIS de blocage/ban automatique) : pour chaque affilié connu,
 * ses chiffres (amis, NGR gardé, versé, solde) et des SIGNAUX à regarder à la main :
 *   - sameIp : combien d'amis partagent une même IP d'inscription (grappe la plus grande) ;
 *   - big    : combien d'amis ont déposé un gros montant (≥ seuil) ;
 *   - watch  : vrai si une grappe d'IP ≥ 3 — simple drapeau « à regarder », pas une sanction.
 * L'admin décide seul quoi faire. Un vrai affilié (pubs, vidéos, tests) n'est jamais pénalisé.
 */
function orolado_aff_admin_overview(array $db, array $opts = []): array {
  $ids = orolado_aff_index_ids();
  // Rattrapage : inclure aussi des uid passés par l'appelant (anciens affiliés hors index).
  foreach ((array) ($opts['extra'] ?? []) as $x) { $x = (string) $x; if ($x !== '' && !in_array($x, $ids, true)) $ids[] = $x; }
  $big = orolado_aff_rev_big_dep();
  $rows = [];
  $totalPaid = 0.0;
  orolado_aff_build_indexes($db);
  $homesSeen = [];
  foreach ($ids as $uid) {
    // 2026-11-21 : une seule ligne par personne (ses fiches sont regroupées sur sa fiche maison).
    $uid = orolado_aff_home($db, (string) $uid);
    if (isset($homesSeen[$uid])) continue;
    $homesSeen[$uid] = true;
    $friends = orolado_aff_friends($uid, $db);
    if (!$friends) continue;
    $w = function_exists('orolado_aff_rev_wallet_view') ? orolado_aff_rev_wallet_view($db, $uid) : orolado_aff_rev_wallet($db, $uid);
    // Signaux (info) : grappes d'IP + gros déposeurs.
    $ipCount = [];
    foreach ($friends as $f) { $ip = (string) ($f['ip'] ?? ''); if ($ip !== '') $ipCount[$ip] = ($ipCount[$ip] ?? 0) + 1; }
    $sameIp = $ipCount ? max($ipCount) : 0;
    $bigN = 0;
    $deposited = 0;
    foreach ((array) ($w['friends'] ?? []) as $fr) {
      if (($fr['deposits'] ?? 0) > 0.009) $deposited++;
      if (($fr['deposits'] ?? 0) >= $big) $bigN++;
    }
    $u = $db['users'][$uid] ?? [];
    $totalPaid += (float) ($w['withdrawn'] ?? 0);
    $rows[] = [
      'uid' => $uid,
      'publicId' => (string) (is_array($u) ? ($u['publicId'] ?? 'ORO-??????') : 'ORO-??????'),
      'name' => (string) (is_array($u) ? ($u['displayName'] ?? '') : ''),
      'friends' => count($friends),
      'deposited' => $deposited,
      'ngr' => orolado_money($w['ngr'] ?? 0),
      'entitled' => orolado_money($w['entitled'] ?? 0), // dû total (60 % du NGR)
      'paid' => orolado_money($w['withdrawn'] ?? 0),      // déjà versé à l'affilié (argent libre)
      'balance' => orolado_money($w['balance'] ?? 0),
      'sameIp' => (int) $sameIp,
      'big' => (int) $bigN,
      'watch' => ($sameIp >= 3),
    ];
  }
  orolado_aff_clear_indexes();
  usort($rows, static fn($a, $b) => ($b['watch'] <=> $a['watch']) ?: ($b['paid'] <=> $a['paid']));
  return ['rows' => $rows, 'count' => count($rows), 'totalPaid' => orolado_money($totalPaid), 'bigThreshold' => $big];
}

/**
 * 2026-11-21 : termine un versement resté « en cours » sur une fiche qui n'est PAS (ou plus) la maison de la personne : même
 * référence renvoyée (la caisse ne paie jamais deux fois la même), noté sur cette fiche-là. Rien de nouveau n'y est versé.
 */
function orolado_aff_rev_finish_other(array $db, string $id): void {
  $rev = orolado_aff_read(orolado_aff_rev_name($id));
  $pend = is_array($rev['pending'] ?? null) ? $rev['pending'] : null;
  if (!$pend) return;
  $ref = (string) ($pend['ref'] ?? '');
  $amt = orolado_money($pend['amount'] ?? 0);
  $inLog = false;
  foreach ((array) ($rev['log'] ?? []) as $l) if (is_array($l) && ($l['ref'] ?? '') === $ref) { $inLog = true; break; }
  $cmpTot = orolado_money(array_key_exists('own', $pend) ? ($pend['own'] ?? 0) : ($pend['total'] ?? 0)); // total de CETTE fiche après versement
  if ($ref === '' || $amt < 0.01 || $inLog || $cmpTot <= orolado_money($rev['withdrawn'] ?? 0) + 0.001) {
    orolado_aff_with(orolado_aff_rev_name($id), static function (&$st) use ($ref) { if ((string) ($st['pending']['ref'] ?? '') === $ref) unset($st['pending']); });
    return;
  }
  if (orolado_aff_pay_inviter($db, $id, $amt, $ref)) orolado_aff_with(orolado_aff_rev_name($id), orolado_aff_rev_note_paid($ref, $amt));
}

/** Note un versement réussi sur une fiche rev_… : une seule fois par référence (+ montant au total versé de CETTE fiche). */
function orolado_aff_rev_note_paid(string $ref, float $delta): callable {
  return static function (&$st) use ($ref, $delta) {
    if (!isset($st['log']) || !is_array($st['log'])) $st['log'] = [];
    $isPend = (string) ($st['pending']['ref'] ?? '') === $ref;
    foreach ($st['log'] as $l) if (($l['ref'] ?? '') === $ref) { if ($isPend) unset($st['pending']); return; } // déjà noté
    if ($isPend) {
      // Ancienne écriture (avant 2026-11-21, sans « own ») : « total » = total de cette fiche après versement.
      $tot = array_key_exists('own', (array) $st['pending']) ? 0.0 : orolado_money($st['pending']['total'] ?? 0);
      unset($st['pending']);
    } else {
      $tot = 0.0;
    }
    $st['withdrawn'] = orolado_money(max(orolado_money($st['withdrawn'] ?? 0) + $delta, $tot)); // total versé par cette fiche (argent libre)
    $st['log'][] = ['ref' => $ref, 'amount' => $delta, 'at' => date('c')];
    $st['log'] = array_slice($st['log'], -500);
  };
}

/**
 * VERSEMENT (vesting) : crédite à l'affilié, en argent LIBRE (retirable ou jouable, comme aujourd'hui),
 * la part de commission qui vient d'être acquise — c.-à-d. ce qui dépasse ce qu'on lui a DÉJÀ versé.
 *   à_verser = entitled − déjà_versé   (seulement si > 0 ; jamais de reprise si le compteur redescend)
 * Idempotent : la référence encode le nouveau total versé, donc même appelé 100 fois, rien n'est payé 2 fois
 * (orolado_trade_credit_once dédouble par référence). Report négatif : si les amis gagnent, entitled
 * baisse sous « déjà_versé » → on ne verse rien de plus tant qu'il n'est pas remonté (high-water).
 * Compte admin (mode test) : versé sur la démo, jamais d'argent réel (via orolado_aff_pay_inviter).
 */
function orolado_aff_rev_run(array $db, string $inviterUid): array {
  // 2026-11-21 : toujours la fiche maison de la personne (un seul verrou, un seul compteur), quelle que soit la fiche appelée.
  if ($inviterUid !== '') {
    $grpR = orolado_aff_group($db, $inviterUid);
    if ($grpR['home'] !== '') $inviterUid = $grpR['home'];
  }
  if (!orolado_aff_rev_enabled() || $inviterUid === '') return orolado_aff_rev_wallet($db, $inviterUid);
  // 2026-11-29 (propriétaire) : PARTENAIRE PRO (site partenaires) → JAMAIS versé tout seul sur son propre compte. Ses gains
  // restent sur le site partenaires ; seul son retrait (ou son retrait automatique, s'il l'a allumé) les envoie sur le compte
  // joueur qu'il a choisi (partners_lib.php). Si partners_lib n'est pas chargé ici (admin…), on ne paie rien du tout.
  if (function_exists('orolado_aff_is_pro') && orolado_aff_is_pro($inviterUid, $db)) {
    if (function_exists('orolado_pro_auto')) { try { orolado_pro_auto($db, $inviterUid); } catch (Throwable $eP) { error_log('OROLADO pro auto ' . $eP->getMessage()); } }
    return orolado_aff_rev_wallet($db, $inviterUid);
  }
  $iu = $db['users'][$inviterUid] ?? null;
  if (!is_array($iu) || !orolado_aff_allowed($iu + ['id' => $inviterUid])) return orolado_aff_rev_wallet($db, $inviterUid);
  // 2026-11-12 (revue) : UN SEUL versement à la fois par affilié (cron, page Invitation, rafraîchissement, bouton admin
  // pouvaient tourner ensemble et payer deux fois avec deux références différentes). Verrou non bloquant : si un autre
  // versement est en cours, on ne paie rien ici (il sera fait par l'autre / au prochain passage).
  $lk = @fopen(sys_get_temp_dir() . '/oro_affrev_' . substr(hash('sha256', $inviterUid), 0, 24) . '.lock', 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return orolado_aff_rev_wallet($db, $inviterUid); }
  try {
  // 2026-11-21 : un versement resté « en cours » sur une autre fiche de la personne est d'abord terminé (même référence).
  foreach ($grpR['ids'] ?? [] as $oid) if ($oid !== $inviterUid) orolado_aff_rev_finish_other($db, (string) $oid);
  $wallet = orolado_aff_rev_wallet($db, $inviterUid);
  $entitled = orolado_money($wallet['entitled']);
  $rev = orolado_aff_read(orolado_aff_rev_name($inviterUid));
  $paid = orolado_aff_rev_paid_all($inviterUid, $db); // 2026-11-21 : déjà versé à la personne, toutes fiches comprises
  $ownPaid = orolado_money($rev['withdrawn'] ?? 0);
  // 2026-11-20 (revue double paiement) : un versement est d'abord NOTÉ « en cours » (référence + montant) AVANT d'être
  // envoyé à la caisse. Si la caisse a payé mais que la réponse s'est perdue (délai, coupure) ou que la fiche n'a pas
  // été écrite, le passage suivant renvoie EXACTEMENT la même référence (la caisse ne paie jamais 2 fois la même) au lieu
  // d'en fabriquer une nouvelle avec un total plus grand (avant : la même part pouvait être versée deux fois).
  $pend = is_array($rev['pending'] ?? null) ? $rev['pending'] : null;
  $pendDone = false;
  if ($pend) foreach ((array) ($rev['log'] ?? []) as $l) if (is_array($l) && ($l['ref'] ?? '') === (string) ($pend['ref'] ?? '')) { $pendDone = true; break; }
  // (ancienne écriture sans « own » : son total est celui de CETTE fiche ; nouvelle : celui de la personne)
  $pendCmp = $pend && array_key_exists('own', $pend) ? $paid : $ownPaid;
  if ($pend && ($pendDone || orolado_money($pend['total'] ?? 0) <= $pendCmp + 0.001)) {
    orolado_aff_with(orolado_aff_rev_name($inviterUid), static function (&$st) { unset($st['pending']); }); // déjà noté payé
    $pend = null;
  }
  if ($pend && (string) ($pend['ref'] ?? '') !== '' && orolado_money($pend['amount'] ?? 0) >= 0.01) {
    $delta = orolado_money($pend['amount']);
    $ref = (string) $pend['ref'];
  } else {
    $delta = orolado_money(floor(($entitled - $paid) * 100) / 100);
    $newTotal = orolado_money($paid + $delta);
    // Même référence qu'avant pour une personne à une seule fiche (total de la personne = total de la fiche).
    $ref = 'affrev_' . substr(hash('sha256', $inviterUid . '|' . number_format($newTotal, 2, '.', '')), 0, 20);
    if ($delta >= 0.01) {
      $ownAfter = orolado_money($ownPaid + $delta);
      orolado_aff_with(orolado_aff_rev_name($inviterUid), static function (&$st) use ($newTotal, $delta, $ref, $ownAfter) {
        $st['pending'] = ['ref' => $ref, 'amount' => $delta, 'total' => $newTotal, 'own' => $ownAfter, 'at' => date('c')];
      });
    }
  }
  if ($delta >= 0.01) {
    $ok = orolado_aff_pay_inviter($db, $inviterUid, $delta, $ref);
    if ($ok) {
      orolado_aff_with(orolado_aff_rev_name($inviterUid), orolado_aff_rev_note_paid($ref, $delta));
      $wallet = orolado_aff_rev_wallet($db, $inviterUid);
      $wallet['justPaid'] = $delta;
      // 2026-11-08 : l'affilié est prévenu (notification + e-mail) — à partir de 0,50 $, au plus une fois toutes les 6 h
      if ($delta >= 0.5 && is_file(__DIR__ . '/notify_lib.php') && orolado_rate_ok('affrev_notify', $inviterUid, 1, 21600)) {
        try { require_once __DIR__ . '/notify_lib.php'; orolado_notify_player($inviterUid, 'aff', $delta); } catch (Throwable $eN) { /* jamais bloquant */ }
      }
    }
  }
  return $wallet;
  } finally { flock($lk, LOCK_UN); fclose($lk); }
}
