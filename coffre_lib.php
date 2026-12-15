<?php
/**
 * 2026-11-11 — COFFRE OROLADO : adresses de dépôt PROPRES au site, comme les grandes plateformes
 * (propriétaire : « tout rentre dans un coffre, personne ne peut me bloquer, n'importe quel montant, automatique »).
 *
 *  - Chaque joueur a SA propre adresse USDT (réseau TRON / TRC20), permanente. Il envoie n'importe quel montant,
 *    n'importe quand, sans rien taper ni coller : le site voit l'argent arriver (TronGrid) et crédite seul.
 *  - Les clés de ces adresses sont créées PAR LE SERVEUR (OpenSSL, courbe secp256k1) et gardées chiffrées
 *    (AES-256-GCM, clé maîtresse dans data/.env). Aucun prestataire au milieu : personne ne peut bloquer.
 *  - « Balayage » : dès qu'une adresse contient assez (réglable, 20 $ par défaut), le site envoie TOUT vers le
 *    coffre du propriétaire (son Trust Wallet, VAULT_TRON_ADDRESS). Le site ne garde jamais longtemps l'argent.
 *  - Les frais du réseau TRON (énergie ≈ 7 TRX par balayage) sont payés par un « réservoir TRX » (adresse du site
 *    que le propriétaire recharge en TRX) : il envoie juste ce qu'il faut à l'adresse du joueur avant le balayage.
 *  - Jamais deux crédits pour un même envoi (registre commun de tous les dépôts). Faux jetons « USDT » ignorés.
 *  - Éteint pour les joueurs tant que le propriétaire ne l'active pas (admin → 🏦 Coffre) ; l'admin peut tester avant.
 */

const COFFRE_N = 'fffffffffffffffffffffffffffffffebaaedce6af48a03bbfd25e8cd0364141'; // ordre de secp256k1
const COFFRE_MIN_CREDIT = 1.0;  // en dessous : poussière (« empoisonnement d'adresse »), jamais créditée
const COFFRE_SWEEP_DEFAULT = 20.0;

/* ===================== Outils cryptographiques (PHP pur + OpenSSL) ===================== */

/** Keccak-256 (celui d'Ethereum / TRON, PAS le SHA3-256 normalisé). */
function coffre_keccak256(string $in): string {
  static $rc = null, $rot = [1, 3, 6, 10, 15, 21, 28, 36, 45, 55, 2, 14, 27, 41, 56, 8, 25, 43, 62, 18, 39, 61, 20, 44],
    $pil = [10, 7, 11, 17, 18, 3, 5, 16, 8, 21, 24, 4, 15, 23, 19, 13, 12, 2, 20, 14, 22, 9, 6, 1];
  if ($rc === null) {
    $rc = [];
    foreach (['0000000000000001', '0000000000008082', '800000000000808a', '8000000080008000', '000000000000808b', '0000000080000001',
      '8000000080008081', '8000000000008009', '000000000000008a', '0000000000000088', '0000000080008009', '000000008000000a',
      '000000008000808b', '800000000000008b', '8000000000008089', '8000000000008003', '8000000000008002', '8000000000000080',
      '000000000000800a', '800000008000000a', '8000000080008081', '8000000000008080', '0000000080000001', '8000000080008008'] as $h)
      $rc[] = unpack('J', hex2bin($h))[1];
  }
  $rotl = static function (int $x, int $n): int { return $n === 0 ? $x : (($x << $n) | (($x >> (64 - $n)) & ((1 << $n) - 1))); };
  $rate = 136;
  $msg = $in . "\x01";
  while (strlen($msg) % $rate !== 0) $msg .= "\x00";
  $msg[strlen($msg) - 1] = chr(ord($msg[strlen($msg) - 1]) | 0x80);
  $s = array_fill(0, 25, 0);
  for ($off = 0; $off < strlen($msg); $off += $rate) {
    for ($i = 0; $i < 17; $i++) $s[$i] ^= unpack('P', substr($msg, $off + $i * 8, 8))[1];
    for ($round = 0; $round < 24; $round++) {
      $c = [];
      for ($x = 0; $x < 5; $x++) $c[$x] = $s[$x] ^ $s[$x + 5] ^ $s[$x + 10] ^ $s[$x + 15] ^ $s[$x + 20];
      for ($x = 0; $x < 5; $x++) {
        $d = $c[($x + 4) % 5] ^ $rotl($c[($x + 1) % 5], 1);
        for ($y = 0; $y < 25; $y += 5) $s[$y + $x] ^= $d;
      }
      $t = $s[1];
      for ($i = 0; $i < 24; $i++) { $j = $pil[$i]; $tmp = $s[$j]; $s[$j] = $rotl($t, $rot[$i]); $t = $tmp; }
      for ($y = 0; $y < 25; $y += 5) {
        $r = [$s[$y], $s[$y + 1], $s[$y + 2], $s[$y + 3], $s[$y + 4]];
        for ($x = 0; $x < 5; $x++) $s[$y + $x] = $r[$x] ^ ((~$r[($x + 1) % 5]) & $r[($x + 2) % 5]);
      }
      $s[0] ^= $rc[$round];
    }
  }
  $out = '';
  for ($i = 0; $i < 4; $i++) $out .= pack('P', $s[$i]);
  return $out;
}

function coffre_b58enc(string $bin): string {
  $alpha = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
  $digits = [0];
  for ($i = 0; $i < strlen($bin); $i++) {
    $carry = ord($bin[$i]);
    for ($j = 0; $j < count($digits); $j++) { $carry += $digits[$j] << 8; $digits[$j] = $carry % 58; $carry = intdiv($carry, 58); }
    while ($carry > 0) { $digits[] = $carry % 58; $carry = intdiv($carry, 58); }
  }
  $out = '';
  for ($i = 0; $i < strlen($bin) && $bin[$i] === "\0"; $i++) $out .= '1';
  for ($i = count($digits) - 1; $i >= 0; $i--) $out .= $alpha[$digits[$i]];
  return $out;
}

function coffre_b58dec(string $s): string {
  $alpha = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
  $bytes = [];
  for ($i = 0; $i < strlen($s); $i++) {
    $v = strpos($alpha, $s[$i]);
    if ($v === false) return '';
    $carry = $v;
    for ($j = 0; $j < count($bytes); $j++) { $carry += $bytes[$j] * 58; $bytes[$j] = $carry & 0xff; $carry >>= 8; }
    while ($carry > 0) { $bytes[] = $carry & 0xff; $carry >>= 8; }
  }
  for ($i = 0; $i < strlen($s) && $s[$i] === '1'; $i++) $bytes[] = 0;
  return implode('', array_map('chr', array_reverse($bytes)));
}

/** Adresse TRON (T…) → 21 octets (0x41 + 20), somme de contrôle vérifiée. '' si invalide. */
function coffre_addr_bin(string $a): string {
  if (!preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $a)) return '';
  $raw = coffre_b58dec($a);
  if (strlen($raw) !== 25 || $raw[0] !== "\x41") return '';
  if (substr(hash('sha256', hash('sha256', substr($raw, 0, 21), true), true), 0, 4) !== substr($raw, 21, 4)) return '';
  return substr($raw, 0, 21);
}

function coffre_addr_ok(string $a): bool { return coffre_addr_bin($a) !== ''; }

function coffre_addr_from_pub(string $x, string $y): string {
  $h = "\x41" . substr(coffre_keccak256(str_pad($x, 32, "\0", STR_PAD_LEFT) . str_pad($y, 32, "\0", STR_PAD_LEFT)), 12);
  return coffre_b58enc($h . substr(hash('sha256', hash('sha256', $h, true), true), 0, 4));
}

/** Soustraction de deux nombres de 32 octets (a ≥ b), gros-boutiste. */
function coffre_sub32(string $a, string $b): string {
  $out = ''; $borrow = 0;
  for ($i = 31; $i >= 0; $i--) {
    $v = ord($a[$i]) - ord($b[$i]) - $borrow;
    $borrow = $v < 0 ? 1 : 0;
    $out = chr(($v + 256) % 256) . $out;
  }
  return $out;
}

/** Signature d'une transaction TRON : signe sha256(raw_data) (= txID). Renvoie les 2 signatures possibles (v = 0 / 1). */
function coffre_sign(string $rawHex, string $txId, string $pem): array {
  $raw = hex2bin($rawHex);
  if ($raw === false || hash('sha256', $raw) !== strtolower($txId)) return [];
  if (!openssl_sign($raw, $der, $pem, OPENSSL_ALGO_SHA256)) return [];
  // DER : 30 len 02 lr r 02 ls s
  $p = 2; if (ord($der[1]) & 0x80) $p += ord($der[1]) & 0x7f;
  if (ord($der[$p]) !== 0x02) return [];
  $lr = ord($der[$p + 1]); $r = substr($der, $p + 2, $lr); $p += 2 + $lr;
  if (ord($der[$p]) !== 0x02) return [];
  $ls = ord($der[$p + 1]); $s = substr($der, $p + 2, $ls);
  $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT);
  $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
  $n = hex2bin(COFFRE_N);
  $half = hex2bin('7fffffffffffffffffffffffffffffff5d576e7357a4501ddfe92f46681b20a0');
  if (strcmp($s, $half) > 0) $s = coffre_sub32($n, $s); // « s bas » (norme)
  $rs = bin2hex($r . $s);
  return [$rs . '1b', $rs . '1c']; // v = 27 / 28 (comme TronWeb)
}

/* ===================== Stockage des clés (chiffrées) ===================== */

function coffre_dir(): string {
  $d = orolado_data_dir() . '/coffre';
  if (!is_dir($d)) { @mkdir($d, 0700, true); @file_put_contents($d . '/.htaccess', "Require all denied\nDeny from all\n"); }
  return $d;
}

function coffre_master(): string {
  orolado_load_env();
  $k = trim((string) (getenv('COFFRE_MASTER_KEY') ?: ($_ENV['COFFRE_MASTER_KEY'] ?? '')));
  if ($k === '') {
    // Première fois : clé maîtresse créée et rangée dans data/.env (jamais dans GitHub, jamais affichée).
    $lk = @fopen(coffre_dir() . '/master.lock', 'c');
    if ($lk) flock($lk, LOCK_EX);
    $envF = orolado_data_dir() . '/.env';
    foreach ((array) @file($envF, FILE_IGNORE_NEW_LINES) as $l) if (preg_match('/^COFFRE_MASTER_KEY=(.+)$/', (string) $l, $m)) $k = trim($m[1]);
    if ($k === '') {
      $k = base64_encode(random_bytes(32));
      @file_put_contents($envF, "COFFRE_MASTER_KEY=" . $k . "\n", FILE_APPEND | LOCK_EX);
      @chmod($envF, 0600);
    }
    putenv('COFFRE_MASTER_KEY=' . $k);
    $_ENV['COFFRE_MASTER_KEY'] = $k;
    if ($lk) { flock($lk, LOCK_UN); fclose($lk); }
  }
  $bin = base64_decode($k, true);
  if ($bin === false || strlen($bin) !== 32) throw new RuntimeException('Clé maîtresse du coffre invalide');
  return $bin;
}

function coffre_enc(string $plain): string {
  $iv = random_bytes(12); $tag = '';
  $ct = openssl_encrypt($plain, 'aes-256-gcm', coffre_master(), OPENSSL_RAW_DATA, $iv, $tag);
  return base64_encode($iv . $tag . $ct);
}

