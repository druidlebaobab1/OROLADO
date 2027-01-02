<?php
// Contrôle des réponses automatiques par sujet (live_smart_*). php scripts/test-live-smart.php → « 0 échec(s) »
chdir(__DIR__ . '/..');
foreach (['config.php', 'orolado_lib.php', 'live_lib.php'] as $f) if (is_file($f)) require_once $f;
$ok = 0; $ko = 0;
function chk($n, $c, $x = '') { global $ok, $ko; if ($c) $ok++; else { $ko++; echo "ÉCHEC : $n $x\n"; } }
$new = ['dep' => false, 'depWait' => false, 'wdOpen' => false, 'x2' => false];
$dep = ['dep' => true, 'depWait' => false, 'wdOpen' => false, 'x2' => false];
$cases = [
  ['Bonjour je essayer de faire un dépôt à partir de mobile money mais ça refuse pourquoi mon frère', $new, 'dep_fail', 'fr'],
  ['Moi je suis en Afrique Congo Kinshasa mais je essayé de faire un petit dépôt sûr l\'application Mais ça refuse', $new, 'dep_fail', 'fr'],
  ['Please I can\'t deposit true my Mtn', $dep, 'dep_fail', 'en'],
  ['Am from Ghana I can\'t deposit again', $dep, 'dep_fail', 'en'],
  ['Hola, no puedo hacer un depósito, no funciona', $new, 'dep_fail', 'es'],
  ['Olá, não consigo fazer depósito', $new, 'dep_fail', 'pt'],
  ['Cette plateforme est elle fiable', $new, 'trust', 'fr'],
  ['is this site legit or scam?', $new, 'trust', 'en'],
  ['¿Es confiable esta página?', $new, 'trust', 'es'],
  ['Vous êtes basé où ?', $new, 'where', 'fr'],
  ['where are you located', $new, 'where', 'en'],
  ['Le retrait est il possible', $new, 'wd_nodep', 'fr'],
  ['Le retrait est il possible', ['x2' => true] + $dep, 'wd_x2', 'fr'],
  ['Le retrait est il possible', ['wdOpen' => true] + $dep, 'wd', 'fr'],
  ['mon retrait a duré je n\'ai toujours pas reçu', ['wdOpen' => true] + $dep, 'wd_late', 'fr'],
  ['I am still waiting for my withdrawal', ['wdOpen' => true] + $dep, 'wd_late', 'en'],
  ['j\'ai payé mais mon solde n\'a pas bougé', ['depWait' => true] + $dep, 'dep_wait', 'fr'],
  ['c\'est quand le bonus ?', $dep, 'bonus', 'fr'],
  ['comment on joue ici', $new, 'howto', 'fr'],
  ['j\'ai oublié mon mot de passe', $new, 'pwd', 'fr'],
  ['comment parrainer mes amis', $new, 'ref', 'fr'],
  ['Merci beaucoup', $new, 'thanks', 'fr'],
  ['Bonjour', $new, 'hello', 'fr'],
  ['hello', $new, 'hello', 'en'],
  ['je veux savoir combien de temps dure un match de foot virtuel', $new, '', ''],
  ['Comment faire un dépôt ?', $new, '', ''],
  ['你好，我充值失败了', $new, 'dep_fail', 'zh'],
  ['Здравствуйте, не могу пополнить счёт', $new, 'dep_fail', 'ru'],
  ['Merhaba, para yatıramıyorum, olmuyor', $new, 'dep_fail', 'tr'],
  ['Hallo, die Einzahlung funktioniert nicht', $new, 'dep_fail', 'de'],
  ['Halo, saya tidak bisa deposit', $new, 'dep_fail', 'id'],
  ['Xin chào, tôi nạp tiền không được', $new, 'dep_fail', 'vi'],
  ['هل هذا الموقع موثوق؟', $new, 'trust', 'ar'],
  ['क्या यह भरोसेमंद है?', $new, 'trust', 'hi'],
];
foreach ($cases as [$txt, $ctx, $want, $lang]) {
  $got = live_smart_topic($txt, $ctx + $new);
  chk("« $txt »", $got === $want, "→ $got au lieu de $want");
  if ($lang !== '') { $l = live_smart_lang($txt, 'fr'); chk("langue « $txt »", $l === $lang, "→ $l"); }
}
chk('chinois', live_smart_lang('你好，我不能充值', 'fr') === 'zh');
chk('russe', live_smart_lang('Здравствуйте, не могу пополнить', 'fr') === 'ru');
chk('turc', live_smart_lang('merhaba para yatıramıyorum neden', 'fr') === 'tr');
chk('téléphone allemand, message court', live_smart_lang('ok', 'de') === 'de');
chk('2e échec de dépôt → crypto', live_smart_topic('ça refuse encore le dépôt', $new, 'dep_fail') === 'dep_fail2');
$all = live_smart_texts();
foreach ($all as $k => $v) foreach (['fr', 'en', 'es', 'pt', 'zh', 'ar', 'tr', 'vi', 'id', 'ru', 'de', 'hi'] as $l) {
  chk("texte $k/$l", isset($v[$l]) && $v[$l] !== '');
  chk("pas « vérification » $k/$l", !preg_match('/v[ée]rif|verif/i', (string) ($v[$l] ?? '')) || $k === 'x');
}
echo "RÉSULTAT : $ok OK, $ko échec(s)\n";
