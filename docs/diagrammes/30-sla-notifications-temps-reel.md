# Séquences — SLA, notifications et temps réel

Code : commande `crm:sla-escalate` (chaque minute, `withoutOverlapping`, `onOneServer`),
`SlaEscalator`, `TicketNotifier`, notifications `SlaAlertNotification`,
`TicketActivityNotification` (file `high`, après commit), événement `TicketChanged`,
canaux `users.{ulid}`, `teams.{ulid}`, `tickets` (`routes/channels.php`), front `RealtimeBridge`
(Laravel Echo + Reverb), `NotificationController`.

## 1. Escalade SLA planifiée (approche 80 % et dépassement)

```mermaid
sequenceDiagram
    autonumber
    participant P as Planificateur (chaque minute)
    participant E as SlaEscalator
    participant DB as PostgreSQL
    participant N as TicketNotifier
    participant Q as File high
    participant M as SMTP

    P->>E: run()
    E->>DB: Tickets ouverts dont l'échéance est dépassée, FOR UPDATE SKIP LOCKED
    E->>DB: UPDATE … SET marqueur dépassement (et approche) WHERE marqueur IS NULL RETURNING id
    Note over E,DB: Chaque alerte est « réclamée » une seule fois, même avec deux exécutions simultanées.
    loop Chaque dépassement réclamé
        E->>N: slaAlert(breach) : assigné ET superviseur de l'équipe
    end
    E->>DB: Puis les approches (80 % du délai) non encore marquées
    loop Chaque approche réclamée
        E->>N: slaAlert(warning) : assigné, à défaut superviseur
    end
    N->>Q: SlaAlertNotification (après commit)
    Q->>DB: Canal database (centre de notifications)
    Q-->>Q: Canal broadcast si Reverb est configuré
    opt Préférence « alertes SLA par e-mail »
        Q->>M: E-mail
    end
    Note over E: Les dépassements passent AVANT les approches : pas d'alerte 80 % pour un délai déjà dépassé après une panne.
```

## 2. Diffusion temps réel d'un changement de ticket

```mermaid
sequenceDiagram
    autonumber
    participant Act as Action ticket (créer, assigner, commenter…)
    participant DB as PostgreSQL
    participant Q as File high
    participant R as Reverb (WebSocket)
    participant W1 as Navigateur d'un collègue
    participant A as API

    Act->>DB: COMMIT de la modification
    Act->>Q: TicketChanged (après commit) : identifiants, type, auteur, version
    Q->>R: Diffuse sur private users.{assigné}, teams.{équipe}, tickets
    Note over R: Autorisation des canaux privés par routes/channels.php (périmètre de l'utilisateur).
    R-->>W1: .ticket.changed
    W1->>W1: Invalide les requêtes ciblées (TanStack Query), badge non lu
    W1->>A: Relit la donnée par l'API (jamais de contenu métier dans le WebSocket)
    opt Le collègue édite ce ticket
        W1-->>W1: Bandeau « modifié par X », sa version deviendra 412 s'il enregistre sans recharger
    end
```

## 3. Centre de notifications et préférences

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur
    participant A as API
    participant DB as PostgreSQL

    W->>A: GET /notifications/unread-count
    A-->>W: Compteur (cloche)
    U->>W: Ouvre la cloche
    W->>A: GET /notifications (les siennes seulement, curseur)
    A-->>W: Liste
    U->>W: Clique une notification
    W->>A: POST /notifications/{id}/read
    A->>DB: read_at (404 si ce n'est pas la sienne)
    opt Tout marquer lu
        W->>A: POST /notifications/read-all
    end
    U->>W: Préférences (ex. alertes SLA par e-mail)
    W->>A: PATCH /auth/notification-preferences
    A->>DB: Préférences de l'utilisateur
    A-->>W: 200
```
