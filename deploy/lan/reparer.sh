#!/usr/bin/env bash
# Met le CRM en service sur un serveur de réseau d'entreprise SANS nom de domaine (accès par IP), à
# partir du dossier du projet, et corrige : squelette infini, CORS, session perdue, scripts bloqués.
#
#   sudo bash crm-installation-complete.sh                 détecte l'IP et répare
#   sudo bash crm-installation-complete.sh 192.168.1.20    IP imposée
#   sudo bash crm-installation-complete.sh --annuler       remet la configuration d'avant le premier lancement
#
# Résultat : front https://<IP>, API et temps réel https://<IP>:8443, services relancés au démarrage.
# Deux ports plutôt qu'une seule adresse : fonctionne avec toutes les versions du code du CRM.
#
# Ce fichier est la SOURCE : assembler.sh produit crm-installation-complete.sh, le seul à copier sur le serveur. Il embarque
# le code du CRM (api/, web/, deploy/), le diagnostic, le certificat et, s'il existe, l'export de données.
# Aucun autre outil n'est nécessaire sur le serveur, Git compris.
#
# Le code remplacé est gardé dans la sauvegarde du passage. La base et le compte PostgreSQL ne sont modifiés
# qu'après votre accord, et une base existante est d'abord sauvegardée. En cas d'échec, la configuration, le
# code et le front précédents sont remis. Relançable sans risque (ex. : l'IP a changé).
set -Eeuo pipefail

PROJET="${CRM_PROJET:-/home/proco/Projets/CRM}"
SAUVEGARDES=/var/backups/crm-lan
TLS=/etc/ssl/crm
PORT_API=18000
PORT_WEB=13000
PORT_PUBLIC_API=8443
SITE=/etc/nginx/sites-available/crm-lan.conf
SERVICES=(crm-lan-api crm-lan-web crm-lan-queue crm-lan-queue-long crm-lan-scheduler crm-lan-reverb)

