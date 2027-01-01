<?php
declare(strict_types=1);

/*
 * 2026-12-24 (propriétaire : « on supprime GeniusPay complètement, ce sont des voleurs ; on branche SasPay ») —
 * Mobile Money et carte par SasPay. Doc : https://docs.saspay.me (spec : /api-reference/openapi.json).
 *
 *  - Clés : collées par le propriétaire dans l'admin 🔑 (data/.env), JAMAIS dans le code ni dans le chat :
 *      SASPAY_SECRET_KEY     = clé API (sk_live_… = argent réel, tous les joueurs ; sk_test_… = sandbox, compte admin seulement)
 *      SASPAY_WEBHOOK_SECRET = secret du webhook (Développeur → Webhooks → Changer le secret)
 *  - Dès que SASPAY_SECRET_KEY est collée, TOUS les nouveaux dépôts Mobile Money / carte passent par SasPay et GeniusPay
 *    n'est plus jamais utilisé pour un nouveau dépôt (les anciens dépôts GeniusPay restent vérifiés / crédités).
 *  - La page de dépôt ne change pas : les boutons appellent toujours geniuspayOn / geniuspayStart (api.php), qui passent ici.
 *  - Crédit UNIQUEMENT quand l'API SasPay dit payé pour CE dépôt (identifiant SasPay noté à la création) ; montant pris
 *    chez SasPay, jamais dans le message reçu ; jamais plus que le montant demandé ; une seule fois (credit_paid_deposit).
 */

function sp_env(string $k): string {
  orolado_load_env();
  return trim((string) (getenv($k) ?: ($_ENV[$k] ?? $_SERVER[$k] ?? '')));
}
function sp_key(): string { return sp_env('SASPAY_SECRET_KEY'); }
function sp_configured(): bool {
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_SP'])) return true;
  return preg_match('/^sk_(live|test)_/', sp_key()) === 1;
}
function sp_sandbox(): bool {
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_SP_SANDBOX'])) return (bool) $GLOBALS['OROLADO_FAKE_SP_SANDBOX'];
  return str_starts_with(sp_key(), 'sk_test_');
}
function sp_base(): string { return sp_sandbox() ? 'https://sandbox-api.saspay.me/api/v1' : 'https://api.saspay.me/api/v1'; }
/** SasPay utilisable par ce joueur ? Live : tous. Test : compte admin seulement. */
function sp_on_for(?array $me): bool {
  if (!sp_configured() || !$me) return false;
  if (sp_env('SASPAY_OFF') === '1') return false;
  return !sp_sandbox() || orolado_is_admin_user($me);
}

function sp_http(string $method, string $path, ?array $body = null, string $idem = ''): array {
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_SP']) && is_callable($GLOBALS['OROLADO_FAKE_SP'])) return ($GLOBALS['OROLADO_FAKE_SP'])($method, $path, $body);
  if (!function_exists('curl_init') || !sp_configured()) return ['_http' => 0];
  $h = ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer ' . sp_key()];
  if ($idem !== '') $h[] = 'Idempotency-Key: ' . $idem;
  $ch = curl_init(sp_base() . $path);
  $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_HTTPHEADER => $h];
  if (strtoupper($method) === 'POST') {
    $opts[CURLOPT_POST] = true;
    $opts[CURLOPT_POSTFIELDS] = json_encode($body ?? new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  }
  curl_setopt_array($ch, $opts);
  $raw = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  $json = is_string($raw) ? json_decode($raw, true) : null;
  if (!is_array($json)) return ['_http' => $code];
  $json['_http'] = $code;
  return $json;
}
/** Contenu utile d'une réponse (enveloppe { success, data, code } ou objet direct). */
function sp_data(array $res): array {
  if (isset($res['data']) && is_array($res['data'])) return $res['data'];
  return $res;
}
function sp_err(array $res): string {
  $e = $res['error'] ?? null;
  if (is_array($e)) return trim((string) ($e['message'] ?? '') . ' ' . (string) ($e['code'] ?? ''));
  return (string) ($res['message'] ?? ('http ' . (int) ($res['_http'] ?? 0)));
}

