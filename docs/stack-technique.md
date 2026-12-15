# Stack technique — rôle de chaque brique et place dans l'architecture

> CRM Call Center Proco&Cie · état au 13/12/2026 (phases 0 à 4).
> Complète `docs/architecture.md` (décisions et justifications) : ici, **qui fait quoi, où, et comment**.

---

## 1. Vue d'ensemble

```
                         ┌──────────────────────────── Navigateur ─────────────────────────────┐
                         │ React 19 · TanStack Query (cache) · Echo (WebSocket) · zod · RHF     │
                         └───────────────┬───────────────────────────────────────┬─────────────┘
                     HTTPS (pages)       │                                       │ HTTPS /v1 (JSON) + WSS
                                         ▼                                       ▼
 ┌──────────────── Nginx (TLS, gzip, routage, fichiers cachés interdits) ────────────────────────┐
 │  crm.<domaine>  → Next.js 16 (Node, port 3000/3001)    api.crm.<domaine> → PHP-FPM · Reverb    │
 └──────────────┬────────────────────────────────────────────────────┬───────────────────────────┘
                ▼                                                    ▼
   Next.js : rendu, CSP à nonce,                 Laravel 13 (PHP 8.4) : API JSON /v1
   proxy.ts (session, X-Request-Id)              middlewares → Form Requests → Policies →
                                                 Actions/Services → Resources (RFC 9457 en erreur)
                                                     │            │             │
                                     ┌───────────────┘            │             └──────────────┐
                                     ▼                            ▼                            ▼
                          PostgreSQL 17                 Files (jobs) + workers          Reverb (WebSocket)
                          données, sessions, cache,     high/default/low · long         diffusion temps réel
                          files, audit, métriques       (Supervisor)                    (Supervisor)
                                     ▲                            ▲
                          Planificateur (cron, chaque minute) : SLA, purges, métriques, sauvegardes
                          Redis (optionnel, recommandé en production) : cache, sessions, files, métriques
                          S3 compatible : copie hors site des sauvegardes chiffrées
```

Monorepo : `api/` (Laravel), `web/` (Next.js), `docs/` (architecture, user stories, rapports),
`deploy/` (Nginx, PHP-FPM, Supervisor, systemd, script de déploiement).

---

## 2. Front-end — `web/`

| Brique | Version | Rôle | Implémentation dans le projet |
|---|---|---|---|
| **Next.js** (App Router) | 16.4 | Serveur du front : routage, rendu, en-têtes de sécurité | `src/app/(app)/…` écrans connectés, `src/app/(auth)/…` connexion. `src/proxy.ts` : garde de session, **CSP par nonce**, `X-Request-Id`. `instrumentation.ts` : erreurs serveur en log JSON. |
| **React** | 19.3 | Composants d'interface | Une fonctionnalité = un dossier `src/features/{module}/` (`api.ts`, `model.ts`, `components/`). |
| **TypeScript** (strict) | 5 | Typage de bout en bout | Les types d'API sont **générés** (`src/lib/api/schema.d.ts`) : un champ renommé côté API casse la compilation. |
| **openapi-fetch** + **openapi-typescript** | 0.17 / 7.13 | Client HTTP typé par le contrat OpenAPI | `src/lib/api/client.ts` (Adapter) : cookies, jeton XSRF, `X-Request-Id`, conversion des erreurs RFC 9457 en `ApiError` (`errors.ts`). |
| **TanStack Query** | 5 | Cache client, rafraîchissement, réessais | `features/*/api.ts` (Repository front : `queryOptions`). Réactions globales (401, 2FA, maintenance) dans `components/providers.tsx`. |
| **zod** | 4 | Validation des entrées côté client | Filtres d'URL (`model.ts` : `parse…Filters`), formulaires. Les filtres vivent dans l'URL : vues partageables. |
| **react-hook-form** + resolvers | 7 | Formulaires typés | Formulaires de tickets, clients, utilisateurs, campagnes. |
| **Tailwind CSS** | 4.3 | Design system | Jetons de couleur (`src/styles/global.css`), thème clair/sombre sans flash (`next-themes`), palette de graphiques validée (`styles/dashboard/charts.css`). Aucun style en ligne (CSP). |
| **Radix UI** (composants shadcn) | 1.8 | Composants accessibles | `src/components/ui/*` : dialogues, menus, sélecteurs, info-bulles. |
| **cmdk** | 1.1 | Palette de commandes `Ctrl+K` | `components/app-shell/command-palette.tsx`, alimentée par `lib/navigation/navigation.ts` (filtrée par permissions). |
| **laravel-echo** + **pusher-js** | 2.6 / 8.6 | Temps réel | `components/app-shell/realtime-bridge.tsx` : un événement Reverb **invalide** les requêtes TanStack concernées (Observer). |
| **pdfmake** | 0.3 | PV PDF générés dans le navigateur | Poste d'appel, historique et résultats de campagne (`features/campaigns/components/*`). |
| **lucide-react**, **sonner** | — | Icônes, notifications toast | Partout. |
| **Vitest** + Testing Library | 5.1 | Tests unitaires et de composants | `*.test.ts(x)` à côté du code (426 tests). |
| **ESLint**, **Prettier** | 9 / 3 | Qualité et formatage | Contrôles avant livraison. |

