# Phase 3 — Campagnes d'appels sortants, questionnaires, PV et référentiel par équipe

> Statut : **proposition à valider** (2026-11-22). Aucune implémentation avant accord (CLAUDE.md §2).
> Point de départ : la campagne « CAMPAGNE RNPS DETRACTOR » menée aujourd'hui sous Microsoft Forms + Excel.

---

## 0. Ce que révèlent les photos (comportements observés)

| # | Observation | Problème aujourd'hui | Réponse proposée dans le CRM |
|---|---|---|---|
| 1 | L'agent **appelle** les abonnés (appel sortant), il ne fait pas que recevoir | Aucun outil : liste et formulaire séparés | Module **Campagnes** avec liste d'appels |
| 2 | L'échange suit un **script** lu mot à mot (« Bonjour Mr/Mme XX… Mon nom est XXX… ») | Variables `XX` / `XXX` remplies de tête | Script à **variables** remplies automatiquement (`{client.nom}`, `{agent.prenom}`…) |
| 3 | Q1 : l'agent **choisit son propre nom** dans une liste figée | Erreur ou fraude possible ; liste à maintenir à la main | Agent = **compte connecté**, jamais déclaratif |
| 4 | Q2 : consentement **Oui / Non / Me rappeler** | « Non » n'arrête pas le formulaire ; « Me rappeler » ne crée aucun rappel | **Logique conditionnelle** : Non → fin d'appel ; Me rappeler → **rappel planifié** |
| 5 | Q3 : langue (Français / Lingala / Swahili) | Perdue après l'appel | **Langue préférée** enregistrée sur la fiche client |
| 6 | Q4-Q5 : nom et numéro **saisis à la main** | Beaucoup de « x » ; un numéro saisi dans la colonne du nom (ligne 30) ; formats variables | Numéro **pré-rempli** depuis la liste, normalisé (+243), **client reconnu** automatiquement |
| 7 | Q6 : raison de non-participation (9 choix) dont « J'ai participé au sondage » | Contredit la cible de la campagne, sans suite | Option marquée « **contact hors cible** » (statistique + exclusion) |
| 8 | Q7 : « Une autre préoccupation ? » Oui / Non | « Oui » ne déclenche rien | « Oui » propose de **créer un ticket** pré-rempli pour ce client |
| 9 | Excel : heure de début / fin, « Email : anonymous », « Name » vide | Identité de l'agent non prouvée ; durée calculée à la main | Durée, agent, horodatage **automatiques et auditables** |
| 10 | Seuls les entretiens **aboutis** apparaissent | Non-réponses, occupés, faux numéros invisibles | Chaque **tentative** tracée avec son issue, relances automatiques |
| 11 | Fichier Excel reçu par e-mail, en « Protected View » | Numéros d'abonnés hors de tout contrôle | Exports **générés par le CRM**, sous permission, journalisés |
| 12 | Logo Vodacom sur le formulaire, nom de fichier « (1-49) » | Le donneur d'ordre et les lots sont implicites | **Commanditaire** et **lots** de la campagne explicites |
| 13 | Réponses très concentrées (« Je n'avais pas reçu / vu le message ») | Analyse manuelle dans Excel | **Répartition des réponses** par question, agent, jour |

---

## 1. User stories

### US-3.1 — Catégories rattachées aux équipes
*En tant qu'administrateur ou superviseur, je veux rattacher chaque catégorie à une ou plusieurs équipes,
et une équipe à plusieurs catégories (hiérarchie catégorie › sous-catégorie conservée).*
- ✅ Relation plusieurs-à-plusieurs, modifiable depuis l'écran Équipes **et** l'écran Catégories.
- ✅ Une sous-catégorie hérite des équipes de sa catégorie, sauf rattachement propre.
- ✅ Effet sur les tickets : **à décider** (voir §3, question 2).
- 🛡️ Hiérarchie des rôles respectée ; suppression refusée si la catégorie a des tickets (désactivation à la place, déjà en place).

### US-3.2 — Questionnaires (concepteur)
*En tant qu'administrateur, superviseur ou qualité, je veux créer et modifier les questions d'une campagne ;
un agent ne peut que les dérouler.*
- ✅ Types : choix unique, choix multiples, oui/non, texte court, texte long, nombre, date, **note NPS 0-10**.
- ✅ Obligatoire / facultatif, texte d'aide, **script** avec variables, ordre par glisser-déposer, aperçu.
- ✅ Conditions : « afficher si… », « terminer l'appel si… », « planifier un rappel si… », « proposer un ticket si… ».
- ✅ **Versions** : publier fige une version ; modifier crée une nouvelle version. Les réponses restent liées à la version posée.
- 🛡️ Permission `campaigns.manage` (pas pour l'agent) ; contenu rendu en texte (pas de HTML), variables en liste blanche.

### US-3.3 — Campagnes
*En tant que superviseur, je veux lancer une campagne : commanditaire, période, questionnaire, équipes et agents affectés.*
- ✅ Machine à états : Brouillon → Active ⇄ En pause → Terminée → Archivée.
- ✅ Règles de relance : nombre de tentatives, délai entre tentatives, plages horaires d'appel.

### US-3.4 — Liste d'appels (import)
*En tant que superviseur, je veux importer la liste des abonnés à appeler (Excel ou CSV).*
- ✅ Import **en file d'attente** (jamais dans la requête) avec rapport d'erreurs ligne par ligne.
- ✅ Numéros normalisés (+243…), doublons fusionnés, **client existant reconnu** par numéro (sinon fiche créée à l'appel).
- 🛡️ Taille et format limités ; formules Excel neutralisées ; aucune donnée personnelle dans l'URL.

### US-3.5 — Poste d'appel de l'agent
*En tant qu'agent, je veux enchaîner les appels sans rien chercher.*
- ✅ Bouton « **Appel suivant** » : attribution atomique du prochain contact (`FOR UPDATE SKIP LOCKED`), jamais deux agents sur le même numéro ⚡.
- ✅ Fiche client et historique des plaintes visibles pendant l'appel ; script avec variables remplies.
- ✅ Issue de l'appel : abouti, refus, rappel demandé (date/heure), pas de réponse, occupé, faux numéro, messagerie.
- ✅ Rappels planifiés réattribués à l'agent à l'heure prévue ; relances automatiques selon les règles.
- ✅ « Créer un ticket » depuis l'appel, client et contexte pré-remplis.
- ✅ Brouillon local de l'entretien (coupure, fermeture d'onglet), comme pour les tickets.

### US-3.6 — PV d'un échange (PDF)
*En tant qu'agent ou superviseur, je veux le procès-verbal d'un appel en PDF.*
- ✅ En-tête aux couleurs du commanditaire, campagne, agent, date, durée, client, questions et réponses, issue, ticket lié.
- ✅ Généré **en file d'attente**, téléchargé via un lien signé à durée courte, journalisé.
- ✅ Même mécanisme pour le PV d'un **ticket** (échanges et notes) : **à décider** (voir §3, question 4).

### US-3.7 — Exports Excel et PDF
*En tant que superviseur ou qualité, je veux exporter les résultats d'une campagne.*
- ✅ Excel au format du fichier actuel : ID, début, fin, **durée**, agent, client, numéro, langue, une colonne par question, issue.
- ✅ PDF : rapport de synthèse (répartition des réponses) et/ou recueil des PV d'une sélection.
- ✅ Filtres : période, agent, issue, réponse à une question.
- 🛡️ Permission `campaigns.export`, journal d'audit, fichiers supprimés après expiration.

### US-3.8 — Pilotage de campagne
- ✅ Avancement (appelés / restants / injoignables), issues, répartition des réponses, productivité par agent
  (intégrée à l'écran Activité existant).

---

## 2. Architecture proposée (à valider)

- Nouveau contexte métier **Campagnes**, séparé des tickets mais relié (client, ticket créé depuis un appel).
  Tables : `campaigns`, `questionnaires`, `questionnaire_versions` (questions en `jsonb` figé), `campaign_contacts`,
  `call_attempts`, `call_answers` (une ligne par réponse : agrégations SQL indexées).
- Machines à états (pattern **State**) : campagne, contact (à appeler → en cours → abouti / à rappeler / épuisé).
- **Aucun traitement lourd dans la requête** : import, PDF, Excel, rapports dans des jobs (file `low`), notifications après commit.
- Front : concepteur de questionnaire, poste d'appel (raccourcis clavier), pilotage ; filtres dans l'URL, états chargement / vide / erreur.

---

## 3. Décisions (2026-11-22)

1. **PDF généré côté JavaScript**, dans le navigateur, au sein d'un **Web Worker** :
   - zéro charge serveur, et l'interface ne se fige pas, même pour un recueil de plusieurs PV ;
   - bibliothèque pressentie : `@react-pdf/renderer` (mise en page en composants React) ;
   - l'API fournit des données déjà filtrées par permission ;
   - chaque génération est **journalisée** par un appel à l'API (le serveur ne voit pas le fichier) ;
   - CSP : ajouter `worker-src 'self' blob:`.
   - Les exports **Excel** restent côté API (OpenSpout, en file d'attente), comme aujourd'hui.
2. **Catégories ↔ équipes : choix filtré seulement**. L'agent ne voit que les catégories de son équipe. Le ticket reste
   dans l'équipe de l'agent qui le crée, sans routage automatique. Superviseurs et administrateurs voient tout.
3. **Redis activé, avec repli** : cache, sessions, limites de débit et files d'attente. Sans `REDIS_*`, les pilotes base
   de données actuels restent actifs. PostgreSQL reste la seule source de vérité.
4. **PV : appels et tickets**. Le PV d'un ticket exclut les notes internes par défaut.

## 4. Ordre de réalisation proposé

1. US-3.1 (catégories ↔ équipes) et activation de Redis, deux livraisons courtes et indépendantes.
2. US-3.2 et US-3.3 (questionnaires versionnés, campagnes).
3. US-3.4 et US-3.5 (import de liste, poste d'appel, reconnaissance du client, rappels).
4. US-3.6 et US-3.7 (PV PDF côté navigateur, exports Excel).
5. US-3.8 (pilotage), puis rapport de fin de phase 3.

---

## 5. Avancement

### Étape 1 — livrée le 2026-11-22 (non commitée)

**US-3.1 Catégories ↔ équipes**
- Table `team_ticket_category` (clé primaire (équipe, catégorie), index inverse, cascade).
- `CategoryAvailability` : règle unique pour l'affichage et la validation (rattachement propre → parent → toutes).
- `GET /v1/ticket-categories` : arbre filtré pour l'agent (`selectable`, `teams`), complet pour qui oriente.
- `PUT /v1/admin/ticket-categories/{id}/teams` et `PUT /v1/admin/teams/{id}/categories` (audit des ajouts / retraits, verrou).
- 🛡️ Création et modification de ticket refusées (422) si la catégorie n'est pas proposée à l'équipe.
- Écrans : portée affichée sur chaque catégorie (« Support », « Hérite : … », « Toutes les équipes »),
  boîte « Équipes… » ; bouton « Catégories » sur chaque équipe ; formulaire de ticket filtré, sous-catégorie
  obligatoire quand la catégorie n'est qu'un regroupement.

**Redis avec repli + correctif des files d'attente**
- Correctif : `retry_after` (90 s) était inférieur au délai des workers (120 s) et à celui de l'export (900 s) —
  un export long était repris par un second worker et marqué en échec. Désormais 150 s pour les files standard,
  et une **connexion longue** dédiée (`database-long` / `redis-long`, file `long`, 960 s) pour les exports.
- Redis : `block_for` (pas de sondage en boucle) ; contrôle de production : mot de passe Redis obligatoire et
  extension phpredis présente dès qu'un service l'utilise. Sans Redis configuré, rien ne change.
- `composer dev` lance aussi le worker de la connexion longue.

Tests : 709 Pest, 230 Vitest ; Larastan niveau 8, Pint, TypeScript, ESLint, Prettier propres.

### Étape 2 — livrée le 2026-11-22 (non commitée)

**US-3.2 Questionnaires versionnés**
- `QuestionnaireDefinition` (objet valeur) : 7 types de réponse (choix unique ou multiple, texte court ou long, nombre, date,
  note 0-10 ; « Oui / Non » = choix unique pré-rempli), actions sur réponse (terminer l'appel, rappel, proposer un
  ticket, hors cible), conditions « afficher si » sur une question à choix précédente, variables de script en liste
  blanche (`{client.nom}`, `{agent.prenom}`, `{commanditaire}`, `{campagne.periode}`…).
- Tables `questionnaires` / `questionnaire_versions` : un seul brouillon (index partiel), versions publiées **figées par
  déclencheur** PostgreSQL ; verrou optimiste du brouillon (`lock_version` → 412).
- API `/v1/questionnaires` : créer (brouillon v1 avec la question de consentement), enregistrer, publier, nouvelle
  version, abandonner le brouillon, lire une version. Réservé à `campaigns.manage`.
- Concepteur : accroche et conclusion avec insertion de variables, questions réordonnables, choix et effets, conditions,
  aperçu interactif « vu par l'agent », Ctrl+S, erreurs 422 placées sous chaque question, garde contre la perte de saisie.
  La clé d'une question (future colonne d'export) suit son libellé tant qu'elle n'a jamais été publiée.

**US-3.3 Campagnes**
- `CampaignLifecycle` : Brouillon → Active ⇄ En pause → Terminée → Archivée ; lancement refusé sans questionnaire publié
  ni équipe (409 avec `missing`) ; compare-and-set sur `version` (412).
- Questionnaire figé dès le lancement ; brouillon seul supprimable ; contraintes CHECK (statut, dates, plage, relances).
- Visibilité : `campaigns.manage` voit tout ; l'agent ne voit que les campagnes lancées de son équipe (404 sinon).
- Écrans : liste filtrée par statut (URL), formulaire typé (react-hook-form + zod), fiche avec actions renvoyées par l'API.

**Permissions** : `campaigns.view`, `campaigns.manage`, `campaigns.call`, `campaigns.export`. Agent : voir + appeler ;
superviseur : tout ; qualité : voir, concevoir, exporter (sans appeler) ; administrateurs : tout.

Tests : 751 Pest (2 420 assertions), 249 Vitest ; Larastan niveau 8, Pint, TypeScript, ESLint, Prettier propres.

### Concepteur rapide — livré le 2026-11-23 (non commité)
- **Modèles en un clic** issus de la campagne RNPS : consentement (Non → fin, Me rappeler → rappel), langue,
  nom du client, raison de non-participation (« J'ai participé » → hors cible), autre préoccupation (Oui → ticket,
  précision conditionnelle), note 0-10, commentaire.
- **Ajout express** : taper la question puis Entrée ; types courants en un clic (Oui / Non, Choix, Texte, Note).
- **Choix au clavier** (Entrée = choix suivant, Retour arrière sur un choix vide = suppression) et **collage d'une liste**
  (Forms, Excel, Word : puces et numéros retirés, effets conservés).
- **Cartes repliées** (une ligne : libellé + résumé), une seule question ouverte, **duplication**.
- **Enregistrement automatique** 1,2 s après la dernière frappe (Ctrl+S pour forcer), sans jamais écraser la saisie en
  cours ; état visible (« Enregistré à 14:32 », « À corriger »…).

### Étape 3 — livrée le 2026-11-23 (non commitée)

**US-3.4 Liste d'appels**
- Import CSV (« ; », « , » ou tabulation) ou Excel .xlsx, 5 Mo / 20 000 lignes, **en file d'attente** (connexion
  longue) ; en-tête détecté (« Téléphone », « Numéro », « Nom »…) ou première colonne ; numéros normalisés (+243) ;
  doublons comptés (fichier et base, `ON CONFLICT DO NOTHING`) ; lignes invalides listées avec leur numéro ; clients
  existants **reconnus** en une requête ; fichier source supprimé après traitement.
- Ajout manuel d'un numéro ; avancement par statut (barre SVG, compatible CSP) et appels du jour.

**US-3.5 Poste d'appel**
- « Appel suivant » : `FOR UPDATE SKIP LOCKED` (jamais deux agents sur le même numéro ⚡), bail de 30 min libéré d'office,
  reprise de l'appel en cours, rappels échus de l'agent en priorité (rendus à l'équipe après 2 h de retard).
- Contrôles : campagne active, dates et plage horaire (fuseau de l'entreprise), agent d'une équipe affectée (404 sinon).
- Écran : numéro (lien `tel:`, copie), chronomètre, client reconnu et ses dernières plaintes, création de fiche et de
  ticket sans quitter l'appel, script aux variables remplies, questions (touches 1 à 9), **issue proposée** selon les
  réponses, rappel daté, notes, « rendre sans appeler », **enchaînement automatique**, brouillon local.
- Fin d'appel : réponses validées contre la version figée (`AnswerValidator`), tentative et réponses en **ajout seul**,
  devenir du contact par `ContactLifecycle` (relance, épuisement, rappel, statuts finaux).

Tests : 797 Pest (2 546 assertions), 269 Vitest ; Larastan niveau 8, Pint, TypeScript, ESLint, Prettier propres.

### Étapes 4 et 5 — livrées le 2026-11-23 (non commitées)

**US-3.6 PV d'un échange (PDF)**
- PDF généré **dans le navigateur**, dans un Web Worker (pdfmake 0.3.14, polices Roboto embarquées) : l'interface ne
  se fige pas, le serveur ne rend rien. `web/src/features/pv/documents.ts` (documents purs, testés avec un vrai rendu),
  `web/src/lib/pdf/{pdf.worker,render}.ts` (un seul worker, demandes appariées par identifiant).
- PV d'un appel : bouton par ligne dans les résultats et action « PV (PDF) » dans la notification de fin d'appel.
- PV d'un ticket : bouton sur la fiche ; **notes internes exclues** ; en-tête aux couleurs de l'entreprise (paramétrable).
- Chaque génération est **journalisée** (`POST …/pv`, audit) avant le rendu ; accès : gestionnaire de campagne ou
  agent auteur de l'appel (404 sinon 🛡️).

**US-3.7 Exports**
- Excel des résultats en file (connexion longue) : une colonne par question, cellules neutralisées contre l'injection
  de formules 🛡️, filtres identiques à l'écran ; propriétaire seul (404 sinon), lien valable 24 h, purge horaire.
- Recueil PDF des appels filtrés (200 au plus par document).

**US-3.8 Pilotage**
- Section « Résultats » de la campagne : filtres dans l'URL (`du`, `au`, `agent`, `issue`, validés par zod),
  indicateurs (appels, aboutis, refus, non joints), répartition des réponses par question (choix, moyenne des notes),
  tableau par agent (appels, taux d'aboutissement, durée moyenne), liste des appels paginée par curseur.
- Agrégations en SQL (`App\Queries\Campaigns\CampaignReport`), `jsonb_array_elements_text` protégé par `CASE`.

Tests : 809 Pest (2 612 assertions), 278 Vitest ; Larastan niveau 8, Pint, TypeScript, ESLint, Prettier propres.

### US-3.9 Langue préférée — livrée le 2026-11-24 (non commitée)

- Question à choix unique **liée** à la fiche client (`profile_field: preferred_language`, valeur par choix
  `profile_value`) ; liste blanche `ProfileField` ; une seule question par champ ; « Autre » n'enregistre rien.
- Langues = paramètre `customer_languages` (Français / Lingala / Swahili par défaut), éditable dans les
  paramètres, servi par `/v1/branding`.
- Fiche client : champ « Langue préférée » (`CHECK` en base) ; poste d'appel : langue affichée et variable
  `{client.langue}` ; fin d'appel : écriture dans la transaction de l'appel, auditée, dernier appel l'emporte.

Tests : 838 Pest (2 691 assertions), 290 Vitest ; Larastan niveau 8, Pint, TypeScript, ESLint, Prettier propres.

### US-3.10 Statistiques des campagnes et des agents — livrée le 2026-12-01 (non commitée)

En tant que superviseur, je veux comparer les campagnes et les agents sur une période ; en tant qu'agent,
je veux suivre mes propres appels.

- Page `/campagnes/statistiques` : période (7 jours par défaut), campagne, équipe, agent — dans l'URL.
- Vue d'ensemble (appels, joints, aboutis, refus, non joints, durée), jour par jour, issues ; tableaux triables
  **par campagne** (avec avancement de la liste) et **par agent** ; un clic croise les deux ;
  liste « Agent » et **recherche** (agent, équipe, campagne ; sans accent ni casse, jamais dans l'URL).
- Page Activité : les appels de campagne de l'agent consulté, sur la même période.
- 🛡️ Agent : ses appels seulement (filtre imposé par l'API), sans avancement des listes ; filtres en liste blanche.
- ⚡ Nombre de requêtes constant ; totaux, lignes, issues et jours concordent (testé).

### US-3.11 Export des statistiques (Excel et PDF) — livrée le 2026-12-01 (non commitée)

En tant que superviseur, j'exporte les statistiques des campagnes et des agents ; en tant qu'agent, les miennes.

- Bouton « Exporter » de la page Statistiques d'appels : **Excel** (synthèse, par campagne, par agent, jour par jour ;
  vraies valeurs numériques, taux et durées) et **PDF** A4 portrait généré dans le navigateur. Filtres de la page
  repris et affichés dans le document (la recherche, qui ne fait que masquer des lignes, n'est pas reprise).
- 🛡️ Pilotage : `campaigns.export` ; agent : ses seuls chiffres, sans feuille par agent ; noms hors périmètre jamais
  révélés ; formules neutralisées ; chaque export audité (`campaign.statistics-exported`) ; 10 par minute.

### US-3.12 Numéro appelé ajouté aux clients — livrée le 2026-12-01 (non commitée)

En tant qu'agent, je veux retrouver dans les clients tout numéro appelé en campagne, pour le rappeler ou ouvrir un ticket.

- À la fin de l'appel (sauf faux numéro), un job en file crée la fiche **après commit** : l'agent n'attend jamais.
- Sans nom connu : **nom provisoire** (`customers.name_pending`), jamais lu au téléphone ni présenté comme identité ;
  le vrai nom (poste d'appel ou fiche) le remplace. Étiquette « Nom à compléter » dans la liste des clients.
- ⚡ Idempotent, index unique sur le numéro, rejouable ; un job en retard n'écrase pas une langue plus récente.

### US-3.13 PV Excel individuel — livrée le 2026-12-01 (non commitée)

- Un appel (historique) ou un ticket (menu PV) : Excel en plus du PDF, mêmes droits, même contenu, audité.
- 🛡️ Formules neutralisées, notes internes exclues du PV de ticket, 404 hors périmètre.

### US-3.14 Tous les PV en un Excel, historique paginé — livrée le 2026-12-01 (non commitée)

- Bouton « Tous les PV (Excel) » sur l'historique des appels, à la disposition du fichier de référence (« CAMPAGNE RNPS
  DETRACTOR(1-49).xlsx ») : ID, heures, agent, client, numéro, **une colonne par question** ; en-tête bleu filtrable et
  figé, lignes alternées ; plus durée, issue, rappel, ticket, notes. Colonnes Email, Name et Last modified (vides ou
  « anonymous » dans l'original) omises. Nom : « Campagne (1-N).xlsx ».
- Pilotage : `campaigns.export` ; **agent : tous ses appels** (filtre imposé) — remplace « jamais pour l'agent ».
- Historique : 10, 20 ou 50 appels par page, total, Précédent / Suivant (curseurs côté API).

Page Clients : la carte « Identifier un appelant » est retirée (elle reste dans Nouveau ticket).

**Phase 3 terminée** — rapport : `docs/rapport-phase-3.md`. Reste : vérification visuelle connectée.
