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
  $blank = ['clicks' => 0, 'reg' => 0, 'ftd' => 0, 'depN' => 0, 'dep' => 0.0, 'income' => 0.0];
  $rows = array_fill_keys($keys, $blank);
  $all = $blank;

  // Clics : par jour (compteur du serveur, jour UTC) ; le total de tout le temps vient du compteur général.
  foreach (orolado_partner_click_days($uid, $db) as $d => $n) if (isset($rows[$d])) $rows[$d]['clicks'] += $n;
  $all['clicks'] = (int) (orolado_aff_own_all($uid, $db)['clicks'] ?? 0);

  // Par code promo (comme les « sub-ID » des grandes plateformes) : quel réseau rapporte le plus.
  $defCode = function_exists('orolado_aff_code') ? orolado_aff_code(orolado_aff_home($db, $uid)) : '';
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
    $friendsAll = orolado_aff_friends($uid, $db);
    if (function_exists('orolado_aff_rev_aggregate') && count($friendsAll) <= (defined('OROLADO_AFF_BIG') ? OROLADO_AFF_BIG : 1500)) {
      $pctG = function_exists('orolado_aff_rev_pct') ? orolado_aff_rev_pct() : 0.6;
      $genBy = [];
      foreach ((array) (orolado_aff_rev_aggregate($db, $uid)['friends'] ?? []) as $fr) $genBy[(string) ($fr['uid'] ?? '')] = $pctG * (float) ($fr['ngr'] ?? 0);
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
      $first = true;
      foreach ($deps as $dp) {
        $all['depN']++; $all['dep'] += (float) $dp['amount'];
        if ($dp['ts'] > 0) {
          $d = $dayOf((int) $dp['ts']);
          if (isset($rows[$d])) { $rows[$d]['depN']++; $rows[$d]['dep'] += (float) $dp['amount']; if ($first) $rows[$d]['ftd']++; }
        }
        $first = false;
      }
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
    $r['dep'] = orolado_money($r['dep']); $r['income'] = orolado_money($r['income']);
    $d = (string) $d; // clés « 20261129 » lues comme des nombres par PHP
    $outRows[] = ['d' => substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2)] + $r;
  }
  $period['dep'] = orolado_money($period['dep']); $period['income'] = orolado_money($period['income']);
  $all['dep'] = orolado_money($all['dep']); $all['income'] = orolado_money($all['income']);
  if ($defCode !== '' && !isset($codes[$defCode])) $codes[$defCode] = $cBlank;
  $codeRows = [];
  foreach ($codes as $c => $r) {
    $codeRows[] = ['code' => (string) $c, 'def' => (string) $c === $defCode, 'clicks' => $r['clicks'], 'reg' => $r['reg'], 'ftd' => $r['ftd'], 'depN' => $r['depN'],
      'dep' => orolado_money($r['dep']), 'gen' => $genBy === null ? null : orolado_money($r['gen'])];
  }
  usort($codeRows, static fn($a, $b) => [$b['def'] ? 1 : 0, $b['reg'], $b['clicks']] <=> [$a['def'] ? 1 : 0, $a['reg'], $a['clicks']]);
  return ['ok' => true, 'days' => $days, 'rows' => $outRows, 'period' => $period, 'all' => $all, 'codes' => $codeRows];
}
