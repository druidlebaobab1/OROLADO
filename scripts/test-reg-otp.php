<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-12-12 (propriétaire) — INSCRIPTION VERROUILLÉE : le joueur part chercher le code dans Gmail et revient quand il veut.
 * L'inscription en attente est gardée 30 min ; un code périmé ou mal tapé 8 fois ne l'efface plus ; « Renvoyer le code » marche.
 * Par le VRAI api.php (faux e-mails). Doit finir par « 0 échec(s) ».
 */
$tmp = sys_get_temp_dir() . '/orolado_regotp_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0755, true);
foreach (['api.php', 'orolado_lib.php', 'trade_lib.php', 'history_lib.php', 'account_lib.php', 'feed_lib.php', 'fair_table.php', 'defi_lib.php', 'aff_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test');
putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
putenv('SUPABASE_ANON_KEY=fake-anon-key');
require $tmp . '/orolado_lib.php';
require $tmp . '/trade_lib.php';
require $tmp . '/aff_lib.php';

file_put_contents($tmp . '/runner.php', <<<'R'
<?php
$tmp = $argv[1];
putenv('SUPABASE_URL=https://fake.supabase.test');
putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
putenv('SUPABASE_ANON_KEY=fake-anon-key');
$GLOBALS['OROLADO_FAKE_HTTP'] = function (string $url, ?string $body, string $method) use ($tmp) {
  $vaults = json_decode((string) @file_get_contents($tmp . '/vaults.json'), true) ?: [];
  if (str_contains($url, '/rest/v1/rpc/resolve_trade')) {
    $b = json_decode((string) $body, true) ?: [];
    $done = json_decode((string) @file_get_contents($tmp . '/credited.json'), true) ?: [];
    $k = $b['p_user'] . '|' . $b['p_order'];
    if (empty($done[$k])) {
      $done[$k] = (float) $b['p_amount'];
      file_put_contents($tmp . '/credited.json', json_encode($done));
      $vaults[$b['p_user']]['real'] = ($vaults[$b['p_user']]['real'] ?? 0) + (float) $b['p_amount'];
      file_put_contents($tmp . '/vaults.json', json_encode($vaults));
    }
    return ['ok' => true, 'real' => $vaults[$b['p_user']]['real'] ?? 0];
  }
  if (preg_match('#/rest/v1/vaults\?user_id=eq\.([0-9a-f-]+)#', $url, $m)) {
    $id = rawurldecode($m[1]);
    return isset($vaults[$id]) ? [['user_id' => $id, 'demo' => 1000000, 'real' => $vaults[$id]['real']]] : [];
  }
  if (str_contains($url, '/auth/v1/admin/users') && $method === 'POST') {
    $b = json_decode((string) $body, true) ?: [];
    $id = 'eeeeeeee-0000-0000-0000-' . substr(md5((string) ($b['email'] ?? '')), 0, 12);
    $vaults[$id] = $vaults[$id] ?? ['real' => 0];
    file_put_contents($tmp . '/vaults.json', json_encode($vaults));
    return ['id' => $id, 'email' => $b['email'] ?? ''];
  }
  if (str_contains($url, '/rest/v1/profiles?email=eq.')) return [];
  if (str_contains($url, '/rest/v1/vaults') && $method === 'POST') {
    $b = json_decode((string) $body, true) ?: [];
    if (!isset($vaults[$b['user_id']])) $vaults[$b['user_id']] = ['real' => (float) ($b['real'] ?? 0)];
    file_put_contents($tmp . '/vaults.json', json_encode($vaults));
    return [$b];
  }
  return [];
};
$GLOBALS['OROLADO_FAKE_MAIL'] = fn() => ['ok' => true];
$GLOBALS['OROLADO_FAKE_GOOGLE'] = function (string $tok) use ($tmp) { return json_decode((string) @file_get_contents($tmp . '/googleinfo.json'), true); };
$GLOBALS['OROLADO_FAKE_INPUT'] = file_get_contents($argv[2]);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REMOTE_ADDR'] = '127.0.0.' . random_int(2, 250);
require $tmp . '/api.php';
R);
$php = PHP_BINARY;
$call = function (array $req) use ($php, $tmp): array {
  $f = $tmp . '/req_' . bin2hex(random_bytes(4)) . '.json';
  file_put_contents($f, json_encode($req));
  $out = (string) shell_exec(escapeshellarg($php) . ' ' . escapeshellarg($tmp . '/runner.php') . ' ' . escapeshellarg($tmp) . ' ' . escapeshellarg($f));
  return json_decode($out, true) ?: ['raw' => substr($out, 0, 300)];
};

$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }
$db = blank_db(); save_db(orolado_data_file(), $db);
$put = function (string $email, int $age, int $codeLeft, string $code = '123456', int $attempts = 0) {
  $d = load_db(); $t = time();
  $d['pendingRegistrations'][$email] = ['displayName' => 'Joueur', 'email' => $email, 'phone' => '', 'countryCode' => '+225', 'country' => 'CI',
    'passwordHash' => password_hash('secret123', PASSWORD_DEFAULT), 'trafficSource' => 'direct', 'codeHash' => orolado_otp_hash($email, $code),
    'expiresAt' => $t + $codeLeft, 'lastSentAt' => $t - $age, 'attempts' => $attempts, 'createdAt' => date('c', $t - $age), 'createdAtTs' => $t - $age,
    'sessionExpiresAt' => $t - $age + OROLADO_OTP_PENDING_KEEP, 'prevHashes' => []];
  save_db(orolado_data_file(), $d);
};
$has = fn(string $e) => is_array(load_db()['pendingRegistrations'][$e] ?? null);

