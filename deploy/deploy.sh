#!/usr/bin/env bash
#
# Déploiement sans coupure du CRM (US-4.4).
#
#   deploy/deploy.sh <ref-git>     déploie une branche, un tag ou un commit (ex. v1.4.0, main)
#   deploy/deploy.sh rollback      revient à la release précédente (sans migration)
#
# Arborescence sur le serveur (CRM_ROOT, /var/www/crm par défaut) :
#   repo/                 clone « nu » du dépôt (git clone --mirror)
#   releases/<horodatage> une release complète (api/ + web/), jamais modifiée après bascule
#   shared/.env           configuration de l'API (secrets) — jamais dans le dépôt
#   shared/web.env        configuration du front (NEXT_PUBLIC_*, lue au build et à l'exécution)
#   shared/storage/       storage/ de l'API (pièces jointes, logs, sauvegardes locales)
#   current -> releases/… release servie (lien basculé atomiquement)
#
# Ordre : construire à côté → migrer → BASCULE ATOMIQUE → démarrer le nouveau front et la nouvelle
# API Octane sur les ports libres, les vérifier → basculer Nginx → arrêter les anciennes instances →
# redémarrer workers, Reverb, planificateur.
# Les migrations doivent rester compatibles avec la release précédente (ajouts d'abord,
# suppressions dans une release ultérieure) : l'ancien code tourne encore quelques secondes.

set -euo pipefail

CRM_ROOT="${CRM_ROOT:-/var/www/crm}"
PHP="${PHP_BIN:-/usr/bin/php}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"
WEB_PORTS=(3000 3001)
UPSTREAM_FILE="${UPSTREAM_FILE:-/etc/nginx/crm-web-upstream.conf}"
API_PORTS=(8000 8001)
API_UPSTREAM_FILE="${API_UPSTREAM_FILE:-/etc/nginx/crm-api-upstream.conf}"

RELEASES="$CRM_ROOT/releases"
SHARED="$CRM_ROOT/shared"
CURRENT="$CRM_ROOT/current"

log() { printf '[deploy %s] %s\n' "$(date -u +%H:%M:%S)" "$*"; }
fail() { log "ÉCHEC : $*"; exit 1; }

artisan() { (cd "$1/api" && "$PHP" artisan "${@:2}" --no-interaction); }

# Port actif lu dans un fichier d'upstream Nginx (front par défaut, API avec $2).
active_port() {
    grep -oE '[0-9]{4,5}' "${1:-$UPSTREAM_FILE}" 2>/dev/null | head -n1 || true
}

# Port libre parmi deux (bleu/vert) : $1 fichier d'upstream, $2 et $3 les deux ports.
idle_port() {
    local active
    active="$(active_port "${1:-$UPSTREAM_FILE}")"
    local first="${2:-${WEB_PORTS[0]}}" second="${3:-${WEB_PORTS[1]}}"
    if [[ "$active" == "$first" ]]; then echo "$second"; else echo "$first"; fi
}

link_shared() {
    local release="$1"
    rm -rf "$release/api/storage"
    ln -s "$SHARED/storage" "$release/api/storage"
    ln -sfn "$SHARED/.env" "$release/api/.env"
    ln -sfn "$SHARED/web.env" "$release/web/.env.production.local"
}

build() {
    local release="$1" version="$2"

    log "API : dépendances de production"
    (cd "$release/api" && composer install --no-dev --prefer-dist --optimize-autoloader --classmap-authoritative --no-interaction --no-progress)

    # Binaire RoadRunner (serveur d'Octane) : téléchargé une fois, partagé entre releases.
    if [[ ! -x "$SHARED/bin/rr" ]]; then
        log "API : récupération du binaire RoadRunner"
        mkdir -p "$SHARED/bin"
        (cd "$release/api" && vendor/bin/rr get-binary --location "$SHARED/bin" --no-interaction)
    fi
    ln -sfn "$SHARED/bin/rr" "$release/api/rr"

    log "Front : dépendances et build"
    (cd "$release/web" && npm ci --no-audit --no-fund && npm run build)

    log "API : caches (version $version)"
    # Variable d'environnement prioritaire sur .env : la version est figée dans le cache de config.
    APP_VERSION="$version" artisan "$release" config:cache
    artisan "$release" route:cache
    artisan "$release" event:cache
    artisan "$release" view:cache
}

# $1 port, $2 chemin vérifié (/connexion pour le front, /up pour l'API).
wait_healthy() {
    local port="$1" path="${2:-/connexion}"
    for _ in $(seq 1 30); do
        if curl -fsS -o /dev/null "http://127.0.0.1:$port$path"; then return 0; fi
        sleep 1
    done
    return 1
}

