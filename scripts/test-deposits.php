<?php
declare(strict_types=1);
// Script de test : uniquement en ligne de commande, jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Test du double crédit de dépôt (fausse base Supabase, dossier data/ temporaire).
 * Scénario réel reproduit : un dépôt est crédité, puis une vieille copie du fichier le
 * remet en « PENDING », puis il est retraité (webhook + vérification du téléphone).
 */
$tmp = sys_get_temp_dir() . '/orolado_dep_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0755, true);
foreach (['orolado_lib.php', 'trade_lib.php', 'feed_lib.php', 'fair_table.php', 'notify_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test');
putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
require $tmp . '/orolado_lib.php';
require $tmp . '/trade_lib.php';

$uuid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
$bank = ['real' => [$uuid => 50.0], 'keys' => []];
$GLOBALS['OROLADO_FAKE_HTTP'] = function (string $url, ?string $body, string $method) use (&$bank) {
  $b = $body ? json_decode($body, true) : [];
  if (str_contains($url, '/rpc/resolve_trade')) {
    $u = $b['p_user'];
    if (isset($bank['keys'][$b['p_order']])) return ['ok' => true, 'duplicate' => true, 'real' => $bank['real'][$u] ?? 0];
    $bank['keys'][$b['p_order']] = 1;
    $bank['real'][$u] = round(($bank['real'][$u] ?? 0) + $b['p_amount'], 2);
    return ['ok' => true, 'real' => $bank['real'][$u]];
  }
  if (str_contains($url, '/rest/v1/vaults?user_id=eq.')) {
    preg_match('/user_id=eq\.([^&]+)/', $url, $m);
    $u = rawurldecode($m[1]);
    return isset($bank['real'][$u]) ? [['demo' => 1000000, 'real' => $bank['real'][$u]]] : [];
  }
  if (str_contains($url, '/rpc/credit_real')) {
    // L'ANCIEN chemin : s'il est encore utilisé, le test le verra (crédit sans clé).
    $bank['real'][$b['p_user']] = round(($bank['real'][$b['p_user']] ?? 0) + $b['p_amount'], 2);
    return [];
  }
  return [];
};

$notes = []; $GLOBALS['OROLADO_FAKE_DEP_NOTIFY'] = function (string $u, float $a) use (&$notes) { $notes[] = [$u, $a]; };
$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }

$db = blank_db();
$db['users'][$uuid] = ['id' => $uuid, 'email' => 'j@orolado.local'];
$db['deposits'][] = ['id' => 'oro_test_1', 'ref' => 'oro_test_1', 'userId' => $uuid, 'amount' => 100, 'status' => 'PENDING', 'operator' => 'oxapay'];
save_db(orolado_data_file(), $db);
$stale = load_db();   // copie « vieille » gardée par une autre requête

echo "1) Dépôt de 100 \$ crédité\n";
$r = credit_paid_deposit(['ref' => 'oro_test_1', 'amount' => 100, 'paid' => true, 'creditReceived' => true, 'operator' => 'oxapay', 'extId' => 'TRK1']);
check('crédit accepté', !empty($r['ok']), json_encode($r));
check('solde 50 → 150', abs($bank['real'][$uuid] - 150) < 0.001, (string) $bank['real'][$uuid]);
check('le joueur est prévenu « Dépôt réussi » (100 $)', count($notes) === 1 && $notes[0][1] == 100.0, json_encode($notes));

echo "2) Pire cas forcé : une vieille copie écrasée telle quelle remet le dépôt en attente\n";
// (save_db fusionne maintenant et l'empêcherait : on force l'écrasement brut pour tester
// la 2e protection, la clé unique en base.)
file_put_contents(orolado_data_file(), json_encode($stale));
check('le fichier dit à nouveau PENDING', load_db()['deposits'][0]['status'] === 'PENDING');

echo "3) Le webhook et la vérification du téléphone le retraitent (3 fois)\n";
credit_paid_deposit(['ref' => 'oro_test_1', 'amount' => 100, 'paid' => true, 'creditReceived' => true, 'operator' => 'oxapay', 'extId' => 'TRK1']);
credit_paid_deposit(['ref' => 'oro_test_1', 'amount' => 100, 'paid' => true, 'creditReceived' => true, 'operator' => 'oxapay']);
credit_paid_deposit(['ref' => 'oro_test_1', 'amount' => 100, 'paid' => true, 'creditReceived' => true, 'operator' => 'oxapay', 'extId' => 'TRK1']);
check('SOLDE TOUJOURS 150 : aucun double crédit', abs($bank['real'][$uuid] - 150) < 0.001, (string) $bank['real'][$uuid]);
$after = load_db();
check('dépôt remis à COMPLETED', $after['deposits'][0]['status'] === 'COMPLETED');
// L'historique financier affiché au joueur est construit à partir des dépôts (history_lib).
$deps = array_filter($after['deposits'], fn($d) => ($d['id'] ?? '') === 'oro_test_1');
check('le dépôt apparaît une seule fois dans l’historique', count($deps) === 1, (string) count($deps));
check('retraité : pas de 2e « Dépôt réussi »', count($notes) === 1, (string) count($notes));

