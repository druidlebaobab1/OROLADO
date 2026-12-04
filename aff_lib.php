<?php
declare(strict_types=1);
/**
 * Inviter un ami — lien, codes, clics, amis, liste et chiffres de l'affilié.
 * 2026-11-09 (propriétaire : « retirer les anciens systèmes, les 5 % ») : le SEUL gain est la part de revenu
 * (aff_rev_lib.php : 60 % de ce qu'OROLADO gagne réellement sur les amis, à vie, versé 24 h après, argent libre).
 * L'ancien système (5 % du 1er dépôt pour l'ami + 5 % de chaque dépôt pendant 365 jours) est supprimé :
 * plus rien n'est versé ici ; les anciens gains déjà versés restent visibles (journal, totaux).
 *
 * Ne touche à AUCUN chemin de paiement : lit seulement la liste des dépôts confirmés (la même que
 * celle qui autorise les retraits). Versements par orolado_trade_credit_once (une seule fois par
 * référence). Données à part : data/aff/ (fichiers verrouillés).
 * Mode test : seul le compte admin a un lien ; ses propres cadeaux vont sur sa démo.
 * Ouverture à tous : OROLADO_AFF_PUBLIC=1 sur le serveur.
 */

const OROLADO_AFF_PCT = 0.05;

function orolado_aff_public(): bool {
  $v = getenv('OROLADO_AFF_PUBLIC');
  if ($v === false || $v === '') $v = $_ENV['OROLADO_AFF_PUBLIC'] ?? '';
  return (string) $v === '1';
}

function orolado_aff_is_tester(array $user): bool {
  return function_exists('orolado_is_admin_user') && orolado_is_admin_user($user);
}

function orolado_aff_allowed(array $user): bool {
  return orolado_aff_public() || orolado_aff_is_tester($user) || (function_exists('orolado_aff_is_pro') && orolado_aff_is_pro((string) ($user['id'] ?? '')));
}

function orolado_aff_dir(): string {
  $dir = rtrim(orolado_data_dir(), '/\\') . DIRECTORY_SEPARATOR . 'aff';
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  return $dir;
}

/** Fichier JSON sous verrou ; $fn reçoit le contenu par référence. */
function orolado_aff_with(string $name, callable $fn) {
  $fp = @fopen(orolado_aff_dir() . DIRECTORY_SEPARATOR . $name . '.json', 'c+');
  if (!$fp) return null;
  flock($fp, LOCK_EX);
  $st = json_decode(stream_get_contents($fp) ?: '', true);
  if (!is_array($st)) $st = [];
  $before = $st;
  $res = $fn($st);
  if ($st !== $before) {
    rewind($fp);
    ftruncate($fp, 0);
    fwrite($fp, json_encode($st, JSON_UNESCAPED_UNICODE));
    fflush($fp);
  }
  flock($fp, LOCK_UN);
  fclose($fp);
  return $res;
}

function orolado_aff_read(string $name): array {
  $p = orolado_aff_dir() . DIRECTORY_SEPARATOR . $name . '.json';
  if (!is_file($p)) return [];
  $st = json_decode((string) @file_get_contents($p), true);
  return is_array($st) ? $st : [];
}

function orolado_aff_inv_name(string $uid): string { return 'inv_' . hash('sha256', 'aff-inv|' . $uid); }
function orolado_aff_owner_name(string $uid): string { return 'own_' . hash('sha256', 'aff-own|' . $uid); }

/*
 * 2026-11-21 (propriétaire : « les amis de mes affiliés ont disparu de leur page » — l'admin, lui, voyait encore les chiffres).
 * CAUSE : tout ce qui est rangé ici (amis fr_…, compteurs own_…, codes, versements rev_…) porte l'identifiant du joueur AU
 * MOMENT où il a invité (souvent l'id local u_…). Un même joueur peut avoir PLUSIEURS fiches : id local u_… + fiche à son id
 * Supabase (connexion par Supabase, fiche « Trader » créée par un dépôt / un crédit, connexion Google…), ou une 2e fiche au même
 * e-mail. Le jour où sa connexion tombe sur l'autre fiche, la page Invitation lisait les fichiers de CETTE fiche : vides
 * (0 ami, nouveau lien), alors que les amis existaient toujours sous la première.
 * MAINTENANT : toutes les fiches d'une même personne (même id Supabase, même e-mail, champ id) forment un GROUPE, retenu à vie
 * sur le disque (lnk_…, il ne fait que grandir : un lien trouvé une fois n'est jamais perdu). Le groupe a une fiche « maison »
 * (celle qui a ses amis) : son lien, ses codes et ses versements y restent. La page, l'admin et les versements additionnent les
 * amis de TOUTES les fiches du groupe (un ami compté une seule fois) et TOUT ce qui a déjà été versé (jamais payé deux fois).
 */
function orolado_aff_link_name(string $id): string { return 'lnk_' . hash('sha256', 'aff-lnk|' . $id); }

function orolado_aff_is_uuid(string $s): bool {
  return (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $s);
}

/** Fiches locales de la même personne, trouvées par les index (aucun appel réseau) : id, champ id, id Supabase, e-mail. */
function orolado_aff_live_ids(array $db, string $uid): array {
  if ($uid === '') return [];
  $ids = [$uid => true];
  $todo = [$uid];
  $doneSb = []; $doneMail = [];
  for ($round = 0; $todo && $round < 4 && count($ids) < 24; $round++) {
    $next = [];
    foreach ($todo as $id) {
      $sbs = [];
      $mails = [];
      if (orolado_aff_is_uuid($id)) $sbs[] = strtolower($id);
      $u = $db['users'][$id] ?? null;
      if (is_array($u)) {
        $fid = (string) ($u['id'] ?? '');
        if ($fid !== '' && $fid !== $id && is_array($db['users'][$fid] ?? null)) $next[] = $fid;
        $sb = (string) ($u['sbId'] ?? '');
        if (orolado_aff_is_uuid($sb)) $sbs[] = strtolower($sb);
        foreach (['email', 'originalEmail'] as $k) {
          $e = strtolower(trim((string) ($u[$k] ?? '')));
          if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $mails[] = $e;
        }
      }
      foreach (array_unique($sbs) as $sb) {
        if (isset($doneSb[$sb])) continue;
        $doneSb[$sb] = true;
        if (is_array($db['users'][$sb] ?? null)) $next[] = $sb;
        if (function_exists('orolado_users_by_sb')) foreach (orolado_users_by_sb($db, $sb) as $k => $_) $next[] = (string) $k;
      }
      foreach (array_unique($mails) as $e) {
        if (isset($doneMail[$e])) continue;
        $doneMail[$e] = true;
        if (function_exists('orolado_users_by_email')) foreach (orolado_users_by_email($db, $e) as $k => $_) $next[] = (string) $k;
      }
    }
    $todo = [];
    foreach ($next as $n) { if ($n !== '' && !isset($ids[$n])) { $ids[$n] = true; $todo[] = $n; } }
  }
  return array_keys($ids);
}

/** Ids retenus sur le disque pour cette fiche (sans base : historique, compteurs). Toujours avec $uid en premier. */
function orolado_aff_stored_ids(string $uid): array {
  if ($uid === '') return [];
  $st = orolado_aff_read(orolado_aff_link_name($uid));
  $ids = [$uid];
  foreach ((array) ($st['ids'] ?? []) as $x) { $x = (string) $x; if ($x !== '' && !in_array($x, $ids, true)) $ids[] = $x; }
  return $ids;
}

/** La fiche a-t-elle des données d'affiliation (amis, compteurs, versements) ? */
function orolado_aff_has_data(string $id): bool {
  $d = orolado_aff_dir() . DIRECTORY_SEPARATOR;
  $fr = orolado_aff_fr_file($id);
  return (is_file($fr) && (int) @filesize($fr) > 0) || is_file($d . orolado_aff_owner_name($id) . '.json')
    || (function_exists('orolado_aff_rev_name') && is_file($d . orolado_aff_rev_name($id) . '.json'));
}

/** Classement « fiche maison » : celle qui a le plus d'amis, puis le plus de versements, puis des compteurs. */
function orolado_aff_home_score(string $id): array {
  $fr = orolado_aff_fr_file($id);
  $own = orolado_aff_read(orolado_aff_owner_name($id));
  $size = is_file($fr) ? (int) @filesize($fr) : 0;
  if (strpos(json_encode($own) ?: '', '"friends"') !== false) $size += 1000000; // ancien format (amis dans le fichier)
  $wd = function_exists('orolado_aff_rev_name') ? (float) (orolado_aff_read(orolado_aff_rev_name($id))['withdrawn'] ?? 0) : 0.0;
  return [$size, $wd + (float) ($own['earned'] ?? 0), (int) ($own['n'] ?? 0) + (int) ($own['clicks'] ?? 0), $own ? 1 : 0];
}

/**
 * Groupe d'une fiche : ['home' => fiche maison, 'ids' => toutes les fiches (maison d'abord)]. Retenu sur le disque dès qu'il
 * compte plus d'une fiche et que l'une d'elles a des données (écrit seulement s'il change).
 */
function orolado_aff_group(array $db, string $uid, bool $persist = true): array {
  if ($uid === '') return ['home' => '', 'ids' => []];
  $memo = $persist && isset($GLOBALS['OROLADO_AFF_DEPIDX']);
  if ($memo && isset($GLOBALS['OROLADO_AFF_GRP'][$uid])) return $GLOBALS['OROLADO_AFF_GRP'][$uid];
  $ids = [];
  foreach (orolado_aff_live_ids($db, $uid) as $x) $ids[$x] = true;
  $homes = [];
  // Liens déjà retenus (ils ne se perdent jamais, même si une fiche change d'e-mail plus tard).
  $todo = array_keys($ids);
  for ($i = 0; $i < count($todo) && $i < 48; $i++) {
    $st = orolado_aff_read(orolado_aff_link_name($todo[$i]));
    if (!empty($st['home'])) $homes[(string) $st['home']] = true;
    foreach ((array) ($st['ids'] ?? []) as $x) { $x = (string) $x; if ($x !== '' && !isset($ids[$x])) { $ids[$x] = true; $todo[] = $x; } }
  }
  $all = array_keys($ids);
  $cands = $homes ? array_values(array_filter(array_keys($homes), static fn($h) => isset($ids[$h]))) : [];
  if (!$cands) $cands = array_values(array_filter($all, static fn($x) => orolado_aff_has_data($x)));
  $home = $uid;
  if ($cands) {
    $best = null;
    foreach ($cands as $c) { $s = orolado_aff_home_score($c); if ($best === null || $s > $best[0]) $best = [$s, $c]; }
    $home = (string) $best[1];
  }
  $ordered = array_values(array_unique(array_merge([$home], $all)));
  if ($persist && count($ordered) > 1 && ($homes || $cands)) {
    $want = $ordered; sort($want);
    foreach ($ordered as $x) {
      $cur = orolado_aff_read(orolado_aff_link_name($x));
      $have = array_map('strval', (array) ($cur['ids'] ?? [])); sort($have);
      if ($have === $want && (string) ($cur['home'] ?? '') === $home) continue;
      orolado_aff_with(orolado_aff_link_name($x), static function (&$st) use ($want, $home) {
        $prev = array_map('strval', (array) ($st['ids'] ?? []));
        $st['ids'] = array_values(array_unique(array_merge($prev, $want))); // ne fait que grandir
        sort($st['ids']);
        $st['home'] = $home;
        $st['at'] = $st['at'] ?? date('c');
      });
    }
  }
  $res = ['home' => $home, 'ids' => $ordered];
  if ($memo) $GLOBALS['OROLADO_AFF_GRP'][$uid] = $res;
  return $res;
}