/** Alerte Pushover pour un souci SasPay (au plus 1 fois / 20 min par sorte de souci). */
function sp_alert(string $kind, string $msg): void {
  if (PHP_SAPI === 'cli' || !is_file(__DIR__ . '/po_lib.php')) return;
  if (function_exists('orolado_rate_ok') && !orolado_rate_ok('sp_alert', $kind, 1, 1200)) return;
  register_shutdown_function(static function () use ($msg) {
    try { require_once __DIR__ . '/push_lib.php'; require_once __DIR__ . '/po_lib.php'; if (po_ready()) po_send('⚠️ SasPay : dépôt en problème', $msg, '/admin.php', 1); } catch (Throwable $e) { /* jamais bloquant */ }
  });
}

/** Carte désactivée chez SasPay ? (noté 6 h après un refus card_payments_disabled) */
function sp_card_off(bool $set = false): bool {
  $f = orolado_data_dir() . '/saspay_card_off.json';
  if ($set) { @file_put_contents($f, (string) time(), LOCK_EX); return true; }
  return is_file($f) && time() - (int) @file_get_contents($f) < 6 * 3600;
}

function sp_is_ours(array $d): bool {
  return strtolower((string) ($d['operator'] ?? '')) === 'saspay' || str_starts_with(strtolower((string) ($d['id'] ?? '')), 'sp_');
}

/**
 * RÈGLE DU PROPRIÉTAIRE (2026-12-25, pour TOUS les moyens de paiement) : l'agrégateur reçoit une adresse qui RESSEMBLE à celle
 * du joueur mais n'est jamais la vraie : même fin (@gmail.com, @yahoo.fr…), et 3 caractères au hasard changés avant le @
 * (une lettre → une autre lettre, un chiffre → un autre chiffre). Jamais le nom du site dedans.
 */
function orolado_mask_email(string $real): string {
  $real = strtolower(trim($real));
  if (!preg_match('/^([^@\s]+)@([a-z0-9.\-]+\.[a-z]{2,})$/', $real, $m)) {
    $m = [0, 'user' . random_int(1000, 9999) . chr(random_int(97, 122)) . chr(random_int(97, 122)), 'gmail.com'];
  }
  $loc = $m[1];
  $pos = [];
  for ($i = 0; $i < strlen($loc); $i++) if (ctype_alnum($loc[$i])) $pos[] = $i;
  while (count($pos) < 3) { $loc .= (string) random_int(0, 9); $pos[] = strlen($loc) - 1; }
  $keys = (array) array_rand(array_flip($pos), 3);
  foreach ($keys as $i) {
    $c = $loc[$i];
    do { $n = ctype_digit($c) ? (string) random_int(0, 9) : chr(random_int(97, 122)); } while ($n === $c);
    $loc[$i] = $n;
  }
  return $loc . '@' . $m[2];
}

/**
 * Le joueur ouvre un paiement. mode : 'checkout' (page SasPay : le joueur choisit son opérateur),
 * 'wave' (numéro Wave tapé sur OROLADO : Wave Côte d'Ivoire / Sénégal), 'card' (carte Visa / Mastercard, en USD).
 */
