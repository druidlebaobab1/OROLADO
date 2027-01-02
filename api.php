<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Orolado-Ledger: 3');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  http_response_code(204);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'reason' => 'POST requis']);
  exit;
}

require_once __DIR__ . '/orolado_lib.php';
require_once __DIR__ . '/trade_lib.php';
require_once __DIR__ . '/history_lib.php';
require_once __DIR__ . '/account_lib.php';
// Défi (v2409) : optionnel — si le fichier manque, le reste du site fonctionne normalement.
if (is_file(__DIR__ . '/defi_lib.php')) require_once __DIR__ . '/defi_lib.php';
if (is_file(__DIR__ . '/aff_lib.php')) require_once __DIR__ . '/aff_lib.php';
if (is_file(__DIR__ . '/aff_rev_lib.php')) require_once __DIR__ . '/aff_rev_lib.php';
if (is_file(__DIR__ . '/partners_lib.php')) require_once __DIR__ . '/partners_lib.php'; // 2026-11-29 : site partenaires
if (is_file(__DIR__ . '/top_lib.php')) require_once __DIR__ . '/top_lib.php';
if (is_file(__DIR__ . '/bonus_lib.php')) require_once __DIR__ . '/bonus_lib.php';
if (is_file(__DIR__ . '/gifts_lib.php')) require_once __DIR__ . '/gifts_lib.php';
if (is_file(__DIR__ . '/transfer_lib.php')) require_once __DIR__ . '/transfer_lib.php';
if (is_file(__DIR__ . '/casino_lib.php')) require_once __DIR__ . '/casino_lib.php';
if (is_file(__DIR__ . '/sports_lib.php')) require_once __DIR__ . '/sports_lib.php';
orolado_load_env();

// v3000 — « E-mail à tous » en arrière-plan : APRÈS la réponse au joueur (fastcgi_finish_request), au plus 1 e-mail
// toutes les 6 à 9 s. Sans envoi en cours : un seul is_file(). Sans fastcgi_finish_request : rien (jamais ralentir un joueur).
register_shutdown_function(static function (): void {
  if (!is_file(orolado_data_dir() . '/mail_job.json') || !is_file(__DIR__ . '/mail_queue_lib.php')) return;
  require_once __DIR__ . '/mail_queue_lib.php';
  mail_queue_after_response(true);
});

// 2026-10-22 — « 🎁 Bonus à tous » en arrière-plan : chaîne arrêtée depuis 60 s → relancée (un is_file() sans envoi).
register_shutdown_function(static function (): void {
  if (!is_file(orolado_data_dir() . '/bonus_all_job.on') || !is_file(__DIR__ . '/bonus_kick_lib.php')) return;
  require_once __DIR__ . '/bonus_kick_lib.php';
  try { orolado_bonus_all_watchdog(); } catch (Throwable $e) { /* jamais bloquant */ }
});

// 2026-11-16 (propriétaire) — tournoi démo payé automatiquement à la fin de la semaine (quelques stat() quand rien à faire).
register_shutdown_function(static function (): void {
  if (!is_file(__DIR__ . '/bonus_kick_lib.php')) return;
  require_once __DIR__ . '/bonus_kick_lib.php';
  try { orolado_top_auto_watchdog(); } catch (Throwable $e) { /* jamais bloquant */ }
});

// 2026-10-23 — notifications automatiques (2 par jour, notif_daily_lib.php) : APRÈS la réponse ; sans créneau dû : deux stat().
register_shutdown_function(static function (): void {
  if (!is_file(__DIR__ . '/notif_daily_lib.php')) return;
  try {
    require_once __DIR__ . '/push_lib.php';
    require_once __DIR__ . '/notif_daily_lib.php';
    nd_after_response();
    if (is_file(__DIR__ . '/po_lib.php')) { require_once __DIR__ . '/po_lib.php'; po_after_response(); } // 2026-10-25 : alarme de retrait relancée si pas vue
    if (is_file(__DIR__ . '/nodep_lib.php')) { require_once __DIR__ . '/nodep_lib.php'; ndp_after_response(); } // 2026-12-12 : relance des inscrits sans dépôt (2 par jour, 3 jours)
  } catch (Throwable $e) { /* jamais bloquant */ }
});

// v3623 : ronde des dépôts en attente (tous les joueurs, toutes les 2 min, sans cron) — payé = crédité même site fermé.
register_shutdown_function(static function (): void {
  if (!function_exists('orolado_pay_sweep_after_response')) return;
  try { orolado_pay_sweep_after_response(); } catch (Throwable $e) { /* jamais bloquant */ }
});

