# Architecture — CRM Call Center (Proco&Cie)

> Document de référence. Toute évolution structurante passe par validation.
> Statut : **v6** — sessions en PostgreSQL, paramètres en cache (§3) ; PostgreSQL 17 (§10) ; concurrence (§9). Points ouverts en §12.

---

## 1. Objectifs non fonctionnels

| Exigence | Traduction concrète |
|---|---|
| **Rapidité** | API < 200 ms (p95) sur la file de tickets, cache client (TanStack Query) avec mises à jour optimistes, temps réel par WebSocket, raccourcis clavier, palette `Ctrl+K`. Aucun traitement lent dans le cycle requête/réponse (§9). |
| **Précision** | Contrat d'API unique (OpenAPI) dont les types TypeScript sont **générés**. Machine à états stricte côté serveur, validation double, dates UTC, verrouillage optimiste, opérations concurrentes sûres (§9). |
| **Sécurité** | OWASP Top 10 2025 + OWASP API Security Top 10 2023 (§8). |
| **Réutilisabilité** | Tout ce qui est propre à Proco&Cie est paramétrable. Une instance par entreprise. |

---

## 2. Vue d'ensemble

```
 Navigateur
   │  Next.js (React 19, TypeScript)  ── crm.entreprise.com
   │
   │  HTTPS · cookie de session HttpOnly + jeton XSRF  (Sanctum, mode SPA)
   ▼
 API Laravel 13  ── api.crm.entreprise.com/v1/…
   ├─ Middleware : CORS restreint, Sanctum, 2FA, limites de débit, en-têtes
   ├─ Contrôleurs API → orchestration seulement
   ├─ Form Requests + Policies → validation et droits
   ├─ Actions (Command) → règles métier
   ├─ API Resources → format de sortie contrôlé
   ├─ Événements → historique, audit, notifications (fanout via files)
   └─ PostgreSQL (données, sessions) · Redis (cache, verrous, files) · Reverb (WebSocket)

 Workers (processus séparés)
   ├─ Horizon : files high / default / low
   ├─ Scheduler : SLA, escalades, purges (onOneServer, withoutOverlapping)
   └─ Reverb : boucle d'événements, diffusion temps réel
```

Monorepo :

```
CRM/
  api/    Laravel 13 — API JSON uniquement
  web/    Next.js 16 — interface
  docs/   Architecture, user stories, rapports de phase
```

---

## 3. Stack

| Couche | Choix | Pourquoi |
|---|---|---|
| API | **Laravel 13 · PHP 8.4** | Version stable courante. |
| Authentification | **Sanctum (SPA, cookie)** + 2FA TOTP maison (`pragmarx/google2fa`) | Aucun jeton accessible au JavaScript. 2FA intégrée à nos Actions, à notre audit et à notre format d'erreur. |
| Autorisation | **spatie/laravel-permission** + Policies | Rôles et permissions fines, contrôle serveur. |
| Contrat d'API | **OpenAPI 3.1 généré** (Scramble) → **types TS générés** (`openapi-typescript`) | Une seule source de vérité. |
| Front | **Next.js 16 (App Router) + React 19 + TypeScript strict** | |
| Données front | **TanStack Query** | Cache, déduplication, annulation, mises à jour optimistes. |
| UI | **Tailwind 4 + shadcn/ui (Radix)** habillés par nos jetons | Accessibilité native. |
| Tableaux | **TanStack Table + Virtual** | Files de milliers de lignes fluides. |
| Formulaires | **react-hook-form + zod** | |
| Temps réel | **Laravel Reverb + Echo** | |
| Données | **PostgreSQL 17** · **Redis** (prod) ; `database` pour files et cache en dev | Index spécialisés, intégrité en base, verrouillage fiable (§10). |
| Files | **Horizon** (Redis) en prod ; `database` en dev | |
| Sessions | **PostgreSQL** (driver `database`, table indexée par `user_id`) | Indispensable pour lister et fermer les sessions d'un utilisateur (US-0.8), ce que Redis ne permet pas. Identifiant de session jamais exposé : l'API manipule une empreinte HMAC. |
| Paramètres | Table `settings` + **Decorator** `CachedSettingsRepository` | Zéro requête SQL en lecture courante ; invalidation après commit ; écritures sérialisées par verrou consultatif PostgreSQL. |
| Relations polymorphes | **Morph map imposé** (`user`, `role`) | La base et l'API exposent des alias stables, jamais un nom de classe PHP. |
| Tests | Pest · Vitest + Testing Library · Playwright | |
| Qualité | Larastan niveau 8, Pint, ESLint, Prettier, `tsc --noEmit`, `composer audit`, `npm audit` | |

