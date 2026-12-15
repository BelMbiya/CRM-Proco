#!/usr/bin/env bash
# Pile LOCALE du CRM dans Ubuntu (WSL2, réseau miroir) — même architecture que la production :
#   Nginx (une seule adresse : http://localhost ou http://<IP du poste>) → Octane/RoadRunner :8000 → PgBouncer :6432 → PostgreSQL 17 :5433
#   Redis (sessions, cache, files, limites de débit) · files standard et longues · planificateur · Reverb :8080
#
# Usage (root) : sudo bash deploy/local/setup-wsl.sh [chemin/vers/dump.pgcustom]
#   - Idempotent : relançable sans perte ; les secrets générés au premier passage sont conservés.
#   - Le dump (facultatif) n'est restauré que si la base `crm` est vide.
#   - Les secrets (mots de passe PostgreSQL et Redis) sont générés ici, stockés dans /etc/crm/crm.env
#     (root:belami, 640) et ne sont JAMAIS affichés.
#   - PostgreSQL Windows (5432) n'est pas touché : Ubuntu utilise 5433.
set -euo pipefail

APP_USER="${CRM_LOCAL_USER:-belami}"
REPO="/mnt/d/Dev/Projects/CRM"
API=/srv/crm/api            # copie sur disque Linux, publiée par crm-sync (voir sync.sh)
HERE="$REPO/deploy/local"
ENV_FILE=/etc/crm/crm.env
PG_PORT=5433
DUMP="${1:-}"

say() { printf '\n== %s\n' "$*"; }

[[ $EUID -eq 0 ]] || { echo "À lancer en root (sudo)." >&2; exit 1; }

# --- 1. Secrets (générés une seule fois) -------------------------------------------------------
say "Secrets locaux"
install -d -m 750 -o root -g "$APP_USER" /etc/crm
if [[ -f $ENV_FILE ]]; then
  DB_PASSWORD=$(grep '^DB_PASSWORD=' "$ENV_FILE" | cut -d= -f2- || true)
  REDIS_PASSWORD=$(grep '^REDIS_PASSWORD=' "$ENV_FILE" | cut -d= -f2- || true)
  REVERB_APP_KEY=$(grep '^REVERB_APP_KEY=' "$ENV_FILE" | cut -d= -f2- || true)
  REVERB_APP_SECRET=$(grep '^REVERB_APP_SECRET=' "$ENV_FILE" | cut -d= -f2- || true)
  BACKUP_ARCHIVE_PASSWORD=$(grep '^BACKUP_ARCHIVE_PASSWORD=' "$ENV_FILE" | cut -d= -f2- || true)
  BACKUP_VERIFY_DB_PASSWORD=$(grep '^BACKUP_VERIFY_DB_PASSWORD=' "$ENV_FILE" | cut -d= -f2- || true)
  echo "conservés ($ENV_FILE)"
fi
# Valeurs manquantes (premier passage, ou ajoutées depuis) : générées.
DB_PASSWORD=${DB_PASSWORD:-$(openssl rand -hex 24)}
REDIS_PASSWORD=${REDIS_PASSWORD:-$(openssl rand -hex 24)}
REVERB_APP_KEY=${REVERB_APP_KEY:-$(openssl rand -hex 10)}       # public (lu par le navigateur)
REVERB_APP_SECRET=${REVERB_APP_SECRET:-$(openssl rand -hex 24)} # secret (signature serveur)
# Chiffrement des archives de sauvegarde (AES-256). À copier dans un coffre-fort : sans lui, aucune
# archive n'est lisible. Lecture (jamais affichée par ce script) : wsl -u root grep BACKUP_ARCHIVE /etc/crm/crm.env
BACKUP_ARCHIVE_PASSWORD=${BACKUP_ARCHIVE_PASSWORD:-$(openssl rand -hex 32)}
VHDX_DRIVE=${CRM_VHDX_DRIVE:-d}
# Rôle de la restauration d'essai (CREATEDB seulement, aucun droit sur la base de l'application).
BACKUP_VERIFY_DB_PASSWORD=${BACKUP_VERIFY_DB_PASSWORD:-$(openssl rand -hex 24)}

