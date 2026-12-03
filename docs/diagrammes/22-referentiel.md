# Séquences — Référentiel des tickets (catégories, équipes)

Code : `CategoryController`, `TeamController`, `TicketReferenceDataController`, services
`CategoryManager`, `TeamManager`, `CategoryTeamLinker`, `CategoryAvailability`.

## 1. Créer, modifier, réordonner, supprimer une catégorie

```mermaid
sequenceDiagram
    autonumber
    actor Su as Superviseur / Admin
    participant W as Navigateur
    participant A as API
    participant M as CategoryManager
    participant DB as PostgreSQL

    Su->>W: Nouvelle catégorie (racine ou sous-catégorie)
    W->>A: POST /admin/ticket-categories {name, parent_id?}
    A->>A: categories.manage
    A->>M: create()
    M->>DB: BEGIN + pg_advisory_xact_lock(niveau du parent)
    M->>DB: Nom unique au même niveau (insensible à la casse), position en fin
    M->>DB: INSERT, audit ticket-category.created, COMMIT
    A-->>W: 201
    opt Réordonner par glisser-déposer
        W->>A: PUT /admin/ticket-categories/order {parent_id, ulids ordonnés}
        A->>M: reorder() sous le même verrou consultatif
        M->>DB: Positions, audit ticket-category.reordered
    end
    opt Modifier (nom, activation)
        W->>A: PATCH /admin/ticket-categories/{id}
        A->>M: update(), audit ticket-category.updated
    end
    opt Supprimer
        W->>A: DELETE /admin/ticket-categories/{id}
        M->>DB: FOR UPDATE, utilisée par un ticket ou parente ?
        alt Oui
            M-->>W: 409 category-in-use (désactiver plutôt)
        else Non
            M->>DB: Audit ticket-category.deleted, DELETE
            A-->>W: 204
        end
    end
```

## 2. Équipes et membres

```mermaid
sequenceDiagram
    autonumber
    actor Su as Superviseur / Admin
    participant W as Navigateur
    participant A as API
    participant T as TeamManager
    participant DB as PostgreSQL

    W->>A: POST /admin/teams {name, supervisor_id}
    A->>T: create(), audit team.created
    A-->>W: 201
    W->>A: PATCH /admin/teams/{id} {is_active: false}
    T->>DB: FOR UPDATE, tickets ouverts de l'équipe
    alt Tickets ouverts
        T-->>W: 409 team-has-open-tickets (nombre)
    else
        T->>DB: Mise à jour, audit team.updated
    end
    W->>A: PUT /admin/teams/{id}/members {user_ulids}
    T->>DB: BEGIN + équipe FOR UPDATE
    T->>DB: Retirés : team_id = null, ajoutés : team_id = équipe
    T->>DB: Audit team.members-updated (ajouts, retraits), COMMIT
    A-->>W: 200
```

## 3. Rattacher catégories et équipes, puis choix filtré à la création d'un ticket

```mermaid
sequenceDiagram
    autonumber
    actor Su as Superviseur
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant L as CategoryTeamLinker
    participant Av as CategoryAvailability
    participant DB as PostgreSQL

    Su->>W: Coche les équipes d'une catégorie (ou les catégories d'une équipe)
    W->>A: PUT /admin/ticket-categories/{id}/teams ou PUT /admin/teams/{id}/categories
    A->>L: sync…() : ligne verrouillée, synchronisation, audit category.teams-updated
    A-->>W: 200
    Ag->>W: Nouveau ticket
    W->>A: GET /ticket-categories
    A->>Av: Catégories effectives de l'équipe de l'agent
    Note over Av: Rattachements propres, sinon ceux du parent, sinon ouverte à toutes les équipes.
    A-->>W: Arbre filtré
    W->>A: POST /tickets {category_id}
    A->>Av: Même règle en validation (une catégorie hors liste : 422)
```
