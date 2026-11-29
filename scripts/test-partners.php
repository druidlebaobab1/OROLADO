<?php
declare(strict_types=1);
// Script de test : uniquement en ligne de commande, jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * SITE PARTENAIRES (partners_lib.php) — statistiques jour par jour. Reprend la préparation de test-aff-rev.php.
 * AFFILIATION PART DE REVENU (aff_rev_lib.php) : l'affilié touche 60 % de ce qu'OROLADO a VRAIMENT gardé
 * sur ses amis (marge réelle), tous amis additionnés, avec report négatif et plafond anti-chargeback.
 * On PROUVE ici l'essentiel : la caisse ne peut jamais payer plus que 60 % de son vrai gain — même si
 * un tricheur crée des comptes, hedge (parie l'opposé), ou dépose en masse. Faux Supabase, dossier temporaire.
 */
$tmp = sys_get_temp_dir() . '/orolado_affrev_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0755, true);
foreach (['orolado_lib.php', 'trade_lib.php', 'feed_lib.php', 'fair_table.php', 'aff_lib.php', 'aff_rev_lib.php', 'casino_lib.php', 'partners_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test');
putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
putenv('OROLADO_AFF_PUBLIC=1');
putenv('OROLADO_AFF_REV=1');
putenv('OROLADO_AFF_REV_PCT=60');
putenv('OROLADO_AFF_REV_HOLD_H=24');
$credits = [];
$GLOBALS['OROLADO_FAKE_HTTP'] = function (string $url, ?string $body, string $method) use (&$credits) {
  if (str_contains($url, '/rpc/resolve_trade')) {
    $b = json_decode((string) $body, true) ?: [];
    $k = $b['p_user'] . '|' . $b['p_order'];
    if (!isset($credits[$k])) $credits[$k] = (float) $b['p_amount'];
    $mine = 0.0;
    foreach ($credits as $kk => $v) if (str_starts_with($kk, $b['p_user'] . '|')) $mine += $v;
    return ['ok' => true, 'real' => $mine];
  }
  return [];
};
require $tmp . '/orolado_lib.php';
require $tmp . '/trade_lib.php';
require $tmp . '/aff_rev_lib.php';
require $tmp . '/partners_lib.php';
if (is_file($tmp . '/casino_lib.php')) require_once $tmp . '/casino_lib.php';

$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }
function uuid_for(string $uid): string { $h = md5($uid); return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12); }
function paid_to(array $credits, string $uid, string $prefix = ''): float { $u = uuid_for($uid); $s = 0.0; foreach ($credits as $k => $v) if (str_starts_with($k, $u . '|' . $prefix)) $s += $v; return round($s, 2); }

$OLD = date('c', time() - 3 * 86400); // réglé depuis 3 jours (passe le hold de 24 h)
$NEW = date('c');                      // tout frais (bloqué par le hold)

function reset_db(): array {
  // Les fichiers data/aff/ (liaisons, portefeuilles) survivent au blank_db : on les efface aussi.
  foreach (glob(orolado_data_dir() . '/aff/*') ?: [] as $p) @unlink($p);
  $db = blank_db();
  $db['users']['admin_master'] = ['id' => 'admin_master', 'email' => 'admin@orolado.com', 'role' => 'admin'];
  save_db(orolado_data_file(), $db);
  return $db;
}
function mkuser(string $uid, string $email): void {
  $db = load_db();
  $db['users'][$uid] = ['id' => $uid, 'email' => $email, 'role' => 'user', 'displayName' => $uid, 'sbId' => uuid_for($uid), 'publicId' => 'ORO-' . substr(md5($uid), 0, 6)];
  $db['vault'][$uid] = ['demo' => 1000000, 'real' => 0];
  save_db(orolado_data_file(), $db);
}
function deposit(string $uid, float $amount, string $when, string $op = 'flutterwave'): void {
  $db = load_db();
  $id = ($op === 'admin' ? 'adm_' : 'flw_') . bin2hex(random_bytes(5));
  $db['deposits'][] = ['id' => $id, 'ref' => $id, 'userId' => $uid, 'amount' => $amount, 'status' => 'COMPLETED', 'operator' => $op, 'createdAt' => $when, 'paidAt' => $when];
  save_db(orolado_data_file(), $db);
}
function withdraw(string $uid, float $amount): void {
  $db = load_db();
  $db['withdrawals'][] = ['id' => 'wd_' . bin2hex(random_bytes(5)), 'userId' => $uid, 'amount' => $amount, 'status' => 'approved'];
  save_db(orolado_data_file(), $db);
}
// Pari RÉGLÉ : won=gain rendu (stake*payout) ; lost=rien rendu. 'when' = date de règlement.
function bet(string $uid, float $stake, bool $won, string $when, float $payout = 1.90): void {
  $db = load_db();
  $db['orders'][] = ['id' => 'o_' . bin2hex(random_bytes(5)), 'userId' => $uid, 'mode' => 'real',
    'status' => $won ? 'won' : 'lost', 'won' => $won, 'stake' => $stake, 'payout' => $payout, 'settledAt' => $when, 'createdAt' => $when];
  save_db(orolado_data_file(), $db);
}
/** Vrai gain de la caisse sur un joueur (mises réglées − gains rendus), bets âgés ≥ hold. */
function house_kept(array $db, string $uid): float {
  $cut = time() - 24 * 3600;
  return orolado_aff_rev_bet_margin($db, [$uid], $cut);
}


