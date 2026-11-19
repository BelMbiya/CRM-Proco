# Phase 1 — Cœur métier : tickets, clients, catégories, équipes

> Statut : **à valider**. Aucun test ni code écrit avant validation.
> Couvre les exigences initiales restantes : assignation, gestion et **tracking des statuts**,
> **historique des opérations**, **catégorisation**, **historique des plaintes** par client, **export Excel**.
> SLA, notifications temps réel et tableau de bord : phase 2.

---

## 1. Modèle métier

```
Équipe ─┬─< Utilisateur (agent, superviseur)
        └─< Ticket >── Client (fiche 360°, téléphone unique)
                 │ >── Catégorie (catégorie → sous-catégorie)
                 ├─< Historique des statuts   (de → vers, auteur, motif, durée dans l'état précédent)
                 ├─< Historique d'assignation (de → vers, auteur, motif)
                 ├─< Commentaires             (public | note interne)
                 └─< Pièces jointes           (stockage privé, empreinte SHA-256)
```

| Entité | Points clés |
|---|---|
| **Ticket** | Référence lisible `PRC-2026-000123` (préfixe paramétré, séquence par année, sans trou ni doublon même en concurrence), canal, priorité, statut, objet, description, client, catégorie, équipe, agent assigné, `version` (verrouillage optimiste). |
| **Client** | Nom, téléphone principal au format international E.164 (**unique** : pas de doublon de fiche), téléphones secondaires, e-mail, notes. Recherche instantanée par numéro pendant l'appel. |
| **Catégorie** | Arbre à 2 niveaux, activable/désactivable (jamais supprimée : l'historique reste lisible). |
| **Équipe** | Nom, superviseur, membres. Un ticket appartient à une équipe (sa file). |

## 2. Machine à états du ticket (pattern State, côté API)

```
                ┌──────────── annuler (motif) ──────────────┐
                │                                           ▼
 nouveau ──assigner──▶ assigné ──démarrer──▶ en cours ◀──reprendre── en attente client
    │                    │  ▲ réassigner         │ ▲                  en attente tiers
    └─annuler─▶ annulé ◀─┘                       │ └──mettre en attente (motif)──┘
                                                 └──résoudre (note de résolution)──▶ résolu
                                                                                     │  │
                                                       rouvrir (motif) ◀─────────────┘  └─clore──▶ clos
```

- **États terminaux** : `clos`, `annulé`. Un problème qui revient après clôture fait l'objet d'un **nouveau ticket lié**.
- **Gardes** : motif obligatoire pour annuler, mettre en attente, rouvrir ; note de résolution obligatoire pour résoudre.
- **Pilotage par le serveur** : chaque ticket renvoyé par l'API porte la liste des transitions **permises pour l'utilisateur courant**. L'interface n'affiche que ces boutons ; une transition interdite est refusée par l'API (409/403), quelle que soit l'interface.
- **Tracking** : chaque transition enregistre l'état de départ, d'arrivée, l'auteur, le motif et la **durée passée dans l'état précédent**. Cela permet de calculer précisément les temps de traitement (base des SLA en phase 2).
- **Concurrence** : transition = transaction + verrou de ligne + contrôle de `version`. Deux agents qui agissent au même instant ne peuvent pas produire un état incohérent ; le second reçoit 412 « le ticket a changé, rechargez ».

## 3. User stories

### US-1.1 — Fiche client et recherche par téléphone
*En tant qu'agent, je veux retrouver le client à partir de son numéro pendant l'appel.*
- ✅ Recherche par numéro (saisie libre : `0812345678`, `+243 81 234 56 78`…) normalisée en E.164 ; résultat < 200 ms.
- ✅ Fiche 360° : coordonnées, notes, **historique complet de ses plaintes** (tickets, statuts, dates).
- ✅ Création de fiche ; un numéro déjà connu renvoie vers la fiche existante (pas de doublon).
- 🛡️ Numéro invalide → 422 ; recherche limitée en débit ; données personnelles jamais dans l'URL.

### US-1.2 — Créer un ticket
*En tant qu'agent, je veux enregistrer une plainte en quelques secondes.*
- ✅ Depuis la fiche client ou la recherche : catégorie, sous-catégorie, canal, priorité, objet, description.
- ✅ Référence attribuée automatiquement ; ticket créé dans la file de l'équipe de l'agent, statut `nouveau`.
- 🛡️ Double clic / coupure réseau → un seul ticket (`Idempotency-Key`).
- ⚡ 50 créations simultanées → 50 références distinctes, consécutives, sans trou.

### US-1.3 — File de tickets
*En tant qu'agent ou superviseur, je veux voir et filtrer ma file.*
- ✅ Filtres : statut, priorité, catégorie, équipe, assigné (« moi », « non assigné », un agent), période ; recherche par référence, objet ou téléphone.
- ✅ Tri ; pagination par curseur ; filtres dans l'URL ; liste fluide même sur des milliers de tickets.
- 🛡️ Visibilité (cf. question 1) appliquée par l'API sur chaque requête (anti-BOLA).

### US-1.4 — Assigner / réassigner
*En tant que superviseur, je veux attribuer chaque ticket à un agent de mon équipe ; en tant qu'agent, je veux prendre un ticket non assigné.*
- ✅ Assigner à un agent (et/ou une équipe) ; un ticket `nouveau` passe à `assigné`.
- ✅ Historique d'assignation (de → vers, auteur, motif), visible dans la chronologie.
- 🛡️ Assigner à un agent désactivé ou hors équipe → refusé ; un agent ne peut s'attribuer que des tickets non assignés de sa file.
- ⚡ Deux agents qui « prennent » le même ticket au même instant → un seul l'obtient.

### US-1.5 — Faire évoluer le statut
*En tant qu'agent, je veux faire avancer le ticket selon le circuit défini.*
- ✅ Seules les transitions permises sont proposées (cf. §2) ; motif / note de résolution exigés selon la transition.
- ✅ Chaque transition est tracée (historique des statuts + durée dans l'état précédent).
- 🛡️ Transition interdite (ex. `nouveau → résolu`, action sur un ticket clos) → refusée par l'API.

### US-1.6 — Commentaires et notes internes
- ✅ Commentaire public (échange avec le client) ou **note interne** (équipe uniquement), distinction visuelle claire.
- ✅ Le premier commentaire public horodate la **première réponse** (base du SLA en phase 2).
- 🛡️ Contenu affiché sans interprétation HTML (aucun XSS possible).

### US-1.7 — Pièces jointes
- ✅ Ajout à un ticket ou un commentaire ; téléchargement réservé à qui peut voir le ticket.
- 🛡️ Type réel vérifié sur le contenu, taille maximale, nom de fichier aléatoire, stockage privé (`storage/app/private/attachments/tickets/`), empreinte SHA-256, téléchargement tracé dans l'audit.

### US-1.8 — Chronologie du ticket (historique des opérations)
- ✅ Vue unique et chronologique : création, assignations, changements de statut (avec motifs et durées), commentaires, pièces jointes.
- ✅ Entrées en ajout seul : rien ne peut être modifié ni supprimé.

### US-1.9 — Catégories et équipes (administration)
- ✅ Arbre catégories / sous-catégories : créer, renommer, désactiver, réordonner.
- ✅ Équipes : créer, nommer le superviseur, gérer les membres.
- 🛡️ Une catégorie utilisée ne se supprime pas (désactivation seulement).

### US-1.10 — Export Excel
- ✅ Export de la file **telle que filtrée** (mêmes filtres que l'écran), colonnes lisibles en français.
- ✅ Au-delà de 2 000 lignes, export préparé en arrière-plan puis téléchargeable (lien privé, expiration 24 h).
- 🛡️ Réservé à la permission `tickets.export` ; chaque export est tracé dans l'audit ; neutralisation des formules (`= + - @`) contre l'injection Excel.

## 4. Permissions ajoutées

| Permission | Agent | Superviseur | Qualité | Admin |
|---|:-:|:-:|:-:|:-:|
| `customers.view` / `customers.create` / `customers.update` | ✔ | ✔ | voir | ✔ |
| `tickets.view` (périmètre selon question 1) | ✔ | ✔ | ✔ | ✔ |
| `tickets.view-all` (toutes les équipes) | | | ✔ | ✔ |
| `tickets.create` / `tickets.comment` / `tickets.transition` | ✔ | ✔ | | ✔ |
| `tickets.assign` (attribuer à un autre) | | ✔ | | ✔ |
| `tickets.export` | | ✔ | ✔ | ✔ |
| `categories.manage` / `teams.manage` | | | | ✔ |

## 5. Choix techniques notables

- **Référence de ticket** : compteur par année incrémenté par une seule instruction atomique (`INSERT … ON CONFLICT … DO UPDATE … RETURNING`) → aucune collision, aucun trou, même sous forte concurrence.
- **Téléphones** : `libphonenumber` (bibliothèque de référence de Google) pour normaliser et valider.
- **File de tickets** : index composites dédiés (statut, équipe, priorité, date), recherche trigramme sur l'objet, pagination par curseur, liste virtualisée côté front.
- **Export** : écriture en flux (OpenSpout), mémoire constante quel que soit le volume.

## 6. Questions à trancher avant de démarrer

1. **Visibilité des agents** : voient-ils **toute la file de leur équipe** (recommandé : entraide, reprise d'un ticket en l'absence d'un collègue) ou **uniquement les tickets qui leur sont assignés** ?
2. **Pays par défaut des numéros** (pour interpréter `0812345678`) : RDC (+243) ? Autre ?
3. **Familles de plaintes** de Proco&Cie, pour pré-remplir les catégories (sinon je crée un jeu générique modifiable).
4. **Pièces jointes** : types autorisés (proposition : PDF, images, Word/Excel sans macros) et taille max (proposition : 10 Mo).
5. **Clôture** : un ticket résolu peut-il être rouvert pendant **7 jours** avant clôture définitive (automatique en phase 2) ?
