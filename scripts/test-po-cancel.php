<?php
declare(strict_types=1);
// Script de test : uniquement en ligne de commande, jamais depuis internet.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * 2026-12-12 — Alarme Pushover d'un retrait arrêtée toute seule quand le retrait est traité (payé, rejeté, robot…),
 * jamais relancée ensuite ; les alarmes des AUTRES retraits continuent. Faux Pushover (rien ne part sur internet).
 * Lancer : php scripts/test-po-cancel.php
 */
$tmp = sys_get_temp_dir() . '/orolado_po_' . bin2hex(random_bytes(4));
mkdir($tmp . '/data/push', 0755, true);
foreach (['orolado_lib.php', 'push_lib.php', 'po_lib.php'] as $f) copy(__DIR__ . '/../' . $f, $tmp . '/' . $f);
require $tmp . '/orolado_lib.php';
require $tmp . '/push_lib.php';
require $tmp . '/po_lib.php';
$pass = 0; $fail = 0;
function check(string $w, bool $ok, string $d = ''): void { global $pass, $fail; $ok ? $pass++ : $fail++; echo ($ok ? '  OK   ' : '  ÉCHEC ') . $w . ($d !== '' && !$ok ? "  ($d)" : '') . "\n"; }

po_save(['user' => str_repeat('u', 30), 'token' => str_repeat('t', 30), 'on' => true]);
$msg = static fn(string $id, string $amt) => "💸 RETRAIT À PAYER : $amt \$\n👤 Nom : Test\n🔖 Réf. retrait : $id";
po_pend_add('RCPT_A', 'Retrait 7,20 $ à payer', $msg('wd_aaa.111', '7,20'), '/admin.php');
po_pend_add('RCPT_B', 'Retrait 5,00 $ à payer', $msg('wd_bbb.222', '5,00'), '/admin.php');
po_pend_add('RCPT_A2', '⏰ Retrait 7,20 $ à payer', $msg('wd_aaa.111', '7,20') . ' ', '/admin.php'); // relance du même retrait
$cancelled = [];
$GLOBALS['PO_FAKE_CANCEL'] = static function (string $rc) use (&$cancelled): bool { $cancelled[] = $rc; return true; };

check('3 alarmes en attente au départ', count(po_pend_read()) === 3);
check('n° de retrait lu dans le message', (po_pend_read()['RCPT_A']['wd'] ?? '') === 'wd_aaa.111');

orolado_wd_audit('wd_aaa.111', 'pending', 'approved', 'admin test', ['amount' => 7.2]);
sort($cancelled);
check('« Marqué payé » : les 2 alarmes de ce retrait sont arrêtées chez Pushover', $cancelled === ['RCPT_A', 'RCPT_A2'], json_encode($cancelled));
check('… et retirées des relances', !isset(po_pend_read()['RCPT_A']) && !isset(po_pend_read()['RCPT_A2']));
check('l’alarme de l’autre retrait continue', isset(po_pend_read()['RCPT_B']));

$cancelled = [];
orolado_wd_audit('wd_bbb.222', 'pending', 'review', 'admin test');
check('passage « à vérifier » : l’alarme continue (pas encore payé)', $cancelled === [] && isset(po_pend_read()['RCPT_B']));
orolado_wd_audit('wd_bbb.222', 'review', 'rejected', 'admin test');
check('rejeté : alarme arrêtée', $cancelled === ['RCPT_B'] && po_pend_read() === []);

$cancelled = [];
orolado_wd_audit('wd_zzz.999', 'pending', 'approved', 'robot des retraits');
check('retrait sans alarme : rien n’est envoyé à Pushover', $cancelled === []);

@array_map('unlink', glob($tmp . '/data/push/*') ?: []);
echo "\n" . ($fail === 0 ? "OK : $pass vérifications, 0 échec(s)\n" : "$fail échec(s) sur " . ($pass + $fail) . "\n");
exit($fail === 0 ? 0 : 1);
