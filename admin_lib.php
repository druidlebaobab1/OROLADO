<?php
declare(strict_types=1);

require_once __DIR__ . '/mail_queue_lib.php';
if (is_file(__DIR__ . '/linked_lib.php')) require_once __DIR__ . '/linked_lib.php'; // 2026-12-07 : comptes liés

/**
 * Couche données du dashboard admin.php — lecture Supabase (service_role)
 * + fusion du JSON local. Aucun DROP / TRUNCATE.
 */

/**
 * 2026-11-15 (propriétaire : « certaines heures sont à l'heure de mon téléphone, d'autres non ») : une date enregistrée SANS fuseau
 * (« 2026-11-14 10:20:00 », bases et anciens enregistrements) est en heure universelle : elle était lue comme si c'était déjà
 * l'heure du téléphone (décalage de 5 h 45 au Népal). Elle est maintenant lue en UTC puis convertie.
 */
if (!function_exists('admin_ts')) { function admin_ts(string $s): int {
  $s = trim($s);
  if ($s === '') return 0;
  if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?$/', $s)) $s .= ' UTC';
  return (int) (strtotime($s) ?: 0);
} }

function admin_tz(): DateTimeZone {
  // v2956 (propriétaire) : l'admin s'affiche à l'heure du téléphone qui l'ouvre (fuseau envoyé par le navigateur,
  // cookie oro_admin_tz) ; sinon heure de Côte d'Ivoire comme avant.
  static $tz = null;
  if ($tz === null) {
    // 2026-10-22 (propriétaire, Népal : « certaines heures sont celles de Côte d'Ivoire ») : le fuseau arrive aussi avec CHAQUE
    // demande de l'admin (en-tête X-Admin-TZ) — le cookie ne suffisait pas sur son iPhone
    $want = (string) ($_SERVER['HTTP_X_ADMIN_TZ'] ?? '');
    if ($want === '') $want = (string) ($_COOKIE['oro_admin_tz'] ?? '');
    $tzf = rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'admin_tz.txt';
    if ($want === '' && is_file($tzf)) $want = trim((string) @file_get_contents($tzf)); // préparateur (sans téléphone) : fuseau de l'admin
    elseif ($want !== '' && PHP_SAPI !== 'cli' && preg_match('#^[A-Za-z_]+(/[A-Za-z0-9_+\-]+){0,2}$#', $want) && trim((string) @file_get_contents($tzf)) !== $want) @file_put_contents($tzf, $want, LOCK_EX);
    $tz = new DateTimeZone('Africa/Abidjan');
    if ($want !== '' && preg_match('#^[A-Za-z_]+(/[A-Za-z0-9_+\-]+){0,2}$#', $want)) {
      try { $tz = new DateTimeZone($want); } catch (Throwable $e) { /* fuseau inconnu : Côte d'Ivoire */ }
    }
  }
  return $tz;
}

/** 2026-11-26 (propriétaire : « l'admin doit suivre l'heure de MON téléphone, pas de la Côte d'Ivoire ») — la journée de l'admin
 *  (Aujourd'hui / Hier, dates choisies) suit le fuseau du téléphone (admin_tz). Le préparateur des chiffres (scripts/admin-warm.php,
 *  lancé sans téléphone) reprend le DERNIER fuseau envoyé par l'admin (fichier admin_tz.txt) : avant il comptait en heure de
 *  Côte d'Ivoire pendant que la page comptait en heure du Népal → cases et listes mélangées. */
// 2026-11-26 (propriétaire, choix fait : « à 5 h 45 = minuit en Côte d'Ivoire ») : la JOURNÉE (Aujourd'hui / Hier) repart à zéro
// à minuit en Côte d'Ivoire, comme GeniusPay, Wave et les joueurs ; les HEURES affichées restent celles du téléphone (admin_tz).
function admin_day_tz(): DateTimeZone { static $z = null; return $z ?? ($z = new DateTimeZone('Africa/Abidjan')); }
function admin_now(): DateTimeImmutable {
  return new DateTimeImmutable('now', admin_day_tz());
}

function admin_day_bounds(string $which, string $from = '', string $to = ''): array {
  $tz = admin_day_tz();
  $today = admin_now()->setTime(0, 0, 0);
  if ($which === 'today') {
    return [$today->format('c'), $today->modify('+1 day')->format('c')];
  }
  if ($which === 'yesterday') {
    $y = $today->modify('-1 day');
    return [$y->format('c'), $today->format('c')];
  }
  if ($which === '7d' || $which === '30d') { // 2026-11-09 : 7 / 30 derniers jours (aujourd'hui compris)
    return [$today->modify($which === '7d' ? '-6 days' : '-29 days')->format('c'), $today->modify('+1 day')->format('c')];
  }
  if ($which === 'range' || $which === 'date') {
    $a = $from !== '' ? new DateTimeImmutable($from, $tz) : $today;
    $b = $to !== '' ? new DateTimeImmutable($to, $tz) : $a;
    $a = $a->setTime(0, 0, 0);
    $b = $b->setTime(0, 0, 0)->modify('+1 day');
    if ($b <= $a) $b = $a->modify('+1 day');
    return [$a->format('c'), $b->format('c')];
  }
  return ['', ''];
}

function admin_in_range(?string $iso, string $from, string $to): bool {
  if ($from === '' && $to === '') return true;
  if (!$iso) return false;
  $t = strtotime($iso);
  if (!$t) return false;
  if ($from !== '' && $t < strtotime($from)) return false;
  if ($to !== '' && $t >= strtotime($to)) return false;
  return true;
}

function admin_money($n): string {
  return '$ ' . number_format((float) $n, 2, '.', ' ');
}

/**
 * 2026-10-21 (propriétaire) — « · 6 000 FCFA (taux 600) » après le montant d'un retrait : montant exact à payer dans la
 * monnaie du joueur, au taux enregistré avec la demande (anciens retraits : pays du numéro, taux actuel). Affichage seul.
 */
function admin_wd_local(array $w): string {
  $usd = (float) ($w['amount'] ?? 0);
  $cur = (string) ($w['locCur'] ?? ''); $rate = (float) ($w['locRate'] ?? 0); $sym = (string) ($w['locSym'] ?? '');
  if (($cur === '' || $rate <= 0) && function_exists('orolado_local_cur')) {
    $l = orolado_local_cur((string) ($w['countryCode'] ?? ''));
    if ($l) { $cur = $l['cur']; $rate = (float) $l['rate']; $sym = $l['sym']; }
  }
  if ($cur === '' || $rate <= 0 || !function_exists('orolado_local_txt')) return '';
  return ' · ' . orolado_local_txt($usd, $cur, $rate, $sym);
}

