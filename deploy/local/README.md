# Pile locale (poste Windows + Ubuntu WSL2) — une seule adresse, sans nom de domaine

Même architecture que la production, sur un poste de l'entreprise :

```
navigateur ─► http://localhost (ce poste) ou http://<IP du poste> (réseau local) ─► Nginx (Ubuntu :80)
   /v1, /sanctum, /up   ─► Octane/RoadRunner (:8000, 4 workers) ─► PgBouncer (:6432) ─► PostgreSQL 17 (:5433)
   /app, /apps          ─► Reverb (:8080, WebSocket temps réel)       Redis (:6379) : sessions, cache, files, limites
   /images/branding/    ─► logos de l'instance (fichiers de l'API)
   tout le reste        ─► Next.js dev (Windows :3000, rechargement à chaud)
Supervisor : Octane · file standard · file longue · planificateur · Reverb
```

Le front et l'API partagent **la même origine** : aucun nom de domaine, aucune IP figée dans le code
(`NEXT_PUBLIC_API_URL=same-origin`), pas de CORS, cookie de session limité à l'hôte, CSP réduite à `'self'`.
La base Ubuntu est **distincte** de la base Windows (5432, intacte) : elle a été amorcée par une copie.

## Démarrer / arrêter

Une seule commande, depuis la racine du projet (PowerShell Windows) :

```powershell
powershell -ExecutionPolicy Bypass -File deploy/local/start-crm.ps1
```

1. Lance un `wsl -d Ubuntu --exec sleep infinity` caché qui **garde Ubuntu allumé**. Sans lui, WSL éteint
   Ubuntu dès que plus aucun terminal n'y est ouvert : Nginx disparaît et le site répond `ERR_CONNECTION_REFUSED`.
2. systemd y démarre seul PostgreSQL, PgBouncer, Redis, Nginx et Supervisor (Octane, files, planificateur, Reverb).
3. Publie l'IP du poste (`crm-address`) pour les liens des e-mails (invitations, alertes SLA).
4. Attend que l'API réponde, affiche les adresses, puis lance le front (journaux dans la fenêtre).

Adresses :
- **sur ce poste** : `http://localhost` ;
- **depuis les autres postes du réseau** : `http://<IP du poste>` (affichée au démarrage, ex. `http://192.168.92.143`).
  Seule la carte réseau reprise par WSL (réseau miroir, en général la carte filaire) est joignable.
- `http://localhost:3000` (le serveur Next seul, sans API) **redirige** vers `http://localhost` : sans le proxy,
  les appels `/v1` n'aboutiraient pas et la page resterait en chargement.

Arrêt : `Ctrl+C` arrête le front ; `wsl --shutdown` arrête Ubuntu et **toute la pile** (le site répond alors
`ERR_CONNECTION_REFUSED` jusqu'au prochain `start-crm.ps1`).
Un 502 juste après le démarrage = workers ou front encore en compilation : recharger après quelques secondes.

## Accès depuis le réseau (une fois, en administrateur)

```powershell
powershell -ExecutionPolicy Bypass -File deploy/local/firewall-windows.ps1
```

Ouvre le port 80 au **sous-réseau local uniquement** (pare-feu Windows) et aux plages privées (pare-feu Hyper-V
de WSL). Retrait : même commande avec `-Remove`. L'IP du poste doit rester fixe (réservation DHCP sur la box ou
le routeur), sinon l'adresse à communiquer change.

## Fichiers

