<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-12-12 (propriétaire) — relance des inscrits sans dépôt (nodep_lib.php), avec un FAUX service d'envoi :
 * 2 par jour pendant 3 jours (6 au plus), heures différentes, jamais avant 1 h après l'inscription, arrêt dès le dépôt,
 * jamais l'admin ni un ancien compte, une seule fois par heure prévue (même relancé 50 fois), langue de l'appareil.
 * Lancer : php scripts/test-nodep.php  → doit finir par « 0 échec(s) ».
 */
if (!function_exists('openssl_pkey_derive')) { echo "openssl absent\n"; exit(1); }
$tmp = sys_get_temp_dir() . '/orolado_ndp_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data', 0755, true);
foreach (['orolado_lib.php', 'push_lib.php', 'nodep_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
require $tmp . '/orolado_lib.php';
require $tmp . '/push_lib.php';
require $tmp . '/nodep_lib.php';

$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' && !$ok ? "  ($d)" : '') . "\n"; }

$keys = [];
$phone = static function (string $ep) use (&$keys): array {
  $k = push_new_ec_key(); $auth = random_bytes(16);
  $keys[$ep] = ['k' => $k, 'pub' => push_raw_pub($k), 'auth' => $auth];
  return ['endpoint' => $ep, 'keys' => ['p256dh' => push_b64u_enc(push_raw_pub($k)), 'auth' => push_b64u_enc($auth)]];
};
$decrypt = static function (string $ep, string $body) use (&$keys): ?array {
  $p = $keys[$ep] ?? null; if (!$p || strlen($body) < 86) return null;
  $salt = substr($body, 0, 16); $idl = ord($body[20]); $as = substr($body, 21, $idl); $ct = substr($body, 21 + $idl);
  $peer = push_pub_from_raw($as); $secret = openssl_pkey_derive($peer, $p['k'], 32);
  $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $p['pub'] . $as, $p['auth']);
  $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
  $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
  $pt = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
  return is_string($pt) ? json_decode(rtrim($pt, "\x02"), true) : null;
};
$got = [];
$GLOBALS['OROLADO_FAKE_PUSH'] = static function (array $r, string $body) use (&$got, $decrypt): int { $got[(string) $r['endpoint']][] = $decrypt((string) $r['endpoint'], $body); return 201; };

// Inscription le jour J à 09:00 (UTC = Abidjan)
$day = intdiv(time(), 86400) * 86400 + 86400 * 10; // un jour dans le futur, pour des heures maîtrisées
$reg = $day + 9 * 3600;
$users = [
  'u_new' => ['id' => 'u_new', 'createdAt' => gmdate('c', $reg), 'realDepositTotal' => 0],
  'u_late' => ['id' => 'u_late', 'createdAt' => gmdate('c', $day + 19 * 3600 + 30 * 60), 'realDepositTotal' => 0], // inscrit à 19 h 30
  'u_dep' => ['id' => 'u_dep', 'createdAt' => gmdate('c', $reg), 'realDepositTotal' => 5],
  'u_adm' => ['id' => 'u_adm', 'createdAt' => gmdate('c', $reg), 'role' => 'admin', 'realDepositTotal' => 0],
  'u_old' => ['id' => 'u_old', 'createdAt' => gmdate('c', $reg - 20 * 86400), 'realDepositTotal' => 0],
];
$userOf = static function (string $uid) use (&$users) { return $users[$uid] ?? null; };
$EP = ['new_a' => ['u_new', 'fr'], 'new_b' => ['u_new', 'en'], 'late' => ['u_late', 'es'], 'dep' => ['u_dep', 'fr'], 'adm' => ['u_adm', 'fr'], 'old' => ['u_old', 'fr'], 'anon' => ['', 'fr']];
foreach ($EP as $k => [$uid, $lang]) push_save_sub($phone('https://fcm.googleapis.com/fcm/send/' . $k), ['plat' => 'android', 'lang' => $lang, 'uid' => $uid]);
$cnt = static function (string $k) use (&$got): int { return count($got['https://fcm.googleapis.com/fcm/send/' . $k] ?? []); };

echo "1) Heures prévues\n";
$sl = ndp_slots_for($reg);
check('inscrit à 9 h : 6 relances (2 par jour, 3 jours)', count($sl) === 6, json_encode($sl));
$hours = array_map(static fn($x) => gmdate('H:i', $x[1]), $sl);
check('heures différentes chaque jour', $hours === ['12:15', '19:45', '10:15', '18:15', '13:15', '20:45'], implode(' ', $hours));
check('inscrit à 19 h 30 : pas de relance avant 20 h 30 → 4 relances', count(ndp_slots_for($day + 19 * 3600 + 1800)) === 4);
check('jamais la nuit (entre 10 h et 21 h)', min(array_map(static fn($h) => (int) $h, $hours)) >= 10 && max(array_map(static fn($h) => (int) $h, $hours)) <= 21);

echo "2) Envois heure par heure sur 4 jours (passages toutes les 10 min)\n";
for ($t = $reg; $t <= $reg + 4 * 86400; $t += 600) ndp_tick($t, $userOf);
check('nouvel inscrit : 6 relances sur chacun de ses 2 téléphones', $cnt('new_a') === 6 && $cnt('new_b') === 6, $cnt('new_a') . '/' . $cnt('new_b'));
check('inscrit tard : 4 relances', $cnt('late') === 4, (string) $cnt('late'));
check('joueur qui a déposé : rien', $cnt('dep') === 0);
check('admin : rien', $cnt('adm') === 0);
check('ancien compte : rien', $cnt('old') === 0);
check('appareil sans compte : rien', $cnt('anon') === 0);
$p = $got['https://fcm.googleapis.com/fcm/send/new_a'][0] ?? [];
$pe = $got['https://fcm.googleapis.com/fcm/send/new_b'][0] ?? [];
check('message en français / anglais selon le téléphone', str_contains((string) ($p['title'] ?? ''), 'compte OROLADO') && str_contains((string) ($pe['title'] ?? ''), 'OROLADO account'), json_encode([$p, $pe]));
check('le toucher ouvre Recharger (/?dep=1)', str_contains(json_encode($p), '/?dep=1'), json_encode($p));
$titles = array_map(static fn($x) => (string) ($x['title'] ?? ''), $got['https://fcm.googleapis.com/fcm/send/new_a'] ?? []);
check('6 messages différents', count(array_unique($titles)) === 6, implode(' | ', $titles));

echo "3) Relancé 50 fois au même moment : jamais deux fois\n";
$before = $cnt('new_a');
for ($i = 0; $i < 50; $i++) ndp_tick($reg + 4 * 86400, $userOf);
check('aucun envoi en plus', $cnt('new_a') === $before);

echo "4) Arrêt dès le dépôt\n";
$users['u_stop'] = ['id' => 'u_stop', 'createdAt' => gmdate('c', $reg), 'realDepositTotal' => 0];
push_save_sub($phone('https://fcm.googleapis.com/fcm/send/stop'), ['plat' => 'ios', 'lang' => 'pt', 'uid' => 'u_stop']);
ndp_tick($day + 12 * 3600 + 20 * 60, $userOf);
check('1re relance reçue', $cnt('stop') === 1);
$users['u_stop']['realDepositTotal'] = 3;
for ($t = $day + 13 * 3600; $t <= $reg + 4 * 86400; $t += 600) ndp_tick($t, $userOf);
check('après le dépôt : plus rien', $cnt('stop') === 1, (string) $cnt('stop'));

echo "5) Heure manquée de plus de 3 h (site sans visite) : sautée, pas d'envoi en rafale\n";
$users['u_gap'] = ['id' => 'u_gap', 'createdAt' => gmdate('c', $reg), 'realDepositTotal' => 0];
push_save_sub($phone('https://fcm.googleapis.com/fcm/send/gap'), ['plat' => 'android', 'lang' => 'fr', 'uid' => 'u_gap']);
ndp_tick($day + 86400 + 11 * 3600, $userOf); // jour 2 à 11 h : 12:15 et 19:45 de la veille manqués, 10:15 dû
check('une seule relance (la plus récente)', $cnt('gap') === 1, (string) $cnt('gap'));

echo "\nRÉSULTAT : $pass OK, $fail échec(s)\n";
exec('rm -rf ' . escapeshellarg($tmp));
exit($fail ? 1 : 0);