function admin_esc(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_dial_map(): array {
  return [
    '+225' => 'CI', '+221' => 'SN', '+223' => 'ML', '+226' => 'BF', '+227' => 'NE',
    '+228' => 'TG', '+229' => 'BJ', '+237' => 'CM', '+241' => 'GA', '+242' => 'CG',
    '+243' => 'CD', '+234' => 'NG', '+233' => 'GH', '+254' => 'KE', '+256' => 'UG',
    '+250' => 'RW', '+255' => 'TZ', '+260' => 'ZM', '+263' => 'ZW', '+27' => 'ZA',
    '+212' => 'MA', '+213' => 'DZ', '+216' => 'TN', '+218' => 'LY', '+20' => 'EG',
    '+33' => 'FR', '+32' => 'BE', '+41' => 'CH', '+49' => 'DE', '+39' => 'IT',
    '+34' => 'ES', '+351' => 'PT', '+44' => 'GB', '+1' => 'US', '+55' => 'BR',
    '+91' => 'IN', '+86' => 'CN', '+81' => 'JP', '+82' => 'KR', '+90' => 'TR',
    '+971' => 'AE', '+966' => 'SA', '+7' => 'RU', '+48' => 'PL', '+31' => 'NL',
    '+224' => 'GN', '+238' => 'CV', '+239' => 'ST',
    '+240' => 'GQ', '+244' => 'AO', '+245' => 'GW', '+248' => 'SC', '+249' => 'SD',
    '+251' => 'ET', '+252' => 'SO', '+253' => 'DJ', '+257' => 'BI', '+258' => 'MZ',
    '+261' => 'MG', '+262' => 'RE', '+264' => 'NA', '+265' => 'MW', '+266' => 'LS',
    '+267' => 'BW', '+268' => 'SZ', '+269' => 'KM', '+290' => 'SH', '+291' => 'ER',
    '+297' => 'AW', '+298' => 'FO', '+299' => 'GL',
  ];
}

function admin_match_dial(string $raw): array {
  $s = strtoupper(trim($raw));
  if (preg_match('/^[A-Z]{2}$/', $s)) return [$s, ''];
  $s = preg_replace('/[^\d+]/', '', $raw) ?? '';
  $map = admin_dial_map();
  uksort($map, static fn($a, $b) => strlen($b) <=> strlen($a));
  if (isset($map[$s])) return [$map[$s], $s];
  foreach ($map as $dial => $iso) {
    if ($s === '') continue;
    if (str_starts_with($s, $dial) || str_starts_with($s, ltrim($dial, '+'))) return [$iso, $dial];
  }
  return ['', ''];
}

function admin_dial_iso(string $raw): string {
  return admin_match_dial($raw)[0];
}

function admin_flag_emoji(string $iso2): string {
  $iso2 = strtoupper($iso2);
  if (!preg_match('/^[A-Z]{2}$/', $iso2)) return '';
  $a = 0x1F1E6 + (ord($iso2[0]) - 65);
  $b = 0x1F1E6 + (ord($iso2[1]) - 65);
  return (function_exists('mb_chr') ? mb_chr($a, 'UTF-8') : html_entity_decode('&#' . $a . ';', ENT_NOQUOTES, 'UTF-8'))
    . (function_exists('mb_chr') ? mb_chr($b, 'UTF-8') : html_entity_decode('&#' . $b . ';', ENT_NOQUOTES, 'UTF-8'));
}

function admin_country_name(string $iso2): string {
  $names = [
    'CI' => 'Côte d’Ivoire', 'SN' => 'Sénégal', 'ML' => 'Mali', 'BF' => 'Burkina Faso',
    'NE' => 'Niger', 'TG' => 'Togo', 'BJ' => 'Bénin', 'CM' => 'Cameroun', 'GA' => 'Gabon',
    'CG' => 'Congo', 'CD' => 'RDC', 'NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya',
    'UG' => 'Ouganda', 'RW' => 'Rwanda', 'TZ' => 'Tanzanie', 'ZA' => 'Afrique du Sud',
    'MA' => 'Maroc', 'DZ' => 'Algérie', 'TN' => 'Tunisie', 'EG' => 'Égypte',
    'FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'DE' => 'Allemagne',
    'IT' => 'Italie', 'ES' => 'Espagne', 'PT' => 'Portugal', 'GB' => 'Royaume-Uni',
    'US' => 'États-Unis', 'BR' => 'Brésil', 'IN' => 'Inde', 'CN' => 'Chine',
    'AE' => 'Émirats', 'SA' => 'Arabie saoudite', 'GN' => 'Guinée',
    'CO' => 'Colombie', 'VE' => 'Venezuela', 'MX' => 'Mexique', 'AR' => 'Argentine', 'PE' => 'Pérou',
    'CL' => 'Chili', 'EC' => 'Équateur', 'BO' => 'Bolivie', 'PY' => 'Paraguay', 'UY' => 'Uruguay',
    'PA' => 'Panama', 'CR' => 'Costa Rica', 'DO' => 'Rép. dominicaine', 'GT' => 'Guatemala', 'HN' => 'Honduras',
    'SV' => 'Salvador', 'NI' => 'Nicaragua', 'CU' => 'Cuba', 'PR' => 'Porto Rico', 'CA' => 'Canada',
    'QA' => 'Qatar', 'KW' => 'Koweït', 'BH' => 'Bahreïn', 'OM' => 'Oman', 'JO' => 'Jordanie', 'LB' => 'Liban',
    'IQ' => 'Irak', 'LY' => 'Libye', 'SD' => 'Soudan', 'MR' => 'Mauritanie', 'TR' => 'Turquie', 'RU' => 'Russie',
    'ID' => 'Indonésie', 'VN' => 'Viêt Nam', 'PH' => 'Philippines', 'PK' => 'Pakistan', 'BD' => 'Bangladesh',
    'MY' => 'Malaisie', 'TH' => 'Thaïlande', 'SG' => 'Singapour', 'JP' => 'Japon', 'KR' => 'Corée du Sud', 'AU' => 'Australie',
    'NL' => 'Pays-Bas', 'LU' => 'Luxembourg', 'AO' => 'Angola', 'MZ' => 'Mozambique', 'ET' => 'Éthiopie', 'ZM' => 'Zambie',
    'ZW' => 'Zimbabwe', 'MG' => 'Madagascar', 'HT' => 'Haïti', 'TD' => 'Tchad', 'CF' => 'Centrafrique', 'BI' => 'Burundi', 'DJ' => 'Djibouti',
  ];
  if (isset($names[$iso2])) return $names[$iso2];
  // Tous les autres pays : nom français fourni par PHP (extension intl) si elle est installée.
  if (class_exists('Locale')) {
    $n = Locale::getDisplayRegion('-' . $iso2, 'fr');
    if (is_string($n) && $n !== '' && strtoupper($n) !== $iso2) return $n;
  }
  return $iso2;
}

function admin_country_cell(array $p): string {
  $raw = trim((string) ($p['country'] ?? $p['countryCode'] ?? $p['country_code'] ?? ''));
  if (preg_match('/^[A-Za-z]{2}$/', $raw)) {
    $iso2 = strtoupper($raw);
    return trim(admin_flag_emoji($iso2) . ' ' . admin_country_name($iso2));
  }
  $iso = admin_dial_iso($raw);
  if ($iso === '') $iso = admin_dial_iso((string) ($p['phone'] ?? $p['whatsapp'] ?? $p['mobile'] ?? ''));
  if ($iso === '') {
    $lang = strtolower((string) ($p['lang'] ?? $p['locale'] ?? ''));
    $langMap = [
      'fr-ci' => 'CI', 'fr-sn' => 'SN', 'fr-ml' => 'ML', 'fr-bf' => 'BF',
      'fr-tg' => 'TG', 'fr-bj' => 'BJ', 'fr-cm' => 'CM', 'fr-ga' => 'GA',
      'fr-cd' => 'CD', 'fr-gn' => 'GN', 'en-ng' => 'NG', 'en-gh' => 'GH',
      'en-ke' => 'KE', 'pt-ao' => 'AO', 'ar-ma' => 'MA', 'ar-dz' => 'DZ',
    ];
    if (isset($langMap[$lang])) $iso = $langMap[$lang];
    else if (preg_match('/^[a-z]{2}-([a-z]{2})$/', $lang, $m)) $iso = strtoupper($m[1]);
  }
  if ($iso === '') return $raw !== '' && !preg_match('/^\+\d+$/', $raw) ? $raw : '—';
  $flag = admin_flag_emoji($iso);
  return trim($flag . ' ' . admin_country_name($iso));
}

function admin_phone_cell(array $p): string {
  $phone = trim((string) ($p['phone'] ?? ''));
  if ($phone === '') return '—';
  // Adresse crypto, IBAN, e-mail… (lettres dedans) : affichée TELLE QUELLE, jamais découpée.
  if (!preg_match('/^[\d\s+().\-]+$/', $phone)) return $phone;
  // v2405 — Un indicatif n'est retiré QUE si le numéro est écrit en international (+… ou 00…).
  // Avant : « 7040130058 » (PalmPay Nigeria) devenait « 🇷🇺 040130058 » (le 7 pris pour la Russie,
  // un chiffre perdu). Sinon : numéro affiché EN ENTIER, drapeau pris sur le pays du joueur.
  $compact0 = preg_replace('/[^\d+]/', '', $phone) ?? $phone;
  $intl = str_starts_with($compact0, '+') || str_starts_with($compact0, '00');
  if ($intl && str_starts_with($compact0, '00')) $phone = '+' . substr($compact0, 2);
  [$iso, $dial] = $intl ? admin_match_dial($phone) : ['', ''];
  if ($iso === '') { [$iso] = admin_match_dial((string) (($p['country'] ?? '') !== '' ? $p['country'] : ($p['countryCode'] ?? ''))); $dial = ''; }
  $flag = $iso !== '' ? admin_flag_emoji($iso) : '';
  $shown = $phone;
  if ($dial !== '') {
    $compact = preg_replace('/[^\d+]/', '', $phone) ?? $phone;
    if (str_starts_with($compact, $dial)) $shown = ltrim(substr($compact, strlen($dial)));
    else if (str_starts_with($compact, ltrim($dial, '+'))) $shown = ltrim(substr($compact, strlen(ltrim($dial, '+'))));
    if ($shown === '') $shown = $phone;
  }
  return trim($flag . ' ' . $shown);
}

function admin_traffic_network(string $raw): array {
  $s = strtolower(trim($raw));
  $map = [
    'facebook' => ['Facebook', 'Social'], 'fb' => ['Facebook', 'Social'],
    'instagram' => ['Instagram', 'Social'], 'ig' => ['Instagram', 'Social'],
    'tiktok' => ['TikTok', 'Social'], 'whatsapp' => ['WhatsApp', 'Social'],
    'telegram' => ['Telegram', 'Social'], 'youtube' => ['YouTube', 'Social'],
    'twitter' => ['X / Twitter', 'Social'], 'x' => ['X / Twitter', 'Social'],
    'snapchat' => ['Snapchat', 'Social'], 'linkedin' => ['LinkedIn', 'Social'],
    'google' => ['Google', 'Search / Ads'], 'googleads' => ['Google Ads', 'Ads'],
    'bing' => ['Bing', 'Search'], 'direct' => ['Direct', 'Aucun'],
  ];
  if (isset($map[$s])) return $map[$s];
  if ($s === '' || $s === 'none') return ['Direct', 'Aucun'];
  return [ucfirst($s), 'Autre'];
}

function admin_pct(int $part, int $total): string {
  if ($total <= 0) return '0 %';
  return number_format(($part * 100) / $total, 1, ',', ' ') . ' %';
}

function admin_cache_file(string $name): string {
  return rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . $name;
}

function admin_cache_get(string $key, int $ttl): ?array {
  if (($GLOBALS['ADMIN_FORCE_KEY'] ?? '') === $key) return null; // préparateur : on recalcule CETTE clé
  $f = admin_cache_file('admin_cache_' . preg_replace('/[^a-z0-9_]+/i', '', $key) . '.json');
  if (!is_file($f)) return null;
  $age = time() - (int) filemtime($f);
  // 2026-11-23 : PHP-FPM coupe toute demande au bout de 30 s ; avec les vraies données, relire Supabase (joueurs,
  // dépôts, retraits) dépasse ce temps → la demande était tuée et le tableau affichait « — ». Quand le préparateur
  // (scripts/admin-warm.php, sans limite de temps) tourne, on garde la dernière copie (5 min au plus) : il la renouvelle.
  if ($age > $ttl && !($age <= ADMIN_WARM_STALE_MAX && admin_warm_active())) return null;
  $j = json_decode((string) file_get_contents($f), true);
  return is_array($j) ? $j : null;
}

/** 2026-11-23 — préparateur des chiffres admin (processus à part, hors limite de 30 s du serveur web). */
const ADMIN_WARM_STALE_MAX = 300;
function admin_warm_active(): bool {
  static $memo = null;
  if ($memo !== null) return $memo;
  if (PHP_SAPI === 'cli' && defined('OROLADO_ADMIN_WARM')) return $memo = false; // le préparateur lui-même : jamais de vieille copie
  $lk = @fopen(admin_cache_file('admin_warm.lock'), 'c');
  if (!$lk) return $memo = false;
  $free = flock($lk, LOCK_EX | LOCK_NB);
  if ($free) flock($lk, LOCK_UN);
  fclose($lk);
  return $memo = !$free;
}
/** Chaque demande admin : « l'admin est là » + lance le préparateur s'il ne tourne pas. */
function admin_warm_kick(): bool {
  if (PHP_SAPI === 'cli') return false;
  @touch(admin_cache_file('admin_warm.seen'));
  if (admin_warm_active()) return true;
  $k = admin_cache_file('admin_warm.kick');
  if (is_file($k) && time() - (int) filemtime($k) < 20) return true; // vient d'être lancé
  $dis = array_map('trim', explode(',', (string) ini_get('disable_functions')));
  if (!function_exists('exec') || in_array('exec', $dis, true)) return false;
  @touch($k);
  $php = is_executable('/usr/bin/php') ? '/usr/bin/php' : 'php';
  $script = __DIR__ . '/scripts/admin-warm.php';
  if (!is_file($script)) return false;
  $pre = is_executable('/usr/bin/setsid') ? '/usr/bin/setsid ' : '';
  @exec($pre . 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg($script) . ' > /dev/null 2>&1 &');
  return true;
}

/**
 * 2026-11-23 (propriétaire : « mon compte admin est devenu très lent ») — réponse IMMÉDIATE avec les derniers chiffres connus
 * (jusqu'à 1 h), recalcul APRÈS la réponse quand ils ont plus de $fresh secondes (un seul recalcul à la fois). Premier appel
 * sans aucun chiffre gardé : calcul tout de suite (comme avant).
 */
function admin_swr(string $key, int $fresh, callable $make): array {
  $f = admin_cache_file('admin_cache_' . preg_replace('/[^a-z0-9_]+/i', '', $key) . '.json');
  if (($GLOBALS['ADMIN_FORCE_KEY'] ?? '') === $key) { $v = $make(); admin_cache_set($key, $v); return $v; } // préparateur
  $age = is_file($f) ? time() - (int) filemtime($f) : PHP_INT_MAX;
  // 2026-11-23 : une vieille copie (même de plusieurs heures) vaut mieux que « — » ; le préparateur la renouvelle.
  $j = $age <= 86400 ? json_decode((string) @file_get_contents($f), true) : null;
  if (!is_array($j)) {
    if (admin_warm_kick()) { // pas encore de copie : on attend le préparateur (20 s au plus), sans calcul ici
      for ($i = 0; $i < 40; $i++) {
        usleep(500000); clearstatcache(true, $f);
        if (is_file($f)) { $j = json_decode((string) @file_get_contents($f), true); if (is_array($j)) return $j; }
      }
      return [];
    }
    $v = $make(); admin_cache_set($key, $v); return $v;
  }
  if ($age > $fresh && admin_warm_kick()) return $j; // le préparateur s'en charge
  if ($age > $fresh) {
    static $queued = [];
    if (empty($queued[$key])) { $queued[$key] = 1; register_shutdown_function(static function () use ($key, $f, $make): void {
      if (function_exists('fastcgi_finish_request')) { try { @fastcgi_finish_request(); } catch (Throwable $e) { /* ignore */ } }
      $lk = @fopen($f . '.lock', 'c'); if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return; }
      try { admin_cache_set($key, $make()); } catch (Throwable $e) { /* jamais bloquant */ } finally { flock($lk, LOCK_UN); fclose($lk); }
    }); }
  }
  return $j;
}
function admin_cache_set(string $key, array $data): void {
  $f = admin_cache_file('admin_cache_' . preg_replace('/[^a-z0-9_]+/i', '', $key) . '.json');
  @file_put_contents($f, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function admin_alerts_file(): string {
  return admin_cache_file('admin_alerts.json');
}

function admin_alert_push(string $service, string $message, string $level = 'error'): void {
  $file = admin_alerts_file();
  $rows = [];
  if (is_file($file)) {
    $j = json_decode((string) file_get_contents($file), true);
    if (is_array($j)) $rows = $j;
  }
  $sig = md5($service . '|' . $message . '|' . date('Y-m-d-H'));
  foreach ($rows as $r) {
    if (($r['sig'] ?? '') === $sig) return;
  }
  array_unshift($rows, [
    'sig' => $sig,
    'at' => date('c'),
    'service' => $service,
    'message' => $message,
    'level' => $level,
  ]);
  $rows = array_slice($rows, 0, 400);
  @file_put_contents($file, json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

/** Requête PostgREST avec Content-Range (comptage exact, pagination). */
function admin_sb_req(string $path, array $extraHdr = [], string $method = 'GET', ?string $body = null): array {
  // Tests locaux uniquement (scripts/test-admin.php) : fausse base, jamais en ligne.
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_SB']) && is_callable($GLOBALS['OROLADO_FAKE_SB'])) {
    return ($GLOBALS['OROLADO_FAKE_SB'])($path, strtoupper($method), $body, $extraHdr);
  }
  $base = supabase_project_url();
  $hdrs = supabase_admin_headers();
  if ($base === '' || !$hdrs) {
    return ['ok' => false, 'code' => 0, 'rows' => [], 'count' => 0, 'raw' => ''];
  }
  $prefer = [];
  $headers = [];
  foreach (array_merge($hdrs, $extraHdr) as $h) {
    $h = (string) $h;
    if (stripos($h, 'Prefer:') === 0) {
      $prefer[] = trim(substr($h, 7));
      continue;
    }
    $headers[] = $h;
  }
  if ($prefer) $headers[] = 'Prefer: ' . implode(', ', array_unique($prefer));
  $url = $base . $path;
  if (!function_exists('curl_init')) {
    return ['ok' => false, 'code' => 0, 'rows' => [], 'count' => 0, 'raw' => ''];
  }
  $ch = curl_init($url);
  $opts = [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HEADER => true,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_HTTPHEADER => $headers,
  ];
  $method = strtoupper($method);
  if ($method === 'POST') {
    $opts[CURLOPT_POST] = true;
    $opts[CURLOPT_POSTFIELDS] = $body ?? '{}';
  } else if ($method === 'HEAD') {
    $opts[CURLOPT_NOBODY] = true;
    $opts[CURLOPT_CUSTOMREQUEST] = 'HEAD';
  } else if ($method !== 'GET') {
    $opts[CURLOPT_CUSTOMREQUEST] = $method;
    if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
  }
  curl_setopt_array($ch, $opts);
  $resp = curl_exec($ch);
  $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
  curl_close($ch);
  if (!is_string($resp)) {
    return ['ok' => false, 'code' => $code, 'rows' => [], 'count' => 0, 'raw' => ''];
  }
  $rawH = substr($resp, 0, $hsize);
  $rawB = substr($resp, $hsize);
  $count = 0;
  if (preg_match('/content-range:\s*\S+\s+(\d+)-(\d+)\/(\d+|\*)/i', $rawH, $m)) {
    $count = $m[3] === '*' ? (int) $m[2] + 1 : (int) $m[3];
  } else if (preg_match('/content-range:\s*\*\/(\d+)/i', $rawH, $m)) {
    $count = (int) $m[1];
  }
  $json = json_decode($rawB, true);
  $rows = [];
  if (is_array($json)) {
    $rows = (isset($json[0]) || $json === []) ? $json : [$json];
  }
  $ok = $code >= 200 && $code < 300;
  return ['ok' => $ok, 'code' => $code, 'rows' => is_array($rows) ? $rows : [], 'count' => $count, 'raw' => $rawB];
}

function admin_sb_count(string $table, string $query = ''): int {
  $q = $query !== '' ? $query : 'select=id';
  $res = admin_sb_req(
    '/rest/v1/' . rawurlencode($table) . '?' . $q,
    ['Prefer: count=exact', 'Range: 0-0'],
    'GET'
  );
  if (!empty($res['count'])) return (int) $res['count'];
  if (!empty($res['ok'])) return count($res['rows']);
  return 0;
}

/** Nombre réel d’inscrits : COUNT profiles + COUNT auth.users (sans LIMIT). */
function admin_auth_users_count(): int {
  $cached = admin_cache_get('auth_n', 60);
  if (is_array($cached) && isset($cached['n'])) return (int) $cached['n'];
  $n = 0;
  for ($page = 1; $page <= 50; $page++) {
    $res = admin_sb_req('/auth/v1/admin/users?page=' . $page . '&per_page=200', []);
    $body = json_decode((string) ($res['raw'] ?? ''), true);
    $users = [];
    if (is_array($body)) {
      if (isset($body['users']) && is_array($body['users'])) $users = $body['users'];
      else if (isset($body[0])) $users = $body;
    }
    $n += count($users);
    if (count($users) < 200) break;
  }
  admin_cache_set('auth_n', ['n' => $n]);
  return $n;
}

function admin_inscrits_count(): int {
  return (int) (admin_swr('inscrits_n_epoch4', 120, static fn(): array => ['n' => count(admin_stat_people(admin_profiles()))])['n'] ?? 0); // 2026-10-22 : sans les comptes admin (maison)
}

function admin_sb_all(string $table, string $select, string $order, int $pageSize = 1000, string $filter = ''): array {
  $out = [];
  $from = 0;
  $sel = $select;
  for ($i = 0; $i < 20; $i++) {
    $to = $from + $pageSize - 1;
    $qs = 'select=' . rawurlencode($sel) . '&order=' . rawurlencode($order);
    if ($filter !== '') $qs .= '&' . $filter;
    // Pas de « count=exact » : le comptage complet ralentit fortement les grosses tables.
    $res = admin_sb_req('/rest/v1/' . $table . '?' . $qs, ['Range: ' . $from . '-' . $to]);
    if (empty($res['ok']) && $sel !== '*') {
      $sel = '*';
      $i--;
      continue;
    }
    // 2026-11-23 : une page qui ne répond pas est NOTÉE (avant : liste vide ou à moitié, sans rien dire → « 0 retrait »).
    if (empty($res['ok'])) { admin_sb_note_fail($table, (int) ($res['code'] ?? 0), $from > 0); break; }
    $chunk = is_array($res['rows']) ? $res['rows'] : [];
    foreach ($chunk as $row) {
      if (is_array($row)) $out[] = $row;
    }
    $n = count($chunk);
    if ($n < $pageSize) break;
    $from += $pageSize;
  }
  return $out;
}

/** 2026-11-23 — pannes de lecture Supabase de CETTE requête (table → code HTTP, partiel = des pages manquent). */
function admin_sb_note_fail(string $table, int $code, bool $partial): void {
  $GLOBALS['ADMIN_SB_FAIL'][$table] = ['code' => $code, 'partial' => $partial, 'at' => date('c')];
}

function admin_sb_fail_count(): int {
  return count((array) ($GLOBALS['ADMIN_SB_FAIL'] ?? []));
}

function admin_log(array &$db, string $adminEmail, string $targetPublicId, string $type, $amount, string $motif): void {
  if (!isset($db['admin_logs']) || !is_array($db['admin_logs'])) $db['admin_logs'] = [];
  array_unshift($db['admin_logs'], [
    'adminEmail' => $adminEmail,
    'targetPublicId' => $targetPublicId,
    'type' => $type,
    'amount' => $amount,
    'motif' => $motif,
    'at' => date('c'),
  ]);
  $db['admin_logs'] = array_slice($db['admin_logs'], 0, 500);
}

function admin_data_candidate_files(): array {
  $out = [];
  $add = static function (string $p) use (&$out): void {
    $p = str_replace('\\', '/', $p);
    if ($p === '' || in_array($p, $out, true)) return;
    $base = basename($p);
    if ($base === '.env' || str_starts_with($base, 'admin_cache_')) return;
    $out[] = $p;
  };
  $add(orolado_data_file());
  $add(__DIR__ . '/data/orolado.json');
  $dir = rtrim(str_replace('\\', '/', orolado_data_dir()), '/');
  $env = getenv('OROLADO_DATA_FILE');
  if (is_string($env) && $env !== '') $add($env);
  $add($dir . '/orolado.json.bak');
  $add($dir . '/orolado.json.save');
  $add(dirname($dir) . '/orolado.json');
  $parent = dirname(__DIR__);
  $add($parent . '/orolado.json');
  $add($parent . '/private/orolado.json');
  if (is_dir($dir)) {
    foreach (glob($dir . '/*orolado*.json*') ?: [] as $g) {
      $add((string) $g);
    }
  }
  return $out;
}

function admin_ensure_php_readable(string $file): bool {
  $dir = dirname($file);
  if (is_dir($dir)) @chmod($dir, 0755);
  if (!is_file($file)) return false;
  if (is_readable($file)) return true;
  @chmod($file, 0644);
  clearstatcache(true, $file);
  return is_readable($file);
}

function admin_decode_db_file(string $file): ?array {
  if (!admin_ensure_php_readable($file)) return null;
  // Fichier principal : lecture normale (joueurs, soldes et connexions sont dans les fiches).
  // Sinon l'admin verrait une liste de joueurs vide… et l'écrirait par-dessus les vraies fiches.
  if (realpath($file) !== false && realpath($file) === realpath(orolado_data_file())) return load_db($file);
  $raw = @file_get_contents($file);
  if (!is_string($raw) || trim($raw) === '') {
    $fp = @fopen($file, 'r');
    if (!$fp) return null;
    @flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    @flock($fp, LOCK_UN);
    fclose($fp);
  }
  if (!is_string($raw) || trim($raw) === '') return null;
  $data = json_decode($raw, true);
  return is_array($data) ? array_merge(blank_db(), $data) : null;
}

/** Diagnostic lecture JSON Hostinger (aucun écriture de lignes, chmod 0644 seulement si illisible). */
function admin_json_state(): array {
  static $state = null;
  if (is_array($state)) return $state;

  $primary = str_replace('\\', '/', orolado_data_file());
  $dir = dirname($primary);
  if (is_dir($dir)) @chmod($dir, 0755);

  $picked = '';
  $db = null;
  $chmodTried = false;
  $chmodOk = false;
  foreach (admin_data_candidate_files() as $f) {
    if (!is_file($f)) continue;
    $wasReadable = is_readable($f);
    if (!$wasReadable) {
      $chmodTried = true;
      $chmodOk = admin_ensure_php_readable($f);
    } else {
      admin_ensure_php_readable($f);
    }
    $decoded = admin_decode_db_file($f);
    if (!is_array($decoded)) continue;
    $picked = $f;
    $db = $decoded;
    if ($f === $primary || basename($f) === 'orolado.json') break;
  }

  $exists = is_file($primary);
  $readable = $exists && is_readable($primary);
  $size = $exists ? (int) @filesize($primary) : 0;
  $perms = $exists ? substr(sprintf('%o', (int) @fileperms($primary)), -4) : '';
  $jsonOk = is_array($db);
  $wdList = [];
  $byStatus = [];
  if (is_array($db)) {
    $wdList = admin_collect_local_wds($db);
    foreach ($wdList as $w) {
      $st = (string) ($w['status'] ?? 'pending');
      if ($st === '') $st = 'pending';
      if (!isset($byStatus[$st])) $byStatus[$st] = 0;
      $byStatus[$st]++;
    }
  }
  $wdOpen = 0;
  foreach ($wdList as $w) {
    if (admin_wd_is_open($w)) $wdOpen++;
  }

  $line = 'JSON ' . basename($primary) . ' : ';
  if (!$exists) {
    $line .= 'INTROUVABLE sur le serveur (fichier gitignoré — vérifiez le gestionnaire de fichiers Hostinger).';
    if ($picked !== '' && $picked !== $primary) {
      $line .= ' Copie lue : ' . basename($picked) . ' (' . count($wdList) . ' retraits).';
    }
  } else if (!$readable) {
    $line .= 'présent mais ILLISIBLE par PHP (droits ' . ($perms !== '' ? $perms : '?') . ')';
    $line .= $chmodTried ? ($chmodOk ? ' — chmod 0644 OK.' : ' — chmod 0644 refusé.') : '.';
  } else if (!$jsonOk) {
    $line .= 'lisible (' . $perms . ', ' . $size . ' o) mais JSON invalide.';
  } else {
    $stBits = [];
    foreach ($byStatus as $k => $n) $stBits[] = $k . ':' . $n;
    $line .= 'lecture PHP OK (' . $perms . ', ' . $size . ' o) · ' . count($wdList) . ' retraits dont ' . $wdOpen . ' en attente';
    if ($stBits) $line .= ' (' . implode(', ', $stBits) . ')';
    $line .= '.';
  }
  $ob = trim((string) ini_get('open_basedir'));
  if ($ob !== '' && $exists && !$readable) {
    $line .= ' open_basedir=' . $ob;
  }

  $state = [
    'file' => basename($primary),
    'path' => $primary,
    'picked' => $picked !== '' ? basename($picked) : '',
    'exists' => $exists,
    'readable' => $readable,
    'chmodTried' => $chmodTried,
    'chmodOk' => $chmodOk,
    'size' => $size,
    'perms' => $perms,
    'jsonOk' => $jsonOk,
    'wd' => count($wdList),
    'wdOpen' => $wdOpen,
    'byStatus' => $byStatus,
    'line' => $line,
    // Jamais un $db vide « ordinaire » : écrit, il remplacerait toutes les fiches des joueurs.
    'db' => is_array($db) ? $db : orolado_store_attach(blank_db(), orolado_data_file()),
  ];
  return $state;
}

function admin_json_probe_public(): array {
  $p = admin_json_state();
  unset($p['db'], $p['path']);
  return $p;
}

/**
 * 2026-12-07 (propriétaire) — COMPTES LIÉS (linked_lib.php) : carte id → autres comptes de la même personne, gardée 60 s.
 * Seulement des signes sûrs (même appareil, même n° de retrait, même n° de dépôt tapé). L'admin voit, l'admin décide.
 */
function admin_linked_map(): array {
  static $memo = null;
  if ($memo !== null) return $memo;
  if (!function_exists('orolado_linked_map')) return $memo = [];
  $c = admin_cache_get('linked_v1', 60);
  if (is_array($c) && isset($c['m']) && is_array($c['m'])) return $memo = $c['m'];
  $m = orolado_linked_map(admin_local_db());
  admin_cache_set('linked_v1', ['m' => $m]);
  return $memo = $m;
}

function admin_local_db(): array {
  $p = admin_json_state();
  return is_array($p['db'] ?? null) ? $p['db'] : orolado_store_attach(blank_db(), orolado_data_file());
}

function admin_fill(string ...$vals): string {
  foreach ($vals as $v) {
    $v = trim($v);
    if ($v === '' || $v === '—' || strcasecmp($v, 'null') === 0 || strcasecmp($v, 'undefined') === 0) continue;
    return $v;
  }
  return '';
}

function admin_method_label(string $op): string {
  $k = strtolower(trim($op));
  if ($k === '') return '';
  $map = [
    'wave' => 'Wave', 'orange' => 'Orange', 'mtn' => 'MTN', 'moov' => 'Moov',
    'mpesa' => 'M-Pesa', 'airtel' => 'Airtel', 'opay' => 'OPay', 'palmpay' => 'PalmPay',
    'tmoney' => 'T-Money', 'celtiis' => 'Celtiis', 'vodafone' => 'Vodafone', 'mynita' => 'MyNita',
    'paypal' => 'PayPal', 'bank' => 'Banque', 'card' => 'Carte',
    // 2026-12-13 (propriétaire) : le NOM DU BOUTON touché par le joueur, écrit une seule fois (« TRX », « USDT TRC-20 »).
    'usdt' => 'USDT TRC-20', 'btc' => 'BTC', 'eth' => 'ETH', 'trx' => 'TRX',
    'sol' => 'SOL', 'bnb' => 'Binance Pay', 'ltc' => 'LTC', 'doge' => 'DOGE',
    'usdc' => 'USDC', 'ada' => 'ADA', 'avax' => 'AVAX', 'matic' => 'POL',
    'pix' => 'PIX', 'gcash' => 'GCash', 'upi' => 'UPI', 'stcpay' => 'STCpay',
  ];
  return $map[$k] ?? $op;
}

function admin_tx_is_withdraw(array $tx): bool {
  $typ = strtolower(trim((string) ($tx['type'] ?? '')));
  if (in_array($typ, ['deposit', 'stake', 'win', 'void', 'lost', 'loss', 'trade', 'bet', 'order', 'bonus', 'credit'], true)) {
    return false;
  }
  if (in_array($typ, ['withdraw', 'withdrawal', 'payout', 'retrait', 'wd', 'cashout', 'cash_out'], true)) {
    return true;
  }
  $note = strtolower((string) ($tx['note'] ?? $tx['playerNote'] ?? $tx['reason'] ?? ''));
  if (str_contains($note, 'retrait') || str_contains($note, 'withdraw') || str_contains($note, 'payout')) {
    return true;
  }
  return false;
}

function admin_looks_like_wd($row): bool {
  if (!is_array($row)) return false;
  $typ = strtolower((string) ($row['type'] ?? ''));
  if (in_array($typ, ['deposit', 'stake', 'win', 'void', 'lost', 'loss', 'trade', 'bet'], true)) return false;
  if (admin_tx_is_withdraw($row)) return true;
  $dest = admin_fill(
    (string) ($row['destination'] ?? ''),
    (string) ($row['phone'] ?? ''),
    (string) ($row['beneficiary'] ?? ''),
    (string) ($row['msisdn'] ?? '')
  );
  if ($dest !== '' && isset($row['amount']) && (isset($row['status']) || isset($row['operator']) || isset($row['method']))) {
    return true;
  }
  return false;
}

function admin_collect_local_wds(array $local): array {
  $rows = [];
  $seen = [];
  $push = static function ($w, string $fb) use (&$rows, &$seen): void {
    if (!is_array($w)) return;
    $n = admin_wd_norm($w, $fb);
    $n['_src'] = (string) ($w['_src'] ?? 'log'); // 'log' = trace (journal joueur, autre liste) : pas le registre
    if ($n['id'] === '') return;
    if (abs((float) $n['amount']) < 0.0001) return;
    if (isset($seen[$n['id']])) {
      foreach (['phone', 'reason', 'name', 'email', 'operator', 'createdAt', 'userId'] as $k) {
        if (admin_fill((string) ($rows[$seen[$n['id']]][$k] ?? '')) === '' && admin_fill((string) ($n[$k] ?? '')) !== '') {
          $rows[$seen[$n['id']]][$k] = $n[$k];
        }
      }
      return;
    }
    $seen[$n['id']] = count($rows);
    $rows[] = $n;
  };

  foreach (['withdrawals', 'withdrawal_requests', 'payouts', 'retraits'] as $k) {
    $i = 0;
    foreach (($local[$k] ?? []) as $w) {
      if (!is_array($w)) continue;
      $i++;
      $w['_src'] = 'reg'; // registre du serveur (écrit au moment du débit) : c'est LUI qui fait foi pour l'état
      $push($w, $k . '_' . $i);
    }
  }

  $i = 0;
  foreach (($local['transactions'] ?? []) as $tx) {
    if (!is_array($tx) || !admin_looks_like_wd($tx)) continue;
    $i++;
    $push($tx, 'gtx_' . $i);
  }

  foreach (($local['users'] ?? []) as $uid => $u) {
    if (!is_array($u)) continue;
    $i = 0;
    foreach (($u['transactions'] ?? []) as $tx) {
      if (!admin_looks_like_wd($tx)) continue;
      $i++;
      if (admin_fill((string) ($tx['userId'] ?? '')) === '') $tx['userId'] = (string) ($u['id'] ?? $uid);
      if (admin_fill((string) ($tx['email'] ?? '')) === '' && !empty($u['email'])) $tx['email'] = (string) $u['email'];
      if (admin_fill((string) ($tx['phone'] ?? '')) === '' && !empty($u['phone'])) $tx['phone'] = (string) $u['phone'];
      if (admin_fill((string) ($tx['operator'] ?? '')) === '' && !empty($u['lastOperator'])) $tx['operator'] = (string) $u['lastOperator'];
      if (!isset($tx['status']) || $tx['status'] === '') $tx['status'] = 'pending';
      $push($tx, 'utx_' . $uid . '_' . $i);
    }
  }

  admin_walk_local_wds($local, '', $push, 0);
  return $rows;
}

function admin_walk_local_wds($node, string $path, callable $push, int $depth): void {
  if ($depth > 5 || !is_array($node)) return;
  $base = strtolower($path);
  if (in_array($base, [
    'vault', 'sessions', 'positions', 'orders', 'processedtx', 'admin_logs',
    'pendingregistrations', 'users', 'withdrawals', 'withdrawal_requests',
    'payouts', 'retraits',
    // 2026-11-23 : retraits des comptes démo affiliés (v3628 : « jamais payés, jamais dans la file admin »). Avant, ce
    // parcours les ramassait quand même : ils apparaissaient « en cours » (et validables) selon le chargement des profils.
    'partnerwd',
  ], true)) {
    return;
  }
  $keys = array_keys($node);
  $isList = $node !== [] && $keys === range(0, count($node) - 1);
  if ($isList && isset($node[0]) && is_array($node[0])) {
    $hits = 0;
    foreach ($node as $row) {
      if (is_array($row) && admin_looks_like_wd($row)) $hits++;
    }
    if ($hits > 0 && ($hits * 2 >= count($node) || str_contains($base, 'withdraw') || str_contains($base, 'retrait') || str_contains($base, 'payout'))) {
      $i = 0;
      foreach ($node as $row) {
        if (!is_array($row)) continue;
        $i++;
        $push($row, ($path !== '' ? $path : 'walk') . '_' . $i);
      }
      return;
    }
  }
  foreach ($node as $k => $v) {
    if (!is_array($v)) continue;
    $kk = is_string($k) ? $k : (string) $k;
    admin_walk_local_wds($v, $kk, $push, $depth + 1);
  }
}

function admin_wd_is_silenced(array $w): bool {
  $st = strtolower(trim((string) ($w['status'] ?? '')));
  return !empty($w['adminHidden']) || in_array($st, ['silenced', 'silent'], true);
}

function admin_wd_is_open(array $w): bool {
  // 2026-12-15 (propriétaire) : un retrait « hors registre » ne disparaît plus de « À payer » (6-7 vrais retraits avaient disparu) :
  // il reste affiché en orange « à vérifier » ; l'admin le valide après confirmation (force_offsite).
  // Seulement depuis le dimanche 13/12/2026 : les plus anciens ont déjà été payés à la main (propriétaire).
  if (!empty($w['offsite'])) { $t = strtotime((string) ($w['createdAt'] ?? '')); if (!$t || $t < strtotime('2026-12-13T00:00:00Z')) return false; }
  if (admin_wd_is_paid($w) || admin_wd_is_rejected($w) || admin_wd_is_silenced($w)) return false;
  return true;
}

function admin_wd_is_paid(array $w): bool {
  $st = strtolower(trim((string) ($w['status'] ?? '')));
  return in_array($st, ['approved', 'paid', 'completed', 'success', 'sent'], true);
}

/** v2655 — date de PAIEMENT d'un retrait validé (avant : date de la demande). Anciens retraits : updatedAt / createdAt. */
function admin_wd_paid_at(array $w): string {
  foreach (['approvedAt', 'paidAt', 'updatedAt', 'updated_at', 'createdAt', 'created_at'] as $k) {
    $v = (string) ($w[$k] ?? '');
    if ($v !== '') return $v;
  }
  return '';
}

/** Joueur « francophone » (pays francophone, indicatif francophone ou site en français) : même tri que l'« E-mail à tous ». */
function admin_profile_is_fr(array $p): bool {
  static $frIso = null, $frDial = null;
  if ($frIso === null) {
    $frIso = array_flip(['CI', 'SN', 'CM', 'ML', 'BF', 'NE', 'TG', 'BJ', 'GA', 'CG', 'CD', 'GN', 'TD', 'MG', 'CF', 'DJ', 'KM', 'RW', 'BI', 'HT', 'FR', 'BE', 'LU', 'MC', 'CH', 'MA', 'DZ', 'TN', 'MR', 'RE', 'GP', 'MQ', 'GF', 'YT', 'NC', 'PF']);
    $frDial = array_flip(['225', '221', '237', '223', '226', '227', '228', '229', '241', '242', '243', '224', '235', '261', '236', '253', '269', '250', '257', '509', '33', '32', '352', '377', '212', '213', '216', '222']);
  }
  $cc = strtoupper(trim((string) ($p['country'] ?? '')));
  $dial = preg_replace('/\D/', '', $cc) ?? '';
  $lang = strtolower(substr((string) ($p['lang'] ?? ''), 0, 2));
  return $lang === 'fr' || (preg_match('/^[A-Z]{2}$/', $cc) && isset($frIso[$cc])) || ($dial !== '' && isset($frDial[$dial]));
}

/**
 * v2664 — destinataires de « E-mail à tous » : vrais joueurs (pas admin, pas suspendus / supprimés, e-mail valide),
 * séparés en « fr » (pays francophones ou site en français) et « en » (tous les autres).
 */
function admin_mail_groups(): array {
  $out = ['fr' => [], 'en' => []];
  $seen = [];
  foreach (admin_profiles() as $p) {
    $em = strtolower(trim((string) ($p['email'] ?? '')));
    if ($em === '' || isset($seen[$em]) || !filter_var($em, FILTER_VALIDATE_EMAIL)) continue;
    if (str_ends_with($em, '.local') || str_ends_with($em, '.invalid') || str_ends_with($em, '@example.com')) continue;
    if (function_exists('orolado_is_reserved_admin_email') && orolado_is_reserved_admin_email($em)) continue;
    if (in_array(strtolower((string) ($p['role'] ?? '')), ['suspended', 'banned', 'deleted', 'admin'], true)) continue;
    $seen[$em] = 1;
    $GLOBALS['OROLADO_MAIL_NAMES'][$em] = (string) ($p['name'] ?? $p['display_name'] ?? '');
    $out[admin_profile_is_fr($p) ? 'fr' : 'en'][] = $em;
  }
  return $out;
}

// v3000 — admin_mail_first_name() et admin_mail_plain() sont dans mail_queue_lib.php (partagées avec l'envoi en arrière-plan).

/** v2664 — un e-mail de la campagne : sobre (peu de mots « publicitaires »), gros bouton vers le site. */
function admin_mail_one(string $to, string $subject, string $msg, string $btn, string $id, string $group): array {
  $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $url = 'https://orolado.com/?utm_source=email&utm_medium=email&utm_campaign=' . rawurlencode($id);
  $paras = '';
  foreach (preg_split('/\R/', $msg) as $line) {
    $line = trim($line);
    $paras .= $line === '' ? '<tr><td style="height:8px"></td></tr>' : '<tr><td style="padding:0 24px 6px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:22px;color:#E8EEF9;">' . $e($line) . '</td></tr>';
  }
  $foot = $group === 'fr' ? 'Vous recevez cet e-mail car vous avez un compte OROLADO.' : 'You receive this e-mail because you have an OROLADO account.';
  $html = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8" /><meta name="viewport" content="width=device-width,initial-scale=1" /></head>'
    . '<body style="margin:0;padding:0;background:#0B1220;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#0B1220;"><tr><td align="center" style="padding:24px 12px;">'
    . '<table role="presentation" width="480" cellspacing="0" cellpadding="0" border="0" style="max-width:480px;width:100%;background:#121A2B;border:1px solid #3B3416;border-radius:14px;">'
    . '<tr><td align="center" style="padding:22px 24px 14px;font-family:Arial,Helvetica,sans-serif;font-size:22px;font-weight:800;letter-spacing:3px;color:#F5C518;">OROLADO</td></tr>'
    . $paras
    . '<tr><td align="center" style="padding:18px 24px 22px;"><a href="' . $e($url) . '" style="display:inline-block;background:#F5B524;color:#1F1306;font-family:Arial,Helvetica,sans-serif;font-size:17px;font-weight:800;text-decoration:none;padding:14px 34px;border-radius:12px;">' . $e($btn) . '</a></td></tr>'
    . '<tr><td align="center" style="padding:0 24px 18px;font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#7C86A2;">' . $e($foot) . '</td></tr>'
    . '</table></td></tr></table></body></html>';
  $text = $msg . "\n\n" . $btn . ' : ' . $url . "\n\n" . $foot . "\n";
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_MAIL']) && is_callable($GLOBALS['OROLADO_FAKE_MAIL'])) return ($GLOBALS['OROLADO_FAKE_MAIL'])($to, $subject, $html);
  return orolado_mail_send($to, '', $subject, $html, $text);
}

function admin_wd_is_rejected(array $w): bool {
  $st = strtolower(trim((string) ($w['status'] ?? '')));
  return in_array($st, ['rejected', 'refused', 'canceled', 'cancelled', 'failed', 'denied'], true);
}

/** Bonus envoyé depuis l'admin (opérateur « admin », référence adm_…) : pas un vrai paiement. */
function admin_dep_is_bonus(array $d): bool {
  $op = strtolower(trim((string) ($d['operator'] ?? '')));
  $ref = (string) ($d['id'] ?? $d['ref'] ?? $d['reference'] ?? '');
  return $op === 'admin' || str_starts_with($ref, 'adm_');
}

function admin_dep_bonus_paid(array $d): bool {
  $st = strtoupper(trim((string) ($d['status'] ?? '')));
  return admin_dep_is_bonus($d) && in_array($st, ['COMPLETED', 'PAID', 'SUCCESS', 'CONFIRMED'], true);
}

/** Vrai dépôt payé. Les bonus sont exclus : ils ne sont pas de l'argent reçu (comptés à part). */
function admin_dep_is_paid(array $d): bool {
  $st = strtoupper(trim((string) ($d['status'] ?? '')));
  return in_array($st, ['COMPLETED', 'PAID', 'SUCCESS', 'CONFIRMED'], true) && !admin_dep_is_bonus($d);
}

const ADMIN_DEP_PENDING_ST = ['PENDING', 'PROCESSING', 'WAITING', 'INITIATED', 'CREATED', 'OPEN'];
const ADMIN_DEP_FAILED_ST = ['FAILED', 'CANCELED', 'CANCELLED', 'EXPIRED', 'REJECTED', 'ERROR', 'VOID'];
/** 2026-11-23 : dépôts jamais payés gardés dans le tableau admin pendant ce nombre de jours (ensuite : plus chargés). */
const ADMIN_DEP_KEEP_FAIL_D = 3;

function admin_dep_is_pending(array $d): bool {
  $st = strtoupper(trim((string) ($d['status'] ?? '')));
  return in_array($st, ADMIN_DEP_PENDING_ST, true);
}

function admin_dep_is_failed(array $d): bool {
  $st = strtoupper(trim((string) ($d['status'] ?? '')));
  return in_array($st, ADMIN_DEP_FAILED_ST, true);
}

/** 2026-11-20 (propriétaire) : au-delà de ce délai, un dépôt resté « en attente » sans être payé est considéré abandonné. */
const ADMIN_DEP_ABANDON_H = 24;

/**
 * Dépôt échoué / abandonné (affichage admin seulement, rien n'est modifié) : FAILED, EXPIRED, CANCELLED…, ou en attente
 * depuis plus de 24 h sans jamais avoir été payé. Ces lignes sont rangées dans un volet fermé « ▸ Dépôts échoués / abandonnés ».
 */
function admin_dep_is_abandoned(array $d, ?int $now = null): bool {
  if (admin_dep_is_paid($d) || admin_dep_bonus_paid($d)) return false;
  if (admin_dep_is_failed($d)) return true;
  if (!admin_dep_is_pending($d)) return false;
  $iso = (string) ($d['createdRaw'] ?? '');
  if ($iso === '') $iso = (string) ($d['createdAt'] ?? '');
  $ts = $iso !== '' ? (admin_ts($iso) ?: 0) : 0;
  return $ts > 0 && $ts < ($now ?? time()) - ADMIN_DEP_ABANDON_H * 3600;
}

/**
 * Époque du tableau admin (affichage seulement).
 * Les comptes plus anciens restent en base, ils ne s’affichent plus.
 * INTERDIT de remettre cutoff à 0 ou user_visible à true sans demande explicite.
 */
function admin_stat_cutoff_ts(): int {
  return strtotime('2026-09-20T21:44:00+00:00') ?: 0;
}

function admin_stat_user_visible(array $p): bool {
  // Plus de masquage par date : le bouton « Nettoyer » supprime vraiment les comptes.
  return true;
  $em = strtolower(trim((string) ($p['email'] ?? '')));
  $pid = strtoupper(trim((string) ($p['publicId'] ?? '')));
  $id = (string) ($p['id'] ?? '');
  if ($em === 'xsw93108@laoia.com') return true;
  if ($pid === 'ORO-705711') return true;
  if ($id === 'admin_master') return true;
  if (function_exists('orolado_admin_emails') && in_array($em, orolado_admin_emails(), true)) return true;
  if ($em === 'admin@orolado.com' || $em === 'admin@6diablo.com') return true;
  $t = admin_ts((string) ($p['createdAt'] ?? '')) ?: 0;
  return $t > admin_stat_cutoff_ts();
}

function admin_stat_visible_user_ids(): array {
  $ids = [];
  foreach (admin_profiles() as $p) {
    $id = (string) ($p['id'] ?? '');
    // Compte admin : ses trades, dépôts, crédits et retraits ne comptent pas dans les statistiques.
    if ($id === '' || admin_is_house_account($id, $p)) continue;
    $ids[$id] = true;
  }
  return $ids;
}

function admin_stat_keep_deposit_id(string $id): bool {
  return false;
  return $id === 'oro_8297217e1d0843fe8898ac452c3841b2_d6c00b5fd577';
}

/** v2632 — canal d'un dépôt : un Wave / Mobile Money payé par Flutterwave en direct n'est plus classé « Carte ». */
function admin_dep_channel_row($d): string {
  if (!is_array($d)) return 'Autre';
  // 2027-01-02 (propriétaire : « quand ils voient Autre, ils ne comprennent rien ») : le vrai moyen (Wave, Orange Money, MTN, USDT TRC-20…)
  $m = strtolower((string) ($d['method'] ?? ''));
  $op = strtolower(trim((string) ($d['operator'] ?? '')));
  $ph = preg_replace('/\D/', '', (string) ($d['customerPhone'] ?? '')) ?? '';
  $cc = ['225' => 'CI', '221' => 'SN', '226' => 'BF', '223' => 'ML', '228' => 'TG', '229' => 'BJ', '237' => 'CM', '241' => 'GA', '242' => 'CG', '243' => 'CD', '227' => 'NE', '224' => 'GN'];
  $ctry = ''; foreach ($cc as $k => $v) if (str_starts_with($ph, (string) $k)) { $ctry = $v; break; }
  $net = strtolower(trim((string) ($d['payNet'] ?? '')));
  if ($net === '' && (str_starts_with($m, 'mobilemoney_') || str_starts_with($m, 'saspay_') || str_starts_with($m, 'geniuspay_'))) $net = (string) preg_replace('/^(mobilemoney|saspay|geniuspay)_/', '', $m);
  if ($net === '' && trim((string) ($d['payment_method'] ?? '')) !== '') $net = strtolower((string) $d['payment_method']);
  if ($net === '' && in_array($op, ['wave', 'orange', 'mtn', 'moov', 'mpesa', 'airtel', 'tmoney', 'celtiis', 'free'], true)) $net = $op;
  if ($net !== '' && $net !== 'checkout') {
    if (preg_match('/_(ci|sn|bf|ml|tg|bj|cm|ga|cg|cd|ne|gn)$/', $net, $mm)) { $ctry = $ctry ?: strtoupper($mm[1]); $net = substr($net, 0, -3); }
    $names = ['wave' => 'Wave', 'orange' => 'Orange Money', 'om' => 'Orange Money', 'orange_money' => 'Orange Money', 'mtn' => 'MTN MoMo', 'mtn_momo' => 'MTN MoMo', 'momo' => 'MTN MoMo',
      'moov' => 'Moov Money', 'moov_money' => 'Moov Money', 'flooz' => 'Moov Flooz', 'free' => 'Free Money', 'free_money' => 'Free Money', 'airtel' => 'Airtel Money', 'mpesa' => 'M-Pesa',
      'tmoney' => 'T-Money', 'celtiis' => 'Celtiis', 'card' => 'Carte bancaire', 'visa' => 'Carte bancaire', 'mastercard' => 'Carte bancaire', 'wizall' => 'Wizall', 'emoney' => 'E-Money'];
    $lbl = $names[$net] ?? '';
    if ($lbl === '') foreach ($names as $k => $v) if (strlen($k) > 2 && str_contains($net, $k)) { $lbl = $v; break; }
    if ($lbl !== '') return $lbl . ($ctry !== '' && $lbl !== 'Carte bancaire' ? ' ' . $ctry : '');
  }
  $coin = strtolower(trim((string) ($d['coin'] ?? '')));
  $isCrypto = $coin !== '' || admin_dep_channel($op) === 'Crypto';
  if ($isCrypto) {
    if ($coin === '' && in_array($op, ['usdt', 'btc', 'eth', 'trx', 'sol', 'bnb', 'ltc', 'doge', 'usdc'], true)) $coin = $op;
    if ($coin === '') $coin = strtolower(trim((string) ($d['payCurrency'] ?? '')));
    $parts = explode('_', $coin);
    $sym = strtoupper($parts[0] ?? '');
    $nw = strtoupper(trim((string) ($d['network'] ?? ($parts[1] ?? ''))));
    $nw = preg_replace('/^(TRC|ERC|BEP)[ \-]?(\d+)$/', '$1-$2', $nw) ?? $nw;
    if ($sym !== '' && $sym !== 'CRYPTO' && $sym !== 'OXAPAY' && $sym !== 'COFFRE') return trim($sym . ($nw !== '' && $nw !== $sym ? ' ' . $nw : ''));
    return 'Crypto';
  }
  $base = admin_dep_channel($op);
  if ($base === 'Autre' && in_array($op, ['saspay', 'geniuspay'], true)) return 'Mobile Money';
  return $base;
}

function admin_dep_channel(string $op): string {
  $op = strtolower(trim($op));
  if (in_array($op, ['oxapay', 'coffre', 'usdt', 'btc', 'eth', 'trx', 'sol', 'bnb', 'ltc', 'doge', 'usdc', 'ada', 'avax', 'matic', 'crypto'], true)) return 'Crypto';
  if (in_array($op, ['flutterwave', 'flw', 'card', 'card_flw'], true)) return 'Carte';
  if ($op === 'admin') return 'Crédit admin';
  if ($op === 'refund') return 'Remboursement';
  if ($op === '' || $op === 'maketou') return 'Mobile Money';
  if (in_array($op, ['wave', 'orange', 'mtn', 'moov', 'mpesa', 'airtel', 'opay', 'palmpay', 'tmoney', 'celtiis', 'vodafone', 'mynita'], true)) return 'Mobile Money';
  return 'Autre';
}

function admin_fetch_auth_users(): array {
  $cached = admin_cache_get('auth_users', 45);
  if (is_array($cached)) return $cached;
  $base = supabase_project_url();
  $hdrs = supabase_admin_headers();
  $out = [];
  if ($base === '' || !$hdrs) {
    admin_cache_set('auth_users', $out);
    return $out;
  }
  for ($page = 1; $page <= 30; $page++) {
    $res = admin_sb_req('/auth/v1/admin/users?page=' . $page . '&per_page=200', []);
    $body = json_decode((string) ($res['raw'] ?? ''), true);
    $users = [];
    if (is_array($body)) {
      if (isset($body['users']) && is_array($body['users'])) $users = $body['users'];
      else if (isset($body[0])) $users = $body;
    }
    if ($users === []) break;
    foreach ($users as $u) {
      if (is_array($u) && !empty($u['id'])) $out[] = $u;
    }
    if (count($users) < 200) break;
  }
  admin_cache_set('auth_users', $out);
  return $out;
}

function admin_live_seen_map(): array {
  $cached = admin_cache_get('live_seen', 4);
  if (is_array($cached)) return $cached;
  $map = [];
  $cut = time() - 180;
  $rows = admin_sb_all('profiles', 'id,last_seen', 'last_seen.desc', 500, 'last_seen=not.is.null');
  foreach ($rows as $r) {
    $id = (string) ($r['id'] ?? '');
    $ls = (string) ($r['last_seen'] ?? '');
    if ($id === '' || $ls === '') continue;
    $t = strtotime($ls) ?: 0;
    if ($t >= $cut) $map[$id] = $ls;
  }
  $local = admin_local_db();
  foreach (($local['users'] ?? []) as $id => $u) {
    if (!is_array($u)) continue;
    $id = (string) ($u['id'] ?? $id);
    $ls = (string) ($u['lastSeen'] ?? '');
    if ($id === '' || $ls === '') continue;
    $t = strtotime($ls) ?: 0;
    $prev = isset($map[$id]) ? (strtotime((string) $map[$id]) ?: 0) : 0;
    if ($t > $prev) $map[$id] = $ls;
  }
  admin_cache_set('live_seen', $map);
  return $map;
}

function admin_apply_live_seen(array $list): array {
  $live = admin_live_seen_map();
  foreach ($list as $i => $p) {
    $id = (string) ($p['id'] ?? '');
    if ($id === '' || !isset($live[$id])) continue;
    $cur = admin_ts((string) ($p['lastSeen'] ?? '')) ?: 0;
    $nxt = strtotime((string) $live[$id]) ?: 0;
    if ($nxt > $cur) $list[$i]['lastSeen'] = $live[$id];
  }
  return $list;
}

function admin_profiles(): array {
  $cached = admin_cache_get('profiles_epoch2', 40);
  if (is_array($cached) && isset($cached['list'])) return admin_apply_live_seen($cached['list']);

  $rows = admin_sb_all(
    'profiles',
    'id,email,display_name,phone,country_code,role,created_at,last_seen,real_deposit_total,real_trades,updated_at,whatsapp,mobile',
    'created_at.asc',
    1000
  );
  $auth = admin_fetch_auth_users();
  $byId = [];
  foreach ($rows as $p) {
    $id = (string) ($p['id'] ?? '');
    if ($id === '') continue;
    $byId[$id] = [
      'id' => $id,
      'email' => (string) ($p['email'] ?? ''),
      'name' => (string) ($p['display_name'] ?? ''),
      'phone' => trim((string) ($p['phone'] ?? ($p['whatsapp'] ?? ($p['mobile'] ?? '')))),
      'country' => (string) ($p['country_code'] ?? ''),
      'role' => (string) ($p['role'] ?? 'user'),
      'createdAt' => (string) ($p['created_at'] ?? ''),
      'lastSeen' => (string) ($p['last_seen'] ?? ''),
      'depositTotal' => (float) ($p['real_deposit_total'] ?? 0),
      'realTrades' => (int) ($p['real_trades'] ?? 0),
      'traffic' => (string) ($p['traffic_source'] ?? ''),
      'ip' => '',
      'publicId' => '',
      'via' => '',
    ];
  }
  foreach ($auth as $u) {
    $id = (string) ($u['id'] ?? '');
    if ($id === '') continue;
    $meta = is_array($u['user_metadata'] ?? null) ? $u['user_metadata'] : [];
    $email = (string) ($u['email'] ?? ($meta['email'] ?? ''));
    $ip = (string) ($u['last_sign_in_ip'] ?? $u['ip'] ?? ($meta['ip'] ?? ''));
    $created = (string) ($u['created_at'] ?? '');
    $src = (string) ($meta['trafficSource'] ?? $meta['traffic_source'] ?? $meta['utm_source'] ?? '');
    // v2641 : moyen d'inscription (Google / e-mail) pour le tableau.
    $prov = strtolower((string) ((is_array($u['app_metadata'] ?? null) ? ($u['app_metadata']['provider'] ?? '') : '')));
    $provVia = $prov === 'google' ? 'google' : ($prov !== '' ? 'email' : '');
    if (!isset($byId[$id])) {
      $byId[$id] = [
        'id' => $id,
        'email' => $email,
        'name' => (string) ($meta['display_name'] ?? $meta['full_name'] ?? ''),
        'phone' => (string) ($u['phone'] ?? ($meta['phone'] ?? '')),
        'country' => (string) ($meta['country_code'] ?? $meta['country'] ?? ''),
        'role' => 'user',
        'createdAt' => $created,
        'lastSeen' => (string) ($u['last_sign_in_at'] ?? ''),
        'depositTotal' => 0.0,
        'realTrades' => 0,
        'traffic' => $src,
        'ip' => $ip,
        'publicId' => '',
        'via' => $provVia,
      ];
    } else {
      if ($provVia === 'google' || (($byId[$id]['via'] ?? '') === '' && $provVia !== '')) $byId[$id]['via'] = $provVia;
      $aphone = trim((string) ($u['phone'] ?? ($meta['phone'] ?? ($meta['destination'] ?? ''))));
      // L'adresse de CONNEXION fait foi (après un changement d'e-mail, le profil peut être en retard).
      if ($email !== '') $byId[$id]['email'] = strtolower($email);
      if ($byId[$id]['phone'] === '' && $aphone !== '') $byId[$id]['phone'] = $aphone;
      if ($byId[$id]['name'] === '') {
        $an = trim((string) ($meta['display_name'] ?? $meta['full_name'] ?? ''));
        if ($an !== '') $byId[$id]['name'] = $an;
      }
      if ($byId[$id]['ip'] === '' && $ip !== '') $byId[$id]['ip'] = $ip;
      if (($byId[$id]['country'] ?? '') === '') {
        $cc = trim((string) ($meta['country_code'] ?? $meta['country'] ?? ''));
        if ($cc !== '') $byId[$id]['country'] = $cc;
      }
      $lang = trim((string) ($meta['lang'] ?? $meta['locale'] ?? $meta['language'] ?? ''));
      if ($lang !== '') $byId[$id]['lang'] = $lang;
      if ($byId[$id]['traffic'] === '' && $src !== '') $byId[$id]['traffic'] = $src;
      if ($byId[$id]['createdAt'] === '' && $created !== '') $byId[$id]['createdAt'] = $created;
      if ($byId[$id]['lastSeen'] === '' && !empty($u['last_sign_in_at'])) {
        $byId[$id]['lastSeen'] = (string) $u['last_sign_in_at'];
      }
    }
  }

  $local = admin_local_db();
  foreach (($local['users'] ?? []) as $id => $u) {
    if (!is_array($u)) continue;
    $id = (string) ($u['id'] ?? $id);
    if ($id === '') continue;
    // Fiche locale à id court liée à son compte de la base : une seule ligne par joueur.
    $sbLink = (string) ($u['sbId'] ?? '');
    if (!isset($byId[$id]) && $sbLink !== '' && isset($byId[$sbLink])) $id = $sbLink;
    $pid = (string) ($u['publicId'] ?? '');
    $locVia = strtolower((string) ($u['authProvider'] ?? '')) === 'google' ? 'google' : ((string) ($u['passwordHash'] ?? '') !== '' ? 'email' : '');
    if (isset($byId[$id])) {
      if ($locVia === 'google' || (($byId[$id]['via'] ?? '') === '' && $locVia !== '')) $byId[$id]['via'] = $locVia;
      if (!empty($u['emailHistory']) && (string) ($u['email'] ?? '') !== '') $byId[$id]['email'] = strtolower((string) $u['email']);
      if ($pid !== '') $byId[$id]['publicId'] = $pid;
      if ($byId[$id]['traffic'] === '') $byId[$id]['traffic'] = (string) ($u['trafficSource'] ?? '');
      $byId[$id]['trafficMedium'] = (string) ($u['trafficMedium'] ?? $byId[$id]['trafficMedium'] ?? '');
      $byId[$id]['trafficCampaign'] = (string) ($u['trafficCampaign'] ?? $byId[$id]['trafficCampaign'] ?? '');
      $byId[$id]['trafficReferrer'] = (string) ($u['trafficReferrer'] ?? $byId[$id]['trafficReferrer'] ?? '');
      if ($byId[$id]['phone'] === '') $byId[$id]['phone'] = (string) ($u['phone'] ?? '');
      if ($byId[$id]['name'] === '') $byId[$id]['name'] = (string) ($u['displayName'] ?? '');
      $locSeen = (string) ($u['lastSeen'] ?? '');
      $curSeen = (string) ($byId[$id]['lastSeen'] ?? '');
      $locT = $locSeen !== '' ? (strtotime($locSeen) ?: 0) : 0;
      $curT = $curSeen !== '' ? (strtotime($curSeen) ?: 0) : 0;
      if ($locT > $curT) $byId[$id]['lastSeen'] = $locSeen;
      $locDep = (float) ($u['realDepositTotal'] ?? 0);
      if ($locDep > (float) ($byId[$id]['depositTotal'] ?? 0)) $byId[$id]['depositTotal'] = $locDep;
      $isoLoc = strtoupper((string) ($u['country'] ?? ''));
      if (preg_match('/^[A-Z]{2}$/', $isoLoc)) $byId[$id]['country'] = $isoLoc;
      elseif (($byId[$id]['country'] ?? '') === '') $byId[$id]['country'] = (string) ($u['countryCode'] ?? '');
      if (empty($byId[$id]['lang'])) $byId[$id]['lang'] = (string) ($u['lang'] ?? $u['locale'] ?? '');
      // v2613 : vraie date d'inscription = la plus ancienne. Un joueur dont la caisse est créée plus tard
      // (ex. au 1er bonus admin) ne doit pas réapparaître dans « Inscriptions du Jour ».
      $locC = (string) ($u['createdAt'] ?? '');
      $curC = (string) ($byId[$id]['createdAt'] ?? '');
      $locCt = $locC !== '' ? (strtotime($locC) ?: 0) : 0;
      $curCt = $curC !== '' ? (strtotime($curC) ?: 0) : 0;
      if ($locCt > 0 && ($curCt === 0 || $locCt < $curCt)) $byId[$id]['createdAt'] = $locC;
      continue;
    }
    $byId[$id] = [
      'id' => $id,
      'email' => (string) ($u['email'] ?? ''),
      'name' => (string) ($u['displayName'] ?? ''),
      'phone' => (string) ($u['phone'] ?? ''),
      'country' => preg_match('/^[A-Z]{2}$/', strtoupper((string) ($u['country'] ?? ''))) ? strtoupper((string) $u['country']) : (string) ($u['countryCode'] ?? ''),
      'role' => (string) ($u['role'] ?? 'user'),
      'createdAt' => (string) ($u['createdAt'] ?? ''),
      'lastSeen' => (string) ($u['lastSeen'] ?? ''),
      'depositTotal' => (float) ($u['realDepositTotal'] ?? 0),
      'realTrades' => (int) ($u['realTrades'] ?? 0),
      'traffic' => (string) ($u['trafficSource'] ?? 'direct'),
      'trafficMedium' => (string) ($u['trafficMedium'] ?? ''),
      'trafficCampaign' => (string) ($u['trafficCampaign'] ?? ''),
      'trafficReferrer' => (string) ($u['trafficReferrer'] ?? ''),
      'ip' => '',
      'publicId' => $pid,
      'via' => $locVia,
    ];
  }

  $list = array_values($byId);
  $uniq = [];
  foreach ($list as $row) {
    $em = strtolower(trim((string) ($row['email'] ?? '')));
    $key = $em !== '' ? ('e:' . $em) : ('i:' . (string) ($row['id'] ?? ''));
    if ($key === 'e:' || $key === 'i:') continue;
    if (!isset($uniq[$key])) {
      $uniq[$key] = $row;
      continue;
    }
    $prev = $uniq[$key];
    $aId = (string) ($prev['id'] ?? '');
    $bId = (string) ($row['id'] ?? '');
    $aUuid = (bool) preg_match('/^[0-9a-f-]{36}$/i', $aId);
    $bUuid = (bool) preg_match('/^[0-9a-f-]{36}$/i', $bId);
    $preferNew = $bUuid && !$aUuid;
    $keep = $preferNew ? $row : $prev;
    $src = $preferNew ? $prev : $row;
    foreach (['email', 'name', 'phone', 'country', 'createdAt', 'lastSeen', 'publicId', 'ip', 'traffic', 'lang'] as $f) {
      if (($keep[$f] ?? '') === '' && ($src[$f] ?? '') !== '') $keep[$f] = $src[$f];
    }
    if (($src['via'] ?? '') === 'google' || (($keep['via'] ?? '') === '' && ($src['via'] ?? '') !== '')) $keep['via'] = $src['via'];
    if ((float) ($src['depositTotal'] ?? 0) > (float) ($keep['depositTotal'] ?? 0)) {
      $keep['depositTotal'] = (float) $src['depositTotal'];
    }
    $ca = (string) ($keep['createdAt'] ?? '');
    $cb = (string) ($src['createdAt'] ?? '');
    // v2613 : comparaison en vraie date (les deux fiches n'écrivent pas l'heure au même format).
    $cat = $ca !== '' ? (strtotime($ca) ?: 0) : 0;
    $cbt = $cb !== '' ? (strtotime($cb) ?: 0) : 0;
    if ($cbt > 0 && ($cat === 0 || $cbt < $cat)) $keep['createdAt'] = $cb;
    $uniq[$key] = $keep;
  }
  $list = array_values($uniq);
  usort($list, static function ($a, $b) {
    return strcmp((string) ($a['createdAt'] ?? ''), (string) ($b['createdAt'] ?? ''));
  });
  $n = 0;
  foreach ($list as $i => $row) {
    $n++;
    $list[$i]['seq'] = $n;
    if (($list[$i]['publicId'] ?? '') === '') $list[$i]['publicId'] = 'ORO-' . $n;
    if (($list[$i]['traffic'] ?? '') === '') $list[$i]['traffic'] = 'direct';
  }
  $list = array_values(array_filter($list, static fn($p) => admin_stat_user_visible($p)));
  $n = 0;
  foreach ($list as $i => $row) {
    $n++;
    $list[$i]['seq'] = $n;
    $em = strtolower(trim((string) ($row['email'] ?? '')));
    if ($em === 'admin@orolado.com' || (function_exists('orolado_is_reserved_admin_email') && orolado_is_reserved_admin_email($em))) {
      if (($list[$i]['publicId'] ?? '') === '') $list[$i]['publicId'] = 'ORO-ADMIN';
    } else if (($list[$i]['publicId'] ?? '') === '') {
      $list[$i]['publicId'] = 'ORO-' . $n;
    }
    if (($list[$i]['traffic'] ?? '') === '') $list[$i]['traffic'] = 'direct';
  }
  // Bonus séparés de l'argent réellement payé : « depositTotal » = argent déposé seulement.
  $bonusBy = admin_bonus_by_user();
  // 2026-10-20 (propriétaire : joueur RB739RQQW, dépôt carte 3 $ COMPLETED mais alerte « retrait sans dépôt payé ») :
  // le total du profil ne contient pas toujours les bonus ; les retrancher donnait 0 (3 $ − 3,85 $ de bonus). On garde
  // au moins la somme des VRAIS dépôts payés (liste des dépôts, hors bonus) — la même que « Argent déposé » de la fiche.
  $paidBy = admin_paid_dep_by_user(); // (pas admin_deposits() : elle relit les profils → boucle sans fin)
  foreach ($list as $i => $row) {
    $b = (float) ($bonusBy[(string) ($row['id'] ?? '')] ?? 0);
    $list[$i]['bonusTotal'] = round($b, 2);
    $list[$i]['depositTotal'] = round(max(0.0, (float) ($row['depositTotal'] ?? 0) - $b, (float) ($paidBy[(string) ($row['id'] ?? '')] ?? 0)), 2);
  }
  admin_cache_set('profiles_epoch2', ['list' => $list]);
  return admin_apply_live_seen($list);
}

/**
 * Total des bonus envoyés par l'admin, par joueur (opérateur « admin » / réf. adm_…).
 * Lu directement (sans passer par admin_deposits, qui dépend de la liste des joueurs).
 */
/** 2026-10-20 — Vrais dépôts payés (hors bonus) par joueur, lus à la source (comme admin_bonus_by_user). */
function admin_paid_dep_by_user(): array {
  $cached = admin_cache_get('paid_dep_by_user', 20);
  if (is_array($cached)) return $cached;
  $seen = [];
  $by = [];
  $add = static function (array $d) use (&$seen, &$by): void {
    $id = (string) ($d['id'] ?? $d['ref'] ?? $d['reference'] ?? '');
    if ($id === '' || isset($seen[$id]) || !admin_dep_is_paid($d)) return;
    $seen[$id] = true;
    $uid = (string) ($d['userId'] ?? $d['user_id'] ?? '');
    if ($uid === '') return;
    $by[$uid] = ($by[$uid] ?? 0.0) + (float) ($d['amount'] ?? 0);
  };
  foreach (admin_sb_all('deposits', 'id,user_id,amount,status,operator,reference', 'created_at.desc', 1000, 'status=in.(COMPLETED,PAID,SUCCESS,CONFIRMED,completed,paid,success,confirmed)') as $d) {
    if (is_array($d)) $add($d);
  }
  foreach ((admin_local_db()['deposits'] ?? []) as $d) {
    if (is_array($d)) $add($d);
  }
  admin_cache_set('paid_dep_by_user', $by);
  return $by;
}

function admin_bonus_by_user(): array {
  $cached = admin_cache_get('bonus_by_user', 20);
  if (is_array($cached)) return $cached;
  $seen = [];
  $by = [];
  $add = static function (array $d) use (&$seen, &$by): void {
    $id = (string) ($d['id'] ?? $d['ref'] ?? $d['reference'] ?? '');
    if ($id === '' || isset($seen[$id]) || !admin_dep_bonus_paid($d)) return;
    $seen[$id] = true;
    $uid = (string) ($d['userId'] ?? $d['user_id'] ?? '');
    if ($uid === '') return;
    $by[$uid] = ($by[$uid] ?? 0.0) + (float) ($d['amount'] ?? 0);
  };
  foreach (admin_sb_all('deposits', 'id,user_id,amount,status,operator,reference', 'created_at.desc', 1000, 'operator=eq.admin') as $d) {
    if (is_array($d)) $add($d);
  }
  foreach ((admin_local_db()['deposits'] ?? []) as $d) {
    if (is_array($d)) $add($d);
  }
  admin_cache_set('bonus_by_user', $by);
  return $by;
}

function admin_profile_map(): array {
  $map = [];
  foreach (admin_profiles() as $p) {
    $map[(string) $p['id']] = $p;
  }
  return $map;
}

function admin_vaults(): array {
  $cached = admin_cache_get('vaults', 25);
  if (is_array($cached)) return $cached;
  $rows = admin_sb_all('vaults', 'user_id,real,demo,updated_at', 'real.desc', 1000);
  $map = [];
  foreach ($rows as $v) {
    $id = (string) ($v['user_id'] ?? '');
    if ($id === '') continue;
    $map[$id] = ['real' => (float) ($v['real'] ?? 0), 'demo' => (float) ($v['demo'] ?? 0)];
  }
  $local = admin_local_db();
  foreach (($local['vault'] ?? []) as $id => $v) {
    if (!is_array($v)) continue;
    $id = (string) $id;
    if (!isset($map[$id])) {
      $map[$id] = ['real' => (float) ($v['real'] ?? 0), 'demo' => (float) ($v['demo'] ?? 0)];
    } else if ((float) ($map[$id]['real'] ?? 0) <= 0.009) {
      $localReal = (float) ($v['real'] ?? 0);
      if ($localReal > 0.009) $map[$id]['real'] = $localReal;
    }
  }
  admin_cache_set('vaults', $map);
  return $map;
}

function admin_wd_norm(array $w, string $fallbackId = ''): array {
  $id = admin_fill((string) ($w['id'] ?? ''), (string) ($w['reference'] ?? ''), $fallbackId);
  $phone = admin_fill(
    (string) ($w['phone'] ?? ''),
    (string) ($w['destination'] ?? ''),
    (string) ($w['dest'] ?? ''),
    (string) ($w['msisdn'] ?? ''),
    (string) ($w['account'] ?? ''),
    (string) ($w['number'] ?? '')
  );
  $st = strtolower(trim((string) ($w['status'] ?? 'pending')));
  if ($st === '') $st = 'pending';
  $op = admin_fill(
    (string) ($w['operator'] ?? ''),
    (string) ($w['method'] ?? ''),
    (string) ($w['methodName'] ?? ''),
    (string) ($w['network'] ?? ''),
    (string) ($w['channel'] ?? ''),
    (string) ($w['wallet'] ?? '')
  );
  if ($id === '') {
    $id = 'wd_' . substr(md5(json_encode([
      $w['userId'] ?? $w['user_id'] ?? '',
      $w['amount'] ?? 0,
      $w['at'] ?? $w['created_at'] ?? $w['createdAt'] ?? '',
      $phone,
      $op,
    ])), 0, 16);
  }
  return [
    'id' => $id,
    'userId' => (string) ($w['userId'] ?? $w['user_id'] ?? ''),
    'amount' => abs((float) ($w['amount'] ?? 0)),
    'status' => $st,
    'operator' => $op,
    'phone' => $phone,
    'reference' => admin_fill((string) ($w['reference'] ?? ''), $id),
    'createdAt' => (string) ($w['at'] ?? $w['createdAt'] ?? $w['created_at'] ?? $w['date'] ?? ''),
    'reason' => (string) ($w['playerNote'] ?? $w['reason'] ?? $w['motif'] ?? $w['note'] ?? ''),
    'adminHidden' => !empty($w['adminHidden']) || in_array($st, ['silenced', 'silent'], true),
    'playerHidden' => !empty($w['playerHidden']),
    'refundedAt' => (string) ($w['refundedAt'] ?? ''),
    'refunded' => !empty($w['refunded']) || !empty($w['refundedAt']),
    'name' => admin_fill((string) ($w['name'] ?? ''), (string) ($w['beneficiary'] ?? '')),
    'email' => (string) ($w['email'] ?? ''),
    // 2026-11-23 : page « 💸 Retraits » (date et auteur du paiement, robot, montant local)
    'approvedAt' => (string) ($w['approvedAt'] ?? $w['paidAt'] ?? ''),
    'resolvedBy' => (string) ($w['resolvedBy'] ?? (!empty($w['autoPaid']) ? 'robot des retraits' : '')),
    'autoTry' => (string) ($w['autoTry'] ?? ''),
    'autoTx' => (string) ($w['autoTx'] ?? $w['txid'] ?? ''),
    'autoWhy' => (string) ($w['autoWhy'] ?? ''),
    'suspectFlag' => !empty($w['suspect']),
    'network' => (string) ($w['network'] ?? ''),
    'countryCode' => (string) ($w['countryCode'] ?? ''),
    'locRate' => (float) ($w['locRate'] ?? 0),
    'locSym' => (string) ($w['locSym'] ?? ''),
    'locAmount' => (int) ($w['locAmount'] ?? 0),
  ];
}

function admin_wd_status_rank(array $w): int {
  if (admin_wd_is_silenced($w)) return 40;
  if (admin_wd_is_paid($w)) return 30;
  if (admin_wd_is_rejected($w)) return 20;
  return 10;
}

function admin_wd_merge_into(array &$dst, array $src): void {
  foreach (['phone', 'reason', 'name', 'email', 'operator', 'createdAt', 'userId', 'approvedAt', 'resolvedBy'] as $k) {
    if (admin_fill((string) ($dst[$k] ?? '')) === '' && admin_fill((string) ($src[$k] ?? '')) !== '') {
      $dst[$k] = $src[$k];
    }
  }
  if (!empty($src['playerHidden'])) $dst['playerHidden'] = true;
  if (!empty($src['refundedAt'])) $dst['refundedAt'] = $src['refundedAt'];
  if (!empty($src['refunded'])) $dst['refunded'] = true;
  // 2026-11-23 (propriétaire : « les retraits en cours disparaissent tout seuls, puis reviennent ») — avant, l'état le plus
  // « fort » des copies gagnait : une vieille ligne Supabase « approved » / « silenced » ou une trace du journal joueur
  // suffisait à faire sortir un retrait EN ATTENTE de la liste (et inversement à le faire revenir). Maintenant le REGISTRE
  // DU SERVEUR (data, écrit au moment du débit) fait foi ; un désaccord est montré (« _conflict »), jamais appliqué en silence.
  $dReg = ($dst['_src'] ?? '') === 'reg';
  $sReg = ($src['_src'] ?? '') === 'reg';
  if ($dReg && !$sReg) {
    if (admin_wd_status_rank($src) !== admin_wd_status_rank($dst) && admin_wd_status_rank($src) > 10) $dst['_conflict'] = (string) ($src['status'] ?? '');
    return;
  }
  if ($sReg && !$dReg) {
    if (admin_wd_status_rank($dst) !== admin_wd_status_rank($src) && admin_wd_status_rank($dst) > 10) $dst['_conflict'] = (string) ($dst['status'] ?? '');
    $dst['status'] = $src['status'];
    $dst['adminHidden'] = !empty($src['adminHidden']);
    $dst['_src'] = 'reg';
    foreach (['approvedAt', 'resolvedBy', 'autoTry', 'autoTx', 'autoWhy', 'suspectFlag', 'network', 'countryCode', 'locRate', 'locSym', 'locAmount'] as $k) {
      if (isset($src[$k]) && $src[$k] !== '' && $src[$k] !== 0 && $src[$k] !== 0.0 && $src[$k] !== false) $dst[$k] = $src[$k];
    }
    return;
  }
  if (!empty($src['adminHidden'])) $dst['adminHidden'] = true;
  if (admin_wd_status_rank($src) > admin_wd_status_rank($dst)) {
    $dst['status'] = $src['status'];
  }
}

function admin_find_wd_row(string $id): ?array {
  $id = trim($id);
  if ($id === '') return null;
  foreach (admin_withdrawals() as $w) {
    if (!is_array($w)) continue;
    if ((string) ($w['id'] ?? '') === $id) return $w;
    if ((string) ($w['reference'] ?? '') === $id) return $w;
  }
  return null;
}

/** Le serveur a-t-il enregistré ce retrait (= la caisse a bien été débitée) ? */
function admin_wd_has_local(array $db, string $id): bool {
  if ($id === '') return false;
  foreach (admin_collect_local_wds($db) as $w) {
    if ((string) ($w['id'] ?? '') === $id || (string) ($w['reference'] ?? '') === $id) return true;
  }
  return false;
}

function admin_upsert_local_wd(array &$db, array $row): int {
  if (!isset($db['withdrawals']) || !is_array($db['withdrawals'])) $db['withdrawals'] = [];
  $id = (string) ($row['id'] ?? '');
  foreach ($db['withdrawals'] as $i => $w) {
    if (!is_array($w)) continue;
    if ((string) ($w['id'] ?? '') === $id || ($id !== '' && (string) ($w['reference'] ?? '') === $id)) {
      $db['withdrawals'][$i] = array_merge($w, $row);
      return (int) $i;
    }
  }
  $db['withdrawals'][] = $row;
  return count($db['withdrawals']) - 1;
}

function admin_wd_fingerprint(array $w): string {
  $uid = admin_fill((string) ($w['userId'] ?? ''));
  $amt = number_format(abs((float) ($w['amount'] ?? 0)), 2, '.', '');
  $t = admin_ts((string) ($w['createdAt'] ?? '')) ?: 0;
  $bucket = $t > 0 ? (string) intdiv($t, 90) : '0';
  if ($uid === '' && $amt === '0.00') return '';
  return $uid . '|' . $amt . '|' . $bucket;
}

function admin_sb_withdraw_txs(): array {
  $cached = admin_cache_get('wd_tx2', 20);
  if (is_array($cached) && isset($cached['rows']) && is_array($cached['rows'])) return $cached['rows'];
  $byId = [];
  $f0 = admin_sb_fail_count();
  $add = static function (array $rows) use (&$byId): void {
    foreach ($rows as $r) {
      if (!is_array($r) || !admin_tx_is_withdraw($r)) continue;
      $id = admin_fill((string) ($r['id'] ?? ''));
      if ($id === '') $id = 'stx_' . md5(json_encode($r));
      $byId[$id] = $r;
    }
  };
  $add(admin_sb_all('transactions', 'id,user_id,type,amount,note,mode,created_at', 'created_at.desc', 1000, 'type=eq.withdraw'));
  $add(admin_sb_all('transactions', 'id,user_id,type,amount,note,mode,created_at', 'created_at.desc', 1000, 'type=in.(withdraw,withdrawal,payout,retrait)'));
  $add(admin_sb_all('transactions', 'id,user_id,type,amount,note,mode,created_at', 'created_at.desc', 1000, 'note=ilike.*retrait*'));
  if (count($byId) < 12) {
    $add(admin_sb_all('transactions', 'id,user_id,type,amount,note,mode,created_at', 'created_at.desc', 1000, ''));
  }
  $rows = array_values($byId);
  if (admin_sb_fail_count() === $f0) admin_cache_set('wd_tx2', ['rows' => $rows]); // 2026-11-23 : pas de cache d'une réponse en panne
  return $rows;
}

function admin_wd_contacts(): array {
  static $c = null;
  if (is_array($c)) return $c;
  $c = [];
  $set = static function (string $uid, array $bits) use (&$c): void {
    if ($uid === '') return;
    if (!isset($c[$uid])) $c[$uid] = ['phone' => '', 'operator' => '', 'email' => '', 'name' => ''];
    foreach (['phone', 'operator', 'email', 'name'] as $k) {
      if (admin_fill((string) ($c[$uid][$k] ?? '')) === '') {
        $v = admin_fill((string) ($bits[$k] ?? ''));
        if ($v !== '') $c[$uid][$k] = $v;
      }
    }
  };
  foreach (admin_profiles() as $p) {
    $set((string) ($p['id'] ?? ''), [
      'phone' => (string) ($p['phone'] ?? ''),
      'email' => (string) ($p['email'] ?? ''),
      'name' => (string) ($p['name'] ?? ''),
    ]);
  }
  $local = admin_local_db();
  foreach (($local['users'] ?? []) as $id => $u) {
    if (!is_array($u)) continue;
    $set((string) ($u['id'] ?? $id), [
      'phone' => admin_fill((string) ($u['phone'] ?? ''), (string) ($u['destination'] ?? '')),
      'operator' => admin_fill((string) ($u['lastOperator'] ?? ''), (string) ($u['operator'] ?? '')),
      'email' => (string) ($u['email'] ?? ''),
      'name' => (string) ($u['displayName'] ?? ''),
    ]);
  }
  foreach (admin_collect_local_wds($local) as $w) {
    $set((string) ($w['userId'] ?? ''), [
      'phone' => (string) ($w['phone'] ?? ''),
      'operator' => (string) ($w['operator'] ?? ''),
      'email' => (string) ($w['email'] ?? ''),
      'name' => (string) ($w['name'] ?? ''),
    ]);
  }
  return $c;
}

function admin_enrich_wd(array $w, array $pmap): array {
  $uid = admin_fill((string) ($w['userId'] ?? ''));
  $u = $uid !== '' ? admin_user_lookup($uid, $pmap) : ['id' => '', 'publicId' => '', 'email' => '', 'name' => '', 'phone' => ''];
  if ($uid === '' && admin_fill((string) ($w['email'] ?? '')) !== '') {
    $em = strtolower((string) $w['email']);
    foreach ($pmap as $p) {
      if (strtolower((string) ($p['email'] ?? '')) === $em) {
        $u = $p;
        $uid = (string) ($p['id'] ?? '');
        $w['userId'] = $uid;
        break;
      }
    }
  }
  $ct = admin_wd_contacts()[$uid] ?? ['phone' => '', 'operator' => '', 'email' => '', 'name' => ''];
  $w['phone'] = admin_fill((string) ($w['phone'] ?? ''), (string) ($u['phone'] ?? ''), (string) ($ct['phone'] ?? ''));
  $opRaw = admin_fill((string) ($w['operator'] ?? ''), (string) ($ct['operator'] ?? ''));
  $w['operator'] = admin_method_label($opRaw);
  // 2026-12-15 (propriétaire : « le système doit tout afficher ») : nom du bouton touché + réseau EN ENTIER, toujours
  // (ex. « ETH, réseau Ethereum (ERC-20) », « USDT, réseau TRON (TRC-20) »). Réseau absent → celui du bouton (un seul possible).
  $wNet = strtoupper((string) ($w['network'] ?? ''));
  $wOp = strtolower(trim($opRaw));
  $wOne = function_exists('orolado_wd_crypto_nets') ? (orolado_wd_crypto_nets()[$wOp] ?? []) : [];
  if ($wNet === '' && count($wOne) === 1) $wNet = (string) $wOne[0];
  $netNames = ['TRC20' => 'TRON (TRC-20)', 'ERC20' => 'Ethereum (ERC-20)', 'BEP20' => 'BNB Smart Chain (BEP-20)', 'SOL' => 'Solana',
    'POLYGON' => 'Polygon', 'AVAXC' => 'Avalanche C-Chain', 'BTC' => 'Bitcoin', 'LTC' => 'Litecoin', 'DOGE' => 'Dogecoin', 'ADA' => 'Cardano'];
  if ($wNet !== '' && isset($netNames[$wNet]) && !str_contains((string) $w['operator'], 'réseau')) {
    $w['operator'] = preg_replace('/ (TRC-20|BEP20|TRC20|ERC20)$/', '', (string) $w['operator']) . ', réseau ' . $netNames[$wNet];
  }
  // 2027-01-02 (propriétaire : « il voit MTN, il pense Côte d'Ivoire, alors que c'est MTN Bénin ») : le PAYS du numéro de retrait
  // écrit à côté du moyen (« MTN Bénin », « Wave Côte d'Ivoire »). Crypto : inchangé (le réseau suffit).
  $wCc = trim((string) ($w['countryCode'] ?? ''));
  if ($wCc !== '' && !str_contains((string) $w['operator'], 'réseau') && (string) $w['operator'] !== '') {
    [$wIso] = admin_match_dial($wCc);
    $wIso = strtoupper((string) $wIso);
    if (preg_match('/^[A-Z]{2}$/', $wIso) && $wIso !== '??') {
      $wName = admin_iso_name_fr($wIso);
      if ($wName !== '' && !str_contains((string) $w['operator'], $wName)) $w['operator'] = trim((string) $w['operator']) . ' ' . $wName;
    }
  }
  $w['email'] = admin_fill((string) ($w['email'] ?? ''), (string) ($u['email'] ?? ''), (string) ($ct['email'] ?? ''));
  $w['name'] = admin_fill((string) ($w['name'] ?? ''), (string) ($u['name'] ?? ''), (string) ($ct['name'] ?? ''));
  $w['publicId'] = admin_fill((string) ($u['publicId'] ?? ''), (string) ($w['publicId'] ?? ''));
  return $w;
}

function admin_restore_hidden_wds_once(): void {
  $dir = function_exists('orolado_data_dir') ? orolado_data_dir() : (__DIR__ . '/data');
  $marker = rtrim(str_replace('\\', '/', $dir), '/') . '/wd_restore_visible_v1.done';
  if (is_file($marker)) return;
  $db = admin_local_db();
  $n = 0;
  foreach (($db['withdrawals'] ?? []) as $i => $w) {
    if (!is_array($w)) continue;
    if (admin_wd_is_paid($w) || admin_wd_is_rejected($w)) continue;
    $st = strtolower(trim((string) ($w['status'] ?? '')));
    $hidden = !empty($w['adminHidden']) || in_array($st, ['silenced', 'silent', 'hidden', 'deleted'], true);
    if (!$hidden) continue;
    $db['withdrawals'][$i]['adminHidden'] = false;
    $db['withdrawals'][$i]['playerHidden'] = false;
    if (in_array($st, ['silenced', 'silent', 'hidden', 'deleted'], true)) {
      $db['withdrawals'][$i]['status'] = 'pending';
      if (function_exists('orolado_wd_audit')) orolado_wd_audit((string) ($w['id'] ?? ''), $st, 'pending', 'réparation automatique (retraits masqués rendus visibles, une seule fois)', ['amount' => (float) ($w['amount'] ?? 0)]);
    }
    $n++;
  }
  if ($n > 0) {
    save_db(orolado_data_file(), $db);
    $hdrs = function_exists('supabase_admin_headers') ? supabase_admin_headers() : null;
    if ($hdrs) {
      admin_sb_req('/rest/v1/withdrawals?status=eq.silenced', [], 'PATCH', json_encode(['status' => 'pending']));
      admin_sb_req('/rest/v1/withdrawals?status=eq.silent', [], 'PATCH', json_encode(['status' => 'pending']));
      admin_sb_req('/rest/v1/withdrawals?status=eq.hidden', [], 'PATCH', json_encode(['status' => 'pending']));
    }
  }
  @file_put_contents($marker, json_encode(['at' => date('c'), 'restored' => $n]));
  admin_bust_cache();
}

/**
 * 2026-11-23 — état des sources des retraits pour la DERNIÈRE liste calculée (bandeau d'avertissement de l'admin) :
 * ok = tout a répondu ; sinon « errors » dit quoi (base Supabase injoignable, registre du serveur illisible…).
 */
function admin_wd_health(): array {
  if (!isset($GLOBALS['ADMIN_WD_HEALTH'])) admin_withdrawals();
  return (array) ($GLOBALS['ADMIN_WD_HEALTH'] ?? ['ok' => true, 'errors' => []]);
}

function admin_wd_build_health(array $failsBefore): array {
  $errors = [];
  $warn = [];
  $js = admin_json_state();
  if (empty($js['exists']) || empty($js['readable']) || empty($js['jsonOk'])) {
    $errors[] = 'Le registre des retraits du serveur (' . (string) ($js['file'] ?? 'orolado.json') . ') est illisible : la liste peut être VIDE ou fausse. Ne vous fiez pas à « 0 ». Détail : ' . (string) ($js['line'] ?? '');
  } else if (($js['picked'] ?? '') !== '' && ($js['picked'] ?? '') !== ($js['file'] ?? '')) {
    $errors[] = 'Registre principal illisible : copie de secours « ' . (string) $js['picked'] . ' » affichée (peut être ANCIENNE). Ne validez rien avant que le registre principal revienne.';
  }
  $fails = (array) ($GLOBALS['ADMIN_SB_FAIL'] ?? []);
  $newFails = [];
  foreach ($fails as $t => $f) if (!isset($failsBefore[$t]) || $failsBefore[$t] !== $f) $newFails[$t] = $f;
  foreach ($newFails as $t => $f) {
    $what = ['withdrawals' => 'retraits', 'transactions' => 'opérations', 'profiles' => 'joueurs'][$t] ?? $t;
    $warn[] = 'Base Supabase : la table « ' . $what . ' » n’a pas répondu' . (!empty($f['partial']) ? ' en entier (liste partielle)' : '') . ' (code ' . (int) ($f['code'] ?? 0) . ').';
  }
  if ($warn) $warn[] = 'Les retraits du registre du serveur restent TOUS affichés (ils ne dépendent pas de Supabase) ; seuls les noms / e-mails ou des lignes « hors site » peuvent manquer.';
  return ['ok' => $errors === [] && $warn === [], 'errors' => $errors, 'warnings' => $warn, 'at' => date('c')];
}

function admin_withdrawals(): array {
  admin_restore_hidden_wds_once();
  $cached = admin_cache_get('wd_epoch3', 15);
  if (is_array($cached) && isset($cached['list']) && is_array($cached['list'])) {
    $GLOBALS['ADMIN_WD_HEALTH'] = (array) ($cached['health'] ?? ['ok' => true, 'errors' => [], 'warnings' => []]);
    return $cached['list'];
  }
  $failsBefore = (array) ($GLOBALS['ADMIN_SB_FAIL'] ?? []);
  $byId = [];
  $byFp = [];
  $localIds = [];
  $synth = static fn(string $x): bool => (bool) preg_match('/^(walk_|utx_|gtx_|stx_|withdrawals_|payouts_|retraits_|withdrawal_requests_)/', $x);
  $put = static function (array $row) use (&$byId, &$byFp, &$localIds, $synth): void {
    $id = admin_fill((string) ($row['id'] ?? ''));
    if ($id === '') return;
    $fp = admin_wd_fingerprint($row);
    if (isset($byId[$id])) {
      admin_wd_merge_into($byId[$id], $row);
      return;
    }
    if ($fp !== '' && isset($byFp[$fp]) && isset($byId[$byFp[$fp]])) {
      $existId = $byFp[$fp];
      if (!$synth($id) && !$synth($existId)) {
        $byId[$id] = $row;
        return;
      }
      admin_wd_merge_into($byId[$existId], $row);
      $preferNew = $synth($existId) && !$synth($id);
      if ($preferNew) {
        admin_wd_merge_into($row, $byId[$existId]);
        unset($byId[$existId]);
        $byId[$id] = $row;
        $byFp[$fp] = $id;
        if (isset($localIds[$existId])) $localIds[$id] = true;
      }
      return;
    }
    $byId[$id] = $row;
    if ($fp !== '') $byFp[$fp] = $id;
  };

  // Un retrait est enregistré dans le fichier sous l'identifiant LOCAL du joueur (ex. « ub3c… »),
  // alors que l'admin range les joueurs par identifiant Supabase : sans cette conversion, le retrait
  // était filtré et n'apparaissait nulle part (ni onglet Retraits, ni fiche du joueur).
  $wdLocalDb = admin_local_db();
  $wdSbOf = static function (string $uid) use ($wdLocalDb): string {
    if ($uid === '' || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $uid)) return $uid;
    $sb = (string) ($wdLocalDb['users'][$uid]['sbId'] ?? '');
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $sb)) return $sb;
    if (function_exists('orolado_balance_uuid')) { $sb = (string) orolado_balance_uuid($wdLocalDb, $uid); if ($sb !== '') return $sb; }
    return $uid;
  };
  // Le registre d'abord, puis les traces : à identifiant égal, c'est la ligne du registre qui est gardée.
  $localRows = admin_collect_local_wds($wdLocalDb);
  usort($localRows, static fn($a, $b) => (($a['_src'] ?? '') === 'reg' ? 0 : 1) <=> (($b['_src'] ?? '') === 'reg' ? 0 : 1));
  foreach ($localRows as $w) {
    $w['_luid'] = (string) ($w['userId'] ?? '');
    $sbUid = (string) ($w['sbUserId'] ?? '');
    if ($sbUid === '') $sbUid = $wdSbOf((string) ($w['userId'] ?? ''));
    if ($sbUid !== '') $w['userId'] = $sbUid;
    $put($w);
    $localIds[admin_fill((string) ($w['id'] ?? ''))] = true;
  }

  // 2026-11-23 : une réponse Supabase en panne n'est plus gardée 20 s en cache (avant : liste vide / partielle gardée).
  $sbCached = admin_cache_get('wd_sb2', 20);
  if (!is_array($sbCached)) {
    $f0 = admin_sb_fail_count();
    $sbCached = admin_sb_all(
      'withdrawals',
      'id,user_id,amount,status,operator,phone,reference,destination,created_at',
      'created_at.desc',
      1000
    );
    if (!is_array($sbCached)) $sbCached = [];
    if (admin_sb_fail_count() === $f0) admin_cache_set('wd_sb2', $sbCached);
  }
  foreach ($sbCached as $w) {
    if (!is_array($w)) continue;
    $n = admin_wd_norm($w);
    $n['_src'] = 'sb';
    $put($n);
  }

  foreach (admin_sb_withdraw_txs() as $tx) {
    if (!is_array($tx)) continue;
    if (!isset($tx['status']) || $tx['status'] === '') $tx['status'] = 'pending';
    $n = admin_wd_norm($tx, (string) ($tx['id'] ?? ''));
    $n['_src'] = 'stx';
    $put($n);
  }

  // 2026-11-23 : une TRACE locale (journal joueur, autre liste) qui n'a pas trouvé son retrait du registre au même
  // 90 s près (horloges différentes : téléphone / serveur) devenait un 2e retrait « en attente » fantôme — que l'admin
  // validait par erreur (payé deux fois). Elle est rattachée au retrait du registre du même joueur, même montant, ±24 h.
  $regByKey = [];
  foreach ($byId as $id => $w) {
    if (($w['_src'] ?? '') !== 'reg') continue;
    $regByKey[(string) ($w['userId'] ?? '') . '|' . number_format((float) ($w['amount'] ?? 0), 2, '.', '')][] = $id;
  }
  foreach ($byId as $id => $w) {
    if (($w['_src'] ?? '') !== 'log') continue;
    $k = (string) ($w['userId'] ?? '') . '|' . number_format((float) ($w['amount'] ?? 0), 2, '.', '');
    $t = admin_ts((string) ($w['createdAt'] ?? '')) ?: 0;
    $match = '';
    foreach ($regByKey[$k] ?? [] as $rid) {
      $rt = admin_ts((string) ($byId[$rid]['createdAt'] ?? '')) ?: 0;
      if ($t > 0 && $rt > 0 && abs($rt - $t) <= 86400) { $match = $rid; break; }
    }
    if ($match !== '') {
      admin_wd_merge_into($byId[$match], $w);
      unset($byId[$id]);
      continue;
    }
    $byId[$id]['_logOnly'] = true; // gardé (jamais caché en silence), mais signalé : pas dans le registre des retraits
  }

  // SÉCURITÉ : un vrai retrait est TOUJOURS enregistré par le serveur (fichier) au moment où il
  // débite la caisse. Une ligne qui n'existe que dans Supabase (écrite depuis un téléphone) n'a
  // débité personne : elle est marquée « hors site » et ne peut pas être validée.
  foreach ($byId as $id => $w) {
    if (isset($localIds[$id]) || !admin_wd_is_open($w)) continue;
    $byId[$id]['offsite'] = true;
  }
  $list = array_values($byId);
  usort($list, static function ($a, $b) {
    return strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? ''));
  });
  $keepIds = admin_stat_visible_user_ids();
  // 2026-11-23 (cause n° 1 des retraits « qui disparaissent ») : un retrait n'était gardé que si son joueur figurait dans
  // la liste des joueurs. Supabase lent / en panne (liste des joueurs incomplète, gardée 40 s en cache), un joueur sous
  // un autre identifiant, ou deux comptes avec le même e-mail (un seul gardé) → le retrait EN ATTENTE sortait de
  // « Retraits en cours » (0), puis revenait quand la base répondait. Maintenant, un retrait du registre du serveur est
  // TOUJOURS gardé ; seuls les comptes de la maison (admin) restent hors des chiffres.
  $list = array_values(array_filter($list, static function ($w) use ($keepIds, $localIds) {
    $uid = (string) ($w['userId'] ?? '');
    if ($uid !== '' && isset($keepIds[$uid])) return true;
    if (!isset($localIds[(string) ($w['id'] ?? '')])) return false;
    $luid = (string) ($w['_luid'] ?? '');
    if ($uid !== '' && admin_is_house_account($uid)) return false;
    if ($luid !== '' && $luid !== $uid && admin_is_house_account($luid)) return false;
    return true;
  }));
  $health = admin_wd_build_health($failsBefore);
  $GLOBALS['ADMIN_WD_HEALTH'] = $health;
  // Liste calculée pendant une panne : gardée 15 s comme avant, mais AVEC son avertissement (le bandeau reste affiché).
  admin_cache_set('wd_epoch3', ['list' => $list, 'health' => $health]);
  return $list;
}

