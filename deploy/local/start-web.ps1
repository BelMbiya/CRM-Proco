# Front Next.js (Windows, rechargement à chaud) servi par le Nginx d'Ubuntu à UNE SEULE ADRESSE :
# http://localhost sur ce poste, http://<IP du poste> depuis le réseau. Aucun nom de domaine.
# Les variables d'environnement posées ici priment sur web/.env.local (Next ne les écrase pas).
# Appelé par start-crm.ps1 (configuration « web-proco » de .claude/launch.json).
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)

# Clé PUBLIQUE de Reverb (elle est servie au navigateur) ; le secret reste dans Ubuntu.
$reverbKey = (wsl -u root -- sh -c "grep '^REVERB_APP_KEY=' /etc/crm/crm.env | cut -d= -f2").Trim()
if (-not $reverbKey) { throw "Pile Ubuntu non installée : lancez deploy/local/setup-wsl.sh." }

# Le navigateur appelle l'API et le WebSocket sur l'adresse de la page (Nginx les route) ;
# le serveur Next, lui, joint l'API en local.
$env:NEXT_PUBLIC_API_URL = 'same-origin'
$env:API_INTERNAL_URL = 'http://127.0.0.1'
$env:NEXT_PUBLIC_REVERB_APP_KEY = $reverbKey
$env:NEXT_PUBLIC_REVERB_HOST = 'same-origin'

# Adresses IPv4 du poste : autorisées à charger les ressources de développement (/_next).
$env:CRM_DEV_ORIGINS = (Get-NetIPAddress -AddressFamily IPv4 |
    Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } |
    Select-Object -ExpandProperty IPAddress) -join ','

npm --prefix (Join-Path $root 'web') run dev
