<?php
declare(strict_types=1);

// 2026-12-24 — messages de SasPay (transaction.success, transaction.failed…). Signature HMAC vérifiée (secret collé dans
// l'admin 🔑) ; le crédit passe toujours par une vérification auprès de l'API SasPay (saspay_lib.php → sp_verify).
require_once dirname(__DIR__) . '/orolado_lib.php';
orolado_load_env();
@set_time_limit(25);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
  header('Content-Type: text/plain; charset=utf-8');
  echo 'OK';
  exit;
}
$raw = (string) (file_get_contents('php://input') ?: '');
$out = function_exists('orolado_saspay_webhook')
  ? orolado_saspay_webhook(substr($raw, 0, 200000), ['ts' => (string) ($_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? ''), 'sig' => (string) ($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '')])
  : ['http' => 200, 'body' => 'OK'];
http_response_code((int) ($out['http'] ?? 200));
header('Content-Type: text/plain; charset=utf-8');
echo (string) ($out['body'] ?? 'OK');
