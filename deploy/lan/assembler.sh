#!/usr/bin/env bash
# Produit crm-installation-complete.sh, LE fichier unique à copier sur le serveur : script, certificat, diagnostic, code du
# CRM (état actuel du dossier, modifications non committées comprises) et crm-donnees.tar.gz s'il existe.
# Ignoré par Git : il peut contenir des données personnelles.
#
# Usage : bash deploy/lan/assembler.sh [destination]
set -euo pipefail
ici="$(cd "$(dirname "$0")" && pwd)"
racine="$(cd "$ici/../.." && pwd)"
sortie="${1:-$racine/crm-installation-complete.sh}"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

# Index temporaire : seuls les fichiers non ignorés partent (jamais un .env), l'index du dépôt n'est pas touché.
export GIT_INDEX_FILE="$tmp/index"
git -C "$racine" read-tree HEAD
git -C "$racine" add -A -- api web deploy
arbre="$(git -C "$racine" write-tree)"
git -C "$racine" -c core.autocrlf=false archive --format=tar "$arbre" api web deploy >"$tmp/code.tar"
unset GIT_INDEX_FILE
if tar -tf "$tmp/code.tar" | grep -E '(^|/)\.env($|\.)' | grep -v '\.env\.example$'; then
    echo "ARRÊT : un fichier .env allait être embarqué." >&2
    exit 1
fi
if [[ -f "$racine/crm-donnees.tar.gz" ]]; then
    tar -C "$racine" -rf "$tmp/code.tar" crm-donnees.tar.gz
    echo "Données incluses : ce fichier contient des données personnelles, à supprimer après usage."
fi
gzip -c "$tmp/code.tar" >"$tmp/paquet"

sed -e "/^#@@CERTIFICAT@@\$/{r $ici/certificat.sh" -e 'd;}' \
    -e "/^#@@DIAGNOSTIC@@\$/{r $ici/diagnostic.php" -e 'd;}' \
    -e "s/@@EMPREINTE@@/$(sha256sum "$tmp/paquet" | cut -d' ' -f1)/" "$ici/reparer.sh" >"$tmp/script"
bash -n "$tmp/script"
if grep -nE '^#@@' "$tmp/script"; then
    echo "ARRÊT : une partie du script n'a pas été incluse." >&2
    exit 1
fi
{ cat "$tmp/script"; printf 'exit 0\n#@@PAQUET@@\n'; cat "$tmp/paquet"; } >"$sortie"
chmod 755 "$sortie"
echo "Créé : $sortie ($(du -h "$sortie" | cut -f1))"
