# Contexte du projet — CRM Call Center Proco&Cie

> **À lire en premier** par toute nouvelle session de travail (humaine ou IA).
> Ce document résume le **pourquoi**, le **quoi** et le **comment** du projet, les décisions déjà
> prises et l'état d'avancement. Les détails vivent dans les documents référencés plus bas.
>
> Dernière mise à jour : 2026-11-20 (phase 1 complète) — branche `feat/phase-1-tickets`.

---

## 0. Session de référence

Le projet a été conçu et construit dans une session Claude Code continue. Son historique complet
(échanges, décisions, erreurs rencontrées et corrections) est la **source de vérité** en cas de doute :

```
C:\Users\hp\.claude\projects\D--Dev-Projects-CRM\bc4f5d3b-5068-4002-8212-9ea5b1358c8b.jsonl
```

- Identifiant de session : `bc4f5d3b-5068-4002-8212-9ea5b1358c8b`
- Format JSON Lines (un message par ligne) ; chercher par mot-clé (`US-1.4`, `idempotency`, `TicketWriter`…)
  plutôt que de le lire en entier.
- Les fichiers de ce dépôt font foi sur le code ; la session fait foi sur les **raisons** des choix.

Documents à lire ensuite, dans cet ordre :

| Document | Contenu |
|---|---|
| `CLAUDE.md` (racine `D:\Dev\Projects`) | Règles de collaboration NON NÉGOCIABLES (ton, TDD, DDD, SOLID, organisation des fichiers) |
| `docs/architecture.md` | Architecture de référence (v6), sécurité OWASP, concurrence, points ouverts |
| `docs/phase-0-user-stories.md` | Socle : auth, 2FA, utilisateurs, rôles, audit, paramètres |
| `docs/phase-1-user-stories.md` | Tickets, clients, catégories, équipes, export — machine à états |
| `docs/rapport-phase-0-api.md` | Rapport de fin de phase 0 (patterns, SOLID, dettes connues) |
| `docs/rapport-phase-1.md` | Rapport de fin de phase 1 (fonctionnalités, patterns, SOLID, dettes) |
| `docs/master-prompt.pdf` | Master Prompt (CLAUDE.md) en PDF, avec la §9 « Spécificités techniques exigées » |

---

## 1. Le produit

CRM pour le **call center de Proco&Cie** (Kinshasa, RDC), conçu pour être **réutilisable** par une
autre entreprise (tout ce qui est propre à Proco&Cie est paramétrable : nom, couleur, logo, préfixe
des tickets, fuseau). Une instance par entreprise.

Besoins exprimés par le client :

- assigner un ticket à quelqu'un ; gestion et **tracking des statuts** ;
- **historique des opérations** et historisation des plaintes ;
- catégorisation des tickets ; **export Excel** ;
- gestion des permissions/autorisations ; gestion des utilisateurs et de leurs actions.

Exigences transverses : **sécurité maximale (OWASP Top 10 2025 + API Top 10 2023)**, rapidité
et précision, design system de très haut niveau, bonnes pratiques de bout en bout.

---

## 2. Stack et organisation

```
D:\Dev\Projects\CRM\           (monorepo, git — remote https://github.com/BelMbiya/CRM-Proco.git)
  api/   Laravel 13.43 · PHP 8.4 · PostgreSQL 17 · Sanctum (SPA, cookie) · Pest · Larastan 8 · Pint
  web/   Next.js 16.4 (App Router) · React 19 · TypeScript strict · Tailwind 4 · shadcn/ui
         TanStack Query · openapi-fetch + types générés · zod · react-hook-form · Vitest
  docs/  architecture, user stories, rapports de phase, ce fichier
```

Choix validés par le client (ne pas remettre en cause sans son accord) :

