<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-12-10 (propriétaire) — question déjà réglée puis ANNULÉE (sp_admin_void_settled, sp_fix_caf_2026_once) : fausse caisse.
 * Vérifie : coupon perdu seulement par la question → rouvert puis remboursé / continué ; perdu ailleurs → reste perdu ;
 * gagné et payé → rien de repris ; jamais deux paiements ; correction CAF faite UNE seule fois.
 * Lancer : php scripts/test-void-question.php
 */
$tmp = sys_get_temp_dir() . '/orolado_void_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data/archive', 0755, true);
foreach (['orolado_lib.php', 'trade_lib.php', 'feed_lib.php', 'fair_table.php', 'aff_lib.php', 'casino_lib.php', 'sports_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test');
putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
$bal = []; $keys = []; $credits = 0;
$GLOBALS['OROLADO_FAKE_RPC'] = function (string $fn, array $a) use (&$bal, &$keys, &$credits) {
  $u = $a['p_user'];
  if ($fn === 'debit_real') { if (($bal[$u] ?? 0) + 0.009 < $a['p_amount']) return ['ok' => false, 'reason' => 'insufficient']; $bal[$u] = round(($bal[$u] ?? 0) - $a['p_amount'], 2); return ['ok' => true, 'real' => $bal[$u]]; }
  if ($fn === 'resolve_trade') { $k = $u . '|' . $a['p_order']; if (!isset($keys[$k])) { $keys[$k] = 1; $credits++; $bal[$u] = round(($bal[$u] ?? 0) + $a['p_amount'], 2); } return ['ok' => true, 'real' => $bal[$u]]; }
  return null;
};
$GLOBALS['OROLADO_FAKE_HTTP'] = function () { return []; };
$GLOBALS['SB_FAKE_PUSH'] = [];
require $tmp . '/orolado_lib.php'; require $tmp . '/trade_lib.php'; require $tmp . '/aff_lib.php'; require $tmp . '/casino_lib.php'; require $tmp . '/sports_lib.php';
foreach (['seed-2026-10', 'seed-2026-10b', 'seed-2026-10c', 'seed-2026-10d', 'seed-2026-10e', 'market-2026-10-21', 'draw-2026-10', 'stale-2026-10'] as $fl) @file_put_contents(sp_dir() . DIRECTORY_SEPARATOR . $fl . '.done', '1');
$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }
$A = 'aaaaaaaa-1111-2222-3333-444444444444';
$db = blank_db();
$db['users']['u_a'] = ['id' => 'u_a', 'email' => 'a@gmail.com', 'role' => 'user', 'sbId' => $A];
save_db(orolado_data_file(), $db); $bal[$A] = 0.0;
$now = time();
$opt = static fn(string $k, float $o) => ['k' => $k, 'label' => $k, 'odd' => $o];
$evs = [
  ['id' => 'pdcafpoty2026', 'title' => "CAF Awards (7 déc.) : Joueur africain de l'année 2026 ?", 'sport' => 'pred', 'league' => '', 'start' => $now - 86400, 'endAt' => $now - 3600, 'status' => 'open', 'opts' => [$opt('hakimi', 1.45), $opt('salah', 9.0)]],
  ['id' => 'pdapple', 'title' => 'Plus grosse capitalisation au 31 déc. 2026 ?', 'sport' => 'pred', 'league' => '', 'start' => $now + 86400 * 20, 'endAt' => $now + 86400 * 21, 'status' => 'open', 'opts' => [$opt('apple', 2.85), $opt('nvidia', 1.5)]],
  ['id' => 'pdgambie', 'title' => 'Présidentielle Gambie', 'sport' => 'pred', 'league' => '', 'start' => $now - 86400 * 4, 'endAt' => $now - 86400 * 3, 'status' => 'open', 'opts' => [$opt('barrow', 1.23), $opt('autre', 4.0)]],
];
sp_with('events.json', static function (array &$s) use ($evs) { $s['e'] = $evs; return true; });
$sel = static fn(string $ev, string $k, float $o) => ['ev' => $ev, 'k' => $k, 'odd' => $o];
$bets = [
  ['id' => 'b1', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 2.0, 'odd' => 1.45, 'sel' => [$sel('pdcafpoty2026', 'hakimi', 1.45)], 'status' => 'open', 'at' => $now - 3000],
  ['id' => 'b2', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 0.8, 'odd' => 4.13, 'sel' => [$sel('pdcafpoty2026', 'hakimi', 1.45), $sel('pdapple', 'apple', 2.85)], 'status' => 'open', 'at' => $now - 3000],
  ['id' => 'b3', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 1.0, 'odd' => 5.8, 'sel' => [$sel('pdcafpoty2026', 'hakimi', 1.45), $sel('pdgambie', 'autre', 4.0)], 'status' => 'open', 'at' => $now - 3000],
  ['id' => 'b4', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 1.0, 'odd' => 9.0, 'sel' => [$sel('pdcafpoty2026', 'salah', 9.0)], 'status' => 'open', 'at' => $now - 3000],
];
sp_with('bets.json', static function (array &$s) use ($bets) { $s['b'] = $bets; return true; });
$bet = static function (string $id): array { foreach ((array) sp_with('bets.json', static fn(array &$s) => $s['b'] ?? []) as $b) if ($b['id'] === $id) return $b; return []; };

