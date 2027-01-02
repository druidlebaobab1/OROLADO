# OROLADO — règles du propriétaire

- SIMULATIONS VERROUILLÉES (2026-10-19) : ne pas modifier `indices.json`, `feed_lib.php`, `fair_table.php`
  (ni les modèles des indices dans `js/indices.js`) sans demande explicite du propriétaire.
  Contrôle : `sh scripts/sim-lock.sh` doit afficher « OK ».
- Ne jamais retirer `try_sb`, `supabase_put_order`, `supabase_get_order` ; pas de remboursement auto sur échec `with_db_lock`.
- MISE ×2 VERROUILLÉE À VIE (propriétaire, 2026-12-06 : « cette règle doit rester à vie, personne ne doit la retirer
  à jamais ») : avant tout retrait, le joueur DOIT avoir misé **×2 son dépôt** (ex. dépose 10 $ → doit jouer 20 $ avant
  de pouvoir retirer). Active côté serveur (`orolado_wager_check`, `orolado_lib.php`) ET côté site (`wagerStatus`,
  `js/app.js`). NE JAMAIS la neutraliser, la désactiver, ni glisser un retour anticipé « tout libre » : elle avait été
  retirée par erreur une fois (#1239), remise au #1243. Ne pas la changer sans demande explicite du propriétaire.
  PAR DÉPÔT (propriétaire, 2026-12-19 : « il dépose et retire aussitôt ») : chaque dépôt doit être misé ×2 APRÈS ce dépôt
  (`stakeAt` noté sur le dépôt, `orolado_wager_lock_marks`) ; ce qui a été misé avant ne libère jamais un nouveau dépôt.
  Contrôle : `php scripts/test-mise-x2.php` doit finir par « 0 échec(s) ».
  NB : à ne pas confondre avec le message « dépose d'abord » (jamais déposé, `orolado_wd_need_deposit_msg`), lui bien
  retiré sur demande du propriétaire (2026-12-06) — ce sont deux règles différentes.
- MARGE PARIS SPORTIFS VERROUILLÉE (2026-11-01, changée par le propriétaire le 2026-11-12 : 1 %, puis le 2026-11-20 : 3 %) : la marge maison des paris sportifs (`sb_lib.php`)
  est fixée EN DUR à **3 %** par la constante `SB_MARGE_FIXE = 0.03`, répartie ÉGALEMENT sur tous les choix (cote = (1 − m) / p,
  dans `sb_wodd`) : un peu au-dessus de 1xBet (~3 % sur les grands matchs). Tout calcul de cote — avant-match (`sb_margin`), autres
  sports (`sb_o_margin`) — DOIT utiliser `SB_MARGE_FIXE` (le direct a sa propre marge, voir ci-dessous). Ne pas la rebrancher sur le réglage/les migrations, et ne pas la
  changer, sans demande explicite du propriétaire.
- MARGE DU DIRECT VERROUILLÉE (propriétaire, 2026-11-12, passée à 3 % le 2026-11-16, puis à 5 % le 2026-11-20) : les paris EN DIRECT (live) ont leur marge fixée EN DUR à **5 %**
  par `SB_MARGE_DIRECT = 0.05` (`sb_live_markets`, même répartition égale). Les matchs pas encore commencés sont à 3 %.
  Contrôle : `php scripts/test-sb-marge.php` doit finir par « 0 échec(s) ». Ne pas changer sans demande explicite du propriétaire.
- RÈGLE 1xBet (propriétaire, 2026-11-16) : AVANT-MATCH seulement, choix par choix, si la cote de 1xBet est plus haute que la nôtre,
  la nôtre devient 1xBet + 0,01 (`sb_beat_1x`, `SB_1X_PLUS = 0.01`). Sécurités : cote 1xBet ignorée si > moyenne + 15 % ; le match
  garde toujours ≥ 0,5 % pour la maison (`SB_1X_MIN_MARGE`). En direct : impossible (le fournisseur ne nomme pas les bookmakers).
  Contrôle : `php scripts/test-sb.php` (« 0 échec(s) »). Ne pas changer sans demande explicite du propriétaire.
- PROPRIÉTAIRE SEUL (2026-11-14, à retenir) : « je suis seul, je reste parfois 24 h sans me connecter ». Tout ce qui touche
  l'argent et les résultats doit marcher TOUT SEUL et en sécurité, sans clic de l'admin (règlements, versements affiliés,
  retraits automatiques dans leurs plafonds, annulations). Quand rien de sûr n'est possible : rendre les mises plutôt que
  payer au hasard, et prévenir l'admin. Lui expliquer les choses en mots très simples, avec un exemple.
- MARGE DES JEUX (propriétaire, 2026-11-28) : **15 %** sur tous les jeux casino / action / live (`CASINO_EDGE = 0.85`, `LIVE_SPORT_EDGE = 0.85`,
  machines `casino_ext_house` à 85 % avec gros gains ÷ 3 à ÷ 6 et jamais au-delà de ×50 (`CASINO_EXT_MAX_MULT`), avion jusqu’à ×1000) et sur les matchs virtuels (`VF_MARGE = 0.15`). Jeux classiques aussi à 85 % (2026-11-28 : pile ou face ×1,70, roulette ×1,74 / ×2,61 / ×31,4,
  baccara, dragon, sic bo, roue, cascade, keno, loto ≤ ×900, etc. — serveur `casino_instant` ET textes des jeux). Trading inchangé (×1,90).
  Ne pas changer sans demande explicite du propriétaire. 12 langues ; aucun texte qui déborde, de l'iPhone SE à la télé.
  Contrôle (2026-11-30, les ~1 400 jeux un par un) : `php scripts/audit-marges.php` doit finir par « 0 échec(s) ».

- FLUTTERWAVE RETIRÉ (propriétaire, 2026-11-28 : « je suis bloqué là-bas, supprime-le complètement ») : ne JAMAIS le rebrancher.
  `orolado_flw_configured()` renvoie toujours false, api/flutterwave-* supprimés. Dépôts : Mobile Money minimum 3 $ (propriétaire, 2026-12-26, retour « comme avant », `OROLADO_DEP_MIN` ; 2 $ du 16/12 au 26/12 ; historique : 1 $ jusqu'au 28/11/2026, puis 3 $, 5 $ quelques heures le 15/12),
  MOBILE MONEY = GENIUSPAY (propriétaire, 2027-01-02 au soir : « faut faire revenir GeniusPay, on a géré plus de 1 700 000 avec ») :
  `orolado_momo_via()` = 'geniuspay' par défaut (page GeniusPay : ligne Wave, Mobile Money, carte) ; GeniusPay indisponible → Maketou en secours
  (Maketou remis plus tôt le même jour). OROLADO_MOMO_VIA=maketou / saspay dans .env pour changer. Anciens dépôts SasPay toujours vérifiés. Crypto inchangée.
  LIGNE WAVE (+225 / +221 / +226) : seulement pour Côte d'Ivoire, Sénégal, Burkina (`waveCountryOk`, js/app.js : indicatif du compte, sinon pays de
  connexion geo.php, sinon fuseau) ; ailleurs (Vietnam, Émirats…) : logos, « Payer maintenant », carte, crypto (propriétaire, 2027-01-02).

- SASPAY REMPLACE GENIUSPAY (propriétaire, 2026-12-24 : « GeniusPay ce sont des voleurs, on le supprime complètement ») :
  `saspay_lib.php`. La PAGE DE DÉPÔT NE CHANGE PAS (mêmes boutons : geniuspayOn / geniuspayStart dans api.php passent par SasPay).
  Clés collées par le propriétaire dans l'admin 🔑 : `SASPAY_SECRET_KEY` (sk_live_ = tous ; sk_test_ = admin seul) et `SASPAY_WEBHOOK_SECRET`.
  Dès que la clé live est là, plus AUCUN nouveau dépôt GeniusPay (`gp_on_for` faux) ; anciens dépôts GeniusPay encore vérifiés.
  Webhook : https://orolado.com/api/saspay-webhook.php (HMAC vérifié) ; retour : api/saspay-return.php. Wave : CI et SN seulement
  (pas de Wave Burkina chez SasPay → page SasPay du Burkina). Jamais la vraie adresse e-mail envoyée. Contrôle : `php scripts/test-saspay.php`.
  EXCEPTION TEMPORAIRE (propriétaire, 2026-12-24, « 24-48 h, le temps que SasPay active la carte ») : le SEUL bouton « carte bancaire »
  (mode card) passe par GeniusPay (`gp_card_bridge`, api.php geniuspayStart). Mobile Money / Wave = SasPay. À retirer dès que SasPay a la carte.
  E-MAIL DES CLIENTS (propriétaire, 2026-12-25, À VIE, pour TOUT moyen de paiement présent ou futur) : l'agrégateur ne reçoit JAMAIS
  la vraie adresse, mais une adresse qui y ressemble (`orolado_mask_email`, saspay_lib.php) : même fin (@gmail.com, @yahoo.fr…),
  3 caractères au hasard changés avant le @ (lettre → lettre, chiffre → chiffre). Jamais le nom du site dedans. Pas le téléphone
  du profil (seulement le numéro tapé pour Wave). Nom = pseudo du joueur.
  RÈGLE DU PROPRIÉTAIRE : quand il dit « je ne veux plus travailler avec cette plateforme », c'est qu'elle pose problème (argent bloqué,
  pas payé) : on la retire COMPLÈTEMENT, on ne la garde pas « en secours ».

- DÉMO PLUS FACILE (propriétaire, 2026-11-28 au soir) : en DÉMO du trading seulement, la LIGNE OBJECTIF est plus favorable
  (demo_fair.json + js/demo_fair.js, calculés par `php scripts/demo-fair-calib.php` avec le vrai moteur de prix) : ≈ 80 trades gagnés
  sur 100 à 90 %, ≈ 152 % rendus à ×5 / ×10 / ×50 (propriétaire, 2026-12-05, pour un temps : 80 → 70 dans un mois → retour à 62 ;
  avant : 62 / 118 %, anciens fichiers gardés : `git show 3234b28:demo_fair.json`). Boutons AFFICHÉS inchangés (90 %, 500 %, 1000 %, 5000 %), AUCUNE notification ;
  seule une phrase dans l'article 7 des conditions (12 langues). Le RÉEL garde fair_table.php / feed_lib.php (inchangés).
  L'ancien système « perdu compté gagné » reste éteint. Contrôle : `php scripts/test-demo-line.php` (« 0 échec(s) »).
  Ne pas changer sans demande explicite du propriétaire.

- SITE PARTENAIRES (oroladopartners.com, dossier `partenaires/`, nginx « sites annexes ») — propriétaire, 2026-12-01 :
  partenaire 60 % RevShare à vie, MANAGER **10 %** de ce que GAGNENT ses partenaires, au même moment, qu'ils retirent ou non (propriétaire,
  2026-12-01 ; avant : sur leurs retraits) (`OROLADO_PRO_MGR_PCT`, `orolado_pro_mgr_wallet`), payé en plus, jamais repris ; liens manager : 5 au plus
  (dest « mgr »), pas de choix de code ; retrait dès 10 $.
  TOUT EST À VIE : codes (un code supprimé reste réservé au partenaire et se rétablit), liens enregistrés (50 max, jamais effacés),
  statistiques, comptes. Les données sont dans `data/aff/` (jamais touché par la mise en ligne). Contrôle : `php scripts/test-partners.php`.
  Sur orolado.com : bouton fin « Programme partenaires OROLADO » (exemple A validé, `.oro-pprog`, signe « ouvre un site »), DERNIÈRE ligne
  de la page Apprendre ET de Connexion / Inscription (2026-12-09 : remis sur connexion / inscription à la demande du propriétaire, même
  forme qu'avant, place réglée par ppFit dans js/app.js ; pas dans « Invite tes amis »). Admin : gros bouton « 🏆 Partenaires » sous Retraits (`admin_ptx_payload`).
  INVITATION D'AMIS ≠ PARTENAIRES (2026-12-01) : un seul registre de codes (un code pris d'un côté ne se crée jamais de l'autre, même
  supprimé), un joueur relié UNE fois à vie, un partenaire ne s'amène pas par son compte de réception. Contrôle : test-partners « 12) ».
  INSCRIPTION NON COMPTÉE (2026-12-01) : code valide mais refusé (même téléphone / même personne / déjà relié) → raison notée à vie
  (`orolado_aff_refused`, data/aff/refused_<uid>.jsonl), fine ligne dans le tableau du partenaire, liste + bouton « Vérifier » dans la
  fiche admin (`admin_ptx_why`). Rien n'est payé dans ces cas. Contrôle : test-partners « 16) ».
  Ne pas changer ces règles sans demande explicite du propriétaire.
