# Séquences — Export Excel de la file et PV d'un ticket

Code : `TicketExportController`, job `GenerateTicketExport`, service `TicketExporter`,
`TicketPvController`, front `features/pv` (`documents.ts`, `actions.ts`), `lib/pdf` (Web Worker),
`lib/api/download.ts`, commande `crm:purge-ticket-exports`.

## 1. Exporter la file filtrée en Excel

```mermaid
sequenceDiagram
    autonumber
    actor Su as Superviseur
    participant W as Navigateur
    participant A as API
    participant X as TicketExporter
    participant DB as PostgreSQL
    participant Q as File long (worker dédié)
    participant S as Stockage privé
    participant P as Planificateur

    Su->>W: Exporter (mêmes filtres que la file à l'écran)
    W->>A: POST /ticket-exports {filtres} (limité en débit)
    A->>A: tickets.export, filtres en liste blanche, périmètre visible
    A->>DB: Compte les lignes, crée la demande (expires_at)
    alt Petit volume (jusqu'à export_sync_limit)
        A->>X: Génère tout de suite (cellules neutralisées contre l'injection de formules)
        X->>S: Fichier .xlsx privé
        A-->>W: 201 prêt
    else Gros volume
        A->>Q: GenerateTicketExport (après commit)
        A-->>W: 202 en préparation
        loop Toutes les 2 s jusqu'à prêt ou échec
            W->>A: GET /ticket-exports/{id}
            A-->>W: status
        end
        Q->>X: Génère hors requête
        X->>S: Fichier .xlsx
        X->>DB: status ready, row_count
    end
    W->>A: GET /ticket-exports/{id}/download (fetch avec cookies, pas de lien direct)
    alt Pas prêt / expiré / export d'un autre
        A-->>W: 409 / 410 / 404
    else
        A->>DB: Audit ticket.export.downloaded
        A-->>W: Flux .xlsx (Content-Disposition)
        W->>W: saveBlob() : enregistrement local
    end
    P->>DB: Chaque heure : purge des exports expirés
    P->>S: Supprime les fichiers
```

## 2. PV PDF d'un ticket (généré dans le navigateur)

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur (page)
    participant Wk as Web Worker pdfmake
    participant A as API
    participant DB as PostgreSQL

    Ag->>W: PV (PDF) sur la fiche ticket
    par Lecture des données
        W->>A: GET /tickets/{id}
    and
        W->>A: GET /tickets/{id}/timeline
    end
    A-->>W: Ticket et chronologie (périmètre vérifié)
    W->>A: POST /tickets/{id}/pv
    A->>DB: Audit ticket.pv-generated
    A-->>W: 204
    opt Logo de l'entreprise
        W->>A: GET /branding/logo (une fois par page)
        A-->>W: Image, convertie en JPEG sur fond blanc
    end
    W->>W: ticketPvDocument() : notes internes EXCLUES, motifs et note de résolution, logo en tête
    W->>Wk: postMessage {id, document}
    Wk->>Wk: createPdf().getBuffer() (polices Roboto embarquées)
    Wk-->>W: Octets transférés (sans copie)
    W->>W: saveBlob(pv-PRC-2026-000123.pdf)
    Note over W,Wk: L'interface ne se fige pas, le serveur ne rend rien. CSP : worker-src 'self' blob:.
```

### PV Excel du ticket

```mermaid
sequenceDiagram
    autonumber
    actor Ag as Agent
    participant W as Navigateur
    participant A as API
    participant P as TicketPv
    participant DB as PostgreSQL

    Ag->>W: PV, Excel
    W->>A: GET /tickets/{id}/pv/excel (60 par minute, 404 hors périmètre)
    A->>DB: Audit ticket.pv-generated (xlsx)
    A->>P: Fiche et chronologie, notes internes EXCLUES
    P-->>W: Flux .xlsx, cellules neutralisées
```