### Rendu Next.js

- Composants **client** pour les écrans métier (TanStack Query → API).
- Composants **serveur** pour la coquille statique.
- Le middleware Next.js ne sert qu'au confort (redirection `/login`) ; **aucune décision d'autorisation** n'y est prise (CVE-2025-29927).

---

## 4. Contrat d'API

| Règle | Détail |
|---|---|
| Versionnement | Préfixe `/v1`. |
| Sortie | API Resources uniquement. |
| Erreurs | RFC 9457 (`application/problem+json`). |
| Pagination | Curseur pour les files, offset pour l'administration. |
| Filtres / tri | Liste blanche par ressource ; champ inconnu → 400. |
| Identifiants | ULID. |
| Concurrence | `version` + `If-Match` → 412 si modifié entre-temps. |
| Idempotence | `Idempotency-Key` sur les créations. |
| Limites | Par utilisateur et par route. |

---

## 5. Périmètre V1

**Exigences initiales** : assignation, statuts (machine à états), tracking des statuts, historique (timeline + audit), export Excel, catégorisation, historique des plaintes par client, permissions et autorisations, gestion des utilisateurs et de leurs actions.

**Ajouts intégrés** : fiche client 360° (recherche E.164), canal + priorité, SLA en heures ouvrées + escalade, équipes/files, notes internes + pièces jointes sécurisées, notifications temps réel, tableau de bord superviseur, sécurité des comptes (2FA, verrouillage, mots de passe, sessions), paramétrage entreprise.

**Productivité agent** : `Ctrl+K`, raccourcis clavier, vues sauvegardées, brouillons automatiques.

**Hors V1** : téléphonie CTI, réponses types, satisfaction client, fusion de doublons, portail client, base de connaissances, assignation automatique activée.

---

## 6. Design patterns

### 6.1 API (GoF)

| Pattern | Où | Pourquoi |
|---|---|---|
| **State** | `app/Domain/Ticket/States/*` | Transitions portées par chaque statut (OCP). |
| **Strategy** | `app/Services/Ticket/Assignment/Strategies/*`, `app/Services/Sla/Calendars/*` | Algorithmes interchangeables. |
| **Observer** | Events/Listeners | Audit, historique, notifications découplés. |
| **Command** | `app/Actions/{Module}/*` | Une opération métier = un objet testable. |
| **Chain of Responsibility** | `app/Services/Ticket/Intake/*`, `app/Services/Sla/Escalation/*` | Étapes enchaînées et réordonnables. |
| **Template Method** | `app/Services/Export/AbstractExport` | Assainissement impossible à oublier. |
| **Adapter** | `app/Infrastructure/Spreadsheet/*`, `TelephonyProvider` | Dépendances externes remplaçables (DIP). |
| **Factory Method** | `TicketStateFactory`, `TicketReferenceGenerator` | |
| **Builder** | `TicketQueryBuilder` | Requêtes depuis filtres en liste blanche. |
| **Composite** | Arbre de catégories | |
| **Decorator** | `CachedSettingsRepository` | Cache transparent. |
| **Facade** | `SlaCalculator` | |

### 6.2 API (hors GoF)

Value Object (`PhoneNumber`, `TicketReference`…), DTO (`app/Data/*`), API Resource, Specification/Query Object (`app/Queries/*`), Policy, Optimistic Locking, Idempotency Key, **Compare-and-Set** (§9), Repository non systématique.

### 6.3 Web (Next.js)

Adapter/Gateway (`src/lib/api/client.ts`), Repository front (`features/{module}/api.ts`), Compound Components, Container/Presentational, Custom Hooks, Provider, Observer (Echo → invalidation TanStack Query).

#### 6.4 Machines à états et structures de données (front)

| Besoin | Choix | Où |
|---|---|---|
| Parcours à étapes (activation 2FA : intro → scan → codes → terminé) | **Machine à états** : union discriminée + fonction de transition pure, testée seule ; un événement invalide pour l'état courant est ignoré (doubles clics, réponses tardives) | `features/auth/machines/two-factor-enrollment-machine.ts` |
| Vérification 2FA à la connexion (saisie, envoi, refus, expiration) | **Machine à états** ; état « expiré » terminal | `features/auth/machines/two-factor-challenge-machine.ts` |
| Test de permission à chaque rendu | **Set** (O(1)) construit une fois par profil, mis en cache dans une **WeakMap** (libéré avec le profil) | `lib/auth/permissions.ts` |
| Rafraîchissement CSRF concurrent | **Single-flight** : une seule promesse partagée par toutes les requêtes en 419 | `lib/api/csrf.ts` |
| Rejeu d'une requête après 419 | **WeakMap** requête → copie du corps (aucune fuite mémoire) | `lib/api/client.ts` |
| Préférence de thème | Cookie lu côté serveur (rendu sans flash, sans script inline) + `useSyncExternalStore` pour le thème système | `components/theme/theme-provider.tsx` |