function orolado_saspay_start(array $req): array {
  $tok = trim((string) ($req['token'] ?? ''));
  if ($tok !== '' && !orolado_rate_ok('pay_saspay', $tok, 30, 3600)) return ['ok' => false, 'server' => true, 'rate' => true, 'reason' => 'Trop de demandes. Réessayez dans un moment.'];
  $db = load_db(orolado_data_file());
  $me = orolado_session_user($db, $tok);
  if (!$me) return ['ok' => false, 'server' => true, 'reason' => 'Session invalide', 'code' => 'session'];
  if (!sp_on_for($me)) return ['ok' => false, 'server' => true, 'code' => 'off', 'reason' => 'SasPay pas activé'];
  $amountUsd = orolado_money($req['amount'] ?? 0);
  $min = defined('OROLADO_DEP_MIN') ? OROLADO_DEP_MIN : 3.0;
  if ($amountUsd + 0.0001 < $min) return ['ok' => false, 'server' => true, 'code' => 'min', 'min' => $min, 'reason' => 'Le dépôt minimum est de $' . $min . '.'];
  if (function_exists('orolado_deposit_over_cap') && orolado_deposit_over_cap($amountUsd)) return ['ok' => false, 'server' => true, 'code' => 'max', 'reason' => 'Montant trop élevé.'];
  $cfa = max(200, orolado_usd_to_cfa_int($amountUsd));
  $mode = strtolower(trim((string) ($req['mode'] ?? 'checkout')));
  if (!in_array($mode, ['checkout', 'wave', 'card'], true)) $mode = 'checkout';
  $digits = ''; $country = 'CI';
  if ($mode === 'wave') {
    $digits = preg_replace('/\D/', '', (string) ($req['phone'] ?? '')) ?? '';
    if (strlen($digits) === 10 && $digits[0] === '0') $digits = '225' . $digits;
    $okCi = strlen($digits) === 13 && str_starts_with($digits, '225');
    $okSn = strlen($digits) === 12 && str_starts_with($digits, '221');
    $okBf = strlen($digits) === 11 && str_starts_with($digits, '226');
    if (!$okCi && !$okSn && !$okBf) return ['ok' => false, 'server' => true, 'code' => 'phone', 'reason' => 'Numéro Wave invalide.'];
    $country = $okSn ? 'SN' : ($okBf ? 'BF' : 'CI');
    // SasPay n'a pas Wave au Burkina : page SasPay du Burkina (Orange, Moov).
    if ($okBf) $mode = 'checkout';
  }
  $uid = (string) $me['id'];
  $ref = 'sp_' . substr(preg_replace('/[^a-zA-Z0-9]/', '', $uid) ?? '', 0, 24) . '_' . bin2hex(random_bytes(6));
  $origin = rtrim(orolado_public_origin(), '/');
  $ret = $origin . '/api/saspay-return.php?ref=' . rawurlencode($ref);
  $sandbox = sp_sandbox();
  $name = trim((string) ($me['displayName'] ?? ''));
  $name = $name !== '' ? mb_substr(preg_replace('/[^\p{L}\p{N} \-\']/u', '', $name) ?: 'Joueur', 0, 40) : 'Joueur';
  $parts = preg_split('/\s+/', $name) ?: ['Joueur'];
  $first = (string) ($parts[0] ?? 'Joueur'); $last = trim(implode(' ', array_slice($parts, 1))) ?: 'OROLADO';
  $email = orolado_mask_email((string) ($me['email'] ?? ''));
  $meta = ['ref' => $ref, 'user' => substr(hash('sha256', $uid), 0, 16)];
  with_db_lock(function ($box) use ($ref, $uid, $amountUsd, $cfa, $mode, $sandbox, $digits) {
    if (!isset($box->db['deposits']) || !is_array($box->db['deposits'])) $box->db['deposits'] = [];
    $box->db['deposits'][] = [
      'id' => $ref, 'ref' => $ref, 'userId' => $uid, 'operator' => 'saspay', 'status' => 'PENDING',
      'amount' => $amountUsd, 'payAmount' => $mode === 'card' ? $amountUsd : $cfa, 'payCurrency' => $mode === 'card' ? 'USD' : 'XOF',
      'method' => 'saspay_' . $mode, 'sandbox' => $sandbox, 'customerPhone' => $digits !== '' ? '+' . $digits : '', 'currency' => 'USD',
      'clientIp' => orolado_request_ip(), 'userAgent' => orolado_request_ua(), 'at' => date('c'),
    ];
    return ['ok' => true];
  });
  if (function_exists('supabase_insert_deposit')) {
    supabase_insert_deposit(['id' => $ref, 'user_id' => orolado_balance_uuid($db, $uid), 'amount' => $amountUsd, 'status' => 'PENDING', 'reference' => $ref, 'operator' => 'saspay']);
  }
  $openSession = function () use ($cfa, $email, $name, $ret, $meta, $digits, $country) {
    $body = ['amount' => number_format($cfa, 2, '.', ''), 'currency' => 'XOF', 'description' => 'Recharge OROLADO',
      'customer_email' => $email, 'customer_name' => $name, 'return_url' => $ret, 'metadata' => $meta];
    if ($digits !== '') { $body['country'] = $country; $body['customer_phone'] = '+' . $digits; }
    return sp_http('POST', '/checkout-sessions/', $body);
  };
  // 2026-12-24 : carte pas activée chez SasPay (card_payments_disabled) → directement la page SasPay (le joueur paie quand même).
  // 2026-12-24 (propriétaire) : carte pas encore activée chez SasPay → le bouton carte ouvre TOUJOURS la page SasPay.
  // Quand la carte sera activée, enlever cette ligne pour revenir au paiement carte direct.
  if ($mode === 'card') $mode = 'checkout';
  if ($mode === 'card' && sp_card_off()) $mode = 'checkout';
  if ($mode === 'checkout') {
    $res = $openSession();
    $kind = 'session';
  } else {
    $phone = $digits !== '' ? '+' . $digits : '+2250700000000';
    $body = ['currency' => $mode === 'card' ? 'USD' : 'XOF', 'country' => $country,
      'network' => $mode === 'card' ? 'card' : ($country === 'SN' ? 'wave_sn' : 'wave_ci'),
      'amount' => $mode === 'card' ? number_format($amountUsd, 2, '.', '') : number_format($cfa, 2, '.', ''),
      'description' => 'Recharge OROLADO', 'metadata' => $meta, 'return_url' => $ret,
      'customer' => ['email' => $email, 'first_name' => $first, 'last_name' => $last, 'phone' => $phone]];
    $res = sp_http('POST', '/payments/softpay/', $body, $ref);
    $kind = 'payment';
    $d0 = sp_data($res);
    if ((string) ($d0['id'] ?? '') === '' || !preg_match('#^https://#i', (string) ($d0['checkout_url'] ?? ''))) {
      // Carte ou Wave refusé par SasPay → on ouvre la page SasPay à la place (jamais un joueur bloqué).
      if ($mode === 'card' && stripos(sp_err($res), 'card_payments_disabled') !== false) sp_card_off(true);
      error_log('OROLADO saspay ' . $mode . ' refusé, page SasPay à la place : ' . sp_err($res));
      $res = $openSession();
      $kind = 'session';
      sp_mark($ref, ['method' => 'saspay_' . $mode . '_page', 'payAmount' => $cfa, 'payCurrency' => 'XOF']);
    }
  }
  $d = sp_data($res);
  $spId = (string) ($d['id'] ?? '');
  $url = (string) ($d['checkout_url'] ?? '');
  if ($spId === '' || !preg_match('#^https://#i', $url)) {
    $why = sp_err($res);
    error_log('OROLADO saspay refus : ' . $why);
    sp_alert('refus', 'SasPay a refusé d\'ouvrir un paiement (' . $mode . ', ' . $amountUsd . ' $) : ' . substr($why, 0, 120) . '. Si ça se répète, regardez la clé SasPay dans l\'admin 🔑.');
    sp_mark($ref, ['status' => 'FAILED', 'failWhy' => substr($why, 0, 160)]);
    return ['ok' => false, 'server' => true, 'code' => 'sp', 'reason' => 'Paiement momentanément indisponible. Réessayez dans un instant.', 'detail' => substr($why, 0, 160)];
  }
  sp_mark($ref, ['spId' => $spId, 'spKind' => $kind, 'sellId' => $spId]);
  return ['ok' => true, 'server' => true, 'ref' => $ref, 'url' => $url, 'redirect' => $url, 'mode' => $mode, 'sandbox' => $sandbox];
}

