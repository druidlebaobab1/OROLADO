<?php
declare(strict_types=1);
// Script de test : uniquement en ligne de commande, jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-12-24 — SasPay : paiement ouvert (page SasPay, Wave CI/SN, carte), crédit SEULEMENT si l'API SasPay dit payé pour CE
 * dépôt, montant vérifié, une seule fois ; webhook signé ; GeniusPay plus utilisé dès que la clé live est là ; pas de vraie
 * adresse e-mail envoyée. Faux SasPay, dossier temporaire.
 */
$tmp = sys_get_temp_dir() . '/orolado_sp_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0755, true);
foreach (['orolado_lib.php', 'trade_lib.php', 'feed_lib.php', 'fair_table.php', 'geniuspay_lib.php', 'saspay_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test');
putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
putenv('SASPAY_WEBHOOK_SECRET=whsec_test');
putenv('GENIUSPAY_API_KEY=pk_live_x'); putenv('GENIUSPAY_API_SECRET=sk_live_y');
$GLOBALS['BANK'] = ['aaaaaaaa-1111-2222-3333-444444444444' => 0.0];
$GLOBALS['OROLADO_FAKE_HTTP'] = function (string $url, ?string $body, string $method) {
  $b = $body ? json_decode($body, true) : [];
  if (preg_match('#/rest/v1/vaults\?user_id=eq\.([^&]+)#', $url, $m)) { $u = rawurldecode($m[1]); return isset($GLOBALS['BANK'][$u]) ? [['demo' => 0, 'real' => $GLOBALS['BANK'][$u]]] : []; }
  if (str_contains($url, '/rpc/resolve_trade')) {
    static $keys = [];
    $u = $b['p_user'];
    if (isset($keys[$b['p_order']])) return ['ok' => true, 'duplicate' => true, 'real' => $GLOBALS['BANK'][$u]];
    $keys[$b['p_order']] = 1;
    $GLOBALS['BANK'][$u] = round(($GLOBALS['BANK'][$u] ?? 0) + $b['p_amount'], 2);
    return ['ok' => true, 'real' => $GLOBALS['BANK'][$u]];
  }
  return [];
};
$GLOBALS['SP'] = []; $GLOBALS['SP_CALLS'] = [];
$GLOBALS['OROLADO_FAKE_SP'] = function (string $method, string $path, ?array $body) {
  $GLOBALS['SP_CALLS'][] = [$method, $path, $body];
  if ($method === 'POST' && $path === '/checkout-sessions/') {
    $id = 'cs_' . bin2hex(random_bytes(5));
    $GLOBALS['SP'][$id] = ['kind' => 'session', 'amount' => $body['amount'], 'currency' => $body['currency'], 'status' => 'PENDING'];
    return ['success' => true, 'data' => ['id' => $id, 'checkout_url' => 'https://pay.saspay.me/checkout/' . $id, 'status' => 'PENDING'], 'code' => 201, '_http' => 201];
  }
  if ($method === 'POST' && $path === '/payments/softpay/' && !empty($GLOBALS['CARD_OFF']) && $body['network'] === 'card') {
    return ['success' => false, 'error' => ['code' => 'card_payments_disabled', 'message' => 'Le paiement par carte n\'est pas disponible pour ce marchand.'], '_http' => 400];
  }
  if ($method === 'POST' && $path === '/payments/softpay/') {
    $id = 'tx_' . bin2hex(random_bytes(5));
    $GLOBALS['SP'][$id] = ['kind' => 'payment', 'amount' => $body['amount'], 'currency' => $body['currency'], 'status' => 'PENDING', 'network' => $body['network']];
    return ['success' => true, 'data' => ['id' => $id, 'status' => 'PENDING', 'checkout_url' => 'https://pay.wave.com/c/' . $id], 'code' => 201, '_http' => 201];
  }
  if (preg_match('#^/checkout-sessions/([^/]+)/status/$#', $path, $m)) { $s = $GLOBALS['SP'][$m[1]] ?? null; return $s ? ['success' => true, 'data' => ['id' => $m[1], 'status' => $s['status'], 'transaction_status' => $s['status'] === 'PAID' ? 'SUCCESS' : 'PENDING']] : ['_http' => 404]; }
  if (preg_match('#^/checkout-sessions/([^/]+)/$#', $path, $m)) { $s = $GLOBALS['SP'][$m[1]] ?? null; return $s ? ['success' => true, 'data' => ['id' => $m[1], 'amount' => $s['amount'], 'currency' => $s['currency'], 'status' => $s['status']]] : ['_http' => 404]; }
  if (preg_match('#^/payments/([^/]+)/verify/$#', $path, $m)) { $s = $GLOBALS['SP'][$m[1]] ?? null; return $s ? ['success' => true, 'data' => ['id' => $m[1], 'status' => $s['status'], 'requested_amount' => $s['amount'], 'currency' => $s['currency']]] : ['_http' => 404]; }
  return ['_http' => 404];
};
$GLOBALS['OROLADO_FAKE_SP_SANDBOX'] = false;
require $tmp . '/orolado_lib.php';

$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }
function bank(): float { return (float) $GLOBALS['BANK']['aaaaaaaa-1111-2222-3333-444444444444']; }
function lastPost(): array { foreach (array_reverse($GLOBALS['SP_CALLS']) as $c) if ($c[0] === 'POST') return $c; return []; }

