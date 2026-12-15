# Démarre toute l'application locale : la pile Ubuntu (API, files, Reverb…) puis le front Next.js.
# Adresse : http://localhost sur ce poste, http://<IP du poste> depuis les autres postes du réseau.
#
# Pourquoi le maintien : WSL éteint Ubuntu dès qu'aucun processus Windows n'y est rattaché, même avec
# systemd. Nginx disparaît alors et le site répond ERR_CONNECTION_REFUSED. Un processus
# « wsl sleep infinity » caché garde Ubuntu allumé ; les services y démarrent seuls (systemd).
#
# Usage : powershell -ExecutionPolicy Bypass -File deploy/local/start-crm.ps1
# Arrêt  : Ctrl+C arrête le front ; « wsl --shutdown » arrête Ubuntu et toute la pile.
$ErrorActionPreference = 'Stop'
$distro = 'Ubuntu'

$keepAlive = Get-CimInstance Win32_Process -Filter "Name = 'wsl.exe'" |
    Where-Object { $_.CommandLine -like '*sleep infinity*' }
if (-not $keepAlive) {
    Start-Process -FilePath 'wsl.exe' -ArgumentList '-d', $distro, '--exec', 'sleep', 'infinity' -WindowStyle Hidden
    Write-Host 'Ubuntu démarré (maintenu allumé en arrière-plan).'
} else {
    Write-Host 'Ubuntu déjà maintenu allumé.'
}

# Adresse du poste sur le réseau : celle qu'Ubuntu reçoit en réseau miroir (seules les cartes
# mirrorées sont joignables depuis les autres postes ; une carte non mirrorée ne servirait à rien).
$lanIp = ((wsl -d $distro -- hostname -I) -split '\s+' |
    Where-Object { $_ -match '^\d{1,3}(\.\d{1,3}){3}$' -and $_ -notlike '127.*' } |
    Select-Object -First 1)

# Liens des e-mails (invitations, alertes) vers l'adresse joignable par les autres postes.
if ($lanIp) {
    wsl -d $distro -u root -- crm-address $lanIp
}

# Attend que Nginx + Octane répondent (premier démarrage des workers : quelques secondes).
# 127.0.0.1 et non « localhost » : ::1 (IPv6) n'est pas relayé vers Ubuntu en réseau miroir.
$deadline = (Get-Date).AddSeconds(90)
$ready = $false
while (-not $ready -and (Get-Date) -lt $deadline) {
    try {
        $r = Invoke-WebRequest -Uri 'http://127.0.0.1/up' -UseBasicParsing -TimeoutSec 3
        $ready = $r.StatusCode -eq 200
    } catch {
        Start-Sleep -Seconds 2
    }
}
if (-not $ready) {
    throw "L'API ne répond pas sur http://127.0.0.1/up. Diagnostic : wsl -u root -- supervisorctl status"
}

Write-Host ''
Write-Host 'Application prête :'
Write-Host '  - sur ce poste      : http://localhost'
if ($lanIp) { Write-Host "  - depuis le réseau : http://$lanIp" }
Write-Host ''

# Front (rechargement à chaud) au premier plan : ses journaux s'affichent ici.
# Nginx attend le front sur le port 3000 : un second « next dev » partirait sur 3001, injoignable.
$front = Get-NetTCPConnection -LocalPort 3000 -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
if ($front) {
    Write-Host "Front déjà lancé sur le port 3000 (PID $($front.OwningProcess)) : rien à démarrer."
    Write-Host "Pour le relancer ici : Stop-Process -Id $($front.OwningProcess) puis relancez ce script."
    return
}
& (Join-Path $PSScriptRoot 'start-web.ps1')
