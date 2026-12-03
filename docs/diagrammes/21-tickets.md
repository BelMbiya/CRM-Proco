# Séquences — Tickets

Code : `TicketController`, `TicketWorkflowController`, `TicketActivityController`,
`TicketAttachmentController`, actions `CreateTicket`, `AssignTicket`, `TransitionTicket`,
`UpdateTicket`, `AddTicketComment`, `AddTicketAttachment`, services `TicketWriter`,
`TicketReferenceGenerator`, `SlaPolicy`, `TicketNotifier`, `AttachmentInspector`,
`CategoryAvailability`, requête `TicketVisibility`, domaine `States/*` (pattern State).

## 0. Machine à états d'un ticket (référence des transitions)

```mermaid
stateDiagram-v2
    [*] --> new: création
    new --> assigned: assignation ou prise en charge
    new --> cancelled: cancel
    assigned --> in_progress: start
    assigned --> cancelled: cancel
    in_progress --> waiting_customer: wait_for_customer
    in_progress --> waiting_third_party: wait_for_third_party
    in_progress --> resolved: resolve
    waiting_customer --> in_progress: resume
    waiting_third_party --> in_progress: resume
    resolved --> closed: close
    resolved --> in_progress: reopen
    closed --> [*]
    cancelled --> [*]
```

## 1. Créer un ticket (idempotent)

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant R as StoreTicketRequest
    participant C as CreateTicket
    participant G as TicketReferenceGenerator
    participant S as SlaPolicy
    participant DB as PostgreSQL
    participant Q as File high (après commit)

    Ag->>W: Client, catégorie (filtrée par son équipe), priorité, objet, description
    W->>A: POST /tickets + Idempotency-Key (limité à 60 par minute)
    A->>R: Règles, catégorie disponible pour l'équipe (CategoryAvailability)
    A->>C: handle(actor, TicketData)
    opt Clé déjà utilisée par cet auteur
        C->>DB: Ticket existant de même clé
        alt Même contenu (empreinte identique)
            C-->>A: Ticket d'origine (200, rien n'est recréé)
        else Contenu différent
            C-->>A: 422 idempotency-key-reused
        end
    end
    C->>DB: BEGIN
    C->>DB: INSERT ticket (status new, version 1, clé et empreinte)
    C->>G: allocate(année)
    G->>DB: INSERT … ON CONFLICT (year) DO UPDATE last_value + 1 RETURNING
    G-->>C: PRC-2026-000123 (atomique, sans trou si échec)
    opt Canal Téléphone (le client est en ligne)
        C->>C: Première réponse = création
    end
    C->>S: schedule() : échéances première réponse et résolution (heures ouvrées, fériés)
    C->>DB: Premier jalon de l'historique des statuts, audit ticket.created
    C->>DB: COMMIT
    alt Deux envois simultanés de la même clé
        DB-->>C: Violation de l'index unique (auteur, clé) sur le second
        C-->>A: Rejoue : renvoie le ticket du premier
    end
    C->>Q: TicketChanged created (diffusion Reverb)
    A-->>W: 201 ticket + actions permises
```

## 2. Consulter la file et un ticket

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant V as TicketVisibility
    participant DB as PostgreSQL

    Ag->>W: Ouvre Tickets (filtres dans l'URL, validés par zod)
    W->>A: GET /tickets?statut&priorité&équipe&q&curseur
    A->>A: Filtres et tris en liste blanche
    A->>V: Périmètre : tickets.view-all, sinon équipe et assignés
    V->>DB: Index composites, partiels (ouverts), GIN trigram (recherche)
    A-->>W: Page par curseur, SLA, non-lus
    Ag->>W: Ouvre un ticket
    W->>A: GET /tickets/{id}
    A->>A: Policy view (404 hors périmètre)
    A-->>W: Détail + abilities (actions permises, pilotage serveur)
    W->>A: GET /tickets/{id}/timeline
    A-->>W: Statuts, assignations, commentaires, pièces, modifications
    W->>A: POST /tickets/{id}/seen
    A-->>W: 204 (badge non lu retiré)
```

## 3. Assigner (superviseur) ou prendre (agent)