$uid = 'aaaaaaaa-1111-2222-3333-444444444444';
$db = blank_db();
$db['users'][$uid] = ['id' => $uid, 'email' => 'awa.vraie@yahoo.fr', 'role' => 'user', 'displayName' => 'Awa Kone', 'country' => 'CI'];
$db['sessions']['tokS'] = ['userId' => $uid, 'createdAt' => date('c')];
save_db(orolado_data_file(), $db);
$rate = orolado_usd_fcfa_rate();

echo "1) GeniusPay coupé dès que SasPay (live) est branché\n";
putenv('OROLADO_MOMO_VIA=saspay'); check('gp_on_for faux (SasPay choisi)', !gp_on_for($db['users'][$uid])); putenv('OROLADO_MOMO_VIA=geniuspay'); check('GeniusPay choisi → actif (2027-01-02)', gp_on_for($db['users'][$uid])); putenv('OROLADO_MOMO_VIA=saspay');
check('sp_on_for vrai', sp_on_for($db['users'][$uid]));

echo "2) Page de paiement SasPay\n";
$r = orolado_saspay_start(['token' => 'tokS', 'amount' => 5, 'mode' => 'checkout']);
check('réponse OK, lien pay.saspay.me', !empty($r['ok']) && str_starts_with((string) $r['url'], 'https://pay.saspay.me/checkout/'), json_encode($r));
$c = lastPost(); $p = $c[2];
check('POST /checkout-sessions/ en XOF au taux du site', $c[1] === '/checkout-sessions/' && $p['currency'] === 'XOF' && (float) $p['amount'] === (float) round(5 * $rate), json_encode($p));
$em = (string) $p['customer_email']; $diff = 0; $a = 'awa.vraie'; $b = explode('@', $em)[0];
for ($i = 0; $i < min(strlen($a), strlen($b)); $i++) if ($a[$i] !== $b[$i]) $diff++;
check('e-mail : même fin @yahoo.fr, 3 caractères changés, jamais la vraie', $em !== 'awa.vraie@yahoo.fr' && str_ends_with($em, '@yahoo.fr') && strlen($b) === strlen($a) && $diff === 3 && !str_contains($em, 'orolado'), $em);
$ok = true; for ($k = 0; $k < 300; $k++) { $x = orolado_mask_email('jean123@gmail.com'); $l = explode('@', $x)[0]; $d = 0; for ($i = 0; $i < 7; $i++) { if ($l[$i] !== 'jean123'[$i]) { $d++; if (ctype_digit('jean123'[$i]) !== ctype_digit($l[$i])) $ok = false; } } if ($d !== 3 || !str_ends_with($x, '@gmail.com')) $ok = false; }
check('300 essais : toujours 3 changés, lettre→lettre, chiffre→chiffre, @gmail.com gardé', $ok);
check('retour vers /api/saspay-return.php', str_contains((string) $p['return_url'], '/api/saspay-return.php?ref=' . $r['ref']));
$dep = sp_find_dep($r['ref']);
check('dépôt PENDING noté avec l\'identifiant SasPay', $dep && $dep['status'] === 'PENDING' && str_starts_with((string) $dep['spId'], 'cs_'));

echo "3) Pas payé → rien\n";
sp_check_dep($dep);
check('solde inchangé', bank() == 0.0);

echo "4) Payé → crédité une seule fois\n";
$GLOBALS['SP'][$dep['spId']]['status'] = 'PAID';
$o = orolado_saspay_confirm(['token' => 'tokS'], sp_find_dep($r['ref']));
check('5 $ crédités', abs(bank() - 5.0) < 0.001, (string) bank());
sp_check_dep(sp_find_dep($r['ref'])); sp_check_dep($dep);
check('pas crédité deux fois', abs(bank() - 5.0) < 0.001, (string) bank());

