#!/usr/bin/env bash
# Publie le code de D: vers la pile Ubuntu (/srv/crm/api, disque Linux), puis redémarre les processus.
#   sudo crm-sync          (installé par setup-wsl.sh dans /usr/local/bin/crm-sync)
#
# Pourquoi une copie : lire le code sur D: à travers WSL (9P) coûte ~10 s par démarrage de worker et
# des centaines de ms par requête. Sur disque Linux : démarrage < 1 s, requêtes de l'ordre de 10 ms.
# C'est aussi le modèle de la production (le code est déployé, jamais lu depuis le poste du développeur).
#
# storage/ et public/images/branding/ ne sont pas écrasés : pièces jointes, journaux et sauvegardes de la pile Ubuntu lui appartiennent
# (sa base est distincte de celle de Windows). Au premier passage, storage/app est amorcé depuis D:.
set -euo pipefail

APP_USER="${CRM_LOCAL_USER:-belami}"
SRC=/mnt/d/Dev/Projects/CRM/api/
DEST=/srv/crm/api/

[[ $EUID -eq 0 ]] || { echo "À lancer en root (sudo)." >&2; exit 1; }
install -d -o "$APP_USER" -g "$APP_USER" /srv/crm "$DEST"

first=0
[[ -d $DEST/storage/app ]] || first=1

rsync -a --delete --chown="$APP_USER:$APP_USER" --chmod=Du=rwx,Dg=rx,Do=,Fu=rw,Fg=r,Fo= \
  --exclude='/storage/' --exclude='/bootstrap/cache/*.php' --exclude='/rr.exe' --exclude='/rr' \
  --exclude='/.phpunit.cache/' --exclude='/node_modules/' --exclude='/tests/' \
  --exclude='/public/images/branding/' \
  "$SRC" "$DEST"

if [[ $first -eq 1 ]]; then
  rsync -a --chown="$APP_USER:$APP_USER" --exclude='/logs/*' --exclude='/framework/*/*' \
    "$SRC/storage/" "$DEST/storage/"
fi
# Logos téléversés dans la pile Ubuntu : jamais écrasés ni supprimés (amorcés depuis D: une seule fois).
if [[ ! -d $DEST/public/images/branding ]]; then
  rsync -a --chown="$APP_USER:$APP_USER" "$SRC/public/images/branding/" "$DEST/public/images/branding/" 2>/dev/null \
    || install -d -o "$APP_USER" -g "$APP_USER" "$DEST/public/images/branding"
fi
install -d -o "$APP_USER" -g "$APP_USER" \
  "$DEST/storage/logs" "$DEST/storage/framework/cache" "$DEST/storage/framework/sessions" \
  "$DEST/storage/framework/views" "$DEST/bootstrap/cache"
chmod 711 /srv/crm "$DEST"
# Nginx (www-data) ne sert que public/ en lecture.
chmod -R o+rX "$DEST/public"

# Autoloader optimisé (classmap) : aucune recherche de fichier à l'exécution.
sudo -u "$APP_USER" /usr/bin/composer --working-dir="$DEST" dump-autoload --optimize --quiet

if [[ -z ${CRM_SYNC_NO_RESTART:-} ]] && supervisorctl status 'crm-local:*' >/dev/null 2>&1; then
  sudo -u "$APP_USER" /usr/local/bin/crm-env php "$DEST/artisan" migrate --force --no-interaction
  supervisorctl restart 'crm-local:*' >/dev/null
  echo "code publié ($(date +%H:%M:%S)) et processus redémarrés"
else
  echo "code publié ($(date +%H:%M:%S))"
fi