echo "1) Statistiques jour par jour : inscriptions, premiers dépôts, dépôts, gains, clics\n";
reset_db();
mkuser('inv', 'inv@g.com'); mkuser('f1', 'f1@g.com'); mkuser('f2', 'f2@g.com'); mkuser('f3', 'f3@g.com');
$st = orolado_aff_status(load_db(), load_db()['users']['inv']);
$code = (string) $st['code'];
foreach (['f1', 'f2', 'f3'] as $f) check("ami $f relié", orolado_aff_attach(load_db(), $f, $code));
$D3 = date('c', time() - 3 * 86400); $D2 = date('c', time() - 2 * 86400);
deposit('f1', 10, $D3); deposit('f1', 5, $D2); deposit('f2', 20, $D2);
deposit('f3', 7, $D2, 'admin'); // bonus admin : ne compte pas
bet('f1', 15, false, $D3); bet('f2', 20, false, $D2);
orolado_aff_status(load_db(), load_db()['users']['inv']); // verse la part de revenu (comme la page)
check('clic compté', orolado_aff_click($code, 'devA'));
check('même téléphone le même jour : pas compté 2 fois', !orolado_aff_click($code, 'devA'));
$r = orolado_partner_daily(load_db(), load_db()['users']['inv'], 0, 30);
check('réponse ok', !empty($r['ok']), empty($r['ok']) ? json_encode($r) : '');
$all = $r['all'];
check('tout le temps : 3 inscrits', $all['reg'] === 3, (string) $all['reg']);
check('tout le temps : 2 premiers dépôts (bonus admin exclu)', $all['ftd'] === 2, (string) $all['ftd']);
check('tout le temps : 3 dépôts, 35 $', $all['depN'] === 3 && abs($all['dep'] - 35) < 0.001, json_encode($all));
check('tout le temps : 1 clic', $all['clicks'] === 1, (string) $all['clicks']);
$byD = []; foreach ($r['rows'] as $row) $byD[$row['d']] = $row;
$d3 = gmdate('Y-m-d', time() - 3 * 86400); $d2 = gmdate('Y-m-d', time() - 2 * 86400); $d0 = gmdate('Y-m-d');
check('il y a 3 jours : 1 premier dépôt, 10 $', $byD[$d3]['ftd'] === 1 && abs($byD[$d3]['dep'] - 10) < 0.001, json_encode($byD[$d3]));
check('il y a 2 jours : 1 premier dépôt (f2), 2 dépôts, 25 $', $byD[$d2]['ftd'] === 1 && $byD[$d2]['depN'] === 2 && abs($byD[$d2]['dep'] - 25) < 0.001, json_encode($byD[$d2]));
check('aujourd\'hui : 3 inscriptions, 1 clic', $byD[$d0]['reg'] === 3 && $byD[$d0]['clicks'] === 1, json_encode($byD[$d0]));
check('30 lignes, la plus récente d\'abord', count($r['rows']) === 30 && $r['rows'][0]['d'] === $d0);
$sumInc = 0.0; foreach ($r['rows'] as $row) $sumInc += $row['income'];
check('gains : tout le temps = somme des versements (versés aujourd\'hui)', abs($all['income'] - $sumInc) < 0.01 && $all['income'] > 0, json_encode([$all['income'], $sumInc]));
check('gains = 60 % de 35 $ perdus = 21 $', abs($all['income'] - 21) < 0.01, (string) $all['income']);
$p = $r['period'];
check('période 30 j = somme des lignes', $p['reg'] === 3 && $p['ftd'] === 2 && $p['depN'] === 3, json_encode($p));

