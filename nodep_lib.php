<?php
declare(strict_types=1);

/**
 * 2026-12-12 (propriétaire) — RELANCE DES INSCRITS SANS DÉPÔT.
 * Un joueur qui s'est inscrit mais n'a jamais déposé reçoit, sur les téléphones où il a accepté les notifications,
 * 2 notifications par jour pendant ses 3 premiers jours, à des heures différentes (6 au plus, jamais plus).
 * Tout s'arrête dès qu'il a déposé. Rien n'est envoyé la nuit. Textes vrais, professionnels (fr, en, es, pt).
 * Heures (Abidjan = UTC) : jour 1 → 12 h 15 et 19 h 45 ; jour 2 → 10 h 15 et 18 h 15 ; jour 3 → 13 h 15 et 20 h 45.
 * Jour 1 = le jour de l'inscription (seulement les heures au moins 1 h après l'inscription).
 * Lancé après la réponse aux joueurs (api.php), au plus une fois toutes les 10 min, sans cron.
 * Contrôle : php scripts/test-nodep.php (« 0 échec(s) »).
 */
const NDP_SLOTS = [[[12, 15], [19, 45]], [[10, 15], [18, 15]], [[13, 15], [20, 45]]];
const NDP_MAX = 6;
const NDP_EVERY = 600;      // un passage toutes les 10 min au plus
const NDP_LATE = 10800;     // heure manquée de plus de 3 h : sautée
const NDP_AFTER_SIGNUP = 3600;
const NDP_BUDGET = 8.0;

function ndp_dir(): string { $d = push_dir('nodep'); return $d; }
function ndp_now(): int { return (int) ($GLOBALS['NDP_NOW'] ?? 0) ?: time(); }
function ndp_user_file(string $uid): string { return ndp_dir() . '/' . preg_replace('/[^A-Za-z0-9_-]/', '', $uid) . '.json'; }

/** Textes (titre, message) — n = numéro de la relance (0 à 5). */
function ndp_text(int $n, string $lang): array {
  $T = [
    ['fr' => ['Votre compte OROLADO est prêt', 'Faites votre premier dépôt dès 3 $ et jouez en réel : trading, paris sportifs et casino.'],
     'en' => ['Your OROLADO account is ready', 'Make your first deposit from $3 and play for real: trading, sports betting and casino.'],
     'es' => ['Tu cuenta OROLADO está lista', 'Haz tu primer depósito desde 3 $ y juega en real: trading, apuestas deportivas y casino.'],
     'pt' => ['Sua conta OROLADO está pronta', 'Faça seu primeiro depósito a partir de 3 $ e jogue de verdade: trading, apostas esportivas e cassino.']],
    ['fr' => ['Dépôt simple et rapide', 'Mobile Money ou crypto : votre dépôt est crédité automatiquement sur votre compte.'],
     'en' => ['Quick and easy deposit', 'Mobile Money or crypto: your deposit is credited to your account automatically.'],
     'es' => ['Depósito simple y rápido', 'Mobile Money o cripto: tu depósito se acredita automáticamente en tu cuenta.'],
     'pt' => ['Depósito simples e rápido', 'Mobile Money ou cripto: seu depósito é creditado automaticamente na sua conta.']],
    ['fr' => ['Les matchs du jour vous attendent', 'Pariez en réel dès 3 $ sur les grands championnats, avant-match et en direct.'],
     'en' => ['Today\'s matches are waiting', 'Bet for real from $3 on the top leagues, pre-match and live.'],
     'es' => ['Los partidos de hoy te esperan', 'Apuesta en real desde 3 $ en las grandes ligas, antes del partido y en vivo.'],
     'pt' => ['Os jogos de hoje esperam por você', 'Aposte de verdade a partir de 3 $ nas grandes ligas, pré-jogo e ao vivo.']],
    ['fr' => ['Vos gains sont à vous', 'Retirez vos gains vers le moyen de votre choix. Commencez dès 3 $.'],
     'en' => ['Your winnings are yours', 'Withdraw your winnings to the method of your choice. Start from $3.'],
     'es' => ['Tus ganancias son tuyas', 'Retira tus ganancias al medio que prefieras. Empieza desde 3 $.'],
     'pt' => ['Seus ganhos são seus', 'Saque seus ganhos para o meio de sua escolha. Comece a partir de 3 $.']],
    ['fr' => ['Passez au compte réel', 'Vous connaissez la démo. Avec un premier dépôt de 3 $, vos gains deviennent réels.'],
     'en' => ['Switch to a real account', 'You know the demo. With a first deposit of $3, your winnings become real.'],
     'es' => ['Pasa a la cuenta real', 'Ya conoces la demo. Con un primer depósito de 3 $, tus ganancias son reales.'],
     'pt' => ['Passe para a conta real', 'Você já conhece a demo. Com um primeiro depósito de 3 $, seus ganhos ficam reais.']],
    ['fr' => ['Votre premier dépôt vous attend', 'Rechargez en quelques touches dès 3 $ et profitez de tout OROLADO.'],
     'en' => ['Your first deposit is waiting', 'Top up in a few taps from $3 and enjoy all of OROLADO.'],
     'es' => ['Tu primer depósito te espera', 'Recarga en pocos toques desde 3 $ y disfruta de todo OROLADO.'],
     'pt' => ['Seu primeiro depósito espera por você', 'Recarregue em poucos toques a partir de 3 $ e aproveite todo o OROLADO.']],
  ];
  $row = $T[max(0, min(count($T) - 1, $n))];
  return $row[in_array($lang, ['fr', 'en', 'es', 'pt'], true) ? $lang : 'en'];
}