cat > "$ENV_FILE" <<EOF
# Généré par deploy/local/setup-wsl.sh — surcharge api/.env pour la pile Ubuntu (les variables
# d'environnement réelles priment sur .env). Ne pas versionner, ne pas copier ailleurs.
# Une seule adresse, sans nom de domaine : le front et l'API sont servis par le même Nginx.
# APP_URL / FRONTEND_URL (liens des e-mails) suivent l'IP du poste : mises à jour par crm-address.
APP_URL=http://localhost
FRONTEND_URL=http://localhost
CORS_ALLOWED_ORIGINS=http://localhost
SANCTUM_STATEFUL_DOMAINS=same-origin,localhost,127.0.0.1
SESSION_DOMAIN=null
# Nginx (127.0.0.1) transmet l'IP réelle : limites de débit et audit par utilisateur, pas par proxy.
TRUSTED_PROXIES=127.0.0.1
SESSION_SECURE_COOKIE=false
CRM_PROBLEM_BASE_URI=http://localhost/problems
# Logo de l'instance en URL relative : servi à l'adresse de la page (localhost ou IP du poste).
PUBLIC_IMAGES_URL=/images

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=6432
DB_DATABASE=crm
DB_CONSOLE_DATABASE=crm_console
DB_POOLER=pgbouncer
DB_USERNAME=crm_app
DB_PASSWORD=$DB_PASSWORD
DB_DIRECT_HOST=127.0.0.1
DB_DIRECT_PORT=$PG_PORT
DB_DIRECT_DATABASE=crm
DB_DUMP_BINARY_PATH=/usr/lib/postgresql/17/bin

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=$REDIS_PASSWORD
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=crm-local
REVERB_APP_KEY=$REVERB_APP_KEY
REVERB_APP_SECRET=$REVERB_APP_SECRET
REVERB_SERVER_HOST=127.0.0.1
REVERB_SERVER_PORT=8080
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http

OCTANE_SERVER=roadrunner
BACKUP_LOCAL_PATH=/var/lib/crm/backups
BACKUP_ARCHIVE_PASSWORD=$BACKUP_ARCHIVE_PASSWORD
BACKUP_VERIFY_DB_USERNAME=crm_restore_check
BACKUP_VERIFY_DB_PASSWORD=$BACKUP_VERIFY_DB_PASSWORD
# Le disque d'Ubuntu (~1 To annoncé) est un fichier ext4.vhdx posé sur un disque Windows : c'est lui la
# vraie limite. Lettre du disque qui l'héberge : variable CRM_VHDX_DRIVE (défaut d).
CRM_DISK_CHECK_PATHS="Disque ${VHDX_DRIVE^^}:=/mnt/$VHDX_DRIVE"
EOF
chown root:"$APP_USER" "$ENV_FILE"
chmod 640 "$ENV_FILE"

cat > /usr/local/bin/crm-env <<'EOF'
#!/bin/sh
# Lance une commande avec l'environnement de la pile locale (ex. : crm-env php artisan migrate).
set -a
. /etc/crm/crm.env
set +a
exec "$@"
EOF
chmod 755 /usr/local/bin/crm-env
install -m 755 "$HERE/address.sh" /usr/local/bin/crm-address
install -d -o "$APP_USER" -g "$APP_USER" /var/log/crm /var/lib/crm /var/lib/crm/backups

# --- 2. PostgreSQL 17 (port 5433) --------------------------------------------------------------
say "PostgreSQL 17"
pg_lsclusters | grep -q '^17 *main' || pg_createcluster 17 main --port=$PG_PORT --start
pg_ctlcluster 17 main start 2>/dev/null || true
PSQL=(sudo -u postgres psql -p $PG_PORT -v ON_ERROR_STOP=1 -qtA)

# Réglages adaptés au poste (production : voir docs/exploitation/deploiement-serveur.md, étape 4).
"${PSQL[@]}" <<'SQL'
ALTER SYSTEM SET listen_addresses = '127.0.0.1';
ALTER SYSTEM SET password_encryption = 'scram-sha-256';
ALTER SYSTEM SET shared_buffers = '512MB';
ALTER SYSTEM SET effective_cache_size = '1536MB';
ALTER SYSTEM SET work_mem = '16MB';
ALTER SYSTEM SET maintenance_work_mem = '128MB';
ALTER SYSTEM SET max_connections = 100;
ALTER SYSTEM SET random_page_cost = 1.1;
ALTER SYSTEM SET timezone = 'UTC';
ALTER SYSTEM SET log_min_duration_statement = 500;
SQL
pg_ctlcluster 17 main restart

# Rôle applicatif : mot de passe passé par variable psql, jamais sur la ligne de commande.
"${PSQL[@]}" -v pw="$DB_PASSWORD" <<'SQL'
SELECT 'CREATE ROLE crm_app LOGIN' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'crm_app') \gexec
ALTER ROLE crm_app WITH LOGIN PASSWORD :'pw';
SELECT 'CREATE DATABASE crm OWNER crm_app' WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'crm') \gexec
SQL

# Restauration d'essai hebdomadaire (docs/exploitation/sauvegardes.md §3.2) : rôle dédié, CREATEDB seul.
"${PSQL[@]}" -v pw="$BACKUP_VERIFY_DB_PASSWORD" <<'SQL'
SELECT 'CREATE ROLE crm_restore_check LOGIN CREATEDB' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'crm_restore_check') \gexec
ALTER ROLE crm_restore_check WITH LOGIN CREATEDB NOSUPERUSER NOCREATEROLE PASSWORD :'pw';
SQL