echo "1) Mauvais résultat donné (Salah) : situation de départ\n";
sp_admin_settle($db, 'pdgambie', 'barrow');
sp_admin_settle($db, 'pdcafpoty2026', 'salah');
check('b1, b2, b3 perdus ; b4 gagné et payé 9 $', $bet('b1')['status'] === 'lost' && $bet('b2')['status'] === 'lost' && $bet('b3')['status'] === 'lost' && $bet('b4')['status'] === 'won' && abs($bal[$A] - 9.0) < 0.001, json_encode([$bet('b1')['status'], $bet('b2')['status'], $bet('b3')['status'], $bet('b4')['status'], $bal[$A]]));

echo "2) Question annulée une fois (correction CAF)\n";
sp_fix_caf_2026_once();
$e = array_values(array_filter(sp_events(), static fn($x) => $x['id'] === 'pdcafpoty2026'))[0];
check('question : résultat « void », ancien résultat gardé', $e['result'] === 'void' && $e['oldResult'] === 'salah');
check('b1 (simple Hakimi) : remboursé 2 $ (nouvelle référence)', $bet('b1')['status'] === 'void' && abs((float) $bet('b1')['win'] - 2.0) < 0.001 && isset($keys[$A . '|b1_v1']), json_encode($bet('b1')));
check('b2 (Hakimi + Apple en cours) : rouvert, continue avec Apple', $bet('b2')['status'] === 'open' && $bet('b2')['sel'][0]['r'] === 'void' && empty($bet('b2')['sel'][1]['r']));
check('b3 (perdu aussi sur la Gambie) : reste perdu', $bet('b3')['status'] === 'lost');
check('b4 (gagné, déjà payé) : rien de repris', $bet('b4')['status'] === 'won' && abs($bal[$A] - 11.0) < 0.001, (string) $bal[$A]);
$flag = sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026.done';
check('correction notée (fichier) : 1 question, 1 coupon rouvert… ', is_file($flag) && str_contains((string) file_get_contents($flag), 'pdcafpoty2026'), (string) @file_get_contents($flag));

echo "3) Jamais deux fois\n";
$c0 = $credits; sp_fix_caf_2026_once(); sp_resolve($db); $r2 = sp_admin_void_settled($db, 'pdcafpoty2026');
check('relancé : rien de plus payé, « Déjà annulé »', $credits === $c0 && empty($r2['ok']) && ($r2['reason'] ?? '') === 'Déjà annulé', json_encode($r2));

echo "4) Le reste du coupon b2 se règle normalement (Apple gagne → 0,80 × 2,85)\n";
sp_admin_settle($db, 'pdapple', 'apple');
check('b2 gagné 2,28 $, payé une fois', $bet('b2')['status'] === 'won' && abs((float) $bet('b2')['win'] - 2.28) < 0.001 && abs($bal[$A] - 13.28) < 0.001 && isset($keys[$A . '|b2_v1']), json_encode([$bet('b2')['win'] ?? null, $bal[$A]]));

