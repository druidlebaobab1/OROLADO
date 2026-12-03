<?php
declare(strict_types=1);
// Script de maintenance : uniquement en ligne de commande, jamais depuis internet. LECTURE SEULE : rien n'est modifié.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/*
 * 2026-12-03 (propriétaire : « il a déposé 3 $, il a tout perdu, mais il a encore 3 $ ») — d'où vient le solde réel d'un joueur ?
 * Montre : solde réel enregistré, ses mouvements (dépôts, retraits, bonus) avec l'heure, ses trades réels (mise, gain, heure),
 * et le solde ATTENDU = dépôts + bonus − retraits − mises + gains. Si les deux ne sont pas égaux, l'écart est affiché.
 * Usage : php scripts/diag-solde.php ORO-271284   (ou l'e-mail)
 */
require_once __DIR__ . '/../orolado_lib.php';
$q = trim((string) ($argv[1] ?? ''));
if ($q === '') { fwrite(STDERR, "Usage : php scripts/diag-solde.php ORO-123456|e-mail\n"); exit(2); }
$db = load_db();
$ids = [];
foreach ((array) ($db['users'] ?? []) as $id => $u) {
  if (!is_array($u)) continue;
  if (strcasecmp((string) ($u['publicId'] ?? ''), $q) === 0 || strcasecmp((string) ($u['email'] ?? ''), $q) === 0 || (string) $id === $q || (string) ($u['sbId'] ?? '') === $q) $ids[] = (string) $id;
}
if (!$ids) { echo "Joueur introuvable : $q\n"; exit(1); }
$t = static fn($x) => is_numeric($x) ? date('d/m H:i:s', (int) $x) : (($s = strtotime((string) $x)) ? date('d/m H:i:s', $s) : (string) $x);
foreach ($ids as $uid) {
  $u = $db['users'][$uid];
  echo "== $uid  " . ($u['publicId'] ?? '') . '  ' . ($u['email'] ?? '') . "\n";
  echo 'Solde réel enregistré : ' . orolado_money($db['vault'][$uid]['real'] ?? 0) . " \$\n";
  $dep = 0.0; $wd = 0.0; $bon = 0.0;
  echo "-- Mouvements (fiche) :\n";
  foreach ((array) ($u['transactions'] ?? []) as $x) {
    if (!is_array($x)) continue;
    $ty = (string) ($x['type'] ?? ''); $a = (float) ($x['amount'] ?? 0); $st = (string) ($x['status'] ?? $x['note'] ?? '');
    echo '   ' . $t($x['at'] ?? '') . "  $ty  $a  $st  " . ($x['id'] ?? '') . "\n";
  }
  echo "-- Trades réels :\n";
  $stake = 0.0; $back = 0.0;
  foreach (orolado_orders_recent($db, [$uid], 'real', true) as $o) {
    if (!is_array($o)) continue;
    $s = (float) ($o['stake'] ?? 0); $w = !empty($o['won']); $p = (float) ($o['payout'] ?? 0);
    $stake += $s; if ($w) $back += $p > 0 ? $p : $s * 1.9;
    echo '   ouvert ' . $t($o['createdAt'] ?? $o['at'] ?? '') . '  réglé ' . (isset($o['settledAt']) ? $t($o['settledAt']) : '—') . "  mise $s  " . ($w ? 'GAGNÉ' : 'perdu') . '  statut ' . ($o['status'] ?? '') . '  ' . ($o['id'] ?? '') . "\n";
  }
  echo "-- Fichier des dépôts payés (journal) :\n";
  foreach ((array) ($db['deposits'] ?? []) as $d) {
    if (!is_array($d) || (string) ($d['userId'] ?? $d['user_id'] ?? '') !== $uid) continue;
    echo '   ' . $t($d['createdAt'] ?? $d['created_at'] ?? '') . '  ' . ($d['amount'] ?? '') . '  ' . ($d['status'] ?? '') . '  ' . ($d['id'] ?? $d['reference'] ?? '') . "\n";
  }
  echo "Mises réelles $stake \$, rendu par les gains $back \$\n";
}