function orolado_aff_home(array $db, string $uid): string {
  $h = orolado_aff_group($db, $uid)['home'];
  return $h !== '' ? $h : $uid;
}

/** Ids du groupe (maison d'abord) ; sans base : ceux retenus sur le disque. */
function orolado_aff_group_ids(string $uid, ?array $db = null): array {
  if ($uid === '') return [];
  return $db !== null ? orolado_aff_group($db, $uid)['ids'] : orolado_aff_stored_ids($uid);
}

/** Compteurs et anciens gains (5 %) additionnés sur tout le groupe : clics, earned, log, codes perso. */
function orolado_aff_own_all(string $uid, ?array $db = null): array {
  $out = ['clicks' => 0, 'earned' => 0.0, 'log' => [], 'n' => 0, 'nPaid' => 0];
  $seenRef = [];
  foreach (orolado_aff_group_ids($uid, $db) as $id) {
    orolado_aff_migrate($id);
    $own = orolado_aff_read(orolado_aff_owner_name($id));
    $out['clicks'] += (int) ($own['clicks'] ?? 0);
    $out['earned'] += (float) ($own['earned'] ?? 0);
    $out['n'] += (int) ($own['n'] ?? 0);
    $out['nPaid'] += (int) ($own['nPaid'] ?? 0);
    foreach ((array) ($own['log'] ?? []) as $l) {
      if (!is_array($l)) continue;
      $r = (string) ($l['ref'] ?? '');
      if ($r !== '' && isset($seenRef[$r])) continue;
      if ($r !== '') $seenRef[$r] = true;
      $out['log'][] = $l;
    }
  }
  $out['earned'] = orolado_money($out['earned']);
  return $out;
}

/*
 * 2026-11-11 (propriétaire : « même 10 000, 1 million d'inscrits par un lien, ça doit toujours s'afficher, solide 10-20 ans »)
 * GRANDE ÉCHELLE — avant, la liste des amis était DANS le fichier du parrain : chaque inscription réécrivait tout le
 * fichier (de plus en plus lent), et la page de l'affilié recalculait tout à chaque ouverture (mesuré : 5 000 amis =
 * 18 s → page vide). Maintenant, comme les grandes plateformes :
 *   - fr_<…>.jsonl : un ami = UNE ligne ajoutée à la fin (temps constant, même au millionième) ;
 *   - le fichier du parrain ne garde que des compteurs (n = inscrits, nPaid = ont déposé) ;
 *   - les chiffres de chaque ami (dépôts) sont dans SA fiche d'invitation (inv_…), mise à jour à part ;
 *   - la part de revenu de chaque ami est gardée en mémoire (rc_…) et recalculée seulement s'il a bougé.
 * Les anciens fichiers sont convertis automatiquement, une fois, sans rien perdre (orolado_aff_migrate).
 */
function orolado_aff_fr_file(string $uid): string { return orolado_aff_dir() . DIRECTORY_SEPARATOR . 'fr_' . hash('sha256', 'aff-fr|' . $uid) . '.jsonl'; }

/** Lignes d'amis (une par ami, sans doublon). Une ligne coupée (coupure de courant) est simplement ignorée. */
function orolado_aff_fr_lines(string $uid): array {
  $f = orolado_aff_fr_file($uid);
  if (!is_file($f) || !($fh = @fopen($f, 'r'))) return [];
  $out = []; $seen = [];
  while (($l = fgets($fh)) !== false) {
    $j = json_decode($l, true);
    if (!is_array($j) || !isset($j['u']) || (string) $j['u'] === '' || isset($seen[(string) $j['u']])) continue;
    $seen[(string) $j['u']] = true;
    $out[] = $j;
  }
  fclose($fh);
  return $out;
}

/** Conversion unique d'un ancien fichier de parrain (liste « friends » dedans) vers le fichier d'ajout. */
function orolado_aff_migrate(string $uid): void {
  $p = orolado_aff_dir() . DIRECTORY_SEPARATOR . orolado_aff_owner_name($uid) . '.json';
  if (!is_file($p)) return;
  $raw = (string) @file_get_contents($p);
  if (strpos($raw, '"friends"') === false) return;
  orolado_aff_with(orolado_aff_owner_name($uid), static function (&$own) use ($uid) {
    if (!isset($own['friends']) || !is_array($own['friends'])) return;
    $have = [];
    foreach (orolado_aff_fr_lines($uid) as $l) $have[(string) $l['u']] = true;
    $buf = '';
    foreach ($own['friends'] as $fr) {
      $fu = (string) ($fr['uid'] ?? '');
      if ($fu === '' || isset($have[$fu])) continue;
      $have[$fu] = true;
      // Anciens chiffres gardés tels quels (d = déposé, p = a déposé, k = nombre de dépôts) : jamais perdus.
      $buf .= json_encode(['u' => $fu, 'a' => (string) ($fr['at'] ?? ''), 'i' => (string) ($fr['ip'] ?? ''), 'nm' => (string) ($fr['name'] ?? ''), 'g' => (float) ($fr['gift'] ?? 0),
        'd' => (float) ($fr['deposit'] ?? 0), 'p' => !empty($fr['paid']) ? 1 : 0, 'k' => (int) ($fr['n'] ?? 0)], JSON_UNESCAPED_UNICODE) . "\n";
    }
    if ($buf !== '' && @file_put_contents(orolado_aff_fr_file($uid), $buf, FILE_APPEND | LOCK_EX) === false) return; // réessayé au prochain passage
    $own['n'] = count($have);
    $own['nPaid'] = count(array_filter($own['friends'], static fn($x) => is_array($x) && !empty($x['paid'])));
    $own['friendsMigratedAt'] = date('c');
    unset($own['friends']);
  });
}

/**
 * Lignes d'amis de TOUT le groupe de la fiche (2026-11-21) : un ami n'apparaît qu'une fois. Sans base : fiches retenues
 * sur le disque. Un ami dont les deux fiches seraient reliées (ancien doublon) n'est compté qu'une fois aussi.
 */
function orolado_aff_group_fr_lines(string $uid, ?array $db = null): array {
  $out = []; $seen = [];
  foreach (orolado_aff_group_ids($uid, $db) as $id) {
    orolado_aff_migrate($id);
    foreach (orolado_aff_fr_lines($id) as $l) {
      $fu = (string) $l['u'];
      if (isset($seen[$fu])) continue;
      $seen[$fu] = true;
      $out[] = $l;
    }
  }
  return $out;
}

/** Les amis d'un affilié, même forme qu'avant (uid, at, ip, name, deposit, paid, n, gift). Avec $db : tout son groupe. */
function orolado_aff_friends(string $uid, ?array $db = null): array {
  $out = [];
  foreach (orolado_aff_group_fr_lines($uid, $db) as $l) {
    $fu = (string) $l['u'];
    $inv = orolado_aff_read(orolado_aff_inv_name($fu));
    $deps = is_array($inv['deps'] ?? null) ? $inv['deps'] : [];
    $out[] = ['uid' => $fu, 'name' => (string) ($l['nm'] ?? ''), 'at' => (string) ($l['a'] ?? ''), 'ip' => (string) ($l['i'] ?? ''),
      'code' => (string) ($l['c'] ?? ''), 'gift' => (float) ($l['g'] ?? 0), 'paid' => !empty($inv['friendPaid']) || !empty($l['p']),
      'deposit' => max((float) ($inv['depositTotal'] ?? 0), (float) ($l['d'] ?? 0)), 'n' => max(count($deps), (int) ($l['k'] ?? 0))];
  }
  return $out;
}

/** Compteurs rapides (sans lire la liste) : ['n' => inscrits, 'paid' => ont déposé, 'clicks' => clics]. */
function orolado_aff_counts(string $uid): array {
  $own = orolado_aff_own_all($uid); // 2026-11-21 : toutes les fiches retenues de la même personne
  return ['n' => (int) $own['n'], 'paid' => (int) $own['nPaid'], 'clicks' => (int) $own['clicks']];
}

/** Code d'invitation du joueur : 8 caractères, toujours le même pour lui. */
function orolado_aff_code(string $uid): string {
  $h = strtoupper(base_convert(substr(hash('sha256', 'orolado-ami|' . $uid), 0, 12), 16, 36));
  return str_pad(substr($h, 0, 8), 8, '0', STR_PAD_LEFT);
}

function orolado_aff_clean_code(string $code): string {
  $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
  return strlen($c) === 8 ? $c : '';
}

/** Code normalisé : MAJUSCULES, lettres/chiffres, 3 à 16 caractères (couvre le code par défaut de 8 ET les codes promo personnalisés). */
function orolado_aff_norm_code(string $code): string {
  $c = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
  return (strlen($c) >= 3 && strlen($c) <= 16) ? $c : '';
}

const OROLADO_AFF_MAX_CODES = 5; // codes promo personnalisés max par affilié (demande du propriétaire)
const OROLADO_AFF_MAX_CODES_PRO = 25; // 2026-11-29 (propriétaire) : partenaire pro (site partenaires) → 25 codes au plus

/*
 * 2026-11-29 (propriétaire : « un compte partenaire À PART, comme 1win ») — PARTENAIRE PRO (inscrit sur le site partenaires).
 * Fiche pro_… (dossier data/aff/) : payTo = compte joueur OROLADO qui REÇOIT ses gains (choisi par lui, modifiable), auto =
 * retrait automatique toutes les 24 h, mgr = manager qui l'a invité. Ses gains ne sont JAMAIS versés tout seuls sur son propre
 * compte (orolado_aff_rev_run s'arrête pour lui) : ils restent sur le site partenaires jusqu'à son retrait (partners_lib.php).
 * Rien ici ne paie : lecture / écriture de la fiche seulement. (Nom « pro » : « partner » sert déjà aux comptes démo d'affiliés.)
 */
function orolado_aff_pro_name(string $uid): string { return 'pro_' . hash('sha256', 'aff-pro|' . $uid); }
function orolado_aff_pro_get(string $uid): array { return $uid === '' ? [] : orolado_aff_read(orolado_aff_pro_name($uid)); }
function orolado_aff_is_pro(string $uid, ?array $db = null): bool {
  if ($uid === '') return false;
  if (!empty(orolado_aff_pro_get($uid)['pro'])) return true;
  if ($db !== null) foreach (orolado_aff_group_ids($uid, $db) as $id) if ($id !== $uid && !empty(orolado_aff_pro_get((string) $id)['pro'])) return true;
  return false;
}
/** Compte joueur qui a REÇU des gains de partenaire pro : total reçu (argent libre, retirable sans dépôt ni mise). */
function orolado_aff_rcv_name(string $uid): string { return 'rcv_' . hash('sha256', 'aff-rcv|' . $uid); }
function orolado_aff_received(string $uid): float { return $uid === '' ? 0.0 : orolado_money(orolado_aff_read(orolado_aff_rcv_name($uid))['total'] ?? 0); }
/**
 * 2026-12-01 (propriétaire : « le code par défaut est trop long, 4 suffit ») — CODE COURT du partenaire pro : 4 caractères
 * (lettres et chiffres sans 0/O/1/I/L pour ne pas confondre), tiré au hasard une seule fois, inscrit dans le registre des codes
 * comme tout code (liens /r/CODE et ?ref=CODE, code tapé à l'inscription). L'ancien code de 8 caractères continue de marcher.
 */