function admin_deposits(): array {
  $cached = admin_cache_get('deposits_epoch4', 20);
  if (is_array($cached)) return $cached;
  // 2026-11-23 (propriétaire : « des milliers de dépôts échoués, inutiles, rendent l'admin lourd ») : les dépôts JAMAIS payés
  // (échoués, annulés, restés en attente) de plus de ADMIN_DEP_KEEP_FAIL_D jours ne sont plus chargés. Rien n'est effacé
  // dans la base ; les dépôts payés restent tous.
  $cut = gmdate('Y-m-d\TH:i:s\Z', time() - ADMIN_DEP_KEEP_FAIL_D * 86400);
  $junk = [];
  foreach (array_merge(ADMIN_DEP_FAILED_ST, ADMIN_DEP_PENDING_ST) as $st) { $junk[] = $st; $junk[] = strtolower($st); }
  $sb = admin_sb_all(
    'deposits',
    'id,user_id,amount,status,operator,reference,created_at,completed_at,alias_email',
    'created_at.desc',
    1000,
    'or=' . rawurlencode('(created_at.gte.' . $cut . ',status.not.in.(' . implode(',', $junk) . '))')
  );
  if (isset($GLOBALS['ADMIN_SB_FAIL']['deposits']) && !$sb) { // filtre refusé ? on relit comme avant (jamais une liste vide par erreur)
    unset($GLOBALS['ADMIN_SB_FAIL']['deposits']);
    $sb = admin_sb_all('deposits', 'id,user_id,amount,status,operator,reference,created_at,completed_at,alias_email', 'created_at.desc', 1000);
  }
  $cutTs = time() - ADMIN_DEP_KEEP_FAIL_D * 86400;
  $byId = [];
  foreach ($sb as $d) {
    $id = (string) ($d['id'] ?? $d['reference'] ?? '');
    if ($id === '') continue;
    $byId[$id] = [
      'id' => $id,
      'userId' => (string) ($d['user_id'] ?? ''),
      'amount' => (float) ($d['amount'] ?? 0),
      'status' => strtoupper((string) ($d['status'] ?? 'PENDING')),
      'operator' => (string) ($d['operator'] ?? ''),
      'createdAt' => (string) ($d['completed_at'] ?? $d['created_at'] ?? ''),
      'createdRaw' => (string) ($d['created_at'] ?? ''),
    ];
  }
  $local = admin_local_db();
  foreach (($local['deposits'] ?? []) as $d) {
    if (!is_array($d)) continue;
    if ((string) ($d['kind'] ?? '') === 'static') continue; // v3626 : ancre d'adresse permanente (0 $), pas un dépôt
    $id = (string) ($d['id'] ?? $d['ref'] ?? '');
    if ($id === '') continue;
    $row = [
      'id' => $id,
      'userId' => (string) ($d['userId'] ?? $d['user_id'] ?? ''),
      'amount' => (float) ($d['amount'] ?? 0),
      'status' => strtoupper((string) ($d['status'] ?? 'PENDING')),
      'operator' => (string) ($d['operator'] ?? ''),
      'createdAt' => (string) ($d['paidAt'] ?? $d['createdAt'] ?? $d['at'] ?? ''),
      'createdRaw' => (string) ($d['createdAt'] ?? $d['at'] ?? ''),
      'motif' => (string) ($d['motif'] ?? $d['note'] ?? ''),
    ];
    // 2027-01-02 (propriétaire) : de quoi afficher le VRAI moyen de paiement (Wave, Orange, MTN, USDT TRC-20…)
    $pay = [];
    foreach (['method', 'network', 'coin', 'payCurrency', 'payNet', 'customerPhone', 'payment_method'] as $k) { $v = trim((string) ($d[$k] ?? '')); if ($v !== '') $pay[$k] = $v; }
    $row += $pay;
    if (!isset($byId[$id]) && admin_dep_is_abandoned($row) && !admin_dep_is_paid($row)) {
      $ts = admin_ts($row['createdRaw'] !== '' ? $row['createdRaw'] : $row['createdAt']) ?: 0;
      if ($ts > 0 && $ts < $cutTs) continue; // vieux dépôt jamais payé : plus affiché (voir plus haut)
    }
    if (!isset($byId[$id])) {
      $byId[$id] = $row;
    } else {
      $byId[$id] += $pay;
      if ($row['motif'] !== '') $byId[$id]['motif'] = $row['motif'];
      $cur = $byId[$id];
      $rowPaid = admin_dep_is_paid($row);
      $curPaid = admin_dep_is_paid($cur);
      if ($rowPaid && !$curPaid) {
        $byId[$id] = $row;
      } else if ($rowPaid || !$curPaid) {
        if ((float) ($row['amount'] ?? 0) > (float) ($cur['amount'] ?? 0)) $byId[$id]['amount'] = (float) $row['amount'];
        if ((string) ($row['userId'] ?? '') !== '' && (string) ($cur['userId'] ?? '') === '') $byId[$id]['userId'] = $row['userId'];
        $rowAt = (string) ($row['createdAt'] ?? '');
        $curAt = (string) ($cur['createdAt'] ?? '');
        if ($rowAt !== '' && strcmp($rowAt, $curAt) > 0) $byId[$id]['createdAt'] = $rowAt;
      }
    }
  }
  $list = array_values($byId);
  // 2026-11-26 (propriétaire : « les dépôts d'aujourd'hui se mélangent à ceux d'hier ») : tri par la VRAIE heure (avant : comparaison
  // de textes, fausse entre « …Z », « +00:00 » et « +05:45 » → un dépôt d'hier pouvait passer devant un dépôt du jour).
  usort($list, static function ($a, $b) {
    $ta = admin_ts((string) ($a['createdAt'] ?? '')) ?: 0; $tb = admin_ts((string) ($b['createdAt'] ?? '')) ?: 0;
    if ($ta !== $tb) return $tb <=> $ta;
    return strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? ''));
  });
  $keepIds = admin_stat_visible_user_ids();
  $list = array_values(array_filter($list, static function ($d) use ($keepIds) {
    $id = (string) ($d['id'] ?? '');
    if (admin_stat_keep_deposit_id($id)) return true;
    $uid = (string) ($d['userId'] ?? '');
    return $uid !== '' && isset($keepIds[$uid]);
  }));
  admin_cache_set('deposits_epoch4', $list);
  return $list;
}

