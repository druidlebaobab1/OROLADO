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
    if (!empty($GLOBALS['OROLADO_FAKE_HTTP_DOWN'])) return null;
    $b = json_decode((string) $body, true) ?: [];
    $k = $b['p_user'] . '|' . $b['p_order'];
    if (!isset($credits[$k])) $credits[$k] = (float) $b['p_amount'];
    $mine = 0.0;
    foreach ($credits as $kk => $v) if (str_starts_with($kk, $b['p_user'] . '|')) $mine += $v;
    return ['ok' => true, 'real' => $mine];
  }
  // 2026-12-04 : dépôts de la fausse base en ligne (Supabase)
  if (str_contains($url, '/rest/v1/deposits?') && $method === 'GET') {
    if (!empty($GLOBALS['FAKE_SB_DOWN'])) return null;
    $rows = (array) ($GLOBALS['FAKE_SB_DEPS'] ?? []);
    if (preg_match('/user_id=eq\.([0-9a-f-]+)/i', $url, $m)) $rows = array_values(array_filter($rows, static fn($r) => strtolower((string) $r['user_id']) === strtolower($m[1])));
    if (preg_match('/offset=(\d+)/', $url, $m) && (int) $m[1] > 0) return [];
    return $rows;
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
check('montant des premiers dépôts et joueurs qui ont déposé ce jour-là', $all['ftdSum'] > 0 && $all['ftdSum'] <= $all['dep'] && $all['depU'] === 2 && $byD[$d2]['depU'] === 2, json_encode([$all['ftdSum'], $all['depU'], $byD[$d2]]));
check('30 lignes, la plus récente d\'abord', count($r['rows']) === 30 && $r['rows'][0]['d'] === $d0);
$sumInc = 0.0; foreach ($r['rows'] as $row) $sumInc += $row['income'];
check('gains : tout le temps = somme des versements (versés aujourd\'hui)', abs($all['income'] - $sumInc) < 0.01 && $all['income'] > 0, json_encode([$all['income'], $sumInc]));
check('gains = 60 % de 35 $ perdus = 21 $', abs($all['income'] - 21) < 0.01, (string) $all['income']);
check('par produit : trading 35 $ misés par 2 joueurs', abs(($r['products']['t']['staked'] ?? 0) - 35) < 0.01 && ($r['products']['t']['players'] ?? 0) === 2, json_encode($r['products']));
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

echo "4) PARTENAIRE PRO : compte à part, gains gardés sur le site, retrait vers le compte joueur choisi\n";
reset_db();
$credits = []; // caisse remise à zéro
mkuser('pro', 'pro@g.com'); mkuser('pay', 'pay@g.com'); mkuser('f1', 'f1@g.com'); mkuser('f2', 'f2@g.com'); mkuser('old', 'old@g.com');
$dbx = load_db(); $dbx['users']['pro']['passwordHash'] = orolado_hash_password('secret1'); $dbx['users']['pro']['createdAt'] = date('c'); save_db(orolado_data_file(), $dbx);
check('compte neuf : devient pro', !empty(orolado_pro_setup(load_db(), load_db()['users']['pro'])['ok']));
check('déjà pro : rien de neuf', empty(orolado_pro_setup(load_db(), load_db()['users']['pro'])['new']));
$codeOld = (string) orolado_aff_status(load_db(), load_db()['users']['old'])['code'];
orolado_aff_attach(load_db(), 'f2', $codeOld);
check('compte joueur avec des amis : refusé (pas de mélange)', (orolado_pro_setup(load_db(), load_db()['users']['old'])['reason'] ?? '') === 'player');
$codePro = (string) orolado_aff_status(load_db(), load_db()['users']['pro'])['code'];
check('pro : 25 codes au plus', (int) orolado_aff_codes('pro', load_db())['max'] === 25 && (int) orolado_aff_codes('old', load_db())['max'] === 5);
orolado_aff_attach(load_db(), 'f1', $codePro);
deposit('f1', 100, $OLD); bet('f1', 100, false, $OLD); // l'ami perd 100 $ → 60 $ pour le pro
orolado_aff_rev_run(load_db(), 'pro'); orolado_aff_status(load_db(), load_db()['users']['pro']);
check('gains JAMAIS versés tout seuls sur le compte pro', paid_to($credits, 'pro') < 0.001 && paid_to($credits, 'pay') < 0.001, json_encode($credits));
$w = orolado_pro_wallet(load_db(), 'pro');
check('disponible = 60 $', abs($w['available'] - 60) < 0.01, json_encode($w));
check('retrait sans compte de réception : refusé', (orolado_pro_withdraw(load_db(), 'pro', 20)['reason'] ?? '') === 'nopay');
$me = load_db()['users']['pro'];
check('compte de réception : mauvais mot de passe refusé', (orolado_pro_set_payto(load_db(), $me, 'pay@g.com', 'faux')['reason'] ?? '') === 'password');
check('compte de réception : e-mail inconnu refusé', (orolado_pro_set_payto(load_db(), $me, 'nobody@g.com', 'secret1')['reason'] ?? '') === 'notfound');
check('compte de réception : la MÊME adresse que le compte partenaire est acceptée', !empty(orolado_pro_set_payto(load_db(), $me, 'pro@g.com', 'secret1')['ok']));
check('… écrite autrement (majuscules) : retrouvée', !empty(orolado_pro_set_payto(load_db(), $me, 'PRO@G.COM', 'secret1')['ok']));
mkuser('dep1', 'dep1@g.com'); deposit('dep1', 20, date('c'));
check('compte qui a déjà rechargé : refusé (« ne doit jamais servir à jouer »)', (orolado_pro_set_payto(load_db(), $me, 'dep1@g.com', 'secret1')['reason'] ?? '') === 'played');
$okN = 0; for ($i = 0; $i < 12; $i++) if (!empty(orolado_pro_set_payto(load_db(), $me, $i % 2 ? 'pro@g.com' : 'nobody' . $i . '@g.com', 'secret1')['ok']) || true) $okN++;
check('plus de limite « trop de modifications » : 12 essais de suite, le 13e passe', !empty(orolado_pro_set_payto(load_db(), $me, 'pro@g.com', 'secret1')['ok']));
check('compte de réception : un joueur qu\'il a amené refusé', (orolado_pro_set_payto(load_db(), $me, 'f1@g.com', 'secret1')['reason'] ?? '') === 'friend');
$r = orolado_pro_set_payto(load_db(), $me, 'pay@g.com', 'secret1');
check('compte de réception choisi', !empty($r['ok']) && ($r['pay']['email'] ?? '') !== 'pay@g.com', json_encode($r));
check('sous 10 $ : refusé', (orolado_pro_withdraw(load_db(), 'pro', 9.99)['reason'] ?? '') === 'min');
check('plus que le disponible : refusé', (orolado_pro_withdraw(load_db(), 'pro', 60.01)['reason'] ?? '') === 'max');
$r = orolado_pro_withdraw(load_db(), 'pro', 25);
check('retrait 25 $ : arrive sur le compte joueur choisi', !empty($r['ok']) && abs(paid_to($credits, 'pay') - 25) < 0.001 && paid_to($credits, 'pro') < 0.001, json_encode([$r, $credits]));
check('reste 35 $ disponible', abs(orolado_pro_wallet(load_db(), 'pro')['available'] - 35) < 0.01);
check('compte joueur : peut retirer sans dépôt (argent libre)', orolado_wd_need_deposit_msg(load_db(), 'pay', load_db()['users']['pay']) === '' && abs(orolado_aff_received('pay') - 25) < 0.001);
check('les autres joueurs : toujours un dépôt demandé', orolado_wd_need_deposit_msg(load_db(), 'f2', load_db()['users']['f2']) !== '');
// coupure : la caisse ne répond plus → rien de payé, le versement reste « en cours » ; ensuite il est fini UNE fois, même référence
$down = true; $GLOBALS['OROLADO_FAKE_HTTP_DOWN'] = true;
$r = orolado_pro_withdraw(load_db(), 'pro', 15);
check('caisse injoignable : pas versé, réessai demandé', empty($r['ok']) && ($r['reason'] ?? '') === 'retry' && abs(paid_to($credits, 'pay') - 25) < 0.001, json_encode($r));
unset($GLOBALS['OROLADO_FAKE_HTTP_DOWN']);
$r = orolado_pro_withdraw(load_db(), 'pro', 20);
check('après la coupure : le versement en cours est fini (15 $) PUIS le nouveau (20 $)', !empty($r['ok']) && abs(paid_to($credits, 'pay') - 60) < 0.001, json_encode([$r, paid_to($credits, 'pay')]));
$wz = orolado_pro_wallet(load_db(), 'pro'); $rz = orolado_pro_withdraw(load_db(), 'pro', 10);
check('plus rien de disponible, jamais payé 2 fois', $wz['available'] < 0.01 && in_array($rz['reason'] ?? '', ['min', 'max'], true), json_encode([$wz['available'], $wz['withdrawn'], $rz]));
check('historique des retraits : 3 lignes', count(orolado_pro_wallet(load_db(), 'pro')['wd']) === 3);

echo "5) Retrait automatique toutes les 24 h\n";
deposit('f1', 50, $OLD); bet('f1', 50, false, $OLD); // +30 $
orolado_pro_set_auto(load_db(), load_db()['users']['pro'], true);
check('allumé : versé tout de suite (30 $)', abs(paid_to($credits, 'pay') - 90) < 0.001, (string) paid_to($credits, 'pay'));
deposit('f1', 50, $OLD); bet('f1', 50, false, $OLD); // +30 $ encore
orolado_aff_rev_run(load_db(), 'pro');
check('moins de 24 h après : rien de plus', abs(paid_to($credits, 'pay') - 90) < 0.001);
$dbP = orolado_aff_pro_name('pro'); orolado_aff_with($dbP, static function (&$st) { $st['autoAt'] = time() - 86401; });
orolado_aff_rev_run(load_db(), 'pro');
check('24 h après : versé tout seul (30 $)', abs(paid_to($credits, 'pay') - 120) < 0.001, (string) paid_to($credits, 'pay'));

echo "6) MANAGER : 10 % de ce que GAGNENT les partenaires qu'il a invités (payé en plus, même sans retrait)\n";
mkuser('sub', 'sub@g.com'); mkuser('pay2', 'pay2@g.com'); mkuser('f3', 'f3@g.com');
$dbx = load_db(); $dbx['users']['sub']['passwordHash'] = orolado_hash_password('secret2'); $dbx['users']['sub']['createdAt'] = date('c'); save_db(orolado_data_file(), $dbx);
check('le partenaire s\'inscrit avec le code du manager', !empty(orolado_pro_setup(load_db(), load_db()['users']['sub'], $codePro)['ok']) && orolado_aff_pro_get('sub')['mgr'] === 'pro');
$codeSub = (string) orolado_aff_status(load_db(), load_db()['users']['sub'])['code'];
orolado_aff_attach(load_db(), 'f3', $codeSub); deposit('f3', 200, $OLD); bet('f3', 200, false, $OLD); // 120 $ pour sub
$wm0 = orolado_pro_wallet(load_db(), 'pro');
check('2026-12-01 : le partenaire a GAGNÉ 120 $ sans rien retirer → le manager a déjà ses 12 $ (10 %)', abs($wm0['mgr']['available'] - 12) < 0.01, json_encode($wm0['mgr']));
orolado_pro_set_payto(load_db(), load_db()['users']['sub'], 'pay2@g.com', 'secret2');
$r = orolado_pro_withdraw(load_db(), 'sub', 0);
check('le partenaire retire tout (120 $), rien ne lui est enlevé', !empty($r['ok']) && abs(paid_to($credits, 'pay2') - 120) < 0.001, json_encode($r));
$wm = orolado_pro_wallet(load_db(), 'pro');
check('manager : 10 % de 120 $ = 12 $ disponibles', abs($wm['mgr']['available'] - 12) < 0.01 && abs($wm['available'] - 12) < 0.01, json_encode($wm['mgr']));
check('manager : retrait sous le minimum de 10 $ refusé', orolado_pro_withdraw(load_db(), 'pro', 5)['reason'] === 'min');
$sv = orolado_pro_subs_view(load_db(), 'pro');
check('liste des partenaires du manager', count($sv['rows']) === 1 && abs($sv['rows'][0]['mine'] - 12) < 0.01, json_encode($sv['rows']));
deposit('f3', 200, $OLD); bet('f3', 200, false, $OLD); orolado_pro_withdraw(load_db(), 'sub', 0); // +120 → manager 24 $ en tout
$r = orolado_pro_withdraw(load_db(), 'pro', 0);
check('manager retire ses 24 $ (10 %) sur SON compte joueur', !empty($r['ok']) && abs(paid_to($credits, 'pay') - 144) < 0.001, json_encode([$r, paid_to($credits, 'pay')]));
check('se donner soi-même comme manager : refusé', empty(orolado_aff_pro_get('pro')['mgr']));

echo "7) ADMIN : page « Partenaires pro »\n";
if (!function_exists('admin_money')) { function admin_money($n): string { return number_format((float) $n, 2, ',', ' ') . ' $'; } }
if (!function_exists('admin_page')) { function admin_page(array $r, array $q): array { return [$r, count($r), 1, 1]; } }
copy(__DIR__ . '/../admin_gift_lib.php', $tmp . '/admin_gift_lib.php'); require_once $tmp . '/admin_gift_lib.php';
$gp = admin_gift_payload('gift_pro', [], []);
$ids = array_map(static fn($r) => $r['cells'][0], $gp['rows'] ?? []);
check('les 2 partenaires pro sont listés (pas les joueurs)', count($gp['rows'] ?? []) === 2 && count($gp['cols']) === count($gp['rows'][0]['cells']), json_encode($ids));
check('compte de réception et « invité par » affichés', str_contains(json_encode($gp['rows'], JSON_UNESCAPED_UNICODE), 'pay2@g.com'), $gp['summary'] ?? '');

echo "8) CODE COURT du partenaire pro (4 caractères)\n";
$cc = orolado_aff_codes('pro', load_db());
check('code par défaut du partenaire pro : 4 caractères', strlen($cc['default']) === 4 && preg_match('/^[A-HJKMNP-Z2-9]{4}$/', $cc['default']) === 1, $cc['default']);
check('toujours le même code', orolado_aff_codes('pro', load_db())['default'] === $cc['default']);
check('le code court est dans le registre (lien /r/CODE)', (string) (orolado_aff_read('code_' . $cc['default'])['uid'] ?? '') === 'pro');
mkuser('f9', 'f9@g.com'); mkuser('f10', 'f10@g.com');
check('un joueur inscrit avec le code court est au partenaire', orolado_aff_attach(load_db(), 'f9', strtolower($cc['default'])) && (orolado_aff_read(orolado_aff_inv_name('f9'))['inviter'] ?? '') === 'pro');
check('l\'ancien code de 8 caractères marche encore', orolado_aff_attach(load_db(), 'f10', orolado_aff_code('pro')));
check('on ne peut pas recréer son code court comme code perso', (orolado_aff_code_create(load_db(), 'pro', $cc['default'])['reason'] ?? '') === 'default');
check('un joueur simple garde son code de 8', strlen(orolado_aff_codes('f1', load_db())['default']) === 8);

echo "9) CODES À VIE : un code supprimé reste au partenaire et se rétablit\n";
check('création du code ENFER', !empty(orolado_aff_code_create(load_db(), 'pro', 'ENFER')['ok']));
orolado_aff_code_delete('pro', 'ENFER', load_db());
$cz = orolado_aff_codes('pro', load_db());
check('supprimé : il n\'est plus dans la liste mais dans « codes supprimés »', !in_array('ENFER', $cz['custom'], true) && in_array('ENFER', $cz['off'], true), json_encode($cz));
check('le code reste réservé au partenaire', (string) (orolado_aff_read('code_ENFER')['uid'] ?? '') === 'pro');
check('un autre partenaire ne peut pas le prendre', (orolado_aff_code_create(load_db(), 'sub', 'ENFER')['reason'] ?? '') === 'taken');
mkuser('f11', 'f11@g.com');
check('code supprimé : n\'invite plus personne (comme avant)', !orolado_aff_attach(load_db(), 'f11', 'ENFER'));
check('rétablir : le code revient dans la liste', !empty(orolado_aff_code_create(load_db(), 'pro', 'ENFER')['ok']) && in_array('ENFER', orolado_aff_codes('pro', load_db())['custom'], true) && !in_array('ENFER', orolado_aff_codes('pro', load_db())['off'], true));

echo "10) LIENS ENREGISTRÉS du partenaire (à vie, 50 au plus)\n";
$cz = orolado_aff_codes('pro', load_db());
$r = orolado_pro_links(load_db(), 'pro', 'add', ['name' => 'TikTok casino', 'code' => $cz['default'], 'dest' => 'casino'], '');
check('lien créé', !empty($r['ok']) && count($r['links']) === 1 && $r['links'][0]['dest'] === 'casino', json_encode($r));
check('code qui n\'est pas à lui : refusé', orolado_pro_links(load_db(), 'pro', 'add', ['name' => 'x', 'code' => 'ZZZZ99', 'dest' => 'home'], '')['reason'] === 'code');
check('page inconnue : refusée', orolado_pro_links(load_db(), 'pro', 'add', ['name' => 'x', 'code' => $cz['default'], 'dest' => 'admin'], '')['reason'] === 'dest');
$lid = $r['links'][0]['id'];
$r2 = orolado_pro_links(load_db(), 'pro', 'del', [], $lid);
check('supprimé de la liste mais gardé dans la fiche', count($r2['links']) === 0 && count(orolado_aff_pro_get('pro')['links']) === 1);
for ($i = 0; $i < 50; $i++) orolado_pro_links(load_db(), 'pro', 'add', ['name' => 'L' . $i, 'code' => $cz['default'], 'dest' => 'home'], '');
check('limite de 50 liens', orolado_pro_links(load_db(), 'pro', 'add', ['name' => 'trop', 'code' => $cz['default'], 'dest' => 'home'], '')['reason'] === 'max');
check('un joueur simple ne peut pas', orolado_pro_links(load_db(), 'f1', 'list', [], '')['reason'] === 'notpro');

echo "11) ADMIN : page « 🏆 Partenaires » (statistiques complètes)\n";
$px = admin_ptx_payload([]); if (getenv("PTX_DUMP")) file_put_contents(getenv("PTX_DUMP"), json_encode($px, JSON_UNESCAPED_UNICODE));
check('page Partenaires : les 2 partenaires pro', !empty($px['ok']) && (int) $px['n'] === 2 && count($px['partners']) === 2, json_encode($px['reason'] ?? $px['n'] ?? null));
check('le manager et son partenaire sont listés', (int) $px['nMgr'] === 1 && count($px['managers'][0]['subs']) === 1 && abs((float) $px['managers'][0]['earned'] - 24) < 0.01, json_encode($px['managers'] ?? []));
check('joueurs amenés et inscrits comptés', count($px['recent']) > 0 && (int) $px['periods']['all']['reg'] >= count($px['recent']) && (int) $px['periods']['all']['ftd'] > 0, json_encode($px['periods']['all'] ?? []));
check('gains, retraits, codes, liens', (float) $px['money']['earned'] > 0 && (float) $px['money']['withdrawn'] > 0 && $px['codes'] >= 2 && $px['links'] >= 1 && (int) $px['mgrPct'] === 10, json_encode([$px['money'], $px['codes'], $px['links']]));

echo "12) INVITATION D'AMIS et PARTENAIRES séparés (2026-12-01)\n";
$cP = orolado_aff_codes('pro', load_db())['default'];
mkuser('dbl1', 'pay+deux@g.com');
check('le partenaire ne s’amène pas lui-même par son compte de réception (même e-mail de base)', !orolado_aff_attach(load_db(), 'dbl1', $cP) && empty(orolado_aff_read(orolado_aff_inv_name('dbl1'))['inviter']));
mkuser('amiX', 'amix@g.com'); mkuser('newY', 'newy@g.com');
$na = orolado_aff_code_create(load_db(), 'f1', 'DEUXCOTE');
$np = orolado_aff_code_create(load_db(), 'pro', 'DEUXCOTE');
check('un code pris côté invitation ne peut pas être créé côté partenaires', !empty($na['ok']) && ($np['reason'] ?? '') === 'taken', json_encode([$na, $np]));
$np2 = orolado_aff_code_create(load_db(), 'pro', 'COTEPRO1'); $na2 = orolado_aff_code_create(load_db(), 'f1', 'COTEPRO1');
check('un code pris côté partenaires ne peut pas être créé côté invitation', !empty($np2['ok']) && ($na2['reason'] ?? '') === 'taken', json_encode([$np2, $na2]));
check('le code court du partenaire (4 caractères) ne peut être pris par personne', (orolado_aff_code_create(load_db(), 'f1', $cP)['reason'] ?? '') === 'taken');
orolado_aff_with('code_ANCIEN9', static function (&$st) { $st = ['uid' => '', 'removed' => true, 'at' => date('c')]; });
check('un code libéré par l’ancienne suppression reste pris pour toujours', (orolado_aff_code_create(load_db(), 'f1', 'ANCIEN9')['reason'] ?? '') === 'taken');
check('joueur relié côté invitation', orolado_aff_attach(load_db(), 'newY', 'DEUXCOTE'));
check('… ne peut plus être relié côté partenaires (une seule fois à vie : jamais payé deux fois)', !orolado_aff_attach(load_db(), 'newY', $cP) && (orolado_aff_read(orolado_aff_inv_name('newY'))['inviter'] ?? '') !== 'pro');

echo "13) JOUEURS EN LIGNE vus par le partenaire (2026-12-01)\n";
$dbO = load_db(); $dbO['users']['f9']['lastSeen'] = date('c'); $dbO['users']['f10']['lastSeen'] = date('c', time() - 600); save_db(orolado_data_file(), $dbO);
$stO = orolado_aff_status(load_db(), load_db()['users']['pro']);
$onRows = array_values(array_filter((array) ($stO['list'] ?? []), static fn($r) => !empty($r['on'])));
check('un joueur amené, actif il y a quelques secondes, compte « en ligne » chez son partenaire', (int) ($stO['online'] ?? 0) >= 1 && count($onRows) >= 1, json_encode(['online' => $stO['online'] ?? null, 'n' => count($stO['list'] ?? [])]));
$dbO = load_db(); $dbO['users']['f9']['lastSeen'] = date('c', time() - 600); save_db(orolado_data_file(), $dbO);
$stO2 = orolado_aff_status(load_db(), load_db()['users']['pro']);
check('parti depuis 10 min : n’est plus compté en ligne', (int) ($stO2['online'] ?? 0) === (int) ($stO['online'] ?? 0) - 1, json_encode([$stO['online'] ?? null, $stO2['online'] ?? null]));

echo "14) REVSHARE PROPRE À UN PARTENAIRE (admin, jamais rétroactif)\n";
$w0 = orolado_pro_wallet(load_db(), 'pro');
check('par défaut : 60 %', (int) $w0['pct'] === 60, (string) $w0['pct']);
check('hors limites refusé (90 %)', (orolado_pro_set_rate(load_db(), 'pro', 90)['reason'] ?? '') === 'range');
check('joueur simple refusé', (orolado_pro_set_rate(load_db(), 'f2', 65)['reason'] ?? '') === 'notpro');
$rS = orolado_pro_set_rate(load_db(), 'pro', 65, 'admin@test');
$w1 = orolado_pro_wallet(load_db(), 'pro');
check('passé à 65 % : affiché 65, ce qui était gagné ne change pas', !empty($rS['ok']) && (int) $w1['pct'] === 65 && abs((float) $w1['earned'] - (float) $w0['earned']) < 0.01, json_encode([$rS, $w0['earned'], $w1['earned']]));
deposit('f9', 100, $OLD); bet('f9', 100, false, $OLD);
$w2 = orolado_pro_wallet(load_db(), 'pro');
check('ensuite : 100 $ gardés par la maison → +65 $ (pas 60)', abs(((float) $w2['earned'] - (float) $w1['earned']) - 65) < 0.02, json_encode([$w1['earned'], $w2['earned']]));
orolado_pro_set_rate(load_db(), 'pro', 70);
$w3 = orolado_pro_wallet(load_db(), 'pro');
deposit('f9', 100, $OLD); bet('f9', 100, false, $OLD);
$w4 = orolado_pro_wallet(load_db(), 'pro');
check('puis 70 % : le passé garde 65 %, les 100 $ suivants → +70 $', abs((float) $w3['earned'] - (float) $w2['earned']) < 0.01 && abs(((float) $w4['earned'] - (float) $w3['earned']) - 70) < 0.02, json_encode([$w2['earned'], $w3['earned'], $w4['earned']]));
check('l’espace partenaire affiche le nouveau taux', (int) orolado_aff_rev_wallet(load_db(), 'pro')['pct'] === 70);
check('les autres affiliés restent à 60 %', (int) orolado_aff_rev_wallet(load_db(), 'inv')['pct'] === 60);

echo "15) ADMIN : fiche complète d'un partenaire\n";
$one = admin_ptx_one(['uid' => 'pro']);
$cNames = array_column($one['codes'] ?? [], 'code');
check('fiche : ok, ses codes (dont un supprimé marqué), ses liens, ses joueurs', !empty($one['ok']) && in_array('COTEPRO1', $cNames, true) && count($one['links']) >= 1 && count($one['players']) >= 1 && $one['nPlayers'] >= 1, json_encode(['ok' => $one['ok'] ?? null, 'codes' => $cNames, 'links' => count($one['links'] ?? []), 'pl' => count($one['players'] ?? [])]));
check('fiche : historique du RevShare (60→65→70) et RevShare actuel 70 %', (int) $one['pct'] === 70 && count($one['rateHist']) === 2 && $one['rateHist'][0]['to'] === 70 && $one['rateHist'][1]['to'] === 65, json_encode($one['rateHist'] ?? []));
check('fiche : retraits et changements du compte de réception', count($one['wd']) >= 1 && count($one['payHist']) >= 1);
check('fiche : un joueur simple refusé', empty(admin_ptx_one(['uid' => 'f2'])['ok']));

echo "16) INSCRIPTION NON COMPTÉE : raison notée (2026-12-01, « je me suis inscrit avec mon code, rien dans mon tableau »)\n";
$cP16 = orolado_aff_codes('pro', load_db())['default'];
$db16 = load_db(); $db16['users']['pro']['devices'] = ['devPRO1']; save_db(orolado_data_file(), $db16);
mkuser('tel1', 'autre.personne@g.com');
$db16 = load_db(); $db16['users']['tel1']['devices'] = ['devPRO1']; save_db(orolado_data_file(), $db16);
check('même téléphone que le partenaire : pas relié', !orolado_aff_attach(load_db(), 'tel1', $cP16) && empty(orolado_aff_read(orolado_aff_inv_name('tel1'))['inviter']));
$rf = orolado_aff_refused_list(load_db(), 'pro');
$rT = array_values(array_filter($rf, static fn($v) => ($v['u'] ?? '') === 'tel1'))[0] ?? [];
check('… et la raison est notée : « device » (même téléphone)', ($rT['w'] ?? '') === 'device', json_encode($rf));
check('le partenaire la voit dans son tableau (affStatus refused)', ($rT['c'] ?? '') === $cP16);
check('compte de réception (même e-mail) : raison « same »', in_array('same', array_column(orolado_aff_refused_list(load_db(), 'pro'), 'w'), true) || (function () use ($cP16) { orolado_aff_attach(load_db(), 'dbl1', $cP16); return in_array('same', array_column(orolado_aff_refused_list(load_db(), 'pro'), 'w'), true); })());
$one16 = admin_ptx_one(['uid' => 'pro']);
check('fiche admin : liste des inscriptions non comptées', !empty($one16['ok']) && count($one16['refused'] ?? []) >= 1 && ($one16['uid'] ?? '') === 'pro', json_encode($one16['refused'] ?? null));
mkuser('ok16', 'vrai.joueur@g.com');
$why = admin_ptx_why(['uid' => 'pro', 'email' => 'vrai.joueur@g.com']);
check('admin « Vérifier » : joueur libre → ACCEPTÉ avec le code, et rien n’est écrit', str_contains((string) ($why['msg'] ?? ''), 'ACCEPTÉ') && empty(orolado_aff_read(orolado_aff_inv_name('ok16'))['inviter']), json_encode($why));
$why2 = admin_ptx_why(['uid' => 'pro', 'email' => 'autre.personne@g.com']);
check('admin « Vérifier » : même téléphone → raison « MÊME TÉLÉPHONE »', str_contains((string) ($why2['msg'] ?? ''), 'MÊME TÉLÉPHONE'), json_encode($why2));
check('après la vérification, un vrai joueur se relie normalement', orolado_aff_attach(load_db(), 'ok16', $cP16) && (orolado_aff_read(orolado_aff_inv_name('ok16'))['inviter'] ?? '') === 'pro');
$why3 = admin_ptx_why(['uid' => 'pro', 'email' => 'vrai.joueur@g.com']);
check('admin « Vérifier » : joueur relié → « EST relié à ce partenaire »', str_contains((string) ($why3['msg'] ?? ''), 'EST relié'), json_encode($why3));

echo "17) CHANGEMENT DE TAUX quand les joueurs gagnaient encore (2026-12-04, cas EMSO)\n";
mkuser('em', 'em@g.com'); $dbE = load_db(); $dbE['users']['em']['passwordHash'] = orolado_hash_password('x'); $dbE['users']['em']['createdAt'] = date('c'); save_db(orolado_data_file(), $dbE);
orolado_pro_setup(load_db(), load_db()['users']['em'], '');
$cE = orolado_aff_codes('em', load_db())['default'];
mkuser('ej', 'ej@g.com'); orolado_aff_attach(load_db(), 'ej', $cE);
deposit('ej', 10, $OLD); bet('ej', 5, true, $OLD, 2.0); // le joueur gagne d'abord : +5 $ pour lui (gains du partenaire négatifs)
$r17 = orolado_pro_set_rate(load_db(), 'em', 65);
deposit('ej', 10, $OLD); bet('ej', 20, false, $OLD); // puis il perd 20 $
$w17 = orolado_pro_wallet(load_db(), 'em'); $ngr17 = (float) orolado_aff_rev_aggregate(load_db(), 'em')['ngr'];
check('passé à 65 % sans avoir rien gagné avant : il touche exactement 65 % du revenu maison', !empty($r17['ok']) && abs((float) $w17['earned'] - floor(0.65 * $ngr17 * 100) / 100) < 0.02, json_encode([$w17['earned'], $ngr17]));

echo "18) DÉPÔT PAYÉ SEULEMENT DANS LA BASE EN LIGNE (2026-12-04, même souci que le joueur ORO-507123)\n";
$sbReset = static function (): void { unset($GLOBALS['OROLADO_AFF_SBALL'], $GLOBALS['OROLADO_AFF_SBONE'], $GLOBALS['OROLADO_AFF_LOCALDEP']); foreach (glob(orolado_data_dir() . '/aff/sbdep_*') ?: [] as $p) @unlink($p); };
mkuser('p18', 'p18@g.com'); $db18 = load_db(); $db18['users']['p18']['passwordHash'] = orolado_hash_password('x'); $db18['users']['p18']['createdAt'] = date('c'); save_db(orolado_data_file(), $db18);
orolado_pro_setup(load_db(), load_db()['users']['p18'], '');
$c18 = orolado_aff_codes('p18', load_db())['default'];
mkuser('j18', 'j18@g.com'); orolado_aff_attach(load_db(), 'j18', $c18);
$u18 = uuid_for('j18');
$w18a = orolado_pro_wallet(load_db(), 'p18');
bet('j18', 10, false, $OLD); // le joueur perd 10 $… mais son dépôt n'est QUE dans la base en ligne
$GLOBALS['FAKE_SB_DEPS'] = [['id' => 'gp_sbonly1', 'user_id' => $u18, 'amount' => 10, 'status' => 'COMPLETED', 'operator' => 'geniuspay', 'reference' => 'gp_sbonly1', 'created_at' => $OLD, 'completed_at' => $OLD]];
$sbReset();
$w18b = orolado_pro_wallet(load_db(), 'p18');
check('dépôt de 10 $ vu seulement en ligne, 10 $ perdus → le partenaire touche 6 $ (avant : 0 $)', abs(((float) $w18b['earned'] - (float) $w18a['earned']) - 6) < 0.02, json_encode([$w18a['earned'], $w18b['earned']]));
check('le dépôt apparaît une seule fois dans la liste du joueur', count(orolado_aff_real_deposits(load_db(), 'j18')) === 1);
// Le même dépôt arrive ensuite au serveur (même référence) : jamais compté deux fois.
$db18 = load_db(); $db18['deposits'][] = ['id' => 'gp_sbonly1', 'ref' => 'gp_sbonly1', 'userId' => 'j18', 'amount' => 10, 'status' => 'COMPLETED', 'operator' => 'geniuspay', 'createdAt' => $OLD, 'paidAt' => $OLD]; save_db(orolado_data_file(), $db18);
$sbReset();
check('même dépôt au serveur ET en ligne : compté UNE fois', count(orolado_aff_real_deposits(load_db(), 'j18')) === 1 && abs((float) orolado_pro_wallet(load_db(), 'p18')['earned'] - (float) $w18b['earned']) < 0.02);
// Dépôt ANNULÉ par l'admin au serveur, resté « payé » en ligne : jamais compté.
$GLOBALS['FAKE_SB_DEPS'][] = ['id' => 'gp_cancel1', 'user_id' => $u18, 'amount' => 50, 'status' => 'COMPLETED', 'operator' => 'geniuspay', 'reference' => 'gp_cancel1', 'created_at' => $OLD, 'completed_at' => $OLD];
$db18 = load_db(); $db18['deposits'][] = ['id' => 'gp_cancel1', 'ref' => 'gp_cancel1', 'userId' => 'j18', 'amount' => 50, 'status' => 'CANCELED', 'operator' => 'geniuspay', 'createdAt' => $OLD]; save_db(orolado_data_file(), $db18);
$sbReset();
check('annulé au serveur, « payé » en ligne : pas compté', count(orolado_aff_real_deposits(load_db(), 'j18')) === 1);
// Resté « en attente » au serveur mais PAYÉ en ligne (argent bien arrivé) : compté.
$GLOBALS['FAKE_SB_DEPS'][] = ['id' => 'gp_pend1', 'user_id' => $u18, 'amount' => 5, 'status' => 'COMPLETED', 'operator' => 'geniuspay', 'reference' => 'gp_pend1', 'created_at' => $OLD, 'completed_at' => $OLD];
$db18 = load_db(); $db18['deposits'][] = ['id' => 'gp_pend1', 'ref' => 'gp_pend1', 'userId' => 'j18', 'amount' => 5, 'status' => 'PENDING', 'operator' => 'geniuspay', 'createdAt' => $OLD]; save_db(orolado_data_file(), $db18);
$sbReset();
check('« en attente » au serveur, payé en ligne : compté', count(orolado_aff_real_deposits(load_db(), 'j18')) === 2);
// Bonus / cadeau / tournoi écrits en ligne par l'admin : jamais comptés.
$GLOBALS['FAKE_SB_DEPS'][] = ['id' => 'adm_x1', 'user_id' => $u18, 'amount' => 100, 'status' => 'COMPLETED', 'operator' => 'admin', 'reference' => 'adm_x1', 'created_at' => $OLD];
$GLOBALS['FAKE_SB_DEPS'][] = ['id' => 'top_' . str_repeat('a', 24), 'user_id' => $u18, 'amount' => 100, 'status' => 'COMPLETED', 'operator' => '', 'reference' => '', 'created_at' => $OLD];
$GLOBALS['FAKE_SB_DEPS'][] = ['id' => 'gp_fail1', 'user_id' => $u18, 'amount' => 100, 'status' => 'FAILED', 'operator' => 'geniuspay', 'reference' => 'gp_fail1', 'created_at' => $OLD];
$sbReset();
check('bonus admin, tournoi, dépôt échoué en ligne : jamais comptés', count(orolado_aff_real_deposits(load_db(), 'j18')) === 2, json_encode(array_column(orolado_aff_real_deposits(load_db(), 'j18'), 'id')));
// Base en ligne en panne : rien de cassé, rien d'ajouté (comme avant).
$GLOBALS['FAKE_SB_DOWN'] = 1; $sbReset();
$dDown = orolado_aff_real_deposits(load_db(), 'j18');
check('base en ligne en panne : seulement les dépôts du serveur (aucune erreur)', count($dDown) === 1 && $dDown[0]['id'] === 'gp_sbonly1');
// Calcul de groupe (toutes les heures) : UNE lecture de la base en ligne pour tout le monde, même résultat.
unset($GLOBALS['FAKE_SB_DOWN']); $sbReset();
$GLOBALS['OROLADO_AFF_DEPIDX'] = orolado_aff_build_deposit_index(load_db());
$dIdx = orolado_aff_real_deposits(load_db(), 'j18');
unset($GLOBALS['OROLADO_AFF_DEPIDX']);
check('calcul de groupe : mêmes dépôts que joueur par joueur', count($dIdx) === 2, json_encode(array_column($dIdx, 'id')));
$GLOBALS['FAKE_SB_DEPS'] = []; $sbReset();

echo "\n$pass OK, $fail échec(s)\n";
exit($fail ? 1 : 0);