| Fichier | Rôle |
|---|---|
| `setup-wsl.sh` | Installation complète et idempotente (root) : secrets, PostgreSQL, PgBouncer, Redis, PHP, RoadRunner, code, Nginx, Supervisor |
| `sync.sh` → `crm-sync` | Publie le code de `D:` vers `/srv/crm/api` (disque Linux), migre, redémarre ; ne touche ni `storage/` ni les logos téléversés |
| `address.sh` → `crm-address` | Publie l'IP du poste dans `/etc/crm/crm.env` (liens des e-mails) ; redémarre seulement si elle change |
| `nginx-crm-local.conf` | Une seule adresse (HTTP) : routage API / temps réel / logos / front |
| `supervisor-crm-local.conf` | Les cinq processus |
| `php-crm-local.ini` | OPcache CLI + cache fichier |
| `start-crm.ps1` | **Démarre tout** (configuration `web-proco` de `.claude/launch.json`) |
| `start-web.ps1` | Front Windows seul, en mode même origine (appelé par `start-crm.ps1`) |
| `firewall-windows.ps1` | Ouvre / ferme le port 80 au réseau local (administrateur) |
| `check.sh` / `bench.sh` | État des services / mesure de latence |

Secrets : générés par `setup-wsl.sh` dans `/etc/crm/crm.env` (root:belami, 640), jamais affichés ni versionnés.
Ils surchargent `api/.env` (une variable d'environnement réelle prime sur `.env`).

## Au quotidien

```powershell
wsl -u root crm-sync                             # après une modification du code PHP
wsl -u root supervisorctl status                 # état des processus
wsl -u root tail -f /var/log/crm/octane.log      # journaux : octane, queue, queue-long, scheduler, reverb
wsl -u root bash deploy/local/check.sh           # contrôle complet (depuis la racine du projet)
```

Dans Ubuntu : mêmes commandes précédées de `sudo` ; artisan avec l'environnement de la pile :
`cd /srv/crm/api && crm-env php artisan tinker`.

## Sauvegardes et espace disque

- **Sauvegardes** : chaque nuit à 01:30 dans `/var/lib/crm/backups` (archive chiffrée AES-256), restauration
  d'essai le dimanche à 04:00 avec le rôle PostgreSQL dédié `crm_restore_check` (droit CREATEDB seul).
  Mot de passe d'archive généré dans `/etc/crm/crm.env` — **à copier dans un coffre-fort**, sinon aucune archive
  n'est lisible ailleurs. Pour le lire (ne le collez nulle part ailleurs) :
  `wsl -u root grep BACKUP_ARCHIVE_PASSWORD /etc/crm/crm.env`
- **Espace disque** : le disque d'Ubuntu annonce ~1 To, mais c'est un fichier (`D:\WSL\Ubuntu\ext4.vhdx`) qui
  grossit sur **D:**. La carte « Espace disque » mesure donc aussi D: (`CRM_DISK_CHECK_PATHS="Disque D:=/mnt/d"`)
  et affiche le plus contraint des deux.
- **Verrous du planificateur** : après un arrêt brutal (`wsl --shutdown`, coupure), une tâche reprend au plus
  tard 5 à 30 min après (verrous à durée courte). Déblocage immédiat :
  `wsl -u belami -- bash -c "cd /srv/crm/api && crm-env php artisan schedule:clear-cache"`

## Pourquoi une copie du code sur disque Linux

PHP lisant `D:` à travers WSL (protocole 9P) : ~10 s pour démarrer un worker, des centaines de ms par
requête froide. Depuis `/srv/crm` : démarrage 0,1 s ; requêtes `/up` p50 5 ms, `/v1/branding` p50 7,6 ms
(mesures `bench.sh`, 14/12/2026).

## Limites connues

- **Mode développement** : le front tourne avec `next dev` (rechargement à chaud). Suffisant pour une démonstration
  ou quelques testeurs ; pour l'usage réel (500 utilisateurs), serveur dédié : `docs/exploitation/deploiement-serveur.md`.
- **HTTP seulement** : mots de passe et cookies circulent en clair sur le réseau local. Acceptable sur un réseau
  interne de confiance ; HTTPS (autorité interne) obligatoire en production.
- Sous Windows, `localhost` tente d'abord `::1` (IPv6), non relayé vers Ubuntu en réseau miroir : les navigateurs
  basculent seuls sur `127.0.0.1` ; les scripts utilisent directement `127.0.0.1`.
