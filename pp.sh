#!/bin/bash
# Raccourci (2026-12-01, propriétaire : « plus court à taper sur le téléphone ») : branche les sites annexes, dont oroladopartners.com.
# Usage sur le VPS : bash /var/www/orolado/pp.sh   (fichier jamais servi sur internet : nginx refuse les .sh)
exec bash /var/www/orolado/serveur-direct/vps/sites-annexes.sh "$@"
