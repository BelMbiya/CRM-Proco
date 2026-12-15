# Campagnes — Bases d'appel par agent (user stories, à valider)

> Statut : **validé (« Oui, avec le retrait ») et livré** sur `feat/phase-1-tickets` — voir « Réalisation » en fin de document.

## 0. Décisions prises (13/12/2026)

| Question | Décision |
|---|---|
| Base épuisée | **Stricte** : l'agent n'appelle jamais hors de sa base. Message « Votre base est terminée ». |
| Numéros non attribués | **Personne ne les appelle** tant qu'ils ne sont pas attribués. |
| Attribution | **Répartition automatique** + **import Excel attribué** + **ajout depuis les clients du CRM**. |
| Numéro composé / rappel | **Reste dans la base de l'agent** ; le délai de grâce de 2 h (rappel rendu à l'équipe) disparaît. |

**Aujourd'hui** : une file commune par campagne ; « Appel suivant » et l'enchaînement automatique
servent le prochain numéro libre à n'importe quel agent (`CallDesk::next`, `FOR UPDATE SKIP LOCKED`).
**Demain** : chaque numéro appartient à au plus un agent (`campaign_contacts.assigned_to`) ; l'appel
suivant, manuel ou automatique, ne puise que dans la base de l'agent.

## US-B1 — Un agent n'appelle que sa base

*En tant qu'agent de campagne, je veux recevoir uniquement les numéros de ma base, pour savoir de quoi
je suis responsable.*

Critères d'acceptation :
1. « Appel suivant » et l'appel automatique servent, dans l'ordre : mes rappels échus, puis mes numéros
   à appeler. Jamais un numéro non attribué, jamais celui d'un collègue.
2. Ma base épuisée → aucun numéro, message « Votre base est terminée : voyez votre superviseur. »
   L'appel automatique s'arrête proprement (pas de boucle).
3. Le poste d'appel affiche ma base : *à appeler*, *rappels*, *terminés* (compteurs fournis par l'API).
4. Un appel abandonné (bail de 30 min expiré) revient dans **ma** base, pas dans une file commune.
5. Un numéro que je compose moi-même entre dans ma base. S'il est dans la base d'un collègue : refus
   409 « Ce numéro est suivi par un autre agent. » (sans nommer le collègue).
6. Mes rappels restent les miens, quel que soit le retard.

```gherkin
Scénario : base stricte
  Étant donné la campagne « Satisfaction » où Awa a 2 numéros et Fatou 3
  Et 50 numéros non attribués
  Quand Awa a traité ses 2 numéros et demande l'appel suivant
  Alors elle ne reçoit aucun numéro
  Et le poste affiche « Votre base est terminée »
```

## US-B2 — Répartir les numéros entre les agents

*En tant que superviseur ou qualité, je veux répartir les numéros non attribués entre des agents choisis.*