// Plantage PHP (erreur fatale, mémoire, délai) : signalé dans « Santé du Site ».
register_shutdown_function(static function (): void {
  $e = error_get_last();
  if (!$e || !in_array($e['type'] ?? 0, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
  $where = basename((string) ($e['file'] ?? '')) . ':' . (int) ($e['line'] ?? 0);
  orolado_health_event('Serveur', 'Plantage de l’API joueurs (' . $where . ') : ' . mb_substr((string) ($e['message'] ?? ''), 0, 160));
});

$ADMIN_EMAIL = strtolower(trim((string) (getenv('ADMIN_EMAIL') ?: ($_ENV['ADMIN_EMAIL'] ?? 'admin@orolado.com'))));
if ($ADMIN_EMAIL === '') $ADMIN_EMAIL = 'admin@orolado.com';
$ADMIN_PASS = trim((string) (getenv('ADMIN_PASSWORD') ?: ($_ENV['ADMIN_PASSWORD'] ?? '')));
if ($ADMIN_PASS === '') $ADMIN_PASS = orolado_master_admin_password();
$SECRET = 'orolado-host-secret-2026';

$dir = orolado_data_dir();
$file = orolado_data_file();

function hash_pw(string $pw): string {
  return hash('sha256', 'orolado|' . $pw);
}

function orolado_pass_matches(string $password, string $storedHash): bool {
  if (orolado_verify_password($password, $storedHash)) return true;
  return orolado_legacy_sha_matches($password, $storedHash);
}

function orolado_admin_pass_ok(string $password, ?array $user, string $adminPass): bool {
  return orolado_admin_password_ok($password, $user);
}

function ensure_admin_user(array &$db, string $email, string $hash): array {
  $admin = find_user($db, $email);
  if (!$admin) {
    $admin = [
      'id' => 'admin_master',
      'displayName' => 'Orolado',
      'email' => $email,
      'phone' => '0000000000',
      'countryCode' => '+225',
      'passwordHash' => $hash,
      'role' => 'admin',
      'createdAt' => date('c'),
      'mode' => 'demo',
      'assetId' => 'v100',
      'duration' => 10,
      'trades' => 0,
      'wins' => 0,
      'realTrades' => 0,
      'realStakeVolume' => 0,
      'transactions' => [],
      'positions' => []
    ];
    $db['users']['admin_master'] = $admin;
    $db['vault']['admin_master'] = ['demo' => 1000000, 'real' => 0];
  } else {
    $admin['email'] = $email;
    $admin['role'] = 'admin';
    $admin['passwordHash'] = $hash;
    $db['users'][$admin['id']] = $admin;
  }
  return $admin;
}

// v2408 — Connexion Google : identifiant PUBLIC du bouton (le même que js/config.js GOOGLE_CLIENT_ID).
const OROLADO_GOOGLE_CLIENT_ID = '549155545150-2efbga9m4me35us0a70q3tkrfbhq7sjn.apps.googleusercontent.com';
const OROLADO_DEMO_REFILL_UNDER = 100000; // 2026-11-23 : démo rechargée à 1 000 000 $ dès qu'elle passe sous 100 000 $
const OROLADO_DEMO_REFILL_GAP = 60;        // au plus une recharge par minute (pas d'attente de 24 h)

/**
 * Demande à Google si le ticket (jeton d'identité) est authentique : Google vérifie la signature et
 * renvoie son contenu (e-mail, nom, destinataire, expiration, nonce). null si refusé ou injoignable.
 */
function orolado_google_tokeninfo(string $idToken): ?array {
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_GOOGLE']) && is_callable($GLOBALS['OROLADO_FAKE_GOOGLE'])) {
    return ($GLOBALS['OROLADO_FAKE_GOOGLE'])($idToken);
  }
  if ($idToken === '' || strlen($idToken) > 4096 || !preg_match('/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $idToken)) return null;
  $url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken);
  $raw = false;
  $code = 0;
  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
  } else {
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
    $raw = @file_get_contents($url, false, $ctx);
    $code = (is_string($raw) && isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) ? (int) $m[1] : 0;
  }
  if (!is_string($raw) || $code !== 200) return null;
  $j = json_decode($raw, true);
  return is_array($j) ? $j : null;
}

function make_token(string $userId, string $secret): string {
  return hash('sha256', $userId . '|' . $secret . '|' . bin2hex(random_bytes(16)));
}

function find_user(array $db, string $email): ?array {
  // Recherche par index (e-mail actuel ou d'origine) : plus de parcours de tous les joueurs.
  foreach (orolado_users_by_email($db, $email) as $u) return $u;
  return null;
}

function session_user(array &$db, ?string $token): ?array {
  return orolado_session_user($db, $token);
}

function is_admin_account(array $db, string $userId): bool {
  if ($userId === '' || $userId === 'admin_master') return true;
  $u = $db['users'][$userId] ?? null;
  if (!is_array($u)) return false;
  if (($u['role'] ?? '') === 'admin') return true;
  if (!empty($u['is_admin'])) return true;
  $mail = strtolower((string) ($u['email'] ?? ''));
  if ($mail === 'admin@orolado.com' || $mail === 'admin@6diablo.com') return true;
  $pid = strtoupper((string) ($u['publicId'] ?? ''));
  if ($pid === 'ORO-568782') return true;
  return false;
}

function metrics(array $db): array {
  $deposits = 0;
  $pendingWd = 0;
  $paidWd = 0;
  $exposure = 0;
  $userCount = 0;
  // Dépôts validés uniquement (COMPLETED/PAID) — hors compte admin.
  foreach (($db['deposits'] ?? []) as $d) {
    $uid = (string) ($d['userId'] ?? $d['user_id'] ?? '');
    if ($uid !== '' && is_admin_account($db, $uid)) continue;
    $st = strtoupper((string) ($d['status'] ?? ''));
    if ($st === 'COMPLETED' || $st === 'PAID') $deposits += (int) ($d['amount'] ?? 0);
  }
  if ($deposits === 0) {
    foreach ($db['users'] as $uid => $u) {
      if (is_admin_account($db, (string) $uid)) continue;
      foreach ($u['transactions'] ?? [] as $tx) {
        if (($tx['type'] ?? '') === 'deposit' && (($tx['mode'] ?? 'real') === 'real' || empty($tx['mode']))) {
          $deposits += (int) ($tx['amount'] ?? 0);
        }
      }
    }
  }
  foreach ($db['withdrawals'] as $w) {
    $uid = (string) ($w['userId'] ?? $w['user_id'] ?? '');
    if ($uid !== '' && is_admin_account($db, $uid)) continue;
    if (($w['status'] ?? '') === 'pending') $pendingWd += (int) $w['amount'];
    if (($w['status'] ?? '') === 'approved') $paidWd += (int) $w['amount'];
  }
  foreach ($db['vault'] as $uid => $v) {
    if (is_admin_account($db, (string) $uid)) continue;
    $exposure += (int) ($v['real'] ?? 0);
  }
  foreach ($db['users'] as $uid => $u) {
    if (is_admin_account($db, (string) $uid)) continue;
    $userCount++;
  }
  return [
    'deposits' => $deposits,
    'pending' => $pendingWd,
    'withdrawals' => $paidWd,
    'exposure' => $exposure,
    'profit' => $deposits - $paidWd - $exposure,
    'users' => $userCount,
    // v2340 — personnes qui regardent les courbes EN CE MOMENT (ligne directe du VPS, inscrits + visiteurs).
    'direct' => orolado_direct_count()
  ];
}

/**
 * Nombre de connexions à la ligne directe des prix (serveur-direct/direct.js, accessible seulement en local).
 * Lecture seule, 1 s maximum ; null si le serveur direct ne répond pas (hébergement sans VPS, panne).
 */
function orolado_direct_count(): ?int {
  $ctx = stream_context_create(['http' => ['timeout' => 1.0, 'ignore_errors' => true]]);
  $raw = @file_get_contents('http://127.0.0.1:8092/direct/etat', false, $ctx);
  if (!is_string($raw) || $raw === '') return null;
  $j = json_decode($raw, true);
  return (is_array($j) && isset($j['joueurs'])) ? (int) $j['joueurs'] : null;
}

function alloc_public_id(array &$db): string {
  // Vérification par index (plus de parcours de tous les joueurs). 6 chiffres d'abord ; si ça
  // devient plein (des centaines de milliers de comptes), 8 chiffres.
  for ($i = 0; $i < 60; $i++) {
    $pid = 'ORO-' . (string) ($i < 20 ? random_int(100000, 999999) : random_int(10000000, 99999999));
    if (!orolado_public_id_taken($db, $pid)) return $pid;
  }
  return 'ORO-' . substr((string) time(), -6) . random_int(10, 99);
}

function admin_log(array &$db, string $adminEmail, string $targetPublicId, string $type, int $amount, string $motif): void {
  if (!isset($db['admin_logs']) || !is_array($db['admin_logs'])) $db['admin_logs'] = [];
  array_unshift($db['admin_logs'], [
    'adminEmail' => $adminEmail,
    'targetPublicId' => $targetPublicId,
    'type' => $type,
    'amount' => $amount,
    'motif' => $motif,
    'at' => date('c')
  ]);
  $db['admin_logs'] = array_slice($db['admin_logs'], 0, 500);
}

// Tests locaux uniquement (scripts/test-*.php) : requête fournie par le test, jamais en ligne.
$raw = (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_INPUT'])) ? (string) $GLOBALS['OROLADO_FAKE_INPUT'] : file_get_contents('php://input');
$req = json_decode($raw ?: '', true);
if (!is_array($req)) {
  echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Requête invalide']);
  exit;
}

$action = $req['action'] ?? '';
$token = trim((string) ($req['token'] ?? ''));
if ($token === '') $token = trim((string) ($_COOKIE['oro_token'] ?? ''));

// Limites anti-robots, par adresse e-mail visée et par connexion. Les limites par connexion sont
// larges : beaucoup de joueurs d'un même pays partagent la même adresse (opérateurs mobiles).
// [qui, nombre, par N secondes] — qui : e = e-mail demandé, i = connexion, t = compte connecté.
// Limites par connexion relevées pour le lancement (pubs) : derrière un opérateur mobile, des
// milliers de vrais joueurs arrivent par la même adresse. La vraie protection reste par e-mail / compte.
// placeOrder : anti-robot seulement (120 ordres par 10 s par compte : un trader très rapide passe) ; ce
// n'est pas une limite de mise : un robot qui envoie des centaines d'ordres ne bloque plus le site.
$OROLADO_RATE_RULES = [
  'registerStart'     => [['e', 5, 3600], ['i', 400, 3600]],
  'registerResend'    => [['e', 6, 3600], ['i', 400, 3600]],
  'registerVerify'    => [['e', 20, 3600], ['i', 1500, 3600]],
  'forgotOtpStart'    => [['e', 5, 3600], ['i', 300, 3600]],
  'forgotOtpVerify'   => [['e', 20, 3600], ['i', 1500, 3600]],
  'forgotPasswordSet' => [['e', 10, 3600], ['i', 400, 3600]],
  'passwordOtpStart'  => [['t', 5, 3600], ['i', 300, 3600]],
  'passwordOtpVerify' => [['t', 20, 3600], ['i', 1500, 3600]],
  'passwordChange'    => [['t', 10, 3600]],
  'welcomeEmail'      => [['e', 2, 86400], ['i', 300, 3600]],
  'login'             => [['e', 30, 3600], ['i', 3000, 3600]],
  'googleLogin'       => [['i', 3000, 3600]],
  'defiStatus'        => [['t', 120, 60]],
  'affStatus'         => [['t', 60, 60]],
  'affDaily'          => [['t', 30, 60]],
  'proSetup'          => [['t', 10, 3600]],
  'proInfo'           => [['t', 60, 60]],
  'proPayTo'          => [['t', 10, 3600]],
  'proWithdraw'       => [['t', 20, 3600]],
  'proAuto'           => [['t', 20, 3600]],
  'proSubs'           => [['t', 30, 60]],
  'proLinks'          => [['t', 60, 3600]],
  'affClick'          => [['i', 30, 3600]],
  'affCodeNew'        => [['t', 20, 3600]],
  'affCodeDel'        => [['t', 20, 3600]],
  'topStatus'         => [['t', 60, 60]],
  'bonusStatus'       => [['t', 60, 60]],
  'bonusActivate'     => [['t', 10, 60]],
  'bonusTestDeposit'  => [['t', 10, 60]],
  'giftsStatus'       => [['t', 60, 60]],
  'wheelSpin'         => [['t', 10, 60]],
  'giftsTestDeposit'  => [['t', 10, 60]],
  'xferStatus'        => [['t', 60, 60]],
  'csPlay'            => [['t', 300, 60]],
  'csMulti'           => [['t', 600, 60]],
  'csTry'             => [['i', 300, 60]],
  'csHist'            => [['t', 30, 60]],
  'spList'            => [['i', 120, 60]],
  'predPrice'         => [['i', 60, 60]], // 2026-10-22 : prix actuel (fiche Predict), gardé 30 s par le serveur
  'spBet'             => [['t', 30, 60]],
  'spCashQ'           => [['t', 60, 60]],
  'spCash'            => [['t', 10, 60]],
  'spMine'            => [['t', 30, 60]],
  'spHide'            => [['t', 20, 60]],
  'sbList'            => [['i', 240, 60]],
  'sbMatch'           => [['i', 240, 60]],
  'sbLive'            => [['i', 240, 60]],
  'sbStats'           => [['i', 120, 60]],
  'sbForm'            => [['i', 60, 60]],
  'sbSuggest'         => [['i', 60, 60]],
  'sbUnk'             => [['i', 30, 60]],
  'sbResults'         => [['i', 120, 60]],
  'sbCodeSave'        => [['t', 30, 600], ['i', 400, 600]],
  'sbCodeLoad'        => [['i', 240, 60]],
  'xferSend'          => [['t', 10, 600]],
  'defiActivate'      => [['t', 10, 60]],
  'withdrawOtp'       => [['t', 8, 3600]],
  'withdraw'          => [['t', 30, 3600]],
  'placeOrder'        => [['t', 120, 10]],
];
if (isset($OROLADO_RATE_RULES[$action])) {
  $rlEmail = strtolower(trim((string) ($req['email'] ?? '')));
  foreach ($OROLADO_RATE_RULES[$action] as [$who, $max, $win]) {
    $key = $who === 'e' ? $rlEmail : ($who === 't' ? $token : orolado_client_ip());
    if ($key === '') continue;
    if (!orolado_rate_ok('api_' . strtolower($action) . '_' . $who, $key, $max, $win)) {
      http_response_code(429);
      echo json_encode(['ok' => false, 'server' => true, 'rate' => true, 'reason' => 'Trop de demandes. Réessayez dans un moment.']);
      exit;
    }
  }
}

if ($action === 'geo') {
  $cc = strtoupper(trim((string) (
    $_SERVER['HTTP_CF_IPCOUNTRY']
    ?? $_SERVER['HTTP_X_COUNTRY_CODE']
    ?? $_SERVER['GEOIP_COUNTRY_CODE']
    ?? ''
  )));
  if ($cc === 'XX' || $cc === 'T1' || $cc === 'A1' || $cc === 'A2') $cc = '';
  echo json_encode(['ok' => true, 'server' => true, 'country' => $cc]);
  exit;
}

$db = load_db($file);
orolado_bootstrap_admin($db, $file);

if ($action === 'ping') {
  echo json_encode([
    'ok' => true,
    'server' => true,
    'writable' => is_dir($dir) && is_writable($dir)
  ]);
  exit;
}

if ($action === 'presence') {
  $me = session_user($db, $token);
  if ($me && !empty($me['id'])) {
    // 2026-10-20 (tenue de charge) : envoyé toutes les 20 s par chaque joueur, il réécrivait à chaque fois sous le verrou
    // global et appelait Supabase. Même règle que « me » : « vu en ligne » noté seulement s'il date de 45 s ou plus
    // (le compteur « en ligne » de l'admin regarde 90 s). Écriture sous verrou sur la fiche À JOUR (avant : la copie lue
    // au début de la demande pouvait écraser un changement fait entre-temps sur la fiche du joueur).
    $uidSeen = (string) $me['id'];
    $seenAge = time() - (strtotime((string) ($me['lastSeen'] ?? '')) ?: 0);
    if (function_exists('orolado_note_active')) orolado_note_active($uidSeen); // 2026-12-09 : « 📊 Fréquentation » (joueurs du jour)
    // 2026-12-07 (comptes liés) : l'appareil est aussi retenu ici, seulement s'il est NOUVEAU pour ce joueur (pas d'écriture sinon).
    $devSeen = orolado_req_dev(is_array($req) ? $req : []);
    $devNew = $devSeen !== '' && !in_array($devSeen, array_filter((array) ($me['devices'] ?? []), 'is_string'), true);
    if ($seenAge >= 45 || $devNew) {
      with_db_lock(function ($box) use ($uidSeen, $devSeen, $seenAge) {
        if (!isset($box->db['users'][$uidSeen]) || !is_array($box->db['users'][$uidSeen])) return ['ok' => true, 'skip_write' => true];
        $changed = orolado_note_device($box->db, $uidSeen, $devSeen);
        if ($seenAge >= 45) { $box->db['users'][$uidSeen]['lastSeen'] = date('c'); $changed = true; }
        return $changed ? ['ok' => true] : ['ok' => true, 'skip_write' => true];
      });
      if (function_exists('supabase_touch_last_seen')) {
        supabase_touch_last_seen($uidSeen);
      }
    }
  }
  echo json_encode(['ok' => true, 'server' => true]);
  exit;
}

// v2409 — Défi OROLADO (defi_lib.php) : état du défi du joueur, activation. Lit les trades réglés,
// paie la récompense une seule fois. Visible seulement du compte admin tant que le propriétaire
// n'a pas validé (OROLADO_DEFI_PUBLIC=1).
// 2026-12-11 : dépôts à envoyer à Facebook par le téléphone (orolado_fb_pend, sans clé de l'API Conversions)
if ($action === 'affCur') { // 2026-12-30 : monnaie choisie par l'admin pour un compte démo affilié
  $me = session_user($db, $token);
  $out = ['ok' => true, 'server' => true, 'cur' => 'off', 'cc' => ''];
  if ($me && !empty($me['id'])) {
    $mid = (string) $me['id'];
    // $db['users'] est une table « fiches » (objet) : on passe par la liste des comptes affiliés, puis par l'id direct
    $cands = array_values(array_unique(array_merge([$mid], array_map('strval', (array) ($db['partnerIds'] ?? [])))));
    foreach ($cands as $k) {
      $u = $db['users'][$k] ?? null;
      if (!is_array($u) || empty($u['partner'])) continue;
      $mm = strtolower((string) ($me['email'] ?? ''));
      if ((string) $k === $mid || (string) ($u['sbId'] ?? '') === $mid || (string) ($u['id'] ?? '') === $mid || ($mm !== '' && strtolower((string) ($u['email'] ?? '')) === $mm)) { $out['cur'] = (string) ($u['affCur'] ?? 'off'); $out['cc'] = (string) ($u['countryCode'] ?? ''); break; }
    }
  }
  echo json_encode($out); exit;
}

if ($action === 'fbPend' || $action === 'fbAck') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']); exit; }
  try {
    $refs = $action === 'fbAck' ? array_slice(array_map('strval', (array) ($req['refs'] ?? [])), 0, 20) : null;
    $res = function_exists('orolado_fb_pend') ? orolado_fb_pend($db, (string) $me['id'], $refs) : ['ok' => true, 'list' => []];
  } catch (Throwable $eFb) { $res = ['ok' => true, 'list' => []]; }
  echo json_encode(['server' => true] + $res);
  exit;
}

if ($action === 'defiStatus' || $action === 'defiActivate') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  if (!function_exists('orolado_defi_status')) {
    echo json_encode(['ok' => true, 'server' => true, 'enabled' => false]);
    exit;
  }
  try {
    $res = orolado_defi_status($db, $me, $action === 'defiActivate');
  } catch (Throwable $eDefi) {
    error_log('OROLADO defi ' . $eDefi->getMessage());
    $res = ['ok' => false, 'reason' => 'Défi indisponible'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

// Inviter un ami (aff_lib.php + aff_rev_lib.php) : lien du joueur, ses amis, ses gains (part de revenu 60 %, à vie).
if ($action === 'affStatus') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  if (!function_exists('orolado_aff_status')) {
    echo json_encode(['ok' => true, 'server' => true, 'enabled' => false]);
    exit;
  }
  try {
    // v2492 : heure du téléphone (périodes) + recherche d'un ami parmi tous (affichage seulement).
    $res = orolado_aff_status($db, $me, ['tz' => (int) ($req['tz'] ?? 0), 'q' => substr((string) ($req['q'] ?? ''), 0, 20)]);
    // 2026-12-01 : inscriptions avec un code valide mais NON comptées (raison), pour que le partenaire sache pourquoi
    if (!empty($res['ok']) && function_exists('orolado_aff_refused_list')) { $res['refused'] = array_map(static fn($v) => ['at' => (string) ($v['a'] ?? ''), 'w' => (string) ($v['w'] ?? ''), 'c' => (string) ($v['c'] ?? '')], orolado_aff_refused_list($db, (string) $me['id'], 20)); }
  } catch (Throwable $eAff) {
    error_log('OROLADO aff ' . $eAff->getMessage());
    $res = ['ok' => false, 'reason' => 'Indisponible'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

// 2026-11-29 — site partenaires (partenaires/) : statistiques jour par jour (lecture seule, partners_lib.php).
if ($action === 'affDaily') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']); exit; }
  $res = ['ok' => false, 'reason' => 'Indisponible'];
  try {
    if (function_exists('orolado_partner_daily')) $res = orolado_partner_daily($db, $me, (int) ($req['tz'] ?? 0), (int) ($req['days'] ?? 30));
    // nom, e-mail et ID affichés dans le menu du site partenaires (rien d'autre)
    if (!empty($res['ok'])) $res['me'] = ['displayName' => (string) ($me['displayName'] ?? ''), 'email' => (string) ($me['email'] ?? ''), 'publicId' => (string) ($me['publicId'] ?? '')];
  } catch (Throwable $eDy) { error_log('OROLADO affDaily ' . $eDy->getMessage()); $res = ['ok' => false, 'reason' => 'Indisponible']; }
  echo json_encode(['server' => true] + $res);
  exit;
}

// 2026-11-29 — PARTENAIRE PRO (site partenaires, partners_lib.php) : compte à part, retraits vers un compte joueur choisi.
if (in_array($action, ['proSetup', 'proInfo', 'proPayTo', 'proWithdraw', 'proAuto', 'proSubs', 'proLinks'], true)) {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']); exit; }
  $out = $action === 'proInfo' ? ['ok' => true] : ['ok' => false, 'reason' => 'Indisponible'];
  try {
    if (!function_exists('orolado_pro_setup')) throw new RuntimeException('partners_lib');
    if ($action === 'proSetup') $out = orolado_pro_setup($db, $me, substr((string) ($req['mgr'] ?? ''), 0, 24));
    elseif ($action === 'proPayTo') $out = orolado_pro_set_payto($db, $me, substr((string) ($req['email'] ?? ''), 0, 120), (string) ($req['password'] ?? ''));
    elseif ($action === 'proAuto') $out = orolado_pro_set_auto($db, $me, !empty($req['on']));
    elseif ($action === 'proWithdraw') $out = orolado_pro_withdraw($db, (string) $me['id'], (float) ($req['amount'] ?? 0), false);
    elseif ($action === 'proSubs') $out = orolado_aff_is_pro((string) $me['id'], $db) ? ['ok' => true] + orolado_pro_subs_view($db, (string) $me['id']) : ['ok' => false, 'reason' => 'notpro'];
    elseif ($action === 'proLinks') $out = orolado_pro_links($db, (string) $me['id'], (string) ($req['op'] ?? 'list'), is_array($req['link'] ?? null) ? $req['link'] : [], (string) ($req['id'] ?? ''));
    if ($action !== 'proSubs' && $action !== 'proLinks') {
      // état complet renvoyé après chaque action (le site partenaires se met à jour d'un coup)
      $isPro = orolado_aff_is_pro((string) $me['id'], $db);
      $out['pro'] = $isPro;
      $out['can'] = $isPro ? '' : orolado_pro_can_setup($db, $me);
      if ($isPro) $out['wallet'] = orolado_pro_wallet($db, (string) $me['id']);
      if ($action === 'proInfo') $out['ok'] = true;
    }
  } catch (Throwable $ePro) { error_log('OROLADO pro ' . $ePro->getMessage()); $out = ['ok' => false, 'reason' => 'Indisponible']; }
  echo json_encode(['server' => true] + $out, JSON_UNESCAPED_UNICODE);
  exit;
}

// Codes promo personnalisés de l'affilié (créer / supprimer, max 5).
if ($action === 'affCodeNew' || $action === 'affCodeDel') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']); exit; }
  $uid = (string) $me['id'];
  $raw = substr((string) ($req['code'] ?? ''), 0, 24);
  $out = ['ok' => false, 'reason' => 'Indisponible'];
  try {
    if ($action === 'affCodeNew' && function_exists('orolado_aff_code_create')) $out = orolado_aff_code_create($db, $uid, $raw);
    else if ($action === 'affCodeDel' && function_exists('orolado_aff_code_delete')) $out = orolado_aff_code_delete($uid, $raw, $db);
  } catch (Throwable $eCc) { error_log('OROLADO affcode ' . $eCc->getMessage()); $out = ['ok' => false, 'reason' => 'Indisponible']; }
  if (function_exists('orolado_aff_codes')) $out['codes'] = orolado_aff_codes($uid, $db); // 2026-11-21 : codes de toutes ses fiches
  echo json_encode(['server' => true] + $out);
  exit;
}

// v2414 — clic sur un lien d'invitation (visiteur, sans compte) : compté une fois par jour et par téléphone.
if ($action === 'affClick') {
  $okC = false;
  if (function_exists('orolado_aff_click')) {
    try { $okC = orolado_aff_click((string) ($req['ami'] ?? ''), (string) ($req['device'] ?? '')); } catch (Throwable $eC) { $okC = false; }
  }
  echo json_encode(['ok' => true, 'server' => true, 'counted' => $okC]);
  exit;
}

// v2690 — CASINO (casino_lib.php) : jeux tirés et payés par le serveur. Visiteur : « essai » sans argent (csTry).
// v2690 — PARIS SPORTIFS manuels (sports_lib.php) : liste publique, coupon (connecté), mes paris.
// 2026-10-22 — PARIS AUTOMATIQUES (sb_lib.php, étape 1 : football avant-match) : lecture des fichiers locaux SEULEMENT ;
// les lectures de l'API se font APRÈS la réponse (sb_after_response). Admin seul tant que « Public » est éteint.
// 2026-10-22 (étape 3) — sbLive : matchs EN DIRECT (fichier live.json ; lectures /odds/live et /fixtures?live=all APRÈS la réponse,
// seulement s'il y a de la demande).
// 2026-10-22 — sbStats : statistiques d'un match en direct (onglet « Informations »), lecture gardée ≥ 60 s par match.
// 2026-10-23 — sbUnk : noms des paris du fournisseur que le site ne lit pas encore (diagnostic public, noms seulement, aucune clé)
if ($action === 'sbUnk') {
  $stU = function_exists('sb_state') ? sb_state() : [];
  $rawU = [];
  if (!empty($req['raw']) && function_exists('sb_dir')) foreach (['pre' => 'raw-pre.json', 'live' => 'raw-live.json'] as $kU => $fU) { $jU = json_decode((string) @file_get_contents(sb_dir() . DIRECTORY_SEPARATOR . $fU), true); if (is_array($jU)) $rawU[$kU] = $jU; } // échantillon brut des cotes d'un match (forme exacte des paris)
  echo json_encode(['ok' => true, 'server' => true, 'unk' => (array) ($stU['unk'] ?? []), 'unkLive' => (array) ($stU['unkLive'] ?? []), 'unkOther' => (array) ($stU['ounk'] ?? [])] + ($rawU ? ['raw' => $rawU] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
// 2026-11-23 — forme des équipes et face-à-face d'un match (sb_form)
// 2026-11-23 — coupons proposés par le système (sb_suggest)
if ($action === 'sbSuggest') {
  if (!function_exists('sb_suggest')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $token !== '' ? session_user($db, $token) : null;
  try { $res = sb_suggest($me ?: null, (int) ($req['tz'] ?? 0)); }
  catch (Throwable $eSb) { error_log('OROLADO sbSuggest ' . $eSb->getMessage()); $res = ['ok' => false, 'reason' => 'busy']; }
  echo json_encode(['server' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
if ($action === 'sbForm') {
  if (!function_exists('sb_form')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $token !== '' ? session_user($db, $token) : null;
  try { $res = sb_form($me ?: null, (string) ($req['id'] ?? '')); }
  catch (Throwable $eSb) { error_log('OROLADO sbForm ' . $eSb->getMessage()); $res = ['ok' => false, 'reason' => 'busy']; }
  echo json_encode(['server' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
if ($action === 'sbStats') {
  if (!function_exists('sb_live_stats_api')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $token !== '' ? session_user($db, $token) : null;
  try { $res = sb_live_stats_api($me ?: null, (string) ($req['id'] ?? '')); }
  catch (Throwable $eSb) { error_log('OROLADO sbStats ' . $eSb->getMessage()); $res = ['ok' => false, 'reason' => 'busy']; }
  echo json_encode(['server' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
// 2026-11-28 (propriétaire) : MATCHS VIRTUELS (virt_lib.php) — journée en cours, suivante, résultats, classement ; équipes une fois
if ($action === 'vfState') {
  if (!function_exists('vf_view') || !function_exists('sb_visible')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $token !== '' ? session_user($db, $token) : null;
  if (!sb_visible($me ?: null)) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  try { $res = vf_view(0, !empty($req['lite']), (int) ($req['cs'] ?? 0)); if (!empty($req['teams'])) $res['teams'] = vf_teams(); } // lite : sans historique (relectures toutes les 3 s)
  catch (Throwable $eVf) { error_log('OROLADO vf ' . $eVf->getMessage()); $res = ['ok' => false, 'reason' => 'busy']; }
  if (function_exists('sb_after_response')) sb_after_response(); // règlement des journées virtuelles finies (après la réponse)
  echo json_encode(['server' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
if ($action === 'sbList' || $action === 'sbMatch' || $action === 'sbLive' || $action === 'sbResults') {
  if (!function_exists('sb_list')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $token !== '' ? session_user($db, $token) : null;
  try {
    if ($action === 'sbResults' && isset($req['id']) && function_exists('sb_res_match')) $res = sb_res_match($me ?: null, (string) $req['id']); else // 2026-10-23 : fiche d'un match terminé
    if ($action === 'sbResults') $res = sb_results_list($me ?: null, $req['day'] ?? 0, (int) ($req['tz'] ?? 0), 0, isset($req['date']) ? (string) $req['date'] : null); else // 2026-10-22 : résultats (fichiers locaux)
    $res = $action === 'sbList' ? sb_list($me ?: null, $req['day'] ?? 0, (int) ($req['tz'] ?? 0), 0, !empty($req['cnt']), preg_match('/^[a-z]{2,16}$/', (string) ($req['sport'] ?? '')) ? (string) $req['sport'] : 'foot') : ($action === 'sbLive' ? sb_live_list($me ?: null) : sb_match($me ?: null, (string) ($req['id'] ?? '')));
  } catch (Throwable $eSb) {
    error_log('OROLADO sb ' . $eSb->getMessage());
    $res = ['ok' => false, 'reason' => 'busy'];
  }
  if (function_exists('sb_after_response')) sb_after_response();
  echo json_encode(['server' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
// 2026-10-22 (étape 2) — CODE DE COUPON : enregistrer les choix du ticket (pas la mise) sous un code de 6 lettres (7 jours) ;
// charger un code (visiteur aussi) → choix avec les cotes ACTUELLES ; sans code, {sel} relit les cotes du ticket.
if ($action === 'sbCodeSave' || $action === 'sbCodeLoad') {
  if (!function_exists('sb_code_save')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $token !== '' ? session_user($db, $token) : null;
  $selIn = is_array($req['sel'] ?? null) ? $req['sel'] : null;
  try {
    $res = $action === 'sbCodeSave' ? sb_code_save($me ?: null, $selIn ?? []) : sb_code_load($me ?: null, (string) ($req['code'] ?? ''), 0, isset($req['code']) ? null : $selIn);
  } catch (Throwable $eSb) {
    error_log('OROLADO sbcode ' . $eSb->getMessage());
    $res = ['ok' => false, 'reason' => 'busy'];
  }
  echo json_encode(['server' => true] + $res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
// 2026-10-22 — prédictions « Predict » : prix ACTUEL d'un actif crypto pour la fiche (lu par le serveur, gardé 30 s)
if ($action === 'predPrice') {
  $res = function_exists('pred_price') ? pred_price((string) ($req['asset'] ?? '')) : ['ok' => false, 'reason' => 'off'];
  echo json_encode(['server' => true] + $res);
  exit;
}
if ($action === 'spList' || $action === 'spBet' || $action === 'spMine' || $action === 'spHide' || $action === 'spCashQ' || $action === 'spCash') {
  if (!function_exists('sp_bet')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  if (function_exists('sb_after_response')) sb_after_response(); // import / résultats SB après la réponse (au plus 1 fois / min)
  if ($action === 'spList') { echo json_encode(['ok' => true, 'server' => true, 'events' => sp_public_events()]); exit; }
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'login']); exit; }
  if (in_array(strtolower((string) ($me['role'] ?? '')), ['suspended', 'banned', 'deleted'], true)) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'suspended']); exit; }
  try {
    if ($action === 'spMine') $res = ['ok' => true, 'bets' => sp_my_bets((string) $me['id'])];
    elseif ($action === 'spCashQ') $res = sp_co_quotes($me, is_array($req['ids'] ?? null) ? $req['ids'] : []); // 2026-11-23 : offres de cash out
    elseif ($action === 'spCash') $res = sp_cash_out($db, $me, (string) ($req['id'] ?? ''), (float) ($req['amt'] ?? 0)); // 2026-11-23 : encaisser
    elseif ($action === 'spHide') $res = sp_hide_bets((string) $me['id'], is_array($req['ids'] ?? null) ? $req['ids'] : []); // 2026-10-25 : effacer des paris terminés de « Mes paris »
    else $res = sp_bet($db, $me, (string) ($req['mode'] ?? 'real'), (float) ($req['stake'] ?? 0), is_array($req['sel'] ?? null) ? $req['sel'] : [], 0, (string) ($req['acc'] ?? 'none')); // 2026-10-21 : réglage « si la cote change »
  } catch (Throwable $eSp) {
    error_log('OROLADO sports ' . $eSp->getMessage());
    $res = ['ok' => false, 'reason' => 'busy'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

if ($action === 'csPlay' || $action === 'csMulti' || $action === 'csTry' || $action === 'csHist') {
  if (!function_exists('casino_play')) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'off']); exit; }
  $me = $action === 'csTry' ? null : session_user($db, $token);
  if ($action !== 'csTry' && (!$me || empty($me['id']))) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'login']); exit; }
  if ($me && in_array(strtolower((string) ($me['role'] ?? '')), ['suspended', 'banned', 'deleted'], true)) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'suspended']); exit; }
  try {
    $game = (string) ($req['game'] ?? '');
    $p = is_array($req['p'] ?? null) ? $req['p'] : [];
    if ($action === 'csHist') $res = ['ok' => true, 'h' => casino_history((string) $me['id'])];
    elseif ($action === 'csMulti') $res = casino_multi($db, $me, $game, (string) ($req['act'] ?? ''), (string) ($req['mode'] ?? 'real'), (float) ($req['stake'] ?? 0), $p);
    else $res = casino_play($db, $me, $game, (string) ($req['mode'] ?? 'real'), (float) ($req['stake'] ?? 0), $p);
  } catch (Throwable $eCs) {
    error_log('OROLADO casino ' . $eCs->getMessage());
    $res = ['ok' => false, 'reason' => 'busy'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

// v2689 — Envoyer de l'argent à un ami (transfer_lib.php) : seulement l'argent de ses VRAIS dépôts ; l'ami mise ×2.
if (($action === 'xferSend') && function_exists('orolado_is_partner') && ($xMe = orolado_session_user($db, $token)) && orolado_is_partner($db, (string) ($xMe['id'] ?? ''))) { echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Envoi indisponible sur ce compte.']); exit; } // v3628
if ($action === 'xferStatus' || $action === 'xferSend') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'login']);
    exit;
  }
  if (!function_exists('orolado_xfer_status')) {
    echo json_encode(['ok' => true, 'server' => true, 'enabled' => false]);
    exit;
  }
  try {
    require_once __DIR__ . '/live_lib.php';
    if ($action === 'xferSend') {
      $oid = function_exists('live_norm_oro_id') ? live_norm_oro_id((string) ($req['to'] ?? '')) : '';
      $to = $oid !== '' ? live_who($oid) : null;
      if (!$to) {
        $res = ['ok' => false, 'reason' => 'notFound'];
      } else {
        $res = orolado_xfer_send($db, $me, $to, (float) ($req['amount'] ?? 0));
        if (!empty($res['ok'])) {
          // Message automatique dans leur conversation Live (l'ami voit tout de suite qui lui a envoyé).
          try { live_dm_send((string) $me['id'], (string) $to['uid'], '💸 +' . number_format((float) $res['amount'], 2, ',', ' ') . ' $'); } catch (Throwable $eDm) { /* jamais bloquant */ }
          // 2026-10-19 : l'ami est prévenu (notification + e-mail), avec le nom de celui qui envoie
          try { require_once __DIR__ . '/notify_lib.php'; orolado_notify_player((string) $to['uid'], 'xfer', (float) $res['amount'], trim((string) ($me['displayName'] ?? '')) !== '' ? (string) $me['displayName'] : (string) ($me['publicId'] ?? 'OROLADO')); } catch (Throwable $eNt) { /* jamais bloquant */ }
          $res += orolado_xfer_status(load_db(), $me);
        }
      }
    } else {
      $res = orolado_xfer_status($db, $me);
    }
  } catch (Throwable $eX) {
    error_log('OROLADO xfer ' . $eX->getMessage());
    $res = ['ok' => false, 'reason' => 'busy'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

// v2689 — Cadeaux : roue (1 tour par vrai dépôt de 10 $+, 1 par jour) et grande jauge (gifts_lib.php).
if ($action === 'giftsStatus' || $action === 'wheelSpin' || $action === 'giftsTestDeposit') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'login']);
    exit;
  }
  if (!function_exists('orolado_gifts_status')) {
    echo json_encode(['ok' => true, 'server' => true, 'enabled' => false]);
    exit;
  }
  try {
    if ($action === 'giftsTestDeposit') orolado_gifts_test_deposit($me, (float) ($req['amount'] ?? 0));
    $res = orolado_gifts_status($db, $me, $action === 'wheelSpin');
  } catch (Throwable $eGift) {
    error_log('OROLADO gifts ' . $eGift->getMessage());
    $res = ['ok' => false, 'reason' => 'busy'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

// v2417 — Bonus dépôt de la semaine (bonus_lib.php) : +10 % d'un dépôt de 100 $ ou plus, rempli en jouant.
if ($action === 'bonusStatus' || $action === 'bonusActivate' || $action === 'bonusTestDeposit') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  if (!function_exists('orolado_bonus_status')) {
    echo json_encode(['ok' => true, 'server' => true, 'enabled' => false]);
    exit;
  }
  try {
    // Compte admin seulement (test) : dépôt simulé, aucun argent réel ne bouge.
    if ($action === 'bonusTestDeposit') orolado_bonus_test_deposit($me, (float) ($req['amount'] ?? 0));
    $res = orolado_bonus_status($db, $me, $action === 'bonusActivate');
  } catch (Throwable $eBon) {
    error_log('OROLADO bonus ' . $eBon->getMessage());
    $res = ['ok' => false, 'reason' => 'Indisponible'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

// v2414 — Classement DÉMO de la semaine (top_lib.php) : lecture seule des trades réglés.
if ($action === 'topStatus') {
  $me = session_user($db, $token);
  if (!$me || empty($me['id'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  if (!function_exists('orolado_top_status')) {
    echo json_encode(['ok' => true, 'server' => true, 'enabled' => false]);
    exit;
  }
  try {
    $res = orolado_top_status($db, $me, !empty($req['prev']));
  } catch (Throwable $eTop) {
    error_log('OROLADO top ' . $eTop->getMessage());
    $res = ['ok' => false, 'reason' => 'Indisponible'];
  }
  echo json_encode(['server' => true] + $res);
  exit;
}

if ($action === 'ensureAdmin') {
  orolado_deny_admin();
}

if ($action === 'registerStart') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  $displayName = trim((string) ($req['displayName'] ?? ''));
  $phone = preg_replace('/\D/', '', (string) ($req['phone'] ?? ''));
  $countryCode = preg_replace('/[^\d+]/', '', (string) ($req['countryCode'] ?? '+225'));
  // Vrai pays du joueur (avant : +225 par défaut pour tout le monde → tout le monde « Côte d'Ivoire »).
  $countryIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')) ?? '');
  if (strlen($countryIso) !== 2 || in_array($countryIso, ['XX', 'T1'], true)) $countryIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($req['countryIso'] ?? '')) ?? '');
  if (strlen($countryIso) !== 2 || in_array($countryIso, ['XX', 'T1'], true)) $countryIso = '';
  $passwordHash = trim((string) ($req['passwordHash'] ?? ''));
  $trafficSource = strtolower(trim((string) ($req['trafficSource'] ?? 'direct')));
  if ($trafficSource === '') $trafficSource = 'direct';
  $trafficMedium = strtolower(trim((string) ($req['trafficMedium'] ?? '')));
  $trafficCampaign = strtolower(trim((string) ($req['trafficCampaign'] ?? '')));
  $trafficReferrer = strtolower(trim((string) ($req['trafficReferrer'] ?? '')));
  if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Adresse e-mail invalide', 'field' => 'regEmail']);
    exit;
  }
  if (orolado_is_reserved_admin_email($email)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Un compte existe déjà avec cet e-mail', 'field' => 'regEmail']);
    exit;
  }
  $blocked = orolado_identity_block($db, $email, $phone);
  if ($blocked) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Cet e-mail ne peut plus être utilisé pour une inscription.', 'field' => 'regEmail']);
    exit;
  }
  // v2673 : appareil d'un compte suspendu → plus de nouveau compte (message neutre).
  if (orolado_trace_block($db, orolado_req_dev($req), '', '')) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Inscription impossible pour le moment.', 'field' => 'regEmail']);
    exit;
  }
  if (strlen($displayName) < 2 || strlen($displayName) > 32) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Indiquez votre nom ou pseudo (2 caractères min.)', 'field' => 'regName']);
    exit;
  }
  // Téléphone optionnel (plus collecté à l’inscription).
  if (strlen($phone) > 0 && (strlen($phone) < 8 || strlen($phone) > 12)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Numéro de téléphone invalide', 'field' => 'regPhone']);
    exit;
  }
  if (strlen($passwordHash) < 16) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Mot de passe invalide', 'field' => 'regPass']);
    exit;
  }
  if (find_user($db, $email)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Un compte existe déjà avec cet e-mail', 'field' => 'regEmail']);
    exit;
  }
  // Ancienne adresse d'un compte (remplacée par une autre) : réservée pour toujours.
  if (orolado_retired_email_owner($db, $email) !== '') {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Cette adresse e-mail a déjà été utilisée et ne peut plus servir.', 'field' => 'regEmail']);
    exit;
  }
  orolado_purge_expired_pending($db);
  orolado_pending_regs($db);
  $pending =& $db['pendingRegistrations'];
  if (!orolado_is_map($pending)) $pending = [];
  $prev = $pending[$email] ?? null;
  $now = time();
  if (is_array($prev) && !empty($prev['lastSentAt']) && ($now - (int) $prev['lastSentAt']) < OROLADO_OTP_RESEND_COOLDOWN) {
    $wait = OROLADO_OTP_RESEND_COOLDOWN - ($now - (int) $prev['lastSentAt']);
    echo json_encode([
      'ok' => false,
      'server' => true,
      'reason' => 'Patientez ' . $wait . ' s avant de relancer.',
      'retryIn' => $wait,
      'cooldown' => true,
      'field' => 'regEmail',
      'pendingOtp' => true,
      'email' => $email,
      'resendIn' => $wait
    ]);
    exit;
  }
  $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $pending[$email] = [
    'displayName' => $displayName,
    'email' => $email,
    'phone' => $phone,
    'countryCode' => $countryCode !== '' ? $countryCode : '+225',
    'country' => $countryIso,
    'passwordHash' => $passwordHash,
    'trafficSource' => $trafficSource,
    'trafficMedium' => $trafficMedium,
    'trafficCampaign' => $trafficCampaign,
    'trafficReferrer' => $trafficReferrer,
    'codeHash' => orolado_otp_hash($email, $code),
    'expiresAt' => $now + OROLADO_REG_OTP_TTL,
    'lastSentAt' => $now,
    'attempts' => 0,
    'createdAt' => date('c'),
    'createdAtTs' => $now,
    'sessionExpiresAt' => $now + OROLADO_OTP_PENDING_KEEP,
    'prevHashes' => []
  ];
  $db['pendingRegistrations'] = $pending;
  save_db($file, $db);
  ignore_user_abort(true);
  $sent = brevo_send_otp($email, $code);
  if (empty($sent['ok'])) {
    // 2026-11-15 (propriétaire) : le CODE par e-mail reste OBLIGATOIRE (pas de faux e-mails). Brevo en panne → admin prévenu.
    if (function_exists('orolado_rate_ok') && orolado_rate_ok('otp_mail_down', 'all', 1, 3600) && function_exists('orolado_health_event')) {
      try { orolado_health_event('E-mails', '📧 Brevo n’envoie pas les codes d’inscription (' . substr((string) ($sent['reason'] ?? 'erreur'), 0, 120) . '). Vérifie Brevo.', 'warn'); } catch (Throwable $eH) { /* jamais bloquant */ }
    }
    echo json_encode(['ok' => false, 'server' => true, 'reason' => $sent['reason'] ?? 'Impossible d’envoyer le code. Réessayez.']);
    exit;
  }
  $pending[$email]['expiresAt'] = time() + OROLADO_REG_OTP_TTL;
  $pending[$email]['lastSentAt'] = time();
  $db['pendingRegistrations'] = $pending;
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'pendingOtp' => true, 'email' => $email, 'expiresIn' => OROLADO_REG_OTP_TTL, 'resendIn' => OROLADO_OTP_RESEND_UI]);
  exit;
}

if ($action === 'registerResend') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  orolado_purge_expired_pending($db);
  $row = $db['pendingRegistrations'][$email] ?? null;
  if (!is_array($row)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré', 'expired' => true]);
    exit;
  }
  $now = time();
  if (!empty($row['lastSentAt']) && ($now - (int) $row['lastSentAt']) < OROLADO_OTP_RESEND_COOLDOWN) {
    $wait = OROLADO_OTP_RESEND_COOLDOWN - ($now - (int) $row['lastSentAt']);
    echo json_encode([
      'ok' => false,
      'server' => true,
      'reason' => 'Patientez ' . $wait . ' s avant de relancer.',
      'retryIn' => $wait,
      'cooldown' => true
    ]);
    exit;
  }
  $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  orolado_otp_remember_prev($row);
  $row['codeHash'] = orolado_otp_hash($email, $code);
  $row['expiresAt'] = $now + OROLADO_REG_OTP_TTL;
  $row['lastSentAt'] = $now;
  $row['attempts'] = 0;
  $row['sessionExpiresAt'] = $now + OROLADO_OTP_PENDING_KEEP;
  $db['pendingRegistrations'][$email] = $row;
  save_db($file, $db);
  ignore_user_abort(true);
  $sent = brevo_send_otp($email, $code);
  if (empty($sent['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => $sent['reason'] ?? 'Envoi impossible']);
    exit;
  }
  $row['expiresAt'] = time() + OROLADO_REG_OTP_TTL;
  $row['lastSentAt'] = time();
  $db['pendingRegistrations'][$email] = $row;
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'resendIn' => OROLADO_OTP_RESEND_UI, 'expiresIn' => OROLADO_REG_OTP_TTL]);
  exit;
}

if ($action === 'registerVerify') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  $code = preg_replace('/\D/', '', (string) ($req['code'] ?? ''));
  orolado_purge_expired_pending($db);
  $row = $db['pendingRegistrations'][$email] ?? null;
  if (!is_array($row)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré', 'expired' => true]);
    exit;
  }
  $now = time();
  $attempts = (int) ($row['attempts'] ?? 0);
  // 2026-12-12 (propriétaire) : l'inscription en attente n'est plus jamais effacée ici (avant : code périmé ou 8 essais
  // → tout effacé, « Renvoyer le code » ne marchait plus, le joueur devait tout recommencer). Le code est seulement
  // rendu inutilisable ; « Renvoyer le code » en donne un nouveau (et remet les essais à zéro).
  if ($attempts >= 8) {
    if (!empty($row['codeHash']) || !empty($row['prevHashes'])) {
      $row['codeHash'] = ''; $row['prevHashes'] = []; $row['expiresAt'] = 0;
      $db['pendingRegistrations'][$email] = $row;
      save_db($file, $db);
    }
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré', 'expired' => true]);
    exit;
  }
  if (!orolado_otp_row_match($row, $email, $code)) {
    if (!orolado_otp_row_alive($row)) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré', 'expired' => true]);
      exit;
    }
    $row['attempts'] = $attempts + 1;
    $db['pendingRegistrations'][$email] = $row;
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code incorrect']);
    exit;
  }
  $phoneRow = (string) ($row['phone'] ?? '');
  $devReg = orolado_req_dev($req);
  $created = with_db_lock(function ($box) use ($email, $row, $SECRET, $phoneRow, $devReg) {
    $locked =& $box->db;
    if (find_user($locked, $email) || orolado_identity_block($locked, $email, $phoneRow) || orolado_trace_block($locked, $devReg, '', '')) {
      unset($locked['pendingRegistrations'][$email]);
      return ['ok' => false, 'reason' => 'Cet e-mail ne peut plus être utilisé pour une inscription.'];
    }
    $uid = 'u_' . bin2hex(random_bytes(8));
    $user = [
      'id' => $uid,
      'displayName' => (string) ($row['displayName'] ?? 'Membre'),
      'email' => $email,
      'phone' => $phoneRow,
      'countryCode' => (string) ($row['countryCode'] ?? '+225'),
      'country' => (string) ($row['country'] ?? ''),
      'passwordHash' => (string) ($row['passwordHash'] ?? ''),
      'role' => 'user',
      'createdAt' => date('c'),
      'mode' => 'demo',
      'assetId' => 'v100',
      'duration' => 10,
      'trades' => 0,
      'wins' => 0,
      'realTrades' => 0,
      'realStakeVolume' => 0,
      'realDepositTotal' => 0,
      'trafficSource' => (string) ($row['trafficSource'] ?? 'direct'),
      'trafficMedium' => (string) ($row['trafficMedium'] ?? ''),
      'trafficCampaign' => (string) ($row['trafficCampaign'] ?? ''),
      'trafficReferrer' => (string) ($row['trafficReferrer'] ?? ''),
      'publicId' => alloc_public_id($locked),
      'transactions' => [],
      'positions' => []
    ];
    if ($devReg !== '') $user['devices'] = [$devReg];
    $vault = ['demo' => 1000000, 'real' => 0];
    $locked['users'][$uid] = $user;
    $locked['vault'][$uid] = $vault;
    unset($locked['pendingRegistrations'][$email]);
    $tok = make_token($uid, $SECRET);
    $locked['sessions'][$tok] = orolado_new_session($uid);
    return ['ok' => true, 'user' => $user, 'vault' => $vault, 'token' => $tok];
  });
  if (empty($created['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => $created['reason'] ?? 'Inscription impossible']);
    exit;
  }
  $user = $created['user'];
  $vault = $created['vault'];
  $tok = $created['token'];
  orolado_set_session_cookie($tok);
  $db = load_db($file);
  if (function_exists('orolado_meta_capi_registration')) orolado_meta_capi_registration((array) $user); // 2026-11-15 : inscription → Facebook (serveur)
  if (function_exists('orolado_aff_attach') && !empty($req['ami'])) {
    try { orolado_aff_attach($db, (string) $user['id'], (string) $req['ami']); } catch (Throwable $eAff) { error_log('OROLADO aff attach ' . $eAff->getMessage()); }
  }
  $welcome = ['ok' => false];
  if (!brevo_welcome_already_sent($db, $email)) {
    $welcome = brevo_send_welcome($email, (string) $user['displayName']);
    if (!empty($welcome['ok'])) {
      brevo_mark_welcome_sent($db, $email);
      save_db($file, $db);
    }
  }
  echo json_encode([
    'ok' => true,
    'server' => true,
    'user' => orolado_public_user($user, $db),
    'vault' => $vault,
    'token' => $tok,
    'welcome' => !empty($welcome['ok'])
  ]);
  exit;
}

if ($action === 'passwordOtpStart') {
  $me = session_user($db, $token);
  if (!$me) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  $email = strtolower(trim((string) ($me['email'] ?? '')));
  if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Adresse e-mail invalide']);
    exit;
  }
  if (!isset($db['pendingPasswordOtps']) || !orolado_is_map($db['pendingPasswordOtps'])) $db['pendingPasswordOtps'] = [];
  $prev = $db['pendingPasswordOtps'][$email] ?? null;
  $now = time();
  if (is_array($prev) && !empty($prev['lastSentAt']) && ($now - (int) $prev['lastSentAt']) < OROLADO_OTP_RESEND_COOLDOWN) {
    $wait = OROLADO_OTP_RESEND_COOLDOWN - ($now - (int) $prev['lastSentAt']);
    echo json_encode([
      'ok' => false,
      'server' => true,
      'reason' => 'Patientez ' . $wait . ' s avant de relancer.',
      'retryIn' => $wait,
      'cooldown' => true
    ]);
    exit;
  }
  $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $prevRow = is_array($prev) ? $prev : [];
  orolado_otp_remember_prev($prevRow);
  $db['pendingPasswordOtps'][$email] = [
    'userId' => (string) ($me['id'] ?? ''),
    'codeHash' => orolado_otp_hash($email, $code),
    'expiresAt' => $now + OROLADO_OTP_TTL,
    'lastSentAt' => $now,
    'attempts' => 0,
    'verified' => false,
    'otpToken' => '',
    'prevHashes' => $prevRow['prevHashes'] ?? []
  ];
  save_db($file, $db);
  ignore_user_abort(true);
  $sent = brevo_send_otp($email, $code);
  if (empty($sent['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => $sent['reason'] ?? 'Impossible d’envoyer le code. Réessayez.']);
    exit;
  }
  $db['pendingPasswordOtps'][$email]['expiresAt'] = time() + OROLADO_OTP_TTL;
  $db['pendingPasswordOtps'][$email]['lastSentAt'] = time();
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'email' => $email, 'expiresIn' => OROLADO_OTP_TTL, 'resendIn' => OROLADO_OTP_RESEND_UI]);
  exit;
}

if ($action === 'passwordOtpVerify') {
  $me = session_user($db, $token);
  if (!$me) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  $email = strtolower(trim((string) ($me['email'] ?? '')));
  $code = preg_replace('/\D/', '', (string) ($req['code'] ?? ''));
  $row = $db['pendingPasswordOtps'][$email] ?? null;
  if (!is_array($row)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Aucun code en attente']);
    exit;
  }
  $now = time();
  $attempts = (int) ($row['attempts'] ?? 0);
  if ($attempts >= 8) {
    unset($db['pendingPasswordOtps'][$email]);
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Trop de tentatives']);
    exit;
  }
  if (!orolado_otp_row_match($row, $email, $code)) {
    if (!orolado_otp_row_alive($row)) {
      unset($db['pendingPasswordOtps'][$email]);
      save_db($file, $db);
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré']);
      exit;
    }
    $row['attempts'] = $attempts + 1;
    $db['pendingPasswordOtps'][$email] = $row;
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code incorrect']);
    exit;
  }
  $otpToken = bin2hex(random_bytes(16));
  $row['verified'] = true;
  $row['otpToken'] = hash('sha256', $otpToken);
  $row['verifiedUntil'] = $now + 600;
  $db['pendingPasswordOtps'][$email] = $row;
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'otpToken' => $otpToken]);
  exit;
}

if ($action === 'forgotOtpStart') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Invalid email']);
    exit;
  }
  if (!isset($db['pendingPasswordOtps']) || !orolado_is_map($db['pendingPasswordOtps'])) $db['pendingPasswordOtps'] = [];
  $now = time();
  $prev = $db['pendingPasswordOtps'][$email] ?? null;
  if (is_array($prev) && !empty($prev['lastSentAt']) && ($now - (int) $prev['lastSentAt']) < OROLADO_OTP_RESEND_COOLDOWN) {
    $wait = OROLADO_OTP_RESEND_COOLDOWN - ($now - (int) $prev['lastSentAt']);
    echo json_encode([
      'ok' => false,
      'server' => true,
      'reason' => 'Patientez ' . $wait . ' s avant de relancer.',
      'retryIn' => $wait,
      'cooldown' => true
    ]);
    exit;
  }
  // Compte suspendu ou supprimé : message clair, aucun code envoyé.
  $blk = orolado_identity_block($db, $email);
  if ($blk) {
    echo json_encode(orolado_block_payload((string) ($blk['kind'] ?? 'suspended')));
    exit;
  }
  $found = find_user($db, $email);
  if ($found) {
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $prevRow = is_array($prev) ? $prev : [];
    orolado_otp_remember_prev($prevRow);
    $db['pendingPasswordOtps'][$email] = [
      'userId' => (string) ($found['id'] ?? ''),
      'codeHash' => orolado_otp_hash($email, $code),
      'expiresAt' => $now + OROLADO_OTP_TTL,
      'lastSentAt' => $now,
      'attempts' => 0,
      'verified' => false,
      'otpToken' => '',
      'forgot' => true,
      'prevHashes' => $prevRow['prevHashes'] ?? []
    ];
    save_db($file, $db);
    ignore_user_abort(true);
    $sent = brevo_send_otp($email, $code);
    if (empty($sent['ok'])) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => $sent['reason'] ?? 'Unable to send code']);
      exit;
    }
    $db['pendingPasswordOtps'][$email]['expiresAt'] = time() + OROLADO_OTP_TTL;
    $db['pendingPasswordOtps'][$email]['lastSentAt'] = time();
    save_db($file, $db);
  } else {
    $gate = orolado_login_gate('player', $email);
    if (empty($gate['ok'])) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) ($gate['reason'] ?? 'Trop d’essais')]);
      exit;
    }
    orolado_login_fail('player', $email);
    if (orolado_retired_emails_sync($db)) save_db($file, $db);
    $gone = orolado_retired_email_owner($db, $email) !== '';
    echo json_encode(['ok' => false, 'server' => true, 'field' => 'resetId', 'reason' => $gone
      ? 'Cette adresse a été remplacée sur son compte. Utilisez votre nouvelle adresse e-mail.'
      : 'Aucun compte n’utilise cet e-mail. Vérifiez l’adresse ou créez un compte.']);
    exit;
  }
  echo json_encode(['ok' => true, 'server' => true, 'email' => $email, 'expiresIn' => OROLADO_OTP_TTL, 'resendIn' => OROLADO_OTP_RESEND_UI]);
  exit;
}

if ($action === 'forgotOtpVerify') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  $code = preg_replace('/\D/', '', (string) ($req['code'] ?? ''));
  $row = $db['pendingPasswordOtps'][$email] ?? null;
  if (!is_array($row)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'No pending code']);
    exit;
  }
  $now = time();
  $attempts = (int) ($row['attempts'] ?? 0);
  if ($attempts >= 8) {
    unset($db['pendingPasswordOtps'][$email]);
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Too many attempts']);
    exit;
  }
  if (!orolado_otp_row_match($row, $email, $code)) {
    if (!orolado_otp_row_alive($row)) {
      unset($db['pendingPasswordOtps'][$email]);
      save_db($file, $db);
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expired']);
      exit;
    }
    $row['attempts'] = $attempts + 1;
    $db['pendingPasswordOtps'][$email] = $row;
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Incorrect code']);
    exit;
  }
  $otpToken = bin2hex(random_bytes(16));
  $row['verified'] = true;
  $row['otpToken'] = hash('sha256', $otpToken);
  $row['verifiedUntil'] = $now + 300;
  $db['pendingPasswordOtps'][$email] = $row;
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'otpToken' => $otpToken]);
  exit;
}