```mermaid
sequenceDiagram
    autonumber
    actor Su as Superviseur ou Agent
    participant W as Navigateur
    participant A as API
    participant X as AssignTicket
    participant DB as PostgreSQL
    participant N as TicketNotifier
    participant Q as File high

    alt Superviseur assigne
        W->>A: POST /tickets/{id}/assign {assignee_id, version}
        A->>A: tickets.assign, assigné membre de l'équipe du ticket
    else Agent prend un ticket libre
        W->>A: POST /tickets/{id}/claim {version}
        A->>A: Ticket de son équipe
    end
    A->>X: handle()
    X->>DB: BEGIN + ticket FOR UPDATE
    alt version différente
        X-->>A: 412 ticket-modified (version actuelle)
    else claim et déjà assigné entre-temps
        X-->>A: 409 ticket-already-assigned
    else Statut non assignable (clos, annulé)
        X-->>A: 409 transition invalide
    else OK
        X->>DB: Historique d'assignation, new devient assigned, version + 1
        X->>DB: COMMIT
        X->>N: assigned() : l'assigné est prévenu (sauf s'il agit lui-même)
        X->>Q: TicketChanged assigned
        X->>DB: Audit ticket.assigned
        A-->>W: 200 ticket
    end
```

## 4. Faire évoluer le statut

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant T as TransitionTicket
    participant Wr as TicketWriter
    participant St as État courant (State)
    participant S as SlaPolicy
    participant DB as PostgreSQL
    participant N as TicketNotifier

    Ag->>W: Choisit une action proposée (start, resolve, reopen…)
    W->>A: POST /tickets/{id}/transitions {transition, version, raison?}
    A->>T: handle()
    T->>Wr: mutate(ticket, version attendue)
    Wr->>DB: BEGIN + SELECT … FOR UPDATE
    alt Version périmée
        Wr-->>A: 412 ticket-modified
    else
        Wr->>St: Transition permise depuis l'état RELU sous verrou ?
        alt Non
            St-->>A: 409 invalid-ticket-transition
        else Oui
            Wr->>DB: Statut, historique, version + 1
            T->>S: pause() en entrant en attente, resume() en reprenant (horloges SLA)
            Wr->>DB: COMMIT
            opt reopen
                T->>N: reopened() : l'assigné est prévenu
            end
            T->>DB: TicketChanged transitioned (après commit), audit ticket.transitioned (de, vers)
            A-->>W: 200 ticket + nouvelles actions permises
        end
    end
```

## 5. Modifier objet, priorité, catégorie

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant U as UpdateTicket
    participant S as SlaPolicy
    participant DB as PostgreSQL

    W->>A: PATCH /tickets/{id} {subject?, priority?, category_id?, version}
    A->>U: handle()
    U->>DB: BEGIN + FOR UPDATE + contrôle version (412)
    U->>DB: Applique les seuls changements
    opt Priorité modifiée
        U->>S: Recalcule les échéances SLA
    end
    U->>DB: Chronologie (libellés lisibles), COMMIT
    U->>DB: TicketChanged updated, audit ticket.updated (avant/après)
    A-->>W: 200
```

## 6. Commenter ou ajouter une note interne

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant C as AddTicketComment
    participant DB as PostgreSQL
    participant N as TicketNotifier
    participant Q as File high

    Ag->>W: Rédige (brouillon local conservé)
    W->>A: POST /tickets/{id}/comments {body, internal}
    A->>C: handle() — sans verrou ni version : ne bloque jamais
    C->>DB: BEGIN, INSERT commentaire (texte brut, jamais interprété en HTML)
    opt Échange client (rien ne lui est envoyé)
        C->>DB: UPDATE … SET first_response_at WHERE first_response_at IS NULL
        Note over C,DB: Sous concurrence, seul le tout premier échange arrête l'horloge.
    end
    C->>DB: COMMIT
    C->>N: commented() : l'assigné est prévenu
    C->>Q: TicketChanged commented
    A-->>W: 201
```

## 7. Joindre et télécharger une pièce

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant I as AttachmentInspector
    participant X as AddTicketAttachment
    participant S as Stockage privé
    participant DB as PostgreSQL

    Ag->>W: Dépose un fichier (10 Mo maximum)
    W->>A: POST /tickets/{id}/attachments (multipart, limité en débit)
    A->>I: inspect() : type par libmagic, extension cohérente
    alt PDF actif, image indécodable, OOXML avec macros ou bombe ZIP, SVG, HTML, archive
        I-->>W: 422 type refusé
    else Sain
        A->>X: handle()
        X->>S: Écrit attachments/tickets/{ulid}/{aléatoire}.ext
        X->>DB: BEGIN, ligne (sha256, taille, type), audit ticket.attachment.added, COMMIT
        alt Échec base
            X->>S: Supprime le fichier (ni orphelin, ni ligne sans fichier)
        end
        A-->>W: 201
    end
    Ag->>W: Télécharge
    W->>A: GET /tickets/{id}/attachments/{pj} (fetch avec cookies)
    A->>A: Policy, scopeBindings (pièce d'un autre ticket : 404)
    A->>DB: Audit ticket.attachment.downloaded
    A-->>W: Flux, Content-Disposition attachment, nosniff
```