Côté métier, le pattern State prévu pour les statuts de ticket (§6.1) sera appliqué en phase 1, où il prend tout son sens.

#### 6.5 CSP du front

CSP stricte avec **nonce par requête** (`src/proxy.ts`), d'où la désactivation volontaire du Partial Prerendering (`cacheComponents`), incompatible avec les nonces. Le style injecté par Sonner est autorisé par **empreinte SHA-256**, vérifiée par un test à chaque mise à jour de la librairie. En développement uniquement, les `<style>` inline de Turbopack sont autorisés.

---

## 7. Organisation des fichiers

```
api/
  app/Actions/{Module}/  app/Data/{Module}/  app/Domain/…  app/Events/  app/Listeners/
  app/Http/Controllers/Api/V1/{Module}/  app/Http/Requests/{Module}/  app/Http/Resources/{Module}/
  app/Infrastructure/  app/Notifications/  app/Policies/  app/Queries/  app/Services/{Domaine}/
  storage/app/private/attachments/{module}/   storage/app/private/exports/{module}/
  public/images/{module}/

web/src/
  app/(auth)/…  app/(app)/{module}/page.tsx
  components/ui/   features/{module}/   lib/api/   styles/global.css · styles/{module}/
```

Pas de `<script>`/`<style>` inline ; pas de `style={{}}` sauf variable CSS dynamique.

---

## 8. Sécurité

### 8.1 OWASP Top 10 2025

| Risque | Contre-mesures |
|---|---|
| A01 Contrôle d'accès | Policies, Query Objects de visibilité, ULID, canaux WebSocket autorisés côté API, tests IDOR. |
| A02 Configuration | CORS strict, CSP, HSTS, cookies sécurisés, `APP_DEBUG` contrôlé. |
| A03 Chaîne d'approvisionnement | Lockfiles, audits de dépendances. |
| A04 Cryptographie | Argon2id/bcrypt, secrets 2FA chiffrés, HTTPS. |
| A05 Injection | Eloquent paramétré, listes blanches, neutralisation des formules à l'export. |
| A06 Conception | Machine à états serveur, scénarios d'abus. |
| A07 Authentification | 2FA, limites, verrouillage, régénération de session, invitations signées. |
| A08 Intégrité | Audit en ajout seul, uploads vérifiés. |
| A09 Journalisation | Connexions, droits, exports, téléchargements. |
| A10 Conditions exceptionnelles | Transactions, verrous, idempotence, délais d'attente partout (§9). |

### 8.2 OWASP API Security Top 10 2023

API1 BOLA (Policy + Query Object sur chaque route), API2 (Sanctum cookie), API3 (Resources + `validated()`), API4 (limites, pagination max, exports en file), API5 (permissions par endpoint), API6 (limites sur flux sensibles), API8 (CORS strict), API9 (OpenAPI = inventaire).

---

## 9. Concurrence, parallélisme et non-blocage

Objectif : **aucun utilisateur n'attend à cause d'un autre, d'un service externe ou d'un traitement lourd**, et **aucune opération concurrente ne corrompt une donnée**.

### 9.1 Modèle d'exécution de chaque composant

| Composant | Modèle | Conséquence |
|---|---|---|
| **API Laravel (PHP-FPM)** | Un processus par requête, rien de partagé (*share-nothing*). Le parallélisme vient du **pool de processus**. Pas de boucle d'événements. | Une requête lente bloque **un** worker, pas les autres. Mais si toutes les requêtes sont lentes, le pool sature : d'où la règle « rien de lent dans la requête ». |
| **Laravel Octane** (option, phase 3) | Workers persistants (FrankenPHP/Swoole), application gardée en mémoire. | Gain de latence de 2 à 5×. Exige un code **sans état partagé** entre requêtes : appliqué dès maintenant (§9.5). |
| **Workers de file (Horizon)** | Processus parallèles dédiés, mis à l'échelle par file. | Le travail lent (e-mails, exports, notifications, SLA) tourne hors requête, en parallèle. |
| **Reverb (WebSocket)** | **Boucle d'événements** (ReactPHP), un processus gère des milliers de connexions. | Il ne fait que diffuser : aucun calcul ni accès base dans la boucle. |
| **Next.js (Node.js)** | **Boucle d'événements** mono-thread. | Aucun calcul lourd côté serveur Next (pas d'export, pas de crypto synchrone) : tout passe par l'API. |
| **Navigateur** | Thread principal UI + requêtes parallèles. | Requêtes lancées **en parallèle** (pas de cascade), annulées si l'écran change ; listes virtualisées. |

