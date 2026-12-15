#!/usr/bin/env bash
# Publie l'adresse du poste (http://<IP>) dans /etc/crm/crm.env : liens des e-mails (invitations,
# alertes SLA) et URL de l'application. Installé par setup-wsl.sh en /usr/local/bin/crm-address ;
# appelé par start-crm.ps1 à chaque démarrage (l'IP du poste peut changer : DHCP).
#
# Usage (root) : crm-address 192.168.1.20
# Ne redémarre les processus que si l'adresse a changé. N'affiche aucun secret.
set -euo pipefail

ip="${1:-}"
if [[ ! "$ip" =~ ^([0-9]{1,3}\.){3}[0-9]{1,3}$ ]]; then
    echo "Adresse IPv4 attendue (ex. : crm-address 192.168.1.20)." >&2
    exit 2
fi

env_file=/etc/crm/crm.env
url="http://$ip"

if grep -qx "FRONTEND_URL=$url" "$env_file"; then
    echo "Adresse inchangée : $url"
    exit 0
fi

sed -i -E \
    -e "s#^(APP_URL|FRONTEND_URL|CORS_ALLOWED_ORIGINS)=.*#\\1=$url#" \
    -e "s#^CRM_PROBLEM_BASE_URI=.*#CRM_PROBLEM_BASE_URI=$url/problems#" \
    "$env_file"

# Octane lit la configuration au démarrage des workers : redémarrage nécessaire.
supervisorctl restart 'crm-local:*' >/dev/null
echo "Adresse publiée : $url"