if ($action === 'forgotPasswordSet') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  $otpToken = trim((string) ($req['otpToken'] ?? ''));
  $newPassword = (string) ($req['newPassword'] ?? '');
  if (strlen($newPassword) < 6) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Password too short']);
    exit;
  }
  $row = $db['pendingPasswordOtps'][$email] ?? null;
  $now = time();
  if (!is_array($row) || empty($row['verified']) || empty($row['otpToken'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Validate the email code first']);
    exit;
  }
  if (!empty($row['verifiedUntil']) && (int) $row['verifiedUntil'] < $now) {
    unset($db['pendingPasswordOtps'][$email]);
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expired']);
    exit;
  }
  if (!empty($row['expiresAt']) && (int) $row['expiresAt'] < $now && empty($row['verified'])) {
    unset($db['pendingPasswordOtps'][$email]);
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expired']);
    exit;
  }
  if (!hash_equals((string) $row['otpToken'], hash('sha256', $otpToken))) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Invalid OTP token']);
    exit;
  }
  $ok = orolado_overwrite_user_password($db, $email, $newPassword);
  save_db($file, $db);
  echo json_encode(['ok' => $ok, 'server' => true, 'reason' => $ok ? null : 'Unable to update password']);
  exit;
}

// Changement d'e-mail : code à l'ancienne adresse, puis à la nouvelle ; appliqué partout.
if ($action === 'emailChangeStart' || $action === 'emailChangeVerify' || $action === 'emailChangeResend' || $action === 'logoutOthers') {
  $me = session_user($db, $token);
  if (!$me) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  // Envois d'e-mails / appels Supabase hors verrou ; save_db fusionne avec les écritures concurrentes.
  if ($action === 'emailChangeStart') $out = orolado_email_change_start($db, $me, (string) ($req['newEmail'] ?? ''));
  elseif ($action === 'emailChangeResend') $out = orolado_email_change_resend($db, $me);
  elseif ($action === 'emailChangeVerify') $out = orolado_email_change_verify($db, $me, (string) ($req['code'] ?? ''), (string) $token);
  else $out = ['ok' => true, 'closed' => orolado_logout_other_devices($db, (string) ($me['id'] ?? ''), (string) $token)];
  save_db($file, $db);
  if (!empty($out['user']) && is_array($out['user'])) {
    $pub = $out['user'];
    unset($pub['passwordHash'], $pub['password'], $pub['emailHistory']);
    $out['user'] = $pub;
  }
  $out['server'] = true;
  echo json_encode($out, JSON_UNESCAPED_UNICODE);
  exit;
}