- BONUS SPÉCIAL FRANCOPHONES (propriétaire, 2026-12-27, pour les fêtes) : dans « 🎁 Bonus à tous », choix « Envoyer à » = Tous / 🎉 Francophones
  seulement (`admin_profile_is_fr`, même groupe que « E-mail à tous »). Registre à part (clé …-fr) : même jour + même montant = jamais versé 2 fois ;
  réutilisable un autre jour pour une autre fête. Contrôle : `php scripts/test-admin-cadeaux.php` (« 5b) »).
  CHOIX « Message » (2026-12-27) : 🎁 Cadeau reçu (habituel) / 🎉 Cadeau de fête (e-mail + notification « Cadeau de fête 🎉🎊 … Joyeuses fêtes ! »,
  signé L'équipe OROLADO, 12 langues, `orolado_notify_texts` 'fete', `OROLADO_BONUS_KIND`).
- MONNAIE DES COMPTES DÉMO AFFILIÉS (propriétaire, 2026-12-30) : admin « 📋 Comptes démo affiliés », bouton « 💱 Monnaie » par compte
  (Désactivé / Automatique selon l'indicatif / FCFA, Naira, Cedi, Rupiah…) : mêmes « ≈ » que tout le site (js/localcur.js, `D6.affCurCode`, api affCur) ; jamais de ligne à part. Estimation à taux fixe ; tout reste en dollars. Les vrais joueurs ne voient rien.
- TOURNOI DÉMO (2026-12-01) : paiement automatique des 50 places (`skipFail` : un refus ne bloque plus les suivants, 3 essais puis
  « à payer à la main » ; référence fixe `top_…` : jamais crédité deux fois ; paquets de 5). Si moins de 50 joueurs ont fait 20 trades,
  le message admin le dit. Les comptes DÉMO D'AFFILIÉ ne sont jamais classés (`orolado_top_rank`).
  Contrôle : `php scripts/test-top-pay.php` (« 0 échec(s) »).
  Ne pas changer ces règles sans demande explicite du propriétaire.

- SERVEUR (2026-12-01) : 150 places PHP (`bash /var/www/orolado/mp.sh [N]`, 20 à 200 ; mesure : `bash /var/www/orolado/mm.sh`).
  VEILLE DE VITESSE : serveur-direct/direct.js teste /sante.php toutes les 20 s ; ≥ 3 s deux fois → `scripts/alerte-lenteur.php`
  (téléphones admin, Telegram, Pushover, « Santé du site » ; au plus 1 fois / 30 min ; message « de nouveau rapide » ensuite).

## Téléphones du propriétaire (mesures réelles, relevées le 2026-10-20 par le diagnostic « 5 touches sur OROLADO .com »)
- Heure du propriétaire : Népal, UTC+5:45. Ses captures sont à l'heure locale : comparer avec l'heure de mise en ligne
  avant de conclure qu'un correctif « ne marche pas » (souvent son téléphone garde l'ancienne version : vérifier `version=` dans le diagnostic).
- Android (Chrome, compte admin) : fenêtre 360x663 (écran 360x800), dpr 2, barre Chrome en bas. Le site pose `html.is-android` :
  TOUJOURS tester avec un agent Android (ex. `Mozilla/5.0 (Linux; Android 11; SM-A107F) … Chrome/120.0 Mobile Safari/537.36`),
  sinon les règles `is-android` ne s'appliquent pas et le test ment.
- iPhone Safari : fenêtre 430x775, dpr 3 (barre Safari en bas).
- iPhone application installée (écran d'accueil) : fenêtre 430x873, écran 430x932 ; les 59 px du bas (873→932) ne sont PAS
  dessinables par le site (le dessin du bas n'y apparaît pas) ; barre ACHETER/VENDRE : marge basse 6 px, pas de safe-area en plus.
- Avant chaque mise en ligne qui touche l'affichage : capture à ces 3 tailles (Android avec agent Android) + iPhone SE 375x553.
- Profil : style validé = grande photo 104 px au centre, nom normal (1,15 rem), ID / E-mail en lignes fines, pas de grand cadre ;
  fitProfileDrawer (js/app.js) ajuste à la hauteur ; la place libre va au solde, Recharger, adresse et lignes du menu.
- Ne changer QUE ce qui est demandé (ex. « la croix du profil » ≠ toutes les croix du site).
- Google, pages par langue (/en/, /es/… /zh/) : générées depuis index.html. Après CHAQUE modification de index.html :
  `php scripts/gen-lang.php` (contrôle : `php scripts/gen-lang.php --check` doit afficher « OK »).
- Traductions : le site charge `js/i18n/core.js` + `js/i18n/<langue>.js` (générés). Textes à modifier dans `js/i18n-src.js`,
  `js/translations.js`, `js/i18n-zh.js` (logique : `scripts/i18n-core.js`), puis TOUJOURS `node scripts/gen-i18n.js`
  et `php scripts/gen-lang.php` (contrôle : `node scripts/gen-i18n.js --check` doit afficher « OK »).

## Goûts du propriétaire (à relire avant chaque changement visible)
- RÈGLE « TOUT TIENT » (propriétaire, 2026-11-29, pour TOUT le site, l'admin ET le site partenaires `partenaires/`) : chiffres,
  montants, boutons, onglets, barre du bas : chaque texte prend la PLUS GRANDE taille qui tient sur UNE ligne dans sa case (même
  taille pour toute une rangée), quel que soit le nombre de chiffres (essayer avec des montants à 9 chiffres) et le téléphone.
  Jamais de débordement, jamais de « … » si ça peut tenir ; un texte secondaire (nom, e-mail, lien, date) passe à la ligne.
  Site partenaires : `fitAll()` dans `partenaires/p.js`. Contrôle avant chaque mise en ligne : 320 px, Android 360x663 (agent
  Android), iPhone SE, iPhone 430x775 et 430x873 (appli), tablette, ordinateur, 12 langues, et des montants énormes.
- Pas de « : » ni de point « · » de séparation inutiles dans les libellés (ex. « Total de buts : Plus de 3,5 », « Pari simple · 1 ») :
  il trouve ça pas professionnel. Toujours lui montrer 5 exemples en images et le laisser choisir avant de changer un affichage.
- Paris (reçus, Mes paris) = la partie la plus importante du site : tout droit, aligné, une ligne par texte avec « … » si trop long,
  jamais de chevauchement ; vérifier avec des noms d'équipes très longs et sur les 3 tailles de téléphone avant de mettre en ligne.
- Messages aux joueurs : professionnels, signés « L'équipe OROLADO », sans emoji d'excuse.
- COMPTES LIÉS (propriétaire, 2026-12-07) : admin seulement, un petit signe « 👥 N » à côté du joueur (N = nombre de comptes de la
  même personne) dans Retraits, Dépôts, Inscriptions. Rien d'autre (pas de bouton, pas de partie en plus dans la fiche).
  Signes SÛRS seulement (`linked_lib.php`) : même appareil (oro_dev), même n° / adresse de retrait, même n° Mobile Money tapé au dépôt.
  Jamais IP, modèle de téléphone, téléphone du profil. Aucun blocage automatique. NE RIEN écrire dans les conditions (« ils vont se cacher »).
  Contrôle : `php scripts/test-linked.php` (« 0 échec(s) »).
- COMPRENDRE AVANT D'AGIR (propriétaire, 2026-12-07) : ses messages passent par la dictée / un traducteur et contiennent souvent
  des mots bizarres (« il va » = « je vais », noms déformés…). Si le sens n'est pas SÛR, lui demander d'abord en une phrase courte
  « Tu veux dire … ? » avant d'écrire un message ou de changer quoi que ce soit.
- FRÉQUENTATION (propriétaire, 2026-12-09, exemple 3 choisi) : bouton admin « 📊 Fréquentation » (`admin_freq_payload`) : Aujourd'hui / Hier /
  7 jours / 30 jours, visiteurs (data/visits, 1 par appareil), joueurs connectés (data/active/<jour>/<id>, `orolado_note_active`, depuis le
  09/12/2026 ; avant : « ≥ »), nouveaux inscrits, inscrits sans dépôt, 1ers dépôts, puis jour par jour. Contrôle : `php scripts/test-admin.php`.
- ACHATS FACEBOOK SANS CLÉ (propriétaire, 2026-12-11 : « Facebook ne donne plus la clé ») : pixel UNIQUE 1904043844118072. Chaque dépôt
  réel payé (7 jours) part au pixel depuis le téléphone du joueur à sa visite suivante (`orolado_fb_pend`, api fbPend / fbAck,
  `metaSendPend` dans js/app.js), une seule fois, event_id = id du dépôt. Contrôle : `php scripts/test-fb-pend.php` (« 0 échec(s) »).
- NOTIFICATIONS (propriétaire, 2026-12-12) : 8 fixes chaque jour (8 h – 21 h 30, heure d'Abidjan) + notifications de matchs
  (buts / coup d'envoi des grands matchs en direct, vraies cotes) selon l'activité, au plus 20 (`ND_GOAL_MAX`) : 28 par jour AU TOTAL.
  Jour calme : 8 ; jour animé : 12 à 18 ; grands jours (samedi, dimanche, Ligue des champions) : jusqu'à 28. Jamais de fausse donnée.
  Contrôle : `php scripts/test-notif-daily.php` (« OK »). Ne pas changer sans demande explicite du propriétaire.
- INSCRIPTION VERROUILLÉE (propriétaire, 2026-12-12) : le joueur part chercher le code dans Gmail et revient QUAND IL VEUT.
  Propriétaire : « 30 minutes, c'est bon ». Écran du code retenu 30 min sur le téléphone (`oro_reg_otp`, js/app.js), inscription en attente
  gardée 30 min (`OROLADO_OTP_PENDING_KEEP`), code valable 30 min (`OROLADO_REG_OTP_TTL`) ; un code périmé ou faux 8 fois n'efface JAMAIS
  l'inscription (« Renvoyer le code » marche). Pas obligatoire : la croix enlève l'écran du code (il ne revient plus).
  Contrôle : `php scripts/test-reg-otp.php` (« 0 échec(s) »). Ne pas changer sans demande explicite du propriétaire.
- RELANCE DES INSCRITS SANS DÉPÔT (propriétaire, 2026-12-12) : `nodep_lib.php`, 2 notifications par jour pendant 3 jours (6 au plus),
  heures différentes (12 h 15 / 19 h 45, 10 h 15 / 18 h 15, 13 h 15 / 20 h 45, Abidjan), arrêt dès le dépôt, toucher → Recharger (/?dep=1).
  En plus des 28 notifications générales. Contrôle : `php scripts/test-nodep.php` (« 0 échec(s) »).
- DÉPÔT : le numéro Mobile Money du dernier dépôt est déjà rempli (même compte, même téléphone, `oro_momo_last`) ; le joueur peut le changer.
- AUCUNE LUEUR (propriétaire, 2026-12-12 : « je veux sérieux ») : plus aucun halo lumineux coloré autour des boutons, cadres, textes,
  icônes ni sur le graphique. Ne jamais en remettre. Les ombres sombres de relief restent permises.
- LOGOS DES ÉQUIPES (2026-12-12) : vrais logos du fournisseur (API-Football, gratuits) dans la liste des matchs, la page du match et les
  Résultats ; club sans logo → rond sobre avec ses initiales (`tini`, js/sports.js). Noms sur une ligne : d'abord plus petits (≥ 10,5 px),
  « … » seulement si ça ne tient pas, même taille pour les deux équipes d'un match.
- ADMIN « 🌍 Pays » (propriétaire, 2027-01-02, exemple C) : pastilles Aujourd'hui / Hier / Avant-hier / jour d'avant (date) / 7 j / 30 j / Tout + « 📅 Calendrier » qui s'ouvre au toucher
  (1 jour ou du … au …). 15 cases en haut + tableau qui glisse, par pays : visiteurs (pays de connexion), inscrits, NOUVEAUX déposants (1er dépôt de leur vie),
  inscrit → 1er dépôt, déposants (tous), nombre de dépôts, dépôts répétés, argent, retraits payés, bénéfice. Toucher un pays = liste de ses joueurs (`admin_pays_payload` from/to/cc).
- ADMIN DATES PARTOUT (propriétaire, 2027-01-02) : toutes les listes de l'admin ont les mêmes pastilles (Toutes dates / Aujourd'hui / Hier / Avant-hier / jour d'avant / 7 j / 30 j)
  + « 📅 Calendrier » (`#dtBar`, règle les anciens champs cachés preset / cal / dateFrom / dateTo). Case « 1ers dépôts » et sa liste : même règle (seuls les comptes maison exclus).
- ADMIN Fréquentation : partie « Argent » (dépôt moyen, dépose / rapporte par joueur, % d'inscrits qui déposent) — `admin_freq_payload`.
- RETRAITS « HORS REGISTRE » (propriétaire, 2026-12-15 : 6-7 vrais retraits avaient disparu) : ils RESTENT dans « Retraits à payer » en orange « à vérifier » (`admin_wd_is_open`), validables après confirmation (`force_offsite`). Ne jamais les refaire disparaître.
- ADMIN RETRAITS (propriétaire, 2026-12-15) : la méthode affiche TOUJOURS le bouton + le réseau en entier (« ETH, réseau Ethereum (ERC-20) »).
- RETRAIT CRYPTO (propriétaire, 2026-12-13, exemple 1 validé) : chaque bouton crypto = nom en gros + réseau en petit dessous (`.wd-nm`,
  index.html), une ligne chacun, même taille par rangée. USDC : Solana SEULEMENT (`orolado_wd_crypto_nets` + `WD_NETS`). Pas de phrase
  de conseil (« le moins cher… ») au-dessus : « ça fait amateur ». Admin : le nom du bouton touché, une seule fois (« TRX », « USDT TRC-20 »).
- DÉPÔT CRYPTO MINIMUM 5 $ (propriétaire, 2026-12-15, gardé le soir : « crypto change pas ») : un envoi plus petit est GARDÉ puis crédité quand le total du joueur atteint 5 $ (`coffre_small_*`, `coffre_small_min()` = 5 fixe). Cadre « Dépôt minimum 5 $ » (`paintOxaMin`). Mobile Money : 3 $ (2026-12-26), boutons $5 $10 $20 $50 $100 $200 $500 (comme avant). Contrôle : `php scripts/test-coffre-small.php`.
- COFFRE (propriétaire, 2026-12-15) : grand cadre en tête « 💰 Mon argent crypto » — « Pas encore chez moi » / « Déjà sur mon Trust Wallet »,
  tout en dollars (`usd` de chaque carte, coffre_lib.php). Cartes à zéro cachées.
- RÉPONSES AUTOMATIQUES DU SUPPORT (propriétaire, 2027-01-02, choix A) : `live_smart_reply` (live_lib.php) répond tout seul par SUJET
  (dépôt refusé → autre moyen puis crypto ; dépôt en cours ; fiable ; où êtes-vous ; retrait en cours / en retard / ×2 / jamais déposé ;
  bonus « par surprise » ; parrainage 60 % ; mot de passe ; merci ; bonjour), selon les mots ET la situation du joueur, dans sa langue
  (12 langues : langue du message, sinon celle du téléphone). Courts, positifs, jamais « vérification ». Sujet pas sûr → message d'accueil habituel, l'admin répond.
  Un humain a répondu → plus rien. Contrôle : `php scripts/test-live-smart.php` (« 0 échec(s) »).