const OROLADO_PRO_CODE_ABC = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
function orolado_pro_short_code(string $home): string {
  $pro = orolado_aff_pro_get($home);
  if (empty($pro['pro'])) return '';
  if ((string) ($pro['code'] ?? '') !== '') return (string) $pro['code'];
  $n = strlen(OROLADO_PRO_CODE_ABC);
  for ($i = 0; $i < 80; $i++) {
    $cand = ''; for ($k = 0; $k < 4; $k++) $cand .= OROLADO_PRO_CODE_ABC[random_int(0, $n - 1)];
    if (orolado_aff_code_reserved($cand)) continue;
    $got = false;
    orolado_aff_with('code_' . $cand, static function (&$st) use ($home, &$got) {
      if ((string) ($st['uid'] ?? '') === '' && empty($st['removed'])) { $st = ['uid' => $home, 'at' => date('c'), 'pro' => 1]; $got = true; }
    });
    if (!$got) continue;
    $final = $cand;
    orolado_aff_with(orolado_aff_pro_name($home), static function (&$st) use ($cand, &$final) {
      if ((string) ($st['code'] ?? '') !== '') { $final = (string) $st['code']; return; }
      $st['code'] = $cand;
    });
    return $final;
  }
  return '';
}
function orolado_aff_max_codes(string $uid, ?array $db = null): int { return orolado_aff_is_pro($uid, $db) ? OROLADO_AFF_MAX_CODES_PRO : OROLADO_AFF_MAX_CODES; }

/**
 * Codes de l'affilié : son code par défaut + ses codes promo personnalisés. Avec $db (2026-11-21) : code par défaut de sa fiche
 * maison (le lien qu'il a toujours partagé) et codes perso de toutes ses fiches.
 */
function orolado_aff_codes(string $uid, ?array $db = null): array {
  $home = $db !== null ? orolado_aff_home($db, $uid) : $uid;
  $custom = [];
  foreach (orolado_aff_group_ids($uid, $db) as $id) {
    $own = orolado_aff_read(orolado_aff_owner_name($id));
    foreach ((array) ($own['codes'] ?? []) as $c) { $c = orolado_aff_norm_code((string) $c); if ($c !== '') $custom[$c] = true; }
  }
  $def = orolado_aff_code($home);
  if (!empty(orolado_aff_pro_get($home)['pro'])) { $sc = orolado_pro_short_code($home); if ($sc !== '') $def = $sc; } // 2026-12-01 : partenaire pro = code court
  unset($custom[$def]);
  $off = [];
  foreach (orolado_aff_group_ids($uid, $db) ?: [$uid] as $id) foreach ((array) (orolado_aff_read(orolado_aff_owner_name($id))['codesOff'] ?? []) as $c) { $c = orolado_aff_norm_code((string) $c); if ($c !== '' && !isset($custom[$c])) $off[$c] = true; }
  return ['default' => $def, 'custom' => array_keys($custom), 'off' => array_keys($off), 'max' => orolado_aff_max_codes($home, $db)];
}

/** Code réservé : mots officiels, ou toute imitation du nom OROLADO (chiffres pris pour des lettres compris). */
function orolado_aff_code_reserved(string $code): bool {
  $c = strtoupper($code);
  if (in_array($c, ['ORO', 'ADMIN', 'SUPPORT', 'TEST', 'OFFICIEL', 'OFFICIAL', 'STAFF', 'MODERATEUR', 'MODERATOR'], true)) return true;
  $l = strtr($c, ['0' => 'O', '1' => 'L', '4' => 'A', '3' => 'E', '5' => 'S', '7' => 'T', '8' => 'B', '|' => 'L']);
  $l = preg_replace('/(.)\\1+/', '$1', $l) ?? $l; // OOROLLADO → OROLADO
  foreach (['ROLAD', 'ORLAD', 'OROLA', 'ORLADO'] as $w) if (strpos($l, $w) !== false) return true;
  return false;
}

/** Crée un code promo personnalisé (max OROLADO_AFF_MAX_CODES). Retour: ['ok'=>bool,'code'=>..,'reason'=>..]. */
function orolado_aff_code_create(array $db, string $uid, string $raw): array {
  $u = $db['users'][$uid] ?? null;
  if (!is_array($u) || !orolado_aff_allowed($u + ['id' => $uid])) return ['ok' => false, 'reason' => 'not_allowed'];
  $code = orolado_aff_norm_code($raw);
  // 2026-11-13 (propriétaire : « on ne doit pas pouvoir créer A ou AB ») : comme les grandes plateformes, 4 à 16 lettres / chiffres
  if ($code === '' || strlen($code) < 4) return ['ok' => false, 'reason' => 'bad'];
  // 2026-11-21 : le code est rangé sur la fiche maison de la personne (là où sont ses amis), quelle que soit la fiche connectée.
  $grp = orolado_aff_group($db, $uid);
  $home = $grp['home'] !== '' ? $grp['home'] : $uid;
  if ($code === orolado_aff_code($home) || $code === orolado_aff_code($uid) || $code === (string) (orolado_aff_pro_get($home)['code'] ?? '')) return ['ok' => false, 'reason' => 'default'];
  // 2026-11-13 (propriétaire) : le nom OROLADO (et ses imitations : 0ROLAD0, ROLADO, OROLAD…) est réservé à l'admin.
  if (($u['role'] ?? '') !== 'admin' && orolado_aff_code_reserved($code)) return ['ok' => false, 'reason' => 'reserved'];
  $cur = orolado_aff_codes($uid, $db);
  if (in_array($code, $cur['custom'], true)) return ['ok' => true, 'code' => $code]; // déjà à lui
  if (count($cur['custom']) >= (int) $cur['max']) return ['ok' => false, 'reason' => 'max'];
  $taken = false;
  $mine = $grp['ids'] ?: [$uid];
  orolado_aff_with('code_' . $code, static function (&$st) use ($home, $mine, &$taken) {
    $owner = (string) ($st['uid'] ?? '');
    // 2026-12-01 (propriétaire : « un code déjà utilisé, côté invitation ou côté partenaires, personne d'autre ne doit pouvoir le
    // recréer ») : un code libéré par l'ancienne suppression (« removed ») reste pris pour toujours.
    if ($owner === '' && !empty($st['removed'])) { $taken = true; }
    else if ($owner === '') { $st = ['uid' => $home, 'custom' => true, 'at' => date('c')]; }
    else if (!in_array($owner, $mine, true)) { $taken = true; }
  });
  if ($taken) return ['ok' => false, 'reason' => 'taken'];
  $maxC = (int) $cur['max'];
  orolado_aff_with(orolado_aff_owner_name($home), static function (&$st) use ($code, $maxC) {
    if (!isset($st['codes']) || !is_array($st['codes'])) $st['codes'] = [];
    if (!in_array($code, $st['codes'], true)) $st['codes'][] = $code;
    $st['codes'] = array_slice($st['codes'], 0, $maxC);
    if (isset($st['codesOff']) && is_array($st['codesOff'])) $st['codesOff'] = array_values(array_diff($st['codesOff'], [$code])); // rétabli
  });
  orolado_aff_with('code_' . $code, static function (&$st) { unset($st['off'], $st['offAt']); });
  return ['ok' => true, 'code' => $code];
}

/** Supprime un code promo personnalisé (et le libère s'il appartient bien à cet affilié). */
function orolado_aff_code_delete(string $uid, string $raw, ?array $db = null): array {
  $code = orolado_aff_norm_code($raw);
  if ($code === '') return ['ok' => false, 'reason' => 'bad'];
  $mine = orolado_aff_group_ids($uid, $db) ?: [$uid]; // 2026-11-21 : le code peut être rangé sur une autre fiche de la personne
  foreach ($mine as $id) {
    if (!is_file(orolado_aff_dir() . DIRECTORY_SEPARATOR . orolado_aff_owner_name($id) . '.json')) continue;
    orolado_aff_with(orolado_aff_owner_name($id), static function (&$st) use ($code) {
      if (isset($st['codes']) && is_array($st['codes'])) $st['codes'] = array_values(array_filter($st['codes'], static fn($c) => orolado_aff_norm_code((string) $c) !== $code));
    });
  }
  // 2026-12-01 (propriétaire : « tout doit rester à vie ») : un code supprimé reste À LUI pour toujours (jamais repris par un
  // autre, les joueurs qui le tapent encore lui reviennent) ; il est seulement rangé dans « codes supprimés » et peut être rétabli.
  $home = $db !== null && function_exists('orolado_aff_home') ? orolado_aff_home($db, $uid) : $uid;
  orolado_aff_with('code_' . $code, static function (&$st) use ($mine) {
    if (in_array((string) ($st['uid'] ?? ''), $mine, true)) { $st['off'] = 1; $st['offAt'] = date('c'); }
  });
  orolado_aff_with(orolado_aff_owner_name($home), static function (&$st) use ($code) {
    if (!isset($st['codesOff']) || !is_array($st['codesOff'])) $st['codesOff'] = [];
    if (!in_array($code, $st['codesOff'], true)) $st['codesOff'][] = $code;
    $st['codesOff'] = array_slice($st['codesOff'], -200);
  });
  return ['ok' => true];
}

/** Enregistre le code du joueur (pour retrouver qui invite à partir du lien). */
function orolado_aff_register_code(string $uid): string {
  $code = orolado_aff_code($uid);
  orolado_aff_with('code_' . $code, static function (&$st) use ($uid) {
    if (empty($st['uid'])) $st = ['uid' => $uid, 'at' => date('c')];
  });
  return $code;
}

function orolado_aff_client_ip(): string {
  $ip = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '');
  return substr(preg_replace('/[^0-9a-fA-F:.]/', '', $ip) ?? '', 0, 64);
}

/** E-mail « de base » : minuscules, sans « +étiquette » ; Gmail : sans les points (jean.d+2@gmail.com = jeand@gmail.com). */
function orolado_aff_email_key(string $email): string {
  $e = strtolower(trim($email));
  $at = strrpos($e, '@');
  if ($at === false || $at === 0) return '';
  $local = substr($e, 0, $at);
  $dom = substr($e, $at + 1);
  $plus = strpos($local, '+');
  if ($plus !== false) $local = substr($local, 0, $plus);
  if ($dom === 'googlemail.com') $dom = 'gmail.com';
  if ($dom === 'gmail.com') $local = str_replace('.', '', $local);
  return $local === '' ? '' : $local . '@' . $dom;
}

/**
 * 2026-11-20 (revue) : le nouveau compte est-il la MÊME personne que celui qui invite ? (2e compte pour toucher
 * 60 % de ses propres pertes.) Oui si : comptes liés (même coffre / même e-mail), même e-mail de base
 * (alias Gmail « + » ou points), ou même téléphone (identifiant d'appareil du site). Jamais l'adresse IP seule
 * (une même IP est partagée par des milliers de joueurs chez les opérateurs mobiles).
 */
function orolado_aff_same_person(array $db, string $a, string $b): bool {
  if ($a === '' || $b === '') return false;
  if ($a === $b) return true;
  if (function_exists('orolado_linked_balance_ids')) {
    if (in_array($b, orolado_linked_balance_ids($db, $a), true) || in_array($a, orolado_linked_balance_ids($db, $b), true)) return true;
  }
  $ua = $db['users'][$a] ?? null;
  $ub = $db['users'][$b] ?? null;
  if (!is_array($ua) || !is_array($ub)) return false;
  $ea = orolado_aff_email_key((string) ($ua['email'] ?? ''));
  if ($ea !== '' && $ea === orolado_aff_email_key((string) ($ub['email'] ?? ''))) return true;
  $da = array_filter((array) ($ua['devices'] ?? []), static fn($d) => is_string($d) && $d !== '');
  $dbv = array_filter((array) ($ub['devices'] ?? []), static fn($d) => is_string($d) && $d !== '');
  return (bool) array_intersect($da, $dbv);
}