/** Nombre de jours de trades chargés pour les statistiques du tableau (au-delà : trop lourd). */
const ADMIN_ORDERS_DAYS = 30;

function admin_local_order_row(array $o): array {
  $at = $o['createdAt'] ?? $o['at'] ?? '';
  if (is_numeric($at)) $at = date('c', (int) $at);
  return [
    'id' => (string) ($o['id'] ?? ''),
    'user_id' => (string) ($o['userId'] ?? $o['user_id'] ?? ''),
    'asset_id' => (string) ($o['assetId'] ?? $o['asset_id'] ?? ''),
    'side' => (string) ($o['side'] ?? ''),
    'stake' => (float) ($o['stake'] ?? 0),
    'duration' => (int) ($o['duration'] ?? 0),
    'mode' => (string) ($o['mode'] ?? 'demo'),
    'won' => $o['won'] ?? null,
    'net' => (float) ($o['net'] ?? 0),
    'status' => (string) ($o['status'] ?? ''),
    'payout' => (float) ($o['payout'] ?? $o['payoutMult'] ?? 0),
    'created_at' => (string) $at,
    'expiryAt' => $o['expiryAt'] ?? $o['expiry_at'] ?? null,
  ];
}

/**
 * Trades RÉELS des 30 derniers jours (avant : jusqu'à 20 000 trades de tous les temps,
 * rechargés toutes les 25 s — lent, et les statistiques devenaient fausses au-delà).
 */
function admin_orders(): array {
  $cached = admin_cache_get('orders_epoch3', 25);
  if (is_array($cached)) return $cached;
  $since = gmdate('Y-m-d\TH:i:s\Z', time() - ADMIN_ORDERS_DAYS * 86400);
  $filter = 'mode=eq.real&created_at=gte.' . rawurlencode($since);
  $rows = admin_sb_all('orders', 'id,user_id,asset_id,side,stake,duration,mode,won,net,status,payout,created_at', 'created_at.desc', 1000, $filter);
  $local = admin_local_db();
  $byId = [];
  foreach ($rows as $o) {
    $id = (string) ($o['id'] ?? '');
    if ($id === '') continue;
    $byId[$id] = $o;
  }
  $cut = time() - ADMIN_ORDERS_DAYS * 86400;
  // Ordres du fichier + ordres réglés rangés hors du fichier (même liste qu'avant le rangement).
  foreach (orolado_orders_recent($local, null, 'real') as $o) {
    if (!is_array($o)) continue;
    $row = admin_local_order_row($o);
    if ($row['id'] === '' || isset($byId[$row['id']]) || $row['mode'] !== 'real') continue;
    $t = strtotime($row['created_at']) ?: time();
    if ($t < $cut) continue;
    $byId[$row['id']] = $row;
  }
  $list = array_values($byId);
  $keepIds = admin_stat_visible_user_ids();
  $list = array_values(array_filter($list, static function ($o) use ($keepIds) {
    $uid = (string) ($o['user_id'] ?? $o['userId'] ?? '');
    return $uid !== '' && isset($keepIds[$uid]);
  }));
  admin_cache_set('orders_epoch3', $list);
  return $list;
}

/**
 * v2955 — Gains nets en ARGENT RÉEL aux Jeux (journal des parties) et aux Paris (coupons), pour le contrôle
 * « solde plus élevé que dépôts + bonus + gains ». Lecture seule : rien ne touche à l'argent.
 */
function admin_play_net(string $uid, string $email = ''): float {
  $x = admin_play_summary($uid, $email);
  return round(($x['cs']['out'] - $x['cs']['in']) + ($x['sp']['out'] - $x['sp']['in']), 2);
}

/**
 * 2026-10-23 (propriétaire : « un retrait de 68 $ sans aucun trade, je ne vois pas à quoi il a joué ») — activité en ARGENT RÉEL
 * d'un joueur hors trades : Jeux (parties) et Paris / Predict (coupons réglés ; les coupons ouverts comptent dans « open »).
 * cs / sp = ['n' => nombre, 'in' => misé, 'out' => payé] ; sp['open'] = coupons pas encore réglés.
 */