| Décision | Raison |
|---|---|
| **Next.js + API Laravel** (pas Inertia) | Front React découplé, communication par API |
| **PostgreSQL** (pas MySQL) | Index partiels/GIN trigram/BRIN, triggers, `ON CONFLICT … RETURNING`, verrous fins |
| **Username** sur les utilisateurs | Connexion par e-mail ou identifiant |
| Branches de fonctionnalité, **fusion dans `main` plus tard** | Ne jamais tout faire sur `main` |
| Agents : voient **toute la file de leur équipe** | + leurs tickets créés et assignés |
| Pays par défaut **RDC (+243)** | Saisie nationale « 081… » normalisée en E.164 |
| Catégories **génériques modifiables** | Arbre catégorie → sous-catégorie |
| Pièces jointes : PDF, images, Word, Excel **sans macros**, **10 Mo** | |
| Réouverture d'un ticket résolu : **7 jours** | Au-delà : nouveau ticket lié |

### Lancer le projet (développement)

Configurations dans `.claude/launch.json` :

- Développement complet (recommandé), depuis `api/` : `composer dev` — serveur, worker de file
  (`high,default,low`), planificateur (escalade SLA chaque minute) et Reverb si configuré.
  **Sans worker, aucun e-mail ni notification ne part.**
- API seule : `php api/artisan serve --host=localhost --port=8000`
- Front : `npm --prefix web run dev` (port 3000)
- Comptes de démonstration : `php artisan db:seed --class=DemoUsersSeeder` (identifiants
  `superadmin.demo`, `admin.demo`, `superviseur.demo`, `agent.demo`, `qualite.demo`).
  Le mot de passe est dans `api/.env` (`DEMO_USERS_PASSWORD`, il commence par « Demo- »).
  **Ne jamais le recopier dans un chat, un commit ou un document.**

Contrôles qualité :

```
cd api ; php artisan test --compact ; vendor/bin/phpstan analyse ; vendor/bin/pint
cd web ; npm run typecheck ; npm run lint ; npm test ; npm run format:check
```

Types du front : `php api/artisan scramble:export --path=storage/app/openapi.json` puis
`npm --prefix web run api:types` (régénère `web/src/lib/api/schema.d.ts`).

---

## 3. Règles de travail (rappel de CLAUDE.md)

- Réponses **en français**, directes, niveau expert, avec le « pourquoi ».
- **Autonomie** sur les détails ; **consulter** avant toute décision d'architecture, de techno ou
  structurante (ex. ajout de dépendance).
- **TDD** : user story + critères → validation → tests RED → GREEN → refactor annoncé →
  **tests d'attaque** (🛡️ sécurité, ⚡ concurrence) → résultats montrés.
- **DDD pragmatique** : logique métier hors des contrôleurs (Actions, Services, Domain).
- Patterns GoF et SOLID **justifiés** ; rapport de fin de phase.
- Front : **aucun JS/CSS inline** (CSP stricte par nonce) ; CSS par module dans `web/src/styles/{module}/`.
- Commits **uniquement à la demande** de l'utilisateur ; jamais de `.env` commité.

---

## 4. Architecture — l'essentiel

### API (`api/`)

- Routes `/v1`, erreurs **RFC 9457** (`application/problem+json`) avec un `slug` stable
  (`ProblemException`, `ProblemDetailsRenderer`) ; membres d'extension possibles
  (ex. `existing_customer_id`, `current_version`).
