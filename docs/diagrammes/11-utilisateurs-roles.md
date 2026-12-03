# Séquences — Utilisateurs, invitations, rôles

Code : `UserController`, `UserInvitationController`, `UserStatusController`, `UserSessionController`,
`RoleController`, actions `InviteUser`, `ResendInvitation`, `AcceptInvitation`, `UpdateUser`,
`SetUserActiveState`, `UpdateRolePermissions`, service `LastSuperAdminGuard`.

## 1. Inviter un utilisateur

```mermaid
sequenceDiagram
    autonumber
    actor Ad as Administrateur
    participant W as Navigateur
    participant A as API
    participant I as InviteUser
    participant DB as PostgreSQL
    participant Q as File (après commit)
    participant M as Serveur SMTP

    Ad->>W: Nom, e-mail, username, rôle, équipe
    W->>A: POST /users
    A->>A: users.create, rôle en liste blanche (enum), unicité e-mail et username
    A->>I: handle()
    I->>DB: BEGIN
    I->>DB: Compte SANS mot de passe, rôle, équipe
    I->>DB: Jeton d'invitation (haché, expiration), mail_status = queued
    I->>DB: Audit user.invited
    I->>DB: COMMIT
    I->>Q: UserInvitationNotification (afterCommit)
    A-->>W: 201 utilisateur (« e-mail en file »)
    Q->>M: E-mail avec lien d'activation
    alt Envoyé
        Q->>DB: mail_status = sent, mailed_at
    else Échec
        Q->>DB: mail_status = failed (visible à l'écran)
    end
    opt Renvoyer
        Ad->>W: Renvoyer l'invitation
        W->>A: POST /users/{id}/invitation
        A->>DB: Nouveau jeton, l'ancien est invalidé, audit user.invitation.resent
        A->>Q: Nouvelle notification
    end
```

## 2. Accepter une invitation (invité)

```mermaid
sequenceDiagram
    autonumber
    actor G as Invité
    participant W as Navigateur
    participant A as API
    participant X as AcceptInvitation
    participant H as HIBP
    participant DB as PostgreSQL

    G->>W: Ouvre le lien reçu par e-mail
    G->>W: Choisit son mot de passe
    W->>A: POST /invitations/accept {email, token, password}
    A->>H: Vérifie que le mot de passe n'est pas compromis
    alt Compromis ou trop faible
        A-->>W: 422
    else Accepté
        A->>X: handle()
        X->>DB: BEGIN + utilisateur et invitation FOR UPDATE
        alt Jeton faux, expiré, déjà utilisé ou compte actif
            X-->>A: 403 identique dans tous les cas (pas d'énumération)
        else Valide
            X->>DB: Mot de passe Argon2id, invitation consommée, compte activé
            X->>DB: Audit user.invitation.accepted
            X->>DB: COMMIT
            A-->>W: 204
            W-->>G: Connexion, puis enrôlement 2FA si le rôle l'impose
        end
    end
    Note over X,DB: Deux soumissions simultanées du même lien : le verrou de ligne n'active le compte qu'une fois.
```

## 3. Modifier, désactiver, réactiver, révoquer les sessions

```mermaid
sequenceDiagram
    autonumber
    actor Ad as Administrateur
    participant W as Navigateur
    participant A as API
    participant G as LastSuperAdminGuard
    participant DB as PostgreSQL
    participant R as SessionRevoker

    Ad->>W: Modifie nom, e-mail, rôle, équipe
    W->>A: PATCH /users/{id}
    A->>G: Changer le rôle d'un super admin : ensureAnotherRemains() (409 sinon)
    A->>DB: Mise à jour, audit user.updated (avant/après)
    A-->>W: 200
    Ad->>W: Désactiver le compte
    W->>A: POST /users/{id}/deactivate
    A->>G: Désactiver un super admin : ensureAnotherRemains() (409 sinon)
    A->>DB: is_active = false, audit user.deactivated
    A->>R: Ferme toutes ses sessions (effet immédiat)
    A-->>W: 200
    opt Réactiver
        W->>A: POST /users/{id}/activate
        A->>DB: is_active = true, audit user.activated
    end
    opt Révoquer toutes ses sessions sans désactiver
        W->>A: POST /users/{id}/sessions/revoke
        A->>R: Supprime ses sessions, audit user.sessions.revoked
    end
    opt Historique de l'utilisateur
        W->>A: GET /users/{id}/activity
        A->>DB: Entrées d'audit dont il est l'acteur ou la cible
    end
```

## 4. Modifier les permissions d'un rôle (super admin)

```mermaid
sequenceDiagram
    autonumber
    actor SA as Super admin
    participant W as Navigateur
    participant A as API
    participant U as UpdateRolePermissions
    participant DB as PostgreSQL

    SA->>W: Ouvre Rôles et permissions
    W->>A: GET /roles et GET /permissions
    A-->>W: Matrice rôle x permission
    SA->>W: Coche / décoche
    W->>A: PUT /roles/{role}/permissions {permissions[]}
    A->>A: roles.manage ET rôle cible différent de super-admin (403 sinon), permissions en liste blanche
    A->>U: handle()
    U->>DB: BEGIN + rôle FOR UPDATE (deux éditions sérialisées)
    U->>DB: Remplace l'ensemble (idempotent), audit role.permissions.updated (avant/après)
    U->>DB: COMMIT
    U->>U: Vide le cache des permissions APRÈS commit
    A-->>W: 200
    Note over A,DB: Le rôle super-admin n'est jamais modifiable : il garde toutes les permissions.
```