if ($action === 'passwordChange') {
  $me = session_user($db, $token);
  if (!$me) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  $email = strtolower(trim((string) ($me['email'] ?? ($req['email'] ?? ''))));
  $otpToken = trim((string) ($req['otpToken'] ?? ''));
  $newPassword = (string) ($req['newPassword'] ?? '');
  if (strlen($newPassword) < 6) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Nouveau mot de passe trop court']);
    exit;
  }
  $row = $db['pendingPasswordOtps'][$email] ?? null;
  $now = time();
  if (!is_array($row) || empty($row['verified']) || empty($row['otpToken'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Validez d’abord le code e-mail']);
    exit;
  }
  if (!empty($row['verifiedUntil']) && (int) $row['verifiedUntil'] < $now) {
    unset($db['pendingPasswordOtps'][$email]);
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré']);
    exit;
  }
  if (!hash_equals((string) $row['otpToken'], hash('sha256', $otpToken))) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Jeton OTP invalide']);
    exit;
  }
  $ok = orolado_overwrite_user_password($db, $email, $newPassword, '');
  $fresh = '';
  if ($ok) {
    $uidNew = (string) ($me['id'] ?? '');
    $fresh = make_token($uidNew, $SECRET);
    $db['sessions'][$fresh] = orolado_new_session($uidNew);
    orolado_set_session_cookie($fresh);
  }
  save_db($file, $db);
  echo json_encode([
    'ok' => $ok,
    'server' => true,
    'token' => $fresh,
    'reason' => $ok ? null : 'Impossible de mettre à jour le mot de passe',
  ]);
  exit;
}

// SÉCURITÉ : ancienne inscription directe, sans code e-mail, qui acceptait une fiche joueur
// envoyée par le téléphone (on pouvait y glisser le lien vers la caisse d'un autre joueur).
// Le site utilise registerStart → registerVerify ; cette porte est fermée.
if ($action === 'register') {
  echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Inscription invalide']);
  exit;
}

if ($action === 'welcomeEmail') {
  $email = strtolower(trim((string) ($req['email'] ?? '')));
  $name = trim((string) ($req['displayName'] ?? $req['name'] ?? ''));
  if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'E-mail invalide']);
    exit;
  }
  // Seulement pour un vrai inscrit (sinon n'importe qui pourrait faire envoyer des e-mails par le site).
  if (!find_user($db, $email)) {
    echo json_encode(['ok' => true, 'server' => true, 'skipped' => true]);
    exit;
  }
  if (brevo_welcome_already_sent($db, $email)) {
    echo json_encode(['ok' => true, 'server' => true, 'duplicate' => true]);
    exit;
  }
  $sent = brevo_send_welcome($email, $name);
  if (!empty($sent['ok'])) {
    brevo_mark_welcome_sent($db, $email);
    save_db($file, $db);
  }
  echo json_encode(['ok' => !empty($sent['ok']), 'server' => true, 'skipped' => !empty($sent['skipped']), 'reason' => $sent['reason'] ?? null]);
  exit;
}

// Connexion / inscription avec Google (v2395). Le téléphone envoie le jeton que Supabase lui a donné
// après Google ; le serveur le fait vérifier par Supabase (impossible à inventer), puis ouvre une
// session du site comme une connexion normale. Même e-mail qu'un compte existant = CE compte (même
// solde). Nouvel e-mail = nouveau compte démo (id = celui de Supabase, donc coffre réel déjà lié).
if ($action === 'googleLogin') {
  $sb = null;
  $sid = '';
  $email = '';
  $gName = '';
  $idTok = trim((string) ($req['idToken'] ?? ''));
  if ($idTok !== '') {
    // v2408 — bouton officiel Google : le ticket (jeton d'identité) est vérifié DIRECTEMENT auprès de
    // Google par le serveur (signature, destinataire = notre identifiant, e-mail vérifié, pas expiré,
    // nonce). Plus besoin que Supabase accepte les inscriptions (elles restent fermées : protection).
    $gi = orolado_google_tokeninfo($idTok);
    $nonceRaw = (string) ($req['nonce'] ?? '');
    $ev = $gi['email_verified'] ?? '';
    $okTok = is_array($gi)
      && hash_equals(OROLADO_GOOGLE_CLIENT_ID, (string) ($gi['aud'] ?? ''))
      && in_array((string) ($gi['iss'] ?? ''), ['accounts.google.com', 'https://accounts.google.com'], true)
      && ($ev === true || $ev === 'true' || $ev === 1 || $ev === '1')
      && (int) ($gi['exp'] ?? 0) > time()
      && $nonceRaw !== '' && hash_equals(hash('sha256', $nonceRaw), (string) ($gi['nonce'] ?? ''));
    if (!$okTok) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Connexion Google impossible. Réessayez.']);
      exit;
    }
    $email = strtolower(trim((string) ($gi['email'] ?? '')));
    $gName = trim((string) ($gi['name'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Connexion Google impossible. Réessayez.']);
      exit;
    }
  } else {
  $sb = supabase_fetch_auth_user(trim((string) ($req['accessToken'] ?? '')));
  $sid = is_array($sb) ? (string) ($sb['id'] ?? '') : '';
  $email = is_array($sb) ? strtolower(trim((string) ($sb['email'] ?? ''))) : '';
  $app = is_array($sb['app_metadata'] ?? null) ? $sb['app_metadata'] : [];
  $providers = array_map('strval', is_array($app['providers'] ?? null) ? $app['providers'] : [(string) ($app['provider'] ?? '')]);
  $confirmed = !empty($sb['email_confirmed_at']) || !empty($sb['confirmed_at']);
  if (!preg_match(OROLADO_UUID_RE, $sid) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$confirmed || !in_array('google', $providers, true)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Connexion Google impossible. Réessayez.']);
    exit;
  }
  }
  if (orolado_is_reserved_admin_email($email)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Identifiants introuvables']);
    exit;
  }
  $gate = orolado_login_gate('player', $email);
  if (empty($gate['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) ($gate['reason'] ?? 'Trop d’essais')]);
    exit;
  }
  $idBlock = orolado_identity_block($db, $email, '');
  if ($idBlock) {
    echo json_encode(orolado_block_payload((string) ($idBlock['kind'] ?? 'suspended')));
    exit;
  }
  $user = null;
  foreach (orolado_users_by_email($db, $email) as $id => $u) {
    if (!is_array($u)) continue;
    if (!isset($u['id']) || (string) $u['id'] === '') $u['id'] = (string) $id;
    if (!$user || (string) $u['id'] === $sid) $user = $u;
  }
  if (!$user && $sid !== '' && isset($db['users'][$sid]) && is_array($db['users'][$sid])) $user = $db['users'][$sid];
  if (!$user && orolado_retired_email_owner($db, $email) !== '') {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Cette adresse a été remplacée sur son compte. Utilisez votre nouvelle adresse e-mail.']);
    exit;
  }
  $isNew = false;
  $devG = orolado_req_dev($req);
  // v2673 : nouveau compte Google depuis l'appareil d'un compte suspendu → refusé (message neutre).
  if (!$user && orolado_trace_block($db, $devG, '', '')) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Inscription impossible pour le moment.']);
    exit;
  }
  if (!$user) {
    $meta = is_array($sb['user_metadata'] ?? null) ? $sb['user_metadata'] : [];
    $name = trim((string) ($meta['full_name'] ?? $meta['name'] ?? $gName));
    if (strlen($name) < 2) $name = explode('@', $email)[0];
    // v2408 : sans Supabase (ticket Google vérifié par le serveur), id du site u_… comme une inscription normale.
    $newId = $sid !== '' ? $sid : 'u_' . bin2hex(random_bytes(8));
    if (preg_match('/^.{0,32}/us', $name, $cut)) $name = $cut[0];
    $countryIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')) ?? '');
    if (strlen($countryIso) !== 2 || in_array($countryIso, ['XX', 'T1'], true)) $countryIso = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($req['countryIso'] ?? '')) ?? '');
    if (strlen($countryIso) !== 2 || in_array($countryIso, ['XX', 'T1'], true)) $countryIso = '';
    $trafficSource = strtolower(trim((string) ($req['trafficSource'] ?? 'direct')));
    $made = with_db_lock(function ($box) use ($newId, $email, $name, $countryIso, $trafficSource, $req, $devG) {
      $locked =& $box->db;
      if (find_user($locked, $email) || isset($locked['users'][$newId])) return ['ok' => true, 'user' => find_user($locked, $email) ?? $locked['users'][$newId], 'skip_write' => true];
      $user = [
        'id' => $newId,
        'displayName' => $name,
        'email' => $email,
        'phone' => '',
        'countryCode' => '+225',
        'country' => $countryIso,
        'passwordHash' => '',
        'authProvider' => 'google',
        'role' => 'user',
        'createdAt' => date('c'),
        'mode' => 'demo',
        'assetId' => 'v100',
        'duration' => 10,
        'trades' => 0,
        'wins' => 0,
        'realTrades' => 0,
        'realStakeVolume' => 0,
        'realDepositTotal' => 0,
        'trafficSource' => $trafficSource !== '' ? $trafficSource : 'direct',
        'trafficMedium' => strtolower(trim((string) ($req['trafficMedium'] ?? ''))),
        'trafficCampaign' => strtolower(trim((string) ($req['trafficCampaign'] ?? ''))),
        'trafficReferrer' => strtolower(trim((string) ($req['trafficReferrer'] ?? ''))),
        'publicId' => alloc_public_id($locked),
        'transactions' => [],
        'positions' => []
      ];
      if ($devG !== '') $user['devices'] = [$devG];
      $locked['users'][$newId] = $user;
      if (!isset($locked['vault'][$newId])) $locked['vault'][$newId] = ['demo' => 1000000, 'real' => 0];
      return ['ok' => true, 'user' => $user, 'new' => true];
    });
    if (empty($made['ok']) || !is_array($made['user'] ?? null)) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Inscription impossible. Réessayez.']);
      exit;
    }
    $user = $made['user'];
    $isNew = !empty($made['new']);
    $db = load_db($file);
  }
  $uid = (string) ($user['id'] ?? '');
  $banKind = orolado_user_block_kind($db, $uid);
  if ($banKind === '' && in_array(strtolower((string) ($user['role'] ?? '')), orolado_blocked_roles(), true)) {
    $banKind = strtolower((string) $user['role']) === 'deleted' ? 'deleted' : 'suspended';
  }
  if ($uid === '' || $uid === 'admin_master' || orolado_is_admin_user($user)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Identifiants introuvables']);
    exit;
  }
  if ($banKind !== '') {
    echo json_encode(orolado_block_payload($banKind));
    exit;
  }
  // Ancien compte du site sans coffre Supabase connu : Google vient de créer ce coffre (vide).
  // On le relie au compte et on y reporte UNE fois le solde réel noté ici (même plafond que
  // orolado_ensure_balance_uuid : jamais plus que dépôts payés − retraits). Sinon le solde réel
  // de ce joueur serait lu à 0.
  if ($sid === '' && !preg_match(OROLADO_UUID_RE, $uid)) {
    // v2408 : ticket Google vérifié par le serveur → même chemin qu'une connexion par mot de passe :
    // coffre Supabase trouvé ou créé par le serveur (clé admin), solde réel reporté une seule fois.
    try {
      orolado_ensure_balance_uuid($uid, null);
    } catch (Throwable $eSb) {
      error_log('OROLADO google ensure_sb ' . $eSb->getMessage());
    }
    $db = load_db($file);
  } elseif (!preg_match(OROLADO_UUID_RE, $uid) && !preg_match(OROLADO_UUID_RE, (string) ($user['sbId'] ?? ''))) {
    if (function_exists('orolado_ensure_sb_vault')) orolado_ensure_sb_vault($sid, 0.0);
    $localReal = orolado_money($db['vault'][$uid]['real'] ?? 0);
    $paidIn = function_exists('orolado_user_deposit_total') ? orolado_user_deposit_total($db, $uid, $user) : 0.0;
    $paidOut = 0.0;
    foreach (($db['withdrawals'] ?? []) as $w) {
      if (!is_array($w) || (string) ($w['userId'] ?? '') !== $uid) continue;
      if (in_array(strtolower((string) ($w['status'] ?? '')), ['approved', 'paid', 'completed', 'success', 'pending'], true)) {
        $paidOut += orolado_money($w['amount'] ?? 0);
      }
    }
    $localReal = orolado_money(min($localReal, max(0.0, $paidIn - $paidOut)));
    if ($localReal > 0.009) orolado_trade_credit_once($sid, 'migrate_' . $uid, $localReal);
    with_db_lock(function ($box) use ($uid, $sid) {
      if (!isset($box->db['users'][$uid]) || !is_array($box->db['users'][$uid])) return ['ok' => true, 'skip_write' => true];
      $box->db['users'][$uid]['sbId'] = $sid;
      return ['ok' => true];
    });
    $db = load_db($file);
  } elseif (preg_match(OROLADO_UUID_RE, $uid) && function_exists('orolado_ensure_sb_vault')) {
    orolado_ensure_sb_vault($uid, 0.0);
  }
  orolado_login_ok('player', $email);
  $tok = make_token($uid, $SECRET);
  $db['sessions'][$tok] = orolado_new_session($uid);
  orolado_note_device($db, $uid, orolado_req_dev($req)); // v2673 : appareil retenu (bloqué si le compte est suspendu)
  $jsonReal = orolado_money($db['vault'][$uid]['real'] ?? 0);
  $official = orolado_sync_official_real($uid, $jsonReal);
  if (!isset($db['vault'][$uid]) || !is_array($db['vault'][$uid])) {
    $db['vault'][$uid] = ['demo' => 1000000, 'real' => 0];
  }
  $db['vault'][$uid]['real'] = $official;
  if (function_exists('orolado_mirror_vault_real')) orolado_mirror_vault_real($db, $uid, $official);
  $demoNow = orolado_money($db['vault'][$uid]['demo'] ?? 0);
  if ($demoNow <= 0 && (int) ($user['trades'] ?? 0) === 0) {
    $db['vault'][$uid]['demo'] = 1000000;
    $demoNow = 1000000;
  }
  save_db($file, $db);
  orolado_set_session_cookie($tok);
  if ($isNew && function_exists('orolado_meta_capi_registration')) orolado_meta_capi_registration(((array) $user) + ['id' => $uid]); // 2026-11-15 : inscription Google → Facebook (serveur)
  if ($isNew && function_exists('orolado_aff_attach') && !empty($req['ami'])) {
    try { orolado_aff_attach($db, $uid, (string) $req['ami']); } catch (Throwable $eAff) { error_log('OROLADO aff attach ' . $eAff->getMessage()); }
  }
  if ($isNew && !brevo_welcome_already_sent($db, $email)) {
    $welcome = brevo_send_welcome($email, (string) ($user['displayName'] ?? ''));
    if (!empty($welcome['ok'])) {
      $db = load_db($file);
      brevo_mark_welcome_sent($db, $email);
      save_db($file, $db);
    }
  }
  $user = $db['users'][$uid] ?? $user;
  echo json_encode(['ok' => true, 'server' => true, 'new' => $isNew, 'user' => orolado_public_user($user, $db), 'vault' => ['demo' => $demoNow, 'real' => $official], 'token' => $tok]);
  exit;
}