### 9.2 Ce qui sort de la requête HTTP (asynchrone)

| Traitement | Mécanisme | File |
|---|---|---|
| E-mails (invitation, réinitialisation, alertes) | Notifications `ShouldQueue` + **`afterCommit`** | `default` |
| Notifications temps réel (**fanout**) | Événement → diffusion Reverb mise en file → N abonnés | `high` |
| Exports Excel | Job dédié, fichier privé, lien signé | `low` |
| Recalcul SLA, escalades | Scheduler `onOneServer()->withoutOverlapping()` | `default` |

**Fanout** : un événement métier (ex. ticket assigné) est publié une fois ; chaque consommateur (audit, notification, diffusion WebSocket, SLA) est un listener indépendant. Les listeners lents implémentent `ShouldQueue` et s'exécutent **en parallèle** sur les workers. L'échec de l'un n'empêche pas les autres (réessais avec backoff, idempotence).

**Exception volontaire** : l'**audit** reste **synchrone et dans la même transaction** que l'opération. Une trace d'audit ne doit jamais être perdue parce qu'un worker est tombé.

**`afterCommit`** : un job ou un e-mail déclenché dans une transaction n'est envoyé **qu'après le commit**. Sinon un worker rapide lirait une donnée pas encore visible, ou enverrait une invitation pour un compte finalement annulé.

### 9.3 Contrôle de la concurrence (intégrité)

| Situation | Risque | Protection |
|---|---|---|
| Deux agents modifient le même ticket | Écrasement silencieux | **Verrouillage optimiste** (`version`, `If-Match` → 412) |
| Deux superviseurs assignent le même ticket | Double assignation | Transaction + `lockForUpdate()` sur la ligne |
| Même code 2FA envoyé deux fois en parallèle | Rejeu | **Compare-and-set atomique** sur le dernier pas de temps utilisé (`UPDATE … WHERE last_timestep < :ts`) |
| Même code de récupération consommé deux fois | Double usage | Transaction + `lockForUpdate()` sur l'utilisateur |
| Lien d'invitation soumis deux fois (double clic) | Double activation | Transaction + verrou sur l'invitation + contrainte « acceptée une seule fois » |
| Double clic « créer » | Doublon | `Idempotency-Key` + contrainte d'unicité en dernier rempart |
| Requêtes simultanées d'un même navigateur sur la session | Écriture de session perdue | **Blocage de session** (`->block()`) sur les routes qui modifient l'état d'authentification |
| Interblocage PostgreSQL | Transaction échouée | `DB::transaction(..., attempts: 3)` sur les opérations à risque |
| Compteurs de tentatives | Course entre requêtes | Rate limiter atomique (Redis `INCR`) |
| Tâches planifiées sur plusieurs serveurs | Double exécution | `onOneServer()` + `withoutOverlapping()` |

### 9.4 Délais d'attente et services externes

Tout appel réseau a un **délai maximal** et un **comportement de repli défini**.

| Appel | Délai | Si indisponible |
|---|---|---|
| Vérification de mot de passe compromis (HIBP, k-anonymat) | 3 s | **Ouverture contrôlée** : accepté, événement journalisé. On ne bloque pas un administrateur à cause d'un service tiers. |
| SMTP | Dans le worker, pas dans la requête | Réessais avec backoff |
| Requête SQL (web) | `statement_timeout` 15 s, `lock_timeout` 5 s | Erreur propre, worker libéré |
| Transaction abandonnée | `idle_in_transaction_session_timeout` 30 s | Verrous libérés automatiquement |
| Jobs | `timeout` et `tries` explicites par job | Échec journalisé, jamais de boucle infinie |

### 9.5 Règles de code (dès maintenant)

1. Aucun état mutable **statique** dépendant de la requête (prérequis Octane). Seules sont permises des constantes de processus, comme le hash factice anti-énumération.
2. Les services qui ont besoin de la requête la **résolvent au moment de l'appel** et ne la gardent pas dans le constructeur d'un singleton.
3. Aucun `sleep`, aucun appel HTTP sans `timeout`, aucun envoi d'e-mail synchrone dans un contrôleur.
4. Toute opération « lire puis écrire » sur une ressource partagée passe par une transaction avec verrou ou un compare-and-set.
5. Les listeners lents implémentent `ShouldQueue` ; ceux qui doivent être cohérents avec la transaction utilisent `afterCommit`.