function admin_play_summary(string $uid, string $email = ''): array {
  $out = ['cs' => ['n' => 0, 'in' => 0.0, 'out' => 0.0], 'sp' => ['n' => 0, 'in' => 0.0, 'out' => 0.0, 'open' => 0, 'won' => 0, 'live' => 0]];
  if ($uid === '' || !is_file(__DIR__ . '/admin_games_lib.php') || !is_file(__DIR__ . '/sports_lib.php')) return $out;
  try {
    require_once __DIR__ . '/admin_games_lib.php';
    $g = admin_gm_player($uid, $email, 'real', 0, 1);
    $out['cs'] = ['n' => (int) ($g['tot']['n'] ?? 0), 'in' => (float) ($g['tot']['in'] ?? 0), 'out' => (float) ($g['tot']['out'] ?? 0)];
    static $bets = null;
    if ($bets === null) {
      require_once __DIR__ . '/sports_lib.php';
      $bets = (array) (sp_with('bets.json', static fn(array &$s) => $s['b'] ?? []) ?: []);
    }
    $ids = array_flip(admin_gm_player_ids($uid, $email));
    $sb = (string) ((admin_local_db()['users'][$uid]['sbId'] ?? '') ?: '');
    if ($sb !== '') $ids[$sb] = 1;
    foreach ($bets as $b) {
      if (!is_array($b) || ($b['mode'] ?? '') !== 'real' || !isset($ids[(string) ($b['uid'] ?? '')])) continue;
      $st = (string) ($b['status'] ?? '');
      if ($st === 'pend') continue; // réservé, pas encore payé
      $out['sp']['n']++; $out['sp']['in'] += (float) ($b['stake'] ?? 0);
      if (!empty($b['live'])) $out['sp']['live']++;
      if ($st === 'open') { $out['sp']['open']++; continue; }
      $w = (float) ($b['win'] ?? 0); $out['sp']['out'] += $w;
      if ($st === 'won') $out['sp']['won']++;
    }
  } catch (\Throwable $e) {
    error_log('OROLADO admin_play_summary: ' . $e->getMessage());
  }
  foreach (['cs', 'sp'] as $k) { $out[$k]['in'] = round($out[$k]['in'], 2); $out[$k]['out'] = round($out[$k]['out'], 2); }
  return $out;
}

/** Tous les trades réels d'UN joueur (fiche joueur, contrôle anti-fraude). */
function admin_orders_for_user(string $uid): array {
  if ($uid === '') return [];
  static $memo = [];
  if (isset($memo[$uid])) return $memo[$uid];
  $byId = [];
  if (admin_is_uuid_str($uid)) {
    $rows = admin_sb_all('orders', 'id,user_id,asset_id,side,stake,duration,mode,won,net,status,payout,created_at', 'created_at.desc', 1000,
      'user_id=eq.' . rawurlencode($uid) . '&mode=eq.real');
    foreach ($rows as $o) {
      $id = (string) ($o['id'] ?? '');
      if ($id !== '') $byId[$id] = $o;
    }
  }
  foreach (orolado_orders_recent(admin_local_db(), [$uid], 'real') as $o) {
    if (!is_array($o)) continue;
    $row = admin_local_order_row($o);
    if ($row['id'] === '' || isset($byId[$row['id']]) || $row['mode'] !== 'real' || $row['user_id'] !== $uid) continue;
    $byId[$row['id']] = $row;
  }
  $list = array_values($byId);
  usort($list, static fn($a, $b) => strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')));
  return $memo[$uid] = $list;
}

function admin_is_uuid_str(string $id): bool {
  return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id);
}

function admin_match_q(array $row, string $q): bool {
  $q = strtolower(trim($q));
  if ($q === '') return true;
  $blob = strtolower(implode(' ', [
    (string) ($row['id'] ?? ''),
    (string) ($row['userId'] ?? $row['user_id'] ?? ''),
    (string) ($row['email'] ?? ''),
    (string) ($row['phone'] ?? ''),
    (string) ($row['name'] ?? $row['display_name'] ?? ''),
    (string) ($row['publicId'] ?? ''),
    (string) ($row['seq'] ?? ''),
    'oro-' . (string) ($row['seq'] ?? ''),
  ]));
  return str_contains($blob, $q);
}

function admin_enrich_user_row(array $p, array $vaults): array {
  $id = (string) ($p['id'] ?? '');
  $v = $vaults[$id] ?? ['real' => 0, 'demo' => 0];
  $p['real'] = (float) ($v['real'] ?? 0);
  $p['demo'] = (float) ($v['demo'] ?? 0);
  return $p;
}

function admin_online_count(): int {
  $cut = time() - 90;
  $nProf = 0;
  foreach (admin_stat_people(admin_profiles()) as $p) { // 2026-10-22 : l'admin connecté n'est pas un joueur en ligne
    $t = admin_ts((string) ($p['lastSeen'] ?? '')) ?: 0;
    if ($t >= $cut) $nProf++;
  }
  return $nProf;
}

function admin_otp_rows(): array {
  $out = [];
  $local = admin_local_db();
  foreach (($local['pendingRegistrations'] ?? []) as $email => $row) {
    if (!is_array($row)) continue;
    $out[] = [
      'at' => (string) ($row['createdAt'] ?? $row['lastSentAt'] ?? ''),
      'email' => (string) ($row['email'] ?? $email),
      'type' => 'OTP inscription',
      'status' => 'en attente',
    ];
  }
  $log = admin_cache_file('otp_mail.log');
  if (is_file($log)) {
    $lines = @file($log, FILE_IGNORE_NEW_LINES) ?: [];
    foreach (array_slice($lines, -200) as $line) {
      $j = json_decode((string) $line, true);
      if (!is_array($j)) continue;
      $out[] = [
        'at' => (string) ($j['ts'] ?? $j['at'] ?? ''),
        'email' => (string) ($j['email'] ?? ''),
        'type' => (string) ($j['type'] ?? 'mail'),
        'status' => (string) ($j['status'] ?? ''),
      ];
    }
  }
  usort($out, static function ($a, $b) {
    return strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
  });
  return $out;
}

function admin_collect_alerts(): array {
  $rows = [];
  $file = admin_alerts_file();
  if (is_file($file)) {
    $j = json_decode((string) file_get_contents($file), true);
    if (is_array($j)) $rows = $j;
  }

  $ping = admin_sb_req('/rest/v1/profiles?select=id&limit=1', ['Range: 0-0']);
  if (empty($ping['ok'])) {
    admin_alert_push('Base de données', 'La base joueurs (Supabase) ne répond pas. Vérifiez la connexion internet / l’hébergeur.', 'error');
  }

  $mfile = function_exists('maketou_log_file') ? maketou_log_file() : '';
  if ($mfile !== '' && is_file($mfile)) {
    $lines = @file($mfile, FILE_IGNORE_NEW_LINES) ?: [];
    foreach (array_slice($lines, -120) as $line) {
      $j = json_decode((string) $line, true);
      if (!is_array($j)) continue;
      $ev = strtolower((string) ($j['event'] ?? ''));
      $reason = strtolower((string) ($j['reason'] ?? $j['result'] ?? $j['error'] ?? ''));
      $blob = $ev . ' ' . $reason . ' ' . strtolower((string) ($j['status'] ?? ''));
      if (str_contains($blob, 'fail') || str_contains($blob, 'error') || str_contains($blob, 'unreachable')
        || str_contains($blob, 'invalid') || str_contains($blob, 'mismatch') || str_contains($blob, 'échou')) {
        $msg = 'Un paiement n’a pas pu être confirmé automatiquement.';
        if (str_contains($blob, 'mail') || str_contains($blob, 'otp')) $msg = 'L’envoi d’un e-mail / code de vérification a échoué.';
        if (str_contains($blob, 'webhook')) $msg = 'Le retour de paiement (webhook) a été refusé ou incomplet.';
        $svc = str_contains($blob, 'mail') ? 'Mail' : (str_contains($blob, 'webhook') ? 'Webhook' : 'Paiement');
        admin_alert_push($svc, $msg . ' (' . date('H:i', admin_ts((string) ($j['ts'] ?? 'now')) ?: time()) . ')', 'error');
      }
    }
  }

  if (is_file($file)) {
    $j = json_decode((string) file_get_contents($file), true);
    if (is_array($j)) $rows = $j;
  }
  $cut = time() - 7 * 86400;
  $fresh = [];
  foreach ($rows as $r) {
    $t = admin_ts((string) ($r['at'] ?? ''));
    if ($t && $t >= $cut) $fresh[] = $r;
  }
  return $fresh;
}

function admin_asset_name(string $id): string {
  // v2654 : noms ACTUELS des marchés (js/config.js) ; avant, la liste était ancienne et l'admin affichait
  // « HORIZON50 », « CRASH300 »… ou d'anciens noms. Les anciens identifiants courts pointent vers le même marché.
  $map = [
    'v100' => 'VOLATILITY', 'stable' => 'COBRA', 'apex500' => 'BAAL', 'horizon50' => 'ORO 999',
    'crash300' => 'AZAZEL', 'goldtrend' => 'OROF', 'boomspike' => 'VALAC', 'nexusprime' => 'ASMODUS',
    'v75' => 'ZUL', 'titanpulse' => 'APOCALYPSE',
    'apex' => 'BAAL', 'horizon' => 'ORO 999', 'crash' => 'AZAZEL', 'gold' => 'OROF', 'boom' => 'VALAC',
    'nexus' => 'ASMODUS', 'titan' => 'APOCALYPSE',
  ];
  $k = strtolower(trim($id));
  if (isset($map[$k])) return $map[$k];
  // 2026-10 : marchés ajoutés (indices.json) : LUCIFER, ODIN, ANUBIS…
  if (function_exists('orolado_feed_asset_name')) {
    $n = orolado_feed_asset_name($k);
    if ($n !== '') return $n;
  }
  return strtoupper($id !== '' ? $id : '—');
}

function admin_bust_cache(): void {
  foreach (['profiles', 'profiles2', 'profiles3', 'profiles_mask1', 'profiles_live1', 'profiles_epoch2', 'vaults', 'withdrawals', 'deposits', 'deposits_mask1', 'deposits_live1', 'deposits_epoch2', 'deposits_epoch4', 'rid_map1', 'orders', 'orders_mask1', 'orders_live1', 'orders_epoch2', 'orders_epoch3', 'bonus_by_user', 'suspects', 'auth_users', 'inscrits_n', 'inscrits_n3', 'inscrits_n_mask1', 'inscrits_n_live1', 'inscrits_n_epoch2', 'inscrits_n_epoch3', 'auth_n', 'wd_sb', 'wd_tx', 'wd_sb2', 'wd_tx2', 'wd_merged', 'wd_mask1', 'wd_live1', 'wd_epoch2', 'wd_epoch3', 'badges', 'badges_mask1', 'badges_live1', 'badges_epoch2', 'badges_epoch3', 'badges_epoch4', 'badges_epoch5', 'inscrits_n_epoch4', 'board_watch2', 'aff_marks_v1', 'health', 'live_seen', 'board_watch', 'watch', 'service_probes'] as $k) {
    $f = admin_cache_file('admin_cache_' . $k . '.json');
    if (is_file($f)) @unlink($f);
  }
  $dir = rtrim(orolado_data_dir(), '/\\');
  foreach (glob($dir . DIRECTORY_SEPARATOR . 'admin_cache_list*.json') ?: [] as $f) {
    @unlink($f);
  }
}

function admin_is_protected_account(array $u, string $id = ''): bool {
  if ($id === 'admin_master' || (string) ($u['id'] ?? '') === 'admin_master') return true;
  if (function_exists('orolado_is_admin_user') && orolado_is_admin_user($u)) return true;
  $email = strtolower(trim((string) ($u['email'] ?? $u['originalEmail'] ?? '')));
  return $email !== '' && function_exists('orolado_is_reserved_admin_email') && orolado_is_reserved_admin_email($email);
}

/**
 * 2026-10-22 (propriétaire : « mes propres comptes ne doivent apparaître dans AUCUN chiffre ») — UN SEUL contrôle pour
 * toutes les statistiques du tableau : compte admin_master, rôle admin, e-mails admin (orolado_admin_emails, réservés,
 * admin@6diablo.com), le compte de la session admin, et les fiches liées à un compte admin (sbId / même id).
 * Chiffres seulement : l'admin voit et gère toujours son compte (recherche, fiche, recharge).
 */
function admin_is_house_account(string $uid, array $row = []): bool {
  if (function_exists('orolado_is_house_account') && orolado_is_house_account($uid, $row)) return true;
  if ($row && admin_is_protected_account($row, $uid)) return true;
  if ($uid !== '' && isset($_SESSION['admin_uid']) && $uid === (string) $_SESSION['admin_uid']) return true;
  return $uid !== '' && isset(admin_house_ids()[$uid]);
}

/** Ids (fichier local + compte de la base lié) de tous les comptes de la maison. Même durée de vie que admin_local_db(). */
function admin_house_ids(): array {
  static $memo = null, $key = null;
  $users = admin_local_db()['users'] ?? [];
  $k = is_countable($users) ? count($users) : -1;
  if ($memo !== null && $key === $k) return $memo;
  $ids = ['admin_master' => true];
  if (isset($_SESSION['admin_uid']) && (string) $_SESSION['admin_uid'] !== '') $ids[(string) $_SESSION['admin_uid']] = true;
  foreach ((is_iterable($users) ? $users : []) as $id => $u) {
    if (!is_array($u)) continue;
    $lid = (string) ($u['id'] ?? $id);
    $isHouse = (function_exists('orolado_is_house_account') && orolado_is_house_account($lid, $u)) || admin_is_protected_account($u, $lid);
    if (!$isHouse) continue;
    $ids[(string) $id] = true;
    $ids[$lid] = true;
    $sb = (string) ($u['sbId'] ?? '');
    if ($sb !== '') $ids[$sb] = true;
  }
  unset($ids['']);
  $key = $k;
  return $memo = $ids;
}

/** Filtre « compte de la maison ? » par identifiant seul (paris, parties…), pour les modules hors admin. */
function admin_house_skip(): callable {
  $local = admin_local_db()['users'] ?? [];
  return static function (string $uid) use ($local): bool {
    if ($uid === '') return false;
    $row = $local[$uid] ?? null;
    return admin_is_house_account($uid, is_array($row) ? $row : []);
  };
}

/**
 * 2026-10-22 (propriétaire) — statistiques du casino SANS les comptes admin. data/casino/stats.json contient encore les
 * anciennes parties des comptes admin : on retire leur part jeu par jeu (« Depuis le début » et « Aujourd'hui », jour UTC
 * comme stats.json), lue dans leur journal des parties (casino_round_user_file, jamais réécrit ; argent réel seulement)
 * et, pour les Paris (jeu « sports »), dans leurs coupons réglés. Seulement ce qui date d'avant « hsFrom » (moment où
 * casino_stat() a cessé de les compter) : jamais retiré deux fois. Lecture seule : rien ne change pour les joueurs.
 * Retour : [all, today] au même format que stats.json.
 */
function admin_cs_stats_clean(array $st, string $day = ''): array {
  $day = $day !== '' ? $day : gmdate('Y-m-d');
  $all = is_array($st['all'] ?? null) ? $st['all'] : [];
  $today = is_array($st[$day] ?? null) ? $st[$day] : [];
  $from = (float) ($st['hsFrom'] ?? 0); // 0 : aucun compte admin écarté encore → toutes leurs parties sont dans stats.json
  $sub = static function (array &$b, string $g, float $s, float $w): void {
    if (!isset($b['real'][$g]) || !is_array($b['real'][$g])) return;
    $r = &$b['real'][$g];
    $r['n'] = max(0, (int) ($r['n'] ?? 0) - 1);
    $r['in'] = max(0.0, round((float) ($r['in'] ?? 0) - $s, 2));
    $r['out'] = max(0.0, round((float) ($r['out'] ?? 0) - $w, 2));
    if ($r['n'] === 0) unset($b['real'][$g]);
    unset($r);
  };
  $take = static function (float $t) use ($from): bool { return $from <= 0 || $t < $from; };
  if (function_exists('casino_round_user_file')) {
    foreach (array_keys(admin_house_ids()) as $uid) {
      $f = casino_round_user_file((string) $uid);
      if (!is_file($f) || !($fh = @fopen($f, 'r'))) continue;
      while (($line = fgets($fh)) !== false) {
        $r = function_exists('admin_gm_parse') ? admin_gm_parse($line) : null;
        if ($r === null) {
          $j = json_decode(trim($line), true);
          if (!is_array($j) || !isset($j['t'], $j['g'], $j['m'])) continue;
          $r = ['t' => (float) $j['t'], 'g' => (string) $j['g'], 'm' => (string) $j['m'], 's' => (float) ($j['s'] ?? 0), 'w' => (float) ($j['w'] ?? 0)];
        }
        if ($r['m'] !== 'real' || !$take((float) $r['t'])) continue;
        $sub($all, $r['g'], (float) $r['s'], (float) $r['w']);
        if (gmdate('Y-m-d', (int) $r['t']) === $day) $sub($today, $r['g'], (float) $r['s'], (float) $r['w']);
      }
      fclose($fh);
    }
  }
  if (function_exists('sp_with')) {
    $skip = admin_house_skip();
    foreach ((array) (sp_with('bets.json', static fn(array &$s) => $s['b'] ?? []) ?: []) as $b) {
      if (!is_array($b) || ($b['mode'] ?? '') !== 'real' || !$skip((string) ($b['uid'] ?? ''))) continue;
      if (!in_array((string) ($b['status'] ?? ''), ['won', 'lost', 'void'], true)) continue;
      $done = (float) ($b['done'] ?? 0);
      if ($done <= 0 || !$take($done)) continue;
      $sub($all, 'sports', (float) ($b['stake'] ?? 0), (float) ($b['win'] ?? 0));
      if (gmdate('Y-m-d', (int) $done) === $day) $sub($today, 'sports', (float) ($b['stake'] ?? 0), (float) ($b['win'] ?? 0));
    }
  }
  return [$all, $today];
}

/** « Joueurs du casino (argent réel) » de l'admin, plus gros misés d'abord, SANS les comptes admin (maison). */
function admin_cs_players_list(int $limit = 60): array {
  if (!function_exists('casino_admin_players')) return [];
  $skip = admin_house_skip();
  $rows = array_values(array_filter(casino_admin_players(100000), static fn($r) => !$skip((string) ($r['uid'] ?? ''))));
  return array_slice($rows, 0, $limit);
}

/** Les joueurs comptés dans les chiffres (sans les comptes de la maison). */
function admin_stat_people(array $people): array {
  return array_values(array_filter($people, static fn($p) => is_array($p) && !admin_is_house_account((string) ($p['id'] ?? ''), $p)));
}

/** Comptes à conserver lors du nettoyage : admin, client 50 $, Alain Nda. */
function admin_keep_player_emails(): array {
  $keep = [];
  if (function_exists('orolado_admin_emails')) {
    foreach (orolado_admin_emails() as $em) {
      $em = strtolower(trim((string) $em));
      if ($em !== '') $keep[$em] = true;
    }
  }
  foreach ([
    'xsw93108@laoia.com',
    'alainnda98@gmail.com',
    'alainda98@gmail.com',
    'alain.nda98@gmail.com',
    'alainnda98@googlemail.com',
  ] as $em) {
    $keep[$em] = true;
  }
  return $keep;
}

function admin_keep_is_row(array $p): bool {
  if (function_exists('admin_is_protected_account') && admin_is_protected_account($p, (string) ($p['id'] ?? ''))) {
    return true;
  }
  $em = strtolower(trim((string) ($p['email'] ?? $p['originalEmail'] ?? '')));
  $fixed = admin_keep_player_emails();
  if ($em !== '' && isset($fixed[$em])) return true;
  $local = preg_replace('/[^a-z0-9]+/', '', explode('@', $em)[0] ?? '');
  if (in_array($local, ['alainnda98', 'alainda98', 'alaininda98'], true)) return true;
  $pid = strtoupper(trim((string) ($p['publicId'] ?? '')));
  if ($pid === 'ORO-705711') return true;
  $name = strtolower((string) ($p['name'] ?? $p['display_name'] ?? ''));
  if ($name !== '' && preg_match('/alain/u', $name) && preg_match('/nda|inda|india/u', $name)) return true;
  return false;
}

function admin_keep_purge_marker(): string {
  $dir = function_exists('orolado_data_dir') ? orolado_data_dir() : (__DIR__ . '/data');
  return rtrim(str_replace('\\', '/', $dir), '/') . '/keep_purge_v1.done';
}