/* 2026-12-01 (propriétaire : « je me suis inscrit avec mon code promo, rien dans mon tableau ; il faut la cause exacte ») :
   une inscription avec un code VALIDE mais NON comptée est notée avec sa raison (fichier refused_<partenaire>.jsonl, à vie) :
   le partenaire la voit dans son tableau de bord, l'admin dans la fiche complète. Raisons : device = même téléphone que le
   partenaire (ou que son compte de réception), same = même personne (même e-mail, comptes liés), already = joueur déjà relié
   à quelqu'un, other = compte du partenaire bloqué / non autorisé. Rien n'est payé dans ces cas (protection contre la triche). */
function orolado_aff_same_why(array $db, string $a, string $b): string {
  $ua = $db['users'][$a] ?? null; $ub = $db['users'][$b] ?? null;
  if (is_array($ua) && is_array($ub)) {
    $ea = orolado_aff_email_key((string) ($ua['email'] ?? ''));
    $linked = function_exists('orolado_linked_balance_ids') && (in_array($b, orolado_linked_balance_ids($db, $a), true) || in_array($a, orolado_linked_balance_ids($db, $b), true));
    if (!$linked && !($ea !== '' && $ea === orolado_aff_email_key((string) ($ub['email'] ?? '')))) {
      $da = array_filter((array) ($ua['devices'] ?? []), static fn($d) => is_string($d) && $d !== '');
      $dbv = array_filter((array) ($ub['devices'] ?? []), static fn($d) => is_string($d) && $d !== '');
      if (array_intersect($da, $dbv)) return 'device';
    }
  }
  return 'same';
}
function orolado_aff_refused(string $inviter, string $newUid, string $code, string $why, array $db): bool {
  $GLOBALS['OROLADO_AFF_WHY'] = $why;
  if ($inviter === '' || $newUid === '' || !empty($GLOBALS['OROLADO_AFF_DRY'])) return false;
  $f = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'refused_' . preg_replace('/[^A-Za-z0-9_-]/', '', $inviter) . '.jsonl';
  $nm = (string) ($db['users'][$newUid]['displayName'] ?? '');
  @file_put_contents($f, json_encode(['u' => $newUid, 'a' => date('c'), 'c' => $code, 'w' => $why, 'nm' => $nm], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
  return false;
}
/** Dernières inscriptions refusées pour ce partenaire (toutes ses fiches), plus récentes d'abord. */
function orolado_aff_refused_list(array $db, string $uid, int $max = 50): array {
  $out = [];
  foreach (orolado_aff_group($db, $uid, false)['ids'] ?: [$uid] as $id) {
    $f = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'refused_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $id) . '.jsonl';
    if (!is_file($f)) continue;
    foreach ((array) @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { $v = json_decode((string) $l, true); if (is_array($v)) $out[] = $v; }
  }
  $seen = []; $res = [];
  usort($out, static fn($x, $y) => strcmp((string) ($y['a'] ?? ''), (string) ($x['a'] ?? '')));
  foreach ($out as $v) { $k = (string) ($v['u'] ?? ''); if ($k === '' || isset($seen[$k])) continue; $seen[$k] = 1; $res[] = $v; if (count($res) >= $max) break; }
  return $res;
}

/**
 * À l'inscription d'un NOUVEAU compte avec un lien d'ami : relie le nouveau joueur à celui qui invite.
 * Refusé : code inconnu, soi-même, compte qui invite introuvable / bloqué / non autorisé, déjà relié.
 */
function orolado_aff_attach(array $db, string $newUid, string $code): bool {
  $code = orolado_aff_norm_code($code); // accepte le code par défaut (8) ET les codes promo personnalisés
  $GLOBALS['OROLADO_AFF_WHY'] = '';
  if ($code === '' || $newUid === '') { $GLOBALS['OROLADO_AFF_WHY'] = 'nocode'; return false; }
  $cf = orolado_aff_read('code_' . $code);
  $codeOwner = empty($cf['off']) ? (string) ($cf['uid'] ?? '') : ''; // code supprimé (rangé, toujours réservé) : n'invite plus
  if ($codeOwner === '' || $codeOwner === $newUid) { $GLOBALS['OROLADO_AFF_WHY'] = ($cf['uid'] ?? '') === '' ? 'nocode' : (!empty($cf['off']) ? 'off' : 'same'); return false; }
  // 2026-11-21 : l'ami est rangé sur la fiche MAISON de celui qui invite (là où sont déjà ses autres amis), même si le code
  // a été créé depuis une autre de ses fiches. Jamais chez soi-même, quelle que soit la fiche.
  $grpI = orolado_aff_group($db, $codeOwner);
  $inviter = $grpI['home'] !== '' ? $grpI['home'] : $codeOwner;
  if (in_array($newUid, $grpI['ids'], true)) return orolado_aff_refused($inviter, $newUid, $code, 'same', $db);
  $iu = $db['users'][$inviter] ?? ($db['users'][$codeOwner] ?? null);
  if (!is_array($iu) || !orolado_aff_allowed($iu + ['id' => $inviter])) return orolado_aff_refused($inviter, $newUid, $code, 'other', $db);
  if (function_exists('orolado_user_block_kind') && (orolado_user_block_kind($db, $inviter) !== '' || orolado_user_block_kind($db, $codeOwner) !== '')) return orolado_aff_refused($inviter, $newUid, $code, 'other', $db);
  if (orolado_aff_same_person($db, $codeOwner, $newUid) || ($inviter !== $codeOwner && orolado_aff_same_person($db, $inviter, $newUid))) return orolado_aff_refused($inviter, $newUid, $code, orolado_aff_same_why($db, $inviter, $newUid), $db); // s'inviter soi-même avec un 2e compte : refusé
  // 2026-12-01 (propriétaire : « que ça ne mélange pas ») : un PARTENAIRE PRO ne s'amène pas lui-même par le compte joueur où il reçoit
  // ses gains (même personne : même e-mail de base, même téléphone, comptes liés).
  $proI = orolado_aff_pro_get($inviter);
  if (!empty($proI['pro']) && (string) ($proI['payTo'] ?? '') !== '' && orolado_aff_same_person($db, (string) $proI['payTo'], $newUid)) return orolado_aff_refused($inviter, $newUid, $code, orolado_aff_same_why($db, (string) $proI['payTo'], $newUid), $db);
  // Relié UNE fois à vie pour la PERSONNE : si une autre fiche du nouveau joueur est déjà reliée, on ne relie pas une 2e fois.
  foreach (orolado_aff_live_ids($db, $newUid) as $nid) {
    if ($nid !== $newUid && !empty(orolado_aff_read(orolado_aff_inv_name($nid))['inviter'])) return orolado_aff_refused($inviter, $newUid, $code, 'already', $db);
  }
  if (!empty($GLOBALS['OROLADO_AFF_DRY'])) { $GLOBALS['OROLADO_AFF_WHY'] = 'ok'; return true; } // vérification admin : rien n'est écrit
  $ip = orolado_aff_client_ip();
  orolado_aff_migrate($inviter);
  $name = (string) ($db['users'][$newUid]['displayName'] ?? '');
  // La fiche d'invitation de l'ami (verrouillée) décide : relié UNE seule fois, à vie. La ligne d'ami est ajoutée
  // pendant ce verrou (jamais deux lignes pour le même ami, même si 2 requêtes arrivent ensemble).
  $ok = orolado_aff_with(orolado_aff_inv_name($newUid), static function (&$st) use ($inviter, $code, $ip, $newUid, $name) {
    if (!empty($st['inviter'])) return false;
    $line = json_encode(['u' => $newUid, 'a' => date('c'), 'i' => $ip, 'c' => $code, 'nm' => $name], JSON_UNESCAPED_UNICODE) . "\n";
    if (@file_put_contents(orolado_aff_fr_file($inviter), $line, FILE_APPEND | LOCK_EX) === false) return false;
    $st = ['inviter' => $inviter, 'code' => $code, 'at' => date('c'), 'ip' => $ip, 'paid' => false];
    return true;
  });
  if (!$ok) return false;
  // Compteurs du parrain (petit fichier) + index des affiliés (ajout d'une ligne, une seule fois par affilié).
  orolado_aff_with(orolado_aff_owner_name($inviter), static function (&$own) use ($inviter) {
    $own['n'] = (int) ($own['n'] ?? 0) + 1;
    $own['lastAt'] = date('c');
    if (empty($own['listed'])) {
      $own['listed'] = 1;
      @file_put_contents(orolado_aff_dir() . DIRECTORY_SEPARATOR . 'index_aff.jsonl', json_encode($inviter) . "\n", FILE_APPEND | LOCK_EX);
    }
  });
  return true;
}

/** Ce joueur a-t-il invité au moins un ami ? (pour le petit badge 🤝 dans l'admin). */
function orolado_aff_is_affiliate(string $uid, ?array $db = null): bool {
  if ($uid === '') return false;
  if (orolado_aff_counts($uid)['n'] > 0) return true;
  return $db !== null && orolado_aff_group_fr_lines($uid, $db) !== []; // 2026-11-21 : amis rangés sous une autre de ses fiches
}

/** Liste des uid affiliés connus (index). Les anciens (avant l'index) sont ajoutés à la volée par l'admin. */
function orolado_aff_index_ids(): array {
  $st = orolado_aff_read('index_aff'); // ancien index (avant 2026-11-11)
  $ids = is_array($st['ids'] ?? null) ? array_map('strval', $st['ids']) : [];
  $f = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'index_aff.jsonl';
  if (is_file($f)) foreach ((array) @file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) { $v = json_decode((string) $l, true); if (is_string($v) && $v !== '') $ids[] = $v; }
  return array_values(array_unique($ids));
}

/** Map uid filleul → uid parrain (joueurs venus par un lien/code d'affiliation). Pour les petits signes admin. */
function orolado_aff_referred_map(): array {
  // Ancien index global (plus écrit depuis 2026-11-11 : il grossissait à chaque inscription du site). Pour un joueur
  // précis, la vérité est sa fiche d'invitation : orolado_aff_read(orolado_aff_inv_name($uid))['inviter'].
  $st = orolado_aff_read('index_referred');
  $map = is_array($st['by'] ?? null) ? $st['by'] : [];
  foreach (orolado_aff_index_ids() as $aid) { orolado_aff_migrate($aid); foreach (orolado_aff_fr_lines($aid) as $l) $map[(string) $l['u']] = $aid; }
  return $map;
}

/**
 * v2492 — dépôts rangés par joueur. Utilisé SEULEMENT pendant le calcul de la page Invitation (affStatus) :
 * avant, toute la liste des dépôts du site était relue pour chaque ami (très lent avec des milliers d'amis).
 * Partout ailleurs (dépôt, webhook…), la liste fraîche est toujours relue.
 */
function orolado_aff_build_deposit_index(array $db): array {
  $idx = [];
  foreach ((array) ($db['deposits'] ?? []) as $d) {
    if (!is_array($d)) continue;
    $u = (string) ($d['userId'] ?? $d['user_id'] ?? '');
    if ($u !== '') $idx[$u][] = $d;
  }
  return $idx;
}

/** Vrais dépôts confirmés du joueur (pas les bonus admin / défi / cadeaux), du plus ancien au plus récent. */
function orolado_aff_real_deposits(array $db, string $uid): array {
  $ids = function_exists('orolado_linked_balance_ids') ? orolado_linked_balance_ids($db, $uid) : [$uid];
  if (!$ids) $ids = [$uid];
  $list = [];
  $seen = [];
  $mine = [];
  $idx = $GLOBALS['OROLADO_AFF_DEPIDX'] ?? null;
  if (is_array($idx)) { foreach ($ids as $oneId) foreach ($idx[(string) $oneId] ?? [] as $d) $mine[] = $d; }
  else $mine = (array) ($db['deposits'] ?? []);
  foreach ($mine as $d) {
    if (!is_array($d)) continue;
    if (!in_array((string) ($d['userId'] ?? $d['user_id'] ?? ''), $ids, true)) continue;
    $st = strtoupper((string) ($d['status'] ?? ''));
    if ($st !== 'COMPLETED' && $st !== 'PAID') continue;
    $id = (string) ($d['id'] ?? $d['ref'] ?? '');
    if ($id === '' || isset($seen[$id])) continue;
    if (strtolower((string) ($d['operator'] ?? '')) === 'admin' || str_starts_with($id, 'adm_')) continue;
    $amt = orolado_money($d['amount'] ?? 0);
    if ($amt <= 0.009) continue;
    $seen[$id] = true;
    $at = (string) ($d['paidAt'] ?? $d['createdAt'] ?? $d['at'] ?? '');
    $list[] = ['id' => $id, 'amount' => $amt, 'at' => $at, 'ts' => $at !== '' ? (int) strtotime($at) : 0];
  }
  // 2026-12-04 (propriétaire, audit « ce genre de soucis ») : un dépôt PAYÉ peut n'exister que dans la base en ligne (Supabase),
  // comme pour le joueur ORO-507123. Avant, il n'était pas compté : le partenaire touchait 0 $ sur ce joueur. On l'ajoute, mais
  // JAMAIS deux fois : un dépôt déjà présent dans le journal du serveur (même id ou même référence, QUEL QUE SOIT son état,
  // ex. annulé par l'admin) garde la version du serveur. Bonus / cadeaux / tournoi (admin) jamais comptés. Base en ligne
  // injoignable → comme avant (rien d'ajouté).
  foreach ($ids as $oneId) {
    foreach (orolado_aff_sb_deposits_for((string) $oneId) as $r) {
      $id = (string) ($r['id'] ?? '');
      $rf = (string) ($r['reference'] ?? '');
      if ($id === '' || isset($seen[$id]) || ($rf !== '' && isset($seen[$rf]))) continue;
      // Présent au serveur : compté (payé), ou refusé / annulé → jamais repris d'ici. Seul un dépôt resté « en attente » au
      // serveur alors que la base en ligne l'a PAYÉ (argent bien arrivé sur le solde) est compté depuis la base en ligne.
      $loc = orolado_aff_local_dep_known($db, $id) ?? ($rf !== '' ? orolado_aff_local_dep_known($db, $rf) : null);
      if ($loc !== null && !in_array($loc, ['', 'PENDING', 'CREATED', 'INITIATED', 'PROCESSING', 'WAITING', 'NEW'], true)) continue;
      $st = strtoupper((string) ($r['status'] ?? ''));
      if ($st !== 'COMPLETED' && $st !== 'PAID') continue;
      if (strtolower((string) ($r['operator'] ?? '')) === 'admin' || preg_match('/^(adm|top|aff|defi|gift)_/i', $id) || preg_match('/^(adm|top|aff|defi|gift)_/i', $rf)) continue;
      $amt = orolado_money($r['amount'] ?? 0);
      if ($amt <= 0.009) continue;
      $seen[$id] = true;
      if ($rf !== '') $seen[$rf] = true;
      $at = (string) ($r['completed_at'] ?? '') ?: (string) ($r['created_at'] ?? '');
      $list[] = ['id' => $id, 'amount' => $amt, 'at' => $at, 'ts' => $at !== '' ? (int) strtotime($at) : 0, 'sb' => 1];
    }
  }
  usort($list, static fn($x, $y) => $x['ts'] <=> $y['ts'] ?: strcmp($x['id'], $y['id']));
  return $list;
}

/** État (en majuscules) de ce dépôt (id ou référence) dans le journal du serveur, null s'il n'y est pas. (gardé pendant la requête) */
function orolado_aff_local_dep_known(array $db, string $key): ?string {
  $deps = (array) ($db['deposits'] ?? []);
  $sig = count($deps) . '|' . (string) (end($deps)['id'] ?? '');
  if (($GLOBALS['OROLADO_AFF_LOCALDEP']['sig'] ?? null) !== $sig) {
    $set = [];
    foreach ($deps as $d) {
      if (!is_array($d)) continue;
      $st = strtoupper((string) ($d['status'] ?? ''));
      foreach (['id', 'ref', 'reference'] as $k) {
        $v = strtolower((string) ($d[$k] ?? ''));
        if ($v === '') continue;
        if (!isset($set[$v]) || in_array($st, ['COMPLETED', 'PAID'], true)) $set[$v] = $st; // une ligne payée l'emporte
      }
    }
    $GLOBALS['OROLADO_AFF_LOCALDEP'] = ['sig' => $sig, 'set' => $set];
  }
  return $GLOBALS['OROLADO_AFF_LOCALDEP']['set'][strtolower($key)] ?? null;
}

/**
 * Dépôts payés d'un joueur dans la base en ligne (Supabase), par l'id de son solde (UUID). Pendant un calcul de groupe
 * (index de la requête) : UNE lecture de toute la liste, gardée 10 min ; sinon une lecture par joueur gardée 5 min.
 * Aucune erreur ne remonte : base injoignable → liste vide (le calcul reste comme avant).
 */
function orolado_aff_sb_deposits_for(string $id): array {
  if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) return [];
  if (!function_exists('supabase_admin_headers') || !function_exists('supabase_http') || !function_exists('supabase_project_url')) return [];
  $id = strtolower($id);
  if (isset($GLOBALS['OROLADO_AFF_DEPIDX'])) {
    $all = orolado_aff_sb_deposits_all();
    return is_array($all) ? (array) ($all[$id] ?? []) : []; // panne pendant un calcul de groupe : jamais des centaines de lectures
  }
  if (isset($GLOBALS['OROLADO_AFF_SBONE'][$id])) return $GLOBALS['OROLADO_AFF_SBONE'][$id];
  $cf = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'sbdep_' . substr(hash('sha256', 'sbdep|' . $id), 0, 32) . '.json';
  $c = json_decode((string) @file_get_contents($cf), true);
  if (is_array($c) && is_array($c['r'] ?? null) && time() - (int) ($c['at'] ?? 0) < 300) return $GLOBALS['OROLADO_AFF_SBONE'][$id] = $c['r'];
  $rows = null;
  try {
    $hdrs = supabase_admin_headers();
    $url = rtrim(supabase_project_url(), '/');
    if ($hdrs && $url !== '') $rows = supabase_http($url . '/rest/v1/deposits?user_id=eq.' . rawurlencode($id) . '&status=in.(COMPLETED,PAID)&amount=gt.0&select=id,user_id,amount,status,operator,reference,created_at,completed_at&order=created_at.asc&limit=1000', $hdrs);
  } catch (Throwable $e) { $rows = null; }
  if (!is_array($rows)) {
    $old = is_array($c) && is_array($c['r'] ?? null) ? $c['r'] : [];
    return $GLOBALS['OROLADO_AFF_SBONE'][$id] = $old; // panne : dernière liste connue (ou rien)
  }
  $rows = array_values(array_filter($rows, 'is_array'));
  @file_put_contents($cf, json_encode(['at' => time(), 'r' => $rows], JSON_UNESCAPED_UNICODE), LOCK_EX);
  return $GLOBALS['OROLADO_AFF_SBONE'][$id] = $rows;
}

/** Tous les dépôts payés de la base en ligne, rangés par UUID (une lecture par 10 min ; null si jamais lisible). */
function orolado_aff_sb_deposits_all(): ?array {
  if (array_key_exists('OROLADO_AFF_SBALL', $GLOBALS)) return $GLOBALS['OROLADO_AFF_SBALL'];
  $cf = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'sbdep_all.json';
  $c = json_decode((string) @file_get_contents($cf), true);
  if (is_array($c) && is_array($c['by'] ?? null) && time() - (int) ($c['at'] ?? 0) < 600) return $GLOBALS['OROLADO_AFF_SBALL'] = $c['by'];
  $by = [];
  $ok = false;
  try {
    $hdrs = supabase_admin_headers();
    $url = rtrim(supabase_project_url(), '/');
    if ($hdrs && $url !== '') {
      for ($page = 0; $page < 200; $page++) {
        $rows = supabase_http($url . '/rest/v1/deposits?status=in.(COMPLETED,PAID)&amount=gt.0&select=id,user_id,amount,status,operator,reference,created_at,completed_at&order=created_at.asc,id.asc&limit=1000&offset=' . ($page * 1000), $hdrs);
        if (!is_array($rows)) { $ok = false; break; }
        foreach ($rows as $r) { if (is_array($r) && ($u = strtolower((string) ($r['user_id'] ?? ''))) !== '') $by[$u][] = $r; }
        $ok = true;
        if (count($rows) < 1000) break;
      }
    }
  } catch (Throwable $e) { $ok = false; }
  if (!$ok) {
    $old = is_array($c) && is_array($c['by'] ?? null) ? $c['by'] : null;
    return $GLOBALS['OROLADO_AFF_SBALL'] = $old; // panne : dernière liste connue, sinon lecture joueur par joueur
  }
  @file_put_contents($cf, json_encode(['at' => time(), 'by' => $by], JSON_UNESCAPED_UNICODE), LOCK_EX);
  return $GLOBALS['OROLADO_AFF_SBALL'] = $by;
}
function orolado_aff_pay_uuid(array $db, string $uid): string {
  $payId = function_exists('orolado_balance_uuid') ? orolado_balance_uuid($db, $uid) : '';
  if (!preg_match(OROLADO_UUID_RE, $payId) && function_exists('orolado_ensure_balance_uuid')) $payId = (string) orolado_ensure_balance_uuid($uid, null);
  return preg_match(OROLADO_UUID_RE, $payId) ? $payId : '';
}

/** Cadeau de l'ami : bonus (opérateur admin) → règle « miser ×2 avant retrait ». Une seule fois. */
function orolado_aff_pay_friend(array $db, string $uid, float $gift, string $ref, string $note = 'Cadeau invitation'): bool {
  $payId = orolado_aff_pay_uuid($db, $uid);
  if ($payId === '') return false;
  $got = orolado_trade_credit_once($payId, $ref, $gift);
  if ($got === null) return false;
  with_db_lock(static function ($box) use ($uid, $gift, $ref, $got, $note) {
    $locked =& $box->db;
    foreach (($locked['deposits'] ?? []) as $d) {
      if (is_array($d) && (string) ($d['id'] ?? '') === $ref) return ['ok' => true, 'skip_write' => true];
    }
    if (!isset($locked['deposits']) || !is_array($locked['deposits'])) $locked['deposits'] = [];
    $locked['deposits'][] = [
      'id' => $ref, 'ref' => $ref, 'userId' => $uid, 'amount' => $gift, 'status' => 'COMPLETED',
      'operator' => 'admin', 'createdAt' => date('c'), 'paidAt' => date('c'), 'note' => $note, 'motif' => $note,
    ];
    if (isset($locked['users'][$uid]) && is_array($locked['users'][$uid])) {
      $u =& $locked['users'][$uid];
      $u['realDepositTotal'] = orolado_money(($u['realDepositTotal'] ?? 0) + $gift);
      $u['requiredWagering'] = orolado_money($u['realDepositTotal'] * 2);
      $u['wagerLock'] = orolado_money(($u['wagerLock'] ?? 0) + $gift);
      $u['wagerNeed'] = orolado_money(($u['wagerNeed'] ?? 0) + $gift * 2);
      if (!isset($u['transactions']) || !is_array($u['transactions'])) $u['transactions'] = [];
      array_unshift($u['transactions'], ['id' => $ref, 'at' => date('c'), 'type' => 'deposit', 'amount' => $gift, 'note' => $note, 'mode' => 'real', 'status' => 'COMPLETED']);
      $u['transactions'] = array_slice($u['transactions'], 0, 80);
      unset($u);
    }
    if (!isset($locked['vault'][$uid]) || !is_array($locked['vault'][$uid])) $locked['vault'][$uid] = ['demo' => 1000000, 'real' => 0];
    $locked['vault'][$uid]['real'] = $got;
    return ['ok' => true];
  });
  if (function_exists('supabase_insert_deposit')) {
    supabase_insert_deposit(['id' => $ref, 'user_id' => $payId, 'amount' => $gift, 'status' => 'COMPLETED', 'operator' => 'admin', 'reference' => $ref]);
  }
  return true;
}

/** Part de celui qui invite : LIBRE (comme un gain), aucune ligne de dépôt → rien à miser. Une seule fois. */
function orolado_aff_pay_inviter(array $db, string $uid, float $gift, string $ref, string $note = 'Invitation ami'): bool {
  $user = $db['users'][$uid] ?? [];
  if (is_array($user) && orolado_aff_is_tester($user + ['id' => $uid])) {
    // Compte admin (mode test) : sur sa démo, jamais d'argent réel.
    $done = with_db_lock(static function ($box) use ($uid, $gift) {
      if (!isset($box->db['vault'][$uid]) || !is_array($box->db['vault'][$uid])) $box->db['vault'][$uid] = ['demo' => 0, 'real' => 0];
      $box->db['vault'][$uid]['demo'] = orolado_money(($box->db['vault'][$uid]['demo'] ?? 0) + $gift);
      return ['ok' => true];
    });
    return !empty($done['ok']);
  }
  $payId = orolado_aff_pay_uuid($db, $uid);
  if ($payId === '') return false;
  $got = orolado_trade_credit_once($payId, $ref, $gift);
  if ($got === null) return false;
  with_db_lock(static function ($box) use ($uid, $gift, $ref, $got, $note) {
    $locked =& $box->db;
    if (isset($locked['users'][$uid]) && is_array($locked['users'][$uid])) {
      $u =& $locked['users'][$uid];
      if (!isset($u['transactions']) || !is_array($u['transactions'])) $u['transactions'] = [];
      foreach ($u['transactions'] as $t) if (is_array($t) && ($t['id'] ?? '') === $ref) return ['ok' => true, 'skip_write' => true];
      array_unshift($u['transactions'], ['id' => $ref, 'at' => date('c'), 'type' => 'bonus', 'amount' => $gift, 'note' => $note, 'mode' => 'real', 'status' => 'COMPLETED']);
      $u['transactions'] = array_slice($u['transactions'], 0, 80);
      unset($u);
    }
    if (!isset($locked['vault'][$uid]) || !is_array($locked['vault'][$uid])) $locked['vault'][$uid] = ['demo' => 1000000, 'real' => 0];
    $locked['vault'][$uid]['real'] = $got;
    return ['ok' => true];
  });
  return true;
}

/**
 * Note les vrais dépôts de l'ami (pour les chiffres de l'affilié). Ne verse plus rien (ancien 5 % supprimé).
 */
const OROLADO_AFF_DAYS = 365;

function orolado_aff_gift(float $amount): float {
  return orolado_money(floor($amount * OROLADO_AFF_PCT * 100 + 0.0001) / 100);
}

function orolado_aff_settle(array $db, string $friendUid): ?array {
  $inv = orolado_aff_read(orolado_aff_inv_name($friendUid));
  if (empty($inv['inviter'])) return null;
  $deps = orolado_aff_real_deposits($db, $friendUid);
  if (!$deps) return $inv;
  // Plus de limite « 365 jours » (ancien système) : tous les dépôts de l'ami sont notés, à vie.
  $end = PHP_INT_MAX;
  $todo = false;
  if (empty($inv['friendPaid'])) $todo = true;
  foreach ($deps as $d) {
    if ($d['ts'] > 0 && $d['ts'] <= $end && empty($inv['deps'][$d['id']]['paid'])) $todo = true;
  }
  if (!$todo) return $inv;
  $inviter = (string) $inv['inviter'];
  // 2026-11-09 (propriétaire : « retirer les anciens systèmes, les 5 % ») — l'ancien système 5 % est SUPPRIMÉ.
  // Le seul gain de celui qui invite est la part de revenu (aff_rev_lib.php : 60 % de la marge réelle, à vie).
  // Ici on ne verse PLUS RIEN (ni 5 % à l'ami sur son 1er dépôt, ni 5 % par dépôt à celui qui invite) :
  // on note seulement les dépôts de l'ami (pour les chiffres affichés). Les anciens 5 % déjà versés restent au journal.
  $became = false; // 1er dépôt de cet ami → compteur « ont déposé » du parrain +1 (une seule fois)
  $res = orolado_aff_with(orolado_aff_inv_name($friendUid), static function (&$st) use ($deps, $end, &$became) {
    if (!isset($st['deps']) || !is_array($st['deps'])) $st['deps'] = [];
    if (empty($st['friendPaid'])) {
      $became = true;
      $st['friendPaid'] = true;
      $st['friendGift'] = (float) ($st['friendGift'] ?? 0);
      $st['friendDeposit'] = $deps[0]['amount'];
    }
    foreach ($deps as $d) {
      if ($d['ts'] <= 0 || $d['ts'] > $end) continue;
      if (!empty($st['deps'][$d['id']]['paid'])) continue;
      $st['deps'][$d['id']] = ['amount' => $d['amount'], 'gift' => 0.0, 'paid' => true, 'at' => date('c')];
    }
    $earned = 0.0;
    $total = 0.0;
    foreach ($st['deps'] as $row) { $earned += (float) ($row['gift'] ?? 0); $total += (float) ($row['amount'] ?? 0); }
    $st['earned'] = orolado_money($earned);
    $st['depositTotal'] = orolado_money($total);
    $st['paid'] = !empty($st['friendPaid']);
    return $st;
  });
  if (!is_array($res)) return $inv;
  $newPays = (array) ($res['newPays'] ?? []);
  if ($newPays) orolado_aff_with(orolado_aff_inv_name($friendUid), static function (&$st) { unset($st['newPays']); });
  unset($res['newPays']);
  // 2026-11-11 : chez le parrain, seulement le compteur (les chiffres de l'ami restent dans SA fiche : plus de
  // réécriture du gros fichier du parrain à chaque dépôt d'ami).
  if ($became) {
    $inviter = orolado_aff_home($db, $inviter); // 2026-11-21 : compteur sur la fiche maison de celui qui invite
    orolado_aff_migrate($inviter);
    orolado_aff_with(orolado_aff_owner_name($inviter), static function (&$own) { $own['nPaid'] = (int) ($own['nPaid'] ?? 0) + 1; });
  }
  return $res;
}

/** Ce que voit le joueur : son lien, ses amis, ses gains ; et s'il a été invité, son cadeau. */
function orolado_aff_status(array $db, array $user, array $opts = []): array {
  $sessUid = (string) ($user['id'] ?? '');
  // 2026-11-09 : le seul pourcentage affiché est celui de la part de revenu (60 %), plus l'ancien 5 %.
  $out = ['ok' => true, 'enabled' => false, 'pct' => (int) round((function_exists('orolado_aff_rev_pct') ? orolado_aff_rev_pct() : 0.6) * 100)];
  // 2026-11-21 (propriétaire : « les amis ont disparu ») : la connexion peut tomber sur une AUTRE fiche du même joueur
  // (id Supabase / 2e fiche au même e-mail). Tout se lit sur sa fiche MAISON et sur toutes ses fiches (voir orolado_aff_group).
  $grp = $sessUid !== '' ? orolado_aff_group($db, $sessUid) : ['home' => '', 'ids' => []];
  $uid = $grp['home'] !== '' ? $grp['home'] : $sessUid;
  // Côté ami invité : vérifier / verser son cadeau (même si le Portail ne lui est pas encore ouvert).
  $invUid = $sessUid;
  foreach ($grp['ids'] as $gid) { if (!empty(orolado_aff_read(orolado_aff_inv_name($gid))['inviter'])) { $invUid = $gid; break; } }
  $inv = $invUid !== '' ? orolado_aff_settle($db, $invUid) : null;
  if (is_array($inv) && !empty($inv['inviter'])) {
    $out['invited'] = ['paid' => !empty($inv['paid']), 'gift' => orolado_money($inv['friendGift'] ?? 0)];
    if (!empty($inv['justPaid'])) {
      $out['invited']['justPaid'] = true;
      orolado_aff_with(orolado_aff_inv_name($invUid), static function (&$st) { unset($st['justPaid']); });
    }
  }
  if ($uid === '' || !orolado_aff_allowed($user)) return $out;
  $code = orolado_aff_register_code($uid);
  $friends = orolado_aff_friends($uid, $db);
  $own = orolado_aff_own_all($uid, $db);
  // Tous les amis (à vie, plus de limite d'un an) : on note leurs nouveaux dépôts au passage.
  orolado_aff_build_indexes($db);
  $changed = false;
  foreach ($friends as $f) {
    $t = (int) strtotime((string) ($f['at'] ?? ''));
    if (!empty($f['uid']) && $t > 0) {
      // v2492 : on ne rouvre le fichier de l'ami QUE s'il a un dépôt pas encore payé (avant : à chaque fois, lent).
      $fd = orolado_aff_real_deposits($db, (string) $f['uid']);
      if (!$fd) continue;
      $inWin = 0;
      foreach ($fd as $d1) if ($d1['ts'] > 0) $inWin++;
      if (!empty($f['paid']) && isset($f['n']) && (int) $f['n'] >= $inWin) continue;
      orolado_aff_settle($db, (string) $f['uid']);
      $changed = true;
    }
  }
  if ($changed) { $friends = orolado_aff_friends($uid, $db); $own = orolado_aff_own_all($uid, $db); }
  $out['enabled'] = true;
  $out['code'] = $code;
  // 2026-11-13 (propriétaire) : un code « OROLADO… » créé par un joueur AVANT la règle est retiré (seul l'admin peut l'avoir).
  if (($user['role'] ?? '') !== 'admin') foreach (orolado_aff_codes($uid, $db)['custom'] as $cR) if (orolado_aff_code_reserved($cR)) orolado_aff_code_delete($uid, $cR, $db);
  $out['codes'] = orolado_aff_codes($uid, $db); // code par défaut + codes promo personnalisés (max 5)
  $out['now'] = time();
  $out['clicks'] = (int) ($own['clicks'] ?? 0);
  $out['friends'] = count($friends);
  $out['deposited'] = count(array_filter($friends, static fn($f) => !empty($f['paid'])));
  $played = 0;
  $total = 0.0;
  $list = [];
  $depCount = 0;
  // Part de revenu (NGR) : gain par ami = pct × ce qu'OROLADO a gardé sur lui. Calculé une fois ici.
  $revOn2 = function_exists('orolado_aff_rev_enabled') && orolado_aff_rev_enabled();
  $revPct2 = $revOn2 && function_exists('orolado_aff_rev_pct_for') ? orolado_aff_rev_pct_for(function_exists('orolado_aff_home') ? orolado_aff_home($db, $uid) : $uid) : 0.0;
  $ngrByUid = []; $extByUid = [];
  // 2026-11-11 (grande échelle) : très gros affilié → derniers chiffres calculés affichés TOUT DE SUITE ;
  // le recalcul complet (et le versement) se fait après la réponse, en arrière-plan (orolado_aff_bg_refresh).
  $bigCache = null;
  if ($revOn2 && count($friends) > OROLADO_AFF_BIG) {
    $bc = orolado_aff_read('agg_' . hash('sha256', 'aff-agg|' . $uid));
    // Servi tant qu'il a moins d'1 h (recalculé en arrière-plan dès qu'il a plus de 45 s) ; au-delà, recalcul immédiat.
    if (!empty($bc['at']) && time() - (int) $bc['at'] < 3600 && is_array($bc['agg'] ?? null) && is_array($bc['wallet'] ?? null)) {
      $bigCache = $bc;
      if (time() - (int) $bc['at'] > 45) register_shutdown_function(static function () use ($uid) { orolado_aff_bg_refresh($uid); });
    }
  }
  if ($revOn2 && function_exists('orolado_aff_rev_aggregate')) {
    foreach ((array) (($bigCache ? $bigCache['agg'] : orolado_aff_rev_aggregate($db, $uid))['friends'] ?? []) as $fr) {
      $kf = (string) ($fr['uid'] ?? '');
      $ngrByUid[$kf] = (float) ($fr['ngr'] ?? 0);
      $extByUid[$kf] = ['staked' => (float) ($fr['staked'] ?? 0), 'ngrAll' => (float) ($fr['ngrAll'] ?? ($fr['ngr'] ?? 0))]; // 2026-11-08 : misé, en attente
    }
  }
  $onlineN = 0; $act7N = 0;
  foreach ($friends as $f) {
    $fu = $db['users'][(string) ($f['uid'] ?? '')] ?? [];
    $realTrades = (int) ($fu['realTrades'] ?? 0);
    if ($realTrades > 0) $played++;
    // 2026-11-12 (propriétaire) : ami en ligne (vu il y a moins de 3 min) / actif sur 7 jours — affichage seulement
    $seenT = (int) strtotime((string) ($fu['lastSeen'] ?? '')); $onF = $seenT > 0 && time() - $seenT < 180;
    if ($onF) $onlineN++;
    if ($seenT > 0 && time() - $seenT < 7 * 86400) $act7N++;
    $total += (float) ($f['deposit'] ?? 0);
    $t = (int) strtotime((string) ($f['at'] ?? ''));
    // v2489 : nombre de dépôts de l'ami (affichage seulement, lu dans son fichier d'invitation).
    $nDep = (int) ($f['n'] ?? 0);
    $fuid = (string) ($f['uid'] ?? '');
    $ngrF = $revOn2 ? (float) ($ngrByUid[$fuid] ?? 0) : 0.0;
    $giftF = $revOn2 ? orolado_money(max(0.0, $revPct2 * $ngrF) + (float) ($f['gift'] ?? 0)) : orolado_money($f['gift'] ?? 0); // 2026-11-08 : + l'ancien 5 % déjà versé sur cet ami
    $list[] = [
      'id' => (string) ($fu['publicId'] ?? 'ORO-??????'), 'uid' => $fuid,
      'at' => $t,
      'deposit' => orolado_money($f['deposit'] ?? 0),
      'gift' => $giftF,
      'ngr' => orolado_money($ngrF),
      'n' => $nDep,
      'played' => $realTrades > 0 || (($extByUid[$fuid]['staked'] ?? 0) > 0),
      'on' => $onF ? 1 : 0,
      'seen' => $seenT > 0 ? $seenT : 0, // v3701 : dernière visite (filtres Actifs / Inactifs du portail) — affichage seulement
      'staked' => orolado_money($extByUid[$fuid]['staked'] ?? 0),
      'pend' => $revOn2 ? orolado_money(max(0.0, $revPct2 * (float) ($extByUid[$fuid]['ngrAll'] ?? 0) - max(0.0, $revPct2 * $ngrF))) : 0.0,
    ];
    $depCount += $nDep;
  }
  usort($list, static fn($x, $y) => $y['at'] <=> $x['at']);
  // v2777 (propriétaire) : AFFICHAGE seulement — l'ami se montre avec son identifiant unique R… (comme partout)
  $rid = [];
  if (is_file(__DIR__ . '/live_lib.php')) { require_once __DIR__ . '/live_lib.php'; try { $rid = live_rids_for(array_column($list, 'uid')); } catch (Throwable $e) { $rid = []; } }
  foreach ($list as &$row) { if (!empty($rid[$row['uid']])) $row['id'] = (string) $rid[$row['uid']]; unset($row['uid']); }
  unset($row);
  $out['played'] = $played;
  $out['online'] = $onlineN; $out['act7'] = $act7N;
  $out['total'] = orolado_money($total);
  $out['earned'] = orolado_money($own['earned'] ?? 0);
  // v2492 (audit, accord du propriétaire) : AUCUNE limite d'amis. Les totaux de chaque période (Aujourd'hui,
  // 7 jours, 30 jours, Tout) sont comptés ici sur TOUS les amis, à l'heure du téléphone ; la liste envoyée garde
  // les 2 000 plus récents (léger pour le téléphone) et la recherche (ORO-…) cherche parmi TOUS les amis.
  // Anciens amis (avant v2492) : leur nombre de dépôts est recopié une fois chez le parrain (affichage).
  $out['depCount'] = $depCount;
  $tz = max(-840, min(840, (int) ($opts['tz'] ?? 0)));
  $nowT = time();
  $mid = intdiv($nowT - $tz * 60, 86400) * 86400 + $tz * 60;
  $froms = ['day' => $mid, 'week' => $mid - 6 * 86400, 'month' => $mid - 29 * 86400, 'all' => 0];
  $per = [];
  foreach ($froms as $pk => $from) $per[$pk] = ['from' => $from, 'signed' => 0, 'paid' => 0, 'dep' => 0.0, 'n' => 0, 'big' => 0.0, 'gain' => 0.0];
  foreach ($list as $row) {
    foreach ($froms as $pk => $from) {
      if ($row['at'] < $from) continue;
      $per[$pk]['signed']++;
      if ($row['deposit'] > 0) {
        $per[$pk]['paid']++;
        $per[$pk]['dep'] += $row['deposit'];
        $per[$pk]['n'] += $row['n'];
        if ($row['deposit'] > $per[$pk]['big']) $per[$pk]['big'] = $row['deposit'];
      }
    }
  }
  foreach ((array) ($own['log'] ?? []) as $l) {
    $ts = (int) strtotime((string) ($l['at'] ?? ''));
    $amt = (float) ($l['amount'] ?? 0);
    if ($ts <= 0 || $amt <= 0) continue;
    foreach ($froms as $pk => $from) if ($pk !== 'all' && $ts >= $from) $per[$pk]['gain'] += $amt;
  }
  $per['all']['gain'] = (float) ($own['earned'] ?? 0);
  foreach ($per as $pk => $p) { $per[$pk]['dep'] = orolado_money($p['dep']); $per[$pk]['big'] = orolado_money($p['big']); $per[$pk]['gain'] = orolado_money($p['gain']); }
  $out['periods'] = $per;
  $out['more'] = count($list) > 2000;
  $q = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($opts['q'] ?? '')));
  if ($q !== '') {
    $found = [];
    foreach ($list as $row) {
      if (strpos(preg_replace('/[^A-Z0-9]/', '', strtoupper($row['id'])), $q) !== false) { $found[] = $row; if (count($found) >= 200) break; }
    }
    $out['found'] = $found;
  }
  $out['list'] = array_slice($list, 0, 2000);
  // v2491 : gains de celui qui invite, date par date (pour le petit graphique ; affichage seulement).
  $gains = [];
  foreach ((array) ($own['log'] ?? []) as $l) {
    $ts = (int) strtotime((string) ($l['at'] ?? ''));
    $amt = (float) ($l['amount'] ?? 0);
    if ($ts > 0 && $amt > 0) { $h = intdiv($ts, 3600) * 3600; $gains[$h] = ($gains[$h] ?? 0) + $amt; }
  }
  // v2492 : regroupés par heure (tous les gains depuis le début, sans limite de nombre).
  ksort($gains);
  $out['gains'] = [];
  foreach ($gains as $h => $sumH) $out['gains'][] = [$h, orolado_money($sumH)];
  // v2026-10-31 — PART DE REVENU (NGR) : si le drapeau est actif, le gain de l'affilié n'est plus
  // « 5 % des dépôts » mais « 60 % de ce qu'OROLADO garde ». On verse le dû (argent libre) et on
  // expose le portefeuille au portail. Le reste (lien, amis, clics) ne change pas.
  if (function_exists('orolado_aff_rev_enabled') && orolado_aff_rev_enabled()) {
    $rev = $bigCache ? $bigCache['wallet'] : orolado_aff_rev_run($db, $uid);
    if (!$bigCache && count($friends) > OROLADO_AFF_BIG) orolado_aff_agg_save($uid, orolado_aff_rev_aggregate($db, $uid), $rev);
    $out['rev'] = [
      'on' => true,
      'pct' => (int) ($rev['pct'] ?? 60),
      'holdH' => (int) ($rev['holdH'] ?? 24),
      'ngr' => orolado_money($rev['ngr'] ?? 0),
      'entitled' => orolado_money($rev['entitled'] ?? 0),
      'paid' => orolado_money($rev['withdrawn'] ?? 0),       // total déjà versé (argent libre)
      'balance' => orolado_money($rev['balance'] ?? 0),       // peut être négatif (report)
      'withdrawable' => orolado_money($rev['withdrawable'] ?? 0),
      'minWithdraw' => orolado_money($rev['minWithdraw'] ?? 1),
      // 2026-11-08 (propriétaire : « plusieurs cases importantes pour les affiliés ») :
      'pending' => orolado_money($rev['pending'] ?? 0),   // en attente : versé après le délai
      'staked' => orolado_money($rev['staked'] ?? 0),     // total misé en argent réel par les amis
      'active' => (int) ($rev['active'] ?? 0),            // amis qui ont joué en argent réel
      'log' => array_map(static fn($l) => ['a' => orolado_money($l['amount'] ?? 0), 't' => (int) strtotime((string) ($l['at'] ?? ''))], (array) ($rev['log'] ?? [])),
    ];
    if (!empty($rev['justPaid'])) $out['rev']['justPaid'] = orolado_money($rev['justPaid']);
    // 2026-11-08 (propriétaire : « même les anciens affiliés voient leurs résultats ») : ce qu'ils ont gagné avec l'ancien
    // système (5 % des dépôts, déjà versé) s'ajoute au total versé, aux périodes et aux derniers versements.
    $oldPaid = orolado_money($own['earned'] ?? 0);
    $oldLog = array_values(array_filter((array) ($own['log'] ?? []), static fn($l) => is_array($l) && (float) ($l['amount'] ?? 0) > 0));
    $out['rev']['oldPaid'] = $oldPaid;
    $out['rev']['paid60'] = $out['rev']['paid'];
    $out['rev']['paid'] = orolado_money($out['rev']['paid'] + $oldPaid);
    $mergedLog = array_merge($out['rev']['log'], array_map(static fn($l) => ['a' => orolado_money($l['amount'] ?? 0), 't' => (int) strtotime((string) ($l['at'] ?? ''))], $oldLog));
    usort($mergedLog, static fn($x, $y) => $y['t'] <=> $x['t']);
    $out['rev']['log'] = array_slice($mergedLog, 0, 10);
    $out['pct'] = $out['rev']['pct'];
    $out['earned'] = $out['rev']['paid'];
    // Détail : on remplace les gains de l'ancien modèle 5 % par le versé réel (part de revenu),
    // pour que « Tu as gagné » soit cohérent partout (plus de vieux chiffres 5 %).
    $out['gains'] = [];
    if (isset($out['periods']) && is_array($out['periods'])) {
      // 2026-11-08 : gains de chaque période = versements réels (60 %) de cette période (avant : 0 sauf « Tout »)
      $revLog = function_exists('orolado_aff_rev_log_all') ? orolado_aff_rev_log_all($uid, $db) : [];
      foreach ($out['periods'] as $pk => $pv) {
        if ($pk === 'all') { $out['periods'][$pk]['gain'] = $out['rev']['paid']; continue; }
        $g = 0.0;
        foreach (array_merge($revLog, $oldLog) as $l) { $ts = (int) strtotime((string) ($l['at'] ?? '')); if ($ts >= (int) ($pv['from'] ?? 0)) $g += (float) ($l['amount'] ?? 0); }
        $out['periods'][$pk]['gain'] = orolado_money($g);
      }
    }
    // 2026-11-09 : petit graphique « Tes gains » de la page Voir plus = vrais versements (60 % + anciens gains déjà versés).
    $revLogAll = function_exists('orolado_aff_rev_log_all') ? orolado_aff_rev_log_all($uid, $db) : [];
    $gains = [];
    foreach (array_merge($revLogAll, $oldLog) as $l) {
      $ts = (int) strtotime((string) ($l['at'] ?? ''));
      $amt = (float) ($l['amount'] ?? 0);
      if ($ts > 0 && $amt > 0) { $h = intdiv($ts, 3600) * 3600; $gains[$h] = ($gains[$h] ?? 0) + $amt; }
    }
    ksort($gains);
    foreach ($gains as $h => $sumH) $out['gains'][] = [$h, orolado_money($sumH)];
  }
  orolado_aff_clear_indexes();
  return $out;
}

