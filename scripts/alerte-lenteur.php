<?php
declare(strict_types=1);
// Ligne de commande seulement (lancé par serveur-direct/direct.js) : jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-12-01 (propriétaire : « quand le site devient très lent parce qu'il y a du monde, je veux une notification ») —
 *   php scripts/alerte-lenteur.php lent <ms>   → alerte (au plus une fois par 30 min tant que ça dure)
 *   php scripts/alerte-lenteur.php ok <ms>     → « revenu à la normale » (seulement après une alerte)
 * Envoi : téléphones admin + Telegram (push_notify_admin), Pushover s'il est réglé, et la liste « Santé du site » de l'admin.
 */
$root = dirname(__DIR__);
require_once $root . '/orolado_lib.php';
$mode = (string) ($argv[1] ?? '');
$ms = max(0, (int) ($argv[2] ?? 0));
if (!in_array($mode, ['lent', 'ok'], true)) exit(1);
$f = rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'lenteur.json';
$st = is_file($f) ? (json_decode((string) @file_get_contents($f), true) ?: []) : [];
$now = time();
$sec = $ms >= 15000 ? 'plus de 15' : number_format($ms / 1000, 1, ',', ' ');
if ($mode === 'lent') {
  if (!empty($st['on']) && $now - (int) ($st['at'] ?? 0) < 1800) exit(0); // déjà prévenu il y a moins de 30 min
  $title = '🐢 Site très lent';
  $body = 'Le site met ' . $sec . ' s à répondre : il y a beaucoup de monde en même temps (toutes les places du serveur sont prises). '
    . 'Si ça dure, il faudra monter les places (bash /var/www/orolado/mp.sh 200) ou agrandir le serveur.';
  $st = ['on' => 1, 'at' => $now, 'since' => (int) ($st['on'] ?? 0) ? (int) ($st['since'] ?? $now) : $now, 'ms' => $ms];
} else {
  if (empty($st['on'])) exit(0);
  $dur = max(1, (int) round(($now - (int) ($st['since'] ?? $now)) / 60));
  $title = '✅ Site de nouveau rapide';
  $body = 'Le site répond de nouveau normalement (' . $sec . ' s). Le ralentissement a duré environ ' . $dur . ' min.';
  $st = ['on' => 0, 'at' => $now, 'ms' => $ms];
}
@file_put_contents($f, json_encode($st), LOCK_EX);
try { if (is_file($root . '/admin_lib.php')) { require_once $root . '/admin_lib.php'; if (function_exists('admin_alert_push')) admin_alert_push('Vitesse du site', $body, $mode === 'lent' ? 'error' : 'info'); } } catch (Throwable $e) { /* jamais bloquant */ }
try { require_once $root . '/push_lib.php'; push_notify_admin($title, $body, '/admin.php'); } catch (Throwable $e) { /* jamais bloquant */ }
try { if (is_file($root . '/po_lib.php')) { require_once $root . '/po_lib.php'; if (po_ready()) po_send($title, $body, '/admin.php', $mode === 'lent' ? 1 : 0); } } catch (Throwable $e) { /* jamais bloquant */ }
echo $mode . " envoyé\n";