function coffre_dec(string $box): string {
  $b = base64_decode($box, true);
  if ($b === false || strlen($b) < 29) return '';
  $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', coffre_master(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
  return is_string($p) ? $p : '';
}

/** Nouvelle clé : ['addr' => T…, 'enc' => PEM chiffré]. */
function coffre_new_key(): array {
  $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1']);
  if (!$k) throw new RuntimeException('OpenSSL : création de clé impossible');
  $det = openssl_pkey_get_details($k);
  openssl_pkey_export($k, $pem);
  $addr = coffre_addr_from_pub((string) $det['ec']['x'], (string) $det['ec']['y']);
  // Contrôle : la clé chiffrée se relit et redonne la même adresse (sinon on n'utilise jamais cette adresse).
  $enc = coffre_enc($pem);
  $back = openssl_pkey_get_private(coffre_dec($enc));
  $d2 = $back ? openssl_pkey_get_details($back) : null;
  if (!$d2 || coffre_addr_from_pub((string) $d2['ec']['x'], (string) $d2['ec']['y']) !== $addr || !coffre_addr_ok($addr)) throw new RuntimeException('Contrôle de clé échoué');
  return ['addr' => $addr, 'enc' => $enc];
}

function coffre_json_rw(string $file, callable $fn) {
  $fp = @fopen($file, 'c+');
  if (!$fp) throw new RuntimeException('Écriture impossible : ' . basename($file));
  flock($fp, LOCK_EX);
  try {
    $raw = stream_get_contents($fp);
    $st = json_decode((string) $raw, true);
    if (!is_array($st)) $st = [];
    $before = $st;
    $ret = $fn($st);
    if ($st !== $before) { ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($st)); fflush($fp); }
    return $ret;
  } finally { flock($fp, LOCK_UN); fclose($fp); }
}

function coffre_json(string $file): array {
  $j = json_decode((string) @file_get_contents($file), true);
  return is_array($j) ? $j : [];
}

function coffre_index_file(): string { return coffre_dir() . '/index.json'; }
function coffre_user_file(string $uid): string { return coffre_dir() . '/w_' . sha1('coffre|' . $uid) . '.json'; }
// Propriétaire (2026-11-11) : « on retire OxaPay, tout va directement dans le coffre » → OxaPay arrêté par défaut
// (le bouton « Revenir à OxaPay » de l'admin enregistre oxapay_off = false et le fait revenir).
function coffre_cfg(): array { return coffre_json(coffre_dir() . '/cfg.json') + ['on' => false, 'min' => COFFRE_SWEEP_DEFAULT, 'oxapay_off' => true]; }
function coffre_cfg_set(array $patch): array { return coffre_json_rw(coffre_dir() . '/cfg.json', static function (&$st) use ($patch) { $st = array_merge($st, $patch); return $st; }); }

/** Adresse du coffre du propriétaire (destination du balayage) — son Trust Wallet. */
function coffre_dest(): string {
  orolado_load_env();
  $a = trim((string) (getenv('VAULT_TRON_ADDRESS') ?: ($_ENV['VAULT_TRON_ADDRESS'] ?? '')));
  return coffre_addr_ok($a) ? $a : '';
}

function coffre_ready(): bool {
  return coffre_dest() !== '' && function_exists('orolado_trongrid_key') && orolado_trongrid_key() !== '' && function_exists('openssl_pkey_new');
}

/** Actif pour ce joueur ? (allumé par le propriétaire, ou compte admin pour tester avant). */
function coffre_on_for(array $me): bool {
  if (!coffre_ready()) return false;
  if (!empty(coffre_cfg()['on']) || !empty(coffre_cfg()['oxapay_off'])) return true;
  $role = strtolower((string) ($me['role'] ?? ''));
  return in_array($role, ['admin', 'owner', 'superadmin'], true) || (string) ($me['id'] ?? '') === 'admin_master'
    || (function_exists('orolado_is_admin_user') && orolado_is_admin_user($me));
}

/** Adresse permanente du joueur (créée la 1re fois). */
function coffre_addr_for(string $uid): string {
  if ($uid === '') return '';
  $f = coffre_user_file($uid);
  $have = coffre_json($f);
  if (!empty($have['addr'])) return (string) $have['addr'];
  $addr = coffre_json_rw($f, static function (&$st) use ($uid) {
    if (!empty($st['addr'])) return (string) $st['addr'];
    $k = coffre_new_key();
    $st = ['uid' => $uid, 'addr' => $k['addr'], 'enc' => $k['enc'], 'at' => date('c')];
    return $k['addr'];
  });
  coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr, $uid) {
    if (!isset($st[$addr])) $st[$addr] = ['u' => $uid, 'at' => time(), 'open' => time(), 'seen' => 0, 'due' => 0, 'got' => 0];
  });
  return $addr;
}

function coffre_key_of(string $addr): string {
  $ix = coffre_json(coffre_index_file());
  if ($addr === coffre_gas()['addr']) return coffre_dec((string) coffre_gas()['enc']);
  $uid = (string) ($ix[$addr]['u'] ?? '');
  if ($uid === '') return '';
  $w = coffre_json(coffre_user_file($uid));
  return ((string) ($w['addr'] ?? '') === $addr) ? coffre_dec((string) ($w['enc'] ?? '')) : '';
}

/** Réservoir TRX (paye les frais du réseau pour les balayages). */
function coffre_gas(): array {
  $f = coffre_dir() . '/gas.json';
  $g = coffre_json($f);
  if (!empty($g['addr'])) return $g;
  return coffre_json_rw($f, static function (&$st) {
    if (empty($st['addr'])) { $k = coffre_new_key(); $st = ['addr' => $k['addr'], 'enc' => $k['enc'], 'at' => date('c')]; }
    return $st;
  });
}

/* ===================== TronGrid ===================== */

function coffre_tg(string $path, ?array $body = null): ?array {
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_TG_API']) && is_callable($GLOBALS['OROLADO_FAKE_TG_API'])) return ($GLOBALS['OROLADO_FAKE_TG_API'])($path, $body);
  $key = orolado_trongrid_key();
  if (!function_exists('curl_init')) return null;
  $ch = curl_init('https://api.trongrid.io' . $path);
  $h = ['Accept: application/json', 'Content-Type: application/json'];
  if ($key !== '') $h[] = 'TRON-PRO-API-KEY: ' . $key;
  $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => $h];
  if ($body !== null) { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = json_encode($body); }
  curl_setopt_array($ch, $o);
  $raw = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($code !== 200 || !is_string($raw)) return null;
  $j = json_decode($raw, true);
  return is_array($j) ? $j : null;
}

/** Soldes réels : ['trx' => TRX, 'usdt' => USDT, 'active' => compte activé ?] ou null (réseau). */
function coffre_balances(string $addr): ?array {
  $r = coffre_tg('/v1/accounts/' . $addr);
  if (!is_array($r) || empty($r['success'])) return null;
  $a = $r['data'][0] ?? null;
  // 2026-11-11 (1er vrai test) : une adresse qui n'a reçu QUE des USDT n'est pas « activée » sur TRON → la liste des
  // comptes la renvoie VIDE alors qu'elle a bien les USDT. Le solde USDT est donc toujours lu directement dans le
  // contrat USDT (balanceOf), qui marche pour toutes les adresses.
  $usdt = coffre_usdt_balance($addr);
  if ($usdt === null) return null;
  if (!is_array($a)) return ['trx' => 0.0, 'usdt' => $usdt, 'active' => false];
  return ['trx' => (float) ($a['balance'] ?? 0) / 1e6, 'usdt' => $usdt, 'active' => true];
}

/** Solde USDT d'une adresse, lu dans le contrat USDT lui-même (null si le réseau ne répond pas). */
function coffre_usdt_balance(string $addr): ?float {
  $bin = coffre_addr_bin($addr);
  if ($bin === '') return null;
  $r = coffre_tg('/wallet/triggerconstantcontract', ['owner_address' => $addr, 'contract_address' => OROLADO_USDT_TRC20,
    'function_selector' => 'balanceOf(address)', 'parameter' => str_pad(bin2hex(substr($bin, 1)), 64, '0', STR_PAD_LEFT), 'visible' => true]);
  $hex = (string) ($r['constant_result'][0] ?? '');
  if (!is_array($r) || $hex === '' || !ctype_xdigit($hex)) return null;
  $v = 0.0;
  foreach (str_split(ltrim($hex, '0') ?: '0') as $c) $v = $v * 16 + hexdec($c);
  return $v / 1e6;
}

/** Signe et diffuse une transaction préparée par TronGrid. */
function coffre_broadcast(array $tx, string $pem): array {
  $sigs = coffre_sign((string) ($tx['raw_data_hex'] ?? ''), (string) ($tx['txID'] ?? ''), $pem);
  if (!$sigs) return ['ok' => false, 'why' => 'signature'];
  $last = null;
  foreach ($sigs as $sig) {
    $t = $tx; $t['signature'] = [$sig];
    $r = coffre_tg('/wallet/broadcasttransaction', $t);
    $last = $r;
    if (is_array($r) && !empty($r['result'])) return ['ok' => true, 'txid' => (string) $tx['txID']];
    if (strtoupper((string) ($r['code'] ?? '')) !== 'SIGERROR') break; // mauvaise parité de signature → on essaie l'autre
  }
  $msg = (string) ($last['message'] ?? '');
  $dec = @hex2bin($msg);
  return ['ok' => false, 'why' => (string) ($last['code'] ?? 'réseau') . ' ' . substr(($dec !== false && $dec !== '' ? $dec : $msg), 0, 120)];
}

function coffre_send_trx(string $from, string $to, int $sun): array {
  $pem = coffre_key_of($from);
  if ($pem === '') return ['ok' => false, 'why' => 'clé'];
  $tx = coffre_tg('/wallet/createtransaction', ['owner_address' => $from, 'to_address' => $to, 'amount' => $sun, 'visible' => true]);
  if (!is_array($tx) || empty($tx['txID'])) return ['ok' => false, 'why' => 'création ' . substr(json_encode($tx), 0, 120)];
  return coffre_broadcast($tx, $pem);
}

function coffre_usdt_param(string $to, int $units): string {
  $bin = coffre_addr_bin($to);
  return str_pad(bin2hex(substr($bin, 1)), 64, '0', STR_PAD_LEFT) . str_pad(dechex($units), 64, '0', STR_PAD_LEFT);
}

/** Énergie nécessaire pour envoyer les USDT (estimation du réseau), en « sun » de TRX à prévoir. */
function coffre_usdt_cost_sun(string $from, string $to, int $units): int {
  $r = coffre_tg('/wallet/triggerconstantcontract', ['owner_address' => $from, 'contract_address' => OROLADO_USDT_TRC20,
    'function_selector' => 'transfer(address,uint256)', 'parameter' => coffre_usdt_param($to, $units), 'visible' => true]);
  $energy = (int) ($r['energy_used'] ?? 0);
  // 2026-11-11 (vérifié sur le vrai réseau) : une estimation « REVERT » (ex. adresse pas encore approvisionnée) donne
  // ~8 600 au lieu de 65 000-130 000 → l'envoi échouerait et brûlerait des TRX. Plancher de sécurité : jamais moins
  // que le coût réel d'un transfert USDT ; en cas de doute, le maximum (135 000). Le surplus de TRX reste sur l'adresse.
  $msg = strtolower((string) (@hex2bin((string) ($r['result']['message'] ?? '')) ?: ($r['result']['message'] ?? '')));
  if ($energy <= 0 || str_contains($msg, 'revert') || empty($r['result']['result'])) $energy = 135000;
  $energy = max($energy, 66000);
  $fee = 100;
  $p = coffre_tg('/wallet/getchainparameters');
  foreach ((array) ($p['chainParameter'] ?? []) as $c) if (($c['key'] ?? '') === 'getEnergyFee') $fee = max(1, (int) ($c['value'] ?? 100));
  return (int) ceil($energy * $fee * 1.15) + 1_000_000; // +15 % et 1 TRX de marge (bande passante)
}

