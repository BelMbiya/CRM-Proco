# Séquences — Questionnaires versionnés

Code : `QuestionnaireController`, `QuestionnaireManager`, requête `SaveQuestionnaireDraftRequest`,
domaine `QuestionnaireDefinition` (objet valeur), `QuestionType`, `OptionAction`, `ProfileField`,
`ScriptVariables`, `CustomerLanguages`, front `questionnaire-builder.tsx`, `definition.ts`.

## 1. Créer un questionnaire

```mermaid
sequenceDiagram
    autonumber
    actor D as Concepteur (superviseur, qualité, admin)
    participant W as Navigateur
    participant A as API
    participant M as QuestionnaireManager
    participant DB as PostgreSQL

    D->>W: Nom, description
    W->>A: POST /questionnaires
    A->>A: campaigns.manage
    A->>M: create()
    M->>DB: Questionnaire + brouillon v1 (question de consentement prête), audit questionnaire.created
    A-->>W: 201 {draft: v1, published: null}
    W-->>D: Concepteur ouvert sur le brouillon
```

## 2. Composer et enregistrer le brouillon (rapide, automatique, verrou optimiste)

```mermaid
sequenceDiagram
    autonumber
    actor D as Concepteur
    participant W as Navigateur (concepteur)
    participant A as API
    participant R as SaveQuestionnaireDraftRequest
    participant Def as QuestionnaireDefinition
    participant M as QuestionnaireManager
    participant DB as PostgreSQL

    D->>W: Modèles en un clic, ajout express, liste collée, clavier
    W->>W: Fonctions pures (definition.ts) : clés stables, conditions valides
    W->>W: 1,2 s sans frappe (ou Ctrl+S) : enregistrement automatique
    W->>A: PUT /questionnaires/{id}/draft {definition, lock_version}
    A->>R: Forme du corps (contrat OpenAPI)
    R->>Def: fromArray() : règles qui font foi
    Note over Def: 50 questions, 20 choix, clés uniques, conditions sur une question à choix PRÉCÉDENTE, variables en liste blanche, liaison fiche cohérente
    alt Invalide
        Def-->>W: 422 au chemin exact (definition.questions.2.label)
        W-->>D: Erreur sous la bonne question
    else Valide
        R->>R: Valeurs de liaison connues des paramètres (langues de l'entreprise)
        A->>M: saveDraft(definition, lock_version)
        M->>DB: UPDATE … WHERE status = draft AND lock_version = lu (compare-and-set)
        alt 0 ligne : modifié ailleurs
            M-->>A: 412 questionnaire-modified (version actuelle)
            W-->>D: Proposition de recharger, rien n'est écrasé
        else Enregistré
            M->>DB: lock_version + 1, audit questionnaire.draft-saved
            A-->>W: 200 (nouvelle lock_version)
        end
    end
```

## 3. Lier une question à la fiche client (langue préférée)

```mermaid
sequenceDiagram
    autonumber
    actor D as Concepteur
    participant W as Navigateur
    participant B as BrandingProvider
    participant A as API

    D->>W: Coche « Enregistrer la réponse sur la fiche client » (choix unique)
    W->>B: useCustomerLanguages() (servies avec la marque)
    W->>W: linkToProfile() : « Français » donne fr, « Lingala » ln, « Autre » rien
    alt Une autre question est déjà liée
        W-->>D: Case désactivée, explication
    end
    D->>W: Ajuste la langue d'un choix si besoin
    W->>A: PUT /questionnaires/{id}/draft (profile_field, profile_value)
    A->>A: Liste blanche ProfileField, choix unique, une question par champ, langue connue
    A-->>W: 200 ou 422 au chemin du choix fautif
```

## 4. Publier une version figée, puis repartir d'un brouillon

```mermaid
sequenceDiagram
    autonumber
    actor D as Concepteur
    participant W as Navigateur
    participant A as API
    participant M as QuestionnaireManager
    participant DB as PostgreSQL

    D->>W: Publier
    W->>A: POST /questionnaires/{id}/publish {lock_version}
    A->>M: publish()
    M->>DB: BEGIN, brouillon (compare-and-set lock_version), status = published, numéro de version
    M->>DB: Audit questionnaire.published, COMMIT
    Note over DB: Déclencheur : une version publiée ne peut plus être modifiée (même en SQL).
    A-->>W: 200 {published: vN, draft: null}
    opt Faire évoluer
        W->>A: POST /questionnaires/{id}/draft
        M->>DB: Nouveau brouillon copié de la dernière version, audit questionnaire.draft-created
    end
    opt Abandonner le brouillon
        W->>A: DELETE /questionnaires/{id}/draft
        M->>DB: Supprime le brouillon, audit questionnaire.draft-discarded
    end
    opt Consulter une version précise
        W->>A: GET /questionnaires/{id}/versions/{n}
        A-->>W: Définition exacte (immuable, mise en cache sans fin)
    end
```
