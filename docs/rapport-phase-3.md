# Rapport de fin de phase 3 — Campagnes d'appels sortants, questionnaires, PV et pilotage

> Périmètre : US-3.1 à US-3.9 (`docs/phase-3-user-stories.md`).
> Branche `feat/phase-1-tickets` : étapes 1-2 commitées (57cd088, 184468f), étapes 3 à 5, concepteur rapide
> et US-3.9 **non commités** à la date du rapport.
> Contrôles au 2026-11-24 : **845 tests Pest** (PostgreSQL 17, 2 719 assertions), **295 tests Vitest**,
> Larastan niveau 8 sans erreur, Pint, TypeScript strict, ESLint et Prettier propres,
> `composer audit` et `npm audit` sans vulnérabilité.
> Vérification visuelle connectée : **à faire** (connexion dans le navigateur intégré).

---

## 1. Fonctionnalités livrées

| US | Livré |
|---|---|
| 3.1 Catégories par équipe | Choix filtré par l'équipe (`CategoryAvailability`), même règle à l'écran et à la validation |
| 3.2 Questionnaires | Brouillon + versions publiées **figées** (déclencheur), logique conditionnelle, effets (fin d'appel, rappel, ticket, hors cible), variables de script en liste blanche ; **concepteur rapide** (modèles en un clic, ajout express, liste collée, clavier, enregistrement automatique) |
| 3.3 Campagnes | Machine à états (brouillon → active ⇄ en pause → terminée/archivée), plage horaire, relances, équipes |
| 3.4 Liste d'appels | Import CSV/Excel en file (20 000 lignes), normalisation +243, doublons, clients reconnus |
| 3.5 Poste d'appel | « Appel suivant » sans doublon entre agents, script rempli, issue proposée, rappel, ticket sans quitter l'appel, brouillon local, enchaînement |
| 3.6 PV (PDF) | Généré **dans le navigateur** (Web Worker, pdfmake) : appel, recueil d'appels, ticket (notes internes exclues) ; génération journalisée |
| 3.7 Exports | Excel des résultats en file (une colonne par question, anti-injection de formules), lien 24 h, purge horaire |
| 3.8 Pilotage | Indicateurs, répartition des réponses par question, productivité par agent, appels filtrés (URL) |
| 3.9 Langue préférée | Question liée à la fiche client ; liste des langues = paramètre de l'entreprise ; langue affichée au poste d'appel et variable `{client.langue}` |

### US-3.9 en détail

- **Paramètre** `customer_languages` (Français / Lingala / Swahili par défaut), modifiable dans
  Administration → Paramètres, servi avec la marque (`/v1/branding`, public, non sensible).
- **Fiche client** : `customers.preferred_language` (code ISO 639, `CHECK` en base), modifiable sur la fiche.
- **Concepteur** : case « Enregistrer la réponse sur la fiche client » sur une question à choix unique ;
  à la liaison, les choix « Français », « Lingala »… reçoivent leur code automatiquement ; « Autre »
  n'enregistre rien. Le modèle « Langue » arrive déjà lié.
- **Fin d'appel** : si le client est reconnu, la langue répondue est écrite dans la transaction de l'appel
  (dernier appel l'emporte), auditée (`customer.language-recorded`, avec l'appel pour source) ; rien n'est
  écrit si la valeur ne change pas, sans client reconnu, sans réponse, ou pour un appel non abouti.

---

## 2. Design patterns

| Pattern | Rôle | Fichiers |
|---|---|---|
| **State** | Cycle de vie des campagnes et des contacts : transitions et gardes centralisées | `api/app/Domain/Campaign/{CampaignLifecycle,CampaignTransition,ContactLifecycle,ContactNextStep}.php` ; front : `web/src/features/campaigns/model.ts` |
| **Value Object** | Définition de questionnaire immuable, validée à la construction ; langues de l'entreprise | `api/app/Domain/Campaign/QuestionnaireDefinition.php`, `api/app/Domain/Customer/CustomerLanguages.php` |
| **Strategy** (par enum) | Effets d'un choix, issues d'appel, champs liables de la fiche (règle de valeur par cas) | `OptionAction.php`, `CallOutcome.php`, `ProfileField.php` |
| **Template Method** | Règles communes création/modification de fiche client (`presence()`) | `api/app/Http/Requests/Customers/CustomerRequest.php` |
| **Query Object** | Requêtes de résultats et d'agrégats isolées des contrôleurs | `api/app/Queries/Campaigns/{CampaignCallsQuery,CampaignReport}.php` |
| **Decorator** | Paramètres en cache (`CachedSettingsRepository`) : la nouvelle liste de langues en profite sans code | `api/app/Contracts/SettingsRepository.php` |
| **Command** (jobs) | Import et export longs hors du cycle requête/réponse | `ImportCampaignContacts`, `GenerateCampaignExport` |
| **Factory Method** | Fabrique de règles de validation (paramètre langues) | `CustomerLanguages::settingRule()` |
| **Context (Provider)** | Marque et langues disponibles partout côté front, sans les faire descendre | `web/src/components/brand/branding-context.tsx` |

## 3. Principes SOLID

- **SRP** : `CallDesk` orchestre l'appel ; la validation des réponses (`AnswerValidator`), le devenir du
  contact (`ContactLifecycle`) et la liaison à la fiche (`QuestionnaireDefinition::profileValues`) sont à part.
- **OCP** : ajouter un champ liable = un cas de `ProfileField` ; le `match` exhaustif du contrôle de
  brouillon oblige à déclarer sa liste de référence (Larastan le vérifie). Ajouter un paramètre = un cas de `Setting`.
- **LSP** : `StoreCustomerRequest` / `UpdateCustomerRequest` substituables (même `toData()`).
- **ISP** : `SettingsRepository` n'expose que `all/get/put` ; le front ne consomme que `useCustomerLanguages()`.
- **DIP** : services injectés (`AuditLogger`, `SettingsRepository`, `CustomerPhoneBook`) via le conteneur.

## 4. Concurrence et sécurité (garanties testées)

- ⚡ Deux agents ne reçoivent jamais le même numéro (`FOR UPDATE SKIP LOCKED`).
- ⚡ Fin d'appel : verrou de la seule ligne contact, puis de la seule ligne client, transaction courte.
- ⚡ Modifier un autre champ de la fiche ne réinitialise jamais la langue (mise à jour partielle).
- ⚡ Brouillon de questionnaire en verrouillage optimiste (412).
- 🛡️ Liste blanche des champs de fiche alimentables (un questionnaire ne peut pas écrire le nom ou l'e-mail).
- 🛡️ Langue hors liste refusée (422) à la fiche comme au questionnaire ; code mal formé refusé par la base.
- 🛡️ PV, appels, exports : 404 hors périmètre ; exports réservés à leur auteur ; formules Excel neutralisées.
- 🛡️ Paramètre langues : codes et libellés validés, doublons refusés, champs supplémentaires ignorés.

## 5. Écarts, dettes et points ouverts

- **Écart à la proposition US-3.9** : la fiche client n'a pas de colonne `version` (pas de 412 sur
  la fiche). La garantie retenue est la mise à jour **partielle** sous verrou de ligne : aucune perte
  d'écriture, mais pas de détection d'édition concurrente sur un même champ. Ajouter le verrouillage
  optimiste à la fiche client est possible (migration + `If-Match`) : décision à prendre.
- Le PV d'un appel n'affiche pas la langue (le script y est rendu sans `{client.langue}`, valeur de repli vide).
- Avertissements Scramble préexistants (vues sauvegardées, catégories, tickets) : sans effet sur les types.
- Vérification visuelle connectée de toute la phase 3 : à faire.

## 6. Correctif — accès au formulaire de campagne (2026-11-24, après essai)

**Constat** : sur une campagne active, un gestionnaire hors des équipes d'appel ne voyait aucun moyen
d'interagir avec le formulaire (bouton « Passer les appels » masqué sans explication), et une campagne
dont la date de début est future refusait les appels sans que la fiche le dise.

**Correctif** :
- API : `calling` sur la campagne — `access` (`not_in_team`, `no_permission`, `not_active`, null),
  `window` (`open`, `not_started`, `outside_hours`, `ended`) et `opens_at` (prochaine ouverture).
  Règle unique `App\Domain\Campaign\CallWindow`, partagée avec le refus de « Appel suivant » (409).
- Front : message clair sur la fiche (pourquoi, et quand les appels ouvrent) ; bouton
  **« Tester le formulaire »** (gestionnaires) : la version figée de la campagne dans l'aperçu agent
  interactif, sans rien enregistrer ; indicateurs sans « — des appels » quand aucun appel n'est passé.
- Règle conservée : seuls les membres des équipes affectées passent les appels (productivité et
  audit fiables). Pour appeler soi-même, il faut être rattaché à l'une de ces équipes.

## 7. Configuration

Aucune nouvelle variable d'environnement. Migration à appliquer : `2026_11_24_090000_add_preferred_language_to_customers`
(déjà appliquée en développement). Workers nécessaires pour les imports/exports : `high,default` et `database-long` (file `long`).
