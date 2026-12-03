#!/bin/bash
# 2026-12-03 (propriétaire : « plus court à taper ») — d'où vient le solde réel d'un joueur. LECTURE SEULE.
# Usage : bash /var/www/orolado/ds.sh 271284   (le numéro ORO-, avec ou sans « ORO- », ou l'e-mail)
q="$1"; case "$q" in *@*|ORO-*|oro-*) ;; *) q="ORO-$q";; esac
php "$(dirname "$0")/scripts/diag-solde.php" "$q"
