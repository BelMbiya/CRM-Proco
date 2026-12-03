# Séquences — Tableau de bord, activité des agents, vues sauvegardées

Code : `DashboardController` (+ `DashboardQuery`, cache 60 s par utilisateur et filtres),
`ActivityController` + `AgentScope`, `UserActivityController`, `SavedViewController`.

## 1. Tableau de bord

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent / Superviseur
    participant W as Navigateur
    participant A as API
    participant C as Cache
    participant DB as PostgreSQL

    U->>W: Ouvre le tableau de bord (période dans l'URL)
    W->>A: GET /dashboard?du&au (limité à 60 par minute)
    A->>A: Période bornée, fuseau de l'entreprise
    A->>C: remember(utilisateur + filtres, 60 s)
    alt En cache
        C-->>A: Indicateurs
    else
        C->>DB: DashboardQuery sur le périmètre VISIBLE de l'utilisateur
        DB-->>C: Ouverts, en retard, SLA respectés, par statut, priorité, équipe
    end
    A-->>W: Indicateurs
    Note over W,A: Un événement temps réel invalide l'écran : relecture au plus toutes les 60 s côté serveur.
```

## 2. Activité des agents

```mermaid
sequenceDiagram
    autonumber
    actor Su as Superviseur
    participant W as Navigateur
    participant A as API
    participant S as AgentScope
    participant DB as PostgreSQL

    Su->>W: Ouvre Activité
    W->>A: GET /activity/agents
    A->>S: canListOthers() puis visibleAgents() (son équipe, ou tous)
    A-->>W: Agents de son périmètre
    Su->>W: Choisit un agent et une période
    W->>A: GET /activity?agent&du&au
    A->>S: canView(acteur, agent) — sinon 404
    A->>DB: Tickets traités, échanges client, résolutions, délais
    A-->>W: Activité
    Note over A: Un agent ne voit que sa propre activité (un autre agent demandé : 404).
```

## 3. Vues sauvegardées de la file

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent / Superviseur
    participant W as Navigateur
    participant A as API
    participant DB as PostgreSQL

    U->>W: Filtre la file puis « Enregistrer la vue »
    W->>A: POST /saved-views {name, query, shared?}
    A->>A: Nom unique pour lui, paramètres de requête connus seulement, partage réservé aux superviseurs
    A->>DB: INSERT
    A-->>W: 201
    W->>A: GET /saved-views
    A-->>W: Les siennes + celles partagées avec son équipe
    U->>W: Supprimer une vue
    W->>A: DELETE /saved-views/{id}
    A-->>W: 204 (une vue d'équipe d'un autre : 404)
```