if ($action === 'login') {
  $email = strtolower(trim($req['email'] ?? ''));
  $gate = orolado_login_gate('player', $email);
  if (empty($gate['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) ($gate['reason'] ?? 'Trop d’essais')]);
    exit;
  }
  $passwordRaw = (string) ($req['password'] ?? '');
  $password = trim($passwordRaw);
  $passTries = [];
  foreach ([$password, $passwordRaw] as $pwTry) {
    if ($pwTry !== '' && !in_array($pwTry, $passTries, true)) $passTries[] = $pwTry;
  }
  $matches = [];
  foreach (orolado_users_by_email($db, $email) as $id => $u) {
    if (!isset($u['id']) || (string) $u['id'] === '') $u['id'] = (string) $id;
    $matches[] = $u;
  }
  $user = $matches[0] ?? find_user($db, $email);
  if (!$user && !orolado_is_reserved_admin_email($email) && orolado_retired_email_owner($db, $email) !== '') {
    orolado_login_fail('player', $email);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Cette adresse a été remplacée sur son compte. Utilisez votre nouvelle adresse e-mail.']);
    exit;
  }
  if (!$user && isset($db['users']['admin_master']) && orolado_is_reserved_admin_email($email)) {
    $user = $db['users']['admin_master'];
  }
  if (orolado_is_reserved_admin_email($email) || (($user['id'] ?? '') === 'admin_master')) {
    $adminOk = false;
    foreach ($passTries as $pwTry) {
      if (orolado_admin_pass_ok($pwTry, $user, $ADMIN_PASS)) {
        $adminOk = true;
        $password = $pwTry;
        break;
      }
    }
    if (!$adminOk) {
      orolado_login_fail('player', $email);
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Identifiants introuvables']);
      exit;
    }
    $user = ensure_admin_user($db, $ADMIN_EMAIL !== '' ? $ADMIN_EMAIL : $email, orolado_hash_password($password));
    save_db($file, $db);
  } else {
    $okPass = false;
    foreach ($matches as $candUser) {
      $stored = orolado_stored_password_hash($candUser);
      if ($stored === '') continue;
      foreach ($passTries as $pwTry) {
        if (!orolado_password_ok($pwTry, $stored)) continue;
        $okPass = true;
        $user = $candUser;
        $password = $pwTry;
        break 2;
      }
    }
    // Le site connaît déjà le mot de passe de ce compte et il ne correspond pas : réponse
    // immédiate (avant : 2 appels Supabase de 0,5 à 2 s chacun, pour arriver au même refus).
    $hasLocalHash = false;
    foreach ($matches as $candUser) {
      if (orolado_stored_password_hash($candUser) !== '') { $hasLocalHash = true; break; }
    }
    // v2643 — Google mis de côté (propriétaire) : un compte créé par Google n'a pas de mot de passe.
    // Message clair au lieu de « identifiants incorrects » : « Mot de passe oublié » lui en crée un.
    $googleOnly = false;
    foreach ($matches as $candUser) {
      if (strtolower((string) ($candUser['authProvider'] ?? '')) === 'google') { $googleOnly = true; break; }
    }
    if (!$okPass && !$hasLocalHash && $googleOnly) {
      orolado_login_fail('player', $email);
      echo json_encode(['ok' => false, 'server' => true, 'field' => 'loginPass', 'googleOnly' => true, 'reason' => 'Ce compte a été créé avec Google. Touchez « Mot de passe oublié » pour créer votre mot de passe (code reçu par e-mail).']);
      exit;
    }
    if (!$okPass && !$hasLocalHash) {
      $sbAuth = null;
      foreach (array_slice($passTries, 0, 1) as $pwTry) {
        $probe = orolado_supabase_password_grant($email, $pwTry);
        if (is_array($probe) && !empty($probe['id'])) {
          $sbAuth = $probe;
          $password = $pwTry;
          break;
        }
      }
      if (is_array($sbAuth) && !empty($sbAuth['id'])) {
        $okPass = true;
        $sid = (string) $sbAuth['id'];
        $user = null;
        foreach ($matches as $candUser) {
          if ((string) ($candUser['id'] ?? '') === $sid) { $user = $candUser; break; }
        }
        if (!$user) {
          foreach ($matches as $candUser) {
            if (orolado_stored_password_hash($candUser) !== '') { $user = $candUser; break; }
          }
        }
        if (!$user && isset($db['users'][$sid]) && is_array($db['users'][$sid])) {
          $user = $db['users'][$sid];
        }
        if (!$user) {
          $meta = is_array($sbAuth['user_metadata'] ?? null) ? $sbAuth['user_metadata'] : [];
          $name = (string) ($meta['display_name'] ?? '');
          if ($name === '') $name = explode('@', $email)[0];
          $user = [
            'id' => $sid,
            'displayName' => $name !== '' ? $name : 'Trader',
            'email' => $email,
            'phone' => (string) ($meta['phone'] ?? ''),
            'countryCode' => (string) ($meta['country_code'] ?? '+225'),
            'passwordHash' => '',
            'role' => 'user',
            'createdAt' => date('c'),
            'mode' => 'demo',
            'assetId' => 'v100',
            'duration' => 10,
            'trades' => 0,
            'wins' => 0,
            'realTrades' => 0,
            'realStakeVolume' => 0,
            'transactions' => [],
            'positions' => [],
          ];
          $db['users'][$sid] = $user;
          if (!isset($db['vault'][$sid])) $db['vault'][$sid] = ['demo' => 1000000, 'real' => 0];
        }
      }
    }
    if (!$okPass) {
      $blockedEarly = orolado_identity_block($db, $email);
      if ($blockedEarly) {
        orolado_login_fail('player', $email);
        echo json_encode(orolado_block_payload((string) ($blockedEarly['kind'] ?? 'suspended')));
        exit;
      }
      orolado_login_fail('player', $email);
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Identifiants introuvables']);
      exit;
    }
    $uidFix = (string) ($user['id'] ?? '');
    if ($uidFix !== '') {
      orolado_persist_password_hash($db, $uidFix, $password);
      $user = $db['users'][$uidFix] ?? $user;
    }
  }
  $banUid = (string) ($user['id'] ?? '');
  $banKind = orolado_user_block_kind($db, $banUid);
  if ($banKind === '') {
    $banRole = strtolower((string) ($user['role'] ?? ''));
    if (in_array($banRole, orolado_blocked_roles(), true)) {
      $banKind = $banRole === 'deleted' ? 'deleted' : 'suspended';
    }
  }
  if ($banKind === '') {
    $idBlock = orolado_identity_block($db, $email, (string) ($user['phone'] ?? ''));
    if ($idBlock) $banKind = (string) ($idBlock['kind'] ?? 'suspended');
  }
  if ($banKind !== '') {
    echo json_encode(orolado_block_payload($banKind));
    exit;
  }
  orolado_login_ok('player', $email);
  // Multi-appareils : on garde les sessions actives (PC + téléphone).
  // Révocation uniquement au changement de mot de passe / ban (orolado_revoke_user_sessions ailleurs).
  $tok = make_token($user['id'], $SECRET);
  $db['sessions'][$tok] = orolado_new_session((string) $user['id']);
  orolado_note_device($db, (string) $user['id'], orolado_req_dev($req)); // v2673
  $uid = (string) $user['id'];
  // Joueur sans coffre Supabase (inscription miroir ratée) : créé ici avec SON mot de passe,
  // pour qu'il puisse jouer en réel et recevoir des crédits admin.
  if (!orolado_is_admin_user($user) && !preg_match(OROLADO_UUID_RE, $uid) && function_exists('orolado_ensure_balance_uuid')) {
    try {
      $sbLinked = orolado_ensure_balance_uuid($uid, $password);
      if ($sbLinked !== '' && isset($db['users'][$uid]) && is_array($db['users'][$uid])) $db['users'][$uid]['sbId'] = $sbLinked;
    } catch (Throwable $eSb) {
      error_log('OROLADO ensure_sb ' . $eSb->getMessage());
    }
  }
  $jsonReal = orolado_money($db['vault'][$uid]['real'] ?? 0);
  $official = orolado_sync_official_real($uid, $jsonReal);
  // Deuxième lecture seulement si la première n'a pas pu joindre la base.
  if ($official <= 0.009 && empty($GLOBALS['OROLADO_VAULT_READ_OK']) && function_exists('orolado_recover_wiped_real')) {
    $official = orolado_recover_wiped_real($db, $uid, is_array($user) ? $user : []);
  }
  // Nouveau compte sans dépôt : pas de fantôme. Mais ne JAMAIS écraser un coffre
  // Supabase déjà positif (dépôt cloud / admin) juste parce que le JSON local n’a pas la ligne.
  $depRows = function_exists('orolado_user_deposit_total') ? orolado_user_deposit_total($db, $uid, is_array($user) ? $user : []) : 0.0;
  $playedReal = function_exists('orolado_user_real_wagered')
    ? orolado_user_real_wagered($db, (is_array($user) ? $user : []) + ['id' => $uid])
    : orolado_money($user['realStakeVolume'] ?? 0);
  if ($official <= 0.009 && $depRows <= 0.009 && $playedReal <= 0.009) {
    $official = 0.0;
  }
  if (!isset($db['vault'][$uid]) || !is_array($db['vault'][$uid])) {
    $db['vault'][$uid] = ['demo' => 1000000, 'real' => 0];
  }
  $db['vault'][$uid]['real'] = $official;
  if (function_exists('orolado_mirror_vault_real')) {
    orolado_mirror_vault_real($db, $uid, $official);
  }
  $demoNow = orolado_money($db['vault'][$uid]['demo'] ?? 0);
  if ($demoNow <= 0 && (int) ($user['trades'] ?? 0) === 0) {
    $db['vault'][$uid]['demo'] = 1000000;
    $demoNow = 1000000;
  }
  save_db($file, $db);
  orolado_set_session_cookie($tok);
  $vault = [
    'demo' => $demoNow,
    'real' => $official,
  ];
  echo json_encode(['ok' => true, 'server' => true, 'user' => orolado_public_user($user, $db), 'vault' => $vault, 'token' => $tok]);
  exit;
}

if ($action === 'upsert') {
  $me = session_user($db, $token);
  $user = $req['user'] ?? null;
  $isAdm = orolado_is_admin_user($me);
  if (!$me || !is_array($user) || (($me['id'] !== ($user['id'] ?? '')) && !$isAdm)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
    exit;
  }
  $id = $user['id'];
  $existing = $db['users'][$id] ?? [];
  $user['role'] = $existing['role'] ?? 'user';
  unset($user['is_admin']);
  // v2399 — un pirate a écrit de faux champs dans sa fiche (« admin », « balance 99999 »…).
  // Sans effet (solde et rôle sont lus ailleurs), mais on ne les garde plus : noms étranges refusés,
  // noms « argent / admin » refusés, fiche de taille raisonnable.
  foreach (array_keys($user) as $fk) {
    $fkl = strtolower((string) $fk);
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/', (string) $fk)
      || in_array($fkl, ['admin', 'isadmin', 'is_admin', 'superadmin', 'balance', 'real', 'bankroll', 'winnings', 'credits', 'credit', 'equity', 'net', 'profit', 'amount', 'kyc', 'verified', 'suspended', 'banned', 'permissions', 'scope', 'token'], true)) {
      unset($user[$fk]);
    }
  }
  if (strlen((string) json_encode($user)) > 200000) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Fiche trop lourde']);
    exit;
  }
  if (!$isAdm) {
    $user['email'] = $existing['email'] ?? $user['email'] ?? '';
    if (orolado_is_reserved_admin_email((string) $user['email'])) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Session invalide']);
      exit;
    }
  }
  if ($id === 'admin_master') $user['role'] = 'admin';
  unset($user['passwordHash'], $user['password']);
  $user['passwordHash'] = (string) ($existing['passwordHash'] ?? '');
  $user['positions'] = orolado_merge_positions($existing['positions'] ?? [], $user['positions'] ?? []);
  // Fichier principal léger : seulement les 50 derniers trades RÉELS (la démo reste sur le
  // téléphone ; l'historique réel complet est dans Supabase, lu par tradeHistory).
  $user['positions'] = array_slice(array_values(array_filter($user['positions'], static function ($p) {
    return is_array($p) && (($p['mode'] ?? $p['accountType'] ?? 'demo') === 'real');
  })), 0, 50);
  if (isset($user['transactions']) && is_array($user['transactions'])) {
    $user['transactions'] = array_slice($user['transactions'], 0, 80);
  }
  // Champs gérés UNIQUEMENT par le serveur : le téléphone ne peut jamais les écrire
  // (lien vers le coffre réel, condition de mise ×2, identifiants, date d'inscription).
  // Compteurs d'argent (dépôts, montant misé, nombre de trades réels) : tenus UNIQUEMENT par le
  // serveur. Avant, le téléphone pouvait les gonfler et sauter la règle « miser ×2 avant retrait ».
  foreach (array_merge(orolado_server_user_fields(), orolado_server_user_counters()) as $keepK) {
    if (array_key_exists($keepK, $existing)) $user[$keepK] = $existing[$keepK];
    else unset($user[$keepK]);
  }
  if (!empty($existing['lastSeen']) && empty($user['lastSeen'])) {
    $user['lastSeen'] = $existing['lastSeen'];
  }
  if (!empty($existing['trafficSource']) && empty($user['trafficSource'])) {
    $user['trafficSource'] = $existing['trafficSource'];
  }
  // Sous verrou, sur le fichier à jour : seule la fiche de CE joueur (et son solde démo)
  // est remplacée ; le reste du fichier (dépôts, retraits, autres joueurs) n'est jamais
  // réécrit avec une vieille copie.
  $demoIn = (isset($req['vault']) && is_array($req['vault']) && isset($req['vault']['demo'])) ? orolado_money($req['vault']['demo']) : null;
  with_db_lock(function ($box) use ($id, $user, $demoIn) {
    $cur = (isset($box->db['users'][$id]) && is_array($box->db['users'][$id])) ? $box->db['users'][$id] : [];
    // Champs serveur relus au dernier moment (un dépôt a pu arriver pendant la requête).
    // v2343 : 'demoRefillAt' (dernière recharge auto de la démo) n'est écrit QUE par le serveur.
    foreach (array_merge(orolado_server_user_fields(), orolado_server_user_counters(), ['passwordHash', 'role', 'demoRefillAt']) as $k) {
      if (array_key_exists($k, $cur)) $user[$k] = $cur[$k];
      else unset($user[$k]);
    }
    $box->db['users'][$id] = $user;
    if ($demoIn !== null) {
      if (!isset($box->db['vault'][$id]) || !is_array($box->db['vault'][$id])) $box->db['vault'][$id] = ['demo' => 0, 'real' => 0];
      $box->db['vault'][$id]['demo'] = $demoIn;
    }
    return ['ok' => true];
  });
  echo json_encode(['ok' => true, 'server' => true]);
  exit;
}

if ($action === 'admin') {
  $me = orolado_require_admin($db, $token);
  $list = [];
  $depPaidByUser = [];
  $wdPaidByUser = [];
  foreach (($db['deposits'] ?? []) as $d) {
    $st = strtoupper((string) ($d['status'] ?? ''));
    if ($st !== 'COMPLETED' && $st !== 'PAID') continue;
    $uid = (string) ($d['userId'] ?? '');
    if ($uid === '') continue;
    if (!isset($depPaidByUser[$uid])) $depPaidByUser[$uid] = 0;
    $depPaidByUser[$uid] += (int) ($d['amount'] ?? 0);
  }
  foreach (($db['withdrawals'] ?? []) as $w) {
    if (($w['status'] ?? '') !== 'approved') continue;
    $uid = (string) ($w['userId'] ?? '');
    if ($uid === '') continue;
    if (!isset($wdPaidByUser[$uid])) $wdPaidByUser[$uid] = 0;
    $wdPaidByUser[$uid] += (int) ($w['amount'] ?? 0);
  }
  foreach ($db['users'] as $id => $u) {
    if (empty($u['publicId'])) {
      $db['users'][$id]['publicId'] = alloc_public_id($db);
      $u = $db['users'][$id];
    }
    $v = $db['vault'][$id] ?? ['demo' => 0, 'real' => 0];
    $totalDep = (int) ($depPaidByUser[$id] ?? 0);
    if ($totalDep <= 0) {
      foreach (($u['transactions'] ?? []) as $tx) {
        if (($tx['type'] ?? '') === 'deposit' && (($tx['mode'] ?? 'real') === 'real' || empty($tx['mode']))) {
          $totalDep += (int) ($tx['amount'] ?? 0);
        }
      }
    }
    $totalWd = (int) ($wdPaidByUser[$id] ?? 0);
    $lastAction = (string) ($u['updatedAt'] ?? $u['createdAt'] ?? '');
    $txs = $u['transactions'] ?? [];
    if (is_array($txs) && count($txs)) {
      $lastAction = (string) ($txs[0]['at'] ?? $lastAction);
    }
    $list[] = [
      'id' => $id,
      'publicId' => (string) ($u['publicId'] ?? ''),
      'displayName' => $u['displayName'] ?? '',
      'email' => $u['email'] ?? '',
      'phone' => $u['phone'] ?? '',
      'countryCode' => $u['countryCode'] ?? '',
      'role' => $u['role'] ?? 'user',
      'createdAt' => $u['createdAt'] ?? '',
      'realBalance' => $v['real'] ?? 0,
      'demoBalance' => $v['demo'] ?? 0,
      'realTrades' => $u['realTrades'] ?? 0,
      'totalDeposited' => $totalDep,
      'totalWithdrawn' => $totalWd,
      'lastAction' => $lastAction,
      'lastSeen' => (string) ($u['lastSeen'] ?? ''),
      'trafficSource' => (string) ($u['trafficSource'] ?? 'direct'),
      'transactions' => array_slice($u['transactions'] ?? [], 0, 1500),
      'positions' => array_slice($u['positions'] ?? [], 0, 1500)
    ];
  }
  usort($list, function ($a, $b) {
    return strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? ''));
  });
  save_db($file, $db);
  $depsPending = [];
  $depsPaid = [];
  foreach (($db['deposits'] ?? []) as $d) {
    if ((string) ($d['kind'] ?? '') === 'static') continue; // v3626 : ancre d'adresse permanente (0 $), pas un dépôt
    $uid = (string) ($d['userId'] ?? '');
    $row = [
      'ref' => (string) ($d['id'] ?? $d['ref'] ?? ''),
      'userId' => $uid,
      'name' => (string) ($db['users'][$uid]['displayName'] ?? ''),
      'email' => (string) ($db['users'][$uid]['email'] ?? ''),
      'publicId' => (string) ($db['users'][$uid]['publicId'] ?? ''),
      'amount' => (int) ($d['amount'] ?? 0),
      'operator' => (string) ($d['operator'] ?? ''),
      'txid' => (string) ($d['txid'] ?? ''),
      'status' => strtoupper((string) ($d['status'] ?? '')),
      'at' => (string) ($d['paidAt'] ?? $d['createdAt'] ?? $d['at'] ?? '')
    ];
    $st = $row['status'];
    if ($st === 'PENDING') $depsPending[] = $row;
    if ($st === 'COMPLETED' || $st === 'PAID') $depsPaid[] = $row;
  }
  $depsPending = array_slice(array_reverse($depsPending), 0, 80);
  usort($depsPaid, function ($a, $b) {
    return strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
  });
  $depsPaid = array_slice($depsPaid, 0, 200);
  $msgs = array_slice(array_reverse($db['support_messages'] ?? []), 0, 60);

  // Même liste qu'avant : ordres du fichier + ordres réglés rangés hors du fichier (orolado_orders_maintain).
  $gameStats = orolado_orders_game_stats($db);

  $traffic = [];
  foreach ($list as $u) {
    $src = strtolower(trim((string) ($u['trafficSource'] ?? 'direct')));
    if ($src === '') $src = 'direct';
    if (!isset($traffic[$src])) $traffic[$src] = 0;
    $traffic[$src]++;
  }

  echo json_encode([
    'ok' => true,
    'server' => true,
    'metrics' => metrics($db),
    'users' => $list,
    'withdrawals' => $db['withdrawals'],
    'deposits' => $depsPending,
    'depositsPaid' => $depsPaid,
    'messages' => $msgs,
    'gameStats' => $gameStats,
    'traffic' => $traffic
  ]);
  exit;
}