---

## 10. Base de données — PostgreSQL 17

### 10.1 Pourquoi PostgreSQL

Index spécialisés (GIN trigramme, BRIN, index partiels, index sur expression), contraintes CHECK et
triggers pour garantir l'intégrité **dans la base**, `jsonb`, `inet`, `timestamptz`, verrouillage de
ligne fiable (`FOR UPDATE`), et garde-fous de session (délais) configurables par connexion.

### 10.2 Règles de performance

| Règle | Application |
|---|---|
| Chaque clé étrangère est indexée | PostgreSQL ne le fait pas automatiquement ; un test le vérifie sur tout le schéma. |
| Recherche « contient » | Index **GIN `pg_trgm`** sur une expression unique (`nom ‖ e-mail ‖ username`), reprise telle quelle par la requête. |
| Tables en ajout seul et chronologiques | Index **BRIN** sur la date (quelques Ko pour des millions de lignes). |
| Pagination des gros volumes | **Curseur sur `id`** + index composite `(filtre, id)` : coût constant, pas d'`OFFSET` profond. |
| Invariants métier | **Index uniques partiels** (ex. une seule invitation en attente par utilisateur). |
| Pas de N+1 | Eager loading + `Model::shouldBeStrict()` hors production + test du nombre de requêtes. |
| Types natifs | `timestamptz` (UTC), `jsonb`, `inet`, `bigint` identity. |
| Garde-fous de session | `statement_timeout`, `lock_timeout`, `idle_in_transaction_session_timeout` passés à l'ouverture de connexion (`server_options`, connexion paresseuse). Profil web / console. |
| Plans vérifiés | Les tests exécutent `EXPLAIN` pour prouver que les index attendus sont utilisés. |
| Production (phase 3) | PgBouncer (pool en mode transaction), réplica en lecture pour les rapports, partitionnement mensuel de `audit_logs` au-delà de ~50 M de lignes, `pg_stat_statements`. |

### 10.3 Intégrité garantie par la base

- `users` : `CHECK` sur le format du username et sur l'e-mail en minuscules.
- `audit_logs` : trigger qui refuse `UPDATE`, `DELETE` et `TRUNCATE`, même en SQL brut.
- `user_invitations` : index unique partiel `WHERE accepted_at IS NULL`.

### 10.4 Modèle de données (principal)

| Table | Champs clés |
|---|---|
| `users` | ulid, **username**, nom, email, mot de passe, actif, verrouillage, 2FA (secret, codes, confirmation, dernier pas de temps), connexions (date, IP `inet`) |
| `user_invitations` | utilisateur, empreinte du jeton, expiration, acceptée le, invité par |
| `teams` | nom, superviseur |
| `roles`, `permissions` | spatie/laravel-permission |
| `customers` | ulid, nom, téléphone E.164 (unique), e-mail |
| `ticket_categories` | `parent_id`, nom, SLA |
| `tickets` | ulid, référence, client, catégorie, canal, priorité, statut, agent, équipe, échéances SLA, `version` |
| `ticket_status_histories` | de → vers, auteur, motif, durée |
| `ticket_assignments` | de → vers, auteur |
| `ticket_comments` | auteur, corps, interne |
| `attachments` | chemin privé, MIME vérifié, taille, SHA-256 |
| `sla_policies`, `business_hours`, `holidays` | |
| `saved_views` | filtres validés |
| `audit_logs` | acteur, action, cible, avant/après, IP, user-agent — ajout seul |
| `exports` | demandeur, filtres, statut, expiration |
| `settings` | clé/valeur typée |

---

## 11. Livraison (TDD)

| Phase | Contenu |
|---|---|
| **0 – Socle** | Monorepo, contrat d'API, design system, authentification + 2FA, invitations, rôles/permissions, utilisateurs, sessions, audit, paramètres, durcissement. |
| **1 – Cœur** | Clients, tickets, catégories, équipes, assignation, statuts + tracking, timeline, commentaires, pièces jointes, `Ctrl+K`. |
| **2 – Pilotage** | SLA + escalade, temps réel, notifications, tableau de bord, vues sauvegardées, export Excel. |
| **3 – Durcissement** | Tests d'attaque, charge et concurrence, Octane (décision), Playwright, déploiement. |

---

## 12. Points ouverts

1. Ligne « Pour les agent user : » incomplète dans le cahier des charges initial.
2. Secteur de Proco&Cie et grandes familles de plaintes.
3. Domaines de production (même domaine parent pour le front et l'API).
4. Octane en production : décision en phase 3, après tests de charge.
