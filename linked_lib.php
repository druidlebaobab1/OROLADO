<?php
declare(strict_types=1);
/**
 * 2026-12-07 (propriétaire) — COMPTES LIÉS : repérer les comptes d'une même personne, SEULEMENT avec des signes sûrs :
 *   1) même appareil (identifiant « oro_dev » du site, noté à l'inscription, la connexion, la présence, le retrait) ;
 *   2) même numéro / adresse de RETRAIT ;
 *   3) même numéro Mobile Money tapé pour un DÉPÔT (GeniusPay Wave, ancien Mobile Money).
 * Jamais l'adresse IP, jamais le modèle de téléphone, jamais le téléphone du profil : ils confondraient des innocents.
 * Rien n'est bloqué ni suspendu : l'admin VOIT (signe 👥 + partie « Comptes liés » de la fiche) et décide.
 * Rien n'est écrit dans les conditions (propriétaire : « ne mets pas dans l'article »).
 * Exclus : comptes de la maison (admin, partenaires), appareils déjà utilisés par un compte admin, numéros partagés
 * par plus de LINKED_MAX_SHARE (20) comptes (agents, numéros bidon), numéros « bêtes » (11111111, 12345678…).
 * Contrôle : php scripts/test-linked.php (« 0 échec(s) »).
 */

const LINKED_MAX_SHARE = 20; // propriétaire : « si c’est 10, 15… » ; au-delà, c’est une cabine / un agent

/** Numéro trop simple pour prouver quoi que ce soit (tous les chiffres pareils, suite 1234…). */
function linked_trivial_key(string $k): bool {
  if ($k === '' || $k[0] !== 't') return false;
  $d = substr($k, 1);
  if (preg_match('/^(\d)\1+$/', $d)) return true;
  return str_contains('0123456789012345', $d) || str_contains('9876543210987654', $d);
}

/** Masque un numéro / une adresse pour l'affichage : 01••••53, TRx4••••9aF. */
function linked_mask(string $raw): string {
  $raw = trim($raw);
  $dig = preg_replace('/\D/', '', $raw) ?? '';
  if (preg_match('/^[+\d\s().-]{8,}$/', $raw) && strlen($dig) >= 8) {
    $loc = substr($dig, -10);
    return substr($loc, 0, 2) . '••••' . substr($loc, -2);
  }
  return strlen($raw) > 10 ? substr($raw, 0, 4) . '••••' . substr($raw, -3) : $raw;
}

/** Nom lisible du moyen de retrait. */
function linked_method_label(array $w): string {
  $m = strtolower((string) ($w['method'] ?? $w['operator'] ?? $w['network'] ?? ''));
  foreach (['wave' => 'Wave', 'orange' => 'Orange Money', 'mtn' => 'MTN', 'moov' => 'Moov', 'flooz' => 'Flooz', 'tmoney' => 'T-Money',
    'usdt' => 'USDT', 'trc' => 'USDT', 'btc' => 'Bitcoin', 'eth' => 'Ethereum', 'bnb' => 'BNB', 'ltc' => 'Litecoin', 'trx' => 'TRON'] as $k => $l) {
    if ($k !== '' && str_contains($m, $k)) return $l;
  }
  return '';
}

/**
 * Carte complète : id (local, sbId, ou id de la fiche) → [ ['id' => canonique, 'why' => [raisons…]], … ].
 * Canonique = l'identifiant de la base (sbId) quand il existe, sinon l'id local — le même que celui des listes admin.
 */
