<?php
declare(strict_types=1);
// Ligne de commande seulement. 2026-11-28 — mode vidéo Trench Defense : compte ADMIN seulement, mise ≤ 1 $, multiplicateur choisi ;
// les joueurs et les autres jeux ne sont jamais touchés. Fausse caisse, dossier temporaire.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$tmp = sys_get_temp_dir() . '/orolado_vid_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data/archive', 0755, true);
foreach (['orolado_lib.php', 'trade_lib.php', 'feed_lib.php', 'fair_table.php', 'aff_lib.php', 'casino_lib.php', 'casino_ext.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test'); putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
$bal = []; $keys = [];
$GLOBALS['OROLADO_FAKE_RPC'] = function (string $fn, array $a) use (&$bal, &$keys) {
  $u = $a['p_user'];
  if ($fn === 'debit_real') { if (($bal[$u] ?? 0) + 1e-9 < $a['p_amount']) return ['ok' => false, 'reason' => 'insufficient']; $bal[$u] = round(($bal[$u] ?? 0) - $a['p_amount'], 2); return ['ok' => true, 'real' => $bal[$u]]; }
  if ($fn === 'resolve_trade') { $k = $u . '|' . $a['p_order']; if (!isset($keys[$k])) { $keys[$k] = 1; $bal[$u] = round(($bal[$u] ?? 0) + $a['p_amount'], 2); } return ['ok' => true, 'real' => $bal[$u]]; }
  return null;
};
$GLOBALS['OROLADO_FAKE_HTTP'] = function () { return []; };
mkdir($tmp . '/casino_ext'); foreach (glob(__DIR__ . '/../casino_ext/*.php') ?: [] as $f) copy($f, $tmp . '/casino_ext/' . basename($f));
require $tmp . '/orolado_lib.php'; require $tmp . '/trade_lib.php'; require $tmp . '/aff_lib.php'; require $tmp . '/casino_lib.php';
$pass = 0; $fail = 0;
function ck(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }
$adm = ['id' => 'aaaaaaaa-0000-4000-8000-000000000001', 'role' => 'admin', 'email' => 'admin@orolado.com'];
$usr = ['id' => 'bbbbbbbb-0000-4000-8000-000000000002', 'role' => 'user', 'email' => 'joueur@test.oro'];
foreach ([$adm, $usr] as $u) $bal[$u['id']] = 1000.0;
$db = blank_db(); $db['users'][$adm['id']] = $adm; $db['users'][$usr['id']] = $usr; save_db(orolado_data_file(), $db);
$c = static function (array $u, string $g): float { $st = casino_with(casino_user_file($u['id']), static fn(array &$s) => $s['g'][$g] ?? []); return (float) ($st['c'] ?? 0); };
$r = casino_skill_act($db, $adm, 'trenchdef', 'start', 'real', 0.10, ['video' => 30]);
ck('admin, Trench Defense, ?video=30 : la partie monte jusqu\'à ×30', !empty($r['ok']) && abs($c($adm, 'trenchdef') - 32.4) < 0.001, json_encode($r) . ' c=' . $c($adm, 'trenchdef'));
$N = 0; $hi = 0; for ($i = 0; $i < 40; $i++) { casino_with(casino_user_file($usr['id']), static function (array &$s) { unset($s['g']['trenchdef']); return true; }); casino_skill_act($db, $usr, 'trenchdef', 'start', 'real', 0.10, ['video' => 30]); $N++; if (abs($c($usr, 'trenchdef') - 32.4) < 0.001) $hi++; }
ck('joueur normal qui envoie ?video=30 : jamais', $hi === 0, "$hi sur $N");
casino_with(casino_user_file($adm['id']), static function (array &$s) { unset($s['g']['trenchdef']); return true; });
$bal[$adm['id']] = 100000.0;
casino_skill_act($db, $adm, 'trenchdef', 'start', 'real', 6000.0, ['video' => 30]);
ck('admin mais mise de 6 000 $ (> 5 000 $) : jamais', abs($c($adm, 'trenchdef') - 32.4) > 0.001);
casino_skill_act($db, $adm, 'commando', 'start', 'real', 0.10, ['video' => 30]);
ck('admin sur un autre jeu non concerné (Commando) : jamais', abs($c($adm, 'commando') - 32.4) > 0.001);
// 2026-12-06 (propriétaire) : le mode vidéo marche sur les 6 jeux de guerre / zombies (avant : Trench Defense seul)
foreach (['forestambush', 'junglestrike', 'zombiesiege', 'deadhighway', 'graveyardnight'] as $gw) {
  casino_with(casino_user_file($adm['id']), static function (array &$s) use ($gw) { unset($s['g'][$gw]); return true; });
  casino_skill_act($db, $adm, $gw, 'start', 'real', 0.10, ['video' => 30]);
  ck("admin, $gw, ?video=30 : la partie monte jusqu'à ×30", abs($c($adm, $gw) - 32.4) < 0.001, (string) $c($adm, $gw));
}
$hi2 = 0; for ($i = 0; $i < 20; $i++) { casino_with(casino_user_file($usr['id']), static function (array &$s) { unset($s['g']['forestambush']); return true; }); casino_skill_act($db, $usr, 'forestambush', 'start', 'real', 0.10, ['video' => 30]); if (abs($c($usr, 'forestambush') - 32.4) < 0.001) $hi2++; }
ck('joueur normal, Forest Ambush, ?video=30 : jamais', $hi2 === 0, "$hi2 sur 20");
// bouton 🎬 du tableau admin (fichier data/video_mode.json), sans lien
file_put_contents(orolado_data_dir() . '/video_mode.json', json_encode(['x' => 25, 'until' => time() + 3600]));
casino_with(casino_user_file($adm['id']), static function (array &$s) { unset($s['g']['trenchdef']); return true; });
casino_skill_act($db, $adm, 'trenchdef', 'start', 'real', 0.10, []);
ck('bouton admin ×25 allumé : la partie de l\'admin monte jusqu\'à ×25', abs($c($adm, 'trenchdef') - 27.0) < 0.001, (string) $c($adm, 'trenchdef'));
casino_with(casino_user_file($usr['id']), static function (array &$s) { unset($s['g']['trenchdef']); return true; });
casino_skill_act($db, $usr, 'trenchdef', 'start', 'real', 0.10, []);
ck('bouton admin allumé : un joueur normal joue normalement', abs($c($usr, 'trenchdef') - 27.0) > 0.001);
file_put_contents(orolado_data_dir() . '/video_mode.json', json_encode(['x' => 25, 'until' => time() - 1]));
casino_with(casino_user_file($adm['id']), static function (array &$s) { unset($s['g']['trenchdef']); return true; });
casino_skill_act($db, $adm, 'trenchdef', 'start', 'real', 0.10, []);
ck('après 6 h : éteint tout seul', abs($c($adm, 'trenchdef') - 27.0) > 0.001);
// 2026-12-08 (propriétaire) : page 🎬 — il CHOISIT un jeu d'action parmi les 308 → seulement ce jeu, seulement son compte
$vfile = orolado_data_dir() . '/video_mode.json';
$cl = static function (array $u, string $g) { casino_with(casino_user_file($u['id']), static function (array &$s) use ($g) { unset($s['g'][$g]); return true; }); };
file_put_contents($vfile, json_encode(['x' => 40, 'until' => time() + 3600, 'g' => 'commando']));
$cl($adm, 'commando'); casino_skill_act($db, $adm, 'commando', 'start', 'real', 0.10, []);
ck('jeu choisi (Commando) ×40 : la partie de l\'admin monte jusqu\'à ×40', abs($c($adm, 'commando') - 43.2) < 0.001, (string) $c($adm, 'commando'));
$cl($adm, 'trenchdef'); casino_skill_act($db, $adm, 'trenchdef', 'start', 'real', 0.10, []);
ck('jeu choisi = Commando : Trench Defense de l\'admin reste normal', abs($c($adm, 'trenchdef') - 43.2) > 0.001);
$hi3 = 0; for ($i = 0; $i < 20; $i++) { $cl($usr, 'commando'); casino_skill_act($db, $usr, 'commando', 'start', 'real', 0.10, ['video' => 40]); if (abs($c($usr, 'commando') - 43.2) < 0.001) $hi3++; }
ck('jeu choisi : un joueur normal sur ce même jeu joue normalement (même avec ?video=)', $hi3 === 0, "$hi3 sur 20");
$cl($adm, 'commando'); $bal[$adm['id']] = 100000.0; casino_skill_act($db, $adm, 'commando', 'start', 'real', 6000.0, []);
ck('jeu choisi, mise de 6 000 $ : jamais', abs($c($adm, 'commando') - 43.2) > 0.001);
$st = casino_with(casino_user_file($adm['id']), static fn(array &$s) => $s['g']['commando'] ?? null);
ck('partie normale de l\'admin : pas invincible', empty($st['v']));
$cl($adm, 'commando'); casino_skill_act($db, $adm, 'commando', 'start', 'real', 0.10, []);
$st = casino_with(casino_user_file($adm['id']), static fn(array &$s) => $s['g']['commando'] ?? null);
ck('jeu choisi : l\'admin est invincible (le serveur refuse la mort)', !empty($st['v']) && !empty(casino_skill_act($db, $adm, 'commando', 'fail', 'real', 0, [])['ok']) && empty(casino_with(casino_user_file($adm['id']), static fn(array &$s) => $s['g']['commando']['done'] ?? 0)));
$n = 0; foreach (casino_ext_defs() as $k => $d) if (($d['type'] ?? '') === 'skill') $n++;
ck("jeux d'action proposés dans la page : $n", $n >= 300);
@unlink($vfile);
echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