/**
 * 2026-11-11 : index construits UNE fois par requête (dépôts, retraits, ordres par joueur). Avant, chaque ami relisait
 * TOUTE la liste du site (retraits, ordres) : 5 000 amis = des millions de lectures.
 */
const OROLADO_AFF_BIG = 1500; // au-delà : chiffres de la page servis depuis le dernier calcul (recalcul en arrière-plan, ~1 min de retard)

function orolado_aff_agg_save(string $uid, array $agg, array $wallet): void {
  unset($wallet['justPaid'], $wallet['friends']); // le détail par ami est déjà dans $agg
  orolado_aff_with('agg_' . hash('sha256', 'aff-agg|' . $uid), static function (&$st) use ($agg, $wallet) { $st = ['at' => time(), 'agg' => $agg, 'wallet' => $wallet]; });
}

/** Lecture seule (admin, pages) : portefeuille 60 % d'un affilié ; très gros affilié → dernier calcul (< 1 h). */
function orolado_aff_rev_wallet_view(array $db, string $uid): array {
  $uid = orolado_aff_home($db, $uid); // 2026-11-21 : fiche maison de la personne
  if (orolado_aff_counts($uid)['n'] > OROLADO_AFF_BIG) {
    $bc = orolado_aff_read('agg_' . hash('sha256', 'aff-agg|' . $uid));
    if (!empty($bc['at']) && time() - (int) $bc['at'] < 3600 && is_array($bc['wallet'] ?? null)) {
      if (time() - (int) $bc['at'] > 45) register_shutdown_function(static function () use ($uid) { orolado_aff_bg_refresh($uid); });
      return $bc['wallet'] + ['friends' => (array) ($bc['agg']['friends'] ?? []), 'friendsCount' => (int) ($bc['agg']['count'] ?? 0)];
    }
  }
  return orolado_aff_rev_wallet($db, $uid);
}

