<?php
declare(strict_types=1);
// Ligne de commande seulement. 2026-12-07 — COMPTES LIÉS (linked_lib.php) : seulement des signes sûrs
// (même appareil, même numéro de retrait, même numéro de dépôt tapé) ; jamais IP / modèle / téléphone du profil.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$tmp = sys_get_temp_dir() . '/orolado_lnk_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data/archive', 0755, true);
foreach (['orolado_lib.php', 'linked_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
putenv('SUPABASE_URL=https://fake.supabase.test'); putenv('SUPABASE_SERVICE_ROLE_KEY=fake-service-key');
$GLOBALS['OROLADO_FAKE_HTTP'] = function () { return []; };
require $tmp . '/orolado_lib.php'; require $tmp . '/linked_lib.php';
$pass = 0; $fail = 0;
function ck(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' ? "  ($d)" : '') . "\n"; }
function ids(array $rows): array { $o = array_map(static fn($r) => $r['id'], $rows); sort($o); return $o; }

$D1 = 'd' . str_repeat('a1', 12); $D2 = 'd' . str_repeat('b2', 12); $DA = 'd' . str_repeat('c3', 12);
$db = blank_db();
$db['users'] = [
  'u1' => ['id' => 'u1', 'email' => 'a@x.oro', 'sbId' => 'aaaaaaaa-0000-4000-8000-000000000001', 'devices' => [$D1], 'phone' => '+2250700000001', 'lastIp' => '1.2.3.4'],
  'u2' => ['id' => 'u2', 'email' => 'b@x.oro', 'devices' => [$D1, $D2], 'phone' => '+2250700000001', 'lastIp' => '1.2.3.4'],
  'u3' => ['id' => 'u3', 'email' => 'c@x.oro', 'devices' => [], 'lastIp' => '1.2.3.4'],
  'u4' => ['id' => 'u4', 'email' => 'd@x.oro', 'lastIp' => '1.2.3.4', 'lastUa' => 'Android SM-A107F'],
  'u5' => ['id' => 'u5', 'email' => 'e@x.oro', 'lastUa' => 'Android SM-A107F'],
  'adm' => ['id' => 'adm', 'role' => 'admin', 'email' => 'admin@orolado.com', 'devices' => [$DA]],
  'u6' => ['id' => 'u6', 'email' => 'f@x.oro', 'devices' => [$DA]],
  'pt' => ['id' => 'pt', 'email' => 'p@x.oro', 'partner' => true],
];
$db['withdrawals'] = [
  ['userId' => 'u3', 'destination' => '+225 07 58 12 34 53', 'method' => 'wave'],
  ['userId' => 'u1', 'destination' => '0758123453', 'method' => 'wave'],
  ['userId' => 'u5', 'destination' => '11111111', 'method' => 'wave'],
  ['userId' => 'u4', 'destination' => '11111111', 'method' => 'wave'],
  ['userId' => 'pt', 'destination' => '0799887766', 'method' => 'orange'],
];
$db['deposits'] = [
  ['userId' => 'u4', 'operator' => 'geniuspay', 'customerPhone' => '+2250799887766'],
  ['userId' => 'u5', 'operator' => 'maketou', 'customerPhone' => '0799887766'],
];
$m = orolado_linked_map($db);
$c1 = 'aaaaaaaa-0000-4000-8000-000000000001';
ck('u1 (base : son uuid) lié à u2 (même appareil) et u3 (même n° de retrait)', ids($m[$c1] ?? []) === ['u2', 'u3'], json_encode($m[$c1] ?? []));
ck('u1 joignable aussi par son id local', ids($m['u1'] ?? []) === ['u2', 'u3']);
ck('u2 voit u1 par son uuid', ids($m['u2'] ?? []) === [$c1]);
$w2 = $m['u2'][0]['why'] ?? [];
ck('raison « même téléphone / ordinateur »', $w2 === ['même téléphone / ordinateur'], json_encode($w2));
$w3 = '';
foreach ($m['u3'] ?? [] as $r) $w3 = implode('|', $r['why']);
ck('raison retrait masquée : « même numéro de retrait Wave 07••••53 »', $w3 === 'même numéro de retrait Wave 07••••53', $w3);
ck('même IP et même modèle seuls (u3/u4/u5) : jamais lié', !isset($m['u4']) || ids($m['u4']) === [], json_encode($m['u4'] ?? []));
ck('même téléphone du profil seul : pas un signe (u2 lié à u1 uniquement par l\'appareil)', count($m['u2'] ?? []) === 1);
ck('numéro bête 11111111 : ignoré', !isset($m['u5']));
ck('appareil déjà utilisé par l\'admin : ignoré (u6 non lié)', !isset($m['u6']) && !isset($m['adm']));
ck('compte partenaire exclu (pas lié à u4 qui a déposé avec son numéro)', !isset($m['pt']) && !isset($m['u4']));
ck('numéro maquillé Maketou : jamais un signe', !isset($m['u5']));

// dépôt GeniusPay d'un compte + retrait d'un autre vers le même numéro
$db2 = blank_db();
$db2['users'] = ['x1' => ['id' => 'x1'], 'x2' => ['id' => 'x2']];
$db2['deposits'] = [['userId' => 'x1', 'operator' => 'geniuspay', 'customerPhone' => '+2250102030405']];
$db2['withdrawals'] = [['userId' => 'x2', 'destination' => '0102030405', 'method' => 'wave']];
$m2 = orolado_linked_map($db2);
ck('dépôt (x1) + retrait (x2) vers le même numéro : liés', ids($m2['x1'] ?? []) === ['x2'] && ids($m2['x2'] ?? []) === ['x1']);
ck('raison « même numéro de paiement 01••••05 »', ($m2['x1'][0]['why'][0] ?? '') === 'même numéro de paiement 01••••05', json_encode($m2['x1'] ?? []));

// numéro partagé par 21 comptes (agent) : ignoré ; par 20 : gardé
$db3 = blank_db();
for ($i = 0; $i < 21; $i++) { $db3['users']["a$i"] = ['id' => "a$i"]; $db3['withdrawals'][] = ['userId' => "a$i", 'destination' => '0707070799']; }
ck('numéro utilisé par 21 comptes (agent / cabine) : ignoré', orolado_linked_map($db3) === []);
array_pop($db3['withdrawals']);
ck('numéro utilisé par 20 comptes : gardé (👥 20)', count(orolado_linked_map($db3)['a0'] ?? []) === 19);

// plusieurs retraits du même compte vers le même numéro : jamais lié à lui-même
$db4 = blank_db(); $db4['users'] = ['s' => ['id' => 's']];
$db4['withdrawals'] = [['userId' => 's', 'destination' => '0708091011'], ['userId' => 's', 'destination' => '0708091011']];
ck('un seul compte, plusieurs retraits : rien', orolado_linked_map($db4) === []);

// adresse crypto
$db5 = blank_db(); $db5['users'] = ['c1' => ['id' => 'c1'], 'c2' => ['id' => 'c2']];
$db5['withdrawals'] = [['userId' => 'c1', 'destination' => 'TXyz123456789abcDEF', 'method' => 'usdt_trc20'], ['userId' => 'c2', 'destination' => 'txyz123456789abcdef', 'method' => 'usdt_trc20']];
$w5 = orolado_linked_map($db5)['c1'][0]['why'][0] ?? '';
ck('même adresse crypto (majuscules ignorées)', $w5 === 'même adresse de retrait USDT TXyz••••DEF' || $w5 === 'même adresse de retrait USDT txyz••••def', $w5);
echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