echo "5) Payé MOINS que demandé → pas crédité\n";
$r2 = orolado_saspay_start(['token' => 'tokS', 'amount' => 10, 'mode' => 'checkout']);
$d2 = sp_find_dep($r2['ref']);
$GLOBALS['SP'][$d2['spId']]['amount'] = '1000.00'; $GLOBALS['SP'][$d2['spId']]['status'] = 'PAID';
sp_check_dep($d2);
check('solde toujours 5 $', abs(bank() - 5.0) < 0.001, (string) bank());

echo "6) Wave Côte d'Ivoire / Sénégal / Burkina\n";
$r3 = orolado_saspay_start(['token' => 'tokS', 'amount' => 3, 'mode' => 'wave', 'phone' => '0700000001']);
$c = lastPost();
check('CI → softpay wave_ci', !empty($r3['ok']) && $c[1] === '/payments/softpay/' && $c[2]['network'] === 'wave_ci' && $c[2]['country'] === 'CI', json_encode($c[2]));
$r4 = orolado_saspay_start(['token' => 'tokS', 'amount' => 3, 'mode' => 'wave', 'phone' => '+221770000001']);
$c = lastPost();
check('SN → softpay wave_sn', !empty($r4['ok']) && $c[2]['network'] === 'wave_sn' && $c[2]['country'] === 'SN');
$r5 = orolado_saspay_start(['token' => 'tokS', 'amount' => 3, 'mode' => 'wave', 'phone' => '+22670000001']);
$c = lastPost();
check('BF (pas de Wave chez SasPay) → page SasPay du Burkina', !empty($r5['ok']) && $c[1] === '/checkout-sessions/' && ($c[2]['country'] ?? '') === 'BF');
$d3 = sp_find_dep($r3['ref']);
$GLOBALS['SP'][$d3['spId']]['status'] = 'SUCCESS';
sp_check_dep($d3);
check('Wave payé → +3 $', abs(bank() - 8.0) < 0.001, (string) bank());

echo "7) Carte (USD)\n";
$r6 = orolado_saspay_start(['token' => 'tokS', 'amount' => 20, 'mode' => 'card']);
$c = lastPost();
check('carte → page SasPay directement', !empty($r6['ok']) && $c[1] === '/checkout-sessions/' && str_starts_with((string) $r6['url'], 'https://pay.saspay.me/'));
$d6 = sp_find_dep($r6['ref']); $GLOBALS['SP'][$d6['spId']]['status'] = 'PAID'; sp_check_dep($d6);
check('carte payée → +20 $', abs(bank() - 28.0) < 0.001, (string) bank());

echo "7b) Carte pas activée chez SasPay → page SasPay (jamais bloqué)\n";
$GLOBALS['CARD_OFF'] = true;
$r8 = orolado_saspay_start(['token' => 'tokS', 'amount' => 3, 'mode' => 'card']);
check('carte refusée → lien pay.saspay.me', !empty($r8['ok']) && str_starts_with((string) $r8['url'], 'https://pay.saspay.me/checkout/'), json_encode($r8));
$d8 = sp_find_dep($r8['ref']);
check('dépôt suivi comme page SasPay', ($d8['spKind'] ?? '') === 'session' && $d8['status'] === 'PENDING');
$GLOBALS['SP'][$d8['spId']]['status'] = 'PAID'; sp_check_dep($d8);
check('payé → +3 $', abs(bank() - 31.0) < 0.001, (string) bank());

echo "8) Webhook signé\n";
$raw = json_encode(['event' => 'transaction.success', 'data' => ['id' => 'x']]);
$w = orolado_saspay_webhook($raw, ['ts' => (string) time(), 'sig' => 'faux']);
check('mauvaise signature → refusé', $w['http'] === 403);
$ts = (string) time();
$w = orolado_saspay_webhook($raw, ['ts' => $ts, 'sig' => hash_hmac('sha256', $ts . '.' . $raw, 'whsec_test')]);
check('bonne signature → 200', $w['http'] === 200);
$w = orolado_saspay_webhook($raw, ['ts' => (string) (time() - 900), 'sig' => hash_hmac('sha256', (time() - 900) . '.' . $raw, 'whsec_test')]);
check('message trop vieux → refusé', $w['http'] === 403);

echo "9) Minimum\n";
$r7 = orolado_saspay_start(['token' => 'tokS', 'amount' => 2.99, 'mode' => 'checkout']);
check('2,99 $ refusé (minimum 3 $)', empty($r7['ok']) && ($r7['code'] ?? '') === 'min');

echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
