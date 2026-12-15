# Déploiement et exploitation — Linux (Nginx, Octane, PgBouncer, Redis, Supervisor)

> **Installation pas à pas** (VPS ou serveur dans les locaux) : [docs/exploitation/deploiement-serveur.md](../docs/exploitation/deploiement-serveur.md).
> Ce fichier décrit les fichiers de `deploy/` et les garanties qu'ils apportent.
> **Pile locale** (poste Windows + Ubuntu WSL, domaine `crm-proco.com`) : [local/README.md](local/README.md).

Fichiers de ce dossier, chacun à copier à l'emplacement indiqué en tête de fichier :

| Fichier | Rôle |
|---|---|
| `deploy.sh` | Déploiement sans coupure et retour arrière en une commande |
| `nginx/crm.conf` | Front (Next.js) et API (Octane) en bleu/vert + WebSocket Reverb, HTTPS |
| `systemd/crm-api@.service` | API Laravel sous Octane (RoadRunner), une instance par port (bleu/vert) |
| `php/90-crm.ini` | OPcache sans revalidation, JIT, cache des chemins, limites d'envoi (SAPI cli) |
| `pgbouncer/pgbouncer.ini` | Pool de connexions PostgreSQL (mode transaction), garde-fous par profil |
| `redis/crm.conf` | Redis : cache, sessions, limites, files ; jamais d'éviction |
| `supervisor/crm-queue.conf` | Workers de file standard et longs, arrêt propre |
| `supervisor/crm-reverb.conf` | Serveur temps réel |
| `systemd/crm-web@.service` | Front Next.js, une instance par port (bleu/vert) |

Les invariants de ces fichiers (délais d'arrêt, bascule atomique, redémarrages) sont **testés** par
`api/tests/Feature/Infrastructure/GracefulShutdownTest.php` : modifier un délai sans ajuster l'autre
casse la suite de tests, pas la production.

---

## 1. Ce que garantit l'arrêt propre

| Processus | Signal | Comportement | Délai max. |
|---|---|---|---|
| Worker `crm-queue` | SIGTERM | termine le job en cours, n'en prend plus | 150 s (> `--timeout=120`) |
| Worker `crm-queue-long` | SIGTERM | termine l'export ou l'import en cours | 930 s (> `--timeout=900`, ≤ `retry_after` 960) |
| Reverb | SIGTERM | ferme les connexions ; Echo se reconnecte seul | 15 s |
| API Octane (`crm-api@`) | SIGTERM | n'accepte plus, termine les requêtes en cours, déjà retirée de Nginx | 40 s (`TimeoutStopSec` > `max_execution_time` 30 s) |
| Next.js | SIGTERM | réponses en cours terminées, déjà retiré de Nginx | 30 s (`TimeoutStopSec`) |
| Planificateur | `schedule:interrupt` | les tâches en cours finissent (`withoutOverlapping`) | — |

Un job interrompu malgré tout (coupure électrique, `kill -9`) n'est pas perdu : `failed()` le marque
en échec, et `crm:reap-stalled-work` (toutes les 5 min) libère les exports et imports bloqués.

---

## 2. Première installation

Suivre [docs/exploitation/deploiement-serveur.md](../docs/exploitation/deploiement-serveur.md), étapes 0 à 11.

---

## 3. Déployer

```bash
sudo -u crm /var/www/crm/current/deploy/deploy.sh v1.4.0     # tag, branche ou commit
```

Étapes : release construite à côté (`composer install --no-dev`, binaire RoadRunner partagé,
`npm ci && npm run build`, caches avec `APP_VERSION`) → `crm:check-production` (bloquant) →
migrations → **bascule atomique** du lien `current` → nouveau front et nouvelle API Octane démarrés
et vérifiés sur les ports libres (`/connexion`, `/up`) → Nginx bascule les deux → arrêt propre des
anciennes instances → `queue:restart`, `reverb:restart`, `schedule:interrupt`. Les 5 dernières
releases sont conservées.

**Règle des migrations** : l'ancien code tourne encore quelques secondes après la migration. Une
migration doit donc rester compatible avec la release précédente : ajouter (colonne nullable, table,
index) dans une release, retirer ou renommer dans une release suivante.

## 4. Revenir en arrière

```bash
sudo -u crm /var/www/crm/current/deploy/deploy.sh rollback
```

Rebascule sur la release précédente, sans annuler de migration (elles sont compatibles, voir ci-dessus).

## 5. Maintenance planifiée

```bash
cd /var/www/crm/current/api
php artisan down --retry=60          # API : 503 « service-unavailable » + Retry-After
# … opération …
php artisan up
```

Le front affiche alors « Maintenance en cours », réessaie seul toutes les 15 s et reprend dès que l'API
répond, sans perdre les saisies en cours.

## 6. Surveiller

- **Écran Supervision** (`/administration/supervision`, super-administrateur) : base, files, planificateur,
  sauvegardes, disque, temps réel, courbes de requêtes, erreurs, latence p50/p95.
- **Logs** : `shared/storage/logs/api.json-AAAA-MM-JJ.log` (une ligne JSON par événement), sortie de
  Next.js via `journalctl -u crm-web@3000` (ou 3001), API via `journalctl -u crm-api@8000` (ou 8001), workers dans `shared/storage/logs/queue*.log`.
  Une erreur affichée à l'utilisateur porte une **référence** : `grep <référence>` la retrouve dans les
  logs de l'API, de Next.js et de Nginx.
- **Contrôle de configuration** : `php artisan crm:check-production`.
