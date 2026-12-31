#!/usr/bin/env bash
# Exporte les données de la pile locale (Ubuntu) pour les transférer sur un serveur : crm-donnees.tar.gz,
# à copier à côté de crm-installation-complete.sh, qui propose alors de les importer.
#
# Usage (root, dans Ubuntu) : bash deploy/lan/exporter-donnees.sh <fichier de sortie>
#
# Exportés : comptes, rôles, clients, tickets, campagnes, questionnaires, réglages, logos, pièces jointes.
# Laissés sur place : secrets 2FA (chiffrés avec la clé de ce poste : chacun la réactive sur le serveur),
# invitations, sessions, files, caches, journal d'audit, métriques, sauvegardes et exports générés.
#
# Le fichier contient des données personnelles et des empreintes de mots de passe : à supprimer après usage.
set -Eeuo pipefail

sortie="${1:?Usage : exporter-donnees.sh <fichier de sortie .tar.gz>}"
port="${CRM_PG_PORT:-5433}"
source="${CRM_PG_BASE:-crm}"
api="${CRM_API:-/srv/crm/api}"
copie="crm_export_$$"

pg() { (cd / && runuser -u postgres -- "$1" -p "$port" "${@:2}"); }
umask 077
tmp="$(mktemp -d)"
nettoyer() {
    rm -rf "$tmp"
    pg dropdb --if-exists "$copie" >/dev/null 2>&1 || true
}
trap nettoyer EXIT

# Travail sur une copie : la base d'origine n'est que lue.
pg createdb "$copie"
pg pg_dump "$source" | pg psql -X -q -v ON_ERROR_STOP=1 -d "$copie" >/dev/null
pg psql -X -q -v ON_ERROR_STOP=1 -d "$copie" <<'SQL'
SET session_replication_role = replica;
UPDATE users SET two_factor_secret = NULL, two_factor_recovery_codes = NULL, two_factor_confirmed_at = NULL, remember_token = NULL;
SQL

exclure=()
for table in audit_logs backup_runs cache cache_locks campaign_exports failed_jobs job_batches jobs migrations \
    password_reset_tokens personal_access_tokens sessions system_metric_points ticket_exports user_invitations; do
    exclure+=("--exclude-table=$table")
done
mkdir -p "$tmp/fichiers/attachments" "$tmp/fichiers/branding"
# Lignes propres à la version de PostgreSQL retirées : le serveur peut en avoir une autre.
pg pg_dump --data-only --no-owner --no-privileges "${exclure[@]}" "$copie" \
    | grep -vE '^(\\(un)?restrict |SET transaction_timeout)' >"$tmp/donnees.sql"
pg psql -X -qtA -d "$copie" -c 'SELECT migration FROM migrations ORDER BY migration' >"$tmp/migrations.txt"
pg psql -X -qtA -d "$copie" -c "SELECT count(*) || ' comptes, ' || (SELECT count(*) FROM customers) || ' clients, ' ||
    (SELECT count(*) FROM tickets) || ' tickets, ' || (SELECT count(*) FROM campaigns) || ' campagnes, ' ||
    (SELECT count(*) FROM questionnaires) || ' questionnaires' FROM users" >"$tmp/resume.txt"
if [[ -d "$api/storage/app/private/attachments" ]]; then cp -a "$api/storage/app/private/attachments/." "$tmp/fichiers/attachments/"; fi
if [[ -d "$api/public/images/branding" ]]; then cp -a "$api/public/images/branding/." "$tmp/fichiers/branding/"; fi

tar -C "$tmp" -czf "$sortie" donnees.sql migrations.txt resume.txt fichiers
echo "Exporté : $(cat "$tmp/resume.txt") → $sortie"
