<?php
// 2026-12-15 : dépôt crypto minimum 5 $ — petits envois gardés puis crédités ensemble, jamais deux fois.
require __DIR__ . '/../orolado_lib.php'; require_once __DIR__ . '/../coffre_lib.php';
$ok = 0; $ko = 0; function chk($n, $c) { global $ok, $ko; if ($c) { $ok++; echo "  OK   $n\n"; } else { $ko++; echo "  ÉCHEC $n\n"; } }
$u = 'test_small_' . bin2hex(random_bytes(4)); @unlink(coffre_small_file($u));
$a = coffre_small_plan($u, 'c1', 2.0); chk('2 $ gardé', !empty($a['hold']) && coffre_small_sum($u) == 2.0);
$b = coffre_small_plan($u, 'c1', 2.0); chk('le même envoi revu = déjà vu', !empty($b['dup']));
$c = coffre_small_plan($u, 'c2', 1.5); chk('3,50 $ toujours gardé', !empty($c['hold']) && coffre_small_sum($u) == 3.5);
$d = coffre_small_plan($u, 'c3', 2.0); chk('5,50 $ atteint → crédité en une fois', empty($d['hold']) && $d['usd'] == 5.5 && $d['cids'] == ['c1', 'c2']);
coffre_small_done($u, $d['cids'], 'c3'); chk('plus rien de gardé', coffre_small_sum($u) == 0.0);
chk('envoi déjà crédité jamais recrédité', !empty(coffre_small_plan($u, 'c1', 2.0)['dup']) && !empty(coffre_small_plan($u, 'c3', 2.0)['dup']));
$e = coffre_small_plan($u, 'c4', 20.0); chk('un envoi de 20 $ part tout de suite', empty($e['hold']) && $e['usd'] == 20.0 && !$e['cids']);
@unlink(coffre_small_file($u));
echo "RÉSULTAT : $ok OK, $ko échec(s)\n";