/** Recalcul complet d'un gros affilié APRÈS la réponse (le joueur n'attend pas). Un seul à la fois par affilié. */
function orolado_aff_bg_refresh(string $uid): void {
  $lk = @fopen(orolado_aff_dir() . DIRECTORY_SEPARATOR . 'agg_' . substr(hash('sha256', $uid), 0, 16) . '.lock', 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return; }
  try {
    if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
    @set_time_limit(300);
    $db = load_db(orolado_data_file());
    orolado_aff_build_indexes($db);
    $w = orolado_aff_rev_run($db, $uid);
    orolado_aff_agg_save($uid, orolado_aff_rev_aggregate($db, $uid), $w);
  } catch (Throwable $e) {
    error_log('OROLADO aff bg ' . $e->getMessage());
  } finally {
    orolado_aff_clear_indexes();
    flock($lk, LOCK_UN); fclose($lk);
  }
}

function orolado_aff_build_indexes(array $db): void {
  orolado_aff_clear_indexes();
  $GLOBALS['OROLADO_AFF_DEPIDX'] = orolado_aff_build_deposit_index($db);
  $wd = [];
  foreach ((array) ($db['withdrawals'] ?? []) as $w) { if (!is_array($w)) continue; $u = (string) ($w['userId'] ?? $w['user_id'] ?? ''); if ($u !== '') $wd[$u][] = $w; }
  $GLOBALS['OROLADO_AFF_WDIDX'] = $wd;
  $od = [];
  foreach ((array) ($db['orders'] ?? []) as $o) { if (!is_array($o)) continue; $u = (string) ($o['userId'] ?? $o['user_id'] ?? ''); if ($u !== '') $od[$u][] = $o; }
  $GLOBALS['OROLADO_AFF_ORDIDX'] = $od;
}

