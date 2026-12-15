# Rapport de fin de phase 4 — Exploitation : logs, supervision, arrêt propre, sauvegardes

> Périmètre : US-4.1 à US-4.5 (`docs/phase-4-exploitation-user-stories.md`) + correctif des exports
> bloqués « à l'infini ». Branche `feat/phase-1-tickets`, **non commitée** à la date du rapport.
> Règle tenue : aucun changement de comportement métier ; tout est additif.
> Contrôles au 2026-12-13 : voir section 7.

---

## 0. Correctif — export Excel des appels qui « tourne à l'infini »

**Cause** : aucun worker n'écoutait les files en développement (`composer dev` non lancé). L'export restait
`pending` indéfiniment ; l'écran affichait « Préparation… » sans fin. Le code d'export lui-même prend
environ 3 s une fois exécuté.

**Correctifs** (valables aussi en production, où un worker peut mourir) :
- **Prise en charge atomique** (`TracksBackgroundWork::claim`) : `UPDATE … SET status='processing' WHERE
  status='pending'` ; deux workers ne traitent jamais le même export (⚡ testé).
- **`failed()`** sur les trois jobs longs : un job tué ou expiré marque l'export/import « échec » au lieu
  de le laisser « en cours ».
- **`crm:reap-stalled-work`** (toutes les 5 min) : passe en échec ce qui attend depuis plus de 30 min ou
  est « en cours » depuis plus de 20 min, avec un message explicite ; l'utilisateur peut relancer.
- Écran : « En file d'attente… » (pending) distinct de « Préparation… » (processing).
- La **Supervision** signale désormais en rouge « aucun worker ne traite la file « high » » — c'est
  exactement l'état de votre poste aujourd'hui (jobs en attente depuis le 03/12).

## 1. US-4.1 — Logs structurés de l'API