function sp_mark(string $ref, array $set): void {
  with_db_lock(function ($box) use ($ref, $set) {
    foreach (($box->db['deposits'] ?? []) as $i => $d) {
      if (is_array($d) && (string) ($d['id'] ?? '') === $ref) {
        if (strtoupper((string) ($d['status'] ?? '')) !== 'PENDING' && isset($set['status'])) unset($set['status']);
        $box->db['deposits'][$i] = array_merge($d, $set);
        break;
      }
    }
    return ['ok' => true];
  });
}

function sp_find_dep(string $ref): ?array {
  if ($ref === '') return null;
  foreach (array_reverse(load_db(orolado_data_file())['deposits'] ?? []) as $d) {
    if (is_array($d) && (strcasecmp((string) ($d['id'] ?? ''), $ref) === 0 || strcasecmp((string) ($d['spId'] ?? ''), $ref) === 0)) return $d;
  }
  return null;
}

/** Demande à SasPay si CE dépôt est payé (jamais de confiance dans un message reçu). */
function sp_verify(array $dep): array {
  $id = (string) ($dep['spId'] ?? '');
  if ($id === '' || !preg_match('/^[A-Za-z0-9_\-]{6,80}$/', $id)) return ['paid' => false, 'r' => 'pas de référence SasPay'];
  if (($dep['spKind'] ?? '') === 'session') {
    $st = sp_data(sp_http('GET', '/checkout-sessions/' . rawurlencode($id) . '/status/'));
    if (!$st || !isset($st['status'])) return ['paid' => false, 'r' => 'SasPay ne répond pas'];
    if (strtoupper((string) $st['status']) !== 'PAID' || strtoupper((string) ($st['transaction_status'] ?? 'SUCCESS')) !== 'SUCCESS') return ['paid' => false, 'r' => 'pas payé chez SasPay (' . ($st['status'] ?? '?') . ')'];
    $full = sp_data(sp_http('GET', '/checkout-sessions/' . rawurlencode($id) . '/'));
    $amt = (float) ($full['amount'] ?? 0); $cur = strtoupper((string) ($full['currency'] ?? ''));
  } else {
    $tx = sp_data(sp_http('GET', '/payments/' . rawurlencode($id) . '/verify/'));
    if (!$tx || !isset($tx['status'])) return ['paid' => false, 'r' => 'SasPay ne répond pas'];
    if (strtoupper((string) $tx['status']) !== 'SUCCESS') return ['paid' => false, 'r' => 'pas payé chez SasPay (' . ($tx['status'] ?? '?') . ')'];
    $amt = (float) ($tx['requested_amount'] ?? $tx['amount'] ?? 0); $cur = strtoupper((string) ($tx['currency'] ?? ''));
  }
  $usd = ($cur === 'XOF' || $cur === 'XAF') ? orolado_cfa_to_usd($amt) : ($cur === 'USD' ? orolado_money($amt) : 0.0);
  // 2027-01-02 (propriétaire) : le moyen de paiement choisi chez SasPay (Orange, MTN, Moov, Wave…) est gardé pour l'admin
  $net = sp_pick_net(array_filter([$full ?? null, $st ?? null, $tx ?? null], 'is_array'));
  return ['paid' => true, 'spId' => $id, 'amount_usd' => $usd, 'amount' => $amt, 'currency' => $cur, 'net' => $net];
}

