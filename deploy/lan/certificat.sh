#!/usr/bin/env bash
# Certificat HTTPS pour un serveur de réseau d'entreprise SANS nom de domaine (accès par IP).
#
# Usage (root) : bash deploy/lan/certificat.sh 192.168.1.20
#
# Crée une fois une autorité privée, puis un certificat pour l'IP du serveur. À relancer avant
# l'expiration (825 jours) ou si l'IP change : l'autorité est conservée, rien à refaire sur les postes.
#
# Sécurité : l'autorité ne peut certifier que des IP privées et des noms en .lan. Même volée, sa clé
# ne permet pas d'imiter un site d'Internet. Elle reste sur le serveur, lisible par root seul.
set -euo pipefail

ip="${1:-}"
dir="${CRM_TLS_DIR:-/etc/ssl/crm}"

octet='(25[0-5]|2[0-4][0-9]|1[0-9]{2}|[1-9]?[0-9])'
private="^(10\.$octet|192\.168|172\.(1[6-9]|2[0-9]|3[01]))\.$octet\.$octet$"
if [[ ! "$ip" =~ $private ]]; then
    echo "Adresse IPv4 privée attendue (ex. : certificat.sh 192.168.1.20)." >&2
    exit 2
fi

umask 077
mkdir -p "$dir"
chmod 755 "$dir"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
# Messages d'openssl gardés de côté, et affichés seulement en cas d'échec.
trap 'echo "Échec : certificat non remplacé." >&2; cat "$tmp/journal" >&2' ERR

if [[ ! -f "$dir/autorite.key" || ! -f "$dir/autorite.crt" ]]; then
    cat > "$tmp/ca.cnf" <<'CNF'
[req]
distinguished_name = dn
x509_extensions = ext
prompt = no
[dn]
CN = CRM - Autorite interne
[ext]
basicConstraints = critical, CA:TRUE, pathlen:0
keyUsage = critical, keyCertSign, cRLSign
subjectKeyIdentifier = hash
nameConstraints = critical, @limits
[limits]
permitted;IP.1 = 10.0.0.0/255.0.0.0
permitted;IP.2 = 172.16.0.0/255.240.0.0
permitted;IP.3 = 192.168.0.0/255.255.0.0
permitted;DNS.1 = lan
CNF
    openssl req -x509 -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -sha256 -days 3650 \
        -config "$tmp/ca.cnf" -keyout "$tmp/autorite.key" -out "$tmp/autorite.crt" 2>"$tmp/journal"
    install -m 600 "$tmp/autorite.key" "$dir/autorite.key"
    install -m 644 "$tmp/autorite.crt" "$dir/autorite.crt"
    echo "Autorité interne créée."
else
    echo "Autorité interne conservée."
fi

cat > "$tmp/ext.cnf" <<CNF
basicConstraints = critical, CA:FALSE
keyUsage = critical, digitalSignature
extendedKeyUsage = serverAuth
subjectAltName = IP:$ip
authorityKeyIdentifier = keyid
CNF
# Le nom (CN) contient une espace : un CN pris pour un nom DNS serait refusé par les limites de l'autorité.
openssl req -new -newkey ec -pkeyopt ec_paramgen_curve:P-256 -nodes -subj "/CN=Serveur CRM" \
    -keyout "$tmp/serveur.key" -out "$tmp/serveur.csr" 2>"$tmp/journal"
openssl x509 -req -sha256 -days 825 -in "$tmp/serveur.csr" -set_serial "0x$(openssl rand -hex 16)" \
    -CA "$dir/autorite.crt" -CAkey "$dir/autorite.key" -extfile "$tmp/ext.cnf" -out "$tmp/serveur.crt" 2>"$tmp/journal"

# Contrôle avant remplacement : un certificat invalide ne doit jamais prendre la place du précédent.
openssl verify -CAfile "$dir/autorite.crt" -verify_ip "$ip" "$tmp/serveur.crt" >"$tmp/journal" 2>&1
install -m 600 "$tmp/serveur.key" "$dir/serveur.key"
install -m 644 "$tmp/serveur.crt" "$dir/serveur.crt"

echo "Certificat valable pour https://$ip jusqu'au $(openssl x509 -enddate -noout -in "$dir/serveur.crt" | cut -d= -f2)."
echo "À installer sur les postes (autorités racines de confiance) : $dir/autorite.crt"
echo "Ne distribuez jamais les fichiers .key."