# Bascule complète vers une release déjà construite (déploiement ou retour arrière).
activate() {
    local release="$1"
    local previous old_port new_port old_api new_api
    previous="$(readlink -f "$CURRENT" 2>/dev/null || true)"
    old_port="$(active_port)"
    new_port="$(idle_port)"
    old_api="$(active_port "$API_UPSTREAM_FILE")"
    new_api="$(idle_port "$API_UPSTREAM_FILE" "${API_PORTS[0]}" "${API_PORTS[1]}")"

    log "Bascule atomique de current → $(basename "$release")"
    ln -sfn "$release" "$CRM_ROOT/current.tmp"
    mv -Tf "$CRM_ROOT/current.tmp" "$CURRENT"   # rename(2) : atomique, jamais de lien absent

    log "Front : démarrage de la nouvelle instance sur le port $new_port"
    # WorkingDirectory=…/current/web est résolu au démarrage : la nouvelle instance sert la
    # nouvelle release, l'ancienne (port $old_port) continue de servir l'ancienne.
    sudo systemctl stop "crm-web@$new_port" 2>/dev/null || true
    sudo systemctl start "crm-web@$new_port"
    if ! wait_healthy "$new_port"; then
        sudo systemctl stop "crm-web@$new_port" || true
        if [[ -n "$previous" ]]; then
            ln -sfn "$previous" "$CRM_ROOT/current.tmp"
            mv -Tf "$CRM_ROOT/current.tmp" "$CURRENT"
        fi
        fail "le front ne répond pas sur le port $new_port : lien current restauré, ancienne instance toujours active"
    fi

    log "API : démarrage de la nouvelle instance Octane sur le port $new_api"
    sudo systemctl stop "crm-api@$new_api" 2>/dev/null || true
    sudo systemctl start "crm-api@$new_api"
    if ! wait_healthy "$new_api" /up; then
        sudo systemctl stop "crm-api@$new_api" "crm-web@$new_port" || true
        if [[ -n "$previous" ]]; then
            ln -sfn "$previous" "$CRM_ROOT/current.tmp"
            mv -Tf "$CRM_ROOT/current.tmp" "$CURRENT"
        fi
        fail "l'API ne répond pas sur le port $new_api : lien current restauré, anciennes instances toujours actives"
    fi

    log "Nginx : trafic du front vers $new_port, de l'API vers $new_api"
    echo "server 127.0.0.1:$new_port;" | sudo tee "$UPSTREAM_FILE" >/dev/null
    echo "server 127.0.0.1:$new_api;" | sudo tee "$API_UPSTREAM_FILE" >/dev/null
    sudo nginx -t
    sudo systemctl reload nginx

    if [[ -n "$old_api" && "$old_api" != "$new_api" ]]; then
        log "API : arrêt propre de l'ancienne instance (port $old_api, requêtes en cours terminées)"
        sudo systemctl stop "crm-api@$old_api"
        sudo systemctl disable "crm-api@$old_api" 2>/dev/null || true
    fi
    sudo systemctl enable "crm-api@$new_api" 2>/dev/null || true

    if [[ -n "$old_port" && "$old_port" != "$new_port" ]]; then
        log "Front : arrêt propre de l'ancienne instance (port $old_port, SIGTERM)"
        sudo systemctl stop "crm-web@$old_port"
        sudo systemctl disable "crm-web@$old_port" 2>/dev/null || true
    fi
    sudo systemctl enable "crm-web@$new_port" 2>/dev/null || true

    log "Workers, temps réel, planificateur : redémarrage après la tâche en cours"
    artisan "$CURRENT" queue:restart
    artisan "$CURRENT" reverb:restart
    artisan "$CURRENT" schedule:interrupt
}

deploy() {
    local ref="$1"
    local stamp release sha version
    stamp="$(date -u +%Y%m%d%H%M%S)"
    release="$RELEASES/$stamp"

    [[ -f "$SHARED/.env" ]] || fail "$SHARED/.env absent"
    [[ -f "$SHARED/web.env" ]] || fail "$SHARED/web.env absent"
    [[ -d "$SHARED/storage" ]] || fail "$SHARED/storage absent"

    log "Récupération de $ref"
    git -C "$CRM_ROOT/repo" fetch --prune --tags origin '+refs/heads/*:refs/heads/*'
    sha="$(git -C "$CRM_ROOT/repo" rev-parse --short=12 "$ref^{commit}")"
    version="$(git -C "$CRM_ROOT/repo" describe --tags --always "$sha" 2>/dev/null || echo "$sha")"

    mkdir -p "$release"
    git -C "$CRM_ROOT/repo" archive "$sha" | tar -x -C "$release"
    link_shared "$release"
    build "$release" "$version"

    log "Contrôle de production"
    artisan "$release" crm:check-production

    log "Migrations (compatibles avec la release en service)"
    artisan "$release" migrate --force

    activate "$release"

    log "Nettoyage : conservation des $KEEP_RELEASES dernières releases"
    ls -1dt "$RELEASES"/*/ | tail -n +"$((KEEP_RELEASES + 1))" | xargs -r rm -rf

    log "Déployé : $version ($(basename "$release"))"
}

rollback() {
    local current previous
    current="$(readlink -f "$CURRENT")"
    previous="$(ls -1dt "$RELEASES"/*/ | sed 's#/$##' | grep -vx "$current" | head -n1 || true)"
    [[ -n "$previous" ]] || fail "aucune release précédente"

    log "Retour arrière vers $(basename "$previous") (aucune migration annulée)"
    activate "$previous"
    log "Retour arrière terminé"
}

case "${1:-}" in
    rollback) rollback ;;
    "" | -h | --help) sed -n '3,7p' "$0" ;;
    *) deploy "$1" ;;
esac
