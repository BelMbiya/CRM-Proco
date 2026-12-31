#!/usr/bin/env bash
# Met en service les sauvegardes chiffrées du CRM sur un serveur installé par crm-installation-complete.sh,
# fait une première sauvegarde, la restaure dans une base jetable pour preuve, puis contrôle tout le serveur.
#
#   sudo bash crm-sauvegardes.sh               met en service, puis contrôle
#   sudo bash crm-sauvegardes.sh --controle    contrôle seulement, ne modifie rien
#
# Fichier autonome et relançable : un mot de passe d'archive déjà en place n'est jamais remplacé (les
# anciennes archives deviendraient illisibles). En cas d'échec, le fichier .env précédent est remis.
set -Eeuo pipefail

PROJET="${CRM_PROJET:-/home/proco/Projets/CRM}"
ARCHIVES="${CRM_ARCHIVES:-/var/backups/crm}"
ROLE="${CRM_ROLE_ESSAI:-crm_restore_check}"
API="$PROJET/api"

etape() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok() { printf '  \033[32mOK\033[0m   %s\n' "$*"; }
note() { printf '  \033[33mNOTE\033[0m %s\n' "$*"; }
arret() { printf '\n\033[31mARRÊT :\033[0m %s\n' "$*" >&2; exit 1; }
alertes=0
alerte() { printf '  \033[31mÀ VOIR\033[0m %s\n' "$*"; alertes=$((alertes + 1)); }

[[ $EUID -eq 0 ]] || arret "lancez ce script avec sudo : sudo bash $0"
[[ -f "$API/artisan" && -f "$API/.env" ]] || arret "projet introuvable dans $PROJET."
proprio="$(stat -c %U "$API/artisan")"
groupe="$(id -gn "$proprio")"
maison="$(getent passwd "$proprio" | cut -d: -f6)"
PHP="$(runuser -l "$proprio" -c "bash -ic 'command -v php'" 2>/dev/null </dev/null | grep '^/' | tail -n1 || true)"
[[ -x "$PHP" ]] || arret "PHP est introuvable pour le compte $proprio."
journal="$(mktemp)"
trap 'rm -f "$journal"' EXIT

comme() { runuser -u "$proprio" -- env HOME="$maison" PATH="$(dirname "$PHP"):/usr/local/bin:/usr/bin:/bin" "$@"; }
artisan() { (cd "$API" && comme "$PHP" artisan "$@" --no-ansi) >"$journal" 2>&1; }
lire() { { grep -E "^$1=" "$API/.env" || true; } | tail -n1 | cut -d= -f2- | tr -d "\r\"'"; }
port_direct() { local p; p="$(lire DB_DIRECT_PORT)"; [[ -n "$p" ]] || p="$(lire DB_PORT)"; echo "${p:-5432}"; }
admin_pg() { (cd / && runuser -u postgres -- psql -X -qtA -v ON_ERROR_STOP=1 -p "$(port_direct)" -d "${BASE_PG:-postgres}" "$@"); }
definir() { # remplace ou ajoute une variable, en gardant propriétaire et droits du fichier
    local contenu
    contenu="$(grep -vE "^$1=" "$API/.env" || true)"
    printf '%s\n%s="%s"\n' "$contenu" "$1" "$2" >"$API/.env"
}
redemarrer() {
    local s
    artisan config:clear
    for s in $(systemctl list-units 'crm-lan-*' --state=active --no-legend --plain | awk '{print $1}'); do
        [[ "$s" == crm-lan-web.service ]] || systemctl restart "$s"
    done
}

