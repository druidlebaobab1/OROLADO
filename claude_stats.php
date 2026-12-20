<?php
declare(strict_types=1);
/**
 * 2026-12-20 (propriétaire : « je suis seul, aide-moi à faire les chiffres ») — accès LECTURE SEULE pour Claude.
 * Seulement des CHIFFRES (dépôts, retraits, inscrits par jour) : aucun nom, e-mail, numéro ni adresse ; aucune action possible.
 * Clé créée / supprimée par l'admin (Fréquentation → « 🔑 Clé pour Claude »), envoyée dans l'en-tête X-Claude-Key.
 * Seule l'empreinte de la clé est gardée (data/claude_key.json).
 */
define('OROLADO_ADMIN_FUNCS_ONLY', true);
require __DIR__ . '/admin.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$given = (string) ($_SERVER['HTTP_X_CLAUDE_KEY'] ?? '');
$st = claude_key_state();
if ($given === '' || $st['hash'] === '' || !hash_equals($st['hash'], hash('sha256', $given))) {
  usleep(400000);
  http_response_code(401);
  echo '{"ok":false,"reason":"clé absente ou supprimée"}';
  exit;
}
@set_time_limit(60);

$freq = admin_freq_payload([]);
$wdOpenN = 0; $wdOpenS = 0.0; $wdOpen = [];
$wdBy = []; $from30 = time() - 30 * 86400;
foreach (admin_withdrawals() as $w) {
  if (!is_array($w)) continue;
  $u = (string) ($w['userId'] ?? '');
  $amt = abs((float) ($w['amount'] ?? 0));
  $p = $u !== '' ? substr(hash('sha256', 'oro|' . $u), 0, 8) : '?';
  if (admin_wd_is_open($w)) {
    $wdOpenN++; $wdOpenS += $amt;
    $wdOpen[] = ['p' => $p, 'amt' => round($amt, 2), 'at' => substr((string) ($w['createdAt'] ?? ''), 0, 16)];
  } elseif (admin_wd_is_paid($w)) {
    $t = admin_ts(admin_wd_paid_at($w));
    if ($t >= $from30) { $wdBy[$p] = ($wdBy[$p] ?? ['p' => $p, 'wd30' => 0.0, 'n' => 0]); $wdBy[$p]['wd30'] += $amt; $wdBy[$p]['n']++; }
  }
}
// dépôts des mêmes joueurs (anonymes) pour voir qui retire plus qu'il ne dépose
$depBy = [];
foreach (admin_deposits() as $dp) {
  if (!is_array($dp) || !admin_dep_is_paid($dp)) continue;
  $u = (string) ($dp['userId'] ?? ''); if ($u === '') continue;
  $p = substr(hash('sha256', 'oro|' . $u), 0, 8);
  $t = admin_ts((string) ($dp['createdAt'] ?? ''));
  $depBy[$p]['all'] = ($depBy[$p]['all'] ?? 0) + max(0.0, (float) ($dp['amount'] ?? 0));
  if ($t >= $from30) $depBy[$p]['d30'] = ($depBy[$p]['d30'] ?? 0) + max(0.0, (float) ($dp['amount'] ?? 0));
}
foreach ($wdBy as $p => &$r) { $r['wd30'] = round($r['wd30'], 2); $r['dep30'] = round((float) ($depBy[$p]['d30'] ?? 0), 2); $r['depAll'] = round((float) ($depBy[$p]['all'] ?? 0), 2); }
unset($r);
usort($wdBy, static fn($a, $b) => $b['wd30'] <=> $a['wd30']);
foreach ($wdOpen as &$o) { $o['depAll'] = round((float) ($depBy[$o['p']]['all'] ?? 0), 2); }
unset($o);

echo json_encode([
  'ok' => true,
  'now' => gmdate('c'),
  'note' => 'jours en UTC ; ds = dépôts payés ($), dn = nombre, du = joueurs, ws = retraits payés ($), s = inscrits, f = 1ers dépôts, v = visiteurs, c = connectés',
  'freq' => $freq,
  'pending' => ['n' => $wdOpenN, 'sum' => round($wdOpenS, 2), 'list' => array_slice($wdOpen, 0, 50)],
  'topWithdraw30' => array_slice(array_values($wdBy), 0, 30),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