/** Cherche le réseau / opérateur dans une réponse SasPay (noms de champs possibles, y compris imbriqués). */
function sp_pick_net(array $parts): string {
  $keys = ['network', 'payment_network', 'operator', 'mobile_operator', 'provider', 'payment_provider', 'payment_method', 'method', 'channel', 'wallet', 'payment_type'];
  $walk = static function ($a, int $depth) use (&$walk, $keys): string {
    if (!is_array($a) || $depth > 3) return '';
    foreach ($keys as $k) if (isset($a[$k]) && is_scalar($a[$k])) { $v = strtolower(trim((string) $a[$k])); if ($v !== '' && preg_match('/^[a-z0-9_\- ]{2,40}$/', $v) && !in_array($v, ['saspay', 'checkout', 'softpay', 'mobile_money', 'mobilemoney'], true)) return $v; }
    foreach ($a as $v) if (is_array($v)) { $r = $walk($v, $depth + 1); if ($r !== '') return $r; }
    return '';
  };
  foreach ($parts as $p) { $r = $walk($p, 0); if ($r !== '') return $r; }
  return '';
}

function sp_credit(array $dep, array $proof): array {
  $ref = (string) ($dep['id'] ?? '');
  $usd = orolado_money($proof['amount_usd'] ?? 0);
  $pending = orolado_money($dep['amount'] ?? 0);
  // Arrondis FCFA ↔ USD : on accepte 3 % d'écart ; plus bas = pas crédité (on prévient l'admin).
  if ($usd <= 0 || ($pending > 0 && $usd + 0.0001 < $pending * 0.97)) {
    sp_alert('montant', 'Paiement ' . $ref . ' payé chez SasPay mais montant ' . $usd . ' $ au lieu de ' . $pending . ' $ : pas crédité. Vérifiez sur SasPay.');
    orolado_health_event('Dépôts', 'SasPay : paiement ' . $ref . ' confirmé mais montant ' . $usd . ' $ ≠ ' . $pending . ' $ — pas crédité. Vérifiez sur SasPay.', 'warn');
    return ['ok' => false, 'code' => 'amount_unverified'];
  }
  if ($pending > 0) $usd = $pending; // toujours le montant demandé, jamais plus
  $paid = credit_paid_deposit(['ref' => $ref, 'amount' => $usd, 'extId' => (string) ($proof['spId'] ?? $ref), 'paid' => true,
    'creditReceived' => true, 'allowSmall' => true, 'operator' => 'saspay']);
  if (!empty($paid['ok']) || !empty($paid['duplicate'])) {
    $net = (string) ($proof['net'] ?? '');
    if ($net !== '') { try { with_db_lock(static function ($box) use ($ref, $net) { foreach (($box->db['deposits'] ?? []) as $i => $d) if (is_array($d) && (string) ($d['id'] ?? '') === $ref) { $box->db['deposits'][$i]['payNet'] = $net; break; } return ['ok' => true]; }); } catch (Throwable $e) { /* affichage seulement */ } }
    $uid = (string) ($dep['userId'] ?? '');
    $vault = $uid !== '' ? orolado_crypto_vault(load_db(orolado_data_file()), $uid) : null;
    if ($uid !== '' && $vault && function_exists('supabase_sync_real_min')) supabase_sync_real_min($uid, $vault['real'] ?? 0);
    return ['ok' => true, 'paid' => empty($paid['duplicate']), 'duplicate' => !empty($paid['duplicate']), 'amount' => orolado_money($paid['amount'] ?? $usd), 'vault' => $vault, 'ref' => $ref];
  }
  return ['ok' => false, 'code' => 'credit'];
}

