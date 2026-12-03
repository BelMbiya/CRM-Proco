# Séquences — Liste d'appels

Code : `CampaignContactController`, requêtes `ImportContactsRequest`, `StoreCampaignContactRequest`,
job `ImportCampaignContacts` (connexion longue, file `long`), `ContactListImporter`, `ImportReport`,
`CustomerPhoneBook`.

## 1. Importer une liste CSV ou Excel

```mermaid
sequenceDiagram
    autonumber
    actor D as Superviseur
    participant W as Navigateur
    participant A as API
    participant S as Stockage privé
    participant DB as PostgreSQL
    participant Q as File long (worker dédié)
    participant I as ContactListImporter

    D->>W: Dépose le fichier (5 Mo, 20 000 lignes au plus)
    W->>A: POST /campaigns/{id}/contact-imports (limité à 10 par minute)
    A->>A: campaigns.manage, campagne ouverte, extension ET type réel (un exécutable renommé est refusé)
    A->>S: Fichier source (privé, nom aléatoire)
    A->>DB: contact_imports (pending), audit campaign.contacts-imported
    A->>Q: ImportCampaignContacts (après commit)
    A-->>W: 202 import en cours
    loop Suivi jusqu'à done ou failed
        W->>A: GET /campaigns/{id}/contact-imports/{import}
        A-->>W: Compteurs
    end
    Q->>I: run(import)
    I->>S: Lecture en flux (OpenSpout) : mémoire constante
    I->>I: En-tête détecté (Numéro, Téléphone, Nom…) sinon 1re colonne
    loop Par lots
        I->>I: Normalise en +243, ligne invalide notée avec son numéro
        I->>DB: INSERT … ON CONFLICT (campaign_id, phone) DO NOTHING
    end
    I->>DB: UPDATE … FROM customer_phones JOIN customers : fiche liée et nom de la fiche
    Note over I,DB: Un numéro connu prend l'identité de sa fiche client (une seule requête).
    I->>DB: Rapport : total, créés, doublons, invalides (lignes), reconnus, status done
    I->>S: Supprime le fichier source (minimisation des données)
    W-->>D: Rapport d'import et barre d'avancement à jour
```

## 2. Ajouter un numéro à la main

```mermaid
sequenceDiagram
    autonumber
    actor D as Superviseur
    participant W as Navigateur
    participant A as API
    participant P as CustomerPhoneBook
    participant DB as PostgreSQL

    D->>W: + Numéro (nom facultatif)
    W->>A: POST /campaigns/{id}/contacts {phone, name?}
    A->>A: campaigns.manage, numéro normalisé, campagne ouverte
    A->>P: find(numéro)
    alt Client connu
        P-->>A: Fiche : nom de la fiche repris, fiche liée
    end
    A->>DB: Transaction dédiée : INSERT contact
    alt Déjà dans la liste (index unique)
        DB-->>A: violation d'unicité
        A-->>W: 409 contact-exists
    else
        A-->>W: 201 contact
    end
```

## 3. Suivre l'avancement

```mermaid
sequenceDiagram
    autonumber
    actor D as Superviseur
    participant W as Navigateur
    participant A as API
    participant DB as PostgreSQL

    W->>A: GET /campaigns/{id}/progress
    A->>DB: Contacts par statut (index partiel), appels du jour au fuseau de l'entreprise
    A-->>W: à appeler, en cours, rappels, aboutis, refus, hors cible, injoignables, faux numéros
    W-->>D: Barre de répartition (SVG, compatible CSP) et compteurs
```
