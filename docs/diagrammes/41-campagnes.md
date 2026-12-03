# Séquences — Campagnes d'appels

Code : `CampaignController`, `CampaignManager`, domaine `CampaignLifecycle` (pattern State),
`CampaignStatus`, `CampaignTransition`, `CallWindow`, `CampaignPolicy` (`view`, `call`,
`callBlocker`), `CampaignResource` (`calling`, actions permises).

## 0. Cycle de vie d'une campagne

```mermaid
stateDiagram-v2
    [*] --> draft: création
    draft --> active: activate (questionnaire publié et au moins une équipe)
    active --> paused: pause
    paused --> active: resume
    active --> completed: complete
    paused --> completed: complete
    completed --> archived: archive
    archived --> [*]
    draft --> [*]: suppression (brouillon seulement)
```

## 1. Créer et modifier une campagne

```mermaid
sequenceDiagram
    autonumber
    actor D as Superviseur
    participant W as Navigateur
    participant A as API
    participant M as CampaignManager
    participant DB as PostgreSQL

    D->>W: Nom, commanditaire, période, dates, plage horaire, tentatives, délai, version publiée, équipes
    W->>A: POST /campaigns (formulaire typé, zod puis FormRequest)
    A->>A: campaigns.manage, plage cohérente, dates cohérentes, version PUBLIÉE
    A->>M: create()
    M->>DB: BEGIN, campagne (draft, version 1), équipes, audit campaign.created, COMMIT
    A-->>W: 201 campagne + actions permises
    D->>W: Modifie un réglage
    W->>A: PATCH /campaigns/{id} {…, version}
    opt Questionnaire changé alors que la campagne n'est plus un brouillon
        A-->>W: 422 (questionnaire figé une fois lancée)
    end
    A->>M: update()
    M->>DB: BEGIN + FOR UPDATE
    alt Version périmée
        M-->>A: 412 campaign-modified
    else Terminée ou archivée
        M-->>A: 409 campaign-closed
    else
        M->>DB: Mise à jour, version + 1, audit campaign.updated (avant/après), COMMIT
        A-->>W: 200
    end
```

## 2. Activer, mettre en pause, reprendre, terminer, archiver, supprimer

```mermaid
sequenceDiagram
    autonumber
    actor D as Superviseur
    participant W as Navigateur
    participant A as API
    participant M as CampaignManager
    participant L as CampaignLifecycle
    participant DB as PostgreSQL

    W->>A: POST /campaigns/{id}/transitions {transition, version}
    A->>M: transition()
    M->>DB: BEGIN + FOR UPDATE, contrôle version (412)
    M->>L: target(statut relu, transition)
    alt Transition impossible depuis cet état
        L-->>A: 409 invalid-campaign-transition
    else activate sans version publiée ou sans équipe
        M-->>A: 409 campaign-not-ready (ce qui manque)
    else
        M->>DB: Statut, activated_at (première fois), completed_at, version + 1
        M->>DB: Audit campaign.{transition} (de, vers), COMMIT
        A-->>W: 200 + nouvelles actions permises
    end
    opt Supprimer
        W->>A: DELETE /campaigns/{id}
        alt Déjà lancée
            M-->>W: 409 campaign-already-launched (terminer puis archiver)
        else Brouillon
            M->>DB: Audit campaign.deleted, DELETE
            A-->>W: 204
        end
    end
```

## 3. Fiche de campagne : qui peut appeler, et quand (piloté par le serveur)

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur
    participant A as API
    participant P as CampaignPolicy
    participant CW as CallWindow
    participant DB as PostgreSQL

    W->>A: GET /campaigns/{id}
    A->>P: view() : gestionnaire, ou campagne lancée de son équipe (404 sinon)
    A->>P: callBlocker(utilisateur, campagne)
    P-->>A: null, no_permission, not_in_team ou not_active
    A->>CW: of(campagne, maintenant au fuseau de l'entreprise)
    CW-->>A: open, not_started, outside_hours ou ended + prochaine ouverture
    A-->>W: campagne + can_call + calling {access, window, opens_at}
    alt can_call
        W-->>U: Bouton « Passer les appels »
    end
    opt Fenêtre fermée ou utilisateur hors équipe
        W-->>U: Message : pourquoi, et quand les appels ouvrent
    end
    opt Gestionnaire
        U->>W: Tester le formulaire
        W->>A: GET /questionnaires/{q}/versions/{n} (version figée de la campagne)
        W-->>U: Aperçu agent interactif, rien n'est enregistré
    end
```
