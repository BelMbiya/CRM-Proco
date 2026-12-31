#!/usr/bin/env bash
# Restaure une sauvegarde du CRM (base, pièces jointes, logos) sur un serveur installé par
# crm-installation-complete.sh.
#
#   sudo bash crm-restaurer.sh                     liste les sauvegardes et demande laquelle restaurer
#   sudo bash crm-restaurer.sh /chemin/archive.zip restaure ce fichier (ex. : copie sur clé USB)
#
# La sauvegarde est d'abord restaurée dans une base à part : tant que vous n'avez pas confirmé, rien ne change.
# La base remplacée n'est pas supprimée, elle est renommée : le retour en arrière reste possible.
set -Eeuo pipefail

PROJET="${CRM_PROJET:-/home/proco/Projets/CRM}"
API="$PROJET/api"

etape() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok() { printf '  \033[32mOK\033[0m   %s\n' "$*"; }
note() { printf '  \033[33mNOTE\033[0m %s\n' "$*"; }
arret() { printf '\n\033[31mARRÊT :\033[0m %s\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || arret "lancez ce script avec sudo : sudo bash $0"
[[ -t 0 ]] || arret "ce script pose des questions : lancez-le dans un terminal."
[[ -f "$API/artisan" && -f "$API/.env" ]] || arret "projet introuvable dans $PROJET."
proprio="$(stat -c %U "$API/artisan")"
groupe="$(id -gn "$proprio")"
maison="$(getent passwd "$proprio" | cut -d: -f6)"
PHP="$(runuser -l "$proprio" -c "bash -ic 'command -v php'" 2>/dev/null </dev/null | grep '^/' | tail -n1 || true)"
[[ -x "$PHP" ]] || arret "PHP est introuvable pour le compte $proprio."

comme() { runuser -u "$proprio" -- env HOME="$maison" PATH="$(dirname "$PHP"):/usr/local/bin:/usr/bin:/bin" "$@"; }
artisan() { (cd "$API" && comme "$PHP" artisan "$@" --no-ansi) >"$journal" 2>&1; }
lire() { { grep -E "^$1=" "$API/.env" || true; } | tail -n1 | cut -d= -f2- | tr -d "\r\"'"; }
port_direct() { local p; p="$(lire DB_DIRECT_PORT)"; [[ -n "$p" ]] || p="$(lire DB_PORT)"; echo "${p:-5432}"; }
pg() { (cd / && runuser -u postgres -- "$1" -p "$(port_direct)" "${@:2}"); }
sql() { pg psql -X -qtA -v ON_ERROR_STOP=1 -d "$1" -c "$2"; }
compter() { sql "$1" "SELECT (SELECT count(*) FROM users) || ' comptes, ' || (SELECT count(*) FROM customers) || ' clients, ' || (SELECT count(*) FROM tickets) || ' tickets, ' || (SELECT count(*) FROM campaigns) || ' campagnes'"; }

base="$(lire DB_DATABASE)"
compte="$(lire DB_USERNAME)"
[[ "$(lire DB_HOST)" =~ ^(127\.0\.0\.1|localhost)$ && "$base$compte" =~ ^[A-Za-z0-9_]+$ ]] || arret "la base n'est pas sur ce serveur."
quand="$(date +%Y%m%d_%H%M%S)"
copie="${base}_restauration_$quand"
gardee="${base}_avant_$quand"
journal="$(mktemp)"
lot="$(mktemp -d /var/tmp/crm-restauration.XXXXXX)"
arretes=()
fin() { # quoi qu'il arrive : services relancés, rien de sensible laissé sur le disque
    local code=$?
    trap - EXIT
    if ((code != 0)); then tail -n 5 "$journal" >&2 || true; fi
    pg dropdb --if-exists "$copie" >/dev/null 2>&1 || true
    if ((${#arretes[@]} > 0)); then systemctl start "${arretes[@]}" || true; fi
    rm -rf "$lot" "$journal"
    exit "$code"
}
trap fin EXIT
trap 'exit 130' INT TERM

# --- 1. Choix ---------------------------------------------------------------------------------------
etape "Sauvegarde à restaurer"
archive="${1:-}"
if [[ -z "$archive" ]]; then
    dossier="$(lire BACKUP_LOCAL_PATH)"
    dossier="${dossier:-$API/storage/backups}"
    mapfile -t archives < <(find "$dossier" -name '*.zip' -printf '%T@\t%p\n' 2>/dev/null | sort -rn | cut -f2- | head -n 40)
    ((${#archives[@]} > 0)) || arret "aucune sauvegarde dans $dossier."
    for i in "${!archives[@]}"; do
        printf '  %2d. %s  (%s)\n' "$((i + 1))" "$(date -r "${archives[$i]}" '+%d/%m/%Y à %H:%M')" "$(du -h "${archives[$i]}" | cut -f1)"
    done
    read -r -p "  Numéro (Entrée pour quitter) : " choix || true
    [[ -n "$choix" ]] || { ok "rien n'a été modifié"; exit 0; }
    [[ "$choix" =~ ^[0-9]+$ ]] && ((10#$choix >= 1 && 10#$choix <= ${#archives[@]})) || arret "numéro inconnu."
    archive="${archives[$((10#$choix - 1))]}"
fi
[[ -f "$archive" ]] || arret "fichier introuvable : $archive"

# --- 2. Ouverture et essai dans une base à part -------------------------------------------------------
etape "Ouverture"
cp "$archive" "$lot/archive.zip"
install -d "$lot/contenu"
chown -R "$proprio:$groupe" "$lot"
ouvrir() { # mot de passe sur l'entrée standard : jamais visible dans la liste des processus
    comme "$PHP" -r '$z = new ZipArchive; if ($z->open($argv[1]) !== true) { exit(2); }
        $z->setPassword(stream_get_contents(STDIN)); exit($z->extractTo($argv[2]) ? 0 : 3);' "$lot/archive.zip" "$lot/contenu" >"$journal" 2>&1
}
secret="$(lire BACKUP_ARCHIVE_PASSWORD)"
if ! printf %s "$secret" | ouvrir; then
    note "le mot de passe de ce serveur n'ouvre pas cette archive (créée avec un autre ?)."
    read -r -s -p "  Mot de passe des sauvegardes (invisible à la frappe) : " secret || true
    echo
    printf %s "$secret" | ouvrir || arret "archive illisible ou mot de passe faux. Rien n'a été modifié."
fi
dump="$(find "$lot/contenu" -name '*.dump' | head -n1)"
[[ -n "$dump" ]] || arret "cette archive ne contient pas de base de données."
ok "archive déchiffrée"

pg createdb -O "$compte" "$copie" >"$journal" 2>&1
pg pg_restore --no-owner --no-privileges --exit-on-error --role="$compte" -d "$copie" <"$dump" >"$journal" 2>&1 \
    || arret "la base de cette archive ne se restaure pas. Rien n'a été modifié."
sql "$copie" 'SELECT migration FROM migrations' | sort >"$lot/archive.txt"
find "$API/database/migrations" -name '*.php' -printf '%f\n' | sed 's/\.php$//' | sort >"$lot/code.txt"
[[ -z "$(comm -23 "$lot/archive.txt" "$lot/code.txt")" ]] \
    || arret "cette sauvegarde vient d'une version du CRM plus récente que celle du serveur. Mettez d'abord le CRM à jour."
ok "base relue sans erreur"
printf '\n  Aujourd'"'"'hui   : %s\n  Sauvegarde    : %s\n\n' "$(compter "$base" 2>/dev/null || echo 'base illisible')" "$(compter "$copie")"
note "tout ce qui a été saisi après cette sauvegarde disparaîtra du CRM."
read -r -p "  Tapez RESTAURER pour confirmer, Entrée pour ne rien changer : " confirmation || true
[[ "$confirmation" == RESTAURER ]] || { ok "rien n'a été modifié"; exit 0; }

# --- 3. Échange ---------------------------------------------------------------------------------------
etape "Restauration"
mapfile -t arretes < <(systemctl list-units 'crm-lan-*' --state=active --no-legend --plain | awk '{print $1}' | grep -v crm-lan-web || true)
((${#arretes[@]} == 0)) || systemctl stop "${arretes[@]}"
sql postgres "SELECT count(pg_terminate_backend(pid)) FROM pg_stat_activity WHERE datname IN ('$base', '$copie') AND pid <> pg_backend_pid()" >"$journal" 2>&1
if [[ "$(sql postgres "SELECT count(*) FROM pg_database WHERE datname = '$base'")" == 1 ]]; then
    sql postgres "BEGIN; ALTER DATABASE \"$base\" RENAME TO \"$gardee\"; ALTER DATABASE \"$copie\" RENAME TO \"$base\"; COMMIT;" >"$journal" 2>&1 \
        || arret "l'échange des bases a échoué. Rien n'a été modifié."
else
    gardee=""
    sql postgres "ALTER DATABASE \"$copie\" RENAME TO \"$base\"" >"$journal" 2>&1
fi
ok "base restaurée"
for d in storage/app/private/attachments public/images/branding; do
    trouve="$(find "$lot/contenu" -type d -path "*/$d" | head -n1)"
    [[ -n "$trouve" ]] || continue
    install -d -o "$proprio" -g "$groupe" "$API/$d"
    cp -r "$trouve/." "$API/$d/"
    chown -R "$proprio:$groupe" "$API/$d"
done
chmod -R u=rwX,go=rX "$API/public/images"
ok "pièces jointes et logos restaurés"
if [[ -n "$(comm -13 "$lot/archive.txt" "$lot/code.txt")" ]]; then
    artisan migrate --force || arret "la mise à jour de la base restaurée a échoué. Base d'avant : ${gardee:-aucune}"
    ok "base mise à la version du CRM"
fi
artisan cache:clear || note "cache non vidé : $(tail -n1 "$journal")"
((${#arretes[@]} == 0)) || systemctl start "${arretes[@]}"
arretes=()

etape "Vérification"
code=000
for _ in $(seq 45); do
    code="$(curl -sk -m 5 -o /dev/null -w '%{http_code}' "$(lire APP_URL)/v1/branding" || true)"
    [[ "$code" != 200 ]] || break
    sleep 2
done
if [[ "$code" == 200 ]]; then ok "le CRM répond"; else note "le CRM ne répond pas encore (réponse $code) : systemctl status 'crm-lan-*'"; fi
ok "données : $(compter "$base")"
if artisan crm:backup; then ok "nouvelle sauvegarde faite"; else note "nouvelle sauvegarde impossible : $(tail -n 2 "$journal")"; fi

etape "TERMINÉ. Rechargez le CRM dans le navigateur."
if [[ -n "$gardee" ]]; then
    note "la base d'avant est gardée sous le nom « $gardee ». Quand tout est vérifié, libérez la place :
       sudo -u postgres dropdb -p $(port_direct) $gardee"
fi
