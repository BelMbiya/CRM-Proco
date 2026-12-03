# Séquences — Paramètres de l'entreprise et journal d'audit

Code : `SettingsController`, actions `UpdateSettings`, `ReplaceLogo`, enum `Setting`,
`CachedSettingsRepository` (Decorator), `AuditLogController`, `AuditLogger`.

## 1. Modifier les paramètres (nom, couleur, fuseau, préfixe, horaires, fériés, cibles SLA, langues)

```mermaid
sequenceDiagram
    autonumber
    actor Ad as Administrateur
    participant W as Navigateur
    participant A as API
    participant R as UpdateSettingsRequest
    participant U as UpdateSettings
    participant DB as PostgreSQL
    participant C as Cache des paramètres
    participant N as Rendu serveur Next.js

    Ad->>W: Modifie une carte de la page Paramètres
    W->>A: PATCH /settings {clé: valeur}
    A->>R: Règles de chaque Setting (enum), clé inconnue = prohibited
    alt Invalide (couleur sans contraste AA, fuseau inconnu, langue en double…)
        R-->>W: 422 sous le champ concerné
    else Valide
        A->>U: handle(actor, valeurs normalisées)
        U->>DB: BEGIN + pg_advisory_xact_lock (une seule écriture à la fois)
        U->>DB: Upsert des valeurs, audit settings.updated (avant/après)
        U->>DB: COMMIT
        U->>C: Cache des paramètres renouvelé (Decorator CachedSettingsRepository)
        A-->>W: 200 paramètres complets
        W->>N: refreshBranding() : invalide l'étiquette « branding »
        N-->>W: Nouveau nom, couleur, logo, langues au prochain rendu
    end
```

## 2. Remplacer ou retirer le logo

```mermaid
sequenceDiagram
    autonumber
    actor Ad as Administrateur
    participant W as Navigateur
    participant A as API
    participant L as ReplaceLogo
    participant S as Stockage public/images/branding
    participant DB as PostgreSQL

    Ad->>W: Choisit une image
    W->>A: POST /settings/logo (multipart)
    A->>A: 1 Mo maximum, contenu réel vérifié (PNG, WebP ou SVG assaini)
    A->>L: handle(contenu validé)
    L->>S: Écrit AVANT la transaction, sous un nom aléatoire
    L->>DB: BEGIN, logo_path, audit settings.logo.updated, COMMIT
    alt La transaction échoue
        L->>S: Supprime le nouveau fichier (aucun orphelin)
    else Validée
        L->>S: afterCommit : supprime l'ancien fichier
    end
    A-->>W: 200 logo_url
    opt Retirer
        W->>A: DELETE /settings/logo
        A->>DB: logo_path = null, audit settings.logo.removed
        A->>S: afterCommit : supprime le fichier
    end
```

## 3. Écriture et consultation du journal d'audit

```mermaid
sequenceDiagram
    autonumber
    participant Svc as Toute action sensible
    participant AL as AuditLogger
    participant DB as PostgreSQL (audit_logs)
    actor Ad as Administrateur
    participant W as Navigateur
    participant A as API

    Svc->>AL: record(action, cible, changements, métadonnées, acteur)
    AL->>DB: INSERT (acteur, IP, user-agent résumé, horodatage UTC)
    Note over DB: Déclencheur audit_logs_prevent_mutation : UPDATE et DELETE refusés par la base.
    Ad->>W: Ouvre le journal, filtre (action, acteur, période)
    W->>A: GET /audit-logs?filtres (liste blanche, curseur)
    A->>A: audit.view
    A->>DB: Index BRIN (created_at) et préfixe d'action (varchar_pattern_ops)
    A-->>W: Page d'entrées
    W->>A: GET /audit-logs/{id}
    A-->>W: Détail avant/après
    Note over A: Aucune route PUT, PATCH, DELETE : 405.
```
