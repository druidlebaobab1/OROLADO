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

  // Inscriptions, premiers dépôts, dépôts (nombre et montant) : amis de toutes ses fiches.
  orolado_aff_build_indexes($db);
  try {
    foreach (orolado_aff_friends($uid, $db) as $f) {
      $fu = (string) ($f['uid'] ?? '');
      $t = (int) strtotime((string) ($f['at'] ?? ''));
      $all['reg']++;
      if ($t > 0) { $d = $dayOf($t); if (isset($rows[$d])) $rows[$d]['reg']++; }
      $deps = $fu !== '' ? orolado_aff_real_deposits($db, $fu) : [];
      if (!$deps) {
        // Ancien ami sans dépôt lisible ici : on garde au moins ce que sa fiche d'invitation a noté (tout le temps seulement).
        if (!empty($f['paid'])) { $all['ftd']++; $all['depN'] += max(1, (int) ($f['n'] ?? 0)); $all['dep'] += (float) ($f['deposit'] ?? 0); }
        continue;
      }
      $all['ftd']++;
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
  return ['ok' => true, 'days' => $days, 'rows' => $outRows, 'period' => $period, 'all' => $all];
}
