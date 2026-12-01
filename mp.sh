#!/bin/bash
# Raccourci (2026-12-01, propriétaire) : nombre de PLACES PHP (demandes traitées en même temps). Défaut : 150.
# Usage sur le VPS :  bash /var/www/orolado/mp.sh        → 150 places
#                     bash /var/www/orolado/mp.sh 60     → revenir à l'ancien réglage
# Sûr : copie de sauvegarde, vérification avant d'appliquer, rechargement en douceur (les demandes en cours ont 30 s pour finir).
set -u
N="${1:-150}"
case "$N" in ''|*[!0-9]*) echo "Nombre invalide"; exit 1;; esac
if [ "$N" -lt 20 ] || [ "$N" -gt 200 ]; then echo "Choisir entre 20 et 200 (plus : risque de manquer de memoire)"; exit 1; fi
POOL=/etc/php/8.3/fpm/pool.d/www.conf
MAIN=/etc/php/8.3/fpm/php-fpm.conf
cp "$POOL" "$POOL.avant-mp"; cp "$MAIN" "$MAIN.avant-mp"
# Rechargement en douceur : chaque demande en cours a 30 s pour finir (défaut PHP : 0 s = coupée net au rechargement).
grep -q '^process_control_timeout' "$MAIN" && sed -i 's/^process_control_timeout.*/process_control_timeout = 30s/' "$MAIN" || sed -i '/^\[global\]/a process_control_timeout = 30s' "$MAIN"
S=$((N / 8)); [ "$S" -lt 10 ] && S=10
MIN=$((N / 15)); [ "$MIN" -lt 6 ] && MIN=6
MAX=$((N / 4)); [ "$MAX" -lt 20 ] && MAX=20
sed -i "s/^pm.max_children = .*/pm.max_children = $N/; s/^pm.start_servers = .*/pm.start_servers = $S/; s/^pm.min_spare_servers = .*/pm.min_spare_servers = $MIN/; s/^pm.max_spare_servers = .*/pm.max_spare_servers = $MAX/" "$POOL"
if php-fpm8.3 -t >/dev/null 2>&1; then
  systemctl reload php8.3-fpm && echo "OK : $N places (avant : sauvegarde dans $POOL.avant-mp)"
  grep -E "^pm\.(max_children|start_servers|min_spare_servers|max_spare_servers)" "$POOL"
else
  cp "$POOL.avant-mp" "$POOL"; cp "$MAIN.avant-mp" "$MAIN"; echo "Probleme detecte : rien n'a ete change"
fi
