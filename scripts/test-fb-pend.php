<?php
// Contrôle : dépôts envoyés à Facebook par le téléphone (orolado_fb_pend). Doit finir par « 0 échec(s) ».
require __DIR__ . '/../orolado_lib.php';
$ok = 0; $ko = 0; $t = function ($c, $m) use (&$ok, &$ko) { if ($c) $ok++; else { $ko++; echo "ÉCHEC : $m\n"; } };
$uid = 'u_fbtest_' . bin2hex(random_bytes(3));
$db = ['users' => [$uid => ['id' => $uid, 'email' => 'x@y.z']], 'deposits' => [
  ['id' => 'D1', 'userId' => $uid, 'status' => 'COMPLETED', 'amount' => 10, 'paidAt' => date('c')],
  ['id' => 'D2', 'userId' => $uid, 'status' => 'PENDING', 'amount' => 20, 'paidAt' => date('c')],
  ['id' => 'D3', 'userId' => $uid, 'status' => 'COMPLETED', 'amount' => 5, 'paidAt' => date('c', time() - 9 * 86400)],
  ['id' => 'D4', 'userId' => 'autre', 'status' => 'COMPLETED', 'amount' => 7, 'paidAt' => date('c')],
  ['id' => 'D5', 'userId' => $uid, 'status' => 'COMPLETED', 'amount' => 3, 'paidAt' => date('c', time() - 3 * 86400)],
]];
$r = orolado_fb_pend($db, $uid);
$ids = array_column($r['list'], 'id');
$t($ids === ['D1', 'D5'], '1) seulement les dépôts payés de 7 jours du joueur : ' . json_encode($ids));
$t(($r['list'][0]['v'] ?? 0) == 10, '2) montant');
orolado_fb_pend($db, $uid, ['D1', 'D4', 'X']);
$ids = array_column(orolado_fb_pend($db, $uid)['list'], 'id');
$t($ids === ['D5'], '3) D1 envoyé une seule fois : ' . json_encode($ids));
orolado_fb_pend($db, $uid, ['D5']);
$t(orolado_fb_pend($db, $uid)['list'] === [], '4) plus rien à envoyer');
$t(orolado_fb_pend($db, 'autre')['list'][0]['id'] === 'D4', '5) l\'autre joueur garde le sien (D4 pas pris par erreur)');
@unlink(orolado_data_dir() . '/fb/p_' . $uid . '.json'); @unlink(orolado_data_dir() . '/fb/p_autre.json');
echo "RÉSULTAT : $ok OK, $ko échec(s)\n";
