<?php
declare(strict_types=1);
// Script de test : uniquement en ligne de commande, jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * MISE ×2 VERROUILLÉE (propriétaire, 2026-12-06 : « cette règle doit rester à vie, personne
 * ne doit la retirer »). Ce contrôle vérifie que l'exigence de mise ×2 du dépôt avant retrait
 * est TOUJOURS active, côté serveur (orolado_wager_check) ET côté site (js/app.js wagerStatus),
 * et qu'aucune neutralisation (retour anticipé « tout libre ») n'a été glissée dans le code.
 * Doit finir par « 0 échec(s) ».
 */
require __DIR__ . '/../orolado_lib.php';

$pass = 0; $fail = 0;
function check(string $label, bool $ok, string $extra = ''): void {
  global $pass, $fail;
  if ($ok) { $pass++; echo "  OK   $label\n"; }
  else { $fail++; echo "  ÉCHEC $label" . ($extra !== '' ? "  ($extra)" : '') . "\n"; }
}

// Un joueur qui a un dépôt validé de 10 $.
$db = ['deposits' => [['id' => 'd1', 'userId' => 'u1', 'status' => 'COMPLETED', 'amount' => 10, 'at' => '2026-12-06T00:00:00Z']]];

echo "1) Comportement de la règle ×2\n";
// A) déposé 10, misé 0, solde 10 -> doit être BLOQUÉ (il faut miser 20 d'abord).
$a = orolado_wager_check($db, ['id' => 'u1', 'realStakeVolume' => 0], 10.0);
check('déposé 10 / misé 0 : exigence = 20', abs($a['required'] - 20.0) < 0.001, 'required=' . $a['required']);
check('déposé 10 / misé 0 : retrait bloqué', $a['ok'] === false && $a['canWithdraw'] === false);
check('déposé 10 / misé 0 : solde bloqué > 0', $a['locked'] > 0.009, 'locked=' . $a['locked']);

// B) déposé 10, misé 10 (la moitié) -> encore bloqué (pas 2×).
$b = orolado_wager_check($db, ['id' => 'u1', 'realStakeVolume' => 10], 10.0);
check('déposé 10 / misé 10 : encore bloqué', $b['ok'] === false && $b['canWithdraw'] === false, 'left=' . $b['left']);

// C) déposé 10, misé 20 -> LIBRE, tout retirable.
$c = orolado_wager_check($db, ['id' => 'u1', 'realStakeVolume' => 20], 10.0);
check('déposé 10 / misé 20 : libre', $c['ok'] === true && $c['canWithdraw'] === true && $c['locked'] < 0.009);


echo "1b) Chaque dépôt misé ×2 APRÈS ce dépôt (2026-12-19 : il déposait 10 $ et retirait aussitôt)\n";
// Cas réel : 39 $ déposés avant (déjà joués 363 $), puis nouveau dépôt de 10 $ (stakeAt = 363).
$dbR = ['deposits' => [
  ['id' => 'o1', 'userId' => 'u2', 'status' => 'COMPLETED', 'amount' => 39, 'at' => '2026-12-01T00:00:00Z'],
  ['id' => 'n1', 'userId' => 'u2', 'status' => 'COMPLETED', 'amount' => 10, 'at' => '2026-12-19T06:00:00Z', 'stakeAt' => 363.41],
]];
$r1 = orolado_wager_check($dbR, ['id' => 'u2', 'realStakeVolume' => 363.41], 10.42);
check('ancien volume 363 $ : le nouveau dépôt de 10 $ reste BLOQUÉ', $r1['ok'] === false && $r1['locked'] >= 9.99 && $r1['free'] <= 0.43, 'locked=' . $r1['locked'] . ' free=' . $r1['free']);
check('reste à miser = 20 $', abs($r1['left'] - 20.0) < 0.01, 'left=' . $r1['left']);
$r2 = orolado_wager_check($dbR, ['id' => 'u2', 'realStakeVolume' => 373.41], 10.42);
check('misé 10 $ après le dépôt : encore bloqué (reste 10 $)', $r2['ok'] === false && abs($r2['left'] - 10.0) < 0.01, 'left=' . $r2['left']);
$r3 = orolado_wager_check($dbR, ['id' => 'u2', 'realStakeVolume' => 383.41], 10.42);
check('misé 20 $ après le dépôt : libre', $r3['ok'] === true && $r3['locked'] < 0.009 && $r3['free'] >= 10.41);
// Deux nouveaux dépôts : 10 $ (stakeAt 100) puis 5 $ (stakeAt 105) ; misé 125 au total → le 1er est couvert (100→120), le 2e non (120→130).
$dbT = ['deposits' => [
  ['id' => 'a', 'userId' => 'u3', 'status' => 'COMPLETED', 'amount' => 10, 'at' => '2026-12-19T01:00:00Z', 'stakeAt' => 100],
  ['id' => 'b', 'userId' => 'u3', 'status' => 'COMPLETED', 'amount' => 5, 'at' => '2026-12-19T02:00:00Z', 'stakeAt' => 105],
]];
$t1 = orolado_wager_check($dbT, ['id' => 'u3', 'realStakeVolume' => 125], 15.0);
check('2 dépôts : le 2e reste bloqué (5 $, reste 5 $)', $t1['ok'] === false && abs($t1['locked'] - 5.0) < 0.01 && abs($t1['left'] - 5.0) < 0.01, 'locked=' . $t1['locked'] . ' left=' . $t1['left']);
$srvAll = (string) file_get_contents(__DIR__ . '/../orolado_lib.php');
check('le dépôt note le total misé (stakeAt)', substr_count($srvAll, "['stakeAt'] = orolado_user_real_wagered") >= 1 && strpos($srvAll, "'stakeAt' => (isset(") !== false);

echo "2) Verrou dans le code (aucune neutralisation possible)\n";
// Serveur : la fonction DOIT calculer dépôt × 2 avant son premier return.
$srvFn = (string) file_get_contents(__DIR__ . '/../orolado_lib.php');
$pos = strpos($srvFn, 'function orolado_wager_check');
$body = $pos !== false ? substr($srvFn, $pos, 3000) : '';
$retPos = strpos($body, 'return [');
$mulPos = strpos($body, '$deposits * 2');
check('orolado_wager_check calcule bien dépôt × 2', $mulPos !== false);
check('aucun retour anticipé avant le calcul ×2', $mulPos !== false && $retPos !== false && $mulPos < $retPos, 'un « return » neutralise la règle avant le calcul ×2');

// Site : wagerStatus DOIT utiliser le multiplicateur et ne pas court-circuiter en « tout libre ».
$appJs = (string) file_get_contents(__DIR__ . '/../js/app.js');
$wpos = strpos($appJs, 'function wagerStatus');
$wbody = $wpos !== false ? substr($appJs, $wpos, 2500) : '';
check('wagerStatus utilise WAGER_MULTIPLIER', strpos($wbody, 'WAGER_MULTIPLIER') !== false && strpos($wbody, '* mult') !== false);
check('wagerStatus sans court-circuit « tout libre »', strpos($wbody, 'canWithdraw: balFree') === false, 'un retour anticipé rend tout libre');

echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
exit($fail ? 1 : 0);