echo "5) 2e décision du propriétaire : TOUS les coupons avec la question CAF sont remboursés (sp_fix_caf_2026_v2)\n";
$evs[0]['status'] = 'settled'; $evs[0]['result'] = 'salah'; $evs[1]['status'] = 'open'; unset($evs[1]['result']);
sp_with('events.json', static function (array &$s) use ($evs) { $s['e'] = $evs; return true; });
$H = $sel('pdcafpoty2026', 'hakimi', 1.45);
$bets = [
  ['id' => 'c1', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 2.0, 'sel' => [$H + ['r' => 'lost']], 'status' => 'lost', 'win' => 0.0, 'at' => $now],
  ['id' => 'c2', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 3.0, 'sel' => [$H, $sel('pdapple', 'apple', 2.85)], 'status' => 'lost', 'win' => 0.0, 'at' => $now],
  ['id' => 'c3', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 4.0, 'sel' => [$H, $sel('pdgambie', 'autre', 4.0)], 'status' => 'lost', 'win' => 0.0, 'at' => $now],
  ['id' => 'c4', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 1.0, 'sel' => [$sel('pdcafpoty2026', 'salah', 9.0)], 'status' => 'won', 'win' => 9.0, 'at' => $now],
  ['id' => 'c5', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 5.0, 'sel' => [$sel('pdcafpoty2026', 'salah', 9.0), $sel('pdapple', 'apple', 2.85)], 'status' => 'open', 'at' => $now],
  ['id' => 'c6', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 6.0, 'sel' => [$H, $sel('pdapple', 'apple', 2.85)], 'status' => 'open', 'rp' => 1, 'at' => $now],
  ['id' => 'c7', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 7.0, 'sel' => [$H, $sel('pdapple', 'apple', 2.85)], 'status' => 'open', 'co' => 3.0, 'copaid' => 1, 'at' => $now],
  ['id' => 'c8', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 1.5, 'sel' => [$sel('pdapple', 'apple', 2.85)], 'status' => 'open', 'at' => $now],
];
sp_with('bets.json', static function (array &$s) use ($bets) { $s['b'] = $bets; return true; });
@unlink(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done');
$b0 = $bal[$A]; $c0 = $credits;
$r = sp_fix_caf_2026_v2();
$e = array_values(array_filter(sp_events(), static fn($x) => $x['id'] === 'pdcafpoty2026'))[0];
check('question : « void »', $e['result'] === 'void');
$allVoid = true; foreach (['c1', 'c2', 'c3', 'c5', 'c6'] as $id) { $x = $bet($id); if ($x['status'] !== 'void' || abs((float) $x['win'] - (float) $x['stake']) > 0.001 || !isset($keys[$A . '|' . $id . '_caf'])) $allVoid = false; }
check('c1, c2, c3, c5, c6 : « Remboursé », mise entière rendue (2+3+4+5+6 = 20 $)', $allVoid && abs($bal[$A] - $b0 - 20.0) < 0.001 && $credits - $c0 === 5, json_encode([$bal[$A] - $b0, $r]));
check('coupons toujours visibles (pas supprimés) : 8 coupons', count((array) sp_with('bets.json', static fn(array &$s) => $s['b'] ?? [])) === 8);
check('c4 gagné, c7 encaissé, c8 sans la question : inchangés', $bet('c4')['status'] === 'won' && isset($bet('c7')['co']) && $bet('c7')['status'] === 'open' && $bet('c8')['status'] === 'open');
check('fichier « terminé » écrit', is_file(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done'));
$c0 = $credits; @unlink(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done'); sp_fix_caf_2026_v2(); sp_resolve($db);
check('relancé : rien payé deux fois, toujours « Remboursé »', $credits === $c0 && $bet('c2')['status'] === 'void', (string) ($credits - $c0));
sp_admin_settle($db, 'pdapple', 'apple');
check('plus tard Apple gagne : c2 / c6 restent « Remboursé », c8 gagné', $bet('c2')['status'] === 'void' && $bet('c6')['status'] === 'void' && $bet('c8')['status'] === 'won');

echo "6) Base injoignable pendant le remboursement : réessayé ensuite, jamais perdu\n";
$bets = [['id' => 'd1', 'uid' => 'u_a', 'mode' => 'real', 'stake' => 2.5, 'sel' => [$H], 'status' => 'lost', 'win' => 0.0, 'at' => $now]];
sp_with('bets.json', static function (array &$s) use ($bets) { $s['b'] = $bets; return true; });
@unlink(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done'); @unlink(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.tries');
$okRpc = $GLOBALS['OROLADO_FAKE_RPC']; $GLOBALS['OROLADO_FAKE_RPC'] = static fn() => null;
$r = sp_fix_caf_2026_v2();
check('échec : pas « terminé », coupon marqué à payer', $r['fail'] === 1 && !is_file(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done') && empty($bet('d1')['cafPaid']), json_encode($r));
$GLOBALS['OROLADO_FAKE_RPC'] = $okRpc; $b0 = $bal[$A];
$r = sp_fix_caf_2026_v2();
check('passage suivant : payé 2,50 $, terminé', $r['paid'] === 1 && abs($bal[$A] - $b0 - 2.5) < 0.001 && !empty($bet('d1')['cafPaid']) && is_file(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done'), json_encode($r));

echo "7) DÉCISION FINALE (règle des grands sites, sp_fix_caf_2026_v3) : la question compte « Remboursé » dans le coupon, le reste continue\n";
$evs[0]['status'] = 'settled'; $evs[0]['result'] = 'void'; $evs[1]['status'] = 'open'; unset($evs[1]['result']); $evs[2]['status'] = 'settled'; $evs[2]['result'] = 'barrow';
sp_with('events.json', static function (array &$s) use ($evs) { $s['e'] = $evs; return true; });
$B = 'bbbbbbbb-1111-2222-3333-444444444444'; $db['users']['u_b'] = ['id' => 'u_b', 'email' => 'b@gmail.com', 'role' => 'user', 'sbId' => $B]; save_db(orolado_data_file(), $db); $bal[$B] = 0.0;
$V = static fn(string $id, string $uid, float $st, array $sels) => ['id' => $id, 'uid' => $uid, 'mode' => 'real', 'stake' => $st, 'sel' => $sels, 'status' => 'void', 'win' => $st, 'done' => $now, 'cafr' => 1, 'cafWas' => 'lost', 'cafPaid' => 1, 'at' => $now];
$Hv = $H + ['r' => 'void'];
$bets = [
  $V('e1', 'u_a', 2.0, [$Hv]),                                             // question seule : reste remboursé
  $V('e2', 'u_a', 10.0, [$Hv, $sel('pdapple', 'apple', 2.85)]),            // Apple en cours : rouvert, continue
  $V('e3', 'u_a', 4.0, [$Hv, $sel('pdgambie', 'autre', 4.0)]),             // Gambie perdue : redevient perdu
  $V('e4', 'u_a', 1.0, [$Hv, $sel('pdgambie', 'barrow', 1.23)]),           // Gambie gagnée : payé 1,23
  $V('e5', 'u_b', 660.0, [$Hv, $sel('pdgambie', 'autre', 4.0)]),           // solde trop bas : reste remboursé, admin prévenu
];
sp_with('bets.json', static function (array &$s) use ($bets) { $s['b'] = $bets; return true; });
foreach (['v3.done', 'v3.tries', 'v2.done'] as $f) @unlink(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-' . $f);
$bal[$A] = 50.0; $bal[$B] = 100.0; $a0 = $bal[$A];
$r = sp_fix_caf_2026_v3();
check('e1 (question seule) : reste « Remboursé »', $bet('e1')['status'] === 'void');
check('e2 : mise reprise, rouvert, continue avec Apple', $bet('e2')['status'] === 'open' && $bet('e2')['sel'][0]['r'] === 'void', json_encode($bet('e2')));
check('e3 : perdu sur la Gambie → redevient « Perdu »', $bet('e3')['status'] === 'lost');
check('e4 : Gambie gagnée → « Gagné » 1,23 $', $bet('e4')['status'] === 'won' && abs((float) $bet('e4')['win'] - 1.23) < 0.001);
check('solde A : −10 −4 −1 (repris) +1,23 (gagné) = 50 − 13,77', abs($bal[$A] - ($a0 - 15.0 + 1.23)) < 0.001, (string) $bal[$A]);
check('e5 (660, solde 100) : rien de négatif, reste « Remboursé », signalé', $bet('e5')['status'] === 'void' && abs($bal[$B] - 100.0) < 0.001 && ($bet('e5')['cafv3'] ?? '') === 'low' && $r['kept'] === 1, json_encode($r));
check('v2 ne tournera plus ; v3 terminé', is_file(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v2.done') && is_file(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v3.done'));
$a1 = $bal[$A]; @unlink(sp_dir() . DIRECTORY_SEPARATOR . 'fix-caf-2026-v3.done'); sp_fix_caf_2026_v3();
check('relancé : rien repris ni payé deux fois', abs($bal[$A] - $a1) < 0.001 && $bet('e2')['status'] === 'open', (string) $bal[$A]);
sp_admin_settle($db, 'pdapple', 'apple');
check('Apple gagne : e2 payé 28,50 $ (10 × 2,85), une fois', $bet('e2')['status'] === 'won' && abs($bal[$A] - $a1 - 28.5) < 0.001, (string) ($bal[$A] - $a1));

echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
exit($fail ? 1 : 0);
