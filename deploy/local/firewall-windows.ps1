# Ouvre le port 80 (HTTP du CRM) aux AUTRES POSTES DU RÉSEAU LOCAL uniquement — à lancer en administrateur.
# Idempotent : supprime puis recrée ses propres règles (groupe « CRM local »). Rien d'autre n'est modifié.
#
#   - Pare-feu Windows : TCP 80 entrant, depuis le sous-réseau local seulement (« LocalSubnet ») ;
#   - Pare-feu Hyper-V de WSL (réseau miroir) : TCP 80 entrant vers Ubuntu, depuis les plages privées
#     (10/8, 172.16/12, 192.168/16) — jamais depuis Internet.
# Retrait : powershell -ExecutionPolicy Bypass -File deploy/local/firewall-windows.ps1 -Remove
param([switch]$Remove)
$ErrorActionPreference = 'Stop'

$group = 'CRM local'
$wslVm = '{40E0AC32-46A5-438A-A0B2-2B479E8F2E90}'   # identifiant fixe de WSL pour le pare-feu Hyper-V
$hyperVRule = 'CRM-local-HTTP-80'

Get-NetFirewallRule -Group $group -ErrorAction SilentlyContinue | Remove-NetFirewallRule
Get-NetFirewallHyperVRule -Name $hyperVRule -ErrorAction SilentlyContinue | Remove-NetFirewallHyperVRule

if ($Remove) {
    Write-Host 'Règles « CRM local » retirées : le CRM n''est plus joignable depuis le réseau.'
    return
}

New-NetFirewallRule -DisplayName 'CRM local — HTTP 80 (réseau local)' -Group $group `
    -Direction Inbound -Action Allow -Protocol TCP -LocalPort 80 `
    -RemoteAddress LocalSubnet -Profile Any | Out-Null

New-NetFirewallHyperVRule -Name $hyperVRule -DisplayName 'CRM local — HTTP 80 vers Ubuntu (réseau privé)' `
    -Direction Inbound -VMCreatorId $wslVm -Action Allow -Protocol TCP -LocalPorts 80 `
    -RemoteAddresses '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16' | Out-Null

Write-Host 'Port 80 ouvert au réseau local (pare-feu Windows + pare-feu WSL).'