function coffre_send_usdt(string $from, string $to, int $units, int $feeLimitSun): array {
  $pem = coffre_key_of($from);
  if ($pem === '') return ['ok' => false, 'why' => 'clé'];
  $r = coffre_tg('/wallet/triggersmartcontract', ['owner_address' => $from, 'contract_address' => OROLADO_USDT_TRC20,
    'function_selector' => 'transfer(address,uint256)', 'parameter' => coffre_usdt_param($to, $units), 'fee_limit' => $feeLimitSun, 'call_value' => 0, 'visible' => true]);
  $tx = $r['transaction'] ?? null;
  if (!is_array($tx) || empty($tx['txID']) || empty($r['result']['result'])) return ['ok' => false, 'why' => 'création ' . substr(json_encode($r), 0, 120)];
  return coffre_broadcast($tx, $pem);
}

/* ===================== Dépôts : adresse, détection, crédit ===================== */

/* 2026-12-15 (propriétaire) : DÉPÔT CRYPTO MINIMUM 5 $ (OROLADO_DEP_MIN). Un envoi plus petit n'est JAMAIS perdu : il est gardé
 * (data/coffre/small/<joueur>.json) et crédité, avec les envois gardés, dès que le total du joueur atteint 5 $.
 * Un envoi gardé n'est noté qu'une fois (son numéro), même si la blockchain le remontre à chaque ronde. */
function coffre_small_min(): float { return 0.0; } // 2026-12-15 soir (propriétaire) : retour au système d'avant, tout montant crypto reçu est crédité (rien n'est plus gardé ; un reste déjà gardé part avec le prochain envoi)
function coffre_small_file(string $uid): string { $d = coffre_dir() . '/small'; if (!is_dir($d)) @mkdir($d, 0700, true); return $d . '/' . hash('sha256', 'sm|' . $uid) . '.json'; }
/** Somme gardée (pas encore créditée) pour l'écran du joueur. */
function coffre_small_sum(string $uid): float { $s = coffre_json(coffre_small_file($uid)); $t = 0.0; foreach (($s['held'] ?? []) as $h) $t += (float) ($h['usd'] ?? 0); return round($t, 2); }
/** Décision pour un envoi : ['dup'=>true] déjà vu ; ['hold'=>true] gardé ; sinon ['usd'=>total à créditer, 'cids'=>envois gardés inclus]. */
function coffre_small_plan(string $uid, string $cid, float $usd): array {
  $out = ['usd' => $usd, 'cids' => []];
  coffre_json_rw(coffre_small_file($uid), static function (&$st) use ($cid, $usd, &$out) {
    $held = $st['held'] ?? []; $done = $st['done'] ?? [];
    if (isset($held[$cid]) || in_array($cid, $done, true)) { $out = ['dup' => true]; return; }
    $sum = 0.0; foreach ($held as $h) $sum += (float) ($h['usd'] ?? 0);
    if ($usd + $sum + 0.0001 < coffre_small_min()) { $held[$cid] = ['usd' => $usd, 'at' => time()]; $st['held'] = $held; $out = ['hold' => true, 'sum' => round($usd + $sum, 2)]; return; }
    $out = ['usd' => round($usd + $sum, 2), 'cids' => array_keys($held)];
  });
  return $out;
}
/** Après un crédit réussi : les envois gardés sont comptés (jamais recrédités). */
function coffre_small_done(string $uid, array $cids, string $cur): void {
  coffre_json_rw(coffre_small_file($uid), static function (&$st) use ($cids, $cur) {
    foreach ($cids as $c) unset($st['held'][$c]);
    $st['done'] = array_slice(array_values(array_unique(array_merge($st['done'] ?? [], $cids, [$cur]))), -500);
  });
}

function coffre_parent_id(string $uid): string { return 'own_' . preg_replace('/[^a-zA-Z0-9]/', '', $uid) . '_tron'; }

/** Écran de dépôt : l'adresse permanente du joueur (même forme de réponse que les adresses OxaPay). */
function coffre_invoice(array $me, float $amount): array {
  $uid = (string) ($me['id'] ?? '');
  try { $addr = coffre_addr_for($uid); } catch (Throwable $e) { orolado_health_event('Dépôts', 'Coffre : adresse impossible à créer (' . $e->getMessage() . ').', 'error'); return ['ok' => false, 'server' => true, 'reason' => 'Réessayez dans un instant', 'code' => 'coffre']; }
  $pid = coffre_parent_id($uid);
  $now = microtime(true);
  with_db_lock(function ($box) use ($pid, $uid, $addr, $now) {
    foreach (($box->db['deposits'] ?? []) as $i => $d) {
      if (is_array($d) && (string) ($d['id'] ?? '') === $pid) { $box->db['deposits'][$i]['openedAt'] = $now; $box->db['deposits'][$i]['address'] = $addr; return ['ok' => true]; }
    }
    $box->db['deposits'][] = ['id' => $pid, 'ref' => $pid, 'userId' => $uid, 'operator' => 'coffre', 'kind' => 'own', 'fam' => 'tron',
      'network' => 'TRC20', 'coin' => 'usdt_trc20', 'status' => 'STATIC', 'amount' => 0, 'currency' => 'USD', 'address' => $addr, 'openedAt' => $now, 'at' => date('c')];
    return ['ok' => true];
  });
  coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr) { if (isset($st[$addr])) $st[$addr]['open'] = time(); });
  $min = function_exists('orolado_oxapay_min_usd') ? orolado_oxapay_min_usd('usdt_trc20') : 5.0;
  return ['ok' => true, 'server' => true, 'orderId' => $pid, 'trackId' => '', 'address' => $addr, 'amount' => orolado_money($amount), 'payAmount' => orolado_money($amount),
    'payCurrency' => 'USDT', 'network' => 'TRC20', 'coin' => 'usdt_trc20', 'qr' => '', 'expiredAt' => 0, 'memo' => '', 'reused' => true, 'static' => true, 'minUsd' => $min, 'own' => true];
}

/** Crédite un envoi reçu sur l'adresse d'un joueur (un envoi = un numéro unique, jamais deux fois). */
function coffre_credit(string $uid, string $addr, array $tx): array {
  $h = strtolower((string) ($tx['tx_hash'] ?? ''));
  $usd = orolado_money($tx['amount'] ?? 0);
  if (!preg_match('/^[0-9a-f]{64}$/', $h) || $usd + 0.0001 < COFFRE_MIN_CREDIT) return ['ok' => false, 'code' => 'small'];
  $lk = @fopen(coffre_dir() . '/credit.lock', 'c');
  if ($lk) flock($lk, LOCK_EX);
  try {
    if (orolado_txid_already_used(load_db(orolado_data_file()), $h)) return ['ok' => true, 'duplicate' => true];
    $pid = coffre_parent_id($uid);
    $cid = $pid . '_x' . substr(sha1($h), 0, 12);
    $plan = coffre_small_plan($uid, $cid, $usd);
    if (!empty($plan['dup'])) return ['ok' => true, 'duplicate' => true];
    if (!empty($plan['hold'])) { coffre_log('petit_garde', ['uid' => $uid, 'usd' => $usd, 'total' => $plan['sum']]); return ['ok' => true, 'duplicate' => true, 'held' => true]; }
    $usd = (float) $plan['usd'];
    orolado_deposit_append_locked(['id' => $cid, 'ref' => $cid, 'parentId' => $pid, 'userId' => $uid, 'operator' => 'coffre', 'kind' => 'own',
      'network' => 'TRC20', 'coin' => 'usdt_trc20', 'status' => 'PENDING', 'amount' => $usd, 'currency' => 'USD', 'txid' => $h, 'txids' => [$h],
      'from' => (string) ($tx['from'] ?? ''), 'address' => $addr, 'at' => date('c')]);
    if (function_exists('supabase_insert_deposit')) {
      try { supabase_insert_deposit(['id' => $cid, 'user_id' => orolado_balance_uuid(load_db(orolado_data_file()), $uid), 'amount' => $usd, 'status' => 'PENDING', 'reference' => $cid, 'operator' => 'coffre']); } catch (Throwable $e) { /* le crédit n'en dépend pas */ }
    }
    $paid = credit_paid_deposit(['ref' => $cid, 'amount' => $usd, 'extId' => $h, 'paid' => true, 'creditReceived' => true, 'allowSmall' => true, 'operator' => 'coffre']);
    if (!empty($paid['ok'])) coffre_small_done($uid, $plan['cids'] ?? [], $cid);
    if (!empty($paid['ok']) && empty($paid['duplicate'])) {
      coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr, $usd) { if (isset($st[$addr])) { $st[$addr]['due'] = $st[$addr]['due'] ?: time(); $st[$addr]['got'] = round((float) ($st[$addr]['got'] ?? 0) + $usd, 6); $st[$addr]['bal'] = round((float) ($st[$addr]['bal'] ?? 0) + $usd, 6); } });
      try { $vt = orolado_crypto_vault(load_db(orolado_data_file()), $uid); supabase_sync_real_min($uid, $vt['real'] ?? 0); } catch (Throwable $e) { /* ignore */ }
      orolado_oxapay_log('coffre_credit', ['uid' => $uid, 'amount' => $usd, 'tx' => substr($h, 0, 16)]);
      if ($usd >= 500) orolado_health_event('Dépôts', '🏦 Gros dépôt reçu sur le coffre : ' . $usd . ' $ (joueur ' . $uid . '). Il partira vers ton Trust Wallet au prochain balayage.', 'info');
    }
    return ['ok' => !empty($paid['ok']), 'duplicate' => !empty($paid['duplicate']), 'amount' => $usd, 'id' => $cid, 'code' => (string) ($paid['reason'] ?? '')];
  } finally { if ($lk) { flock($lk, LOCK_UN); fclose($lk); } }
}

/** Regarde une adresse sur la blockchain et crédite les envois nouveaux. */
function coffre_scan_addr(string $addr, string $uid, int $sinceTs): int {
  $txs = orolado_trongrid_usdt_in($addr, max(0, $sinceTs - 3600) * 1000);
  coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr) { if (isset($st[$addr])) $st[$addr]['seen'] = time(); });
  if (!$txs) return 0;
  $n = 0;
  foreach ($txs as $tx) {
    if (orolado_txid_already_used(load_db(orolado_data_file()), strtolower($tx['tx_hash']))) continue;
    $r = coffre_credit($uid, $addr, $tx);
    if (!empty($r['ok']) && empty($r['duplicate'])) $n++;
  }
  return $n;
}

/**
 * Ronde : on regarde d'abord les adresses dont l'écran de dépôt vient d'être ouvert.
 * Ouvert < 2 h : toutes les 30 s · < 2 jours : 5 min · < 30 jours : 1 h · sinon : 1 fois par jour.
 */