etape() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
ok() { printf '  \033[32mOK\033[0m   %s\n' "$*"; }
note() { printf '  \033[33mNOTE\033[0m %s\n' "$*"; }
arret() { printf '\n\033[31mARRÊT :\033[0m %s\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || arret "lancez ce script avec sudo : sudo bash $0"
moi="$(readlink -f "$0")"
debut="$(grep -anm1 '^#@@PAQUET@@$' "$moi" | cut -d: -f1 || true)"
[[ -n "$debut" ]] || arret "ce fichier est incomplet : c'est la source, sans le code ni le diagnostic.
Lancez le fichier complet : sudo bash crm-installation-complete.sh"
API="$PROJET/api"
WEB="$PROJET/web"
[[ -f "$API/artisan" && -f "$WEB/package.json" ]] || arret "projet introuvable dans $PROJET (attendu : api/ et web/)."

# --- Sauvegarde et retour arrière ----------------------------------------------------------------
FICHIERS=("$API/.env" "$WEB/.env.production.local" "$SITE" /etc/nginx/sites-enabled/crm-lan.conf)
code_remplace=""
front_garde=""
for s in "${SERVICES[@]}"; do FICHIERS+=("/etc/systemd/system/$s.service"); done

sauver() {
    install -d -m 700 "$1"
    local f
    for f in "${FICHIERS[@]}"; do
        if [[ -e "$f" || -L "$f" ]]; then cp -a --parents "$f" "$1"; fi
    done
}

restaurer() {
    local f s
    for s in "${SERVICES[@]}"; do systemctl disable --now "$s" >/dev/null 2>&1 || true; done
    for f in "${FICHIERS[@]}"; do
        rm -f "$f"
        if [[ -e "$1$f" || -L "$1$f" ]]; then cp -a "$1$f" "$f"; fi
    done
    if [[ -n "$code_remplace" ]]; then remettre_code || printf 'Code à remettre à la main : %s\n' "$passage/code" >&2; fi
    if [[ -n "$front_garde" ]]; then
        rm -rf "$WEB/.next"
        tar -xf "$front_garde" -C "$WEB" || printf 'Front à reconstruire : npm run build dans web/\n' >&2
    fi
    systemctl daemon-reload
    for s in "${SERVICES[@]}"; do
        if [[ -f "/etc/systemd/system/$s.service" ]]; then systemctl enable --now "$s" >/dev/null 2>&1 || true; fi
    done
    if nginx -t >/dev/null 2>&1; then systemctl reload nginx || true; fi
}

if [[ "${1:-}" == --annuler ]]; then
    [[ -d "$SAUVEGARDES/origine" ]] || arret "rien à annuler."
    etape "Annulation"
    restaurer "$SAUVEGARDES/origine"
    mv "$SAUVEGARDES/origine" "$SAUVEGARDES/origine-annulee-$(date +%Y%m%d-%H%M%S)"
    ok "configuration d'origine remise ; services crm-lan supprimés."
    note "si vous lanciez le front avec « npm run start », refaites d'abord « npm run build » dans web/."
    exit 0
fi

# --- 1. Contrôles : rien n'est modifié avant la fin de cette étape --------------------------------
etape "Contrôles"
paquet_code="$(mktemp -d /var/tmp/crm-paquet.XXXXXX)"
trap 'rm -rf "$paquet_code"' EXIT
[[ "$(tail -n "+$((debut + 1))" "$moi" | sha256sum | cut -d' ' -f1)" == "@@EMPREINTE@@" ]] \
    || arret "ce fichier a été abîmé ou coupé pendant la copie. Recopiez-le en entier, puis relancez."
tail -n "+$((debut + 1))" "$moi" | tar -xz --no-same-owner -C "$paquet_code"
ok "fichier complet et intact"
ip="${1:-$(ip -4 route get 1.1.1.1 2>/dev/null | grep -oP 'src \K[0-9.]+' || true)}"
[[ -n "$ip" ]] || ip="$(hostname -I | tr ' ' '\n' | grep -E '^(10|192\.168|172)\.' | head -n1 || true)"
ip -o -4 addr show | grep -qF " $ip/" || arret "$ip n'est pas une adresse de ce serveur. Précisez-la : sudo bash $0 192.168.x.x"
ok "adresse du serveur : $ip"

[[ -f "$API/.env" ]] || arret "$API/.env est absent : l'API n'est pas configurée."
proprio="$(stat -c %U "$API/artisan")"
[[ "$proprio" != root ]] || arret "le projet appartient à root. Donnez-le d'abord à votre compte : sudo chown -R proco: $PROJET"
groupe="$(id -gn "$proprio")"
ok "les services tourneront avec le compte $proprio"

# Node installé par nvm : visible seulement dans un shell interactif du compte.
trouver() { runuser -l "$proprio" -c "bash -ic 'command -v $1'" 2>/dev/null </dev/null | grep '^/' | tail -n1 || true; }
PHP="$(trouver php)"
NODE="$(trouver node)"
[[ -x "$PHP" ]] || arret "PHP est introuvable pour le compte $proprio."
[[ -x "$NODE" ]] || arret "Node.js est introuvable pour le compte $proprio."
"$NODE" -e 'const [a,b]=process.versions.node.split(".").map(Number);process.exit(a>20||(a===20&&b>=9)?0:1)' \
    || arret "Node.js $("$NODE" -v) est trop ancien : version 20.9 minimum."
ok "PHP $("$PHP" -r 'echo PHP_VERSION;'), Node.js $("$NODE" -v)"

for port in 80 443 $PORT_PUBLIC_API; do
    occupant="$(ss -ltnpH "sport = :$port" | grep -oP 'users:\(\("\K[^"]+' | sort -u | grep -vx nginx | head -n1 || true)"
    [[ -z "$occupant" ]] || arret "le port $port est utilisé par « $occupant ». Arrêtez-le, puis relancez."
done
for couple in "$PORT_API crm-lan-api" "$PORT_WEB crm-lan-web"; do
    read -r port service <<<"$couple"
    systemctl is-active -q "$service" && continue
    [[ -z "$(ss -ltnH "sport = :$port")" ]] || arret "le port interne $port est déjà utilisé."
done
ok "ports libres"

comme() { # commande lancée avec le compte du projet
    runuser -u "$proprio" -- env HOME="$(getent passwd "$proprio" | cut -d: -f6)" \
        PATH="$(dirname "$NODE"):$(dirname "$PHP"):/usr/local/bin:/usr/bin:/bin" "$@"
}
lire() { # valeur d'une variable du .env de l'API
    { grep -E "^$1=" "$API/.env" || true; } | tail -n1 | cut -d= -f2- | tr -d "\r\"'"
}

if ! command -v nginx >/dev/null || ! command -v openssl >/dev/null || ! command -v curl >/dev/null; then
    etape "Installation de Nginx, openssl et curl"
    apt-get update -qq
    DEBIAN_FRONTEND=noninteractive apt-get install -y -qq nginx openssl curl >/dev/null
    ok "installés"
fi

# --- 2. Sauvegarde --------------------------------------------------------------------------------
etape "Sauvegarde"
passage="$SAUVEGARDES/$(date +%Y%m%d-%H%M%S)"
sauver "$passage"
[[ -d "$SAUVEGARDES/origine" ]] || cp -a "$passage" "$SAUVEGARDES/origine"
ok "$passage"
journal="$(mktemp)"
echec() {
    local code=$?
    # Dans un sous-shell, seul le script principal doit restaurer (une fois).
    ((BASH_SUBSHELL == 0)) || exit "$code"
    trap - ERR INT TERM
    printf '\n\033[31mÉCHEC\033[0m (ligne %s). Dernières lignes :\n' "$1" >&2
    tail -n 25 "$journal" >&2
    restaurer "$passage"
    printf '\nConfiguration précédente remise. Envoyez ce message pour diagnostic.\n' >&2
    exit "$((code == 0 ? 1 : code))"
}
trap 'echec $LINENO' ERR
trap 'echec $LINENO' INT TERM

demander() { # question ; non par défaut, et si personne n'est au clavier
    local reponse=""
    [[ -t 0 ]] || return 1
    read -r -p "  $1 [o/N] " reponse || true
    [[ "$reponse" =~ ^[oOyY] ]]
}

# --- 2 bis. Code -----------------------------------------------------------------------------------
# Dossiers remplacés en entier (un fichier supprimé du projet doit l'être aussi ici) ; le reste est superposé :
# .env, vendor/, node_modules/, storage/ et les images envoyées ne sont jamais touchés.
ENTIERS=(api/app api/config api/database api/lang api/resources api/routes api/tests web/src deploy)
entier() { local d; for d in "${ENTIERS[@]}"; do [[ "$1" != "$d"/* ]] || return 0; done; return 1; }
remettre_code() {
    local d f
    for d in "${ENTIERS[@]}"; do
        [[ -d "$passage/code/$d" ]] || continue
        rm -rf "${PROJET:?}/$d"
        cp -a "$passage/code/$d" "$PROJET/$d"
    done
    while read -r f; do
        entier "$f" || cp -a "$passage/code/$f" "$PROJET/$f"
    done < <(cd "$passage/code" && find . -type f -printf '%P\n')
}
etape "Code"
chown -R "$proprio:$groupe" "$paquet_code"
dependances_php=""
dependances_front=""
cmp -s "$paquet_code/api/composer.lock" "$API/composer.lock" || dependances_php=1
cmp -s "$paquet_code/web/package-lock.json" "$WEB/package-lock.json" || dependances_front=1
install -d "$passage/code/api" "$passage/code/web"
code_remplace=1
changements=0
for d in "${ENTIERS[@]}"; do
    [[ -d "$paquet_code/$d" ]] || continue
    if [[ -d "$PROJET/$d" ]]; then
        if diff -rq "$PROJET/$d" "$paquet_code/$d" >/dev/null 2>&1; then continue; fi
        cp -a "$PROJET/$d" "$passage/code/$d"
        rm -rf "${PROJET:?}/$d"
    fi
    cp -a "$paquet_code/$d" "$PROJET/$d"
    changements=$((changements + 1))
done
while read -r f; do
    if entier "$f" || cmp -s "$paquet_code/$f" "$PROJET/$f"; then continue; fi
    if [[ -f "$PROJET/$f" ]]; then
        install -d "$passage/code/$(dirname "$f")"
        cp -a "$PROJET/$f" "$passage/code/$f"
    fi
    comme mkdir -p "$PROJET/$(dirname "$f")"
    cp -a "$paquet_code/$f" "$PROJET/$f"
    changements=$((changements + 1))
done < <(cd "$paquet_code" && find api web -type f -printf '%H/%P\n')
if ((changements > 0)); then ok "code mis à jour (l'ancien est gardé dans $passage/code)"; else ok "code déjà à jour"; fi

# --- 3. API ----------------------------------------------------------------------------------------
etape "Configuration de l'API"
definir() { # remplace ou ajoute une variable, en gardant propriétaire et droits du fichier
    local contenu
    contenu="$(grep -vE "^$1=" "$API/.env" || true)"
    printf '%s\n%s=%s\n' "$contenu" "$1" "$2" >"$API/.env"
}
definir APP_DEBUG false
definir APP_URL "https://$ip:$PORT_PUBLIC_API"
definir FRONTEND_URL "https://$ip"
definir CORS_ALLOWED_ORIGINS "https://$ip"
definir SANCTUM_STATEFUL_DOMAINS "$ip"
definir SESSION_DOMAIN null
definir SESSION_SECURE_COOKIE true
definir TRUSTED_PROXIES 127.0.0.1
definir PUBLIC_IMAGES_URL "https://$ip:$PORT_PUBLIC_API/images"
definir CRM_PROBLEM_BASE_URI "https://$ip/problems"

# Temps réel : seulement s'il est déjà configuré (sans lui, l'application se rafraîchit périodiquement).
reverb_cle="$(lire REVERB_APP_KEY)"
[[ "$(lire BROADCAST_CONNECTION)" == reverb ]] || reverb_cle=""
port_reverb="$(lire REVERB_SERVER_PORT)"
port_reverb="${port_reverb:-8080}"
if [[ -n "$reverb_cle" ]]; then
    definir REVERB_HOST 127.0.0.1
    definir REVERB_PORT "$port_reverb"
    definir REVERB_SCHEME http
fi
ok "adresses, CORS et session réglés pour https://$ip"

if ! comme test -w "$API/storage/logs" || ! comme test -w "$API/bootstrap/cache"; then
    chown -R "$proprio:$groupe" "$API/storage" "$API/bootstrap/cache"
    ok "droits d'écriture de storage/ rétablis"
fi
if [[ ! -f "$API/vendor/autoload.php" || -n "$dependances_php" ]]; then
    (cd "$API" && comme composer install --no-interaction --no-progress) >"$journal" 2>&1
    ok "dépendances PHP installées"
fi
if [[ -z "$(lire APP_KEY)" ]]; then
    (cd "$API" && comme "$PHP" artisan key:generate --force) >"$journal" 2>&1
    ok "clé de l'application créée"
fi
# Un cache de configuration ou de routes périmé masquerait les réglages ci-dessus.
(cd "$API" && comme "$PHP" artisan config:clear && comme "$PHP" artisan route:clear) >"$journal" 2>&1

# --- 3 bis. Diagnostic de l'API : base, tables, cache, puis les appels de la page d'accueil --------
etape "Diagnostic de l'API"
diagnostic="$(mktemp --suffix=.php)"
cat >"$diagnostic" <<'DIAGNOSTIC'
#@@DIAGNOSTIC@@
DIAGNOSTIC
chmod 644 "$diagnostic"

renoncer() { # panne que le script ne doit pas réparer seul : configuration précédente remise
    trap - ERR INT TERM
    restaurer "$passage"
    rm -f "$diagnostic"
    arret "$1
Configuration précédente remise. Corrigez ce point, puis relancez le script."
}
demarrer() { # unités systemd possibles : démarre la première installée
    local u
    for u in "$@"; do
        if systemctl cat "$u" >/dev/null 2>&1; then
            systemctl enable --now "$u" >"$journal" 2>&1 || return 1
            sleep 3
            ok "$u démarré"
            return 0
        fi
    done
    return 1
}
artisan() { (cd "$API" && comme "$PHP" artisan "$@") >"$journal" 2>&1; }
mot_de_passe_base() { # tel que Laravel le lit dans .env (guillemets et caractères spéciaux compris)
    comme "$PHP" -r 'chdir($argv[1]); require "vendor/autoload.php"; $a = require "bootstrap/app.php";
        $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo config("database.connections.".config("database.default").".password");' "$API" 2>/dev/null
}
port_direct() { local p; p="$(lire DB_DIRECT_PORT)"; [[ -n "$p" ]] || p="$(lire DB_PORT)"; echo "${p:-5432}"; }
admin_pg() { (cd / && runuser -u postgres -- env PGDATABASE=postgres psql -X -qtA -v ON_ERROR_STOP=1 -p "$(port_direct)" "$@"); }
# Aligne PostgreSQL sur api/.env : compte et base créés s'ils manquent, mot de passe du compte remplacé.
reparer_compte() {
    local compte base secret existe question
    compte="$(lire DB_USERNAME)"
    base="$(lire DB_DATABASE)"
    [[ "$(lire DB_HOST)" =~ ^(127\.0\.0\.1|localhost)$ ]] || return 1
    [[ "$compte" =~ ^[A-Za-z_][A-Za-z0-9_]*$ && "$base" =~ ^[A-Za-z_][A-Za-z0-9_]*$ && "$compte" != postgres ]] || return 1
    existe="$(admin_pg -c "SELECT count(*) FROM pg_roles WHERE rolname = '$compte'" 2>"$journal")" || return 1
    if [[ "$existe" == 1 ]]; then
        note "le compte PostgreSQL « $compte » existe, mais avec un autre mot de passe que celui de api/.env."
        question="Lui donner celui de api/.env ? (tout autre programme utilisant ce compte devra suivre)"
    else
        note "le compte PostgreSQL « $compte » n'existe pas."
        question="Le créer ?"
    fi
    demander "$question" || return 1
    secret="$(mot_de_passe_base)" || return 1
    if [[ -z "$secret" ]]; then
        secret="$(openssl rand -hex 24)"
        definir DB_PASSWORD "$secret"
        ok "mot de passe généré et enregistré dans api/.env"
    fi
    # Par l'entrée standard : le mot de passe n'apparaît ni à l'écran ni dans la liste des processus.
    printf "%s ROLE \"%s\" LOGIN PASSWORD '%s';\n" "$([[ "$existe" == 1 ]] && echo ALTER || echo CREATE)" \
        "$compte" "${secret//\'/\'\'}" | admin_pg >"$journal" 2>&1 || return 1
    ok "compte PostgreSQL « $compte » aligné sur api/.env"
}
creer_base() {
    local compte base
    compte="$(lire DB_USERNAME)"
    base="$(lire DB_DATABASE)"
    [[ "$(lire DB_HOST)" =~ ^(127\.0\.0\.1|localhost)$ && "$compte$base" =~ ^[A-Za-z0-9_]+$ ]] || return 1
    note "la base « $base » n'existe pas. Bases de ce serveur : $(admin_pg -c 'SELECT datname FROM pg_database WHERE NOT datistemplate' 2>/dev/null | paste -sd' ' || true)"
    demander "Créer la base « $base », vide ?" || return 1
    admin_pg -c "CREATE DATABASE \"$base\" OWNER \"$compte\"" >"$journal" 2>&1 || return 1
    ok "base « $base » créée"
}
sauver_base() {
    local cible="$passage/base.dump"
    command -v pg_dump >/dev/null || return 1
    # Mot de passe transmis par l'environnement : jamais visible dans la liste des processus.
    PGPASSWORD="$(mot_de_passe_base)" pg_dump -Fc -h "$(lire DB_HOST)" -p "$(port_direct)" \
        -U "$(lire DB_USERNAME)" -f "$cible" "$(lire DB_DATABASE)" >"$journal" 2>&1 || return 1
    ok "base sauvegardée : $cible"
}

declare -A tente=()
ignorer=""
while :; do
    brut="$(comme env CRM_IGNORER_MIGRATIONS="$ignorer" "$PHP" "$diagnostic" "$API" 2>"$journal" || true)"
    sortie="$(grep -E '^[A-Z_]+\|' <<<"$brut" | tail -n1 || true)"
    [[ -n "$sortie" ]] || renoncer "l'API ne démarre pas. Réponse de PHP :
$(tail -n 5 "$journal")
$(tail -n 5 <<<"$brut")
$(tail -n 200 "$API/storage/logs/laravel.log" 2>/dev/null | grep -aE '\.(ERROR|CRITICAL)' | tail -n 1 | cut -c1-400 || true)"
    panne="${sortie%%|*}"
    detail="${sortie#*|}"
    [[ "$panne" != OK ]] || break
    # Une réparation n'est tentée qu'une fois : si la panne persiste, elle est expliquée.
    deja="${tente["$panne$detail"]:-}"
    tente["$panne$detail"]=1

    case "$panne" in
        EXTENSION)
            paquet="php$("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')-$detail"
            [[ -z "$deja" ]] && apt-get install -y -qq "$paquet" >"$journal" 2>&1 \
                || renoncer "l'extension PHP « $detail » manque (paquet $paquet)."
            ok "extension PHP $detail installée"
            ;;
        BASE_ARRETEE)
            note "base de données injoignable : $detail"
            if [[ "$(lire DB_PORT)" == 6432 ]]; then demarrer pgbouncer.service || true; fi
            [[ -z "$deja" ]] && demarrer postgresql.service \
                || renoncer "PostgreSQL ne répond pas sur $(lire DB_HOST):$(lire DB_PORT) (DB_HOST et DB_PORT de $API/.env). Ports PostgreSQL de ce serveur : $(ss -ltnpH | grep postgres | grep -oP ':\K[0-9]+(?= )' | sort -u | paste -sd' ' || true)"
            ;;
        BASE_IDENTIFIANTS)
            [[ -z "$deja" ]] && reparer_compte && continue
            renoncer "PostgreSQL refuse le compte « $(lire DB_USERNAME) » : DB_USERNAME ou DB_PASSWORD est faux dans $API/.env.
$detail"
            ;;
        BASE_ABSENTE)
            [[ -z "$deja" ]] && creer_base && continue
            renoncer "la base « $(lire DB_DATABASE) » n'existe pas (DB_DATABASE dans $API/.env). Si elle doit être créée :
  sudo -u postgres createdb -O $(lire DB_USERNAME) $(lire DB_DATABASE)"
            ;;
        BASE_VIDE)
            note "la base « $(lire DB_DATABASE) » est vide : aucune table du CRM."
            [[ -z "$deja" ]] || renoncer "les tables n'ont pas pu être créées."
            demander "Créer les tables et les rôles ?" \
                || renoncer "tables absentes. À lancer : cd $API && php artisan migrate --force && php artisan db:seed --class=RolesAndPermissionsSeeder --force"
            artisan migrate --force
            artisan db:seed --class=RolesAndPermissionsSeeder --force
            nouvelle_base=1
            ok "tables et rôles créés"
            ;;
        MIGRATIONS)
            note "$detail mise(s) à jour de la base en attente : le code est plus récent que la base."
            if [[ -z "$deja" ]] && demander "Sauvegarder la base, puis les appliquer ?"; then
                sauver_base || renoncer "la sauvegarde de la base a échoué, rien n'a été modifié : $(tail -n 3 "$journal")"
                artisan migrate --force
                ok "base mise à jour"
            else
                ignorer=1
            fi
            ;;
        REDIS)
            note "Redis : $detail"
            [[ -z "$deja" && "$detail" =~ (refused|timed|No\ such) ]] && demarrer redis-server.service redis.service \
                || renoncer "Redis ne répond pas correctement (REDIS_HOST, REDIS_PORT, REDIS_PASSWORD de $API/.env). $detail"
            ;;
        *)
            renoncer "$panne : $detail"
            ;;
    esac
done
rm -f "$diagnostic"
ok "base de données, cache et premiers appels de l'API fonctionnent"

# --- 3 ter. Import des données transférées -----------------------------------------------------------
donnees="$paquet_code/crm-donnees.tar.gz"
importer() {
    local base compte lot copie remplacee empreinte existant confirmation s
    base="$(lire DB_DATABASE)"
    compte="$(lire DB_USERNAME)"
    empreinte="$SAUVEGARDES/importe-$(sha256sum "$donnees" | cut -c1-16)"
    etape "Données à importer"
    if [[ -e "$empreinte" ]]; then
        ok "ce fichier a déjà été importé : rien à faire (pour recommencer : sudo rm $empreinte)"
        return 0
    fi
    lot="$(mktemp -d)"
    tar -xzf "$donnees" -C "$lot" --no-same-owner donnees.sql migrations.txt resume.txt fichiers
    ok "fichier reçu : $(head -c 200 "$lot/resume.txt")"
    base_pg() { admin_pg -d "$base" "$@"; }
    fermer_base() { # coupe les connexions restantes (une base ouverte ne peut être ni copiée ni renommée)
        admin_pg -c "SELECT count(pg_terminate_backend(pid)) FROM pg_stat_activity WHERE datname = '$1' AND pid <> pg_backend_pid()"
    }

    if ! base_pg -c 'SELECT migration FROM migrations ORDER BY migration' 2>"$journal" | sort | cmp -s - <(sort "$lot/migrations.txt"); then
        note "import impossible : ces données viennent d'une autre version du code que celle du serveur.
       Acceptez la mise à jour de la base proposée plus haut, puis relancez ce script."
        rm -rf "$lot"
        return 0
    fi
    existant="$(base_pg -c "SELECT (SELECT count(*) FROM users) || ' compte(s), ' || (SELECT count(*) FROM customers) || ' client(s), ' || (SELECT count(*) FROM tickets) || ' ticket(s)'")"
    note "la base du serveur contient $existant. L'import REMPLACE tout son contenu (sauvegardé avant)."
    if [[ "$(base_pg -c 'SELECT count(*) FROM users')" == 0 ]]; then
        demander "Importer ?" || { rm -rf "$lot"; return 0; }
    else
        confirmation=""
        [[ ! -t 0 ]] || read -r -p "  Tapez REMPLACER pour confirmer, Entrée pour ne rien changer : " confirmation || true
        [[ "$confirmation" == REMPLACER ]] || { ok "données du serveur conservées"; rm -rf "$lot"; return 0; }
    fi

    sauver_base || renoncer "la sauvegarde de la base a échoué, rien n'a été importé : $(tail -n 3 "$journal")"
    for s in "${SERVICES[@]}"; do systemctl stop "$s" 2>/dev/null || true; done
    # L'import se fait dans une copie, échangée avec la base d'un seul coup s'il réussit : en cas d'échec,
    # la base du serveur n'a jamais été touchée.
    copie="${base}_import"
    remplacee="${base}_remplacee"
    admin_pg -c "DROP DATABASE IF EXISTS \"$copie\"" >"$journal" 2>&1
    if ! {
        fermer_base "$base" &&
            admin_pg -c "CREATE DATABASE \"$copie\" TEMPLATE \"$base\" OWNER \"$compte\"" &&
            {
                # Une seule transaction ; contraintes et déclencheurs suspendus pour cette session seulement.
                echo 'BEGIN; SET LOCAL session_replication_role = replica;'
                admin_pg -d "$base" -c "SELECT 'TRUNCATE ' || string_agg(format('%I.%I', schemaname, tablename), ', ') || ' RESTART IDENTITY CASCADE;'
                    FROM pg_tables WHERE schemaname = 'public' AND tablename <> 'migrations'"
                cat "$lot/donnees.sql"
                echo 'COMMIT;'
            } | admin_pg -d "$copie" &&
            fermer_base "$base" &&
            admin_pg -c "BEGIN; ALTER DATABASE \"$base\" RENAME TO \"$remplacee\"; ALTER DATABASE \"$copie\" RENAME TO \"$base\"; COMMIT;"
    } >"$journal" 2>&1; then
        existant="$(grep -m1 -iE 'error|erreur' "$journal" || tail -n 1 "$journal")"
        admin_pg -c "DROP DATABASE IF EXISTS \"$copie\"" >/dev/null 2>&1 || true
        rm -rf "$lot"
        renoncer "l'import a échoué, la base du serveur est inchangée : $existant"
    fi
    admin_pg -c "DROP DATABASE \"$remplacee\"" >"$journal" 2>&1 || note "ancienne base à supprimer à la main : $remplacee"
    ok "données importées dans « $base »"

    # Fichiers liés aux données : sans eux, logos et pièces jointes seraient des liens cassés.
    install -d -o "$proprio" -g "$groupe" "$API/public/images/branding" "$API/storage/app/private/attachments"
    cp -r "$lot/fichiers/branding/." "$API/public/images/branding/"
    cp -r "$lot/fichiers/attachments/." "$API/storage/app/private/attachments/"
    chown -R "$proprio:$groupe" "$API/public/images" "$API/storage/app/private/attachments"
    chmod -R u=rwX,go=rX "$API/public/images"
    rm -rf "$lot"
    ok "logos, icône et pièces jointes copiés"
    artisan cache:clear
    nouvelle_base=""
    importees=1
    touch "$empreinte"
}
if [[ -f "$donnees" ]]; then importer; fi

# --- 4. Front --------------------------------------------------------------------------------------
etape "Construction du front (une à trois minutes)"
{
    echo "# Généré par crm-installation-complete.sh : adresses figées au build, relancer le script si l'IP change."
    echo "NEXT_PUBLIC_API_URL=https://$ip:$PORT_PUBLIC_API"
    echo "API_INTERNAL_URL=http://127.0.0.1:$PORT_API"
    echo "NEXT_PUBLIC_REVERB_APP_KEY=$reverb_cle"
    echo "NEXT_PUBLIC_REVERB_HOST=$ip"
    echo "NEXT_PUBLIC_REVERB_PORT=$PORT_PUBLIC_API"
    echo "NEXT_PUBLIC_REVERB_SCHEME=https"
} >"$WEB/.env.production.local"
chown "$proprio:$groupe" "$WEB/.env.production.local"
if [[ ! -f "$WEB/node_modules/next/dist/bin/next" || -n "$dependances_front" ]]; then
    (cd "$WEB" && comme npm ci --no-audit --no-fund) >"$journal" 2>&1
    ok "dépendances du front installées"
fi
if [[ -d "$WEB/.next" ]]; then
    tar -cf "$passage/front.tar" --exclude=.next/cache --exclude=.next/dev -C "$WEB" .next
    front_garde="$passage/front.tar"
fi
(cd "$WEB" && comme env NODE_ENV=production npm run build) >"$journal" 2>&1
ok "front construit"

# --- 5. Services -----------------------------------------------------------------------------------
etape "Services"
unite() { # nom, dossier, description, commande, [variable d'environnement]
    cat >"/etc/systemd/system/$1.service" <<UNIT
[Unit]
Description=CRM - $3
After=network-online.target postgresql.service redis-server.service
Wants=network-online.target

[Service]
User=$proprio
Group=$groupe
WorkingDirectory="$2"
Environment=PATH=$(dirname "$NODE"):$(dirname "$PHP"):/usr/local/bin:/usr/bin:/bin
${5:+Environment=$5}
ExecStart=$4
Restart=always
RestartSec=3
TimeoutStopSec=40
NoNewPrivileges=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
UNIT
    # WorkingDirectory n'accepte pas les guillemets : chemin brut.
    sed -i "s|^WorkingDirectory=.*|WorkingDirectory=$2|" "/etc/systemd/system/$1.service"
    installes+=("$1")
}
installes=()

# Octane (RoadRunner) si le projet le fournit ; sinon le serveur PHP intégré, moins performant.
serveur="$PHP artisan serve --host=127.0.0.1 --port=$PORT_API --no-reload"
variable=PHP_CLI_SERVER_WORKERS=8
if [[ -d "$API/vendor/laravel/octane" && -f "$API/vendor/bin/rr" ]]; then
    rr_present() { [[ -x "$API/rr" ]] || [[ -x /usr/local/bin/rr || -x /usr/bin/rr ]]; }
    if ! rr_present; then
        (cd "$API" && comme "$PHP" vendor/bin/rr get-binary --location "$API" --no-interaction) >"$journal" 2>&1 || true
        [[ ! -f "$API/rr" ]] || chmod 755 "$API/rr"
    fi
    if rr_present; then
        # Octane teste d'abord que son port est libre : sans cette limite, un pare-feu muet le ferait attendre 60 s.
        serveur="$PHP -d default_socket_timeout=3 artisan octane:start --server=roadrunner --host=127.0.0.1 --port=$PORT_API --workers=4 --max-requests=1000"
        variable=OCTANE_STATE_FILE=$API/storage/logs/octane-lan-state.json
    fi
fi
[[ "$serveur" == *octane* ]] || note "RoadRunner indisponible : serveur PHP intégré utilisé (suffisant pour quelques utilisateurs)."
unite crm-lan-api "$API" "API" "$serveur" "$variable"
unite crm-lan-web "$WEB" "front" "$NODE node_modules/next/dist/bin/next start -p $PORT_WEB -H 127.0.0.1" NODE_ENV=production

# Tâches de fond. Trois cas : déjà gérée par un autre service (laissée), lancée à la main dans un terminal
# (la nôtre prendra le relais au prochain démarrage), absente (démarrée maintenant).
differes=()
fond() { # nom, description, motif du processus, commande
    local pid
    if ! systemctl is-active -q "$1"; then
        for pid in $(pgrep -f "$3" || true); do
            if grep -qs 'system\.slice' "/proc/$pid/cgroup"; then
                note "$2 : déjà gérée par un autre service, laissée en place."
                return 0
            fi
            differes+=("$1")
            unite "$1" "$API" "$2" "$4"
            note "$2 : lancée à la main ; le service prendra le relais au prochain démarrage du serveur."
            return 0
        done
    fi
    unite "$1" "$API" "$2" "$4"
}
file="$(lire QUEUE_CONNECTION)"
file="${file:-database}"
if [[ "$file" != sync ]]; then
    fond crm-lan-queue "file de traitements" 'artisan queue:(work|listen) .*(high|default)' \
        "$PHP artisan queue:work $file --queue=high,default,low --sleep=1 --tries=3 --timeout=120 --max-time=3600"
    if grep -q "'$file-long'" "$API/config/queue.php"; then
        fond crm-lan-queue-long "traitements longs" 'artisan queue:(work|listen) .*-long' \
            "$PHP artisan queue:work $file-long --queue=long --sleep=3 --tries=1 --timeout=900 --max-time=3600"
    fi
fi
if grep -rqs 'schedule:run' /etc/cron.d /etc/crontab /var/spool/cron/crontabs; then
    note "planificateur : déjà lancé par cron, laissé en place."
else
    fond crm-lan-scheduler "planificateur" 'artisan schedule:work' "$PHP artisan schedule:work"
fi
if [[ -n "$reverb_cle" ]]; then
    fond crm-lan-reverb "temps réel" 'artisan reverb:start' "$PHP artisan reverb:start --host=127.0.0.1 --port=$port_reverb"
fi
systemctl daemon-reload
systemctl enable "${installes[@]}" >"$journal" 2>&1
for s in "${installes[@]}"; do
    [[ " ${differes[*]} " == *" $s "* ]] || systemctl restart "$s" >"$journal" 2>&1
done

# Services du système dont le CRM dépend : lancés à chaque démarrage du serveur.
for s in postgresql redis-server pgbouncer; do
    if systemctl cat "$s.service" >/dev/null 2>&1; then systemctl enable "$s" >"$journal" 2>&1; fi
done

attendre() { # service, adresse
    local _
    for _ in $(seq 1 45); do
        if curl -fsS -m 5 -o /dev/null "$2" 2>/dev/null; then ok "$1 répond"; return 0; fi
        sleep 1
    done
    journalctl -u "$1" -n 25 --no-pager >"$journal" 2>&1 || true
    return 1
}
attendre crm-lan-api "http://127.0.0.1:$PORT_API/up"
attendre crm-lan-web "http://127.0.0.1:$PORT_WEB/connexion"

# --- 6. HTTPS et Nginx ------------------------------------------------------------------------------
etape "HTTPS"
certificat="$(mktemp)"
cat >"$certificat" <<'CERTIFICAT'
#@@CERTIFICAT@@
CERTIFICAT
CRM_TLS_DIR="$TLS" bash "$certificat" "$ip" >"$journal" 2>&1
rm -f "$certificat"
ok "certificat valable pour $ip"

cat >"$SITE" <<NGINX
# Généré par crm-installation-complete.sh. Front : https://$ip ; API et temps réel : https://$ip:$PORT_PUBLIC_API.
server {
    listen 80;
    server_name $ip;
    server_tokens off;
    return 301 https://\$host\$request_uri;
}

server {
    listen 443 ssl http2;
    server_name $ip;
    ssl_certificate     $TLS/serveur.crt;
    ssl_certificate_key $TLS/serveur.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    server_tokens off;
    gzip on;
    gzip_proxied any;
    gzip_types application/javascript text/css application/json image/svg+xml;

    location / {
        proxy_pass http://127.0.0.1:$PORT_WEB;
        proxy_http_version 1.1;
        proxy_set_header Connection "";
        proxy_set_header Host \$http_host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_read_timeout 60s;
    }
}

server {
    listen $PORT_PUBLIC_API ssl http2;
    server_name $ip;
    ssl_certificate     $TLS/serveur.crt;
    ssl_certificate_key $TLS/serveur.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    server_tokens off;
    client_max_body_size 12m;
    gzip on;
    gzip_proxied any;
    gzip_types application/json application/problem+json image/svg+xml;

    location ~ /\.(?!well-known) {
        deny all;
    }

    # Temps réel (WebSocket Reverb).
    location ~ ^/app/ {
        proxy_pass http://127.0.0.1:$port_reverb;
        proxy_http_version 1.1;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host \$http_host;
        proxy_read_timeout 120s;
    }

    location / {
        proxy_pass http://127.0.0.1:$PORT_API;
        proxy_http_version 1.1;
        proxy_set_header Connection "";
        proxy_set_header Host \$http_host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header X-Forwarded-Port \$server_port;
        proxy_hide_header X-Powered-By;
        proxy_read_timeout 60s;
    }
}
NGINX
ln -sfn "$SITE" /etc/nginx/sites-enabled/crm-lan.conf
nginx -t >"$journal" 2>&1
systemctl enable nginx >"$journal" 2>&1
systemctl reload-or-restart nginx >"$journal" 2>&1
ok "Nginx configuré"

if command -v ufw >/dev/null && ufw status | grep -q '^Status: active'; then
    reseau="$(ip -4 route show proto kernel scope link src "$ip" | awk '{print $1; exit}')"
    if [[ "$reseau" == */* ]]; then
        ufw allow from "$reseau" to any port 80,443,$PORT_PUBLIC_API proto tcp >"$journal" 2>&1
        ok "pare-feu ouvert au réseau $reseau seulement"
    fi
fi

# --- 7. Vérification : les mêmes appels que le navigateur ---------------------------------------------
etape "Vérification"
sleep 1
appel() { curl -sS -m 20 --cacert "$TLS/autorite.crt" "$@"; }
verifier() { # libellé, valeur obtenue, valeur attendue
    if [[ "$2" == "$3" ]]; then ok "$1"; return 0; fi
    {
        echo "$1 : obtenu « $2 », attendu « $3 »"
        # Cause écrite par l'API (première ligne de la dernière erreur, sans la pile d'appels).
        find "$API/storage/logs" -name '*.log' -newer "$passage" -exec grep -hE '\.(ERROR|CRITICAL|EMERGENCY)' {} + | tail -n 1 | cut -c1-600 || true
        journalctl -u crm-lan-api -n 8 --no-pager -o cat || true
    } >"$journal" 2>&1
    return 1
}
front="https://$ip"
api="https://$ip:$PORT_PUBLIC_API"
verifier "page de connexion" "$(appel -o /dev/null -w '%{http_code}' "$front/connexion")" 200
verifier "branding" "$(appel -o /dev/null -w '%{http_code}' "$api/v1/branding")" 200
verifier "auth/me répond (401 : personne n'est connecté)" \
    "$(appel -o /dev/null -w '%{http_code}' -H "Origin: $front" -H 'Accept: application/json' "$api/v1/auth/me")" 401
autorise="$(appel -o /dev/null -D - -X OPTIONS -H "Origin: $front" -H 'Access-Control-Request-Method: GET' \
    -H 'Access-Control-Request-Headers: x-request-id' "$api/v1/auth/me" | tr -d '\r' | awk 'tolower($1)=="access-control-allow-origin:"{print $2}')"
verifier "CORS : le front est autorisé" "$autorise" "$front"

etape "Images et vidéos"
casses=()
controler() { # adresse d'un média
    local code
    code="$(appel -o /dev/null -w '%{http_code}' -r 0-0 "$1" 2>/dev/null || true)"
    [[ "$code" == 200 || "$code" == 206 ]] || casses+=("$1 (réponse $code)")
}
total=0
# Logos et icône déclarés dans les réglages.
while read -r media; do
    [[ -n "$media" ]] || continue
    controler "$media"
    total=$((total + 1))
done < <(appel "$api/v1/branding" | "$PHP" -r '$d = json_decode(stream_get_contents(STDIN), true)["data"] ?? [];
    foreach (["logo_url", "logo_dark_url", "favicon_url"] as $k) { if (! empty($d[$k])) { echo $d[$k], "\n"; } }')
# Fichiers du front (page de connexion, guides vidéo).
while read -r media; do
    controler "$front/$media"
    total=$((total + 1))
done < <(cd "$WEB/public" 2>/dev/null && find . -type f -printf '%P\n' | grep -v ' ')
# Vidéos annoncées par le guide mais absentes du serveur.
if [[ -f "$WEB/src/features/guide/model.ts" ]]; then
    while read -r guide; do
        for extension in mp4 jpg vtt; do
            [[ -f "$WEB/public/videos/guide/$guide.$extension" ]] || casses+=("guide $guide.$extension absent")
        done
    done < <(grep -oP '"\K[0-9]{2}-[a-z0-9-]+(?=")' "$WEB/src/features/guide/model.ts" | sort -u)
fi
if ((${#casses[@]} == 0)); then
    ok "$total médias vérifiés, aucun lien cassé"
else
    note "${#casses[@]} média(s) manquant(s) :"
    printf '         %s\n' "${casses[@]:0:12}"
fi

etape "Démarrage automatique avec le serveur"
for s in nginx postgresql redis-server pgbouncer "${installes[@]}"; do
    if systemctl cat "$s.service" >/dev/null 2>&1; then
        printf '  %-22s au démarrage : %-9s maintenant : %s\n' "$s" \
            "$(systemctl is-enabled "$s" 2>/dev/null || true)" "$(systemctl is-active "$s" 2>/dev/null || true)"
    fi
done
trap - ERR INT TERM

if [[ -n "${importees:-}" ]]; then
    note "données importées : connectez-vous avec vos identifiants habituels. La double authentification est à
       réactiver à la première connexion. Supprimez ensuite $moi (il contient des données personnelles)."
fi
if [[ -n "$ignorer" ]]; then
    note "des mises à jour de la base restent en attente : relancez le script pour les appliquer."
fi
if [[ -n "${nouvelle_base:-}" ]]; then
    note "base neuve : créez votre compte avec « cd $API && php artisan crm:create-super-admin »."
fi
maison="$(getent passwd "$proprio" | cut -d: -f6)"
install -o "$proprio" -g "$groupe" -m 644 "$TLS/autorite.crt" "$maison/autorite-crm.crt"
rm -f "$journal"

cat <<FIN

==> TERMINÉ. Adresse du CRM : https://$ip

Sur chaque poste, une seule fois (sinon le navigateur bloque l'API) :
  1. récupérez $maison/autorite-crm.crt ;
  2. sous Windows, PowerShell administrateur : certutil -addstore -f Root autorite-crm.crt
  3. fermez puis rouvrez le navigateur.

Vos anciens « npm run dev » et « php artisan serve » ne servent plus : vous pouvez les arrêter.
État des services : systemctl status 'crm-lan-*'       Annuler : sudo bash $0 --annuler
FIN