function orolado_linked_map(array $db): array {
  $users = is_array($db['users'] ?? null) ? $db['users'] : [];
  $canon = [];    // tout id connu → canonique
  $excluded = []; // canonique → true (maison / partenaire)
  $adminDev = [];
  foreach ($users as $key => $u) {
    if (!is_array($u)) continue;
    $lid = (string) ($u['id'] ?? $key);
    $sb = strtolower(trim((string) ($u['sbId'] ?? '')));
    $c = $sb !== '' ? $sb : (string) $key;
    foreach ([(string) $key, $lid, $sb] as $a) if ($a !== '') $canon[$a] = $c;
    $house = function_exists('orolado_is_house_account') ? orolado_is_house_account($lid, $u) : false;
    if ($house) {
      $excluded[$c] = true;
      foreach ((array) ($u['devices'] ?? []) as $dv) if (is_string($dv)) $adminDev[$dv] = true;
    }
  }
  $C = static fn(string $id): string => $canon[$id] ?? $canon[strtolower($id)] ?? $id;

  // signe → [canonique => libellé de la raison]
  $groups = [];
  $add = static function (string $sig, string $cid, string $label) use (&$groups, $excluded) {
    if ($sig === '' || $cid === '' || isset($excluded[$cid])) return;
    if (!isset($groups[$sig][$cid])) $groups[$sig][$cid] = $label;
  };

  foreach ($users as $key => $u) {
    if (!is_array($u)) continue;
    $cid = $C((string) $key);
    foreach ((array) ($u['devices'] ?? []) as $dv) {
      if (!is_string($dv) || !function_exists('orolado_dev_ok') || !orolado_dev_ok($dv) || isset($adminDev[$dv])) continue;
      $add('dev:' . $dv, $cid, 'même téléphone / ordinateur');
    }
  }
  foreach ((array) ($db['withdrawals'] ?? []) as $w) {
    if (!is_array($w)) continue;
    $raw = (string) ($w['destination'] ?? $w['phone'] ?? '');
    $k = orolado_dest_key($raw);
    if ($k === '' || linked_trivial_key($k)) continue;
    $ml = linked_method_label($w);
    $what = $k[0] === 'a' ? 'même adresse de retrait' : 'même numéro de retrait';
    $add('pay:' . $k, $C((string) ($w['userId'] ?? '')), trim($what . ' ' . $ml) . ' ' . linked_mask($k[0] === 'a' ? substr($k, 1) : $raw));
  }
  foreach ((array) ($db['deposits'] ?? []) as $d) {
    if (!is_array($d)) continue;
    $op = strtolower((string) ($d['operator'] ?? ''));
    if ($op !== 'geniuspay' && $op !== 'flutterwave') continue; // Maketou : numéro maquillé par nous, jamais un signe
    $raw = (string) ($d['customerPhone'] ?? '');
    $k = orolado_dest_key($raw);
    if ($k === '' || $k[0] !== 't' || linked_trivial_key($k)) continue;
    $add('pay:' . $k, $C((string) ($d['userId'] ?? '')), 'même numéro de dépôt Mobile Money ' . linked_mask($raw));
  }

  $links = []; // canonique → [autre canonique → [raisons]]
  foreach ($groups as $sig => $members) {
    $n = count($members);
    if ($n < 2 || $n > LINKED_MAX_SHARE) continue;
    foreach ($members as $a => $la) {
      foreach ($members as $b => $lb) {
        if ($a === $b) continue;
        // la raison vue depuis la fiche A : le libellé du signe côté B (moyen + numéro masqué) ; même texte des deux côtés
        // (un compte a RETIRÉ vers le numéro, l'autre a DÉPOSÉ avec → « même numéro de paiement 01••••53 »)
        $why = $la === $lb ? $la : 'même numéro de paiement ' . substr($la, (int) strrpos($la, ' ') + 1);
        $links[$a][$b][$why] = true;
      }
    }
  }
  $out = [];
  foreach ($links as $a => $others) {
    $rows = [];
    foreach ($others as $b => $whys) $rows[] = ['id' => $b, 'why' => array_keys($whys)];
    usort($rows, static fn($x, $y) => count($y['why']) <=> count($x['why']) ?: strcmp($x['id'], $y['id']));
    $out[$a] = $rows;
  }
  // aussi joignable par l'id local
  foreach ($canon as $alias => $c) if ($alias !== $c && isset($out[$c])) $out[$alias] = $out[$c];
  return $out;
}

/** Comptes liés d'un joueur (n'importe lequel de ses identifiants). */
function orolado_linked_for(array $db, string $uid): array {
  return orolado_linked_map($db)[$uid] ?? [];
}