function coffre_scan(int $max = 25, float $budget = 8.0): int {
  if (!coffre_ready()) return 0;
  $lk = @fopen(coffre_dir() . '/scan.lock', 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return 0; }
  $n = 0;
  try {
    $now = time(); $t0 = microtime(true);
    $cand = [];
    foreach (coffre_json(coffre_index_file()) as $addr => $e) {
      $age = $now - (int) ($e['open'] ?? 0);
      $every = $age < 7200 ? 30 : ($age < 172800 ? 300 : ($age < 2592000 ? 3600 : 86400));
      $late = $now - (int) ($e['seen'] ?? 0) - $every;
      if ($late >= 0) $cand[] = [$late / $every, (string) $addr, $e];
    }
    usort($cand, static fn($a, $b) => $b[0] <=> $a[0]);
    foreach ($cand as $i => $c) {
      if ($i >= $max || microtime(true) - $t0 > $budget) break;
      $n += coffre_scan_addr($c[1], (string) $c[2]['u'], (int) ($c[2]['at'] ?? 0));
    }
  } finally { flock($lk, LOCK_UN); fclose($lk); }
  return $n;
}

/** État pour l'écran du joueur (son téléphone demande toutes les 6 s). */
function coffre_status(array $dep, string $uid): array {
  $pid = (string) ($dep['id'] ?? '');
  $opened = (float) ($dep['openedAt'] ?? 0);
  $sum = function () use ($pid, $opened): float {
    $s = 0.0;
    foreach ((load_db(orolado_data_file())['deposits'] ?? []) as $c) {
      if (!is_array($c) || (string) ($c['parentId'] ?? '') !== $pid) continue;
      if (!in_array(strtoupper((string) ($c['status'] ?? '')), ['COMPLETED', 'PAID'], true)) continue;
      $ts = isset($c['paidTs']) ? (float) $c['paidTs'] : (float) (strtotime((string) ($c['paidAt'] ?? $c['at'] ?? '')) ?: 0);
      if ($ts + 5 < $opened) continue;
      $s += (float) ($c['amount'] ?? 0);
    }
    return orolado_money($s);
  };
  $got = $sum();
  $addr = (string) ($dep['address'] ?? '');
  if ($got <= 0 && $addr !== '' && orolado_rate_ok('coffre_st', $uid, 1, 15)) {
    $e = coffre_json(coffre_index_file())[$addr] ?? null;
    if ($e) { coffre_scan_addr($addr, $uid, (int) ($e['at'] ?? 0)); $got = $sum(); }
  }
  if ($got > 0) return ['ok' => true, 'paid' => true, 'success' => true, 'amount' => $got, 'vault' => orolado_crypto_vault(load_db(orolado_data_file()), $uid)];
  return ['ok' => true, 'pending' => true];
}

/* ===================== Balayage vers le coffre du propriétaire ===================== */