echo "4) Un 2e dépôt différent est bien crédité\n";
with_db_lock(function ($box) use ($uuid) { $box->db['deposits'][] = ['id' => 'oro_test_2', 'ref' => 'oro_test_2', 'userId' => $uuid, 'amount' => 20, 'status' => 'PENDING', 'operator' => 'flutterwave']; return ['ok' => true]; });
credit_paid_deposit(['ref' => 'oro_test_2', 'amount' => 20, 'paid' => true, 'creditReceived' => true, 'operator' => 'flutterwave']);
check('solde 150 → 170', abs($bank['real'][$uuid] - 170) < 0.001, (string) $bank['real'][$uuid]);
check('2e dépôt : « Dépôt réussi » (20 $)', count($notes) === 2 && $notes[1][1] == 20.0, json_encode($notes));

echo "4b) 2026-11-28 : GeniusPay minimum 3 $ pour LANCER un dépôt, mais un dépôt de 1 $ lancé AVANT puis payé est crédité\n";
check('GeniusPay : minimum 3 $ (retour 2026-12-15) ; Maketou : comme avant', OROLADO_DEP_MIN === 3.0 && orolado_min_deposit(null) === 1.0);
foreach ([['oro_old_gp', 'geniuspay', 1.0], ['oro_old_mk', 'maketou', 2.0]] as [$ref, $op, $am]) {
  $b0 = $bank['real'][$uuid];
  with_db_lock(function ($box) use ($uuid, $ref, $op, $am) { $box->db['deposits'][] = ['id' => $ref, 'ref' => $ref, 'userId' => $uuid, 'amount' => $am, 'status' => 'PENDING', 'operator' => $op]; return ['ok' => true]; });
  $rr = credit_paid_deposit(['ref' => $ref, 'amount' => $am, 'paid' => true, 'operator' => $op]);
  check("dépôt $op de $am \$ déjà payé : crédité", abs($bank['real'][$uuid] - $b0 - $am) < 0.001, json_encode($rr) . ' ' . $bank['real'][$uuid]);
}
$notes = array_slice($notes, 0, 2);

echo "4c) 2026-11-28 : Flutterwave RETIRÉ — même avec ses clés remises, rien ne s'allume\n";
putenv('FLW_SECRET_KEY=FLWSECK-test'); putenv('FLW_PUBLIC_KEY=FLWPUBK-test'); $_ENV['FLW_SECRET_KEY'] = 'FLWSECK-test';
check('Flutterwave éteint pour toujours (clés ignorées)', orolado_flw_configured() === false && orolado_flw_secret() === '');
$fw = function_exists('orolado_flutterwave_checkout') ? orolado_flutterwave_checkout(['token' => 'x', 'amount' => 10]) : ['ok' => false];
check('paiement Flutterwave refusé', empty($fw['ok']), json_encode($fw));
check('adresses api/flutterwave-* supprimées', !glob(__DIR__ . '/../api/flutterwave-*.php'));
putenv('FLW_SECRET_KEY'); putenv('FLW_PUBLIC_KEY'); unset($_ENV['FLW_SECRET_KEY']);

echo "5) L'e-mail « Dépôt réussi » : son nom + le montant\n";
require_once $tmp . '/notify_lib.php';
with_db_lock(function ($box) use ($uuid) { $box->db['users'][$uuid]['email'] = 'awa@example.com'; $box->db['users'][$uuid]['displayName'] = 'Awa'; $box->db['users'][$uuid]['lang'] = 'fr'; return ['ok' => true]; });
$mails = []; $GLOBALS['OROLADO_FAKE_MAIL'] = function ($e, $t, $txt) use (&$mails) { $mails[] = [$e, $t, $txt]; return ['ok' => true]; };
orolado_notify_player($uuid, 'dep', 50);
check('e-mail envoyé au joueur', count($mails) === 1 && $mails[0][0] === 'awa@example.com', json_encode($mails));
check('titre « Dépôt réussi ✅ »', ($mails[0][1] ?? '') === 'Dépôt réussi ✅', (string) ($mails[0][1] ?? ''));
check('« Bonjour Awa » + « 50.00 »', str_contains($mails[0][2] ?? '', 'Bonjour Awa,') && str_contains($mails[0][2] ?? '', '$50.00'), (string) ($mails[0][2] ?? ''));

echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
exit($fail ? 1 : 0);
