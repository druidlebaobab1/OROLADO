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