// Validation manuelle d'un dépôt par l'admin (paiement reçu mais webhook muet).
if ($action === 'resolveDeposit') {
  $me = orolado_require_admin($db, $token);
  $ref = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($req['ref'] ?? '')) ?? '';
  if ($ref === '') {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Référence invalide']);
    exit;
  }
  if (empty($req['approve'])) {
    foreach ($db['deposits'] as $i => $d) {
      if ((string) ($d['id'] ?? '') === $ref || (string) ($d['ref'] ?? '') === $ref) {
        $db['deposits'][$i]['status'] = 'CANCELED';
        save_db($file, $db);
        echo json_encode(['ok' => true, 'server' => true, 'status' => 'CANCELED']);
        exit;
      }
    }
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Dépôt introuvable']);
    exit;
  }
  $amount = orolado_money($req['amount'] ?? 0); // 2026-11-08 (revue) : centimes gardés (avant : 9,99 → 9)
  $res = credit_paid_deposit(['ref' => $ref, 'amount' => $amount, 'paid' => true, 'manual' => true]);
  if (empty($res['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) ($res['reason'] ?? 'unknown')]);
    exit;
  }
  echo json_encode([
    'ok' => true,
    'server' => true,
    'amount' => orolado_money($res['amount'] ?? $amount),
    'duplicate' => !empty($res['duplicate'])
  ]);
  exit;
}

if ($action === 'adjust') {
  $me = orolado_require_admin($db, $token);
  $uid = (string) ($req['userId'] ?? '');
  $delta = function_exists('orolado_money') ? orolado_money($req['delta'] ?? 0) : (float) ($req['delta'] ?? 0);
  $mode = (($req['mode'] ?? 'real') === 'demo') ? 'demo' : 'real';
  $motif = trim((string) ($req['motif'] ?? ''));
  if ($motif === '') {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Motif obligatoire']);
    exit;
  }
  if ($uid === '' || abs($delta) < 0.0001) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Montant invalide']);
    exit;
  }
  // Anti-doublon (comme admin.php) : même joueur + même montant + même motif = une fois en 2 min.
  if (function_exists('orolado_cash_ops_dir')) {
    $claimF = orolado_cash_ops_dir() . DIRECTORY_SEPARATOR . hash('sha256', 'apiadjclaim:' . $uid . ':' . $mode . ':' . sprintf('%.2f', $delta) . ':' . strtolower($motif)) . '.lock';
    if (is_file($claimF) && (time() - (int) @filemtime($claimF)) >= 120) @unlink($claimF);
    $h = @fopen($claimF, 'x');
    if ($h === false) {
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Ce même montant vient déjà d’être envoyé (il y a moins de 2 minutes). Vérifiez le solde avant de recommencer.']);
      exit;
    }
    fclose($h);
  }
  // Résoudre publicId / e-mail → UUID coffre (même logique que admin.php).
  if ($mode === 'real' && function_exists('orolado_balance_uuid')) {
    $resolved = orolado_balance_uuid($db, $uid);
    if ($resolved !== '') $uid = $resolved;
  }
  if (!isset($db['users'][$uid]) && !isset($db['vault'][$uid])) {
    $em = strtolower(trim((string) ($req['email'] ?? '')));
    foreach (orolado_users_by_email($db, $em) as $oid => $ou) {
      $uid = (string) ($ou['id'] ?? $oid);
      break;
    }
  }
  if (!isset($db['vault'][$uid])) $db['vault'][$uid] = ['demo' => 0, 'real' => 0];
  if ($mode === 'demo') {
    $db['vault'][$uid]['demo'] = orolado_money(max(0, (float) ($db['vault'][$uid]['demo'] ?? 0) + $delta));
    $targetPid = (string) ($db['users'][$uid]['publicId'] ?? $uid);
    admin_log($db, (string) ($me['email'] ?? ''), $targetPid, 'adjust_demo', (int) round($delta), $motif);
    save_db($file, $db);
    echo json_encode(['ok' => true, 'server' => true, 'vault' => $db['vault'][$uid]]);
    exit;
  }
  $res = orolado_ledger_apply($db, $uid, $delta, $motif, $delta > 0);
  if (empty($res['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) ($res['reason'] ?? 'Échec')]);
    exit;
  }
  $targetPid = (string) ($db['users'][$uid]['publicId'] ?? $uid);
  admin_log($db, (string) ($me['email'] ?? ''), $targetPid, $delta >= 0 ? 'credit' : 'debit', (int) round($delta), $motif);
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'vault' => $db['vault'][$uid], 'real' => $res['real']]);
  exit;
}

if ($action === 'suspendUser') {
  $me = orolado_require_admin($db, $token);
  $uid = (string) ($req['userId'] ?? '');
  if ($uid === '' || $uid === (string) ($me['id'] ?? '')) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Joueur invalide']);
    exit;
  }
  orolado_force_suspend($db, $uid, 'suspended', strtolower(trim((string) ($req['email'] ?? ''))));
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true]);
  exit;
}

if ($action === 'supportMessage') {
  // Ouvert aussi aux visiteurs sans compte (formulaire « Aide »), avec une limite anti-robot :
  // 5 messages par heure par adresse IP (et par compte).
  $me = session_user($db, $token) ?: [];
  $rateKey = 'ip:' . orolado_client_ip() . ($me ? '|u:' . (string) ($me['id'] ?? '') : '');
  if (!orolado_rate_ok('support', $rateKey, 5, 3600)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Vous avez déjà envoyé plusieurs messages. Notre équipe vous répond au plus vite, merci de patienter un peu.']);
    exit;
  }
  $subject = trim((string) ($req['subject'] ?? ''));
  $message = trim((string) ($req['message'] ?? ''));
  $email = strtolower(trim((string) ($req['email'] ?? $me['email'] ?? '')));
  if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $subject === '' || $message === '' || strlen($message) > 500) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Message invalide']);
    exit;
  }
  if (!isset($db['support_messages']) || !is_array($db['support_messages'])) $db['support_messages'] = [];
  $db['support_messages'][] = [
    'id' => uniqid('msg_', true),
    'userId' => (string) ($me['id'] ?? ''),
    'publicId' => (string) ($me['publicId'] ?? ''),
    'guest' => !$me,
    'email' => substr($email, 0, 120),
    'subject' => substr($subject, 0, 80),
    'message' => substr($message, 0, 500),
    'status' => 'ouvert',
    'reply' => '',
    'createdAt' => date('c')
  ];
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true]);
  exit;
}

if ($action === 'resolveMessage') {
  $me = orolado_require_admin($db, $token);
  $id = (string) ($req['id'] ?? '');
  $reply = trim((string) ($req['reply'] ?? ''));
  foreach ($db['support_messages'] ?? [] as $i => $m) {
    if ((string) ($m['id'] ?? '') === $id) {
      $db['support_messages'][$i]['status'] = 'resolu';
      if ($reply !== '') $db['support_messages'][$i]['reply'] = substr($reply, 0, 500);
      save_db($file, $db);
      echo json_encode(['ok' => true, 'server' => true]);
      exit;
    }
  }
  echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Message introuvable']);
  exit;
}

if ($action === 'withdrawOtp') {
  $st = orolado_session_inspect($db, $token);
  if (empty($st['ok'])) {
    echo json_encode($st);
    exit;
  }
  $me = $st['user'];
  $uid = (string) ($me['id'] ?? '');
  if (function_exists('orolado_is_partner') && orolado_is_partner($db, $uid)) { echo json_encode(['ok' => true, 'server' => true, 'partner' => true, 'noOtp' => true]); exit; } // v3628 : compte partenaire, pas de code
  $email = strtolower(trim((string) ($me['email'] ?? $me['originalEmail'] ?? '')));
  if ($uid === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Adresse e-mail invalide']);
    exit;
  }
  $freshOtp = (isset($db['users'][$uid]) && is_array($db['users'][$uid]))
    ? array_merge(is_array($me) ? $me : [], $db['users'][$uid])
    : $me;
  $wdDep = function_exists('orolado_wd_need_deposit_msg') ? orolado_wd_need_deposit_msg($db, $uid, is_array($freshOtp) ? $freshOtp : []) : '';
  if ($wdDep !== '') { echo json_encode(['ok' => false, 'server' => true, 'needDep' => true, 'reason' => $wdDep], JSON_UNESCAPED_UNICODE); exit; } // 2026-10-25 : jamais déposé → pas de retrait
  $otpBal = function_exists('orolado_official_real') ? orolado_official_real($db, $uid) : null;
  $wagerOtp = function_exists('orolado_wager_check')
    ? orolado_wager_check($db, is_array($freshOtp) ? $freshOtp : [], $otpBal)
    : ['ok' => true, 'canWithdraw' => true];
  if (empty($wagerOtp['canWithdraw'])) {
    echo json_encode([
      'ok' => false,
      'server' => true,
      'reason' => $wagerOtp['msg'] ?? 'Vous devez miser x2 de votre dépôt avant de pouvoir effectuer un retrait.',
      'wager' => [
        'done' => $wagerOtp['done'] ?? 0,
        'required' => $wagerOtp['required'] ?? 0,
        'left' => $wagerOtp['left'] ?? 0,
      ],
    ]);
    exit;
  }
  if (!isset($db['withdrawOtps']) || !orolado_is_map($db['withdrawOtps'])) $db['withdrawOtps'] = [];
  $prev = $db['withdrawOtps'][$uid] ?? null;
  $now = time();
  if (is_array($prev) && !empty($prev['lastSentAt']) && ($now - (int) $prev['lastSentAt']) < OROLADO_WD_OTP_RESEND) {
    $wait = OROLADO_WD_OTP_RESEND - ($now - (int) $prev['lastSentAt']);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => '', 'retryIn' => $wait, 'cooldown' => true, 'expiresIn' => max(0, (int) ($prev['expiresAt'] ?? 0) - $now)]);
    exit;
  }
  $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
  $prevRow = is_array($prev) ? $prev : [];
  orolado_otp_remember_prev($prevRow);
  $db['withdrawOtps'][$uid] = [
    'codeHash' => orolado_wd_otp_hash($uid, $code),
    'expiresAt' => $now + OROLADO_WD_OTP_TTL,
    'lastSentAt' => $now,
    'attempts' => 0,
    'prevHashes' => $prevRow['prevHashes'] ?? [],
  ];
  save_db($file, $db);
  ignore_user_abort(true);
  $sent = brevo_send_wd_otp($email, $code);
  if (empty($sent['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => $sent['reason'] ?? 'Impossible d’envoyer le code. Réessayez.']);
    exit;
  }
  $db['withdrawOtps'][$uid]['expiresAt'] = time() + OROLADO_WD_OTP_TTL;
  $db['withdrawOtps'][$uid]['lastSentAt'] = time();
  save_db($file, $db);
  echo json_encode(['ok' => true, 'server' => true, 'expiresIn' => OROLADO_WD_OTP_TTL, 'resendIn' => OROLADO_WD_OTP_RESEND]);
  exit;
}

if ($action === 'withdraw') {
  $st = orolado_session_inspect($db, $token);
  if (empty($st['ok'])) {
    echo json_encode($st);
    exit;
  }
  $me = $st['user'];
  $uidOtp = (string) ($me['id'] ?? '');
  if (function_exists('orolado_is_partner') && orolado_is_partner($db, $uidOtp)) { echo json_encode(orolado_partner_withdraw($db, $me, $req), JSON_UNESCAPED_UNICODE); exit; } // v3628
  $otpCode = preg_replace('/\D/', '', (string) ($req['otp'] ?? $req['otpCode'] ?? ''));
  if (strlen($otpCode) !== 6) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code de confirmation requis', 'needOtp' => true]);
    exit;
  }
  if (!isset($db['withdrawOtps']) || !orolado_is_map($db['withdrawOtps'])) $db['withdrawOtps'] = [];
  $otpRow = $db['withdrawOtps'][$uidOtp] ?? null;
  $nowOtp = time();
  if (!is_array($otpRow)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré. Demandez un nouveau code.', 'needOtp' => true, 'expired' => true]);
    exit;
  }
  // 2026-10-21 (propriétaire) : anti-robot — au plus 30 essais de code par compte en 15 min, compté sous verrou de fichier
  // (des centaines de demandes envoyées en même temps ne passent plus). Un humain n'atteint jamais ce chiffre.
  if (!orolado_rate_ok('wdotp_try', $uidOtp, 30, 900)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Trop de tentatives. Réessayez dans quelques minutes.', 'needOtp' => true]);
    exit;
  }
  $tries = (int) ($otpRow['attempts'] ?? 0);
  if ($tries >= 5) {
    unset($db['withdrawOtps'][$uidOtp]);
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Trop de tentatives. Demandez un nouveau code.', 'needOtp' => true]);
    exit;
  }
  if (!orolado_wd_otp_row_match($otpRow, $uidOtp, $otpCode)) {
    if (!orolado_otp_row_alive($otpRow)) {
      unset($db['withdrawOtps'][$uidOtp]);
      save_db($file, $db);
      echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré. Demandez un nouveau code.', 'needOtp' => true, 'expired' => true]);
      exit;
    }
    $db['withdrawOtps'][$uidOtp]['attempts'] = $tries + 1;
    save_db($file, $db);
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code invalide ou expiré. Demandez-en un nouveau.', 'needOtp' => true]);
    exit;
  }
  $amount = orolado_money($req['amount'] ?? 0);
  // SÉCURITÉ : un retrait se fait UNIQUEMENT sur le coffre Supabase (la vraie caisse), jamais
  // sur le chiffre du fichier, et on ne « remonte » plus jamais le coffre au chiffre du fichier
  // (c'était une façon de fabriquer de l'argent). Les comptes « u_… » passent par leur coffre.
  $payId = orolado_balance_uuid($db, (string) $me['id']);
  if ($payId === '' && function_exists('orolado_ensure_balance_uuid')) $payId = orolado_ensure_balance_uuid((string) $me['id']);
  $sbVault = preg_match(OROLADO_UUID_RE, $payId) ? supabase_admin_vault($payId) : null;
  if (!$sbVault) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Service momentanément indisponible, réessayez dans un instant.']);
    exit;
  }
  $real = orolado_money($sbVault['real'] ?? 0);
  $operatorEarly = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($req['operator'] ?? '')));
  $minWithdraw = function_exists('orolado_withdraw_min_for')
    ? orolado_withdraw_min_for($operatorEarly)
    : orolado_min_withdraw();
  if ($amount < $minWithdraw) {
    $minFmt = number_format($minWithdraw, 2, '.', '');
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Le retrait minimum est de $' . $minFmt . '.']);
    exit;
  }
  if ($amount > $real) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Solde insuffisant']);
    exit;
  }
  // Wagering ×2 à vie : mises ≥ 2 × TOUS les dépôts validés (pas le premier seul).
  $freshUser = (isset($db['users'][$uidOtp]) && is_array($db['users'][$uidOtp]))
    ? array_merge($me, $db['users'][$uidOtp])
    : $me;
  $wager = function_exists('orolado_wager_check')
    ? orolado_wager_check($db, is_array($freshUser) ? $freshUser : [], $real)
    : ['ok' => false, 'required' => 0, 'done' => 0, 'left' => 0, 'msg' => 'Vous devez miser x2 de votre dépôt avant de pouvoir effectuer un retrait.'];
  $freeWd = orolado_money($wager['free'] ?? 0);
  if ($amount > $freeWd + 0.009) {
    echo json_encode([
      'ok' => false,
      'server' => true,
      'reason' => $wager['msg'] ?? 'Vous devez miser x2 de votre dépôt avant de pouvoir effectuer un retrait.',
      'wager' => [
        'done' => $wager['done'] ?? 0,
        'required' => $wager['required'] ?? 0,
        'left' => $wager['left'] ?? 0,
        'free' => $freeWd,
        'locked' => $wager['locked'] ?? 0
      ]
    ]);
    exit;
  }
  $operator = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($req['operator'] ?? 'wave')));
  $allowedOps = ['wave', 'orange', 'mtn', 'moov', 'mpesa', 'airtel', 'tmoney', 'celtiis', 'vodafone', 'mynita', 'usdt', 'btc', 'eth', 'trx', 'sol', 'bnb', 'ltc', 'doge', 'usdc', 'ada', 'avax', 'matic', 'paypal', 'bank', 'card', 'opay', 'palmpay', 'pix', 'mercadopago', 'nequi', 'gcash', 'upi', 'stcpay', 'picpay', 'papara', 'skrill', 'neteller', 'payeer', 'perfectmoney', 'revolut'];
  if (!in_array($operator, $allowedOps, true)) $operator = 'wave';
  $destination = trim((string) ($req['destination'] ?? $req['phone'] ?? ''));
  $beneficiary = trim((string) ($req['beneficiary'] ?? $me['displayName'] ?? ''));
  $countryCode = preg_replace('/[^\d+]/', '', (string) ($req['countryCode'] ?? ''));
  if ($countryCode === '') $countryCode = '+1';
  if (strlen($destination) < 4) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Indiquez le compte / adresse de réception']);
    exit;
  }
  // 2026-11-10 (propriétaire : « vérifie les adresses crypto des retraits ») : réseau obligatoire et adresse au bon format
  // (une faute de frappe ou un mauvais réseau = argent perdu). Le réseau est noté sur le retrait (admin, Telegram).
  $wdNetwork = '';
  if (function_exists('orolado_wd_crypto_check')) {
    $cc = orolado_wd_crypto_check($operator, (string) ($req['network'] ?? ''), $destination);
    if ($cc !== null) {
      if (empty($cc['ok'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) $cc['reason']]); exit; }
      $wdNetwork = (string) $cc['network'];
      $destination = (string) $cc['address'];
    }
  }
  if (strlen($beneficiary) < 2) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Nom du bénéficiaire requis']);
    exit;
  }
  // v2673 (propriétaire) : retrait vers le numéro d'un compte SUSPENDU, ou depuis son appareil → ce compte est
  // suspendu aussitôt (le tricheur revenu avec un autre compte), rien n'est débité, aucun retrait créé.
  $devWd = orolado_req_dev($req);
  $trace = orolado_trace_block($db, $devWd, $destination, (string) ($me['id'] ?? ''));
  if ($trace && !orolado_is_admin_user($me)) {
    $banUid = (string) ($me['id'] ?? '');
    $banMail = strtolower(trim((string) ($me['email'] ?? '')));
    $banWhy = 'Auto : ' . (string) ($trace['by'] ?? 'trace') . ' d’un compte suspendu (' . (string) ($db['users'][(string) ($trace['uid'] ?? '')]['publicId'] ?? ($trace['uid'] ?? '')) . ')';
    with_db_lock(function ($box) use ($banUid, $banMail, $devWd, $banWhy) {
      orolado_note_device($box->db, $banUid, $devWd);
      if (isset($box->db['users'][$banUid]) && is_array($box->db['users'][$banUid])) $box->db['users'][$banUid]['banReason'] = $banWhy;
      orolado_force_suspend($box->db, $banUid, 'suspended', $banMail);
      return ['ok' => true];
    });
    echo json_encode(orolado_block_payload('suspended'));
    exit;
  }
  $wdUser = (isset($db['users'][$uidOtp]) && is_array($db['users'][$uidOtp])) ? array_merge($me, $db['users'][$uidOtp]) : $me;
  $wdDep = function_exists('orolado_wd_need_deposit_msg') ? orolado_wd_need_deposit_msg($db, $uidOtp, is_array($wdUser) ? $wdUser : []) : '';
  if ($wdDep !== '') { echo json_encode(['ok' => false, 'server' => true, 'needDep' => true, 'reason' => $wdDep], JSON_UNESCAPED_UNICODE); exit; } // 2026-10-25 : jamais déposé → pas de retrait
  // v2486 (accord du propriétaire) : on ne signale plus un simple GAGNANT (retrait plus grand que le total misé :
  // normal quand on gagne). Reste signalé : aucun trade réel du tout, SAUF si le retrait est couvert par l'argent
  // d'invitation (libre, retirable sans jouer). La règle « jouer ×2 les dépôts » ne change pas.
  $affEarned = 0.0;
  if (function_exists('orolado_aff_read') && function_exists('orolado_aff_owner_name')) {
    $affOwn = function_exists('orolado_aff_own_all') ? orolado_aff_own_all((string) ($me['id'] ?? ''), $db) : orolado_aff_read(orolado_aff_owner_name((string) ($me['id'] ?? ''))); // 2026-11-21 : toutes ses fiches
    $affEarned = (float) ($affOwn['earned'] ?? 0);
  }
  if (function_exists('orolado_aff_received')) $affEarned += orolado_aff_received((string) ($me['id'] ?? '')); // 2026-11-29 : gains de partenaire pro reçus (argent libre)
  // 2026-12-04 (audit) : « aucun trade réel » voulait dire « n'a jamais joué en argent réel » (à l'époque, seul le trading existait).
  // Un joueur qui a joué aux JEUX ou aux PARIS (mises réelles comptées dans realStakeVolume par casino_debit) n'est plus marqué
  // suspect pour ça : avant, son retrait passait « à vérifier » et n'était jamais payé tout seul.
  $playedReal = (int) ($me['realTrades'] ?? 0) > 0 || (float) ($me['realStakeVolume'] ?? 0) > 0.009 || (float) (($db['users'][$uidOtp] ?? [])['realStakeVolume'] ?? 0) > 0.009;
  $suspect = !$playedReal && $amount > $affEarned + 0.01;
  // v2359 : gagne trop souvent grâce au prix du clic (robot ?) → retrait signalé dans l'admin.
  if (function_exists('orolado_click_robot_reason') && orolado_click_robot_reason($me) !== '') $suspect = true; // 2026-10-20 : + mesure pondérée
  $amountFcfa = orolado_usd_to_fcfa($amount);
  // 2026-10-21 (propriétaire) : équivalent en monnaie locale (pays du numéro de retrait, sinon du compte) + taux utilisé,
  // gardés avec le retrait pour que l'admin paie le montant exact. Affichage seulement : le débit reste en dollars.
  $locWd = function_exists('orolado_local_cur') ? (orolado_local_cur($countryCode) ?? orolado_local_cur((string) ($me['countryCode'] ?? ''))) : null;
  // Le code est « consommé » sous verrou juste avant le débit : deux demandes envoyées en même
  // temps avec le même code ne peuvent pas passer toutes les deux.
  $claimed = with_db_lock(function ($box) use ($uidOtp, $otpCode) {
    $row = $box->db['withdrawOtps'][$uidOtp] ?? null;
    if (!is_array($row) || !orolado_wd_otp_row_match($row, $uidOtp, $otpCode)) return ['ok' => false, 'skip_write' => true];
    unset($box->db['withdrawOtps'][$uidOtp]);
    return ['ok' => true];
  });
  if (empty($claimed['ok'])) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Code expiré. Demandez un nouveau code.', 'needOtp' => true, 'expired' => true]);
    exit;
  }
  unset($db['withdrawOtps'][$uidOtp]);
  if (!supabase_debit_real($payId, $amount)) {
    echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Solde insuffisant']);
    exit;
  }
  $after = supabase_admin_vault($payId);
  $db['vault'][$me['id']]['real'] = $after
    ? orolado_money($after['real'] ?? 0)
    : orolado_money($real - $amount);
  $wdId = uniqid('wd_', true);
  $db['withdrawals'][] = [
    'id' => $wdId,
    'userId' => $me['id'],
    'sbUserId' => $payId,
    'name' => $beneficiary,
    'email' => $me['email'] ?? '',
    'amount' => $amount,
    'amountFcfa' => $amountFcfa,
    'currency' => 'USD',
    'locCur' => $locWd ? $locWd['cur'] : '',
    'locSym' => $locWd ? $locWd['sym'] : '',
    'locRate' => $locWd ? (float) $locWd['rate'] : 0,
    'locAmount' => $locWd ? (int) floor($amount * (float) $locWd['rate'] + 1e-6) : 0,
    'status' => 'pending',
    'suspect' => $suspect,
    'operator' => $operator,
    'method' => $operator,
    'network' => $wdNetwork,
    'methodName' => trim((string) ($req['methodName'] ?? $operator)),
    'phone' => $destination,
    'destination' => $destination,
    'beneficiary' => $beneficiary,
    'countryCode' => $countryCode,
    'at' => date('c'),
    'clock' => date('H:i:s')
  ];
  $db['withdrawals'] = array_values(array_reverse($db['withdrawals']));
  // Écriture sous verrou, sur le fichier À JOUR : une autre requête (solde, trade) qui enregistre
  // en même temps ne peut plus effacer ce retrait (l'argent est déjà débité).
  $wdRow = null;
  foreach ($db['withdrawals'] as $wdTmp) { if (is_array($wdTmp) && ($wdTmp['id'] ?? '') === $wdId) { $wdRow = $wdTmp; break; } }
  $wdVault = $db['vault'][$me['id']] ?? null;
  $wdMeId = (string) $me['id'];
  with_db_lock(function ($box) use ($wdRow, $wdVault, $wdMeId, $devWd) {
    orolado_note_device($box->db, $wdMeId, $devWd); // v2673
    if (!isset($box->db['withdrawals']) || !is_array($box->db['withdrawals'])) $box->db['withdrawals'] = [];
    $have = false;
    foreach ($box->db['withdrawals'] as $x) { if (is_array($x) && ($x['id'] ?? '') === ($wdRow['id'] ?? '')) { $have = true; break; } }
    if (!$have && is_array($wdRow)) array_unshift($box->db['withdrawals'], $wdRow);
    if (is_array($wdVault)) $box->db['vault'][$wdMeId] = $wdVault;
    if (isset($box->db['withdrawOtps'][$wdMeId])) unset($box->db['withdrawOtps'][$wdMeId]);
    return ['ok' => true];
  });
  $hdrsWd = supabase_admin_headers();
  if ($hdrsWd) {
    supabase_http(supabase_project_url() . '/rest/v1/withdrawals', array_merge(array_values(array_filter($hdrsWd, static fn($h) => stripos($h, 'Prefer:') !== 0)), ['Prefer: resolution=merge-duplicates,return=minimal']), json_encode([
      'id' => $wdId, 'user_id' => $payId, 'amount' => $amount, 'status' => 'pending',
      'operator' => $operator, 'phone' => $destination, 'reference' => $wdId, 'created_at' => date('c'),
    ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION), 'POST');
  }
  echo json_encode(['ok' => true, 'server' => true, 'suspect' => $suspect, 'vault' => $db['vault'][$me['id']], 'id' => $wdId, 'amount' => $amount]);
  // v2674 / v2959 (propriétaire) : alerte ADMIN pour payer vite — Telegram (fiche complète) + téléphone(s) admin, après la
  // réponse au joueur (son retrait n'attend jamais l'envoi).
  // 2026-10-23 : un seul envoi (push_notify_admin) qui part sur Telegram D'ABORD puis sur les téléphones admin, et qui est
  // noté dans le journal des alertes (avant : Telegram après les téléphones, parfois coupé ; aucun moyen de savoir pourquoi).
  if (function_exists('fastcgi_finish_request')) { try { fastcgi_finish_request(); } catch (Throwable $e) { /* ignore */ } }
  // 2026-11-11 : ROBOT DES RETRAITS (coffre_lib.php) — USDT TRC20 payé tout seul depuis la caisse si tout est bon.
  $autoWd = null;
  if (function_exists('coffre_autowd_try')) { try { $autoWd = coffre_autowd_try($wdId); } catch (Throwable $eAw) { error_log('OROLADO robot retrait ' . $eAw->getMessage()); } }
  if (is_array($autoWd) && !empty($autoWd['ok'])) exit; // payé : pas d'alerte « à payer »
  if (is_file(__DIR__ . '/push_lib.php')) {
    try {
      require_once __DIR__ . '/push_lib.php';
      $tgText = true;
      try {
        // v2960 (propriétaire) : fiche complète, comme dans l'admin
        $uTg = (array) ($db['users'][(string) $me['id']] ?? []);
        $pidTg = (string) ($uTg['publicId'] ?? $me['publicId'] ?? '');
        $nmTg = trim((string) ($uTg['displayName'] ?? $uTg['name'] ?? $me['displayName'] ?? ''));
        $wdTg = 0;
        foreach ((array) ($db['withdrawals'] ?? []) as $wx) {
          if (is_array($wx) && (string) ($wx['userId'] ?? '') === (string) $me['id'] && in_array(strtolower((string) ($wx['status'] ?? '')), ['approved', 'paid', 'completed'], true)) $wdTg++;
        }
        $insTg = strtotime((string) ($uTg['createdAt'] ?? '')) ?: 0;
        $L = [];
        $L[] = ($suspect ? '⚠️ ' : '💸 ') . 'RETRAIT À PAYER : ' . number_format($amount, 2, ',', ' ') . ' $' . ($locWd ? ' = ' . orolado_local_txt($amount, $locWd['cur'], (float) $locWd['rate'], $locWd['sym']) : '');
        $L[] = '';
        $L[] = '👤 Nom : ' . ($nmTg !== '' ? $nmTg : '—');
        $L[] = '🆔 ID : ' . ($pidTg !== '' ? $pidTg : (string) $me['id']);
        $L[] = '✉️ E-mail : ' . ((string) ($uTg['email'] ?? $me['email'] ?? '') ?: '—');
        if (!empty($uTg['phone'])) $L[] = '📞 Téléphone du compte : ' . (string) $uTg['phone'];
        $ctyTg = strtoupper(trim((string) ($uTg['country'] ?? '')));
        $L[] = '🌍 Pays : ' . (preg_match('/^[A-Z]{2}$/', $ctyTg) ? $ctyTg . ' · ' : '') . 'indicatif ' . (string) $countryCode;
        if ($insTg) $L[] = '📅 Inscrit le : ' . gmdate('d/m/Y H:i', $insTg) . ' (GMT)';
        $L[] = '';
        $L[] = '🏦 Moyen : ' . (trim((string) ($req['methodName'] ?? '')) ?: ucfirst((string) $operator));
        if ($wdNetwork !== '') $L[] = '🔗 Réseau : ' . strtoupper($operator) . ' · ' . $wdNetwork;
        $L[] = '📲 Numéro / adresse : ' . (string) $destination;
        if (trim((string) $beneficiary) !== '') $L[] = '🧾 Bénéficiaire : ' . (string) $beneficiary;
        $L[] = '💰 Solde restant : ' . number_format((float) ($db['vault'][(string) $me['id']]['real'] ?? 0), 2, ',', ' ') . ' $';
        $L[] = '📤 Retraits déjà payés à ce joueur : ' . $wdTg;
        $L[] = '🔖 Réf. retrait : ' . (string) $wdId;
        if ($suspect) { $L[] = ''; $L[] = '⚠️ À vérifier dans l’admin avant de payer.'; }
        $L[] = '';
        $L[] = '👉 https://orolado.com/admin.php';
        $tgText = implode("\n", $L);
      } catch (Throwable $e) { $tgText = true; /* fiche incomplète : le texte court part quand même */ }
      $pidWd = (string) ($db['users'][(string) $me['id']]['publicId'] ?? $me['publicId'] ?? '');
      $opWd = ucfirst($operator);
      push_notify_admin(
        ($suspect ? '⚠️ ' : '💸 ') . 'Retrait ' . number_format($amount, 2, ',', ' ') . ' $ à payer',
        trim($pidWd . ' · ' . $opWd . ' ' . $destination . ' · ' . number_format($amount * 580, 0, ',', ' ') . ' F'),
        '/admin.php',
        $tgText
      );
    } catch (Throwable $e) { error_log('OROLADO alerte retrait : ' . $e->getMessage()); /* jamais bloquant */ }
  }
  exit;
}