/** Nettoyage incrémental : garde admin + 50 $ + Alain Nda. Ne touche pas aux paiements. */
function admin_keep_purge_tick(): array {
  $marker = admin_keep_purge_marker();
  if (is_file($marker)) {
    $prev = json_decode((string) @file_get_contents($marker), true);
    if (is_array($prev) && empty($prev['more']) && !empty($prev['ok'])) return $prev;
  }
  @set_time_limit(20);
  @ini_set('max_execution_time', '20');
  $t0 = microtime(true);
  $keepEmails = admin_keep_player_emails();
  $keep = ['admin_master' => true];
  $db = admin_local_db();
  foreach (($db['users'] ?? []) as $id => $u) {
    if (!is_array($u)) continue;
    $id = (string) ($u['id'] ?? $id);
    $u['id'] = $id;
    if (admin_keep_is_row($u)) {
      $keep[$id] = true;
      $em = strtolower(trim((string) ($u['email'] ?? $u['originalEmail'] ?? '')));
      if ($em !== '') $keepEmails[$em] = true;
    }
  }

  $profiles = [];
  $hdrs = function_exists('supabase_admin_headers') ? supabase_admin_headers() : null;
  if ($hdrs) {
    $profiles = admin_sb_all('profiles', 'id,email,display_name', 'created_at.asc', 1000);
  }
  $foundFifty = false;
  $foundAlain = false;
  $newestOther = null;
  $newestT = 0;
  foreach ($profiles as $p) {
    $pid = (string) ($p['id'] ?? '');
    $row = [
      'id' => $pid,
      'email' => (string) ($p['email'] ?? ''),
      'name' => (string) ($p['display_name'] ?? ''),
    ];
    $em = strtolower(trim($row['email']));
    $t = admin_ts((string) ($p['created_at'] ?? '')) ?: 0;
    $isAdmin = $em !== '' && function_exists('orolado_is_reserved_admin_email') && orolado_is_reserved_admin_email($em);
    $isFifty = $em === 'xsw93108@laoia.com' || str_contains($em, 'laoia.com');
    if (!$isAdmin && !$isFifty && $t > $newestT) {
      $newestT = $t;
      $newestOther = $row + ['created_at' => (string) ($p['created_at'] ?? '')];
    }
    if (!admin_keep_is_row($row)) continue;
    if ($pid !== '') $keep[$pid] = true;
    if ($em !== '') $keepEmails[$em] = true;
    if ($isFifty) $foundFifty = true;
    if (preg_match('/alainnda98|alainda98|alaininda98/', preg_replace('/[^a-z0-9]+/', '', explode('@', $em)[0] ?? ''))
      || (preg_match('/alain/u', $row['name']) && preg_match('/nda|inda/u', $row['name']))) {
      $foundAlain = true;
    }
  }
  if (!$foundAlain && is_array($newestOther) && $newestT > time() - 14 * 86400) {
    $nid = (string) ($newestOther['id'] ?? '');
    if ($nid !== '') $keep[$nid] = true;
    $nem = strtolower(trim((string) ($newestOther['email'] ?? '')));
    if ($nem !== '') $keepEmails[$nem] = true;
    $foundAlain = true;
  }
  if (!$foundFifty) {
    return ['ok' => false, 'reason' => 'Client 50 $ introuvable — nettoyage annulé', 'more' => false];
  }

  $keepUuid = [];
  foreach (array_keys($keep) as $id) {
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $id)) {
      $keepUuid[] = (string) $id;
    }
  }
  if ($keepUuid === []) {
    return ['ok' => false, 'reason' => 'Aucun UUID à conserver — nettoyage annulé', 'more' => false];
  }

  $wiped = 0;
  foreach (orolado_map_keys($db['users'] ?? []) as $id) {
    $id = (string) $id;
    if (isset($keep[$id])) continue;
    unset($db['users'][$id], $db['vault'][$id], $db['bans'][$id]);
    $wiped++;
  }
  foreach (['deposits', 'withdrawals', 'orders'] as $k) {
    if (!isset($db[$k]) || !is_array($db[$k])) continue;
    $db[$k] = array_values(array_filter($db[$k], static function ($row) use ($keep, $k) {
      if (!is_array($row)) return false;
      $id = (string) ($row['id'] ?? '');
      if ($k === 'deposits' && function_exists('admin_stat_keep_deposit_id') && admin_stat_keep_deposit_id($id)) return true;
      $uid = (string) ($row['userId'] ?? $row['user_id'] ?? '');
      return $uid !== '' && isset($keep[$uid]);
    }));
  }
  if (isset($db['sessions']) && orolado_is_map($db['sessions'])) {
    foreach (orolado_map_array($db['sessions']) as $tok => $s) {
      if (!isset($keep[(string) ($s['userId'] ?? '')])) unset($db['sessions'][$tok]);
    }
  }
  save_db(orolado_data_file(), $db);
  // Ordres réglés rangés hors du fichier (data/orders) : même tri que ceux du fichier.
  if (function_exists('orolado_orders_store_filter')) with_db_lock(static function () use ($keep) { orolado_orders_store_filter(static fn(string $u): bool => $u !== '' && isset($keep[$u])); return ['ok' => true, 'skip_write' => true]; });

  $sb = ['vaults' => false, 'profiles' => false, 'orders' => false, 'deposits' => false, 'withdrawals' => false, 'auth' => 0];
  $in = implode(',', $keepUuid);
  if ($hdrs) {
    admin_sb_req('/rest/v1/orders?user_id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
    $sb['orders'] = true;
    admin_sb_req('/rest/v1/withdrawals?user_id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
    $sb['withdrawals'] = true;
    admin_sb_req('/rest/v1/deposits?user_id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
    $sb['deposits'] = true;
    admin_sb_req('/rest/v1/transactions?user_id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
    admin_sb_req('/rest/v1/vaults?user_id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
    $sb['vaults'] = true;
    admin_sb_req('/rest/v1/profiles?id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
    $sb['profiles'] = true;
  }

  $remaining = 0;
  if ($hdrs && function_exists('supabase_admin_delete_auth')) {
    $auth = admin_fetch_auth_users();
    $toDelete = [];
    foreach ($auth as $a) {
      if (!is_array($a)) continue;
      $aid = (string) ($a['id'] ?? '');
      $em = strtolower(trim((string) ($a['email'] ?? '')));
      $meta = is_array($a['user_metadata'] ?? null) ? $a['user_metadata'] : [];
      $row = ['id' => $aid, 'email' => $em, 'name' => (string) ($meta['display_name'] ?? '')];
      if ($aid === '' || isset($keep[$aid])) continue;
      if (admin_keep_is_row($row)) continue;
      if ($em !== '' && isset($keepEmails[$em])) continue;
      $toDelete[] = $aid;
    }
    $remaining = count($toDelete);
    foreach ($toDelete as $aid) {
      if ((microtime(true) - $t0) > 14 || $sb['auth'] >= 10) break;
      supabase_admin_delete_auth($aid);
      $sb['auth']++;
      $remaining--;
    }
  }

  admin_bust_cache();
  $out = [
    'ok' => true,
    'kept' => count($keepUuid),
    'kept_alain' => $foundAlain,
    'wiped_json' => $wiped,
    'supabase' => $sb,
    'remaining' => $remaining,
    'more' => $remaining > 0,
    'at' => date('c'),
  ];
  @file_put_contents($marker, json_encode($out, JSON_UNESCAPED_UNICODE));
  return $out;
}

function admin_board_ack_file(): string {
  $dir = function_exists('orolado_data_dir') ? orolado_data_dir() : (__DIR__ . '/data');
  return rtrim(str_replace('\\', '/', $dir), '/') . '/admin_board_ack.json';
}

function admin_board_fp(array $issue): string {
  return md5((string) ($issue['id'] ?? '') . '|' . (string) ($issue['message'] ?? ''));
}

function admin_board_issues_raw(): array {
  return (array) (admin_swr('board_watch2', 60, static fn(): array => ['issues' => admin_board_issues_compute()])['issues'] ?? []);
}
function admin_board_issues_compute(): array {
  $issues = [];
  $push = static function (array &$issues, array $ids, string $label, string $msg): void {
    foreach ($ids as $id) {
      $issues[] = ['id' => $id, 'label' => $label, 'message' => $msg];
    }
  };
  $prof = admin_sb_req('/rest/v1/profiles?select=id&limit=1');
  if (empty($prof['ok'])) {
    $push($issues, ['signup_today', 'signup_yesterday', 'signup_date', 'signup_hour', 'signup_geo', 'signup_idrange', 'no_deposit', 'signup_closed', 'traffic'], 'Inscriptions', 'N’arrive plus à suivre les inscrits');
  }
  $dep = admin_sb_req('/rest/v1/deposits?select=id&limit=1');
  if (empty($dep['ok'])) {
    $push($issues, ['dep_today', 'dep_pending', 'dep_failed', 'dep_top', 'dep_all', 'dep_method'], 'Dépôts', 'N’arrive plus à suivre les dépôts');
  }
  $wd = admin_sb_req('/rest/v1/withdrawals?select=id&limit=1');
  if (empty($wd['ok'])) {
    $push($issues, ['wd_pending', 'wd_today', 'wd_all', 'wd_rejected', 'wd_volume', 'wd_suspect'], 'Retraits', 'N’arrive plus à suivre les retraits');
  }
  $seen = admin_sb_req('/rest/v1/profiles?select=id&last_seen=not.is.null&limit=1');
  if (empty($seen['ok'])) {
    $push($issues, ['online'], 'Joueurs en ligne', 'N’arrive plus à suivre les personnes en ligne');
  }
  $vaults = admin_sb_req('/rest/v1/vaults?select=user_id&limit=1');
  if (empty($vaults['ok'])) {
    $push($issues, ['top_balances'], 'Top Balances / Soldes', 'N’arrive plus à suivre les soldes');
  }
  $orders = admin_sb_req('/rest/v1/orders?select=id&limit=1');
  if (empty($orders['ok'])) {
    $push($issues, ['open_positions', 'top_winners', 'games', 'trade_minutes', 'payout_stats'], 'Jeux', 'N’arrive plus à suivre les parties');
  }
  // Le bouton répond, mais ne reçoit plus rien alors qu'il devrait :
  // 1) des codes d'inscription partent depuis 24 h, mais aucun nouvel inscrit n'apparaît.
  if (!empty($prof['ok'])) {
    $codes = 0;
    foreach (admin_otp_rows() as $r) {
      if (($r['type'] ?? '') !== 'OTP inscription') continue;
      $t = admin_ts((string) ($r['at'] ?? '')) ?: 0;
      if ($t >= time() - 86400 && ($r['status'] ?? '') !== 'échec') $codes++;
    }
    $newUsers = 0;
    foreach (admin_stat_people(admin_profiles()) as $p) {
      $t = admin_ts((string) ($p['createdAt'] ?? '')) ?: 0;
      if ($t >= time() - 86400) $newUsers++;
    }
    if ($codes >= 5 && $newUsers === 0) {
      $push($issues, ['signup_today'], 'Inscriptions du Jour', 'N’enregistre plus les inscrits (' . $codes . ' codes envoyés en 24 h, aucun nouveau compte)');
    }
  }
  // 2) des trades réels ont lieu en ce moment, mais personne n'apparaît « en ligne ».
  $recentTrades = 0;
  foreach (admin_orders() as $o) {
    $t = admin_ts((string) ($o['created_at'] ?? '')) ?: 0;
    if ($t >= time() - 300) $recentTrades++;
  }
  if ($recentTrades >= 3 && admin_online_count() === 0) {
    $push($issues, ['online'], 'Joueurs en Ligne', 'Ne reçoit plus le direct (' . $recentTrades . ' trades ces 5 dernières minutes, 0 joueur en ligne affiché)');
  }
  admin_cache_set('board_watch', ['issues' => $issues]);
  return $issues;
}

function admin_board_watch(): array {
  $raw = admin_board_issues_raw();
  $ack = [];
  $f = admin_board_ack_file();
  if (is_file($f)) {
    $j = json_decode((string) @file_get_contents($f), true);
    if (is_array($j) && isset($j['fps']) && is_array($j['fps'])) $ack = $j['fps'];
  }
  $open = [];
  foreach ($raw as $issue) {
    $fp = admin_board_fp($issue);
    if (isset($ack[$fp])) continue;
    $issue['fp'] = $fp;
    $open[] = $issue;
  }
  return [
    'ok' => $open === [],
    'n' => count($open),
    'issues' => $open,
  ];
}

function admin_ack_fp_ok(string $fp): string {
  $fp = strtolower(preg_replace('/[^a-f0-9]/', '', $fp));
  return strlen($fp) === 32 ? $fp : '';
}

function admin_board_ack(string $fp = ''): array {
  $fp = admin_ack_fp_ok($fp);
  if ($fp === '') return ['ok' => false, 'reason' => 'Ligne manquante'];
  if (function_exists('admin_bust_cache')) admin_bust_cache();
  $cf = function_exists('admin_cache_file') ? admin_cache_file('admin_cache_board_watch.json') : '';
  if ($cf !== '' && is_file($cf)) @unlink($cf);
  $map = [];
  $f = admin_board_ack_file();
  if (is_file($f)) {
    $j = json_decode((string) @file_get_contents($f), true);
    if (is_array($j) && isset($j['fps']) && is_array($j['fps'])) $map = $j['fps'];
  }
  $map[$fp] = true;
  @file_put_contents($f, json_encode(['at' => date('c'), 'fps' => $map], JSON_UNESCAPED_UNICODE));
  $w = admin_board_watch();
  return [
    'ok' => true,
    'n' => (int) ($w['n'] ?? 0),
    'issues' => $w['issues'] ?? [],
    'repaired' => ($w['issues'] ?? []) === [],
  ];
}

function admin_health_ack_file(): string {
  $dir = function_exists('orolado_data_dir') ? orolado_data_dir() : (__DIR__ . '/data');
  return rtrim(str_replace('\\', '/', $dir), '/') . '/admin_health_ack.json';
}

function admin_health_fp(array $r): string {
  return md5((string) ($r['service'] ?? '') . '|' . (string) ($r['message'] ?? '') . '|' . (string) ($r['level'] ?? ''));
}

function admin_health_ack_map(): array {
  $f = admin_health_ack_file();
  if (!is_file($f)) return [];
  $j = json_decode((string) @file_get_contents($f), true);
  return (is_array($j) && isset($j['fps']) && is_array($j['fps'])) ? $j['fps'] : [];
}

function admin_health_ack(string $fp = ''): array {
  $fp = admin_ack_fp_ok($fp);
  if ($fp === '') return ['ok' => false, 'reason' => 'Ligne manquante'];
  if (function_exists('admin_bust_cache')) admin_bust_cache();
  $cf = function_exists('admin_cache_file') ? admin_cache_file('admin_cache_health.json') : '';
  if ($cf !== '' && is_file($cf)) @unlink($cf);
  $map = admin_health_ack_map();
  $map[$fp] = true;
  @file_put_contents(admin_health_ack_file(), json_encode(['at' => date('c'), 'fps' => $map], JSON_UNESCAPED_UNICODE));
  return ['ok' => true];
}

function admin_health_summary(): array {
  $rows = admin_health_rows();
  $issues = [];
  $level = 'ok';
  foreach ($rows as $r) {
    $lvl = (string) ($r['level'] ?? 'ok');
    if ($lvl === 'ok') continue;
    $issues[] = trim((string) ($r['service'] ?? 'Service') . ' — ' . (string) ($r['message'] ?? ''));
    if ($lvl === 'error') $level = 'error';
    else if ($level !== 'error') $level = 'warn';
  }
  return [
    'ok' => $level === 'ok',
    'level' => $level,
    'issues' => $issues,
  ];
}

function admin_wipe_except_admin(): array {
  @set_time_limit(25);
  @ini_set('max_execution_time', '25');
  if (function_exists('ignore_user_abort')) @ignore_user_abort(true);
  $t0 = microtime(true);

  $db = admin_local_db();
  $keep = ['admin_master' => true];
  $keepEmails = [];
  if (function_exists('orolado_admin_emails')) {
    foreach (orolado_admin_emails() as $em) {
      $em = strtolower(trim((string) $em));
      if ($em !== '') $keepEmails[$em] = true;
    }
  }
  foreach (($db['users'] ?? []) as $id => $u) {
    if (!is_array($u)) continue;
    $id = (string) ($u['id'] ?? $id);
    if (admin_is_protected_account($u, $id)) {
      $keep[$id] = true;
      $em = strtolower(trim((string) ($u['email'] ?? $u['originalEmail'] ?? '')));
      if ($em !== '') $keepEmails[$em] = true;
    }
  }
  if ($keepEmails === []) {
    return ['ok' => false, 'reason' => 'Compte admin introuvable — reset annulé'];
  }

  $wiped = 0;
  foreach (orolado_map_keys($db['users'] ?? []) as $id) {
    $id = (string) $id;
    if (isset($keep[$id])) continue;
    unset($db['users'][$id], $db['vault'][$id], $db['bans'][$id]);
    $wiped++;
  }
  $db['deposits'] = [];
  $db['withdrawals'] = [];
  $db['orders'] = [];
  $db['support_messages'] = [];
  $db['pendingRegistrations'] = [];
  $db['blocked_identities'] = [];
  if (isset($db['sessions']) && orolado_is_map($db['sessions'])) {
    foreach (orolado_map_array($db['sessions']) as $tok => $s) {
      if (!isset($keep[(string) ($s['userId'] ?? '')])) unset($db['sessions'][$tok]);
    }
  }
  save_db(orolado_data_file(), $db);
  // Ordres réglés rangés hors du fichier (data/orders) : effacés comme ceux du fichier.
  if (function_exists('orolado_orders_store_filter')) with_db_lock(static function () { orolado_orders_store_filter(static fn(string $u): bool => false); return ['ok' => true, 'skip_write' => true]; });

  $kickDir = rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'kicks';
  foreach (glob($kickDir . DIRECTORY_SEPARATOR . '*.kick') ?: [] as $f) {
    $kid = basename((string) $f, '.kick');
    if (!isset($keep[$kid])) @unlink($f);
  }
  $otpLog = rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'otp_mail.log';
  if (is_file($otpLog)) @file_put_contents($otpLog, '');

  $hdrs = supabase_admin_headers();
  $sb = ['deposits' => false, 'withdrawals' => false, 'orders' => false, 'profiles' => 0, 'auth' => 0];
  $remaining = 0;
  if ($hdrs) {
    admin_sb_req('/rest/v1/deposits?created_at=gte.1970-01-01', ['Prefer: return=minimal'], 'DELETE');
    admin_sb_req('/rest/v1/withdrawals?created_at=gte.1970-01-01', ['Prefer: return=minimal'], 'DELETE');
    admin_sb_req('/rest/v1/orders?created_at=gte.1970-01-01', ['Prefer: return=minimal'], 'DELETE');
    $sb['deposits'] = true;
    $sb['withdrawals'] = true;
    $sb['orders'] = true;

    $profiles = admin_sb_all('profiles', 'id,email', 'created_at.asc', 1000);
    foreach ($profiles as $p) {
      $pid = (string) ($p['id'] ?? '');
      $em = strtolower(trim((string) ($p['email'] ?? '')));
      if ($pid !== '' && $em !== '' && isset($keepEmails[$em])) $keep[$pid] = true;
    }

    $keepUuid = [];
    foreach (array_keys($keep) as $id) {
      if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $id)) {
        $keepUuid[] = (string) $id;
      }
    }
    if ($keepUuid) {
      $in = implode(',', $keepUuid);
      admin_sb_req('/rest/v1/vaults?user_id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
      $pr = admin_sb_req('/rest/v1/profiles?id=not.in.(' . $in . ')', ['Prefer: return=minimal'], 'DELETE');
      $sb['profiles'] = (int) ($pr['count'] ?? 0);
    } else {
      foreach ($profiles as $p) {
        $pid = (string) ($p['id'] ?? '');
        $em = strtolower(trim((string) ($p['email'] ?? '')));
        if ($pid === '' || isset($keep[$pid])) continue;
        if ($em !== '' && isset($keepEmails[$em])) continue;
        admin_sb_req('/rest/v1/vaults?user_id=eq.' . rawurlencode($pid), ['Prefer: return=minimal'], 'DELETE');
        admin_sb_req('/rest/v1/profiles?id=eq.' . rawurlencode($pid), ['Prefer: return=minimal'], 'DELETE');
        $sb['profiles']++;
        if ((microtime(true) - $t0) > 12) break;
      }
    }

    $auth = admin_fetch_auth_users();
    $toDelete = [];
    foreach ($auth as $a) {
      $aid = (string) ($a['id'] ?? '');
      $em = strtolower(trim((string) ($a['email'] ?? '')));
      if ($aid === '' || isset($keep[$aid])) continue;
      if ($em !== '' && isset($keepEmails[$em])) continue;
      $toDelete[] = $aid;
    }
    $remaining = count($toDelete);
    foreach ($toDelete as $aid) {
      if ((microtime(true) - $t0) > 16 || $sb['auth'] >= 12) break;
      supabase_admin_delete_auth($aid);
      $sb['auth']++;
      $remaining--;
    }
  }
  admin_bust_cache();
  return [
    'ok' => true,
    'kept' => count($keep),
    'wiped' => $wiped,
    'supabase' => $sb,
    'remaining' => $remaining,
    'more' => $remaining > 0,
  ];
}

function admin_kill_user_sessions(array &$db, string $uid): int {
  $n = 0;
  if ($uid === '' || !isset($db['sessions']) || !orolado_is_map($db['sessions'])) return 0;
  foreach (orolado_sessions_of_user($db, $uid) as $tok => $s) {
    if ((string) ($s['userId'] ?? '') === $uid) {
      unset($db['sessions'][$tok]);
      $n++;
    }
  }
  return $n;
}

function admin_order_expiry_ts(array $o): int {
  $ex = $o['expiryAt'] ?? $o['expiry_at'] ?? $o['expiresAt'] ?? '';
  if (is_numeric($ex) && (float) $ex > 1000000000) {
    $n = (float) $ex;
    return (int) ($n > 20000000000 ? ($n / 1000) : $n);
  }
  if (is_string($ex) && $ex !== '') {
    $t = strtotime($ex);
    if ($t) return $t;
  }
  $created = admin_ts((string) ($o['created_at'] ?? $o['at'] ?? '')) ?: 0;
  $dur = (int) ($o['duration'] ?? 0);
  if ($created > 0 && $dur > 0) return $created + $dur;
  return 0;
}

function admin_order_is_live_real(array $o): bool {
  if ((string) ($o['mode'] ?? '') !== 'real') return false;
  $st = strtolower((string) ($o['status'] ?? ''));
  if (in_array($st, ['won', 'lost', 'void', 'closed', 'settled'], true)) return false;
  $exp = admin_order_expiry_ts($o);
  if ($exp > 0) return $exp > time() - 2;
  return $st === 'open' || $st === '';
}

/** Bots / scripts / cash-out sans jeu réel — pas les joueurs normaux. */
/** v2486 — argent d'invitation déjà gagné par ce joueur (libre, retirable sans jouer). 0 si inconnu. */
function admin_aff_earned(string $uid): float {
  if ($uid === '' || !function_exists('orolado_aff_read') || !function_exists('orolado_aff_owner_name')) return 0.0;
  $own = orolado_aff_read(orolado_aff_owner_name($uid));
  return (float) ($own['earned'] ?? 0) + (function_exists('orolado_aff_received') ? orolado_aff_received($uid) : 0.0); // 2026-11-29 : + gains de partenaire pro reçus
}

/** v2672 — ancien motif unique (le premier trouvé) ; admin_alerts() le reprend et ajoute toutes les autres alertes. */
function admin_legacy_reason(array $p, array $realOrders, ?array $wd = null, array $ctx = []): string {
  $role = strtolower((string) ($p['role'] ?? ''));
  if (in_array($role, ['suspended', 'banned'], true)) return 'Compte déjà suspendu';
  // v2359 : prix du clic accepté → un robot gagnerait presque toujours grâce à lui (voir trade_lib.php).
  if (function_exists('orolado_click_robot_reason')) {
    $clickWhy = orolado_click_robot_reason($p);
    if ($clickWhy !== '') return $clickWhy;
  }
  if ($wd && (!empty($wd['suspect']) || strtolower((string) ($wd['status'] ?? '')) === 'review')) {
    return 'Retrait signalé';
  }
  $paid = (float) ($p['depositTotal'] ?? 0);
  $bonus = (float) ($p['bonusTotal'] ?? 0);
  // v2486 : un parrain qui retire son argent d'invitation (sans dépôt) n'est plus suspect.
  $aff = (float) ($ctx['affEarned'] ?? 0);
  $wdAmt = $wd ? (float) ($wd['amount'] ?? 0) : 0.0;
  if ($wd && $paid <= 0 && !($aff > 0 && $wdAmt <= $aff + 0.01)) {
    return $bonus > 0 ? 'Retrait sans dépôt payé (bonus seulement)' : 'Retrait sans aucun dépôt payé';
  }
  if ($wd && (float) ($ctx['excess'] ?? 0) >= 1) {
    return 'Solde plus élevé que dépôts + bonus + gains (+' . admin_money($ctx['excess']) . ')';
  }
  if ($wd && !empty($ctx['sameDest'])) {
    return 'Même destination de retrait que ' . implode(', ', array_slice((array) $ctx['sameDest'], 0, 3));
  }
  if ($wd && (float) ($ctx['bigWin'] ?? 0) >= 200) {
    return 'Gros gain récent (+' . admin_money($ctx['bigWin']) . ') puis retrait';
  }
  if (!empty($ctx['sameIp']) && ($wd || $bonus > 0)) {
    return 'Même IP que ' . implode(', ', array_slice((array) $ctx['sameIp'], 0, 3));
  }
  $trades = (int) ($p['realTrades'] ?? 0);
  $wagered = (float) ($p['realStakeVolume'] ?? 0);
  if ($wagered <= 0) {
    foreach ($realOrders as $o) $wagered += (float) ($o['stake'] ?? 0);
  }
  $n = count($realOrders);
  if ($trades <= 0) $trades = $n;
  $amt = $wd ? (float) ($wd['amount'] ?? 0) : 0.0;
  // 2026-10-23 : jeux et paris en argent réel comptent aussi (avant : « sans aucun trade » pour un joueur qui avait gagné aux Paris)
  $play = $wd && function_exists('admin_play_summary') ? admin_play_summary((string) ($p['id'] ?? ''), (string) ($p['email'] ?? '')) : null;
  $games = $play ? (int) $play['cs']['n'] + (int) $play['sp']['n'] : 0;
  if ($play) { $trades += $games; $wagered += (float) $play['cs']['in'] + (float) $play['sp']['in']; }
  if ($wd && $trades <= 0 && $amt >= 5 && !($aff > 0 && $amt <= $aff + 0.01)) return 'Retrait sans aucun jeu réel (ni trade, ni jeu, ni pari)';
  if ($wd && $amt >= 50 && $wagered + 0.01 < $amt && $trades < 4) return 'Retrait supérieur aux mises';
  $created = admin_ts((string) ($p['createdAt'] ?? '')) ?: 0;
  if ($wd && $created > 0 && (time() - $created) < 180 && $amt >= 5) return 'Retrait dans les 3 min après inscription';
  $dep = (float) ($p['depositTotal'] ?? 0);
  if ($dep >= 50 && $trades <= 1 && $wd && $amt >= 20) return 'Gros dépôt puis cash-out immédiat';
  if ($dep >= 80 && $trades <= 0) return 'Gros dépôt sans aucun jeu';
  if ($dep >= 20 && $trades <= 0 && $created > 0 && (time() - $created) > 86400) return 'Dépôt ancien jamais joué';
  if ($n >= 8) {
    $times = [];
    foreach ($realOrders as $o) {
      $t = admin_ts((string) ($o['created_at'] ?? ''));
      if ($t) $times[] = $t;
    }
    sort($times);
    for ($i = 0; $i + 7 < count($times); $i++) {
      // v2486 : 8 trades en 5 s (avant 12 s : un joueur rapide humain y arrivait).
      if ($times[$i + 7] - $times[$i] <= 5) return '8 trades en moins de 5 s (robot ?)';
    }
  }
  // v2486 : « 12 mises identiques » retiré : beaucoup de vrais joueurs misent toujours 1 $.
  if (false && $n >= 12) {
    $stakes = [];
    foreach ($realOrders as $o) {
      $k = (string) round((float) ($o['stake'] ?? 0), 2);
      $stakes[$k] = ($stakes[$k] ?? 0) + 1;
    }
    foreach ($stakes as $c) {
      if ($c >= 12) return '12+ mises identiques (script)';
    }
  }
  $sides = ['call' => 0, 'put' => 0];
  foreach ($realOrders as $o) {
    $side = strtolower((string) ($o['side'] ?? ''));
    if (isset($sides[$side])) $sides[$side]++;
  }
  // v2486 : seulement après 40 trades (certains joueurs aiment toujours ACHETER).
  if ($n >= 40 && max($sides) / max(1, $n) >= 0.95) return 'Toujours le même sens (CALL/PUT)';
  return '';
}

/**
 * v2654 — motif « robot » lu sur la fiche LOCALE du joueur (compteurs clickFav / clickUnfav), retrouvée par
 * id, par lien Supabase (sbId) ou par e-mail : la liste des profils de l'admin ne porte pas ces compteurs.
 */
function admin_click_reason_for(string $uid, string $email = ''): string {
  if (!function_exists('orolado_click_robot_reason')) return '';
  $users = admin_local_db()['users'] ?? [];
  $em = strtolower(trim($email));
  if ($uid !== '' && isset($users[$uid]) && is_array($users[$uid])) {
    $why = orolado_click_robot_reason($users[$uid]);
    if ($why !== '') return $why;
  }
  foreach ($users as $id => $u) {
    if (!is_array($u)) continue;
    $hit = ($uid !== '' && (string) ($u['sbId'] ?? '') === $uid) || ($em !== '' && strtolower((string) ($u['email'] ?? '')) === $em);
    if (!$hit) continue;
    $why = orolado_click_robot_reason($u);
    if ($why !== '') return $why;
  }
  return '';
}

function admin_is_suspect(array $p, array $realOrders, ?array $wd = null, array $ctx = []): bool {
  return admin_suspect_reason($p, $realOrders, $wd, $ctx) !== '';
}

/** v2672 — fiche LOCALE du joueur (compteurs serveur : trades réels, clics), retrouvée par id, sbId ou e-mail. */
function admin_local_user_for(string $uid, string $email = ''): array {
  static $idx = null;
  if ($idx === null) {
    $idx = ['id' => [], 'sb' => [], 'em' => []];
    foreach ((admin_local_db()['users'] ?? []) as $id => $u) {
      if (!is_array($u)) continue;
      $idx['id'][(string) $id] = $u;
      if (($u['sbId'] ?? '') !== '') $idx['sb'][(string) $u['sbId']] = $u;
      $em = strtolower(trim((string) ($u['email'] ?? '')));
      if ($em !== '') $idx['em'][$em] = $u;
    }
  }
  $em = strtolower(trim($email));
  return $idx['id'][$uid] ?? $idx['sb'][$uid] ?? ($em !== '' ? ($idx['em'][$em] ?? []) : []);
}

/** v2672 — niveau d'un ancien motif : ROUGE = ne pas payer, ORANGE = à suivre. */
function admin_reason_level(string $txt): string {
  foreach (['suspendu', 'robot', 'Robot', 'signalé', 'sans dépôt payé', 'sans aucun dépôt', 'Solde plus élevé', 'Même destination', 'en moins de 5 s', '3 min après inscription'] as $k) {
    if (str_contains($txt, $k)) return 'red';
  }
  return 'orange';
}

/**
 * v2672 (propriétaire) — TOUTES les alertes d'un joueur, chacune ROUGE (ne pas payer, attention forte)
 * ou ORANGE (à suivre, pas forcément un tricheur). Rouges d'abord.
 * Retour : [['lvl' => 'red'|'orange', 'txt' => '…'], …]
 */
function admin_alerts(array $p, array $realOrders, ?array $wd = null, array $ctx = []): array {
  $uid = (string) ($p['id'] ?? '');
  $loc = $ctx['localUser'] ?? admin_local_user_for($uid, (string) ($p['email'] ?? ''));
  // Le nombre de trades réels vient du serveur (fiche locale) : avant, « sans aucun trade réel » sortait à tort.
  if ((int) ($p['realTrades'] ?? 0) <= 0 && (int) ($loc['realTrades'] ?? 0) > 0) {
    $p['realTrades'] = (int) $loc['realTrades'];
    $p['realStakeVolume'] = max((float) ($p['realStakeVolume'] ?? 0), (float) ($loc['realStakeVolume'] ?? 0));
  }
  if (!isset($p['clickFav']) && isset($loc['clickFav'])) { $p['clickFav'] = $loc['clickFav']; $p['clickUnfav'] = $loc['clickUnfav'] ?? 0; }
  if (!isset($p['clickW']) && isset($loc['clickW'])) { $p['clickW'] = $loc['clickW']; $p['clickW2'] = $loc['clickW2'] ?? 0; $p['clickWn'] = $loc['clickWn'] ?? 0; }
  $out = [];
  $add = static function (string $lvl, string $txt) use (&$out): void {
    foreach ($out as $a) if ($a['txt'] === $txt) return;
    $out[] = ['lvl' => $lvl, 'txt' => $txt];
  };
  $legacy = admin_legacy_reason($p, $realOrders, $wd, $ctx);
  if ($legacy !== '') $add(admin_reason_level($legacy), $legacy);
  if (!empty($ctx['bannedHit'])) $add('red', (string) $ctx['bannedHit']);
  // 2026-10-23 (propriétaire : « je ne vois pas à quoi il a joué ») : d'où vient l'argent d'un retrait (Paris / Jeux en argent réel)
  if ($wd && function_exists('admin_play_summary')) {
    $ps = admin_play_summary($uid, (string) ($p['email'] ?? '')); $bits = [];
    if ($ps['sp']['n'] > 0) $bits[] = 'Paris ' . $ps['sp']['n'] . ' coupon(s)' . ($ps['sp']['live'] ? ' dont ' . $ps['sp']['live'] . ' en direct' : '') . ' : misé ' . admin_money($ps['sp']['in']) . ', payé ' . admin_money($ps['sp']['out']) . ($ps['sp']['open'] ? ' (' . $ps['sp']['open'] . ' en cours)' : '');
    if ($ps['cs']['n'] > 0) $bits[] = 'Jeux ' . $ps['cs']['n'] . ' partie(s) : misé ' . admin_money($ps['cs']['in']) . ', payé ' . admin_money($ps['cs']['out']);
    if ($bits) $add('orange', 'Argent réel hors trades — ' . implode(' · ', $bits));
  }
  if (!empty($ctx['sameIp']) && $legacy === '' && empty($ctx['bannedHit'])) $add('orange', 'Même IP que ' . implode(', ', array_slice((array) $ctx['sameIp'], 0, 3)));
  if (!empty($ctx['excess']) && (float) $ctx['excess'] >= 1) $add('red', 'Solde plus élevé que dépôts + bonus + gains (+' . admin_money($ctx['excess']) . ')');

  // Résultats des trades réels (30 derniers jours).
  $rows = [];
  foreach ($realOrders as $o) {
    if (!array_key_exists('won', $o) || $o['won'] === null || $o['won'] === '') continue;
    $rows[] = $o;
  }
  usort($rows, static fn($a, $b) => strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? '')));
  $n = count($rows);
  $w = 0; $assets = []; $stake = 0.0; $net = 0.0;
  foreach ($rows as $o) {
    $won = $o['won'] === true || $o['won'] === 1 || $o['won'] === '1' || $o['won'] === 't' || $o['won'] === 'true';
    if ($won) $w++;
    $assets[(string) ($o['asset_id'] ?? $o['assetId'] ?? '?')] = 1;
    $stake += (float) ($o['stake'] ?? 0);
    $net += (float) ($o['net'] ?? 0);
  }
  $rate = $n > 0 ? $w / $n : 0.0;
  if ($n >= 15 && $rate >= 0.8) $add('red', 'Gagne ' . round($rate * 100) . ' % de ses trades (' . $w . '/' . $n . ') : presque impossible sans tricher');
  elseif ($n >= 12 && $rate >= 0.65) $add('orange', 'Gagne ' . round($rate * 100) . ' % de ses trades (' . $w . '/' . $n . ') : très chanceux, à suivre');
  if ($n >= 12 && $rate >= 0.6 && count($assets) === 1) $add('orange', 'Gagne surtout sur un seul marché (' . array_key_first($assets) . ')');
  // Martingale : grosse hausse de mise juste après une perte (≥ ×2,5), au moins 3 fois.
  $mart = 0;
  for ($i = 1; $i < $n; $i++) {
    $prev = $rows[$i - 1];
    $prevWon = $prev['won'] === true || $prev['won'] === 1 || $prev['won'] === '1' || $prev['won'] === 't' || $prev['won'] === 'true';
    $s0 = (float) ($prev['stake'] ?? 0); $s1 = (float) ($rows[$i]['stake'] ?? 0);
    if (!$prevWon && $s0 > 0 && $s1 >= $s0 * 2.5) $mart++;
  }
  if ($mart >= 3) $add('orange', 'Martingale : grosse mise juste après une perte (' . $mart . ' fois)');
  // Compteurs de clic : en route vers « robot » (rouge plus tard), déjà à surveiller.
  $fav = (int) ($p['clickFav'] ?? 0); $unf = (int) ($p['clickUnfav'] ?? 0);
  if ($fav >= 8 && $fav >= 2.5 * max(1, $unf) && !str_contains($legacy, 'obot')) $add('orange', 'Clic souvent « en avance » sur la courbe (' . $fav . ' contre ' . $unf . ')');

  $dep = (float) ($p['depositTotal'] ?? 0);
  $created = admin_ts((string) ($p['createdAt'] ?? '')) ?: 0;
  if ($dep > 0 && $net > 2 * $dep && $net >= 20) $add('orange', 'Gains de jeu (+' . admin_money($net) . ') plus de 2× ses dépôts');
  if ($dep > 0 && (float) ($ctx['wdPaid'] ?? 0) > 3 * $dep && (float) ($ctx['wdPaid'] ?? 0) >= 30) $add('orange', 'A déjà retiré plus de 3× ses dépôts (' . admin_money($ctx['wdPaid']) . ')');
  if ($wd) {
    $wAt = admin_ts((string) ($wd['createdAt'] ?? '')) ?: time();
    if ($created > 0 && $wAt - $created < 86400) $add('orange', 'Compte créé il y a moins de 24 h');
    $lastDep = (int) ($ctx['lastDepAt'] ?? 0);
    if ($lastDep > 0 && $wAt >= $lastDep && $wAt - $lastDep < 3600) $add('orange', 'Retrait moins d’1 h après son dépôt');
    if ((int) ($ctx['wd24'] ?? 0) >= 3) $add('orange', (int) $ctx['wd24'] . ' demandes de retrait en 24 h');
  }
  usort($out, static fn($a, $b) => ($a['lvl'] === 'red' ? 0 : 1) <=> ($b['lvl'] === 'red' ? 0 : 1));
  return $out;
}

/** Premier motif (rouge d'abord) — gardé pour les anciens appels. */
function admin_suspect_reason(array $p, array $realOrders, ?array $wd = null, array $ctx = []): string {
  $a = admin_alerts($p, $realOrders, $wd, $ctx);
  return $a ? (string) $a[0]['txt'] : '';
}

/** Texte court pour l'admin : « 🔴 … · 🟠 … ». */
function admin_alerts_text(array $alerts): string {
  $t = [];
  foreach ($alerts as $a) $t[] = ($a['lvl'] === 'red' ? '🔴 ' : '🟠 ') . $a['txt'];
  return implode(' · ', $t);
}

function admin_alerts_level(array $alerts): string {
  foreach ($alerts as $a) if ($a['lvl'] === 'red') return 'red';
  return $alerts ? 'orange' : '';
}

function admin_norm_dest(string $d): string {
  $d = strtolower(trim($d));
  if ($d === '' || $d === '—') return '';
  // Téléphone : chiffres seuls (8 derniers) ; adresse crypto / e-mail : tel quel.
  if (preg_match('/^[+\d\s().-]{8,}$/', $d)) {
    $dig = preg_replace('/\D/', '', $d) ?? '';
    return strlen($dig) >= 8 ? 'tel:' . substr($dig, -8) : '';
  }
  return 'd:' . $d;
}

/**
 * Liste des comptes suspects (même calcul pour le compteur et pour la liste).
 * Retour : [uid => ['reason', 'openAmt', 'trades']]
 */
function admin_suspects(): array {
  $cached = admin_cache_get('suspects', 20);
  if (is_array($cached)) return $cached;
  $people = admin_profiles();
  $pmap = [];
  foreach ($people as $p) $pmap[(string) ($p['id'] ?? '')] = $p;
  $vaults = admin_vaults();
  $wds = admin_withdrawals();
  $orders = admin_orders();
  $ordersBy = [];
  foreach ($orders as $o) {
    $uid = (string) ($o['user_id'] ?? '');
    if ($uid !== '') $ordersBy[$uid][] = $o;
  }
  $openBy = [];
  $wdPaidBy = [];
  $destBy = [];
  foreach ($wds as $w) {
    $uid = (string) ($w['userId'] ?? '');
    if ($uid === '' || admin_wd_is_silenced($w)) continue;
    if (admin_wd_is_open($w)) $openBy[$uid][] = $w;
    if (admin_wd_is_paid($w)) $wdPaidBy[$uid] = ($wdPaidBy[$uid] ?? 0.0) + (float) ($w['amount'] ?? 0);
    if (admin_wd_is_rejected($w)) continue;
    $key = admin_norm_dest(admin_fill((string) ($w['phone'] ?? ''), (string) ($w['destination'] ?? '')));
    if ($key !== '') $destBy[$key][$uid] = true;
  }
  $ipBy = [];
  foreach ($people as $p) {
    $ip = trim((string) ($p['ip'] ?? ''));
    if ($ip !== '' && $ip !== '—') $ipBy[$ip][(string) $p['id']] = true;
  }
  $pidOf = static fn(string $uid): string => (string) (($pmap[$uid]['publicId'] ?? '') ?: $uid);
  // v2672 — traces des comptes SUSPENDUS / bannis (IP, téléphone, numéro de retrait) : un nouveau compte qui
  // les réutilise = alerte ROUGE (le tricheur revient).
  $isBanned = static fn(array $p): bool => in_array(strtolower((string) ($p['role'] ?? '')), ['suspended', 'banned'], true);
  $tel8 = static function (string $s): string { $d = preg_replace('/\D/', '', $s) ?? ''; return strlen($d) >= 8 ? substr($d, -8) : ''; };
  $banIp = []; $banTel = []; $banDest = [];
  foreach ($pmap as $bid => $bp) {
    if (!$isBanned($bp)) continue;
    $ip = trim((string) ($bp['ip'] ?? ''));
    if ($ip !== '' && $ip !== '—' && count($ipBy[$ip] ?? []) <= 4) $banIp[$ip] = $pidOf((string) $bid);
    $t = $tel8((string) ($bp['phone'] ?? ''));
    if ($t !== '') $banTel[$t] = $pidOf((string) $bid);
  }
  foreach ($destBy as $k => $owners) {
    foreach (array_keys($owners) as $o) if ($isBanned($pmap[$o] ?? [])) $banDest[$k] = $pidOf((string) $o);
  }
  $wd24By = [];
  foreach ($wds as $w) {
    $t = admin_ts((string) ($w['createdAt'] ?? '')) ?: 0;
    if ($t >= time() - 86400 && !admin_wd_is_silenced($w)) $wd24By[(string) ($w['userId'] ?? '')] = ($wd24By[(string) ($w['userId'] ?? '')] ?? 0) + 1;
  }
  $lastDepBy = [];
  foreach (admin_deposits() as $d) {
    if (!admin_dep_is_paid($d)) continue;
    $t = admin_ts((string) ($d['createdAt'] ?? '')) ?: 0;
    $u = (string) ($d['userId'] ?? '');
    if ($t > ($lastDepBy[$u] ?? 0)) $lastDepBy[$u] = $t;
  }
  $dayAgo = time() - 86400;
  $out = [];
  foreach ($pmap as $uid => $p) {
    if ($uid === '' || admin_is_house_account((string) $uid, $p)) continue; // jamais le compte admin parmi les suspects
    $open = $openBy[$uid] ?? [];
    $ctx = ['wdPaid' => $wdPaidBy[$uid] ?? 0.0, 'lastDepAt' => $lastDepBy[$uid] ?? 0, 'wd24' => $wd24By[$uid] ?? 0];
    if (!$isBanned($p)) {
      $ip = trim((string) ($p['ip'] ?? ''));
      $t = $tel8((string) ($p['phone'] ?? ''));
      if ($ip !== '' && isset($banIp[$ip])) $ctx['bannedHit'] = 'Même IP qu’un compte suspendu (' . $banIp[$ip] . ')';
      elseif ($t !== '' && isset($banTel[$t])) $ctx['bannedHit'] = 'Même téléphone qu’un compte suspendu (' . $banTel[$t] . ')';
      else {
        foreach ($open as $w) {
          $k = admin_norm_dest(admin_fill((string) ($w['phone'] ?? ''), (string) ($w['destination'] ?? '')));
          if ($k !== '' && isset($banDest[$k]) && $banDest[$k] !== $pidOf((string) $uid)) { $ctx['bannedHit'] = 'Retrait vers le numéro d’un compte suspendu (' . $banDest[$k] . ')'; break; }
        }
      }
    }
    if ($open) {
      $mine = [];
      foreach ($open as $w) {
        $k = admin_norm_dest(admin_fill((string) ($w['phone'] ?? ''), (string) ($w['destination'] ?? '')));
        if ($k === '') continue;
        foreach (array_keys($destBy[$k] ?? []) as $other) if ($other !== $uid) $mine[$other] = $pidOf($other);
      }
      if ($mine) $ctx['sameDest'] = array_values($mine);
      $big = 0.0;
      foreach ($ordersBy[$uid] ?? [] as $o) {
        $t = admin_ts((string) ($o['created_at'] ?? '')) ?: 0;
        if ($t >= $dayAgo) $big = max($big, (float) ($o['net'] ?? 0));
      }
      if ($big > 0) $ctx['bigWin'] = $big;
      // Contrôle de cohérence (seulement pour les retraits en attente : 1 requête par joueur).
      $net = 0.0;
      foreach (admin_orders_for_user($uid) as $o) $net += (float) ($o['net'] ?? 0);
      $openAmt = 0.0;
      foreach ($open as $w) $openAmt += (float) ($w['amount'] ?? 0);
      $expected = (float) ($p['depositTotal'] ?? 0) + (float) ($p['bonusTotal'] ?? 0) + $net - ($wdPaidBy[$uid] ?? 0) - $openAmt;
      $real = (float) ($vaults[$uid]['real'] ?? 0);
      // v2486 : l'argent d'invitation (libre) compte dans ce qui est attendu.
      $ctx['affEarned'] = admin_aff_earned((string) $uid);
      $expected += $ctx['affEarned'];
      // v2955 (propriétaire : « presque tout le monde est suspect ») : les gains (ou pertes) aux JEUX et aux PARIS en
      // argent réel comptent aussi dans ce qui est attendu. Avant, un joueur qui gagnait aux Jeux était marqué rouge.
      $ctx['playNet'] = admin_play_net((string) $uid, (string) ($p['email'] ?? ''));
      $expected += $ctx['playNet'];
      if ($real > $expected + 1) $ctx['excess'] = round($real - $expected, 2);
    }
    $ip = trim((string) ($p['ip'] ?? ''));
    // 2 à 4 comptes sur la même IP = probable multi-comptes. Au-delà, c'est en général
    // l'IP partagée d'un opérateur mobile (des centaines de clients) : on ignore.
    $nIp = count($ipBy[$ip] ?? []);
    if ($ip !== '' && $nIp > 1 && $nIp <= 4) {
      $others = [];
      foreach (array_keys($ipBy[$ip]) as $other) if ($other !== $uid) $others[] = $pidOf($other);
      $ctx['sameIp'] = $others;
    }
    // v2672 — toutes les alertes (rouges d'abord), sur chaque retrait ouvert.
    $alerts = [];
    foreach ($open ?: [null] as $w) {
      foreach (admin_alerts($p, $ordersBy[$uid] ?? [], $w, $ctx) as $a) {
        $dup = false;
        foreach ($alerts as $b) if ($b['txt'] === $a['txt']) $dup = true;
        if (!$dup) $alerts[] = $a;
      }
    }
    if (!$alerts) continue;
    usort($alerts, static fn($a, $b) => ($a['lvl'] === 'red' ? 0 : 1) <=> ($b['lvl'] === 'red' ? 0 : 1));
    $openAmt = 0.0;
    foreach ($open as $w) $openAmt += (float) ($w['amount'] ?? 0);
    $out[$uid] = ['reason' => admin_alerts_text($alerts), 'level' => admin_alerts_level($alerts), 'alerts' => $alerts, 'openAmt' => round($openAmt, 2), 'trades' => count($ordersBy[$uid] ?? [])];
  }
  admin_cache_set('suspects', $out);
  return $out;
}

function admin_profit_between(array $deps, array $wds, string $from, string $to): float {
  $in = 0.0;
  $out = 0.0;
  foreach ($deps as $d) {
    if (!admin_dep_is_paid($d)) continue;
    if (!admin_in_range((string) ($d['createdAt'] ?? ''), $from, $to)) continue;
    $in += (float) ($d['amount'] ?? 0);
  }
  foreach ($wds as $w) {
    if (!admin_wd_is_paid($w) || admin_wd_is_silenced($w)) continue;
    if (!admin_in_range((string) ($w['createdAt'] ?? ''), $from, $to)) continue;
    $out += (float) ($w['amount'] ?? 0);
  }
  return $in - $out;
}

function admin_health_probe(string $label, string $path, string $method = 'GET', ?string $body = null): array {
  $t0 = microtime(true);
  $res = admin_sb_req($path, ['Range: 0-0'], $method, $body);
  $ms = (int) round((microtime(true) - $t0) * 1000);
  $ok = !empty($res['ok']);
  return [
    'at' => date('c'),
    'service' => $label,
    'message' => $ok
      ? ('OK · HTTP ' . (int) ($res['code'] ?? 0) . ' · ' . $ms . ' ms')
      : ('Panne · HTTP ' . (int) ($res['code'] ?? 0) . ' · ' . $ms . ' ms'),
    'level' => $ok ? ($ms > 2500 ? 'warn' : 'ok') : 'error',
  ];
}

function admin_health_rows(): array {
  $cached = admin_cache_get('health', 20);
  if (is_array($cached) && isset($cached['rows'])) return $cached['rows'];
  $rows = [];
  $now = date('c');
  $file = orolado_data_file();
  $jsonOk = is_file($file) && is_readable($file);
  $jsonW = $jsonOk && is_writable($file);
  $sz = $jsonOk ? (int) @filesize($file) : 0;
  $rows[] = [
    'at' => $now,
    'service' => 'Coffre JSON',
    'message' => $jsonOk
      ? ('Lecture ' . ($jsonW ? '+ écriture' : 'seule') . ' · ' . number_format($sz / 1024, 1, '.', ' ') . ' Ko · ' . $file)
      : 'Fichier joueurs introuvable ou illisible',
    'level' => $jsonOk ? ($jsonW ? 'ok' : 'warn') : 'error',
  ];
  $rows[] = admin_health_probe('Base · profiles', '/rest/v1/profiles?select=id&limit=1');
  $rows[] = admin_health_probe('Base · vaults', '/rest/v1/vaults?select=user_id&limit=1');
  $rows[] = admin_health_probe('Base · deposits', '/rest/v1/deposits?select=id&limit=1');
  $rows[] = admin_health_probe('Base · withdrawals', '/rest/v1/withdrawals?select=id&limit=1');
  $rows[] = admin_health_probe('Base · orders', '/rest/v1/orders?select=id&limit=1');
  $auth = admin_sb_req('/auth/v1/admin/users?page=1&per_page=1', []);
  $rows[] = [
    'at' => $now,
    'service' => 'Auth joueurs',
    'message' => !empty($auth['ok']) ? ('OK · HTTP ' . (int) ($auth['code'] ?? 0)) : 'API Auth injoignable',
    'level' => !empty($auth['ok']) ? 'ok' : 'error',
  ];
  $rows[] = [
    'at' => $now,
    'service' => 'PHP',
    'message' => 'v' . PHP_VERSION . ' · ' . PHP_OS . ' · mémoire ' . ini_get('memory_limit') . ' · max ' . ini_get('max_execution_time') . 's',
    'level' => version_compare(PHP_VERSION, '8.0.0', '>=') ? 'ok' : 'warn',
  ];
  if (function_exists('disk_free_space')) {
    $free = @disk_free_space(__DIR__);
    if (is_float($free) || is_int($free)) {
      $gb = $free / 1073741824;
      $rows[] = [
        'at' => $now,
        'service' => 'Disque serveur',
        'message' => number_format($gb, 2, '.', ' ') . ' Go libres',
        'level' => $gb < 0.5 ? 'error' : ($gb < 2 ? 'warn' : 'ok'),
      ];
    }
  }
  $scripts = [
    'api.php', 'admin.php', 'admin_lib.php', 'orolado_lib.php',
    'js/app.js', 'js/store.js', 'js/auth.js', 'js/engine.js', 'js/supabase.js', 'index.html',
  ];
  $miss = [];
  foreach ($scripts as $s) {
    if (!is_file(__DIR__ . '/' . $s)) $miss[] = $s;
  }
  $rows[] = [
    'at' => $now,
    'service' => 'Scripts critiques',
    'message' => $miss === []
      ? (count($scripts) . '/' . count($scripts) . ' fichiers présents')
      : ('Manque : ' . implode(', ', $miss)),
    'level' => $miss === [] ? 'ok' : 'error',
  ];
  $db = admin_local_db();
  // Estimation rapide (échantillon de sous-dossiers) : compter 100 000 fiches à chaque
  // rafraîchissement de l'admin serait trop lent.
  $sessN = orolado_store_estimate_count($db, 'sessions');
  $userN = orolado_store_estimate_count($db, 'users');
  $rows[] = [
    'at' => $now,
    'service' => 'Sessions locales',
    'message' => '≈ ' . $sessN . ' connexion(s) · ≈ ' . $userN . ' compte(s) (fiches)',
    'level' => 'ok',
  ];
  $svc = function_exists('supabase_service_key') ? supabase_service_key() : '';
  $rows[] = [
    'at' => $now,
    'service' => 'Clé service',
    'message' => $svc !== '' ? 'Service role présente' : 'SUPABASE_SERVICE_ROLE_KEY absente',
    'level' => $svc !== '' ? 'ok' : 'error',
  ];
  $dataDir = orolado_data_dir();
  $kickDir = rtrim(str_replace('\\', '/', $dataDir), '/') . '/kicks';
  $rows[] = [
    'at' => $now,
    'service' => 'Dossier data',
    'message' => (is_dir($dataDir) && is_writable($dataDir))
      ? ('OK · ' . $dataDir)
      : 'Dossier data absent ou non inscriptible',
    'level' => (is_dir($dataDir) && is_writable($dataDir)) ? 'ok' : 'error',
  ];
  $rows[] = [
    'at' => $now,
    'service' => 'Expulsions live',
    'message' => is_dir($kickDir) || @mkdir($kickDir, 0775, true)
      ? 'Dossier kicks opérationnel'
      : 'Impossible d’écrire les expulsions',
    'level' => (is_dir($kickDir) && is_writable($kickDir)) ? 'ok' : 'warn',
  ];
  $apiOk = is_file(__DIR__ . '/api.php') && is_readable(__DIR__ . '/api.php');
  $rows[] = [
    'at' => $now,
    'service' => 'API joueurs',
    'message' => $apiOk ? 'api.php présent et lisible' : 'api.php introuvable',
    'level' => $apiOk ? 'ok' : 'error',
  ];
  foreach (admin_health_live_checks() as $r) {
    if (empty($r['watch'])) $rows[] = $r;
  }
  foreach (admin_service_probes() as $r) {
    $rows[] = $r;
  }
  // « Santé du Site » = seulement ce qui est en PANNE (les points à surveiller ont leur bouton).
  foreach (admin_collect_alerts() as $a) {
    if (($a['level'] ?? '') === 'error') $rows[] = $a;
  }
  // Problèmes d'abord (pannes, puis attentions), les lignes OK ensuite.
  $rank = ['error' => 0, 'warn' => 1];
  usort($rows, static function ($a, $b) use ($rank) {
    $ra = $rank[$a['level'] ?? 'ok'] ?? 2;
    $rb = $rank[$b['level'] ?? 'ok'] ?? 2;
    return $ra <=> $rb ?: strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
  });
  admin_cache_set('health', ['rows' => $rows]);
  return $rows;
}

/**
 * Contrôles « en direct » : ce qui casse vraiment un site de trading (avant, la santé ne
 * vérifiait que la présence des fichiers, donc elle était toujours au vert).
 */
function admin_health_live_checks(): array {
  $now = date('c');
  $rows = [];
  // $watch = true : ce n'est pas une panne → bouton « À surveiller », pas « Santé du Site ».
  $row = static function (string $svc, string $msg, string $lvl, bool $watch = false) use ($now): array {
    return ['at' => $now, 'service' => $svc, 'message' => $msg, 'level' => $lvl, 'watch' => $watch];
  };

  // 0. Secrets encore écrits dans le code (à mettre dans les réglages de l'hébergeur).
  if (function_exists('orolado_admin_password_from_env') && !orolado_admin_password_from_env()) {
    $rows[] = $row('Sécurité', 'Le mot de passe admin est encore celui écrit dans le code. Mettez le vôtre dans les réglages de l’hébergeur (ADMIN_PASSWORD).', 'warn', true);
  }
  if (function_exists('orolado_oxapay_key_from_env') && !orolado_oxapay_key_from_env()) {
    $rows[] = $row('Sécurité', 'La clé OxaPay est encore celle écrite dans le code. Créez une nouvelle clé chez OxaPay et mettez-la dans les réglages de l’hébergeur (OXAPAY_MERCHANT_KEY).', 'warn', true);
  }

  // 1. Flux de prix : figé alors que des joueurs sont en ligne = graphiques bloqués.
  $online = admin_online_count();
  $live = __DIR__ . '/feedcache/live.json';
  $age = is_file($live) ? time() - (int) @filemtime($live) : -1;
  // Le flux n'est recalculé que lorsqu'un téléphone le demande : un joueur qui vient de
  // fermer l'appli compte encore « en ligne » 90 s. On ne crie à la panne que si le flux est
  // figé depuis plus de 3 minutes avec des joueurs en ligne (vraie panne, pas une fausse alerte).
  if ($online > 0 && ($age < 0 || $age > 180)) {
    $rows[] = $row('Flux de prix', 'Le flux de prix ne se met plus à jour (' . ($age < 0 ? 'fichier absent' : $age . ' s') . ') alors que ' . $online . ' joueur(s) sont en ligne : les graphiques sont figés.', 'error');
  } else {
    $rows[] = $row('Flux de prix', $online > 0 ? ('En direct · mis à jour il y a ' . max(0, $age) . ' s') : 'En veille (aucun joueur en ligne)', 'ok');
  }

  // 2. Trades réels expirés mais pas réglés (argent du joueur bloqué).
  $stuck = 0;
  $stuckSum = 0.0;
  foreach ((admin_local_db()['orders'] ?? []) as $o) {
    if (!is_array($o) || ($o['mode'] ?? '') !== 'real' || ($o['status'] ?? '') !== 'open') continue;
    $exp = (float) ($o['expiryAt'] ?? 0);
    if ($exp > 0 && $exp < time() - 120) { $stuck++; $stuckSum += (float) ($o['stake'] ?? 0); }
  }
  if ($stuck >= 5) {
    $rows[] = $row('Trades', $stuck . ' trades réels terminés ne sont pas réglés (' . admin_money($stuckSum) . ' misés) : la base ne répond plus correctement.', 'error');
  } else {
    $rows[] = $row('Trades', 'Les trades réels se règlent normalement', 'ok');
    if ($stuck > 0) $rows[] = $row('Trades en retard', $stuck . ' trade(s) réel(s) terminé(s) depuis plus de 2 min, pas encore réglé(s) (' . admin_money($stuckSum) . ' misés). Ils se règlent au retour du joueur.', 'warn', true);
  }

  // 3. Retraits qui attendent depuis plus de 24 h.
  $old = 0;
  foreach (admin_withdrawals() as $w) {
    if (!admin_wd_is_open($w)) continue;
    $t = admin_ts((string) ($w['createdAt'] ?? '')) ?: 0;
    if ($t > 0 && $t < time() - 86400) $old++;
  }
  $rows[] = $old > 0
    ? $row('Retraits', $old . ' retrait(s) en attente depuis plus de 24 h : les joueurs attendent leur argent.', 'warn', true)
    : $row('Retraits', 'Aucun retrait en attente depuis plus de 24 h', 'ok', true);

  // 4. E-mails de codes : échecs sur 24 h (inscription et retraits bloqués).
  $sent = 0;
  $fail = 0;
  $log = admin_cache_file('otp_mail.log');
  if (is_file($log)) {
    foreach (array_slice(@file($log, FILE_IGNORE_NEW_LINES) ?: [], -400) as $line) {
      $j = json_decode((string) $line, true);
      if (!is_array($j)) continue;
      $t = admin_ts((string) ($j['ts'] ?? '')) ?: 0;
      if ($t < time() - 86400) continue;
      $sent++;
      if (($j['status'] ?? '') !== 'envoyé') $fail++;
    }
  }
  if ($fail > 0) {
    $bad = $fail >= 5 || ($sent > 0 && $fail / $sent >= 0.3);
    if ($bad) {
      $rows[] = $row('E-mails', $fail . ' code(s) sur ' . $sent . ' non envoyé(s) en 24 h : les joueurs ne reçoivent plus leurs codes (inscription, retraits). Vérifiez le service d’e-mails (clé Brevo / quota).', 'error');
    } else {
      $rows[] = $row('E-mails', 'Les codes partent normalement', 'ok');
      $rows[] = $row('E-mails ratés', $fail . ' code(s) sur ' . $sent . ' non envoyé(s) en 24 h (adresse fausse ou envoi ponctuellement refusé).', 'warn', true);
    }
  } else {
    $rows[] = $row('E-mails', $sent > 0 ? ($sent . ' code(s) envoyé(s) en 24 h, aucun échec') : 'Aucun code envoyé ces dernières 24 h', 'ok');
  }

  // 5. Jeu du jour : les joueurs gagnent-ils plus que prévu ? Gros gains à regarder.
  [$t0, $t1] = admin_day_bounds('today');
  $stake = 0.0;
  $net = 0.0;
  $bigWins = [];
  foreach (admin_orders() as $o) {
    if (!admin_in_range((string) ($o['created_at'] ?? ''), $t0, $t1)) continue;
    $stake += (float) ($o['stake'] ?? 0);
    $n = (float) ($o['net'] ?? 0);
    $net += $n;
    if ($n >= 500) $bigWins[] = $n;
  }
  if ($stake >= 300) {
    $rtp = ($stake + $net) / $stake * 100;
    $rows[] = $row('Jeu du jour', 'Mises ' . admin_money($stake) . ' · rendu aux joueurs ' . number_format($rtp, 1, ',', ' ') . ' % (normal ≈ 94 %)', $rtp > 110 ? 'warn' : 'ok', true);
  }
  if ($bigWins) {
    rsort($bigWins);
    $rows[] = $row('Gros gains', count($bigWins) . ' gain(s) de plus de $ 500 aujourd’hui (le plus gros : +' . admin_money($bigWins[0]) . '). Normal avec ×50, mais regardez « Suspects à vérifier » avant de payer un retrait.', 'warn', true);
  }

  // 6. Fichier joueurs trop gros = site plus lent.
  $file = orolado_data_file();
  $mb = is_file($file) ? (int) @filesize($file) / 1048576 : 0;
  if ($mb >= 25) {
    $rows[] = $row('Coffre JSON', 'Le fichier joueurs pèse ' . number_format($mb, 1, ',', ' ') . ' Mo : le site ralentit. Prévenez le développeur.', $mb >= 60 ? 'error' : 'warn', $mb < 60);
  }
  return $rows;
}

/**
 * Les services dont le site dépend répondent-ils ? (paiements, e-mails). Une panne ici veut
 * dire : des joueurs payent ou attendent un code en ce moment et ça ne marche pas.
 * Vérifié au plus toutes les 2 minutes (appels légers, sans effet).
 */
function admin_service_probes(): array {
  $cached = admin_cache_get('service_probes', 120);
  if (is_array($cached) && isset($cached['rows'])) return $cached['rows'];
  $now = date('c');
  $call = static function (string $url, array $headers = []): int {
    if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_PROBE']) && is_callable($GLOBALS['OROLADO_FAKE_PROBE'])) {
      return (int) ($GLOBALS['OROLADO_FAKE_PROBE'])($url);
    }
    if (!function_exists('curl_init')) return -1;
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers)]);
    curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
  };
  $rows = [];
  $judge = static function (string $svc, int $code, bool $keyed) use ($now): array {
    if ($code >= 200 && $code < 300) return ['at' => $now, 'service' => $svc, 'message' => 'Répond normalement', 'level' => 'ok'];
    if ($keyed && ($code === 401 || $code === 403)) {
      return ['at' => $now, 'service' => $svc, 'message' => 'Clé refusée (HTTP ' . $code . ') : les paiements/envois ne passent plus. Vérifiez la clé dans les réglages de l’hébergeur.', 'level' => 'error'];
    }
    if ($code <= 0 || $code >= 500) {
      return ['at' => $now, 'service' => $svc, 'message' => 'Injoignable' . ($code > 0 ? ' (HTTP ' . $code . ')' : '') . ' : le service est en panne ou bloqué.', 'level' => 'error'];
    }
    return ['at' => $now, 'service' => $svc, 'message' => 'Répond (HTTP ' . $code . ')', 'level' => 'ok'];
  };
  if (function_exists('orolado_oxapay_key') && orolado_oxapay_key() !== '') {
    $rows[] = $judge('Paiement crypto (OxaPay)', $call('https://api.oxapay.com/v1/common/currencies'), false);
  }
  if (function_exists('orolado_flw_secret') && orolado_flw_secret() !== '') {
    $rows[] = $judge('Paiement carte (Flutterwave)', $call('https://api.flutterwave.com/v3/banks/NG', ['Authorization: Bearer ' . orolado_flw_secret()]), true);
  }
  if (function_exists('brevo_api_key') && brevo_api_key() !== '') {
    $rows[] = $judge('E-mails (Brevo)', $call('https://api.brevo.com/v3/account', ['api-key: ' . brevo_api_key()]), true);
  }
  admin_cache_set('service_probes', ['rows' => $rows]);
  return $rows;
}