1. Pilotage de la campagne : « 340 numéros non attribués » + bouton **Répartir**.
2. Je coche les agents (seuls ceux des équipes de la campagne, avec le droit d'appeler) ;
   option **Équilibrer** : les agents ayant le moins de numéros restants en reçoivent davantage,
   pour que tous finissent avec la même charge. Sinon : parts égales.
3. Aperçu avant validation (« Awa +114, Fatou +113, Jean +113 »), puis confirmation.
4. Tableau par agent : base totale, restants, rappels, terminés, progression.
5. Action **Retirer la base restante d'un agent** (absence, départ) : ses numéros non terminés
   redeviennent non attribués, puis se répartissent. Un appel en cours n'est pas interrompu.
   *(Ajout proposé : sans lui, la base d'un agent absent serait bloquée — à confirmer.)*
6. Chaque répartition ou retrait est inscrit au journal d'audit.

## US-B3 — Importer une base Excel déjà constituée

*En tant que superviseur ou qualité, je veux importer une liste (Excel/CSV) et l'attribuer à l'import.*

1. À l'import (existant, US-3.4) : **Attribuer à** un agent / **Répartir entre** des agents /
   **Ne pas attribuer**.
2. Colonne facultative **Agent** dans le fichier (identifiant `prenom.nom` ou e-mail) : prioritaire
   sur le choix de l'écran. Agent inconnu ou hors campagne → ligne importée non attribuée et signalée
   dans le rapport (n° de ligne + motif).
3. Numéro déjà présent dans la campagne : non dupliqué, non déplacé ; compté « déjà présent ».
4. Le rapport d'import indique combien de numéros ont été attribués à chaque agent.

## US-B4 — Ajouter des clients du CRM à une campagne

*En tant que superviseur ou qualité, je veux ajouter à la campagne des clients déjà connus du CRM.*

1. Filtres en liste blanche : langue préférée, clients avec un ticket (ouvert / dans une catégorie /
   sur une période), date de création. Aperçu du nombre de numéros avant ajout.
2. Ajout en tâche de fond (`INSERT … SELECT … ON CONFLICT DO NOTHING`) : aucun doublon, quelle que soit
   la taille ; mêmes options d'attribution que l'import (US-B3).
3. Les numéros ajoutés sont reliés à la fiche client (le poste affiche déjà l'historique).

## US-B5 — Appeler hors de sa base (client du CRM ou numéro composé) — réalisé le 14/12/2026

*En tant qu'agent, je veux appeler directement un client existant ou composer un numéro sur place,
sans attendre qu'il soit dans ma base.*

Décision (14/12/2026) : **appel permis, base inchangée**.

1. Au poste d'appel, « Appeler un client du CRM » : recherche par nom ou e-mail (après une pause de
   frappe, 6 résultats), un bouton par numéro de la fiche, le numéro principal en premier. Un numéro
   tapé dans ce champ n'est jamais envoyé en recherche (il serait dans l'URL) : il passe par « Numéro ».
2. Numéro libre (dans aucune base) : il rejoint la base de l'agent qui l'appelle (comportement existant).
3. Numéro de la base d'un collègue : l'appel est permis, le questionnaire se remplit normalement ; le
   numéro **reste dans la base du collègue** (rappels et suite du suivi chez lui). La tentative est au
   nom de l'agent qui appelle ; l'audit `campaign.contact-dialed` porte `outside_base: true`.
4. Refus (409 `contact-in-progress`) si le collègue est **en ligne** avec ce numéro (réservation en
   cours) : jamais deux agents sur le même client. Numéro clos → 409 `contact-closed` (inchangé).
5. Le collègue n'est jamais nommé dans la réponse.

**Exemple** : Awa cherche « Tshala », clique sur 082 233 4455. Le numéro est dans la base de Fatou,
qui n'est pas en ligne avec lui : Awa mène l'entretien ; Fatou garde le numéro dans sa base. Si Fatou
était en train de l'appeler, Awa verrait « Numéro en cours de traitement ».

## Garanties techniques

| | Garantie | Test |
|---|---|---|
| ⚡ | Deux répartitions simultanées n'attribuent jamais un numéro deux fois : un seul `UPDATE … WHERE assigned_to IS NULL` | concurrent |
| ⚡ | Deux postes du même agent ne reçoivent pas le même numéro (verrou de ligne existant conservé) | concurrent |
| ⚡ | Retirer une base pendant un appel : l'appel en cours se conclut, le numéro revient ensuite non attribué | concurrent |
| 🛡️ | Un agent ne peut ni répartir ni retirer (403), ni conclure un numéro hors de sa base (409) | attaque |
| 🛡️ | Attribuer à un utilisateur hors des équipes de la campagne → 422 ; campagne d'un autre périmètre → 404 | attaque |
| 🛡️ | `assigned_to` jamais modifiable par les routes de l'agent (mass assignment) | attaque |
| ⚙️ | Index `(campaign_id, assigned_to, status)` : l'appel suivant reste une lecture indexée | EXPLAIN |

**Migration des campagnes en cours** : les numéros existants restent non attribués ; une campagne active
sans aucune base attribuée affiche un bandeau « Répartissez les numéros pour que les agents puissent appeler ».

## Hors périmètre (pour plus tard, si besoin)

- Sélection manuelle numéro par numéro, transfert direct d'agent à agent (le retrait + répartition le couvre).
- Composeur téléphonique réel (l'« appel automatique » reste l'enchaînement des fiches côté CRM).

## Réalisation

**Écarts assumés par rapport à la proposition**

- US-B4 : l'ajout de clients procède par lots de 500 (`lazy` + `insertOrIgnore`, contrainte d'unicité
  `(campaign_id, phone)` comme rempart) plutôt qu'un unique `INSERT … SELECT` : même garantie « aucun
  doublon », mémoire bornée, et le rapport compte les créations lot par lot.
- L'aperçu des clients a sa propre route (`POST …/customer-imports/preview`, 200) : une route à double
  réponse 200/202 produisait un contrat OpenAPI faux côté front.