function coffre_log(string $kind, array $row): void {
  @file_put_contents(coffre_dir() . '/journal.log', json_encode(['t' => date('c'), 'k' => $kind] + $row, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
}

function coffre_journal(int $n = 40): array {
  $lines = @file(coffre_dir() . '/journal.log', FILE_IGNORE_NEW_LINES) ?: [];
  $out = [];
  foreach (array_reverse(array_slice($lines, -400)) as $l) { $j = json_decode($l, true); if (is_array($j)) $out[] = $j; if (count($out) >= $n) break; }
  return $out;
}

/**
 * 2026-11-20 (propriétaire) : journal pour l'écran — les anciennes alertes « Réservoir vide » répétées (une toutes les
 * 2 min avant ce correctif) sont regroupées en UNE ligne par réseau (la plus récente, avec « ×N »).
 */
function coffre_journal_view(int $n = 30): array {
  $out = []; $seen = [];
  foreach (coffre_journal(400) as $j) {
    if (($j['k'] ?? '') === 'reservoir_vide') {
      $key = (string) ($j['net'] ?? 'tron');
      if (isset($seen[$key])) { $out[$seen[$key]]['x'] = (int) ($out[$seen[$key]]['x'] ?? 1) + 1; continue; }
      $seen[$key] = count($out);
    }
    if (count($out) < $n) $out[] = $j;
  }
  return $out;
}

/** Nombre écrit en entier, sans « 7.0E-6 » : au plus $maxDec décimales, zéros inutiles retirés (point décimal). */
function coffre_num(float $v, int $maxDec = 8): string {
  $s = number_format($v, max(0, $maxDec), '.', '');
  if (str_contains($s, '.')) $s = rtrim(rtrim($s, '0'), '.');
  return ($s === '' || $s === '-0') ? '0' : $s;
}

/** Nombre à la française (1 234,56) : $minDec à $maxDec décimales, jamais d'écriture scientifique. */
function coffre_fr(float $v, int $maxDec = 8, int $minDec = 0): string {
  $s = number_format($v, max($minDec, $maxDec), ',', "\u{202F}");
  if ($maxDec > $minDec && str_contains($s, ',')) {
    [$i, $d] = explode(',', $s, 2);
    $d = rtrim($d, '0');
    if (strlen($d) < $minDec) $d = str_pad($d, $minDec, '0');
    $s = $d === '' ? $i : $i . ',' . $d;
  }
  return $s;
}

/** Arrondi VERS LE HAUT à 2 chiffres significatifs (0,00000613 → 0,0000062) : un montant à recharger lisible. */
function coffre_ceil_sig(float $v, int $sig = 2): float {
  if ($v <= 0) return 0.0;
  $f = 10 ** ($sig - 1 - (int) floor(log10($v)));
  return ceil($v * $f - 1e-9) / $f;
}

/* ===================== Réservoir vide : UNE alerte, pas d'essai toutes les 2 min ===================== */
// 2026-11-20 (propriétaire : des dizaines de lignes « ⚠️ Réservoir vide » identiques) : quand l'essence manque sur un
// réseau, on le note UNE fois (journal + alerte en haut de la page du coffre) ; l'adresse n'est réessayée que si le solde
// du réservoir a changé (rechargé) ou au bout de 3 h. Le bouton « Envoyer maintenant » réessaie toujours (sans doublon).
const COFFRE_GAS_RETRY = 10800;

function coffre_gas_wait_file(): string { return coffre_dir() . '/gas_wait.json'; }
function coffre_gas_wait_all(): array { return coffre_json(coffre_gas_wait_file()); }

/** Le réservoir de ce réseau est-il toujours dans le même état que lors du dernier échec (et moins de 3 h) ? */
function coffre_gas_wait_active(string $net, ?float $balNow): bool {
  $w = coffre_gas_wait_all()[$net] ?? null;
  if (!is_array($w) || time() - (int) ($w['last'] ?? 0) >= COFFRE_GAS_RETRY) return false;
  if ($balNow === null) return true; // réseau muet : on ne réessaie pas à l'aveugle
  if (!isset($w['bal'])) return false; // solde inconnu la dernière fois : on réessaie
  return abs($balNow - (float) $w['bal']) < 1e-12; // solde changé (rechargé) → on réessaie tout de suite
}

/** Note l'échec (adresse en attente d'essence). Retour : true si c'est une NOUVELLE alerte (à écrire au journal). */
function coffre_gas_wait_set(string $net, array $info, string $addr): bool {
  return (bool) coffre_json_rw(coffre_gas_wait_file(), static function (&$st) use ($net, $info, $addr) {
    $new = empty($st[$net]);
    $st[$net] = array_merge(is_array($st[$net] ?? null) ? $st[$net] : ['since' => time(), 'addrs' => []], $info, ['last' => time()]);
    $st[$net]['addrs'][$addr] = time();
    return $new;
  });
}

function coffre_gas_wait_clear(string $net): void {
  coffre_json_rw(coffre_gas_wait_file(), static function (&$st) use ($net) { unset($st[$net]); });
}

/** Montant conseillé pour recharger un réservoir (de quoi faire beaucoup d'envois). */
function coffre_gas_advice(string $net, string $coin): string {
  $a = ['tron' => '200 TRX', 'evm:bsc' => '0,01 BNB', 'evm:polygon' => '2 POL', 'evm:eth' => '0,005 ETH', 'evm:base' => '0,002 ETH', 'evm:arb' => '0,002 ETH', 'evm:op' => '0,002 ETH', 'evm:avax' => '0,1 AVAX'];
  return $a[$net] ?? ('un peu de ' . $coin);
}

/**
 * Alertes à montrer en haut de la page du coffre : une par réseau dont le réservoir manque d'essence.
 * $balNow : solde actuel du réservoir par réseau (null = inconnu). Rechargé assez → l'alerte disparaît.
 */
function coffre_gas_alerts(array $balNow): array {
  $out = [];
  foreach (coffre_gas_wait_all() as $net => $w) {
    if (!is_array($w)) continue;
    $need = (float) ($w['need'] ?? 0); $cur = $balNow[$net] ?? null;
    if ($cur !== null && $cur + 1e-12 >= $need) continue; // rechargé : l'envoi repart tout seul au prochain passage
    $miss = coffre_ceil_sig(max(0.0, $need - ($cur ?? (float) ($w['bal'] ?? 0))));
    $coin = (string) ($w['coin'] ?? ''); $name = (string) ($w['name'] ?? $net); $addr = (string) ($w['gas'] ?? '');
    $out[] = ['net' => $net, 'coin' => $coin, 'name' => $name, 'addr' => $addr, 'miss' => coffre_num($miss, 12), 'since' => date('c', (int) ($w['since'] ?? time())), 'n' => count((array) ($w['addrs'] ?? [])),
      'txt' => '⚠️ Recharge au moins ' . coffre_fr($miss, 12) . ' ' . $coin . ' sur le réservoir ' . $name . ' pour pouvoir envoyer vers ton Trust Wallet (conseillé : ' . coffre_gas_advice((string) $net, $coin) . ').'];
  }
  return $out;
}

/**
 * Totaux DÉJÀ ENVOYÉS vers le Trust Wallet, relus dans tout le journal (envois réussis seulement) :
 *  - TRON : balayages vers le Trust Wallet (pas ceux vers la caisse), surplus caisse → Trust Wallet, envois libres vers lui ;
 *  - Ethereum… : balayages acceptés, moins ceux que le réseau a ensuite refusés (« confirmé » en échec) ;
 *  - Bitcoin… : lignes « balaye » (écrites seulement après un envoi accepté).
 */
function coffre_sent_totals(): array {
  $out = ['tron' => 0.0, 'evm' => [], 'utxo' => []];
  $fp = @fopen(coffre_dir() . '/journal.log', 'r');
  if (!$fp) return $out;
  $caisse = (string) (coffre_json(coffre_dir() . '/gas.json')['addr'] ?? ''); $trust = coffre_dest();
  $evm = []; $failed = [];
  while (($l = fgets($fp)) !== false) {
    $j = json_decode($l, true);
    if (!is_array($j)) continue;
    $k = (string) ($j['k'] ?? ''); $net = (string) ($j['net'] ?? '');
    if ($k === 'balayage' && $net === '') { if (!empty($j['ok']) && (string) ($j['to'] ?? '') !== $caisse) $out['tron'] += (float) ($j['usdt'] ?? 0); }
    elseif ($k === 'surplus_trust' && !empty($j['ok'])) $out['tron'] += (float) ($j['usdt'] ?? 0);
    elseif ($k === 'envoi_libre' && !empty($j['ok']) && $trust !== '' && (string) ($j['to'] ?? '') === $trust) $out['tron'] += (float) ($j['usdt'] ?? 0);
    elseif ($k === 'balayage' && !empty($j['ok'])) $evm[] = [$net, strtoupper((string) ($j['sym'] ?? 'USDT')), (float) ($j['usdt'] ?? 0), strtolower((string) ($j['tx'] ?? ''))];
    elseif ($k === 'confirme' && $net !== '' && empty($j['ok'])) $failed[strtolower((string) ($j['tx'] ?? ''))] = true;
    elseif ($k === 'balaye' && $net !== '') {
      $out['utxo'][$net]['units'] = ($out['utxo'][$net]['units'] ?? 0) + (float) ($j['units'] ?? 0);
      $out['utxo'][$net]['usd'] = ($out['utxo'][$net]['usd'] ?? 0) + (float) ($j['usd'] ?? 0);
    }
  }
  fclose($fp);
  foreach ($evm as [$net, $sym, $units, $tx]) if ($tx === '' || empty($failed[$tx])) $out['evm'][$sym . '|' . $net] = ($out['evm'][$sym . '|' . $net] ?? 0) + $units;
  return $out;
}

/**
 * Envoie l'argent des adresses des joueurs vers le coffre (Trust Wallet du propriétaire).
 * Étape 1 : si l'adresse n'a pas assez de TRX pour les frais, le réservoir lui en envoie juste assez.
 * Étape 2 (ronde suivante, quand le TRX est arrivé) : tout l'USDT part vers le coffre.
 */
function coffre_sweep(bool $force = false, int $max = 3): array {
  $dest = coffre_dest();
  // 2026-11-11 (propriétaire : « une caisse pour payer les retraits tout seul, comme les grands sites ») : caisse allumée →
  // les dépôts vont d'abord dans la caisse du site (le réservoir) ; le surplus au-dessus du plafond part vers le Trust Wallet.
  $trust = $dest; $directMin = (float) (coffre_cfg()['direct_min'] ?? 0);
  if (!empty(coffre_cfg()['caisse_on']) && coffre_ready()) { $g = coffre_gas(); if (!empty($g['addr'])) $dest = (string) $g['addr']; }
  if (!coffre_ready()) return ['ok' => false, 'why' => 'pas prêt'];
  $lk = @fopen(coffre_dir() . '/sweep.lock', 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return ['ok' => false, 'why' => 'déjà en cours']; }
  $done = [];
  try {
    $cfg = coffre_cfg();
    $min = max(1.0, (float) ($cfg['min'] ?? COFFRE_SWEEP_DEFAULT));
    $gas = coffre_gas();
    $now = time();
    $ix = coffre_json(coffre_index_file());
    // Bouton « Envoyer maintenant » : TOUTES les adresses qui ont reçu quelque chose (même marquées « vides » par erreur).
    $due = array_filter($ix, static fn($e) => (int) ($e['due'] ?? 0) > 0 || ($force && (float) ($e['got'] ?? 0) > 0));
    foreach ($due as $ad => $e) if ((int) ($e['due'] ?? 0) <= 0) $due[$ad]['due'] = 1;
    uasort($due, static fn($a, $b) => ((int) $a['due']) <=> ((int) $b['due']));
    $k = 0;
    // Réservoir déjà vu vide pour ces adresses : pas de nouvel essai tant que son solde n'a pas changé (ou 3 h).
    $waitAddrs = (array) (coffre_gas_wait_all()['tron']['addrs'] ?? []);
    $gasTrx = false; // solde du réservoir, lu au plus une fois par passage
    $readGas = static function () use (&$gasTrx, $gas) { if ($gasTrx === false) { $b = coffre_balances((string) $gas['addr']); $gasTrx = $b ? (float) $b['trx'] : null; } return $gasTrx; };
    foreach ($due as $addr => $e) {
      if ($k >= $max) break;
      if (!$force && $now - (int) ($e['tried'] ?? 0) < 90) continue;
      if (!$force && isset($waitAddrs[$addr]) && coffre_gas_wait_active('tron', $readGas())) continue;
      $bal = coffre_balances((string) $addr);
      if ($bal === null) continue;
      coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr, $now, $bal) { if (isset($st[$addr])) { $st[$addr]['tried'] = $now; $st[$addr]['bal'] = $bal['usdt']; } });
      if ($bal['usdt'] < 0.5) { // déjà vide (balayé) : plus rien à faire
        coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr) { if (isset($st[$addr])) $st[$addr]['due'] = 0; });
        continue;
      }
      // Petit montant : on attend d'avoir le minimum (frais), sauf s'il dort depuis 24 h.
      if (!$force && $bal['usdt'] < $min && $now - (int) $e['due'] < 86400) continue;
      $k++;
      $units = (int) floor($bal['usdt'] * 1e6 + 0.5);
      // Gros montant (≥ « directement chez moi à partir de ») : directement vers le Trust Wallet, pas dans la caisse.
      $to = ($directMin > 0 && $bal['usdt'] >= $directMin) ? $trust : $dest;
      $need = coffre_usdt_cost_sun((string) $addr, $to, $units);
      $have = (int) round($bal['trx'] * 1e6);
      if ($have < $need) {
        $send = $need - $have + 300_000;
        $gb = coffre_balances((string) $gas['addr']);
        $gasTrx = $gb ? (float) $gb['trx'] : null;
        if (!$gb || $gb['trx'] * 1e6 < $send + 1_200_000) {
          $needTrx = ($send + 1_200_000) / 1e6;
          // Une seule ligne au journal par épisode (plus une toutes les 2 min) ; l'alerte reste en haut du coffre.
          if (coffre_gas_wait_set('tron', ['coin' => 'TRX', 'name' => 'TRON', 'gas' => (string) $gas['addr'], 'bal' => $gasTrx, 'need' => $needTrx], (string) $addr)) {
            coffre_log('reservoir_vide', ['net' => 'tron', 'coin' => 'TRX', 'addr' => $addr, 'need' => coffre_num(coffre_ceil_sig(max(0.0, $needTrx - (float) ($gasTrx ?? 0))), 8)]);
            if (orolado_rate_ok('coffre_gas_warn', 'x', 1, 3600)) orolado_health_event('Dépôts', '🏦 Réservoir TRX presque vide : ' . (int) (($gb['trx'] ?? 0)) . ' TRX. Envoie des TRX à ' . $gas['addr'] . ' (admin → 🏦 Coffre) pour que l’argent des joueurs parte vers ton Trust Wallet. Les dépôts des joueurs, eux, sont crédités normalement.', 'warn');
          }
          break;
        }
        $r = coffre_send_trx((string) $gas['addr'], (string) $addr, $send);
        if ($r['ok']) coffre_gas_wait_clear('tron'); // réservoir rechargé : l'alerte disparaît
        coffre_log('frais', ['addr' => $addr, 'trx' => round($send / 1e6, 2), 'ok' => $r['ok'], 'tx' => $r['txid'] ?? '', 'why' => $r['why'] ?? '']);
        $done[] = ['addr' => $addr, 'step' => 'frais', 'ok' => $r['ok'], 'why' => $r['why'] ?? ''];
        if (!$force || !$r['ok']) continue; // ronde automatique : l'USDT part au passage suivant, une fois le TRX arrivé
        // Bouton « Envoyer maintenant » : on attend que l'essence arrive (un bloc TRON ≈ 3 s), puis on envoie tout de suite.
        $arrived = false;
        for ($w = 0; $w < 8; $w++) {
          if (!(PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_TG_API']))) sleep(3);
          $nb = coffre_balances((string) $addr);
          if ($nb && $nb['trx'] * 1e6 >= $need) { $arrived = true; break; }
        }
        if (!$arrived) continue;
      }
      $r = coffre_send_usdt((string) $addr, $to, $units, $need);
      coffre_log('balayage', ['addr' => $addr, 'usdt' => $units / 1e6, 'to' => $to, 'ok' => $r['ok'], 'tx' => $r['txid'] ?? '', 'why' => $r['why'] ?? '']);
      $done[] = ['addr' => $addr, 'step' => 'balayage', 'usdt' => $units / 1e6, 'ok' => $r['ok'], 'why' => $r['why'] ?? ''];
      if ($r['ok']) {
        coffre_json_rw(coffre_index_file(), static function (&$st) use ($addr, $now) { if (isset($st[$addr])) { $st[$addr]['due'] = 0; $st[$addr]['swept'] = $now; $st[$addr]['bal'] = 0; } });
      } elseif (orolado_rate_ok('coffre_sweep_fail', (string) $addr, 1, 3600)) {
        orolado_health_event('Dépôts', '🏦 Balayage refusé pour ' . $addr . ' : ' . ($r['why'] ?? '') . '. Nouvel essai automatique.', 'warn');
      }
    }
  } finally { flock($lk, LOCK_UN); fclose($lk); }
  return ['ok' => true, 'done' => $done];
}

/* ===================== Admin ===================== */

/**
 * 2026-11-20 (propriétaire) — « Par crypto » : 4 valeurs SÉPARÉES pour chaque crypto :
 *   💼 disponible dans la caisse · 🏷️ encore sur les adresses des joueurs · 🏦 déjà envoyé vers le Trust Wallet · 📥 total reçu.
 * L'argent déjà parti vers le Trust Wallet n'est JAMAIS compté comme disponible. Seule la caisse TRON (USDT) existe :
 * sur les autres réseaux tout part vers le Trust Wallet. Rien n'est demandé au réseau ici (données déjà connues).
 */