tables=$("${PSQL[@]}" -d crm -c "SELECT count(*) FROM pg_tables WHERE schemaname = 'public'")
if [[ $tables -eq 0 && -n $DUMP ]]; then
  say "Restauration de la copie de la base Windows"
  PGPASSWORD="$DB_PASSWORD" pg_restore --no-owner --no-privileges --exit-on-error \
    -h 127.0.0.1 -p $PG_PORT -U crm_app -d crm "$DUMP"
  echo "restaurée : $("${PSQL[@]}" -d crm -c "SELECT count(*) FROM pg_tables WHERE schemaname = 'public'") tables"
else
  echo "base crm : $tables tables (aucune restauration)"
fi

# --- 3. PgBouncer (mode transaction) -----------------------------------------------------------
say "PgBouncer"
sed "s/port=5432/port=$PG_PORT/g" "$REPO/deploy/pgbouncer/pgbouncer.ini" > /etc/pgbouncer/pgbouncer.ini
# userlist : hachage SCRAM lu dans le catalogue (le mot de passe en clair n'y figure pas).
"${PSQL[@]}" -c "SELECT format('\"%s\" \"%s\"', rolname, rolpassword) FROM pg_authid WHERE rolname = 'crm_app'" \
  > /etc/pgbouncer/userlist.txt
chown postgres:postgres /etc/pgbouncer/pgbouncer.ini /etc/pgbouncer/userlist.txt
chmod 640 /etc/pgbouncer/pgbouncer.ini /etc/pgbouncer/userlist.txt
systemctl enable --now pgbouncer >/dev/null 2>&1
systemctl restart pgbouncer

# --- 4. Redis (mot de passe, pas d'éviction) ---------------------------------------------------
say "Redis"
cat > /etc/redis/crm-local.conf <<EOF
bind 127.0.0.1 -::1
protected-mode yes
requirepass $REDIS_PASSWORD
maxmemory 512mb
maxmemory-policy noeviction
appendonly yes
appendfsync everysec
EOF
chown redis:redis /etc/redis/crm-local.conf
chmod 640 /etc/redis/crm-local.conf
grep -q '^include /etc/redis/crm-local.conf' /etc/redis/redis.conf \
  || echo 'include /etc/redis/crm-local.conf' >> /etc/redis/redis.conf
systemctl restart redis-server

# --- 4 bis. PHP CLI (OPcache avec cache fichier sur le disque Linux) --------------------------
say "PHP"
install -d -o "$APP_USER" -g "$APP_USER" /var/lib/crm/opcache
PHP_VER=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
install -m 644 "$HERE/php-crm-local.ini" "/etc/php/$PHP_VER/cli/conf.d/90-crm-local.ini"
php -r 'echo "opcache cli : ", ini_get("opcache.enable_cli") ? "actif" : "inactif", PHP_EOL;'

# --- 5. RoadRunner (binaire Linux) -------------------------------------------------------------
say "RoadRunner"
if ! command -v rr >/dev/null; then
  tmp=$(mktemp -d)
  chown "$APP_USER" "$tmp"
  (cd "$tmp" && sudo -u "$APP_USER" php "$REPO/api/vendor/bin/rr" get-binary --location "$tmp" -n >/dev/null)
  install -m 755 "$tmp/rr" /usr/local/bin/rr
  rm -r -- "$tmp"
fi
rr --version

# --- 5 bis. Code sur disque Linux (crm-sync) ---------------------------------------------------
say "Publication du code (/srv/crm/api)"
command -v rsync >/dev/null && [[ -x /usr/bin/composer ]]   || DEBIAN_FRONTEND=noninteractive apt-get install -y -qq rsync composer >/dev/null
install -m 755 "$HERE/sync.sh" /usr/local/bin/crm-sync
CRM_SYNC_NO_RESTART=1 /usr/local/bin/crm-sync

# --- 6. Nginx ----------------------------------------------------------------------------------
say "Nginx"
install -m 644 "$HERE/nginx-crm-local.conf" /etc/nginx/sites-available/crm-local.conf
ln -sfn /etc/nginx/sites-available/crm-local.conf /etc/nginx/sites-enabled/crm-local.conf
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl enable --now nginx >/dev/null 2>&1
systemctl reload nginx

# --- 7. Migrations (connexion directe) puis processus ------------------------------------------
say "Migrations"
sudo -u "$APP_USER" /usr/local/bin/crm-env php "$API/artisan" migrate --force --no-interaction

say "Supervisor (Octane, files, planificateur, Reverb)"
install -m 644 "$HERE/supervisor-crm-local.conf" /etc/supervisor/conf.d/crm-local.conf
systemctl enable --now supervisor >/dev/null 2>&1
supervisorctl reread >/dev/null
supervisorctl update
supervisorctl restart 'crm-local:*' >/dev/null
sleep 6
supervisorctl status

say "Contrôles"
curl -s -o /dev/null -w 'http://localhost/up → %{http_code} en %{time_total}s
' http://127.0.0.1/up
