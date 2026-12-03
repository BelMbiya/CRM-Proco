# Séquences — Poste d'appel

Code : `CallDeskController`, `CallDesk` (`next`, `dial`, `finish`, `release`, `callbacks`),
`CallWindow`, `AnswerValidator`, `ContactLifecycle`, `CallOutcome`, `QuestionnaireDefinition::profileValues`,
`CallSessionResource`, front `call-desk.tsx`, `dial-form.tsx`, `call.ts` (`suggestOutcome`, `callGuidance`).

> L'appel téléphonique se passe **hors du CRM**, sur le téléphone de l'agent. Le CRM réserve le numéro,
> guide l'entretien et l'enregistre.

## 1. Appel suivant

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Poste d'appel
    participant A as API
    participant D as CallDesk
    participant CW as CallWindow
    participant DB as PostgreSQL

    Ag->>W: Appel suivant
    W->>A: POST /campaigns/{id}/calls/next
    A->>A: Policy call : campaigns.call ET membre d'une équipe de la campagne (404 hors périmètre)
    A->>D: next(agent)
    D->>CW: Campagne active, dans ses dates et sa plage (fuseau de l'entreprise) ?
    alt Non
        D-->>W: 409 campaign-not-running ou outside-call-window
    else Oui
        D->>DB: BEGIN
        D->>DB: Appel déjà réservé par cet agent et non expiré ?
        alt Oui
            D-->>A: Le même contact (rien n'est perdu après un rechargement)
        else Non
            D->>DB: SELECT … rappels échus de l'agent, puis à appeler, puis réservations expirées FOR UPDATE SKIP LOCKED LIMIT 1
            Note over D,DB: Deux agents ne reçoivent jamais le même numéro.
            alt Aucun contact dû
                D-->>W: 200 data null + prochaine échéance
            else
                D->>DB: in_progress, réservé 30 min à l'agent
                D->>DB: Client reconnu : fiche liée, nom de la fiche
                D->>DB: COMMIT
            end
        end
        A-->>W: Numéro, client (langue, 5 derniers tickets visibles), questionnaire figé, variables du script
        W-->>Ag: Script rempli, questions, « Copier le numéro »
        Ag->>Ag: Compose le numéro sur son téléphone
    end
```

## 2. Saisir un numéro (hors liste ou donné par le client)

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Formulaire de saisie
    participant A as API
    participant D as CallDesk
    participant DB as PostgreSQL

    Ag->>W: Tape un numéro
    W->>W: Pause de frappe de 400 ms
    W->>A: POST /customers/lookup {phone}
    alt Client connu
        A-->>W: Fiche
        W-->>Ag: « Client connu : nom · langue » (remplace le champ Nom)
    end
    Ag->>W: Appeler ce numéro
    W->>A: POST /campaigns/{id}/calls/dial {phone, name?} (30 par minute)
    A->>A: Policy call (404 hors périmètre), numéro normalisé (422 sinon)
    A->>D: dial()
    D->>D: Fenêtre d'appel (409 outside-call-window)
    D->>DB: BEGIN
    alt L'agent a déjà un appel ouvert
        D-->>W: 409 call-in-progress
    else
        D->>DB: INSERT contact … ON CONFLICT (campaign_id, phone) DO NOTHING
        D->>DB: Contact FOR UPDATE
        alt Clos (abouti, refus, hors cible, faux numéro)
            D-->>W: 409 contact-closed
        else Appelé par un collègue (réservation non expirée)
            D-->>W: 409 contact-in-progress
        else
            D->>DB: Réservé à l'agent, identité de la fiche client reprise
            D->>DB: Audit campaign.contact-dialed (numéro, ajouté ?), COMMIT
            A-->>W: Même session qu'« Appel suivant »
        end
    end
```

## 3. Mener l'entretien et terminer l'appel

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Poste d'appel
    participant G as callGuidance (pur)
    participant A as API
    participant D as CallDesk
    participant V as AnswerValidator
    participant L as ContactLifecycle
    participant DB as PostgreSQL

    loop Chaque réponse (touches 1 à 9, conditions « afficher si »)
        Ag->>W: Répond
        W->>W: Brouillon local (onglet fermé : rien n'est perdu)
        W->>G: Issue proposée, question obligatoire manquante, peut-on terminer ?
        G-->>W: Message + lien « Aller à la question N »
    end
    opt Réponse « autre préoccupation »
        Ag->>W: Crée la fiche puis le ticket sans quitter l'appel
    end
    Ag->>W: Terminer l'appel (ou Ctrl+Entrée) : issue, notes, rappel daté
    W->>A: POST /campaigns/{id}/calls/{contact}/outcome {outcome, answers, started_at, callback_at?, notes?, ticket_id?}
    A->>D: finish()
    D->>DB: BEGIN + contact FOR UPDATE
    alt Contact non réservé par cet agent
        D-->>W: 409 call-not-reserved
    else
        D->>V: Réponses contre la version FIGÉE (obligatoires si abouti, types, choix existants)
        alt Invalide
            V-->>W: 422 answers.clé
        else
            D->>L: Devenir du contact selon l'issue, tentatives, délai de relance, rappel
            D->>DB: INSERT call_attempts (durée bornée à 4 h) + call_answers (ajout seul)
            D->>DB: Contact : statut, tentatives, prochaine tentative, rappel, réservation levée
            opt Le client a répondu (abouti, refus, rappel, hors cible), client reconnu, question liée à la fiche
                D->>DB: Client FOR UPDATE, langue préférée si elle change, audit customer.language-recorded
            end
            D->>DB: COMMIT
            A-->>W: 201 {contact, call: {id}}
            W-->>Ag: « Appel enregistré » + action « PV (PDF) », historique et compteurs rafraîchis
            alt Par défaut, ou numéro saisi à la main
                W-->>Ag: Accueil du poste : Appel suivant ou saisir un numéro
            else « Appel suivant automatique » coché et appel venu de la liste
                W-->>Ag: Pause de 5 s : Appeler maintenant, Rester ici
                alt Compte à rebours écoulé ou « Appeler maintenant »
                    W->>A: POST /campaigns/{id}/calls/next
                else Clic ou touche ailleurs, « Rester ici », onglet masqué
                    W->>W: Pause annulée, l'agent garde la main
                end
            end
        end
    end
```

### Le numéro appelé rejoint les clients (en arrière-plan)

```mermaid
sequenceDiagram
    autonumber
    participant D as CallDesk
    participant Q as File default
    participant R as CalledCustomerRegistrar
    participant P as CustomerProfileRecorder
    participant DB as PostgreSQL

    Note over D,Q: Fin d'appel, sauf faux numéro, quand le numéro n'a pas de fiche ou une fiche au nom provisoire
    D->>Q: RegisterCalledCustomer(appel) après COMMIT, l'agent n'attend pas
    Q->>R: register() (5 essais, rejouable sans effet)
    R->>DB: BEGIN + contact FOR UPDATE
    alt Aucune fiche pour ce numéro
        R->>DB: INSERT client (nom du contact, sinon nom provisoire) + numéro principal
        R->>DB: Audit customer.created (source campaign-call)
    else Fiche au nom provisoire et vrai nom donné
        R->>DB: Nom complété, audit customer.updated
    end
    opt Contact pas encore lié
        R->>DB: Contact lié à la fiche
        R->>P: Langue répondue, sauf appel plus récent
    end
    R->>DB: COMMIT
    opt Fiche créée au même instant (index unique)
        R->>DB: Transaction annulée puis rejouée sur la fiche gagnante
    end
```

## 4. Rendre sans appeler, et rappels

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Poste d'appel
    participant A as API
    participant DB as PostgreSQL

    Ag->>W: Rendre sans appeler
    W->>A: POST /campaigns/{id}/calls/{contact}/release
    A->>DB: UPDATE … WHERE status = in_progress AND reserved_by = agent (atomique)
    Note over A,DB: Retour en « à appeler » ou en « rappel », aucune tentative comptée.
    A-->>W: 204
    W->>A: GET /campaigns/{id}/calls/callbacks
    A->>DB: Rappels de l'agent, par heure
    A-->>W: Mes rappels (proposés en priorité à l'heure prévue, rendus à l'équipe après 2 h de retard)
```