- Couches : FormRequest (validation + autorisation) → Action (règle métier, transaction) →
  Resource (sortie contrôlée, **ULID seulement, jamais l'id interne**).
- Autorisation : spatie/laravel-permission + Policies. Hors périmètre → **404** (anti-BOLA).
- Audit append-only (`AuditLogger`, trigger PostgreSQL). Historiques tickets append-only
  (trait `AppendOnly` + trigger `append_only_guard`).
- Sécurité : Sanctum SPA + CSRF, 2FA TOTP anti-rejeu, Argon2id, HIBP, sessions en base,
  en-têtes de sécurité, CORS strict, limites de débit, `crm:check-production`.
- PostgreSQL : `statement_timeout` / `lock_timeout` / `idle_in_transaction` par profil, dates UTC
  `timestamptz`, toutes les FK indexées (test), index partiels et trigram.

### Front (`web/`)

- `src/app/(auth)` connexion/2FA ; `src/app/(app)` écrans connectés (shell + barre latérale + Ctrl+K).
- Une feature = `src/features/{module}/` : `api.ts` (clés et requêtes TanStack Query),
  `filters.ts` (filtres **dans l'URL**, validés par zod), `model.ts`, `components/`.
- Client HTTP unique typé `src/lib/api/client.ts` (CSRF single-flight, relance unique sur 419,
  `ApiError` à partir du problème RFC 9457).
- Navigation unique (`src/lib/navigation/navigation.ts`) : sidebar + palette, filtrée par permissions.
- CSP par nonce (`src/proxy.ts`), thème par cookie, machines à états (2FA) en unions discriminées.

---

## 5. Domaine phase 1 — tickets

### Machine à états (pattern State, `api/app/Domain/Ticket/States/*`)

```
nouveau ─assigner→ assigné ─démarrer→ en cours ─┬─ attendre client ─→ en attente client ─┐
   │                  │                         ├─ attendre tiers ──→ en attente tiers ──┤ reprendre
   └─annuler→ annulé  └─annuler→ annulé         └─ résoudre (note) ─→ résolu ←───────────┘
                                                     résolu ─clore→ clos
                                                     résolu ─rouvrir (≤ 7 j, motif)→ en cours
```

Motif obligatoire : annuler, mettre en attente, rouvrir, résoudre. Terminaux : clos, annulé.

### Garanties de concurrence

| Situation | Mécanisme | Résultat |
|---|---|---|
| Deux actions simultanées sur un ticket | Transaction + `SELECT … FOR UPDATE` + `version` | Le second reçoit **412** `ticket-modified` |
| Deux agents « prennent » le même ticket | Garde sous verrou | Le second reçoit **409** `ticket-already-assigned` |
| Référence de ticket | `INSERT … ON CONFLICT … DO UPDATE … RETURNING` dans la transaction | Ni collision, ni trou |
| Double clic à la création | `Idempotency-Key` unique par auteur + empreinte | Un seul ticket (200 + `Idempotent-Replayed`) |
| Même numéro, deux fiches client | Index unique + reprise après violation | **409** `customer-phone-taken` |
| Première réponse | `UPDATE … WHERE first_response_at IS NULL` | Seule la première l'emporte |

### Endpoints livrés (phase 1, API)

| Méthode | Chemin | Rôle |
|---|---|---|
| GET | `/v1/customers` | Liste, `filter[search]` (nom, e-mail ou numéro complet) |
| POST | `/v1/customers/lookup` | Identifier l'appelant par téléphone (`data: null` si inconnu) |
| POST | `/v1/customers` | Créer (numéros normalisés, 1er principal) |
| GET/PATCH | `/v1/customers/{ulid}` | Fiche / modification (`phones` remplace la liste) |
| GET | `/v1/tickets` | File : `filter[status|priority|category|team|assignee|customer|search|created_from|created_to]`, curseur |
| POST | `/v1/tickets` | Créer (en-tête `Idempotency-Key` recommandé) |
| GET | `/v1/tickets/{ulid}` | Fiche + `allowed_transitions` + `abilities` (pilotage par le serveur) |
| POST | `/v1/tickets/{ulid}/assign` | Assigner / réorienter (superviseur) — `version` requise |
| POST | `/v1/tickets/{ulid}/claim` | Prendre un ticket libre de sa file — `version` requise |
| POST | `/v1/tickets/{ulid}/transitions` | Changer de statut — `transition`, `reason`, `version` |
| POST | `/v1/tickets/{ulid}/comments` | Commentaire public ou note interne |
| GET | `/v1/tickets/{ulid}/timeline` | Chronologie fusionnée (statuts, assignations, commentaires) |
| GET | `/v1/ticket-categories` | Arbre des catégories actives (création, filtres) |
| GET | `/v1/teams` | Équipes actives + membres habilités à traiter (assignation, filtres) |
| GET/POST | `/v1/tickets/{ulid}/attachments` | Pièces jointes (multipart `file`, ≤ 10 Mo, `comment_id` facultatif) |
| GET | `/v1/tickets/{ulid}/attachments/{ulid}` | Téléchargement contrôlé et tracé |
| GET/POST/PATCH/DELETE | `/v1/admin/ticket-categories[...]`, `PUT …/order` | Administration de l'arbre (categories.manage) |
| GET/POST/PATCH | `/v1/admin/teams[...]`, `PUT …/{ulid}/members` | Administration des équipes (teams.manage) |
| POST/GET | `/v1/ticket-exports[/{ulid}[/download]]` | Export Excel (tickets.export), > 2 000 lignes en arrière-plan |

Données de développement : `php artisan db:seed --class=DemoCrmDataSeeder` (catégories génériques,
équipes « Service client » et « Facturation », rattachement de `superviseur.demo` et `agent.demo`,
4 clients). `TicketCategorySeeder` seul pour une installation réelle (idempotent).

### Écrans livrés (front, phase 1)

| Route | Contenu |
|---|---|
| `/tickets` | File : vues rapides (ouverte / mes tickets / non assignés / tous), filtres dans l'URL, curseur « Charger plus », rafraîchie toutes les 30 s |
| `/tickets/nouveau` | Parcours « nouvel appel » : appelant **connu → sa fiche en mode appel** (`?appel=1`, plaintes en cours d'abord) ; **inconnu → création de fiche puis plainte** (machine à états `new-ticket-machine`, clé d'idempotence par formulaire) |
| `/tickets/{ulid}` | Fiche : actions **fournies par l'API** (`allowed_transitions`, `abilities`), dialogues motif/assignation, réponse ou note interne, chronologie avec durées |
| `/clients` | Identification d'un appelant, recherche, création (doublon → lien vers la fiche existante) |
| `/clients/{ulid}` | Fiche 360° : coordonnées, notes, plaintes en cours puis historique ; bandeau « Appel de … » en mode appel |
| `/administration/categories`, `/administration/equipes` | Référentiel : arbre réordonnable, équipes (superviseur, membres, activation) |

Historique des plaintes d'un client : `GET /v1/tickets?filter[customer]={ulid}` (la visibilité
s'applique — **décision à confirmer** par le client : faut-il un historique complet pour tous ?).

---

### Écrans complétés (phase 0 front, 2026-11-20)

| Route | Contenu |
|---|---|
| `/invitation` | Activation d'un compte invité (jeton lu dans le fragment puis effacé de l'URL) |
| `/securite/compte` | Mot de passe (règles en direct) et sessions actives (fermeture unitaire ou des autres, mot de passe dans le corps) |
| `/administration/roles` | Matrice rôles × permissions, brouillon + confirmation, colonne Super Admin verrouillée |
| `/administration/parametres` | Nom, couleur (contraste WCAG calculé en direct), fuseau, préfixe, logo ; marque rafraîchie aussitôt (`updateTag`) |

Atterrissage : un agent de première ligne arrive directement sur `/tickets/nouveau` (`landingPath`).
Sécurité : `POST /v1/auth/sessions/revoke-others` remplace `DELETE /v1/auth/sessions` ; un mot de passe dans l'URL → 400 `credentials-in-url`.

Phase 2 : user stories rédigées dans `docs/phase-2-user-stories.md`, **en attente de validation**.

---

## 6. État d'avancement

| Phase | Périmètre | État |
|---|---|---|
| 0 — API | Auth, 2FA, invitations, mots de passe, utilisateurs, rôles, audit, sessions, paramètres, durcissement | ✅ `main` (3163993) |
| 0 — Front | Socle, design system, connexion, 2FA, shell, admin Utilisateurs + Audit | ✅ branches `feat/web-foundation`, `feat/web-admin` (non fusionnées) |
| 1 — API | Domaine tickets, clients, file, assignation, transitions, commentaires, chronologie | ✅ `feat/phase-1-tickets` (non commité au 2026-11-19) |
| 0 — Front (fin) | Invitation, sécurité du compte, rôles, paramètres | ✅ `feat/phase-1-tickets` |
| 1 — Front | Écrans Clients et Tickets | ✅ `feat/phase-1-tickets` (vérification visuelle connectée à faire) |
| 1 — Reste | Pièces jointes, admin catégories/équipes + seed, export Excel | ✅ `feat/phase-1-tickets` (voir `docs/rapport-phase-1.md`) |
| 2 | SLA, escalade, notifications, temps réel (Reverb), tableau de bord, vues sauvegardées, raccourcis et brouillons ; correctif e-mails d'invitation | ✅ `feat/phase-1-tickets`, non commité (voir `docs/rapport-phase-2.md`) |
| 3 | Catégories par équipe, questionnaires versionnés, campagnes, poste d'appel, PV PDF (navigateur), exports, pilotage, langue préférée | ✅ étapes 1-2 commitées, 3 à 5 + US-3.9 non commitées (voir `docs/rapport-phase-3.md`) |
| Plus tard | Vérification visuelle connectée phase 2, clés Reverb + SMTP réels, fusion des branches dans `main` | ⏳ |

Dettes et points ouverts : voir `docs/rapport-phase-0-api.md` §4 et `docs/architecture.md` §12.
Laravel Boost (demandé par `api/CLAUDE.md`) **non installé** : décision d'outillage en attente.

---

## 7. Pièges déjà rencontrés (ne pas les refaire)

- Les ULID Laravel sont stockés **en minuscules** : normaliser avant comparaison.
- Un paramètre de route non typé dans le contrôleur n'est pas lié au modèle : liaisons explicites
  `Route::model('ticket'|'customer')` dans `AppServiceProvider`.
- Changer d'utilisateur dans un test : `flushSession()` + `forgetGuards()` (sinon 401 par `AuthenticateSession`).
- `jsonb` réordonne les clés : comparer l'audit avec `toEqual`, pas `toBe`.
- Scripts d'édition : éviter `sed` avec des antislashs PHP ; préférer un script Python en fichier.
- Transaction PostgreSQL annulée après une violation d'unicité : relire **après** le rollback.
- CSP stricte : tout style dynamique passe par des classes, jamais d'attribut `style` généré par un script.
- Next.js App Router : un paramètre de recherche lu par `useSearchParams` impose un `<Suspense>` dans la page.
- ESLint `react-hooks/set-state-in-effect` : réinitialiser un dialogue par **état dérivé** (`if (open !== lastOpen)`), pas dans un `useEffect`.
- OpenSpout v5 : styles immuables (`new Style(fontBold: true)`) et `Row::fromValuesWithStyles`.
- Scramble documente mal les règles conditionnelles : préférer des FormRequest distinctes (création / modification).
- Scramble : `@response 201 array{…}` est lu comme un corps littéral « 201 ». Écrire `@status 201` puis `@response array{…}`.
- SLA : ne jamais calculer une heure murale par `startOfDay()->addMinutes()` (faux aux changements d'heure) : `setTime()`.
- Escalade : lier l'heure de l'application (`:now`) dans le SQL, jamais `now()` de PostgreSQL (tests à horloge figée).
- `php artisan test --parallel` échoue : le rôle de test n'a pas `CREATEDB` (volontaire). Suite en séquentiel.
- Une notification diffusée avec `BROADCAST_CONNECTION=log` ne part nulle part : seuls reverb/pusher/ably comptent.
- Raccourcis « une touche » : passer par `useShortcuts` (ignore saisie, modificateurs, fenêtres ouvertes).
- Brouillons : `useDraftWriter` + `readDraft` (préfixe `crm:draft:`), effacés par `useLogout`.
- Files d'attente : `retry_after` d'une connexion > délai de ses jobs (`App\Support\QueueTopology`). Job long →
  connexion `*-long`, file `long`, avec son propre worker (sinon doublons ou faux échecs).
- Cache des paramètres : se répare seul s'il manque un paramètre (ajout d'un paramètre = aucun vidage manuel).
- Catégories : visibilité par équipe via `CategoryAvailability` uniquement (même règle écran et validation).
- Tests Pest : les fonctions d'aide d'un fichier sont GLOBALES. Préfixer par le domaine (`campaignTransition`, pas `transition`).
- Scramble : une FormRequest par opération (Store/Update) ; un corps imbriqué (jsonb) se documente par des règles
  littérales `definition.*`, alignées sur la règle métier par un test.
- Version publiée de questionnaire : immuable (déclencheur). Toute évolution = nouveau brouillon.
- Téléchargements (exports, pièces jointes, futurs PDF) : jamais par un lien direct vers l'API. Le front est en
  `Referrer-Policy: no-referrer` → la navigation arrive sans Referer/Origin → Sanctum ne voit pas la session.
  Utiliser `downloadFile()` (`web/src/lib/api/download.ts`, fetch avec cookies). Côté API, un invité reçoit 401
  (`redirectGuestsTo(null)`), jamais « Route [login] not defined ».
- Pest : le code au niveau d'un `describe` s'exécute AVANT le démarrage de l'application (pas de façade) → construire
  les objets dans une fonction appelée par le test.
- Files : avec `QUEUE_CONNECTION=sync` (tests), `QueueTopology::longConnection()` renvoie `sync` : les jobs longs
  s'exécutent aussi immédiatement.
- Routes imbriquées (`campaigns/{campaign}/calls/{contact}`) : `scopeBindings()` → un enfant d'un autre parent = 404.
- PDF : jamais généré par le serveur. `renderPdf()` (`web/src/lib/pdf/render.ts`, Web Worker) + `saveBlob()` ;
  la CSP autorise déjà `worker-src 'self' blob:`. Journaliser par l'API (`POST …/pv`) avant le rendu.
- Scramble évalue `Rule::in(...)` au moment de l'export : une liste issue d'un PARAMÈTRE se fige alors dans
  le contrat (type `"fr" | "ln"`). Pour une liste paramétrable, utiliser une règle évaluée à la requête.
- Paramètre structuré (liste d'objets) : déclarer `Setting::itemRules()` pour que le contrat type le corps exact.
- Scripts Python d'édition sous Windows : ils écrivent en CRLF → relancer Pint / Prettier ensuite.
- PDF dans un Web Worker : le document envoyé par `postMessage` doit être des DONNÉES pures. Une fonction
  (ex. pied de page `(page, pages) => …`) lève `DataCloneError` et fait échouer toute génération ; les tests
  Node ne le voient pas sans `structuredClone`. Pied de page : `pageFooter` (texte) + `withPageFooter()` côté worker.
- pdfmake 0.3 exporte une instance (méthodes sur le prototype) : la charger via `resolvePdfMake()` (`lib/pdf/pdfmake.ts`).
- Effets de bord déclenchés par une donnée (téléchargement quand un export est prêt) : `useEffect` + garde `useRef`
  (un seul déclenchement même en mode strict), jamais pendant le rendu.
- **`throttle:N,1` sans préfixe** : Laravel partage UN compteur par utilisateur entre toutes ces routes (une route à 10
  par minute peut être bloquée par les appels d'une route à 240). Donner un préfixe : `throttle:10,1,nom` (vérifié par `RateLimitIsolationTest`).

## 8. Décision MongoDB (évaluée le 2026-11-20)

**Non retenu.** Les lectures du CRM sont relationnelles (ticket ↔ client ↔ équipe ↔ historique) et
servies par des index PostgreSQL dédiés (composites, partiels, trigram) en quelques millisecondes.
Ajouter MongoDB créerait une double écriture (cohérence, transactions, sécurité, sauvegardes, exploitation)
sans gain mesuré. Leviers prévus à la place, dans l'ordre et **sur mesure réelle** : cache Redis des
référentiels, vues matérialisées pour les tableaux de bord (phase 2), partitionnement des journaux,
réplique en lecture. À réévaluer seulement si un besoin documentaire ou analytique massif apparaît
(et alors plutôt un entrepôt analytique type ClickHouse qu'une base documentaire).

