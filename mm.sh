#!/bin/bash
# Raccourci (2026-12-01, propriétaire : « tout ce code je ne peux pas le taper sur le téléphone ») : MESURE du serveur, NE CHANGE RIEN.
# Usage sur le VPS : bash /var/www/orolado/mm.sh   (fichier jamais servi sur internet : nginx refuse les .sh)
echo "== Memoire ==" ; free -h
echo "== Processeurs ==" ; nproc ; uptime
echo "== Reglage PHP actuel ==" ; grep -E "^pm\.|^request_terminate|^listen.backlog" /etc/php/8.3/fpm/pool.d/www.conf
echo "== Memoire par place PHP ==" ; ps --no-headers -o rss -C php-fpm8.3 | awk '{s+=$1;n++} END {if(n) printf "%d places ouvertes, %.0f Mo en moyenne chacune\n", n, s/n/1024}'
echo "== Fois ou toutes les places etaient prises ==" ; grep -hc "max_children" /var/log/php8.3-fpm.log* 2>/dev/null ; grep -h "max_children" /var/log/php8.3-fpm.log* 2>/dev/null | tail -3
echo "== Fin : rien n'a ete change =="