mettre_en_service() {
    local ancien secret essai fiche
    etape "Contrôles"
    command -v pg_dump >/dev/null && command -v pg_restore >/dev/null || arret "pg_dump est absent : sudo apt install postgresql-client"
    comme "$PHP" -r 'echo "PHP_OK ", class_exists("ZipArchive") && ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256) ? "ZIP_OK" : "";' >"$journal" 2>&1 || true
    grep -q PHP_OK "$journal" || arret "PHP ne démarre pas : $(tail -n 3 "$journal")"
    grep -q ZIP_OK "$journal" \
        || arret "l'extension PHP zip manque : sudo apt install php$("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-zip"
    [[ "$(lire DB_HOST)" =~ ^(127\.0\.0\.1|localhost)$ ]] || arret "la base n'est pas sur ce serveur."
    admin_pg -c 'SELECT 1' >"$journal" 2>&1 || arret "PostgreSQL ne répond pas : $(tail -n1 "$journal")"
    ok "outils de sauvegarde présents"

    ancien="$(mktemp)"
    cat "$API/.env" >"$ancien"
    defaire() {
        trap - ERR INT TERM
        cat "$ancien" >"$API/.env"
        rm -f "$ancien"
        [[ -z "${fiche:-}" ]] || rm -f "$fiche"
        cp "$journal" "$journal.echec"
        redemarrer || true
        mv "$journal.echec" "$journal"
        tail -n 15 "$journal" >&2
        arret "${1:-interrompu}. Le fichier .env précédent a été remis."
    }
    trap 'defaire "échec à la ligne $LINENO"' ERR
    trap 'defaire "interrompu"' INT TERM

    etape "Réglages"
    secret="$(lire BACKUP_ARCHIVE_PASSWORD)"
    fiche="$maison/mot-de-passe-sauvegardes-crm.txt"
    if ((${#secret} >= 24)); then
        ok "mot de passe d'archive déjà en place, conservé"
        fiche=""
    else
        secret="$(openssl rand -hex 24)"
        definir BACKUP_ARCHIVE_PASSWORD "$secret"
        # Jamais affiché : une photo de l'écran suffirait à le divulguer.
        install -o "$proprio" -g "$groupe" -m 600 /dev/null "$fiche"
        printf 'Mot de passe des sauvegardes du CRM (créé le %s)\n\n%s\n\nSans lui, aucune sauvegarde ne peut être ouverte.\n\nClé de l'"'"'application (APP_KEY), à remettre dans api/.env si le serveur est réinstallé\n\n%s\n' \
            "$(date +%d/%m/%Y)" "$secret" "$(lire APP_KEY)" >"$fiche"
        ok "mot de passe d'archive créé"
    fi
    install -d -o "$proprio" -g "$groupe" -m 700 "$ARCHIVES"
    [[ -n "$(lire BACKUP_LOCAL_PATH)" ]] || definir BACKUP_LOCAL_PATH "$ARCHIVES"
    [[ -n "$(lire BACKUP_DISKS)" ]] || definir BACKUP_DISKS backups
    ok "archives dans $(lire BACKUP_LOCAL_PATH)"

    # Compte limité à la création de bases : il ne peut pas lire celle du CRM.
    essai="$(openssl rand -hex 24)"
    printf "%s ROLE \"%s\" LOGIN CREATEDB NOSUPERUSER NOCREATEROLE PASSWORD '%s';\n" \
        "$([[ "$(admin_pg -c "SELECT count(*) FROM pg_roles WHERE rolname = '$ROLE'")" == 1 ]] && echo ALTER || echo CREATE)" \
        "$ROLE" "$essai" | admin_pg >"$journal" 2>&1
    definir BACKUP_VERIFY_DB_USERNAME "$ROLE"
    definir BACKUP_VERIFY_DB_PASSWORD "$essai"
    ok "compte PostgreSQL « $ROLE » prêt pour les essais de restauration"
    redemarrer

    etape "Première sauvegarde"
    artisan crm:backup || defaire "la sauvegarde a échoué"
    ok "archive chiffrée créée : $(find "$(lire BACKUP_LOCAL_PATH)" -name '*.zip' -printf '%T@ %f (%k Ko)\n' | sort -n | tail -n1 | cut -d' ' -f2-)"
    etape "Restauration d'essai"
    artisan crm:backup:verify || defaire "la restauration d'essai a échoué"
    ok "$(grep -oE 'Restauration d.essai réussie.*' "$journal" | head -n1 || echo 'réussie')"
    trap - ERR INT TERM
    rm -f "$ancien"
    fiche_creee="$fiche"
}

controler() {
    local ip s u code n base
    etape "Contrôle du serveur"
    for s in nginx postgresql redis-server pgbouncer $(systemctl list-unit-files 'crm-lan-*' --no-legend | awk '{print $1}'); do
        systemctl cat "$s" >/dev/null 2>&1 || continue
        if [[ "$(systemctl is-active "$s" || true)" == active && "$(systemctl is-enabled "$s" 2>/dev/null || true)" == enabled ]]; then
            ok "${s%.service} : actif, et lancé au démarrage"
        else
            alerte "${s%.service} : maintenant $(systemctl is-active "$s" || true), au démarrage $(systemctl is-enabled "$s" 2>/dev/null || true)"
        fi
    done

    ip="$(lire FRONTEND_URL)"
    for u in "$ip/connexion" "$(lire APP_URL)/up" "$(lire APP_URL)/v1/branding"; do
        code="$(curl -sk -m 15 -o /dev/null -w '%{http_code}' "$u" || true)"
        if [[ "$code" == 200 ]]; then ok "$u répond"; else alerte "$u : réponse $code"; fi
    done
    while read -r u; do
        [[ -n "$u" ]] || continue
        code="$(curl -sk -m 15 -o /dev/null -w '%{http_code}' "$u" || true)"
        if [[ "$code" == 200 ]]; then ok "image ${u##*/}"; else alerte "image cassée ($code) : $u"; fi
    done < <(curl -sk -m 15 "$(lire APP_URL)/v1/branding" | "$PHP" -r '$d = json_decode(stream_get_contents(STDIN), true)["data"] ?? [];
        foreach (["logo_url", "logo_dark_url", "favicon_url"] as $k) { echo $d[$k] ?? "", "\n"; }')

    base="$(lire DB_DATABASE)"
    if n="$(BASE_PG="$base" admin_pg -c "SELECT (SELECT count(*) FROM users) || ' comptes, ' || (SELECT count(*) FROM customers) || ' clients, ' || (SELECT count(*) FROM tickets) || ' tickets, ' || (SELECT count(*) FROM campaigns) || ' campagnes'" 2>"$journal")"; then
        ok "données : $n"
    else
        alerte "lecture de la base : $(tail -n1 "$journal")"
    fi
    if [[ "$(BASE_PG="$base" admin_pg -c "SELECT count(*) FROM backup_runs WHERE kind = 'verify' AND status = 'succeeded' AND created_at > now() - interval '8 days'" 2>/dev/null || true)" =~ ^[1-9] ]]; then
        ok "sauvegarde restaurée avec succès il y a moins de 8 jours"
    else
        alerte "aucune sauvegarde prouvée depuis 8 jours"
    fi
    if artisan crm:check-production; then ok "configuration de production conforme"; else alerte "configuration de production :"; fi
    grep -vE '^\s*$' "$journal" | sed 's/^/         /' | cut -c1-220 | head -n 20 || true
}

fiche_creee=""
[[ "${1:-}" == --controle ]] || mettre_en_service
controler

if ((alertes == 0)); then etape "TERMINÉ : tout est en ordre."; else etape "TERMINÉ : $alertes point(s) à voir ci-dessus."; fi
if [[ -n "$fiche_creee" ]]; then
    note "IMPORTANT : ouvrez $fiche_creee, recopiez le mot de passe HORS de ce serveur
       (coffre-fort de mots de passe), puis supprimez ce fichier. Sans lui, les sauvegardes sont inutilisables."
fi