Graphiques : composants SVG maison (`components/charts/*`), sans bibliothèque. Réticule, infobulle au
clavier et tableau de données pour l'accessibilité.

---

## 3. API — `api/`

| Brique | Version | Rôle | Implémentation dans le projet |
|---|---|---|---|
| **PHP** | 8.4 | Langage serveur | Typage strict, enums (`app/Enums`), classes `readonly`. |
| **Laravel** | 13.17 | Framework de l'API JSON `/v1` | Contrôleurs minces (`Http/Controllers/Api/V1/*`) → **Form Requests** (validation, liste blanche) → **Policies** (anti-BOLA, 404 hors périmètre) → **Actions** (`app/Actions`, une règle métier = une classe) et **Services** (`app/Services/{Domaine}`) → **API Resources** (format de sortie). |
| Domaine | — | Règles métier pures | `app/Domain/Ticket` : **machine à états** (pattern State) des tickets ; `Domain/Shared/PhoneNumber` (value object). |
| **Sanctum** (mode SPA) | 4 | Authentification | Cookie de session HttpOnly + jeton XSRF : aucun jeton lisible par le JavaScript. Connexion par e-mail **ou** nom d'utilisateur. |
| **pragmarx/google2fa** + **bacon-qr-code** | 9 / 3 | Double authentification TOTP | Obligatoire pour les rôles à privilèges, anti-rejeu, codes de récupération ; QR code d'enrôlement. |
| **spatie/laravel-permission** | 8.5 | Rôles et permissions | `Enums/Permission.php`, `Enums/Role.php`, seeder `RolesAndPermissionsSeeder`. Le front reçoit les permissions et masque ce qui est interdit ; l'API refuse de toute façon. |
| **Scramble** | 0.13 | Contrat OpenAPI généré depuis le code | `php artisan scramble:export` → `storage/app/openapi.json` → `npm run api:types`. |
| **Reverb** | 1.14 | Serveur WebSocket | Diffusion des événements (ticket créé, assigné, SLA) sur canaux privés autorisés (`routes/channels.php`). |
| **OpenSpout** | 5.15 | Excel en flux (lecture et écriture) | Exports tickets et campagnes, import des contacts : mémoire constante, quel que soit le volume (jobs de la file `long`). |
| **libphonenumber** | 9 | Numéros de téléphone normalisés (E.164) | `Domain/Shared/PhoneNumber` : recherche et dédoublonnage fiables des clients. |
| **svg-sanitize** | 1.1 | Logo SVG sans script | `UploadLogoRequest` : un SVG téléversé est nettoyé (anti-XSS). |
| **spatie/laravel-backup** + **flysystem S3** | 10.5 / 3.35 | Sauvegardes | `pg_dump` + fichiers → zip AES-256 → disque local + S3. Complété par `crm:backup`, `crm:backup:verify` (restauration d'essai), historique `backup_runs`. |
| **Monolog** (inclus) | — | Logs structurés | Canal `json`, masquage des secrets (`app/Logging`), une ligne par requête (`LogRequest`), corrélation par `X-Request-Id` propagé aux jobs (`Context`). |
| **Pest** + **Larastan** + **Pint** | 5.3 / 3.15 / 1.27 | Tests, analyse statique (niveau max), formatage | Plus de 1 050 tests sur PostgreSQL réel, dont tests d'attaque 🛡️ et de concurrence ⚡. |

### Organisation de `api/app`

| Dossier | Contenu |
|---|---|
| `Http/Controllers/Api/V1` | Orchestration seulement (aucune règle métier) |
| `Http/Requests` | Validation et autorisation d'entrée |
| `Http/Resources` | Format JSON de sortie (alimente le contrat OpenAPI) |
| `Http/Middleware` | Identifiant de requête, logs, métriques, 2FA, en-têtes |
| `Http/Problems` | Rendu des erreurs RFC 9457 (`application/problem+json`, `slug` stable) |
| `Actions` | Cas d'usage (créer un ticket, assigner, transitionner…) |
| `Services/{Domaine}` | Logique métier réutilisable (campagnes, exports, sauvegardes, supervision) |
| `Domain` | Machine à états, value objects |
| `Policies` | Droits par ressource |
| `Queries` | Requêtes de lecture complexes (filtres, pagination par curseur) |
| `Jobs`, `Listeners`, `Events`, `Notifications` | Traitements asynchrones et fanout |
| `Console/Commands` | Commandes planifiées et d'exploitation (`crm:*`) |
| `Support` | Outils transverses (topologie des files, contrôle de production, observabilité) |

---

## 4. Données et traitements de fond

| Brique | Rôle | Implémentation |
|---|---|---|
| **PostgreSQL 17** | Source de vérité unique | Identifiants publics **ULID** (l'identifiant interne n'est jamais exposé), dates `timestamptz` UTC, contraintes `CHECK`, triggers **append-only** (audit, historiques, sauvegardes), index composites, partiels, GIN trigram (recherche), BRIN (journaux). Garde-fous de session : `statement_timeout`, `lock_timeout`, `idle_in_transaction_session_timeout`. |
| Sessions | Stockées en base (Redis possible) | `SESSION_DRIVER=database`, sessions révocables depuis « Mon compte ». |
| **Files de jobs** | Tout traitement lent hors de la requête | Connexion standard `high` (alertes SLA, e-mails) → `default` → `low`, et connexion **longue** `long` (exports, imports, 15 min max) isolée. Pilote `database` (repli) ou `redis`. Prise en charge atomique, `failed()`, nettoyage des traitements bloqués (`crm:reap-stalled-work`). |
| **Planificateur** | Tâches récurrentes | `routes/console.php` : escalade SLA (chaque minute), métriques (chaque minute), purges (horaire), sauvegarde (01:30), vérification (dimanche 04:00). `withoutOverlapping` + `onOneServer`. |
| **Redis** (optionnel) | Cache, sessions, files, compteurs de métriques | Activé par configuration (`CACHE_STORE=redis`…) ; `crm:check-production` exige mot de passe et extension phpredis. Recommandé en production. |
| **S3 compatible** | Copie hors site | Disque `backups_s3` ; archives chiffrées. |

---

## 5. Exploitation — `deploy/`

| Brique | Rôle | Implémentation |
|---|---|---|
| **Nginx** | Point d'entrée HTTPS | `deploy/nginx/crm.conf` : deux origines (front / API), WebSocket Reverb, gzip, `$realpath_root` (chaque requête servie par une seule release), fichiers cachés interdits. |
| **PHP-FPM** | Exécution de l'API | Pool dédié (`crm.conf`), OPcache sans revalidation + JIT (`90-crm.ini`), rechargement sans coupure (`process_control_timeout`). |
| **Supervisor** | Processus permanents | Workers (`crm-queue`, `crm-queue-long`) et Reverb, arrêt propre (SIGTERM, délais supérieurs au plus long job). |
| **systemd** | Front Next.js | `crm-web@.service` : une instance par port, déploiement bleu/vert. |
| **deploy.sh** | Livraison sans coupure | Release construite à côté → contrôle de production → migrations → bascule atomique → nouveau front vérifié → arrêts propres → `queue:restart`, `reverb:restart`. `rollback` en une commande. |
| **Supervision** | Santé et métriques dans le CRM | `/administration/supervision` : base, files, planificateur, sauvegardes, disque, temps réel ; courbes de requêtes, erreurs, latence p50/p95. |

---

## 6. Parcours d'une action : « un agent prend un ticket »

1. **Navigateur** : clic « Prendre ». TanStack Query envoie `POST /v1/tickets/{ulid}/claim` via le client
   typé, avec la `version` connue du ticket (verrouillage optimiste), le jeton XSRF et un `X-Request-Id`.
2. **Nginx** transmet à PHP-FPM ; **Laravel** : `AssignRequestId` (corrélation) → Sanctum (session) →
   2FA → limite de débit.
3. **Form Request** valide ; **Policy** vérifie que le ticket est dans la file de l'agent (sinon 404).
4. **Action** `AssignTicket::claim` : transaction courte, verrou sur **la seule ligne** du ticket
   (`SELECT … FOR UPDATE`), contrôle de la `version` (412 si périmée) et de l'absence d'assignation :
   si un collègue l'a pris une milliseconde avant, réponse **409** sans rien modifier (test ⚡).
5. **Machine à états** (`Domain/Ticket`) valide la transition ; historique et audit écrits (tables en
   ajout seul) ; événement émis **après commit**.
6. **API Resource** renvoie le ticket. Réponse envoyée ; **ensuite seulement** : ligne de log JSON et
   compteurs de métriques (aucune latence ajoutée).
7. **Fanout** : l'événement part en file ; **Reverb** le diffuse ; les écrans des superviseurs
   invalident leur cache TanStack et se mettent à jour sans rechargement.
8. En cas d'erreur serveur, l'utilisateur voit une **référence** : la même que dans les logs de Nginx,
   Next.js et de l'API.

---

## 7. Qualité et sécurité transverses

- **Contrat unique** : OpenAPI généré → types TypeScript générés ; erreurs RFC 9457 avec `slug` stable.
- **OWASP Top 10 (2025) et API Security Top 10 (2023)** : anti-BOLA (Policies, 404), listes blanches de
  filtres et tris, CSP par nonce, cookies `Secure`/`HttpOnly`/`SameSite`, Argon2id, mots de passe
  compromis refusés (HIBP), 2FA, limites de débit, audit append-only, données personnelles jamais dans
  l'URL, secrets jamais dans le code.
- **Concurrence** : verrouillage optimiste (412), opérations atomiques, idempotence des créations
  (`Idempotency-Key`), jobs pour tout traitement lent.
- **Tests** : Pest sur PostgreSQL réel (fonctionnels, attaque 🛡️, concurrence ⚡), Vitest côté front,
  Larastan niveau max, TypeScript strict.