function coffre_by_coin(array $db, array $ix, ?array $caisse, bool $caisseOn): array {
  $sent = coffre_sent_totals();
  $evmCh = function_exists('cevm_chains') ? cevm_chains() : [];
  $utxoCh = function_exists('cutxo_chains') ? cutxo_chains() : [];
  $evmByName = []; foreach ($evmCh as $k => $c) $evmByName[$c['name']] = $k;
  $utxoByName = []; foreach ($utxoCh as $k => $c) $utxoByName[$c['name']] = $k;
  $stable = static fn(string $sym): bool => in_array(strtoupper($sym), ['USDT', 'USDC', 'DAI', 'TUSD', 'FDUSD', 'PYUSD', 'USDE'], true);
  // 📥 Reçu : dépôts crédités, en dollars et en pièces.
  $recv = [];
  foreach ((array) ($db['deposits'] ?? []) as $d) {
    if (!is_array($d) || (string) ($d['operator'] ?? '') !== 'coffre' || (string) ($d['parentId'] ?? '') === '' || !in_array(strtoupper((string) ($d['status'] ?? '')), ['COMPLETED', 'PAID'], true)) continue;
    $nw = (string) ($d['network'] ?? ''); $usd = (float) ($d['amount'] ?? 0);
    if ($nw === 'TRC20' || $nw === '') { $key = 'tron'; $units = $usd; }
    elseif (isset($evmByName[$nw])) { $key = 'evm|' . strtoupper((string) ($d['coin'] ?? '')) . '|' . $evmByName[$nw]; $units = (float) ($d['units'] ?? $usd); }
    elseif (isset($utxoByName[$nw])) { $key = 'utxo|' . $utxoByName[$nw]; $units = (float) ($d['units'] ?? 0); }
    else continue;
    $recv[$key]['usd'] = ($recv[$key]['usd'] ?? 0) + $usd;
    $recv[$key]['units'] = ($recv[$key]['units'] ?? 0) + $units;
    $recv[$key]['addr'][(string) ($d['address'] ?? '')] = 1;
  }
  // 🏷️ Encore sur les adresses des joueurs.
  $onAddr = ['tron' => 0.0];
  foreach ($ix as $e) $onAddr['tron'] += max(0.0, (float) ($e['bal'] ?? 0));
  if ($evmCh && function_exists('cevm_index_file')) foreach (coffre_json(cevm_index_file()) as $e) {
    // Grand livre exact : sur l'adresse = crédité − sorti (confirmé), par pièce et par réseau.
    $L = coffre_json(cevm_ledger_file((string) ($e['u'] ?? '')));
    foreach ($L as $chain => $C) {
      if (!isset($evmCh[$chain]) || !is_array($C)) continue;
      foreach ($C as $a => $v) {
        if (!is_array($v) || empty($v['cred']) || in_array($a, ['pend'], true)) continue;
        $sym = $a === 'N' ? $evmCh[$chain]['native'] : (string) $a;
        $dec = $a === 'N' ? 18 : (int) ($evmCh[$chain]['tokens'][$a][1] ?? 18);
        $left = cevm_float(cevm_pos_sub(cevm_bn((string) $v['cred']), cevm_bn((string) ($v['out'] ?? '0'))), $dec);
        $onAddr['evm|' . $sym . '|' . $chain] = ($onAddr['evm|' . $sym . '|' . $chain] ?? 0) + $left;
      }
    }
  }
  if ($utxoCh && function_exists('cutxo_index_file')) foreach (coffre_json(cutxo_index_file()) as $e) {
    $ck = (string) ($e['c'] ?? '');
    if (isset($utxoCh[$ck])) $onAddr['utxo|' . $ck] = ($onAddr['utxo|' . $ck] ?? 0) + (int) ($e['bal'] ?? 0) / 1e8;
  }
  $card = static function (string $key, string $label, string $sym, bool $st, int $n, ?float $cs, float $on, float $snt, float $rcvU, float $rcvUsd, string $note) {
    $f = static fn(float $v): string => coffre_fr($v, $st ? 2 : 8, $st ? 2 : 0) . ' ' . $sym;
    return ['key' => $key, 'label' => $label, 'sym' => $sym, 'n' => $n,
      'caisse' => $cs === null ? null : $f($cs), 'onAddr' => $f($on), 'sent' => $f($snt),
      'recv' => $f($rcvU) . ($st ? '' : ' (≈ ' . coffre_fr($rcvUsd, 2, 2) . ' $)'), 'note' => $note,
      'v' => ['caisse' => $cs, 'onAddr' => round($on, 8), 'sent' => round($snt, 8), 'recv' => round($rcvU, 8), 'recvUsd' => round($rcvUsd, 2)]]
      // 2026-12-15 (propriétaire) : tout en dollars pour le grand cadre du coffre
      + (static function () use ($sym, $st, $on, $snt, $rcvU, $rcvUsd, $cs) {
        $px = $st ? 1.0 : (($on > 0 || $snt > 0) && function_exists('orolado_crypto_usd_price') ? orolado_crypto_usd_price($sym) : null);
        if ($px === null && $rcvU > 0) $px = $rcvUsd / $rcvU;
        $px = (float) ($px ?? 0);
        return ['usd' => ['on' => round($on * $px, 2), 'sent' => round($snt * $px, 2), 'caisse' => round((float) ($cs ?? 0) * $px, 2)]];
      })();
  };
  $out = [];
  // USDT · TRON (la seule avec une caisse)
  $out[] = $card('tron', 'USDT · TRON', 'USDT', true, count($ix), $caisse ? (float) $caisse['usdt'] : null, $onAddr['tron'], $sent['tron'],
    (float) ($recv['tron']['units'] ?? 0), (float) ($recv['tron']['usd'] ?? 0),
    $caisseOn ? 'La caisse paie les retraits tout seule ; au-dessus du plafond, le surplus part vers ton Trust Wallet.' : 'Caisse éteinte : l’argent des adresses part directement vers ton Trust Wallet.');
  if ($caisse === null) $out[0]['caisse'] = '? (réseau TRON muet, réessaie)';
  // Famille Ethereum : une carte par pièce et par réseau (USDT · BNB Chain, BNB · BNB Chain…)
  $evmKeys = [];
  foreach (array_merge(array_keys($recv), array_keys($onAddr)) as $k) if (str_starts_with($k, 'evm|')) $evmKeys[$k] = 1;
  foreach (array_keys($sent['evm']) as $k) { [$sym, $ch] = explode('|', $k, 2); $evmKeys['evm|' . $sym . '|' . $ch] = 1; }
  $evmCards = [];
  foreach (array_keys($evmKeys) as $k) {
    [, $sym, $ch] = explode('|', $k, 3);
    if (!isset($evmCh[$ch])) continue;
    $evmCards[] = $card($k, $sym . ' · ' . $evmCh[$ch]['name'], $sym, $stable($sym), count($recv[$k]['addr'] ?? []), null, (float) ($onAddr[$k] ?? 0),
      (float) ($sent['evm'][$sym . '|' . $ch] ?? 0), (float) ($recv[$k]['units'] ?? 0), (float) ($recv[$k]['usd'] ?? 0), 'Pas de caisse sur ce réseau : tout part vers ton Trust Wallet.');
  }
  usort($evmCards, static fn($a, $b) => $b['v']['recvUsd'] <=> $a['v']['recvUsd']);
  $out = array_merge($out, $evmCards);
  // Bitcoin / Litecoin / Dogecoin
  foreach ($utxoCh as $ck => $c) {
    $k = 'utxo|' . $ck;
    $active = (function_exists('cutxo_ready') && cutxo_ready($ck)) || isset($recv[$k]) || !empty($onAddr[$k]) || isset($sent['utxo'][$ck]);
    if (!$active) continue;
    $n = 0; if (function_exists('cutxo_index_file')) foreach (coffre_json(cutxo_index_file()) as $e) if ((string) ($e['c'] ?? '') === $ck) $n++;
    $out[] = $card($k, $c['sym'] . ' · ' . $c['name'], $c['sym'], false, $n, null, (float) ($onAddr[$k] ?? 0), (float) ($sent['utxo'][$ck]['units'] ?? 0),
      (float) ($recv[$k]['units'] ?? 0), (float) ($recv[$k]['usd'] ?? 0), 'Pas de caisse : part vers ton Trust Wallet quand tu appuies sur « Envoyer maintenant ».');
  }
  return $out;
}