function sp_check_dep(array $dep): array {
  if (!sp_configured()) return ['r' => 'SasPay non configuré'];
  if (strtoupper((string) ($dep['status'] ?? '')) !== 'PENDING') return ['r' => 'déjà traité'];
  $p = sp_verify($dep);
  if (empty($p['paid'])) return ['r' => (string) ($p['r'] ?? 'pas payé')];
  $c = sp_credit($dep, $p);
  return ['r' => !empty($c['ok']) ? 'payé chez SasPay' : 'payé mais crédit refusé (' . ($c['code'] ?? '?') . ')', 'paid' => !empty($c['ok']) ? 1 : 0];
}

function orolado_saspay_confirm(array $req, array $dep): array {
  sp_check_dep($dep);
  $ref = (string) ($dep['id'] ?? '');
  $out = orolado_deposit_status(['token' => $req['token'] ?? '', 'ref' => $ref]);
  $out['ref'] = $ref;
  $out['success'] = !empty($out['paid']);
  $out['new_balance'] = orolado_money($out['vault']['real'] ?? 0);
  if (empty($out['paid'])) { $out['status'] = 'PENDING'; $out['pending'] = true; } else { $out['status'] = 'COMPLETED'; }
  return $out;
}

/** Pendant que le joueur attend : ses dépôts SasPay des dernières 48 h (4 au plus, toutes les 60 s). */
function orolado_saspay_recheck(array $req): array {
  if (!sp_configured()) return ['ok' => true, 'skipped' => true];
  $db = load_db(orolado_data_file());
  $me = orolado_session_user($db, (string) ($req['token'] ?? ''));
  if (!$me) return ['ok' => false, 'server' => true, 'code' => 'session'];
  $uid = (string) $me['id'];
  if (!orolado_rate_ok('sp_recheck', $uid, 1, 60)) return ['ok' => true, 'skipped' => true];
  return sp_sweep($db, $uid, 4);
}
function sp_sweep(array $db, string $uid, int $max): array {
  $cut = time() - 48 * 3600; $n = 0; $credited = 0;
  foreach (array_reverse($db['deposits'] ?? []) as $d) {
    if (!is_array($d) || !sp_is_ours($d) || ($uid !== '' && (string) ($d['userId'] ?? '') !== $uid)) continue;
    if (strtoupper((string) ($d['status'] ?? '')) !== 'PENDING' || (strtotime((string) ($d['at'] ?? '')) ?: 0) < $cut) continue;
    $r = sp_check_dep($d);
    if (!empty($r['paid'])) $credited++;
    if (++$n >= $max) break;
  }
  return ['ok' => true, 'checked' => $n, 'credited' => $credited];
}