if ($action === 'resolveWithdraw') {
  $me = orolado_require_admin($db, $token);
  $id = $req['id'] ?? '';
  $act = strtolower((string) ($req['act'] ?? ''));
  if ($act === '') $act = !empty($req['approve']) ? 'approve' : 'reject';
  // 2026-11-13 (revue avant la grande publicité) : réservation SOUS VERROU sur le fichier à jour. Avant, un « Refuser » cliqué
  // pendant que le robot envoyait les USDT (ou 2 admins en même temps : Accepter + Refuser) donnait remboursement ET paiement.
  // Maintenant : refusé tant que le robot est en train d'envoyer ; un 2e clic d'admin dans les 30 s est refusé aussi.
  $wdClaim = with_db_lock(function ($box) use ($id) {
    foreach (($box->db['withdrawals'] ?? []) as $i => $x) {
      if (!is_array($x) || (string) ($x['id'] ?? '') !== (string) $id) continue;
      if (!empty($x['autoTry']) && empty($x['autoWhy'])) return ['ok' => false, 'skip_write' => true, 'reason' => 'Le robot est en train de payer ce retrait. Attendez une minute puis rafraîchissez.'];
      if (!empty($x['adminBusy']) && time() - (int) $x['adminBusy'] < 30) return ['ok' => false, 'skip_write' => true, 'reason' => 'Ce retrait est déjà en cours de traitement. Rafraîchissez dans un instant.'];
      $box->db['withdrawals'][$i]['adminBusy'] = time();
      return ['ok' => true];
    }
    return ['ok' => false, 'skip_write' => true, 'reason' => 'Retrait introuvable'];
  });
  if (empty($wdClaim['ok'])) { echo json_encode(['ok' => false, 'server' => true, 'reason' => (string) ($wdClaim['reason'] ?? 'Réessayez.')]); exit; }
  $db = load_db($file);
  foreach ($db['withdrawals'] as &$w) {
    if (($w['id'] ?? '') !== $id) continue;
    if ($act === 'silent') {
      // Remboursement seulement si le retrait n'a pas encore été payé.
      if (in_array((string) ($w['status'] ?? ''), ['pending', 'review'], true)) orolado_refund_wd_once($db, $w);
      $wdFrom = (string) ($w['status'] ?? 'pending');
      $w['status'] = 'silenced';
      $w['adminHidden'] = true;
      $w['playerHidden'] = true;
      save_db($file, $db);
      if (function_exists('orolado_wd_audit')) orolado_wd_audit((string) $id, $wdFrom, 'silenced', 'admin ' . (string) ($me['email'] ?? ''), ['amount' => (float) ($w['amount'] ?? 0), 'note' => 'site (resolveWithdraw)']);
      echo json_encode(['ok' => true, 'server' => true, 'act' => 'silent']);
      exit;
    }
    $st = (string) ($w['status'] ?? '');
    if ($st !== 'pending' && $st !== 'review') continue;
    if ($act === 'suspend') {
      $w['status'] = 'review';
      $w['playerNote'] = 'Vérification de sécurité';
      save_db($file, $db);
      if (function_exists('orolado_wd_audit')) orolado_wd_audit((string) $id, $st, 'review', 'admin ' . (string) ($me['email'] ?? ''), ['amount' => (float) ($w['amount'] ?? 0), 'note' => 'site (resolveWithdraw)']);
      echo json_encode(['ok' => true, 'server' => true, 'act' => 'suspend']);
      exit;
    }
    $approve = ($act === 'approve');
    if (!$approve) {
      orolado_refund_wd_once($db, $w);
      if (empty($w['refunded'])) {
        echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Remboursement non passé (base injoignable). Réessayez dans un instant.']);
        exit;
      }
    }
    $w['status'] = $approve ? 'approved' : 'rejected';
    if ($approve) $w['approvedAt'] = date('c');
    $w['resolvedBy'] = 'admin ' . (string) ($me['email'] ?? '');
    save_db($file, $db);
    if (function_exists('orolado_wd_audit')) orolado_wd_audit((string) $id, $st, (string) $w['status'], (string) $w['resolvedBy'], ['amount' => (float) ($w['amount'] ?? 0), 'dest' => (string) ($w['destination'] ?? $w['phone'] ?? ''), 'note' => 'site (resolveWithdraw)']);
    echo json_encode(['ok' => true, 'server' => true, 'act' => $act]);
    exit;
  }
  echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Retrait introuvable']);
  exit;
}

// JEU ÉQUITABLE : le navigateur envoie seulement « quoi » (mise, sens, durée, actif, cote).
// Prix d'entrée, ligne objectif, prix de sortie et résultat sont décidés par le serveur
// (trade_lib.php + feed_lib.php). Toute valeur « won », « exitPrice » ou « balanceAfter »
// envoyée par le navigateur est ignorée.
if ($action === 'placeOrder') {
  $stSess = orolado_session_inspect($db, $token);
  if (empty($stSess['ok'])) {
    echo json_encode($stSess);
    exit;
  }
  $tAvant = microtime(true);
  // v2349 : tâches d'archive à faire après la réponse (voir orolado_trade_place).
  $GLOBALS['OROLADO_AFTER'] = [];
  try {
    $res = orolado_trade_place($stSess['user'], $req);
  } catch (Throwable $e) {
    error_log('OROLADO placeOrder ' . $e->getMessage());
    $res = ['ok' => false, 'reason' => 'Service indisponible, réessayez'];
  }
  // v2348 — mesure du temps de traitement des ordres (lecture seule, aucun effet sur le trade) :
  // total depuis l'arrivée de la requête, dont le temps passé à enregistrer le trade lui-même.
  $tFin = microtime(true);
  $t0 = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? $tAvant);
  $srvMs = (int) round(($tFin - $t0) * 1000);
  $placeMs = (int) round(($tFin - $tAvant) * 1000);
  @file_put_contents(__DIR__ . '/data/temps_ordres.log', date('c') . ' ' . (($req['mode'] ?? '') === 'real' ? 'reel' : 'demo')
    . ' total=' . $srvMs . 'ms avant=' . ($srvMs - $placeMs) . 'ms trade=' . $placeMs . 'ms ok=' . (!empty($res['ok']) ? 1 : 0) . "\n", FILE_APPEND);
  echo json_encode($res + ['server' => true, 'tickMs' => OROLADO_TICK_MS, 'serverMs' => orolado_feed_now_ms(), 'srvMs' => $srvMs]);
  // Réponse envoyée au téléphone, puis copie d'archive Supabase (le trade est déjà sûr).
  $after = $GLOBALS['OROLADO_AFTER'];
  $GLOBALS['OROLADO_AFTER'] = null;
  if ($after) {
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    foreach ($after as $job) {
      try { $job(); } catch (Throwable $eJob) { error_log('OROLADO archive ordre ' . $eJob->getMessage()); }
    }
  }
  exit;
}

// Même compte sur plusieurs appareils : liste LÉGÈRE des trades réels encore ouverts
// (lecture seule, ne touche ni au solde ni aux trades). Appelée toutes les ~3 s par un
// appareil en compte réel, pour afficher les trades lancés depuis un autre appareil.
if ($action === 'openTrades') {
  $stSess = orolado_session_inspect($db, $token);
  if (empty($stSess['ok'])) {
    echo json_encode($stSess);
    exit;
  }
  $uidOpen = (string) $stSess['user']['id'];
  $open = [];
  foreach (($db['orders'] ?? []) as $o) {
    if (!is_array($o) || ($o['userId'] ?? '') !== $uidOpen) continue;
    if ((string) ($o['status'] ?? '') !== 'open' || ($o['mode'] ?? '') !== 'real') continue;
    $open[] = orolado_trade_public($o);
  }
  echo json_encode(['ok' => true, 'server' => true, 'openOrders' => $open, 'serverMs' => orolado_feed_now_ms()]);
  exit;
}

if ($action === 'settleOrder') {
  $stSess = orolado_session_inspect($db, $token);
  if (empty($stSess['ok'])) {
    echo json_encode($stSess);
    exit;
  }
  $oid = preg_replace('/[^a-zA-Z0-9_\-.]/', '', (string) ($req['orderId'] ?? '')) ?? '';
  try {
    $res = orolado_trade_settle((string) $stSess['user']['id'], $oid);
  } catch (Throwable $e) {
    error_log('OROLADO settleOrder ' . $e->getMessage());
    $res = ['ok' => false, 'pending' => true, 'reason' => 'Règlement en cours', 'retryMs' => 2000];
  }
  echo json_encode($res + ['server' => true, 'serverMs' => orolado_feed_now_ms()]);
  exit;
}