/**
 * Bouton « À surveiller » : pas des pannes, mais des choses à regarder (retraits qui
 * attendent, gros gains, rendu du jour, trades en retard, e-mails ratés isolés…).
 */
function admin_watch_rows(): array {
  $cached = admin_cache_get('watch', 20);
  if (is_array($cached) && isset($cached['rows'])) return $cached['rows'];
  $rows = [];
  foreach (admin_health_live_checks() as $r) {
    if (!empty($r['watch'])) $rows[] = $r;
  }
  foreach (admin_collect_alerts() as $a) {
    if (($a['level'] ?? '') !== 'error') $rows[] = $a;
  }
  $rank = ['error' => 0, 'warn' => 1];
  usort($rows, static function ($a, $b) use ($rank) {
    $ra = $rank[$a['level'] ?? 'ok'] ?? 2;
    $rb = $rank[$b['level'] ?? 'ok'] ?? 2;
    return $ra <=> $rb ?: strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
  });
  admin_cache_set('watch', ['rows' => $rows]);
  return $rows;
}

/**
 * 2026-10-19 (propriétaire : « quand je valide un retrait, le joueur doit être prévenu, comme les grandes plateformes ») :
 * notification sur ses appareils + e-mail simple (texte seul, arrive dans la boîte principale). Jamais bloquant.
 */
