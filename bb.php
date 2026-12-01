<?php
declare(strict_types=1);
/*
 * 2026-12-01 (propriétaire) — BOÎTE NOIRE : reçoit de tout petits rapports envoyés par les téléphones des joueurs quand un problème
 * d'affichage arrive (écran qui bouge, page lente, téléphone bloqué un instant, erreur du site, prix en mode secours).
 * Très léger : pas de base de données, pas de verrou, une ligne ajoutée dans data/bb/AAAA-MM-JJ.jsonl (30 Mo par jour au plus,
 * 14 jours gardés). Aucune donnée personnelle (ni nom, ni e-mail, ni IP) : seulement le type de téléphone, la taille de l'écran,
 * l'écran du site et le pays. Lu par l'admin : vue « 🧭 Boîte noire ».
 */
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(204); exit; }
$raw = (string) file_get_contents('php://input', false, null, 0, 6000);
$j = json_decode($raw, true);
if (!is_array($j) || !is_array($j['e'] ?? null)) { http_response_code(204); exit; }
$dir = __DIR__ . '/data/bb';
if (!is_dir($dir)) @mkdir($dir, 0750, true);
$f = $dir . '/' . gmdate('Y-m-d') . '.jsonl';
if (is_file($f) && filesize($f) > 30 * 1024 * 1024) { http_response_code(204); exit; }
$cc = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) ($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')) ?? '');
$clean = static fn($v, int $n) => mb_substr(preg_replace('/[\x00-\x1F<>]/u', '', (string) $v) ?? '', 0, $n);
$ev = [];
foreach (array_slice($j['e'], 0, 30) as $e) {
  if (!is_array($e)) continue;
  $k = (string) ($e['k'] ?? '');
  if (!in_array($k, ['view', 'shift', 'long', 'load', 'err', 'feed', 'stall'], true)) continue;
  $ev[] = ['k' => $k, 'v' => round((float) ($e['v'] ?? 0), 3), 's' => preg_replace('/[^A-Za-z0-9_-]/', '', $clean($e['s'] ?? '', 30)), 'm' => $clean($e['m'] ?? '', 140)];
}
if (!$ev) { http_response_code(204); exit; }
$line = ['t' => time(), 'c' => strlen($cc) === 2 ? $cc : '', 'd' => preg_replace('/[^a-z]/', '', $clean($j['d'] ?? '', 3)),
  'w' => max(0, min(9999, (int) ($j['w'] ?? 0))), 'h' => max(0, min(9999, (int) ($j['h'] ?? 0))), 'v' => preg_replace('/[^0-9]/', '', $clean($j['v'] ?? '', 6)), 'e' => $ev];
@file_put_contents($f, json_encode($line, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
if (random_int(1, 300) === 1) foreach ((array) glob($dir . '/*.jsonl') as $old) if (filemtime($old) < time() - 14 * 86400) @unlink($old);
http_response_code(204);