/** Heures de relance d'un joueur inscrit à $created : liste [clé, heure]. */
function ndp_slots_for(int $created): array {
  $day0 = intdiv($created, 86400) * 86400;
  $out = [];
  foreach (NDP_SLOTS as $k => $two) foreach ($two as $j => [$h, $m]) {
    $t = $day0 + $k * 86400 + $h * 3600 + $m * 60;
    if ($t < $created + NDP_AFTER_SIGNUP) continue;
    $out[] = ['d' . $k . 's' . $j, $t];
  }
  return $out;
}

/** Le joueur a-t-il déjà déposé ? (dépôt réel payé) */
function ndp_has_deposit(array $u): bool {
  foreach (['realDepositTotal', 'depositTotal'] as $k) if ((float) ($u[$k] ?? 0) > 0.009) return true;
  return false;
}

/** Après la réponse : un passage toutes les 10 min au plus (fichier .last), jamais bloquant. */
function ndp_after_response(): void {
  static $done = false;
  if ($done) return; $done = true;
  try {
    $now = ndp_now();
    $last = ndp_dir() . '/.last';
    if (is_file($last) && $now - (int) @filemtime($last) < NDP_EVERY && !isset($GLOBALS['NDP_NOW'])) return;
    @touch($last, $now);
    ndp_tick($now);
  } catch (Throwable $e) { /* jamais bloquant */ }
}

/**
 * Un passage : pour chaque appareil abonné relié à un compte, relance due → envoyée (une fois par heure prévue).
 * $userOf : (uid) → fiche du joueur ou null (tests) ; par défaut la base du site.
 */
function ndp_tick(int $now, ?callable $userOf = null, ?float $budget = null): array {
  $out = ['sent' => 0, 'users' => 0, 'skipped' => 0];
  $lk = @fopen(ndp_dir() . '/.lock', 'c');
  if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); $out['busy'] = true; return $out; }
  $t0 = microtime(true); $budget = $budget ?? NDP_BUDGET;
  try {
    if ($userOf === null) {
      $db = null;
      $userOf = static function (string $uid) use (&$db) {
        if ($db === null) $db = load_db();
        $u = $db['users'][$uid] ?? null;
        return is_array($u) ? $u : null;
      };
    }
    $byUid = [];
    foreach (push_sub_files() as $f) {
      $r = json_decode((string) @file_get_contents($f), true);
      if (!is_array($r) || empty($r['uid']) || !empty($r['test'])) continue;
      $byUid[(string) $r['uid']][] = $r;
    }
    foreach ($byUid as $uid => $rows) {
      if (microtime(true) - $t0 > $budget) break;
      $st = json_decode((string) @file_get_contents(ndp_user_file($uid)), true) ?: [];
      if (!empty($st['done'])) continue;
      $u = $userOf($uid);
      if (!$u || (string) ($u['role'] ?? 'user') === 'admin') continue;
      $created = strtotime((string) ($u['createdAt'] ?? '')) ?: 0;
      if ($created <= 0 || $now - $created > 4 * 86400) { if ($created > 0) { $st['done'] = 'old'; @file_put_contents(ndp_user_file($uid), json_encode($st)); } continue; }
      if (ndp_has_deposit($u)) { $st['done'] = 'deposit'; @file_put_contents(ndp_user_file($uid), json_encode($st)); continue; }
      $out['users']++;
      $sent = (array) ($st['sent'] ?? []);
      if (count($sent) >= NDP_MAX) continue;
      $due = null;
      foreach (ndp_slots_for($created) as [$key, $t]) {
        if (isset($sent[$key]) || $t > $now) continue;
        if ($now - $t > NDP_LATE) { $sent[$key] = 'skip'; continue; }
        $due = $key; // la plus récente due
      }
      if ($due === null) { $st['sent'] = $sent; @file_put_contents(ndp_user_file($uid), json_encode($st)); continue; }
      $n = count(array_filter($sent, static fn($v) => $v !== 'skip'));
      $ok = 0;
      foreach ($rows as $r) {
        [$title, $body] = ndp_text($n, (string) ($r['lang'] ?? 'fr'));
        $res = push_send_rows([$r], push_payload($title, $body, '/?dep=1'));
        $ok += (int) ($res['sent'] ?? 0);
      }
      $sent[$due] = $now;
      $st['sent'] = $sent;
      @file_put_contents(ndp_user_file($uid), json_encode($st));
      if ($ok > 0) $out['sent']++; else $out['skipped']++;
    }
  } finally { flock($lk, LOCK_UN); fclose($lk); }
  return $out;
}