function coffre_admin_view(): array {
  $cfg = coffre_cfg();
  $ix = coffre_json(coffre_index_file());
  // Réservoir montré dès la clé TronGrid (avant : seulement après l'adresse du Trust Wallet → le propriétaire ne le voyait pas).
  $gas = (function_exists('orolado_trongrid_key') && orolado_trongrid_key() !== '') ? coffre_gas() : [];
  // Cases « adresses de mon Trust Wallet » (toutes sur la page du coffre)
  $nets = [];
  if (!function_exists('keys_catalog') && is_file(__DIR__ . '/keys_lib.php')) require_once __DIR__ . '/keys_lib.php';
  if (function_exists('keys_catalog')) foreach (keys_catalog() as $c) foreach ($c['items'] as $it) {
    // Toutes les cases restent (le propriétaire colle ses adresses dès maintenant) ; « live » = moteur déjà branché.
    if (!str_starts_with((string) $it['name'], 'VAULT_')) continue;
    $nets[] = ['name' => $it['name'], 'title' => $it['title'], 'ico' => $it['ico'], 'how' => $it['how'] ?? '', 'what' => $it['what'] ?? '',
      'value' => keys_value((string) $it['name']), 'live' => in_array((string) $it['name'], ['VAULT_TRON_ADDRESS', 'VAULT_EVM_ADDRESS', 'VAULT_BTC_ADDRESS', 'VAULT_LTC_ADDRESS', 'VAULT_DOGE_ADDRESS'], true)];
  }
  $gb = !empty($gas['addr']) ? coffre_balances((string) $gas['addr']) : null;
  $db = load_db(orolado_data_file());
  $waiting = 0.0; $got = 0.0; $rows = [];
  foreach ($ix as $addr => $e) {
    $got += (float) ($e['got'] ?? 0);
    if ((int) ($e['due'] ?? 0) > 0) $waiting += (float) ($e['bal'] ?? 0);
  }
  foreach (array_reverse($db['deposits'] ?? []) as $d) {
    if (!is_array($d) || (string) ($d['operator'] ?? '') !== 'coffre' || (string) ($d['kind'] ?? '') !== 'own' || (string) ($d['parentId'] ?? '') === '') continue;
    $u = $db['users'][(string) ($d['userId'] ?? '')] ?? [];
    $rows[] = ['at' => (string) ($d['at'] ?? ''), 'user' => (string) ($u['displayName'] ?? $u['email'] ?? $d['userId'] ?? ''), 'amount' => (float) ($d['amount'] ?? 0), 'hash' => (string) ($d['txid'] ?? ''), 'status' => (string) ($d['status'] ?? ''),
      'net' => (string) ($d['network'] ?? ''), 'coin' => strtoupper((string) ($d['coin'] ?? ''))];
    if (count($rows) >= 40) break;
  }
  // Résumé PAR CRYPTO (propriétaire : « chacun affiche le sien ») : adresses, reçu total, sur les adresses maintenant.
  $byNet = [];
  $put = static function (string $k, string $label) use (&$byNet) { if (!isset($byNet[$k])) $byNet[$k] = ['net' => $label, 'n' => 0, 'got' => 0.0, 'now' => '']; };
  $put('TRC20', 'USDT · TRON');
  $byNet['TRC20']['n'] = count($ix); $tb = 0.0;
  foreach ($ix as $e) $tb += (float) ($e['bal'] ?? 0);
  $byNet['TRC20']['now'] = round($tb, 2) . ' USDT';
  if (function_exists('cevm_index_file')) { $put('EVM', 'Ethereum / BNB / Polygon / Base / Arbitrum'); $byNet['EVM']['n'] = count(coffre_json(cevm_index_file())); $byNet['EVM']['now'] = '—'; }
  $ub = [];
  if (function_exists('cutxo_chains')) {
    foreach (cutxo_chains() as $ck => $cc) $put($cc['name'], $cc['sym'] . ' · ' . $cc['name']);
    foreach (coffre_json(cutxo_index_file()) as $e) { $cc = cutxo_chains()[(string) ($e['c'] ?? '')] ?? null; if (!$cc) continue; $byNet[$cc['name']]['n']++; $ub[$cc['name']] = ($ub[$cc['name']] ?? 0) + (int) ($e['bal'] ?? 0); }
    foreach (cutxo_chains() as $cc) $byNet[$cc['name']]['now'] = rtrim(rtrim(number_format(($ub[$cc['name']] ?? 0) / 1e8, 8, '.', ''), '0'), '.') . ' ' . $cc['sym'];
  }
  $evmNames = function_exists('cevm_chains') ? array_column(cevm_chains(), 'name') : [];
  $evmCoin = [];
  foreach ($db['deposits'] ?? [] as $d) {
    if (!is_array($d) || (string) ($d['operator'] ?? '') !== 'coffre' || (string) ($d['parentId'] ?? '') === '' || !in_array(strtoupper((string) ($d['status'] ?? '')), ['COMPLETED', 'PAID'], true)) continue;
    $nw = (string) ($d['network'] ?? '');
    $k = ($nw === 'TRC20' || $nw === '') ? 'TRC20' : (in_array($nw, $evmNames, true) ? 'EVM' : $nw);
    if (isset($byNet[$k])) $byNet[$k]['got'] = round($byNet[$k]['got'] + (float) ($d['amount'] ?? 0), 2);
    // Famille Ethereum : une ligne par crypto reçue (USDT · BNB Chain, PEPE · Ethereum…).
    if ($k === 'EVM') {
      $ck = strtoupper((string) ($d['coin'] ?? '')) . ' · ' . $nw;
      $evmCoin[$ck] = ['net' => '↳ ' . $ck, 'n' => '', 'got' => round(($evmCoin[$ck]['got'] ?? 0) + (float) ($d['amount'] ?? 0), 2), 'now' => ''];
    }
  }
  if (!empty($evmCoin)) {
    uasort($evmCoin, static fn($a, $b) => $b['got'] <=> $a['got']);
    $pos = array_search('EVM', array_keys($byNet), true) + 1;
    $byNet = array_slice($byNet, 0, $pos, true) + $evmCoin + array_slice($byNet, $pos, null, true);
  }
  $nAddr = count($ix) + (empty($gas['addr']) ? 0 : 1);
  $mine = [];
  foreach (array_slice(array_reverse($ix, true), 0, 100, true) as $ad => $e) {
    $u = $db['users'][(string) ($e['u'] ?? '')] ?? [];
    $mine[] = ['addr' => (string) $ad, 'user' => (string) ($u['displayName'] ?? $u['email'] ?? $e['u'] ?? ''), 'got' => (float) ($e['got'] ?? 0), 'bal' => (float) ($e['bal'] ?? 0)];
  }
  // 2026-11-12 (propriétaire : « ils utilisent toujours l'ancienne adresse ») — dépôts encore reçus par d'ANCIENNES adresses
  // OxaPay (adresse permanente ou facture d'avant), crédités normalement : l'argent est sur le compte OxaPay. Affichage seulement.
  $oxaOld = []; $oxaOldSum = 0.0; $oxaSince = time() - 30 * 86400;
  foreach ((array) ($db['deposits'] ?? []) as $d) {
    if (!is_array($d) || strtolower((string) ($d['operator'] ?? '')) !== 'oxapay' || strtoupper((string) ($d['status'] ?? '')) !== 'COMPLETED') continue;
    $pt = (int) ($d['paidTs'] ?? 0) ?: (int) strtotime((string) ($d['paidAt'] ?? ''));
    if ($pt < $oxaSince) continue;
    $u = $db['users'][(string) ($d['userId'] ?? '')] ?? [];
    $amt = (float) ($d['amount'] ?? 0); $oxaOldSum += $amt;
    $oxaOld[] = ['t' => $pt, 'user' => trim((string) ($u['publicId'] ?? '') . ' ' . (string) ($u['displayName'] ?? '')), 'coin' => strtoupper((string) ($d['coin'] ?? $d['payCurrency'] ?? '')),
      'amt' => round($amt, 2), 'kind' => (string) ($d['kind'] ?? '') === 'static' ? 'adresse permanente' : 'facture'];
  }
  usort($oxaOld, static fn($a, $b) => $b['t'] <=> $a['t']);
  $caisse = (!empty($gas['addr']) && $gb) ? ['addr' => (string) $gas['addr'], 'usdt' => round($gb['usdt'], 2), 'trx' => round($gb['trx'], 2)] : null;
  $evmView = function_exists('cevm_admin_view') ? cevm_admin_view() : null;
  // Alertes « recharge le réservoir » (une par réseau), cachées dès que le réservoir a assez.
  $gasNow = ['tron' => $gb ? (float) $gb['trx'] : null];
  foreach ((array) ($evmView['gasBal'] ?? []) as $g) $gasNow['evm:' . $g['net']] = $g['bal'] === null ? null : (float) $g['bal'];
  $gasAlerts = coffre_gas_alerts($gasNow);
  return ['ok' => true, 'oxapayOff' => !empty($cfg['oxapay_off']), 'directMin' => (float) ($cfg['direct_min'] ?? 0), 'caisse' => $caisse, 'caisseOn' => !empty($cfg['caisse_on']), 'caisseMax' => (float) ($cfg['caisse_max'] ?? 500),
    'autowdOn' => !empty($cfg['autowd_on']), 'autowdMax' => (float) ($cfg['autowd_max'] ?? 100), 'autowdDay' => (float) ($cfg['autowd_day'] ?? 500), 'autowdToday' => round(coffre_autowd_today(), 2),
    'evm' => $evmView, 'gasAlerts' => $gasAlerts, 'byCoin' => coffre_by_coin($db, $ix, $caisse, !empty($cfg['caisse_on'])), 'utxo' => function_exists('cutxo_admin_view') ? cutxo_admin_view() : null, 'addrs' => $mine, 'nets' => $nets, 'backupAt' => (string) ($cfg['backupAt'] ?? ''), 'backupN' => (int) ($cfg['backupN'] ?? 0), 'nKeys' => $nAddr, 'ready' => coffre_ready(), 'on' => !empty($cfg['on']), 'min' => (float) ($cfg['min'] ?? COFFRE_SWEEP_DEFAULT), 'dest' => coffre_dest(),
    'tronKey' => function_exists('orolado_trongrid_key') && orolado_trongrid_key() !== '', 'gas' => (string) ($gas['addr'] ?? ''), 'gasTrx' => $gb ? round($gb['trx'], 2) : null,
    'byNet' => array_values($byNet), 'addresses' => count($ix), 'credited' => round($got, 2), 'waiting' => round($waiting, 2), 'deposits' => $rows, 'journal' => coffre_journal_view(30),
    'oxaOld' => array_slice($oxaOld, 0, 40), 'oxaOldN' => count($oxaOld), 'oxaOldSum' => round($oxaOldSum, 2)];
}

/* ===================== Copie de secours (gardée par le propriétaire) ===================== */

/**
 * Toutes les clés du coffre (adresses des joueurs + réservoir), fermées par un MOT DE PASSE choisi par le propriétaire
 * (PBKDF2-SHA256 200 000 tours + AES-256-GCM). Si le serveur disparaît, ce fichier + ce mot de passe suffisent à
 * récupérer l'argent resté sur les adresses (scripts/coffre-restore.php, ou import de la clé dans Trust Wallet).
 */