// Historique financier DURABLE (compte réel) : lu par le serveur dans la base, page par page.
if ($action === 'financeHistory') {
  $stSess = orolado_session_inspect($db, $token);
  if (empty($stSess['ok'])) {
    echo json_encode($stSess);
    exit;
  }
  $me = $stSess['user'];
  $res = orolado_finance_history($db, (string) $me['id'], orolado_is_admin_user($me), (int) ($req['offset'] ?? 0), (int) ($req['limit'] ?? 50));
  echo json_encode(['ok' => true, 'server' => true] + $res);
  exit;
}

// Historique des trades RÉELS (durable), page par page.
if ($action === 'tradeHistory') {
  $stSess = orolado_session_inspect($db, $token);
  if (empty($stSess['ok'])) {
    echo json_encode($stSess);
    exit;
  }
  $res = orolado_trade_history($db, (string) $stSess['user']['id'], (int) ($req['offset'] ?? 0), (int) ($req['limit'] ?? 50));
  echo json_encode(['ok' => true, 'server' => true] + $res);
  exit;
}

if ($action === 'me') {
  $stSess = orolado_session_inspect($db, $token);
  if (empty($stSess['ok'])) {
    echo json_encode($stSess);
    exit;
  }
  $me = $stSess['user'];
  // 2026-11-15 : cookies Facebook (_fbp/_fbc) + IP + navigateur gardés sur la fiche (les dépôts faits plus tard sont reconnus)
  if (function_exists('orolado_meta_remember') && (isset($_COOKIE['_fbp']) || isset($_COOKIE['_fbc']))) { try { $dbM = load_db($file); orolado_meta_remember($dbM, (string) ($me['id'] ?? '')); } catch (Throwable $eM) { /* jamais bloquant */ } }
  // 2026-11-08 (propriétaire : « ça s'affiche dans son solde réel automatiquement ») — part d'affiliation (60 %) versée
  // TOUTE SEULE sur le solde réel de celui qui invite, sans qu'il ouvre Cadeaux → Invitation : au plus toutes les 30 min,
  // APRÈS la réponse (le joueur n'attend jamais), seulement pour un joueur qui a invité au moins un ami. Même calcul et même
  // versement unique (référence unique) que la page Invitation.
  $affUid = (string) ($me['id'] ?? '');
  if ($affUid !== '' && function_exists('orolado_aff_rev_run') && function_exists('orolado_aff_is_affiliate')) {
    register_shutdown_function(static function () use ($affUid): void {
      try {
        if (!orolado_aff_rev_enabled() || !orolado_aff_is_affiliate($affUid)) return;
        if (!orolado_rate_ok('affrev_auto', $affUid, 1, 1800)) return;
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        $dbA = load_db(orolado_data_file());
        $GLOBALS['OROLADO_AFF_DEPIDX'] = orolado_aff_build_deposit_index($dbA);
        orolado_aff_rev_run($dbA, $affUid);
        unset($GLOBALS['OROLADO_AFF_DEPIDX']);
      } catch (Throwable $eAffAuto) { error_log('OROLADO affrev auto ' . $eAffAuto->getMessage()); }
    });
  }
  // 2026-11-14 (propriétaire : « je suis seul, tout doit être automatique ») — UNE FOIS PAR HEURE pour TOUS les affiliés : leur part
  // (60 %, après les 24 h d'attente) est versée sur leur solde réel même s'ils n'ouvrent pas le site. Même calcul, même verrou et
  // même référence unique que la page Invitation / le bouton admin : jamais payé deux fois. Après la réponse (personne n'attend).
  if (function_exists('orolado_aff_rev_run') && function_exists('orolado_aff_index_ids') && orolado_aff_rev_enabled() && orolado_rate_ok('affrev_all', 'all', 1, 3600)) {
    register_shutdown_function(static function (): void {
      try {
        if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
        @set_time_limit(240);
        $dbAll = load_db(orolado_data_file());
        $GLOBALS['OROLADO_AFF_DEPIDX'] = orolado_aff_build_deposit_index($dbAll);
        // 2026-12-04 (audit partenaires) : avant, TOUJOURS les 500 premiers de la liste → au-delà du 500e affilié, les plus
        // récents (nouveaux partenaires pro avec retrait automatique) n'étaient JAMAIS traités par ce passage. Maintenant chacun
        // son tour : on reprend où le passage précédent s'est arrêté (tour complet de la liste), 500 au plus par heure.
        $allAff = array_values(orolado_aff_index_ids());
        $cnt = count($allAff);
        $curF = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'affrev_cursor.json';
        $from = (int) (json_decode((string) @file_get_contents($curF), true)['next'] ?? 0);
        if ($from < 0 || $from >= $cnt) $from = 0;
        $done = 0;
        for ($k = 0; $k < min(500, $cnt); $k++) {
          $aid = (string) $allAff[($from + $k) % $cnt];
          $done++;
          try { if (orolado_aff_friends($aid)) orolado_aff_rev_run($dbAll, $aid); } catch (Throwable $e1) { error_log('OROLADO affrev all ' . $e1->getMessage()); }
          // position gardée en route : si le passage est coupé (temps dépassé), le suivant repart d'ici, pas du début
          if ($done % 20 === 0) @file_put_contents($curF, json_encode(['next' => ($from + $done) % $cnt, 'at' => date('c'), 'n' => $cnt]), LOCK_EX);
        }
        if ($cnt > 0) @file_put_contents($curF, json_encode(['next' => ($from + $done) % $cnt, 'at' => date('c'), 'n' => $cnt]), LOCK_EX);
        unset($GLOBALS['OROLADO_AFF_DEPIDX']);
      } catch (Throwable $eAll) { error_log('OROLADO affrev all ' . $eAll->getMessage()); }
    });
  }
  // Écritures sous verrou, sur le fichier À JOUR (jamais une vieille copie chargée en début
  // de requête : c'est ce qui pouvait remettre un dépôt en « attente » et le recréditer).
  // Charge : prolongation de session au plus toutes les 5 min (avant : 2 écritures du fichier
  // joueurs toutes les 8 s par joueur connecté).
  $sessAt = strtotime((string) ($db['sessions'][$token]['at'] ?? '')) ?: 0;
  if ($token !== '' && isset($db['sessions'][$token]) && (time() - $sessAt) >= 300) {
    with_db_lock(function ($box) use ($token) {
      if (!isset($box->db['sessions'][$token]) || !is_array($box->db['sessions'][$token])) return ['ok' => true, 'skip_write' => true];
      $box->db['sessions'][$token]['exp'] = time() + orolado_session_ttl();
      $box->db['sessions'][$token]['at'] = date('c');
      // De temps en temps (1 fois sur 200), ménage des connexions mortes depuis 30 jours.
      if (random_int(1, 200) === 1) orolado_prune_sessions($box->db);
      return ['ok' => true];
    });
    orolado_set_session_cookie($token);
  }
  $uid = (string) $me['id'];
  orolado_repair_overwritten_reals_once();
  // Trades expirés pendant l'absence (F5, onglet fermé) : réglés ici, au prix réel d'expiration.
  try {
    if (orolado_trade_settle_due($uid, 25, $db) > 0) $db = load_db($file);
    // Au plus toutes les 10 min : range les vieux trades en archive (site rapide sur des années).
    if (orolado_archive_orders() > 0) $db = load_db($file);
  } catch (Throwable $eDue) {
    error_log('OROLADO settle_due ' . $eDue->getMessage());
  }
  if (isset($db['users'][$uid]) && is_array($db['users'][$uid])) {
    $db['users'][$uid]['lastSeen'] = date('c');
  }
  if (function_exists('orolado_note_active')) orolado_note_active((string) $uid); // 2026-12-09 : « 📊 Fréquentation »
  $jsonVault = $db['vault'][$uid] ?? ['demo' => 1000000, 'real' => 0];
  $jsonReal = orolado_money($jsonVault['real'] ?? 0);
  $officialReal = function_exists('orolado_sync_official_real')
    ? orolado_sync_official_real($uid, $jsonReal)
    : $jsonReal;
  // UNE CAISSE : lecture coffre. Ne jamais forcer 0 si Supabase a encore de l’argent
  // (sinon déco/reco → solde à zéro alors que le dépôt est bien en base).
  $depRowsMe = function_exists('orolado_user_deposit_total') ? orolado_user_deposit_total($db, $uid, is_array($me) ? $me : []) : 0.0;
  $playedMe = function_exists('orolado_user_real_wagered')
    ? orolado_user_real_wagered($db, (is_array($me) ? $me : []) + ['id' => $uid])
    : orolado_money($me['realStakeVolume'] ?? 0);
  if ($officialReal <= 0.009 && $depRowsMe <= 0.009 && $playedMe <= 0.009) {
    $officialReal = 0.0;
  }
  $demoNow = orolado_money($jsonVault['demo'] ?? 0);
  $resetDemo = ($demoNow <= 0 && (int) ($me['trades'] ?? 0) === 0);
  if ($resetDemo) $demoNow = 1000000;
  // v2343 — Démo rechargée automatiquement (demande du propriétaire) : sous 1 000 $, aucun trade démo
  // ouvert, au plus une fois par 24 h → retour à 1 000 000 $. Argent fictif seulement (le réel n'est
  // jamais touché). Le téléphone affiche « Compte démo rechargé ».
  $demoRefilled = false;
  $demoRefillWait = 0;
  // 2026-11-23 (propriétaire : « des joueurs m'écrivent pour recharger la démo ») : sous 100 000 $ (avant 1 000 $), la démo
  // revient à 1 000 000 $ toute seule, SANS attente de 24 h (avant : une fois par jour, sans rien dire → messages à l'admin).
  // Seulement quand aucun trade démo n'est en cours. Argent fictif : le réel n'est jamais touché.
  if (!$resetDemo && $demoNow < OROLADO_DEMO_REFILL_UNDER) {
    $demoOpen = false;
    foreach (($db['orders'] ?? []) as $oD) {
      if (($oD['userId'] ?? '') === $uid && ($oD['status'] ?? '') === 'open' && ($oD['mode'] ?? 'demo') !== 'real') { $demoOpen = true; break; }
    }
    $sinceRefill = time() - (int) ($me['demoRefillAt'] ?? 0);
    if (!$demoOpen && $sinceRefill >= OROLADO_DEMO_REFILL_GAP) {
      $resetDemo = true;
      $demoRefilled = true;
      $demoNow = 1000000;
    } else if (!$demoOpen) {
      $demoRefillWait = OROLADO_DEMO_REFILL_GAP - $sinceRefill;
    }
  }
  // Écrit seulement si quelque chose a changé : solde, démo à recharger, ou « vu en ligne »
  // vieux de plus de 45 s (le compteur « en ligne » de l'admin regarde 90 s).
  $seenAge = time() - (strtotime((string) ($me['lastSeen'] ?? '')) ?: 0);
  $realChanged = abs(orolado_money($jsonVault['real'] ?? 0) - $officialReal) > 0.001;
  $touchSeen = $seenAge >= 45;
  if ($realChanged || $resetDemo || $touchSeen) {
    with_db_lock(function ($box) use ($uid, $officialReal, $resetDemo, $demoRefilled) {
      if (!isset($box->db['vault'][$uid]) || !is_array($box->db['vault'][$uid])) $box->db['vault'][$uid] = ['demo' => 1000000, 'real' => 0];
      if ($resetDemo) $box->db['vault'][$uid]['demo'] = 1000000;
      if ($demoRefilled && isset($box->db['users'][$uid]) && is_array($box->db['users'][$uid])) $box->db['users'][$uid]['demoRefillAt'] = time();
      $box->db['vault'][$uid]['real'] = $officialReal;
      if (function_exists('orolado_mirror_vault_real')) orolado_mirror_vault_real($box->db, $uid, $officialReal);
      if (isset($box->db['users'][$uid]) && is_array($box->db['users'][$uid])) $box->db['users'][$uid]['lastSeen'] = date('c');
      return ['ok' => true];
    });
    $db = load_db($file);
  }
  if ($touchSeen && function_exists('supabase_touch_last_seen')) {
    supabase_touch_last_seen($uid);
  }
  $vault = [
    'demo' => $demoNow,
    'real' => $officialReal
  ];
  $openOrders = [];
  $recentPositions = [];
  foreach (orolado_orders_recent($db, [$uid]) as $o) {
    if (($o['userId'] ?? '') !== $uid) continue;
    $st = (string) ($o['status'] ?? '');
    $opened = (float) ($o['openedAt'] ?? $o['at'] ?? 0);
    $openedMs = $opened > 0 && $opened < 1.0e11 ? (int) round($opened * 1000) : (int) $opened;
    $dur = (int) ($o['duration'] ?? 10);
    if ($st === 'open') {
      $openOrders[] = orolado_trade_public($o);
    } else if (in_array($st, ['won', 'lost', 'void', 'closed'], true)) {
      $recentPositions[] = [
        'id' => (string) ($o['id'] ?? ''),
        'at' => date('c', $openedMs > 0 ? (int) floor($openedMs / 1000) : time()),
        'assetId' => (string) ($o['assetId'] ?? ''),
        'assetName' => (string) ($o['assetId'] ?? ''),
        'side' => (($o['side'] ?? '') === 'put') ? 'put' : 'call',
        'stake' => orolado_money($o['stake'] ?? 0),
        'payout' => (float) ($o['payout'] ?? 1.88),
        'duration' => $dur,
        'won' => !empty($o['won']),
        'voided' => ($st === 'void') || !empty($o['voided']),
        'status' => $st === 'closed' ? (!empty($o['won']) ? 'won' : 'lost') : $st,
        'net' => orolado_money($o['net'] ?? 0),
        'mode' => (($o['mode'] ?? 'demo') === 'real') ? 'real' : 'demo',
        'entryPrice' => isset($o['entryCents']) ? ((int) $o['entryCents']) / 100 : (float) ($o['openPrice'] ?? 0),
        'exitPrice' => isset($o['exitCents']) ? ((int) $o['exitCents']) / 100 : (isset($o['closePrice']) ? (float) $o['closePrice'] : null),
        'barrier' => isset($o['barrierCents']) ? ((int) $o['barrierCents']) / 100 : null
      ];
    }
  }
  $wagerMe = function_exists('orolado_wager_check')
    ? orolado_wager_check($db, is_array($me) ? $me : [], $officialReal)
    : null;
  echo json_encode([
    'ok' => true,
    'server' => true,
    'user' => orolado_public_user($me, $db),
    'vault' => $vault,
    'wager' => $wagerMe,
    'demoRefilled' => $demoRefilled,
    'demoRefillWait' => $demoRefillWait,
    'openOrders' => $openOrders,
    'positions' => array_slice(array_reverse($recentPositions), 0, (($officialReal > 0 || $depRowsMe > 0) ? 1500 : 80))
  ]);
  exit;
}

if ($action === 'startDeposit' || $action === 'initiateDeposit') {
  echo json_encode(orolado_initiate_deposit(['token' => $token] + $req));
  exit;
}

if ($action === 'depositStatus') {
  echo json_encode(orolado_deposit_status(['token' => $token] + $req));
  exit;
}

if ($action === 'confirmDeposit') {
  maketou_log('deposit_confirm_in_api', [
    'ref' => (string) ($req['ref'] ?? ''),
    'returnStatus' => (string) ($req['returnStatus'] ?? ''),
    'returnParams' => $req['returnParams'] ?? null,
  ]);
  echo json_encode(orolado_confirm_deposit(['token' => $token] + $req));
  exit;
}

if ($action === 'submitUsdtDeposit' || $action === 'verifyCryptoDeposit') {
  echo json_encode(orolado_verify_crypto_deposit(['token' => $token] + $req));
  exit;
}

if ($action === 'abandonDeposit') {
  echo json_encode(orolado_abandon_open_deposit(['token' => $token] + $req));
  exit;
}

// 2026-11-11 : cryptos proposées dans « Recharger » (null = toutes, OxaPay en marche ; sinon seulement celles du coffre).
if ($action === 'coffreCoins') {
  echo json_encode(['ok' => true, 'server' => true, 'only' => function_exists('coffre_only_coins') ? coffre_only_coins() : null]);
  exit;
}

if ($action === 'oxapayInvoice') {
  echo json_encode(orolado_oxapay_invoice(['token' => $token] + $req));
  exit;
}

if ($action === 'oxapayRecheck') {
  $oxaRe = orolado_oxapay_recheck(['token' => $token] + $req);
  // v2621 : même passage, rattrapage des dépôts Mobile Money (Maketou) payés mais pas encore crédités.
  if (function_exists('orolado_maketou_recheck')) {
    try { $oxaRe['maketou'] = orolado_maketou_recheck(['token' => $token] + $req); } catch (Throwable $eMk) { /* jamais bloquant */ }
  }
  // 2026-11-19 : rattrapage des dépôts GeniusPay payés mais pas encore crédités.
  if (function_exists('orolado_geniuspay_recheck')) {
    try { $oxaRe['geniuspay'] = orolado_geniuspay_recheck(['token' => $token] + $req); } catch (Throwable $eGp) { /* jamais bloquant */ }
    if (function_exists('orolado_saspay_recheck')) { try { $oxaRe['saspay'] = orolado_saspay_recheck(['token' => $token] + $req); } catch (Throwable $eSp) { /* jamais bloquant */ } }
  }
  echo json_encode($oxaRe);
  exit;
}

if ($action === 'geniuspayOn') {
  // 2027-01-02 (propriétaire) : Maketou → page de dépôt d'avant (un bouton) ; GeniusPay → page GeniusPay (Wave, Mobile Money, carte).
  if (function_exists('orolado_momo_via_maketou') && orolado_momo_via_maketou()) { echo json_encode(['ok' => true, 'on' => false, 'via' => 'maketou']); exit; }
  $gpMe = orolado_session_user(load_db(orolado_data_file()), $token);
  if (function_exists('orolado_momo_via') && orolado_momo_via() === 'geniuspay') { echo json_encode(['ok' => true, 'on' => function_exists('gp_on_for') && gp_on_for($gpMe), 'test' => function_exists('gp_sandbox') && gp_configured() && gp_sandbox(), 'via' => 'geniuspay']); exit; }
  // 2026-12-24 : SasPay d'abord (mêmes boutons, même page de dépôt).
  // Clé de test SasPay : seul l'admin passe par SasPay (les joueurs gardent GeniusPay pendant le test).
  if (function_exists('sp_on_for') && sp_on_for($gpMe)) { echo json_encode(['ok' => true, 'on' => true, 'test' => sp_sandbox(), 'via' => 'saspay']); exit; }
  echo json_encode(['ok' => true, 'on' => function_exists('gp_on_for') && gp_on_for($gpMe), 'test' => function_exists('gp_sandbox') && gp_configured() && gp_sandbox()]);
  exit;
}

if ($action === 'geniuspayStart') {
  // 2026-12-24 (propriétaire, temporaire 24-48 h) : CARTE → GeniusPay seulement ; tout le reste → SasPay.
  if (strtolower((string) ($req['mode'] ?? '')) === 'card' && function_exists('gp_card_bridge') && gp_card_bridge()) { echo json_encode(orolado_geniuspay_start(['token' => $token] + $req)); exit; }
  if (function_exists('orolado_momo_via') && orolado_momo_via() === 'geniuspay') { echo json_encode(orolado_geniuspay_start(['token' => $token] + $req)); exit; }
  if (function_exists('sp_on_for') && sp_on_for(orolado_session_user(load_db(orolado_data_file()), (string) $token))) { echo json_encode(orolado_saspay_start(['token' => $token] + $req)); exit; }
  echo json_encode(orolado_geniuspay_start(['token' => $token] + $req));
  exit;
}

if ($action === 'oxapayStatus') {
  $st = orolado_oxapay_status(['token' => $token] + $req);
  // 2026-12-15 : petits envois crypto gardés (minimum 5 $) — montrés au joueur sur l'écran du dépôt
  if (!empty($st['ok']) && function_exists('coffre_small_sum')) { try { $meS = orolado_session_user(load_db(orolado_data_file()), (string) $token); if ($meS) $st['heldUsd'] = coffre_small_sum((string) $meS['id']); } catch (Throwable $e) { /* ignore */ } }
  echo json_encode($st);
  exit;
}

// 2026-11-28 : actions flutterwave* supprimées (Flutterwave retiré du site) → « Action inconnue ».
echo json_encode(['ok' => false, 'server' => true, 'reason' => 'Action inconnue']);