function admin_wd_paid_texts(string $lang, string $amt): array {
  $T = [
    'fr' => ['Retrait envoyé ✅', 'Votre retrait de %s a été validé et envoyé. Merci de jouer sur OROLADO !'],
    'en' => ['Withdrawal sent ✅', 'Your withdrawal of %s has been approved and sent. Thank you for playing on OROLADO!'],
    'es' => ['Retiro enviado ✅', 'Tu retiro de %s fue aprobado y enviado. ¡Gracias por jugar en OROLADO!'],
    'pt' => ['Saque enviado ✅', 'Seu saque de %s foi aprovado e enviado. Obrigado por jogar na OROLADO!'],
    'ar' => ['تم إرسال السحب ✅', 'تمت الموافقة على سحبك بمبلغ %s وإرساله. شكرًا لك على اللعب في OROLADO!'],
    'tr' => ['Çekim gönderildi ✅', '%s tutarındaki çekiminiz onaylandı ve gönderildi. OROLADO\'da oynadığınız için teşekkürler!'],
    'vi' => ['Đã gửi tiền rút ✅', 'Yêu cầu rút %s của bạn đã được duyệt và gửi đi. Cảm ơn bạn đã chơi tại OROLADO!'],
    'id' => ['Penarikan dikirim ✅', 'Penarikan Anda sebesar %s telah disetujui dan dikirim. Terima kasih telah bermain di OROLADO!'],
    'ru' => ['Вывод отправлен ✅', 'Ваш вывод %s одобрен и отправлен. Спасибо, что играете в OROLADO!'],
    'de' => ['Auszahlung gesendet ✅', 'Deine Auszahlung von %s wurde genehmigt und gesendet. Danke, dass du bei OROLADO spielst!'],
    'hi' => ['निकासी भेजी गई ✅', 'आपकी %s की निकासी स्वीकृत होकर भेज दी गई है। OROLADO पर खेलने के लिए धन्यवाद!'],
    'zh' => ['提现已发出 ✅', '您的 %s 提现已批准并发出。感谢您在 OROLADO 游戏！'],
  ];
  $x = $T[$lang] ?? $T['en'];
  return [$x[0], sprintf($x[1], $amt)];
}
function admin_wd_notify_paid(array $db, string $uid, array $row): void {
  $amt = '$' . number_format(abs((float) ($row['amount'] ?? 0)), 2, '.', ' ');
  try {
    $u = (isset($db['users'][$uid]) && is_array($db['users'][$uid])) ? $db['users'][$uid] : [];
    $lang = strtolower(substr((string) ($u['lang'] ?? $u['language'] ?? 'fr'), 0, 2));
    $email = trim((string) ($u['email'] ?? ''));
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !orolado_is_reserved_admin_email($email)) {
      [$t, $b] = admin_wd_paid_texts($lang, $amt);
      $hi = ['fr' => 'Bonjour', 'es' => 'Hola', 'pt' => 'Olá', 'de' => 'Hallo', 'tr' => 'Merhaba', 'id' => 'Halo', 'vi' => 'Xin chào', 'ru' => 'Здравствуйте', 'ar' => 'مرحبًا', 'hi' => 'नमस्ते', 'zh' => '您好'][$lang] ?? 'Hello';
      // 1er retrait payé de ce joueur ? (message spécial, une seule fois)
      $nPaid = 0;
      foreach (($db['withdrawals'] ?? []) as $w) {
        if (is_array($w) && (string) ($w['userId'] ?? '') === $uid && (string) ($w['id'] ?? '') !== (string) ($row['id'] ?? '')
          && in_array(strtolower((string) ($w['status'] ?? '')), ['approved', 'paid', 'completed'], true)) $nPaid++;
      }
      $name = trim((string) ($u['displayName'] ?? $u['name'] ?? ''));
      admin_mail_wd_paid($email, $name, $t, $hi, $b, $nPaid === 0 ? admin_wd_first_text($lang) : '', $lang);
    }
  } catch (Throwable $e) { /* jamais bloquant */ }
  try {
    if (function_exists('push_notify_user')) push_notify_user($uid, static fn(string $l): array => admin_wd_paid_texts($l, $amt), '/');
  } catch (Throwable $e) { /* jamais bloquant */ }
}

/** 2026-10-19 — texte en plus pour le 1er retrait d'un joueur (une seule fois). */
function admin_wd_first_text(string $lang): string {
  $T = [
    'fr' => 'Félicitations pour votre tout premier retrait sur OROLADO ! 🎉 Merci de votre confiance : vos gains arrivent toujours directement chez vous.',
    'en' => 'Congratulations on your very first withdrawal on OROLADO! 🎉 Thank you for your trust: your winnings always come straight to you.',
    'es' => '¡Felicidades por tu primer retiro en OROLADO! 🎉 Gracias por tu confianza: tus ganancias siempre llegan directamente a ti.',
    'pt' => 'Parabéns pelo seu primeiro saque na OROLADO! 🎉 Obrigado pela confiança: seus ganhos chegam sempre direto para você.',
    'ar' => 'تهانينا على أول عملية سحب لك في OROLADO! 🎉 شكرًا لثقتك: أرباحك تصلك دائمًا مباشرة.',
    'tr' => 'OROLADO\'daki ilk çekiminiz için tebrikler! 🎉 Güveniniz için teşekkürler: kazançlarınız her zaman doğrudan size gelir.',
    'vi' => 'Chúc mừng lần rút tiền đầu tiên của bạn tại OROLADO! 🎉 Cảm ơn bạn đã tin tưởng: tiền thắng luôn về thẳng tay bạn.',
    'id' => 'Selamat atas penarikan pertama Anda di OROLADO! 🎉 Terima kasih atas kepercayaan Anda: kemenangan Anda selalu langsung sampai ke Anda.',
    'ru' => 'Поздравляем с первым выводом в OROLADO! 🎉 Спасибо за доверие: ваши выигрыши всегда приходят прямо к вам.',
    'de' => 'Glückwunsch zu deiner allerersten Auszahlung bei OROLADO! 🎉 Danke für dein Vertrauen: Deine Gewinne kommen immer direkt zu dir.',
    'hi' => 'OROLADO पर आपकी पहली निकासी के लिए बधाई! 🎉 भरोसे के लिए धन्यवाद: आपकी जीत हमेशा सीधे आप तक पहुँचती है।',
    'zh' => '恭喜您在 OROLADO 完成首次提现！🎉 感谢您的信任：您的奖金总是直接到账。',
  ];
  return $T[$lang] ?? $T['en'];
}
/** 2026-10-19 (propriétaire : « un vrai mail bien joli, professionnel ») : reçu de retrait sobre (pas de pub, pas de pixel). */
function admin_mail_wd_paid(string $to, string $name, string $subject, string $hi, string $msg, string $first, string $lang): array {
  $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  $who = $name !== '' ? $name : admin_mail_first_name($to);
  $dir = $lang === 'ar' ? 'rtl' : 'ltr';
  $p = static fn(string $t, string $st = ''): string => '<tr><td style="padding:0 28px 12px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:23px;color:#E8EEF9;' . $st . '">' . $t . '</td></tr>';
  $html = '<!doctype html><html dir="' . $dir . '"><body style="margin:0;padding:0;background:#0F0B2A;">' .
    '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0F0B2A;padding:24px 0;"><tr><td align="center">' .
    '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#1B1442;border-radius:16px;overflow:hidden;">' .
    '<tr><td style="padding:22px 28px 6px;font-family:Arial,Helvetica,sans-serif;font-size:22px;font-weight:bold;letter-spacing:3px;color:#FBBF24;">OROLADO</td></tr>' .
    '<tr><td style="padding:6px 28px 18px;font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:bold;color:#4ADE80;">' . $e($subject) . '</td></tr>' .
    $p($e($hi . ($who !== '' ? ' ' . $who : '') . ',')) . $p($e($msg)) .
    ($first !== '' ? $p($e($first), 'color:#FDE68A;') : '') .
    '<tr><td style="padding:10px 28px 26px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:20px;color:#A5B4D8;">OROLADO · <a href="https://orolado.com" style="color:#A5B4D8;">orolado.com</a></td></tr>' .
    '</table></td></tr></table></body></html>';
  $text = $hi . ($who !== '' ? ' ' . $who : '') . ",\n\n" . $msg . ($first !== '' ? "\n\n" . $first : '') . "\n\nOROLADO\nhttps://orolado.com\n";
  if (PHP_SAPI === 'cli' && isset($GLOBALS['OROLADO_FAKE_MAIL']) && is_callable($GLOBALS['OROLADO_FAKE_MAIL'])) return ($GLOBALS['OROLADO_FAKE_MAIL'])($to, $subject, $text);
  // v2955 : même chemin que les codes e-mail (Resend, puis Brevo en secours) — avant : Brevo seul (silencieux si sa clé manque)
  $r = orolado_mail_send($to, $who, $subject, $html, $text);
  if (empty($r['ok'])) error_log('OROLADO mail retrait payé non envoyé : ' . (string) ($r['reason'] ?? '?'));
  return $r;
}

/**
 * 2026-12-05 (propriétaire) — page « 🌍 Pays » de l'admin : d'où vient l'argent RÉEL.
 * Classe les pays des joueurs par total déposé (dépôts réels), pour savoir où la pub est rentable.
 * S'appuie sur admin_profiles() (Supabase + auth), real_deposit_total par compte, indicatif -> pays.
 */
function admin_iso_flag(string $iso): string {
  $iso = strtoupper(trim($iso));
  if (!preg_match('/^[A-Z]{2}$/', $iso)) return '🏳️';
  $a = 0x1F1E6 + (ord($iso[0]) - 65);
  $b = 0x1F1E6 + (ord($iso[1]) - 65);
  return mb_convert_encoding('&#' . $a . ';&#' . $b . ';', 'UTF-8', 'HTML-ENTITIES');
}

function admin_iso_name_fr(string $iso): string {
  $m = [
    'CI' => "Côte d'Ivoire", 'SN' => 'Sénégal', 'ML' => 'Mali', 'BF' => 'Burkina Faso', 'NE' => 'Niger',
    'TG' => 'Togo', 'BJ' => 'Bénin', 'CM' => 'Cameroun', 'GA' => 'Gabon', 'CG' => 'Congo-Brazzaville',
    'CD' => 'RD Congo', 'NG' => 'Nigeria', 'GH' => 'Ghana', 'KE' => 'Kenya', 'UG' => 'Ouganda',
    'RW' => 'Rwanda', 'TZ' => 'Tanzanie', 'ZM' => 'Zambie', 'ZW' => 'Zimbabwe', 'ZA' => 'Afrique du Sud',
    'MA' => 'Maroc', 'DZ' => 'Algérie', 'TN' => 'Tunisie', 'LY' => 'Libye', 'EG' => 'Égypte',
    'GN' => 'Guinée', 'GW' => 'Guinée-Bissau', 'GQ' => 'Guinée équatoriale', 'AO' => 'Angola',
    'CV' => 'Cap-Vert', 'ST' => 'Sao Tomé', 'TD' => 'Tchad', 'CF' => 'Centrafrique', 'SD' => 'Soudan',
    'ET' => 'Éthiopie', 'SO' => 'Somalie', 'DJ' => 'Djibouti', 'BI' => 'Burundi', 'MZ' => 'Mozambique',
    'MG' => 'Madagascar', 'NA' => 'Namibie', 'MW' => 'Malawi', 'LS' => 'Lesotho', 'BW' => 'Botswana',
    'KM' => 'Comores', 'FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'DE' => 'Allemagne',
    'IT' => 'Italie', 'ES' => 'Espagne', 'PT' => 'Portugal', 'GB' => 'Royaume-Uni', 'US' => 'États-Unis',
    'CA' => 'Canada', 'BR' => 'Brésil', 'IN' => 'Inde', 'CN' => 'Chine', 'TR' => 'Turquie',
    'RU' => 'Russie', 'AE' => 'Émirats', 'SA' => 'Arabie saoudite',
  ];
  $iso = strtoupper(trim($iso));
  return $m[$iso] ?? ($iso !== '' ? $iso : 'Inconnu');
}

function admin_pays_payload(array $req): array {
  // 2027-01-02 (propriétaire) : suivi des pubs PAR PAYS sur la période choisie (from / to, Y-m-d, jour UTC = Abidjan ; vide = tout).
  // Par pays : visiteurs, inscrits, NOUVEAUX déposants (1er dépôt de leur vie), déposants, nombre de dépôts, argent, dépôts répétés,
  // retraits payés, bénéfice (dépôts − retraits). cc = un pays → liste de ses joueurs actifs sur la période.
  $re = '/^\d{4}-\d{2}-\d{2}$/';
  $from = preg_match($re, (string) ($req['from'] ?? '')) ? (string) $req['from'] : '';
  $to = preg_match($re, (string) ($req['to'] ?? '')) ? (string) $req['to'] : '';
  if ($from !== '' && $to === '') $to = $from;
  if ($from !== '' && $to < $from) [$from, $to] = [$to, $from];
  $want = strtoupper(preg_replace('/[^A-Za-z?]/', '', (string) ($req['cc'] ?? '')) ?? '');
  $in = static function (string $d) use ($from, $to): bool { return $d !== '' && ($from === '' || ($d >= $from && $d <= $to)); };
  $dayOf = static function ($iso): string { $t = admin_ts((string) $iso); return $t > 0 ? gmdate('Y-m-d', $t) : ''; };
  $profiles = function_exists('admin_profiles') ? admin_profiles() : [];
  $cty = []; $pm = []; $by = [];
  $blank = ['vis' => 0, 'reg' => 0, 'ftd' => [], 'ftdSum' => 0.0, 'dep' => [], 'depN' => 0, 'depSum' => 0.0, 'wd' => [], 'wdN' => 0, 'wdSum' => 0.0];
  $U = [];   // joueurs du pays demandé
  $touch = static function (string $u) use (&$U, &$pm): void { if (!isset($U[$u])) $U[$u] = ['reg' => false, 'ftd' => '', 'depN' => 0, 'depSum' => 0.0, 'meth' => [], 'wdN' => 0, 'wdSum' => 0.0, 'last' => '']; };
  foreach ($profiles as $p) {
    if (!is_array($p)) continue;
    $id = (string) ($p['id'] ?? ''); if ($id === '') continue;
    if ((string) ($p['role'] ?? 'user') === 'admin' || admin_is_house_account($id, $p)) continue;
    $raw = trim((string) ($p['country'] ?? '')); if ($raw === '') $raw = trim((string) ($p['phone'] ?? ''));
    [$iso] = function_exists('admin_match_dial') ? admin_match_dial($raw) : ['', ''];
    $iso = strtoupper((string) $iso); if ($iso === '') $iso = '??';
    $cty[$id] = $iso; $pm[$id] = $p;
    if ($in($dayOf($p['createdAt'] ?? ''))) { $by[$iso] ??= $blank; $by[$iso]['reg']++; if ($iso === $want) { $touch($id); $U[$id]['reg'] = true; } }
  }
  // dépôts payés : 1er dépôt de la vie de chaque joueur, puis ceux de la période
  $first = []; $deps = [];
  foreach (admin_deposits() as $dp) {
    if (!is_array($dp) || !admin_dep_is_paid($dp)) continue;
    $u = (string) ($dp['userId'] ?? ''); if ($u === '' || !isset($cty[$u])) continue;
    $t = admin_ts((string) ($dp['createdAt'] ?? '')); if ($t <= 0) continue;
    if (!isset($first[$u]) || $t < $first[$u][0]) $first[$u] = [$t, max(0.0, (float) ($dp['amount'] ?? 0))];
    $deps[] = [$u, $t, max(0.0, (float) ($dp['amount'] ?? 0)), $dp];
  }
  foreach ($deps as [$u, $t, $amt, $dp]) {
    if (!$in(gmdate('Y-m-d', $t))) continue;
    $iso = $cty[$u]; $by[$iso] ??= $blank;
    $by[$iso]['dep'][$u] = ($by[$iso]['dep'][$u] ?? 0) + 1; $by[$iso]['depN']++; $by[$iso]['depSum'] += $amt;
    if ($first[$u][0] === $t) { $by[$iso]['ftd'][$u] = true; $by[$iso]['ftdSum'] += $amt; }
    if ($iso === $want) {
      $touch($u); $U[$u]['depN']++; $U[$u]['depSum'] += $amt;
      if ($first[$u][0] === $t) $U[$u]['ftd'] = gmdate('c', $t);
      $m = function_exists('admin_dep_channel_row') ? trim(admin_dep_channel_row($dp)) : ''; if ($m !== '') $U[$u]['meth'][$m] = true;
      if (gmdate('c', $t) > $U[$u]['last']) $U[$u]['last'] = gmdate('c', $t);
    }
  }
  foreach (admin_withdrawals() as $w) {
    if (!is_array($w) || !admin_wd_is_paid($w)) continue;
    $u = (string) ($w['userId'] ?? ''); if ($u === '' || !isset($cty[$u])) continue;
    $t = admin_ts(admin_wd_paid_at($w)); if ($t <= 0 || !$in(gmdate('Y-m-d', $t))) continue;
    $iso = $cty[$u]; $by[$iso] ??= $blank; $amt = abs((float) ($w['amount'] ?? 0));
    $by[$iso]['wd'][$u] = true; $by[$iso]['wdN']++; $by[$iso]['wdSum'] += $amt;
    if ($iso === $want) { $touch($u); $U[$u]['wdN']++; $U[$u]['wdSum'] += $amt; }
  }
  // visiteurs : 1 par appareil sur la période, pays de la connexion (data/visits/<jour>/<appareil> = code pays)
  $data = rtrim(orolado_data_dir(), DIRECTORY_SEPARATOR . '/'); $vis = [];
  foreach ((@scandir($data . '/visits') ?: []) as $d) {
    if (!preg_match($re, (string) $d) || !$in((string) $d)) continue;
    foreach ((@scandir($data . '/visits/' . $d) ?: []) as $f) {
      if (!is_string($f) || $f === '.' || $f === '..' || $f === '' || isset($vis[$f])) continue;
      $c = strtoupper(trim((string) @file_get_contents($data . '/visits/' . $d . '/' . $f)));
      $vis[$f] = preg_match('/^[A-Z]{2}$/', $c) ? $c : '??';
    }
  }
  foreach ($vis as $c) { $by[$c] ??= $blank; $by[$c]['vis']++; }
  $T = ['vis' => count($vis), 'reg' => 0, 'ftd' => 0, 'ftdSum' => 0.0, 'depU' => 0, 'depN' => 0, 'depSum' => 0.0, 'rep' => 0, 'wdU' => 0, 'wdN' => 0, 'wdSum' => 0.0];
  $rows = [];
  foreach ($by as $iso => $v) {
    $rep = count(array_filter($v['dep'], static fn($n) => $n >= 2));
    $r = ['iso' => $iso, 'flag' => $iso === '??' ? '🏳️' : admin_iso_flag($iso), 'name' => $iso === '??' ? 'Inconnu' : admin_iso_name_fr($iso),
      'vis' => $v['vis'], 'reg' => $v['reg'], 'ftd' => count($v['ftd']), 'ftdSum' => round($v['ftdSum'], 2), 'depU' => count($v['dep']), 'depN' => $v['depN'],
      'depSum' => round($v['depSum'], 2), 'rep' => $rep, 'wdU' => count($v['wd']), 'wdN' => $v['wdN'], 'wdSum' => round($v['wdSum'], 2), 'profit' => round($v['depSum'] - $v['wdSum'], 2)];
    foreach (['reg', 'ftd', 'ftdSum', 'depU', 'depN', 'depSum', 'rep', 'wdU', 'wdN', 'wdSum'] as $k) $T[$k] += $r[$k];
    if ($r['reg'] || $r['depN'] || $r['wdN'] || $r['vis']) $rows[] = $r;
  }
  $T['profit'] = round($T['depSum'] - $T['wdSum'], 2); foreach (['ftdSum', 'depSum', 'wdSum'] as $k) $T[$k] = round($T[$k], 2);
  usort($rows, static fn($a, $b) => [$b['depSum'], $b['ftd'], $b['reg'], $b['vis']] <=> [$a['depSum'], $a['ftd'], $a['reg'], $a['vis']]);
  $out = ['ok' => true, 'from' => $from, 'to' => $to, 'rows' => $rows, 'tot' => $T,
    'nCountries' => count(array_filter($rows, static fn($r) => $r['iso'] !== '??' && ($r['reg'] || $r['depN'])))];
  if ($want !== '') {
    $list = [];
    foreach ($U as $u => $x) {
      $p = $pm[$u] ?? [];
      $list[] = ['id' => $u, 'pid' => (string) ($p['publicId'] ?? ''), 'name' => (string) ($p['name'] ?? ''), 'email' => (string) ($p['email'] ?? ''),
        'at' => (string) ($p['createdAt'] ?? ''), 'reg' => $x['reg'], 'ftd' => $x['ftd'], 'depN' => $x['depN'], 'depSum' => round($x['depSum'], 2),
        'depAll' => round((float) ($p['depositTotal'] ?? 0), 2), 'meth' => implode(', ', array_keys($x['meth'])), 'wdN' => $x['wdN'], 'wdSum' => round($x['wdSum'], 2),
        'seen' => (string) ($p['lastSeen'] ?? ''), 'trades' => (int) ($p['realTrades'] ?? 0)];
    }
    usort($list, static fn($a, $b) => [$b['depSum'], $b['ftd'] !== '', $b['at']] <=> [$a['depSum'], $a['ftd'] !== '', $a['at']]);
    $out['cc'] = $want; $out['players'] = $list;
  }
  return $out;
}

/**
 * 2026-12-09 (propriétaire, exemple 3 choisi) — page « 📊 Fréquentation » : Aujourd'hui / Hier / 7 jours / 30 jours + jour par jour.
 *  - Visiteurs : appareils qui ont ouvert le site (inscrits ou non), data/visits/<jour>/ (gardé 90 jours, donc vrai aussi pour le passé).
 *    Sur plusieurs jours, un même appareil n'est compté qu'UNE fois.
 *  - Joueurs connectés : comptes inscrits qui ont ouvert le site (data/active/<jour>/, noté depuis le 09/12/2026) + « vu en ligne »
 *    de leur fiche. Avant le début du carnet, un jour passé n'est connu qu'en partie (≥) : le carnet ne garde que la DERNIÈRE visite.
 *  - Nouveaux inscrits, inscrits sans dépôt (parmi eux), 1ers dépôts payés. Comptes admin jamais comptés.
 *  Journée = minuit en Côte d'Ivoire (UTC), comme le reste de l'admin.
 */
function admin_freq_payload(array $req): array {
  $data = rtrim(orolado_data_dir(), DIRECTORY_SEPARATOR . '/');
  $today = gmdate('Y-m-d');
  $days = []; for ($i = 0; $i < 60; $i++) $days[] = gmdate('Y-m-d', time() - $i * 86400); // 2026-12-16 (propriétaire) : 60 jours
  $people = admin_stat_people(admin_profiles());
  $ids = []; foreach ($people as $p) { $id = (string) ($p['id'] ?? ''); if ($id !== '') $ids[$id] = true; }
  $dayOf = static function ($iso): string { $t = admin_ts((string) $iso); return $t > 0 ? gmdate('Y-m-d', $t) : ''; };
  // carnet des joueurs du jour : premier jour tenu
  $actDays = array_values(array_filter((@scandir($data . '/active') ?: []), static fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d)));
  sort($actDays); $actFrom = $actDays[0] ?? $today;
  $vis = []; $con = []; $sig = []; $sigNo = []; $ftd = [];
  foreach ($days as $d) {
    $vis[$d] = [];
    foreach ((@scandir($data . '/visits/' . $d) ?: []) as $f) if (is_string($f) && $f !== '.' && $f !== '..' && $f !== '') $vis[$d][$f] = true; // jour sans dossier : rien (scandir = false)
    $con[$d] = [];
    foreach ((@scandir($data . '/active/' . $d) ?: []) as $f) if (is_string($f) && isset($ids[$f])) $con[$d][$f] = true;
    $sig[$d] = 0; $sigNo[$d] = 0; $ftd[$d] = 0;
  }
  $seenAt = [];
  foreach ($people as $p) {
    $id = (string) ($p['id'] ?? ''); if ($id === '') continue;
    $ls = admin_ts((string) ($p['lastSeen'] ?? ''));
    if ($ls > 0) { $seenAt[$id] = $ls; $d = gmdate('Y-m-d', $ls); if (isset($con[$d])) $con[$d][$id] = true; }
    $cd = $dayOf($p['createdAt'] ?? '');
    if ($cd !== '' && isset($sig[$cd])) { $sig[$cd]++; if ((float) ($p['depositTotal'] ?? 0) <= 0.0001) $sigNo[$cd]++; }
  }
  $first = [];
  // 2026-12-12 (propriétaire) : argent par jour — dépôts payés (somme, nombre, joueurs), retraits payés
  $ds = []; $dn = []; $du = []; $ws = []; foreach ($days as $d) { $ds[$d] = 0.0; $dn[$d] = 0; $du[$d] = []; $ws[$d] = 0.0; }
  foreach (admin_deposits() as $dp) {
    if (!is_array($dp) || !admin_dep_is_paid($dp)) continue;
    $u = (string) ($dp['userId'] ?? ''); if ($u === '' || !isset($ids[$u])) continue;
    $t = admin_ts((string) ($dp['createdAt'] ?? '')); if ($t <= 0) continue;
    if (!isset($first[$u]) || $t < $first[$u]) $first[$u] = $t;
    $d = gmdate('Y-m-d', $t);
    if (isset($ds[$d])) { $ds[$d] += max(0.0, (float) ($dp['amount'] ?? 0)); $dn[$d]++; $du[$d][$u] = true; }
  }
  foreach (admin_withdrawals() as $w) {
    if (!is_array($w) || !admin_wd_is_paid($w)) continue;
    $u = (string) ($w['userId'] ?? ''); if ($u === '' || !isset($ids[$u])) continue;
    $t = admin_ts(admin_wd_paid_at($w)); if ($t <= 0) continue;
    $d = gmdate('Y-m-d', $t);
    if (isset($ws[$d])) $ws[$d] += abs((float) ($w['amount'] ?? 0));
  }
  $depPeople = 0; $depAll = 0.0;
  foreach ($people as $p) { $v = (float) ($p['depositTotal'] ?? 0); if ($v > 0.0001) { $depPeople++; $depAll += $v; } }
  foreach ($first as $t) { $d = gmdate('Y-m-d', $t); if (isset($ftd[$d])) $ftd[$d]++; }
  $noDepAll = 0; foreach ($people as $p) if ((float) ($p['depositTotal'] ?? 0) <= 0.0001) $noDepAll++;
  $rows = [];
  foreach ($days as $d) $rows[] = ['d' => $d, 'v' => count($vis[$d]), 'c' => count($con[$d]), 'cMin' => $d < $actFrom, 's' => $sig[$d], 'sn' => $sigNo[$d], 'f' => $ftd[$d],
    'ds' => round($ds[$d], 2), 'dn' => $dn[$d], 'du' => count($du[$d]), 'ws' => round($ws[$d], 2)];
  $money = static function (array $span) use ($ds, $dn, $du, $ws): array {
    $S = 0.0; $N = 0; $U = []; $W = 0.0;
    foreach ($span as $d) { $S += $ds[$d]; $N += $dn[$d]; $U += $du[$d]; $W += $ws[$d]; }
    $u = count($U);
    return ['ds' => round($S, 2), 'dn' => $N, 'du' => $u, 'ws' => round($W, 2), 'avgDep' => $N > 0 ? round($S / $N, 2) : 0, 'avgPl' => $u > 0 ? round($S / $u, 2) : 0,
      'net' => round($S - $W, 2), 'netPl' => $u > 0 ? round(($S - $W) / $u, 2) : 0];
  };
  $per = static function (int $n) use ($days, $vis, $con, $sig, $sigNo, $ftd, $seenAt, $actFrom, $money): array {
    $span = array_slice($days, 0, $n); $V = []; $C = []; $s = 0; $sn = 0; $f = 0;
    foreach ($span as $d) { $V += $vis[$d]; $C += $con[$d]; $s += $sig[$d]; $sn += $sigNo[$d]; $f += $ftd[$d]; }
    $from = strtotime(end($span) . ' 00:00:00 UTC');
    foreach ($seenAt as $id => $t) if ($t >= $from) $C[$id] = true; // vu au moins une fois dans la période : exact
    return ['v' => count($V), 'c' => count($C), 's' => $s, 'sn' => $sn, 'f' => $f, 'days' => $n, 'conv' => $s > 0 ? round($f * 100 / $s, 1) : 0] + $money($span);
  };
  $y = $rows[1];
  return ['ok' => true, 'online' => function_exists('admin_online_now') ? admin_online_now() : 0, 'noDepAll' => $noDepAll, 'players' => count($people),
    'actFrom' => $actFrom, 'rows' => $rows,
    'depPeople' => $depPeople, 'depAvgLife' => $depPeople > 0 ? round($depAll / $depPeople, 2) : 0,
    'per' => ['today' => $per(1), 'yesterday' => ['v' => $y['v'], 'c' => $y['c'], 'cMin' => $y['cMin'], 's' => $y['s'], 'sn' => $y['sn'], 'f' => $y['f'], 'days' => 1,
      'conv' => $y['s'] > 0 ? round($y['f'] * 100 / $y['s'], 1) : 0] + $money([$days[1]]), 'd7' => $per(7), 'd30' => $per(30)]];
}

/**
 * 2026-12-10 (propriétaire : « Vu aujourd'hui affiche souvent une ancienne date ») — dernière trace d'un joueur (ISO) : la plus récente
 * des dates données ($stamps : vu en ligne, dépôts, retraits, trades…), de « vu en ligne » de ses fiches locales, et du carnet des
 * joueurs du jour (data/active/<jour>/<id>, heure du fichier). '' si rien.
 */
function admin_seen_latest(array $ids, array $stamps): string {
  $best = 0;
  foreach ($stamps as $s) { $t = admin_ts((string) $s); if ($t > $best && $t <= time() + 300) $best = $t; }
  $local = admin_local_db();
  $base = rtrim(orolado_data_dir(), DIRECTORY_SEPARATOR . '/') . '/active/';
  foreach ($ids as $id) {
    $id = (string) $id; if ($id === '') continue;
    $u = $local['users'][$id] ?? null;
    if (is_array($u)) { $t = admin_ts((string) ($u['lastSeen'] ?? '')); if ($t > $best) $best = $t; }
    $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $id) ?? '';
    if ($safe === '') continue;
    for ($i = 0; $i < 90; $i++) {
      $f = $base . gmdate('Y-m-d', time() - $i * 86400) . '/' . $safe;
      if (!is_file($f)) continue;
      $t = (int) @filemtime($f); if ($t > $best) $best = $t;
      break; // le jour le plus récent suffit
    }
  }
  return $best > 0 ? gmdate('c', $best) : '';
}

/** 2026-12-20 — clé « lecture seule » pour Claude (claude_stats.php) : seule l'empreinte est gardée. */
function claude_key_file(): string { return rtrim(orolado_data_dir(), '/') . '/claude_key.json'; }
function claude_key_state(): array {
  $j = json_decode((string) @file_get_contents(claude_key_file()), true);
  return ['hash' => is_array($j) ? (string) ($j['hash'] ?? '') : '', 'at' => is_array($j) ? (string) ($j['at'] ?? '') : ''];
}
function claude_key_new(): string {
  $k = 'oroc_' . bin2hex(random_bytes(24));
  @file_put_contents(claude_key_file(), json_encode(['hash' => hash('sha256', $k), 'at' => date('c')]), LOCK_EX);
  @chmod(claude_key_file(), 0600);
  return $k;
}
function claude_key_del(): void { @unlink(claude_key_file()); }