- Un identifiant `X-Request-Id` par requête (ULID, ou repris du front s'il est valide), propagé aux jobs
  en file par `Context` : un export garde la référence de la requête qui l'a lancé.
- Une ligne JSON par requête (`http.request` : route, statut, durée, nombre de requêtes SQL, utilisateur
  par ULID), `warning` au-delà de 1 s, `error` sur 5xx ; requêtes SQL lentes (> 500 ms, sans valeurs
  liées) ; jobs traités et échoués.
- Masquage systématique des secrets (mot de passe, jeton, code 2FA, cookie, clé d'idempotence…).
- Les erreurs 5xx renvoient une **référence** (`request_id`) affichée à l'utilisateur.

## 2. US-4.2 — Logs de Next.js, corrélés

- Logger JSON maison (stdout / stderr), même masquage ; `onRequestError` journalise les erreurs serveur.
- `proxy.ts` pose l'identifiant ; le client API en envoie un par appel ; l'erreur affichée porte
  « Référence : … ». Un `grep` sur la référence retrouve la requête dans Nginx, Next.js et l'API.

## 3. US-4.3 — Écran Supervision (`/administration/supervision`)

- Permission `system.monitor`, super-administrateur seulement (403 pour les autres, comme l'audit).
- Six contrôles, chacun avec icône, libellé d'état et phrase explicative : base de données (latence),
  files (profondeur, plus vieux job, échecs 24 h), planificateur (battement), sauvegardes (âge,
  taille, restauration d'essai, hors site), disque, temps réel. Un contrôle en panne n'empêche pas
  les autres de répondre.
- Courbes 24 h (pas de 5 min) / 7 j (pas d'1 h) : requêtes, erreurs 5xx, latence p50/p95, file
  d'attente. Réticule et infobulle à la souris et au clavier, tableau de données accessible.
- Percentiles tirés d'un histogramme à 8 seaux (≤ 50, 100, 250, 500 ms, 1, 2,5, 5 s, au-delà) :
  **interpolation linéaire dans le seau** (méthode Prometheus `histogram_quantile`), au lieu de la
  borne haute du seau qui faisait afficher « 250 ms » pour des requêtes à 110 ms. Ligne d'objectif
  p95 = 200 ms (cible de l'architecture) ; graduations entières pour les comptages ; point isolé
  dessiné (une tranche de 5 min entourée de tranches vides ne disparaît plus).
- Plage dans l'URL (`?plage=7j`), rafraîchissement 30 s, états chargement / vide / erreur.
- Métriques : compteurs atomiques par minute dans le cache, agrégés chaque minute en base par
  `crm:metrics:flush` (upsert idempotent : rejouer ne compte jamais deux fois ⚡), rétention 30 jours.

## 4. US-4.4 — Arrêt propre et déploiement sans coupure

- `deploy/` : Supervisor (workers standard et longs, Reverb), PHP-FPM, Nginx, systemd (front bleu/vert),
  `deploy.sh` (release à côté → contrôle de production → migrations → bascule atomique `mv -T` →
  nouveau front vérifié → rechargements → arrêt propre de l'ancien → `queue:restart`,
  `reverb:restart`, `schedule:interrupt`) et `rollback` en une commande. Mode d'emploi : `deploy/README.md`.
- Délais d'arrêt testés : `stopwaitsecs` 930 s > plus long job (900 s) ≤ `retry_after` (960 s) ⚡.
- Maintenance : `php artisan down` → 503 `service-unavailable` ; le front affiche « Maintenance en
  cours », réessaie toutes les 15 s et reprend seul, saisies conservées.
- `crm:check-production` avertit si `QUEUE_CONNECTION=sync` ou si `APP_VERSION` n'est pas posée.

## 5. US-4.5 — Sauvegardes chiffrées, hors site, testées

- Nuit : `pg_dump` (format custom) + pièces jointes + identité visuelle → zip AES-256 → disque local
  et S3 compatible ; rétention 7 j / 7 / 4 / 6 / 1 ; alerte e-mail aux super-admins sur échec.
- Hebdomadaire : `crm:backup:verify` restaure la dernière archive dans une base jetable
  `crm_restore_check_<ulid>` (rôle PostgreSQL dédié), contrôle tables et migrations, puis la supprime.
  Garde-fou 🛡️ : la base de l'application ne peut jamais être visée.
- Historique `backup_runs` en ajout seul (trigger). Procédure de restauration : `docs/exploitation/sauvegardes.md`.

## 5 bis. Latence : aucun ajout ne ralentit l'application

Principe : tout ce qui observe (log de requête, métriques) s'exécute **après l'envoi de la réponse**
(`terminate` ; sous PHP-FPM, `fastcgi_finish_request` a déjà rendu la réponse au navigateur). Rien
de bloquant n'est ajouté sur le chemin de la requête : un identifiant (ULID) et un en-tête.

Mesures (banc local, 280 requêtes par configuration, PostgreSQL 17, cache en base, p50 / p95) :

| Configuration | Requête (vue par l'utilisateur) | Travail après réponse |
|---|---|---|
| Observabilité désactivée | 0,73 / 0,95 ms | 0,17 / 0,21 ms |
| Première version (compteurs dans le cache en base) | 0,93 / 1,19 ms | **8,8 / 12,7 ms** |
| Version livrée (une instruction SQL atomique) | 0,89 / 1,08 ms | **1,3 / 1,5 ms** (−85 %) |
| Production avec Redis (pipeline, un aller-retour) | ≈ identique | ≈ 0,5 ms attendu |

Correctif issu de la mesure : le cache Laravel en base fait, pour chaque compteur, une transaction
avec `SELECT … FOR UPDATE` ; toutes les requêtes d'une même minute se seraient sérialisées sur la même
ligne. Remplacé par `INSERT … ON CONFLICT DO UPDATE` (une instruction, verrou de ligne < 1 ms) et, avec
Redis, par un pipeline `HINCRBY` (testé : une seule instruction, aucune transaction).

Gains de latence apportés au passage (production) :
- OPcache sans revalidation + JIT + cache des chemins (`deploy/php-fpm/90-crm.ini`) : plus aucun `stat()`
  de fichier source par requête ;
- caches Laravel (config, routes, événements, vues) et autoload `classmap-authoritative` posés par `deploy.sh` ;
- compression gzip des réponses JSON (5 à 10 fois moins d'octets sur les listes) et reprise de session TLS (Nginx) ;
- ressources Next.js immuables mises en cache un an par le navigateur ;
- tâches longues planifiées en arrière-plan : elles ne retardent jamais l'escalade SLA ;
- supervision : contrôles mis en cache 15 s et courbes 60 s, quel que soit le nombre d'onglets ouverts.

### Latence : mesures et architecture retenue (Octane + Redis + PgBouncer)

Mesures du 14/12/2026 (poste Windows de développement, PostgreSQL 17 local) :

| Poste de coût par requête | Mesuré | Cause | Réponse |
|---|---|---|---|
| Travail applicatif (contrôleur, SQL métier) | **5 à 12 ms** | — | déjà optimisé (index, requêtes agrégées) |
| Ouverture de connexion PostgreSQL | **~50 ms** | Windows crée un processus serveur par connexion | Octane garde la connexion ; PgBouncer en production |
| Session, cache, limiteur, permissions en base | ~10 allers-retours, dont un `SELECT … FOR UPDATE` | pilotes « database » | Redis (mesuré : 15 → 2 requêtes SQL) |
| Amorçage du framework | ~350 ms à froid (hors courbe de supervision) | `php artisan serve` recharge tout | Octane : une fois par worker |

Décision (validée) : **Laravel Octane (RoadRunner) + Redis + PgBouncer**.
- Octane : `crm-api@` en bleu/vert comme le front, `App\Support\Runtime` reconnaît les workers
  Octane (processus console servant du HTTP) pour leur garder les garde-fous web et le contrôle de
  production ; permissions rechargées entre requêtes (`register_octane_reset_listener`) ; état partagé
  audité (aucun singleton porteur d'utilisateur ou de requête).
- PgBouncer : mode transaction, garde-fous posés par PgBouncer (`connect_query`) sur deux bases
  logiques, web et console ; sauvegarde et restauration d'essai par la connexion directe `pgsql_direct`.
- Redis : `noeviction` (sessions et files jamais évincées), mot de passe, commandes dangereuses retirées.

Tests : `tests/Unit/Support/RuntimeTest.php`, `PostgresSessionSettingsTest.php`,
`tests/Feature/Infrastructure/GracefulShutdownTest.php` (Octane, PgBouncer, Nginx),
`tests/Feature/Backups/BackupTest.php` (connexion directe).
Installation : [exploitation/deploiement-serveur.md](exploitation/deploiement-serveur.md).

## 6. Design patterns et SOLID

| Pattern | Rôle | Fichiers |
|---|---|---|
| **Chain of Responsibility** | Middlewares d'observabilité enchaînés | `app/Http/Middleware/AssignRequestId.php`, `LogRequest.php`, `RecordRequestMetrics.php` |
| **Strategy** | Un contrôle de santé = une classe | `app/Services/System/Health/HealthCheck.php`, `Checks/*` |
| **Composite / Facade** | Agrégation des contrôles, pire état retenu | `app/Services/System/Health/SystemHealth.php` |
| **Template Method** | Étapes fixes de la restauration d'essai (préparer, restaurer, contrôler, nettoyer en `finally`) | `app/Services/Backups/BackupVerifier.php` |
| **Decorator (processor Monolog)** | Masquage des secrets sur tous les canaux | `app/Logging/RedactSensitiveData.php`, `StructuredLogging.php` |
| **Observer** | Événements spatie → historique ; événements de file → logs ; état de maintenance → écran | `app/Listeners/Backups/RecordBackupRun.php`, `ObservabilityServiceProvider.php`, `web/src/lib/api/maintenance.ts` |
| **Strategy (choix par configuration)** | Compteurs de métriques : Redis (pipeline) ou PostgreSQL (upsert atomique) derrière la même interface | `MetricsRecorder`, `RedisMetricsRecorder`, `DatabaseMetricsRecorder`, `ObservabilityServiceProvider` |
| **Trait (mixin)** | Cycle de vie commun des traitements de fond | `app/Models/Concerns/TracksBackgroundWork.php` |

- **SRP** : chaque contrôle de santé, chaque middleware, chaque commande a une seule responsabilité ;
  `QueueInspector` lit l'état des files, les contrôles l'interprètent.
- **OCP** : ajouter un contrôle de santé = ajouter une classe à `SystemHealth::CHECKS` ; ajouter une
  destination de sauvegarde = une entrée de `BACKUP_DISKS`.
- **LSP** : tout `HealthCheck` est interchangeable (les tests substituent `DiskCheck`).
- **ISP** : `HealthCheck` n'expose que `key`, `label`, `run` ; `MetricsRecorder` que `recordRequest` et `sample`.
- **DIP** : contrôleur et commandes dépendent de `MetricsRecorder` (interface), résolue par le conteneur.

## 7. Contrôles

| Contrôle | Résultat |
|---|---|
| Pest (PostgreSQL 17) | 1111 tests (1110 verts, 1 ignoré), 3910 assertions — bases d'agents comprises |
| Vitest | 453 tests, 59 fichiers — verts |
| Larastan (niveau max) | 0 erreur |
| Pint, Prettier, TypeScript strict, ESLint | propres |
| `bash -n deploy/deploy.sh` | syntaxe valide |

## 8. À faire de votre côté

1. Lancer `composer dev` (workers, planificateur, Reverb) : les jobs en attente depuis le 03/12 partiront.
2. `api/.env` : `BACKUP_ARCHIVE_PASSWORD` (≥ 24 caractères, conservé aussi hors du serveur),
   `DB_DUMP_BINARY_PATH` (dossier `bin` de PostgreSQL 17), puis créer le rôle de restauration
   d'essai (`docs/exploitation/sauvegardes.md` § 3.2).
3. Le disque `D:` n'a plus que ~3 % d'espace libre : la Supervision le signale en « Incident ».
4. `composer audit` : 26 avis préexistants (dont `laravel/framework` et `symfony/http-kernel` élevés),
   corrigeables par `composer update` dans les contraintes actuelles — à décider.