function orolado_aff_clear_indexes(): void {
  unset($GLOBALS['OROLADO_AFF_DEPIDX'], $GLOBALS['OROLADO_AFF_WDIDX'], $GLOBALS['OROLADO_AFF_ORDIDX'], $GLOBALS['OROLADO_AFF_PARTNER'], $GLOBALS['OROLADO_AFF_AGG'], $GLOBALS['OROLADO_AFF_GRP']);
}

/**
 * Clic sur un lien d'invitation (affichage seulement : « clics sur ton lien »).
 * Un même téléphone (ou une même connexion) n'est compté qu'UNE fois par jour et par lien.
 */
function orolado_aff_click(string $code, string $device): bool {
  $code = orolado_aff_norm_code($code);
  if ($code === '') return false;
  $cf2 = orolado_aff_read('code_' . $code);
  $inviter = empty($cf2['off']) ? (string) ($cf2['uid'] ?? '') : '';
  if ($inviter === '') return false;
  $device = substr(preg_replace('/[^A-Za-z0-9]/', '', $device) ?? '', 0, 40);
  $day = date('Ymd');
  // 2026-11-11 : « déjà compté aujourd'hui ? » = un petit fichier-repère par téléphone / connexion (création atomique),
  // au lieu d'une liste dans le fichier de l'affilié réécrite à chaque clic (100 000 clics par jour tiennent).
  $dir = orolado_aff_dir() . DIRECTORY_SEPARATOR . 'clk' . DIRECTORY_SEPARATOR . $day;
  if (!is_dir($dir)) {
    @mkdir($dir, 0750, true);
    foreach (glob(orolado_aff_dir() . DIRECTORY_SEPARATOR . 'clk' . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $old) {
      if (basename($old) < date('Ymd', time() - 2 * 86400)) { foreach (glob($old . '/*/*') ?: [] as $f) @unlink($f); foreach (glob($old . '/*') ?: [] as $d) @rmdir($d); @rmdir($old); }
    }
  }
  $keys = [hash('sha256', 'ip|' . orolado_aff_client_ip() . '|' . $inviter), $device !== '' ? hash('sha256', 'dev|' . $device . '|' . $inviter) : ''];
  foreach ($keys as $k) if ($k !== '' && is_file($dir . DIRECTORY_SEPARATOR . substr($k, 0, 2) . DIRECTORY_SEPARATOR . $k)) return false;
  $fresh = false;
  foreach ($keys as $k) {
    if ($k === '') continue;
    $sub = $dir . DIRECTORY_SEPARATOR . substr($k, 0, 2);
    if (!is_dir($sub)) @mkdir($sub, 0750, true);
    $fh = @fopen($sub . DIRECTORY_SEPARATOR . $k, 'x');
    if ($fh) { fclose($fh); $fresh = true; }
  }
  if (!$fresh) return false;
  orolado_aff_with(orolado_aff_owner_name($inviter), static function (&$own) use ($day, $code) {
    unset($own['clickSeen'], $own['clickDay']); // ancienne liste (avant 2026-11-11)
    $own['clicks'] = (int) ($own['clicks'] ?? 0) + 1;
    // 2026-11-29 (site partenaires) : clics par jour aussi (tableau « Statistiques »), 400 jours gardés
    $cd = is_array($own['clkDay'] ?? null) ? $own['clkDay'] : [];
    $cd[$day] = (int) ($cd[$day] ?? 0) + 1;
    if (count($cd) > 400) { ksort($cd); $cd = array_slice($cd, -400, null, true); }
    $own['clkDay'] = $cd;
    // … et par code promo (statistiques « Par code » du site partenaires), 50 codes au plus
    $cc = is_array($own['clkCode'] ?? null) ? $own['clkCode'] : [];
    if (isset($cc[$code]) || count($cc) < 50) $cc[$code] = (int) ($cc[$code] ?? 0) + 1;
    $own['clkCode'] = $cc;
  });
  return true;
}

/** Lignes d'historique des gains de celui qui invite (affichage : « Cadeau invitation »). */
function orolado_aff_history_rows(string $uid): array {
  $own = orolado_aff_own_all($uid); // 2026-11-21 : toutes les fiches retenues de la même personne
  $rows = [];
  foreach ((array) ($own['log'] ?? []) as $l) {
    if (!is_array($l) || empty($l['ref'])) continue;
    $rows[] = ['at' => (string) ($l['at'] ?? ''), 'ref' => (string) $l['ref'], 'amount' => orolado_money($l['amount'] ?? 0), 'kind' => 'bonus', 'status' => 'COMPLETED', 'gateway' => 'OROLADO', 'note' => 'Invitation'];
  }
  // 2026-11-08 : versements de la part de revenu (60 %) aussi dans l'historique financier (avant : seulement l'ancien 5 %)
  if (function_exists('orolado_aff_rev_name')) {
    foreach (orolado_aff_rev_log_all($uid) as $l) {
      if (!is_array($l) || empty($l['ref'])) continue;
      $rows[] = ['at' => (string) ($l['at'] ?? ''), 'ref' => (string) $l['ref'], 'amount' => orolado_money($l['amount'] ?? 0), 'kind' => 'bonus', 'status' => 'COMPLETED', 'gateway' => 'OROLADO', 'note' => 'Invitation'];
    }
  }
  return $rows;
}
