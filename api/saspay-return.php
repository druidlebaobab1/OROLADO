<?php
declare(strict_types=1);

// 2026-12-24 — retour de la page de paiement SasPay : vérification puis retour sur le site (?deposit=success&ref=…).
require_once dirname(__DIR__) . '/orolado_lib.php';
orolado_load_env();
@set_time_limit(25);
orolado_saspay_return($_GET);
