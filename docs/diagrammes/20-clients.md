# Séquences — Clients

Code : `CustomerController`, actions `CreateCustomer`, `UpdateCustomer`, service `CustomerPhoneBook`,
domaine `PhoneNumber` (E.164, région CD), `CustomerLanguages`.

## 1. Identifier l'appelant par son numéro

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant P as CustomerPhoneBook
    participant DB as PostgreSQL

    Ag->>W: Tape le numéro entendu (081…, +243…, 00243…)
    W->>W: Pause de frappe (pas de requête par touche)
    W->>A: POST /customers/lookup {phone} (corps, jamais l'URL)
    A->>A: Normalise en E.164, limite 240 par minute
    A->>P: find(numéro)
    P->>DB: customer_phones (index unique) puis fiche
    alt Connu
        A-->>W: 200 fiche (nom, numéros, langue préférée)
        W-->>Ag: Fiche 360° : coordonnées, tickets en cours
    else Inconnu
        A-->>W: 200 data null
        W-->>Ag: Proposition « Créer la fiche » pré-remplie
    end
```

## 2. Créer une fiche client

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant R as StoreCustomerRequest
    participant C as CreateCustomer
    participant P as CustomerPhoneBook
    participant DB as PostgreSQL

    Ag->>W: Nom, numéros (le premier est principal), e-mail, notes, langue
    W->>A: POST /customers
    A->>R: Règles, numéros normalisés et dédoublonnés, langue dans la liste de l'entreprise
    alt Invalide
        R-->>W: 422 sous le champ
    else Valide
        A->>C: handle(actor, CustomerData)
        C->>P: guard() : numéros pas déjà attribués
        C->>DB: BEGIN, fiche + numéros, audit customer.created, COMMIT
        alt Numéro déjà attribué (y compris course concurrente : index unique)
            DB-->>A: violation d'unicité
            A-->>W: 409 customer-phone-taken + existing_customer_id
            W-->>Ag: « Ouvrir la fiche existante »
        else Créée
            A-->>W: 201 fiche
        end
    end
```

## 3. Modifier une fiche (dont la langue préférée)

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant U as UpdateCustomer
    participant DB as PostgreSQL

    Ag->>W: Modifie nom, numéros, e-mail, notes ou langue préférée
    W->>A: PATCH /customers/{id} (champs envoyés seulement)
    A->>A: customers.update, Policy (404 hors périmètre), langue dans la liste
    A->>U: handle()
    U->>DB: BEGIN + fiche FOR UPDATE (deux agents sérialisés)
    U->>DB: N'écrit que les champs envoyés et réellement changés
    opt Numéros fournis
        U->>DB: Synchronise customer_phones (unicité globale)
    end
    U->>DB: Audit customer.updated (avant/après des seuls champs changés), COMMIT
    A-->>W: 200 fiche
    Note over U,DB: Une modification du nom ne touche jamais la langue (mise à jour partielle).
```