- Une catégorie de ticket racine couvre aussi ses sous-catégories (défaut repéré pendant l'écran, test ajouté).

**API** (`/v1/campaigns/{campaign}/…`)

| Route | Rôle |
|---|---|
| `GET assignments` | Non attribués + base de chaque agent (total, à appeler, rappels, terminés, éligible) |
| `POST assignments` | Répartir (`equal` / `balance`), `dry_run` = aperçu sans effet |
| `DELETE assignments/{agent}` | Retirer la base restante (numéros non terminés → non attribués) |
| `POST contact-imports` | Import fichier + `assignment_mode` (`none` / `agent` / `distribute`) ; colonne « Agent » prioritaire |
| `POST customer-imports/preview` · `POST customer-imports` | Clients du CRM : nombre de numéros, puis ajout en file d'attente |
| `GET calls/base` | Compteurs de MA base (poste d'appel) ; `calls/next` renvoie `no_base` / `base_finished` / `nothing_due` |

**Front** : compteurs « Ma base » et messages dédiés sur le poste d'appel ; carte « Bases des agents » du
pilotage (bandeau « Personne ne peut appeler », avancement par agent, répartition avec aperçu obligatoire,
retrait confirmé) ; dialogue « Ajouter des numéros » (fichier ou clients du CRM, avec attribution).

**Design patterns**

| Pattern | Rôle | Fichiers |
|---|---|---|
| Strategy (fonctions pures) | Calcul des parts : `equal` (reste aux premiers) ou `balance` (remplissage par niveaux) | `api/app/Domain/Campaign/AssignmentPlan.php` |
| Facade / Service | Un point d'entrée pour éligibilité, répartition, retrait, compteurs | `api/app/Services/Campaigns/AgentBaseManager.php` |
| Template Method (léger) | `ContactListImporter::run()` : même déroulé (insertion → attribution → rapport) pour les deux sources | `api/app/Services/Campaigns/ContactListImporter.php`, `CustomerSelection.php` |
| Specification | Règle d'éligibilité réutilisée par la validation et le service | `api/app/Rules/EligibleCampaignAgent.php` |

**SOLID** — SRP : calcul (`AssignmentPlan`), persistance (`AgentBaseManager`), sélection clients
(`CustomerSelection`) et validation (Form Requests + trait `ValidatesAssignment`) séparés. OCP : un nouveau
mode de répartition = une méthode de `AssignmentPlan`, sans toucher à l'`UPDATE`. DIP : contrôleurs et
importeur reçoivent les services par injection. Front : règles d'affichage pures dans `bases.ts`, testées
sans interface.

**Garanties testées**

| | Garantie | Test |
|---|---|---|
| ⚡ | Répartitions simultanées : verrou consultatif par campagne + `UPDATE … WHERE assigned_to IS NULL` → jamais deux attributions | `AgentBaseTest` |
| ⚡ | Chaque agent puise dans sa base, `FOR UPDATE SKIP LOCKED` conservé | `CallDeskTest` |
| ⚡ | Numéro composé à la main par un collègue : il entre dans SA base ; tant qu'il est en ligne, refusé aux autres (409 `contact-in-progress`) | `DialAndHistoryTest` |
| ⚡🛡️ | Appel hors base (US-B5) : base du collègue inchangée, réservation à l'appelant, audit `outside_base`, tentative au nom de l'appelant ; collègue en ligne → 409 | `AgentBaseTest` |
| 🛡️ | Recherche client au poste : un numéro tapé n'est jamais envoyé en recherche (URL) | `customer-dial-picker.test.tsx` |
| 🛡️ | Agent : ni répartir ni retirer (403) ; agent hors équipes / inactif / sans droit d'appel → 422 | `AgentBaseTest` |
| 🛡️ | Filtres clients en liste blanche (injection, clé inconnue → 422) | `ContactAssignmentImportTest` |
| 🛡️ | Campagne inconnue → 404 ; campagne terminée → 409 | `AgentBaseTest` |
| 🛡️ | Composer, conclure ou rendre un numéro de la base d'un collègue → 409, sans nommer le collègue | `AgentBaseTest` |
| 🛡️ | `assigned_to` jamais modifiable par l'ajout manuel d'un numéro (mass assignment) | `AgentBaseTest` |
| ⚡ | Retrait pendant un appel : l'appel se conclut, le numéro redevient non attribué | `AgentBaseTest` |
| ⚙️ | L'appel suivant reste une lecture indexée par agent | `AgentBaseTest` |

