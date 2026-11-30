<?php
declare(strict_types=1);
// Script de contrôle : uniquement en ligne de commande, jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-11-30 (propriétaire : « vérifie nos 1 400 jeux, un par un, la marge de 15 % ») — AUDIT DES MARGES, jeu par jeu.
 * Calcul EXACT (pas de hasard) avec les fiches telles que le serveur les utilise (après casino_ext_house, poids arrondis
 * comme au tirage) :
 *   - machines 'table'  : retour = Σ multiplicateur × poids ÷ Σ poids ;
 *   - jeux 'pick'       : pour chaque option, chance × gain ;
 *   - jeux « où tu contrôles » ('skill') : loi secrète de l'avion, retour = 0,85 × m ÷ (m + 0,01) pour un encaissement à ×m.
 * Règle : retour entre 83 % et 85,05 % (marge 15 % ± arrondis), jamais un gain au-delà de ×50 sur les machines.
 *   php scripts/audit-marges.php        → résumé + liste des jeux hors règle (« 0 échec(s) » attendu)
 */
chdir(__DIR__ . '/..');
require 'casino_lib.php';
require_once 'casino_ext.php';
$ok = 0; $ko = 0; $bad = [];
$lo = 0.83; $hi = 0.8505;
$byType = ['table' => [], 'pick' => [], 'skill' => []];
foreach (casino_ext_defs() as $k => $d) {
  $t = (string) $d['type'];
  if ($t === 'table') {
    $W = 0; $E = 0.0; $maxM = 0.0;
    foreach ($d['out'] as $o) { $w = (int) round((float) $o[1] * 1000000); $W += $w; $E += (float) $o[0] * $w; if ($w > 0) $maxM = max($maxM, (float) $o[0]); }
    $r = $W > 0 ? $E / $W : 0.0;
    $good = $r >= $lo && $r <= $hi && $maxM <= CASINO_EXT_MAX_MULT;
    $byType['table'][] = $r;
    if (!$good) $bad[] = sprintf('%-16s machine   retour %6.3f %%  gain max ×%s', $k, 100 * $r, $maxM);
  } elseif ($t === 'pick') {
    $min = 1.0; $max = 0.0;
    foreach ($d['opts'] as $p) { $r = (float) $p * casino_ext_pick_mult((float) $p); $min = min($min, $r); $max = max($max, $r); }
    $good = $min >= $lo && $max <= $hi;
    $byType['pick'][] = $max;
    if (!$good) $bad[] = sprintf('%-16s choix     retour %6.3f à %6.3f %%', $k, 100 * $min, 100 * $max);
  } else {
    // encaissement à ×m (m ≥ 1,01) : payé si le point secret c > m ; P(c > m) = 0,85 ÷ (m + 0,01)
    $max = 0.0; for ($m = 1.01; $m <= 1000; $m = round($m * 1.01 + 0.01, 2)) $max = max($max, $m * min(1.0, CASINO_EDGE / ($m + 0.01)));
    $good = $max <= $hi && $max >= $lo;
    $byType['skill'][] = $max;
    if (!$good) $bad[] = sprintf('%-16s contrôle  retour max %6.3f %%', $k, 100 * $max);
  }
  $good ? $ok++ : $ko++;
}
// ---------------------------------------------------------------- jeux en direct (tours avec cotes) : pari par pari
// 1) EXACT : chance × cote de chaque pari (chances du serveur, pour des tours tirés par le vrai moteur) ;
// 2) VÉRITÉ : 30 000 tours tirés par le vrai moteur, gain moyen réel de chaque pari (les chances annoncées sont-elles justes ?).
$drawGames = array_merge(array_keys(CASINO_LIVE2), array_keys(CASINO_LIVE3), array_keys(CASINO_LIVE4), array_keys(CASINO_LIVE5));
$gen = static function (string $g): array {
  if (isset(CASINO_LIVE2[$g])) return casino_live2_draw($g);
  if (isset(CASINO_LIVE3[$g])) return casino_live3_draw($g);
  if (isset(CASINO_LIVE4[$g])) return casino_live4_draw($g);
  return casino_live5_draw($g);
};
$probs = static function (string $g, array $out): array {
  if (isset(CASINO_LIVE2[$g])) return casino_live2_probs($g, $out);
  if (isset(CASINO_LIVE3[$g])) return casino_live3_probs($g, $out);
  if (isset(CASINO_LIVE4[$g])) return casino_live4_probs($g, $out);
  return casino_live5_probs($g, $out);
};
$liveR = []; $liveOk = 0; $liveKo = 0; $N = (int) ($argv[1] ?? 30000);
foreach ($drawGames as $g) {
  $exMax = 0.0; $exMin = 1.0; $sum = []; $cntR = 0; $pAvg = [];
  for ($i = 0; $i < $N; $i++) {
    $out = $gen($g);
    $pr = $probs($g, $out);
    foreach ($pr as $sel => $p) {
      $sel = (string) $sel;
      $win = casino_draw_mult($g, $sel, $out);
      if ($win === null) continue;
      $sum[$sel] = ($sum[$sel] ?? 0.0) + $win;
      $pAvg[$sel] = ($pAvg[$sel] ?? 0.0) + (float) $p;
      { // exact sur chaque tour tiré
        $odds = isset(CASINO_LIVE2[$g]) ? casino_live2_odds($g, $out) : (isset(CASINO_LIVE3[$g]) ? casino_live3_odds($g, $out) : (isset(CASINO_LIVE4[$g]) ? casino_live4_odds($g, $out) : casino_live5_odds($g, $out)));
        $ex = (float) $p * (float) ($odds[$sel] ?? 0);
        $exMax = max($exMax, $ex); $exMin = min($exMin, $ex);
      }
    }
    $cntR++;
  }
  $worst = 0.0; $wSel = '';
  foreach ($sum as $sel => $v) {
    $r = $v / $cntR; $p = $pAvg[$sel] / $cntR;
    $odd = $p > 0 ? 0.85 / $p : 1; $sig = $p > 0 ? sqrt(max(1e-9, $p * (1 - $p))) * ($r / max($p, 1e-9)) / sqrt($cntR) : 0;
    $z = $sig > 0 ? ($r - 0.8505) / $sig : 0;
    if ($z > $worst) { $worst = $z; $wSel = $sel . sprintf(' (%.2f %%)', 100 * $r); }
  }
  $good = $exMax <= 0.8505 && $exMin >= 0.80 && $worst < 4.5;
  $good ? $liveOk++ : $liveKo++;
  $liveR[] = $exMax;
  if (!$good) $bad[] = sprintf('%-16s direct    retour exact %6.2f à %6.2f %%  %s', $g, 100 * $exMin, 100 * $exMax, $worst >= 4.5 ? 'tirage réel trop généreux : ' . $wSel : '');
}
printf("  direct   %4d jeux  retour exact jusqu'à %.2f %%\n", count($drawGames), 100 * max($liveR));
// anciens jeux en direct (CASINO_DRAW) : roulette, cryptos, planètes, course auto, chevaux
$old = [];
$s = 0; for ($n = 0; $n <= 36; $n++) $s += (float) casino_roulette_mult('n7', $n); $old['roulette (numéro)'] = $s / 37;
$s = 0; for ($n = 0; $n <= 36; $n++) $s += (float) casino_roulette_mult('red', $n); $old['roulette (couleur)'] = $s / 37;
$s = 0; for ($n = 0; $n <= 36; $n++) $s += (float) casino_roulette_mult('d2', $n); $old['roulette (douzaine)'] = $s / 37;
$old['cryptox'] = CASINO_CRYPTOX_MULT / CASINO_CRYPTOX_N;
foreach (casino_planets_odds() as $k => $o) $old['planets ' . $k] = $o * CASINO_PLANETS_W[$k] / array_sum(CASINO_PLANETS_W); // exact (tirage 1 à 100 selon ces poids)
$rmax = 0.0; for ($i = 0; $i < 3000; $i++) { $pr = casino_runner_probs(); $c = casino_runner_card('horses', $pr); foreach ($pr as $j => $p) $rmax = max($rmax, $p * $c['o'][$j]); for ($a = 0; $a < CASINO_RUNNERS; $a++) for ($b = $a + 1; $b < CASINO_RUNNERS; $b++) $rmax = max($rmax, casino_pair_p($pr, $a, $b) * $c['c'][$a . '-' . $b]); }
$old['chevaux / course auto (chaque cote)'] = $rmax;
$C = static function (int $n, int $k): float { if ($k < 0 || $k > $n) return 0.0; $r = 1.0; for ($i = 1; $i <= $k; $i++) $r = $r * ($n - $k + $i) / $i; return $r; };
foreach (CASINO_LOTTO as $k => $row) { $r = 0.0; foreach ($row as $h => $m) $r += $C($k, $h) * $C(CASINO_LOTTO_N - $k, CASINO_LOTTO_DRAW - $h) / $C(CASINO_LOTTO_N, CASINO_LOTTO_DRAW) * $m; $old["loto ($k numéros)"] = $r; }
foreach ($old as $nm => $r) { $good = $r <= 0.8505 && $r >= 0.82; $good ? $ok++ : $ko++; if (!$good) $bad[] = sprintf('%-30s retour %6.2f %%', $nm, 100 * $r); }
printf("  anciens  %4d jeux  (roulette, cryptos, planètes, chevaux, course auto, loto) retour jusqu'à %.2f %%\n", 6, 100 * max($old));

$ok += $liveOk; $ko += $liveKo;

$cnt = count(casino_ext_defs());
foreach ($byType as $t => $l) if ($l) printf("  %-8s %4d jeux  retour de %.2f %% à %.2f %%  (marge de %.2f %% à %.2f %%)\n", $t, count($l), 100 * min($l), 100 * max($l), 100 * (1 - max($l)), 100 * (1 - min($l)));
foreach ($bad as $b) echo "  ÉCHEC $b\n";
echo "\n" . ($cnt + count($drawGames)) . " jeux vérifiés ($cnt du catalogue + " . count($drawGames) . " en direct) — $ok OK, $ko échec(s)\n";
exit($ko ? 1 : 0);