echo "1b) Par code promo : chaque code a ses clics, inscrits, dépôts et gains générés\n";
reset_db();
mkuser('inv', 'inv@g.com'); mkuser('f1', 'f1@g.com'); mkuser('f2', 'f2@g.com');
$code = (string) orolado_aff_status(load_db(), load_db()['users']['inv'])['code'];
check('code TIKTOK1 créé', !empty(orolado_aff_code_create(load_db(), 'inv', 'TIKTOK1')['ok']));
orolado_aff_attach(load_db(), 'f1', $code); orolado_aff_attach(load_db(), 'f2', 'TIKTOK1');
deposit('f2', 30, $D3); bet('f2', 30, false, $D3);
exec('rm -rf ' . escapeshellarg(orolado_data_dir() . '/aff/clk')); // repères « déjà compté aujourd'hui » du test 1
check('clic TIKTOK1 compté', orolado_aff_click('TIKTOK1', 'devB'));
check('même connexion, autre code du même affilié : pas compté 2 fois', !orolado_aff_click($code, 'devD'));
$r = orolado_partner_daily(load_db(), load_db()['users']['inv'], 0, 30);
$bc = []; foreach ($r['codes'] as $c) $bc[$c['code']] = $c;
check('code par défaut en premier', $r['codes'][0]['code'] === $code && $r['codes'][0]['def'] === true, $r['codes'][0]['code'] === $code ? '' : json_encode($r['codes']));
check('TIKTOK1 : 1 inscrit, 1 premier dépôt, 30 $, 1 clic', ($bc['TIKTOK1']['reg'] ?? 0) === 1 && $bc['TIKTOK1']['ftd'] === 1 && abs($bc['TIKTOK1']['dep'] - 30) < 0.001 && $bc['TIKTOK1']['clicks'] === 1, json_encode($bc['TIKTOK1'] ?? null));
check('TIKTOK1 : gains générés = 60 % de 30 $ = 18 $', abs((float) $bc['TIKTOK1']['gen'] - 18) < 0.01, json_encode($bc['TIKTOK1']));
check('code par défaut : 1 inscrit, 0 dépôt, 0 clic', $bc[$code]['reg'] === 1 && $bc[$code]['ftd'] === 0 && $bc[$code]['clicks'] === 0, json_encode($bc[$code]));

echo "2) Fuseau horaire : un dépôt à 23 h UTC compte le lendemain pour un joueur à UTC+5:45\n";
reset_db();
mkuser('inv', 'inv@g.com'); mkuser('f1', 'f1@g.com');
$code = (string) orolado_aff_status(load_db(), load_db()['users']['inv'])['code'];
orolado_aff_attach(load_db(), 'f1', $code);
$t = gmmktime(23, 0, 0, (int) gmdate('n'), (int) gmdate('j') - 4, (int) gmdate('Y'));
deposit('f1', 9, gmdate('c', $t));
$r = orolado_partner_daily(load_db(), load_db()['users']['inv'], 345, 30);
$byD = []; foreach ($r['rows'] as $row) $byD[$row['d']] = $row;
$dl = gmdate('Y-m-d', $t + 345 * 60);
check('compté au jour local (' . $dl . ')', isset($byD[$dl]) && $byD[$dl]['ftd'] === 1, json_encode($byD[$dl] ?? null));

echo "3) Non affilié (programme fermé pour lui) : rien\n";
putenv('OROLADO_AFF_PUBLIC=0');
$r = orolado_partner_daily(load_db(), load_db()['users']['inv'], 0, 30);
check('refusé', empty($r['ok']));
putenv('OROLADO_AFF_PUBLIC=1');

echo "\n$pass OK, $fail échec(s)\n";
exit($fail ? 1 : 0);