function coffre_backup(string $pass): array {
  if (mb_strlen($pass) < 8) return ['ok' => false, 'reason' => 'Mot de passe trop court (8 caractères minimum).'];
  $items = [];
  $g = coffre_json(coffre_dir() . '/gas.json');
  $add = static function (string $addr, string $uid, string $enc) use (&$items) {
    $pem = coffre_dec($enc);
    $k = $pem !== '' ? openssl_pkey_get_private($pem) : false;
    $d = $k ? openssl_pkey_get_details($k) : null;
    if (!$d || coffre_addr_from_pub((string) $d['ec']['x'], (string) $d['ec']['y']) !== $addr) return;
    $items[] = ['addr' => $addr, 'uid' => $uid, 'pk' => str_pad(bin2hex((string) $d['ec']['d']), 64, '0', STR_PAD_LEFT)];
  };
  if (!empty($g['addr'])) $add((string) $g['addr'], 'RESERVOIR', (string) $g['enc']);
  foreach (glob(coffre_dir() . '/w_*.json') ?: [] as $f) { $w = coffre_json($f); if (!empty($w['addr'])) $add((string) $w['addr'], (string) ($w['uid'] ?? ''), (string) ($w['enc'] ?? '')); }
  $salt = random_bytes(16); $iv = random_bytes(12); $tag = '';
  $key = hash_pbkdf2('sha256', $pass, $salt, 200000, 32, true);
  $ct = openssl_encrypt(json_encode(['items' => $items, 'dest' => coffre_dest()]), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
  coffre_cfg_set(['backupAt' => date('c'), 'backupN' => count($items)]);
  return ['ok' => true, 'count' => count($items), 'file' => ['app' => 'OROLADO coffre', 'v' => 1, 'at' => date('c'), 'count' => count($items),
    'kdf' => 'pbkdf2-sha256-200000', 'salt' => base64_encode($salt), 'iv' => base64_encode($iv), 'tag' => base64_encode($tag), 'data' => base64_encode((string) $ct)]];
}

/** Relit une copie de secours (vérification / récupération). */
function coffre_backup_open(array $file, string $pass): ?array {
  $key = hash_pbkdf2('sha256', $pass, (string) base64_decode((string) ($file['salt'] ?? '')), 200000, 32, true);
  $p = openssl_decrypt((string) base64_decode((string) ($file['data'] ?? '')), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, (string) base64_decode((string) ($file['iv'] ?? '')), (string) base64_decode((string) ($file['tag'] ?? '')));
  $j = is_string($p) ? json_decode($p, true) : null;
  return is_array($j) ? $j : null;
}

/* ===================== Caisse du site, envoi libre, robot des retraits (TRON / USDT) ===================== */

/** Prépare un envoi USDT (txID connu AVANT la diffusion : noté d'abord, pour ne jamais payer deux fois). */
function coffre_usdt_prepare(string $from, string $to, int $units, int $feeLimitSun): array {
  $r = coffre_tg('/wallet/triggersmartcontract', ['owner_address' => $from, 'contract_address' => OROLADO_USDT_TRC20,
    'function_selector' => 'transfer(address,uint256)', 'parameter' => coffre_usdt_param($to, $units), 'fee_limit' => $feeLimitSun, 'call_value' => 0, 'visible' => true]);
  $tx = $r['transaction'] ?? null;
  if (!is_array($tx) || empty($tx['txID']) || empty($r['result']['result'])) return ['ok' => false, 'why' => 'création'];
  return ['ok' => true, 'tx' => $tx, 'txid' => (string) $tx['txID']];
}

/** Coût prévu (TRX) d'un envoi USDT depuis la caisse, et le solde de la caisse. */
function coffre_caisse_state(): ?array {
  $g = coffre_gas();
  if (empty($g['addr'])) return null;
  $b = coffre_balances((string) $g['addr']);
  if ($b === null) return null;
  return ['addr' => (string) $g['addr'], 'usdt' => $b['usdt'], 'trx' => $b['trx']];
}

/**
 * Envoi d'USDT depuis la caisse vers N'IMPORTE QUELLE adresse TRON (case « Envoyer vers… » de l'admin, robot des retraits,
 * surplus vers le Trust Wallet). $onTx est appelé avec le txID AVANT la diffusion.
 */
function coffre_caisse_send(string $to, float $usdt, string $why, ?callable $onTx = null): array {
  if (!coffre_addr_ok($to)) return ['ok' => false, 'why' => 'Adresse TRON invalide'];
  $units = (int) floor($usdt * 1e6 + 1e-6);
  if ($units < 1000000) return ['ok' => false, 'why' => 'Minimum 1 USDT'];
  $lk = @fopen(coffre_dir() . '/caisse.lock', 'c');
  if ($lk) flock($lk, LOCK_EX);
  try {
    $st = coffre_caisse_state();
    if (!$st) return ['ok' => false, 'why' => 'Réseau TRON injoignable, réessayez'];
    if ($st['usdt'] * 1e6 + 0.5 < $units) return ['ok' => false, 'why' => 'Caisse : ' . round($st['usdt'], 2) . ' USDT seulement', 'short' => true];
    $need = coffre_usdt_cost_sun($st['addr'], $to, $units);
    if ($st['trx'] * 1e6 < $need) return ['ok' => false, 'why' => 'Caisse : pas assez de TRX pour les frais (' . round($need / 1e6, 1) . ' TRX nécessaires)', 'short' => true];
    $prep = coffre_usdt_prepare($st['addr'], $to, $units, $need);
    if (empty($prep['ok'])) return ['ok' => false, 'why' => 'Réseau : ' . ($prep['why'] ?? '')];
    if ($onTx) $onTx($prep['txid']);
    $r = coffre_broadcast($prep['tx'], coffre_key_of($st['addr']));
    coffre_log($why, ['to' => $to, 'usdt' => $units / 1e6, 'ok' => $r['ok'], 'tx' => $prep['txid'], 'why' => $r['why'] ?? '']);
    return $r + ['txid' => $prep['txid']];
  } finally { if ($lk) { flock($lk, LOCK_UN); fclose($lk); } }
}

/** Surplus de la caisse au-dessus du plafond → Trust Wallet (ronde automatique). */
function coffre_caisse_excess(): void {
  $cfg = coffre_cfg();
  if (empty($cfg['caisse_on']) || coffre_dest() === '') return;
  if (!orolado_rate_ok('coffre_excess', 'x', 1, 600)) return;
  $st = coffre_caisse_state();
  if (!$st) return;
  $max = max(50.0, (float) ($cfg['caisse_max'] ?? 500));
  $extra = floor(($st['usdt'] - $max) * 100) / 100;
  if ($extra >= 20) coffre_caisse_send(coffre_dest(), $extra, 'surplus_trust');
}

/** Retraits payés automatiquement aujourd'hui (UTC). */
function coffre_autowd_today(): float {
  $s = 0.0; $day = gmdate('Y-m-d');
  foreach (coffre_journal(400) as $j) if (($j['k'] ?? '') === 'retrait_auto' && !empty($j['ok']) && str_starts_with(gmdate('Y-m-d', (int) strtotime((string) ($j['t'] ?? ''))), $day)) $s += (float) ($j['usdt'] ?? 0);
  return $s;
}

/**
 * ROBOT DES RETRAITS : un retrait USDT (TRC20) d'un joueur est payé tout seul depuis la caisse si TOUT est bon :
 * robot allumé, montant ≤ plafond par retrait, total du jour ≤ plafond du jour, pas « suspect », joueur déjà payé
 * au moins une fois (1er retrait = toujours le propriétaire), caisse assez remplie. Sinon : rien, le propriétaire paie.
 * Jamais deux fois : le retrait est « réservé » sous verrou, et le numéro de la transaction est noté AVANT l'envoi.
 */
function coffre_autowd_try(string $wdId): array {
  $cfg = coffre_cfg();
  if (empty($cfg['autowd_on']) || !coffre_ready()) return ['ok' => false, 'why' => 'robot éteint'];
  $db = load_db(orolado_data_file());
  $w = null;
  foreach (($db['withdrawals'] ?? []) as $x) if (is_array($x) && (string) ($x['id'] ?? '') === $wdId) { $w = $x; break; }
  if (!$w) return ['ok' => false, 'why' => 'introuvable'];
  if (strtolower((string) ($w['status'] ?? '')) !== 'pending' || !empty($w['autoTx']) || !empty($w['autoTry'])) return ['ok' => false, 'why' => 'déjà traité'];
  if (strtolower((string) ($w['operator'] ?? '')) !== 'usdt' || strtoupper((string) ($w['network'] ?? 'TRC20')) !== 'TRC20') return ['ok' => false, 'why' => 'pas USDT TRC20'];
  if (!empty($w['suspect'])) return ['ok' => false, 'why' => 'suspect : le propriétaire vérifie'];
  $amt = round(abs((float) ($w['amount'] ?? 0)), 2);
  if ($amt > (float) ($cfg['autowd_max'] ?? 100)) return ['ok' => false, 'why' => 'au-dessus du plafond par retrait'];
  if (coffre_autowd_today() + $amt > (float) ($cfg['autowd_day'] ?? 500)) return ['ok' => false, 'why' => 'plafond du jour atteint'];
  $uid = (string) ($w['userId'] ?? '');
  $paidBefore = 0;
  foreach (($db['withdrawals'] ?? []) as $x) if (is_array($x) && (string) ($x['userId'] ?? '') === $uid && in_array(strtolower((string) ($x['status'] ?? '')), ['approved', 'paid', 'completed'], true)) $paidBefore++;
  if ($paidBefore < 1) return ['ok' => false, 'why' => '1er retrait : le propriétaire paie'];
  $to = trim((string) ($w['destination'] ?? $w['phone'] ?? ''));
  if (!coffre_addr_ok($to)) return ['ok' => false, 'why' => 'adresse invalide'];
  // Réservation sous verrou : un seul passage peut payer ce retrait.
  $claim = with_db_lock(function ($box) use ($wdId) {
    foreach (($box->db['withdrawals'] ?? []) as $i => $x) {
      if (!is_array($x) || (string) ($x['id'] ?? '') !== $wdId) continue;
      if (strtolower((string) ($x['status'] ?? '')) !== 'pending' || !empty($x['autoTx']) || !empty($x['autoTry']) || (!empty($x['adminBusy']) && time() - (int) $x['adminBusy'] < 120)) return ['ok' => false, 'skip_write' => true]; // 2026-11-13 : l'admin est en train de le traiter
      $box->db['withdrawals'][$i]['autoTry'] = date('c');
      return ['ok' => true];
    }
    return ['ok' => false, 'skip_write' => true];
  });
  if (empty($claim['ok'])) return ['ok' => false, 'why' => 'déjà réservé'];
  $setRow = static function (array $patch) use ($wdId) {
    with_db_lock(function ($box) use ($wdId, $patch) {
      foreach (($box->db['withdrawals'] ?? []) as $i => $x) if (is_array($x) && (string) ($x['id'] ?? '') === $wdId) { $box->db['withdrawals'][$i] = array_merge($x, $patch); return ['ok' => true]; }
      return ['ok' => true, 'skip_write' => true];
    });
  };
  $r = coffre_caisse_send($to, $amt, 'retrait_auto', static function (string $txid) use ($setRow) { $setRow(['autoTx' => $txid]); });
  if (empty($r['ok'])) {
    if (empty($r['txid'])) {
      // Rien n'est parti (caisse vide, frais, réseau) : on libère, le propriétaire paie ou le robot réessaiera.
      $setRow(['autoTry' => null, 'autoWait' => date('c'), 'autoWhy' => (string) ($r['why'] ?? '')]);
      if (!empty($r['short']) && orolado_rate_ok('autowd_short', 'x', 1, 3600)) orolado_health_event('Retraits', '🤖 Robot des retraits : ' . ($r['why'] ?? '') . '. Recharge la caisse (🏦 Coffre) ; en attendant les retraits attendent ta validation.', 'warn');
    } else {
      // Préparé mais refusé par le réseau : on garde le numéro, le propriétaire vérifie sur tronscan avant de payer.
      $setRow(['autoWhy' => 'refusé par le réseau : ' . (string) ($r['why'] ?? ''), 'suspect' => true]);
      orolado_health_event('Retraits', '🤖 Retrait ' . $wdId . ' : envoi refusé par le réseau (' . ($r['why'] ?? '') . '). Vérifie la transaction ' . $r['txid'] . ' sur tronscan AVANT de payer à la main.', 'warn');
    }
    return ['ok' => false, 'why' => (string) ($r['why'] ?? '')];
  }
  $setRow(['status' => 'approved', 'approvedAt' => date('c'), 'autoPaid' => true, 'resolvedBy' => 'robot des retraits', 'txid' => (string) $r['txid'], 'playerHidden' => false, 'adminHidden' => false]);
  // 2026-11-23 : journal des retraits (qui a changé l'état : ici le robot, avec la transaction)
  if (function_exists('orolado_wd_audit')) orolado_wd_audit($wdId, 'pending', 'approved', 'robot des retraits', ['amount' => $amt, 'dest' => $to, 'operator' => 'usdt', 'txid' => (string) $r['txid']]);
  if (function_exists('supabase_admin_headers') && ($h = supabase_admin_headers())) {
    try { supabase_http(supabase_project_url() . '/rest/v1/withdrawals?id=eq.' . rawurlencode($wdId), $h, json_encode(['status' => 'approved']), 'PATCH'); } catch (Throwable $e) { /* ignore */ }
  }
  try {
    if (!function_exists('admin_wd_notify_paid') && is_file(__DIR__ . '/admin_lib.php')) require_once __DIR__ . '/admin_lib.php';
    if (!function_exists('push_notify_user') && is_file(__DIR__ . '/push_lib.php')) require_once __DIR__ . '/push_lib.php';
    if (function_exists('admin_wd_notify_paid')) admin_wd_notify_paid(load_db(orolado_data_file()), $uid, $w);
  } catch (Throwable $e) { /* jamais bloquant */ }
  orolado_health_event('Retraits', '🤖 Retrait payé automatiquement : ' . $amt . ' USDT → ' . $to . ' (réf. ' . $wdId . ', tx ' . substr((string) $r['txid'], 0, 10) . '…).', 'info');
  return ['ok' => true, 'txid' => (string) $r['txid']];
}

/** Ronde : retraits USDT en attente que le robot n'a pas encore pu payer (caisse vide…) → nouvel essai toutes les 10 min. */
function coffre_autowd_round(int $max = 3): void {
  if (empty(coffre_cfg()['autowd_on'])) return;
  $n = 0;
  foreach ((load_db(orolado_data_file())['withdrawals'] ?? []) as $w) {
    if ($n >= $max) break;
    if (!is_array($w) || strtolower((string) ($w['status'] ?? '')) !== 'pending' || strtolower((string) ($w['operator'] ?? '')) !== 'usdt') continue;
    if (!empty($w['autoTx']) || !empty($w['autoTry'])) continue;
    $wait = (int) strtotime((string) ($w['autoWait'] ?? ''));
    if ($wait && time() - $wait < 600) continue;
    $n++;
    coffre_autowd_try((string) $w['id']);
  }
}

/**
 * 2026-11-11 (propriétaire : « arrête OxaPay, garde-le de côté pour pouvoir revenir ») — cryptos proposées aux joueurs
 * quand OxaPay est arrêté : seulement celles que le coffre sait recevoir. null = OxaPay marche (toutes les cryptos).
 */
function coffre_only_coins(): ?array {
  if (empty(coffre_cfg()['oxapay_off'])) return null;
  $c = [];
  if (coffre_ready()) $c[] = 'usdt_trc20';
  if (function_exists('cevm_ready') && cevm_ready()) array_push($c, 'usdt_erc20', 'usdt_bep20', 'usdc', 'eth', 'bnb', 'pol', 'dai', 'shib', 'link', 'uni', 'pepe', 'aave', 'cake', 'arb', 'op', 'avax'); if (function_exists('cevm_extra_tokens')) foreach (array_keys(cevm_extra_tokens()) as $xc) $c[] = (string) $xc;
  if (function_exists('cutxo_ready_chains')) foreach (cutxo_ready_chains() as $uc) $c[] = $uc; // btc, ltc, doge
  return $c ?: null; // aucun réseau du coffre prêt : on ne bloque pas tous les dépôts
}