echo "1) Réglages\n";
check('inscription en attente gardée 30 min', OROLADO_OTP_PENDING_KEEP === 1800);
check('code d\'inscription valable 30 min', OROLADO_REG_OTP_TTL === 1800);
$js = (string) file_get_contents(__DIR__ . '/../js/app.js');
check('écran du code retenu 30 min sur le téléphone', str_contains($js, '< 30 * 60 * 1000)) { // 2026-12-12'));
check('croix pour enlever l\'écran du code (pas obligatoire)', str_contains($js, 'closeOtpModal(); });') && substr_count($js, "localStorage.removeItem('oro_reg_otp')") >= 1);

echo "2) Revient de Gmail 20 min plus tard avec le bon code (encore valable) : compte créé\n";
$put('a@gmail.com', 1200, 600);
$r = $call(['action' => 'registerVerify', 'email' => 'a@gmail.com', 'code' => '123456']);
check('compte créé', !empty($r['ok']) && !empty($r['token']), json_encode($r));

echo "3) Revient 25 min plus tard, code périmé : « expiré », mais l'inscription reste ; Renvoyer marche\n";
$put('b@gmail.com', 1500, -300);
$r = $call(['action' => 'registerVerify', 'email' => 'b@gmail.com', 'code' => '123456']);
check('réponse « expiré »', empty($r['ok']) && !empty($r['expired']), json_encode($r));
check('inscription toujours là', $has('b@gmail.com'));
$r = $call(['action' => 'registerResend', 'email' => 'b@gmail.com']);
check('Renvoyer le code : ok', !empty($r['ok']), json_encode($r));
$row = load_db()['pendingRegistrations']['b@gmail.com'] ?? [];
check('nouveau code valable 30 min', (int) ($row['expiresAt'] ?? 0) >= time() + 1750);
$d = load_db(); $d['pendingRegistrations']['b@gmail.com']['codeHash'] = orolado_otp_hash('b@gmail.com', '654321'); save_db(orolado_data_file(), $d);
$r = $call(['action' => 'registerVerify', 'email' => 'b@gmail.com', 'code' => '654321']);
check('avec le nouveau code : compte créé', !empty($r['ok']) && !empty($r['token']), json_encode($r));

echo "4) 8 codes faux : code bloqué, inscription gardée, Renvoyer remet à zéro\n";
$put('c@gmail.com', 120, 3000);
for ($i = 0; $i < 8; $i++) $r = $call(['action' => 'registerVerify', 'email' => 'c@gmail.com', 'code' => '000000']);
$r = $call(['action' => 'registerVerify', 'email' => 'c@gmail.com', 'code' => '123456']);
check('même le bon code est refusé après 8 essais (sécurité)', empty($r['ok']), json_encode($r));
check('inscription toujours là', $has('c@gmail.com'));
$r = $call(['action' => 'registerResend', 'email' => 'c@gmail.com']);
$row = load_db()['pendingRegistrations']['c@gmail.com'] ?? [];
check('Renvoyer : ok, essais remis à 0', !empty($r['ok']) && (int) ($row['attempts'] ?? 9) === 0, json_encode($r));

echo "5) Ménage : 25 min gardée, 35 min effacée\n";
$put('d@gmail.com', 1500, -300);
$put('e@gmail.com', 2100, -900);
$rows = load_db()['pendingRegistrations'];
$arr = ['pendingRegistrations' => ['d@gmail.com' => $rows['d@gmail.com'], 'e@gmail.com' => $rows['e@gmail.com']]];
orolado_purge_expired_pending($arr); // même règle que le ménage du serveur
check('25 min : gardée', isset($arr['pendingRegistrations']['d@gmail.com']));
check('35 min : effacée', !isset($arr['pendingRegistrations']['e@gmail.com']));

echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
exec('rm -rf ' . escapeshellarg($tmp));