/** Message de SasPay (webhook). Signature HMAC vérifiée si le secret est collé ; le crédit passe TOUJOURS par sp_verify(). */
function orolado_saspay_webhook(string $raw, array $headers): array {
  $secret = sp_env('SASPAY_WEBHOOK_SECRET');
  if ($secret !== '') {
    $ts = (string) ($headers['ts'] ?? ''); $sig = strtolower((string) ($headers['sig'] ?? ''));
    if (!ctype_digit($ts) || abs(time() - (int) $ts) > 300) return ['http' => 403, 'body' => 'timestamp'];
    if (!hash_equals(hash_hmac('sha256', $ts . '.' . $raw, $secret), $sig)) return ['http' => 403, 'body' => 'signature'];
  }
  $p = json_decode($raw, true);
  if (is_array($p) && str_starts_with((string) ($p['event'] ?? ''), 'transaction.')) {
    $db = load_db(orolado_data_file());
    // On ne sait pas toujours relier le message au dépôt (page de paiement) : on revérifie les dépôts SasPay en attente.
    sp_sweep($db, '', 12);
  }
  return ['http' => 200, 'body' => 'OK'];
}

function orolado_saspay_return(array $q): void {
  $ref = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) ($q['ref'] ?? '')) ?? '';
  $dep = sp_find_dep($ref);
  if ($dep && sp_is_ours($dep)) { try { sp_check_dep($dep); } catch (Throwable $e) { /* la surveillance prendra le relais */ } }
  $origin = rtrim(orolado_public_origin(), '/');
  header('Location: ' . $origin . '/?deposit=success' . ($ref !== '' ? '&ref=' . rawurlencode($ref) : ''), true, 302);
  exit;
}
