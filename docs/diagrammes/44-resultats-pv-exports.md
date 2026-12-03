# Séquences — Résultats, PV, exports et statistiques de campagne

Code : `CampaignResultsController` (`index`, `show`, `pv`, `report`), `CampaignResultsRequest`
(filtre agent imposé à un agent), `CampaignCallsQuery`, `CampaignReport`, `CampaignExportController`,
job `GenerateCampaignExport`, `CampaignExporter`, commande `crm:purge-campaign-exports`,
front `call-history.tsx`, `campaign-results.tsx`, `features/pv`.

## 1. Historique des appels (agent : les siens, gestionnaire : tous)

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent ou Gestionnaire
    participant W as Navigateur
    participant A as API
    participant R as CampaignResultsRequest
    participant Qy as CampaignCallsQuery
    participant DB as PostgreSQL

    U->>W: Poste d'appel (« Mes appels ») ou Résultats de la campagne
    W->>A: GET /campaigns/{id}/calls?du&au&agent&issue&per_page&curseur
    A->>R: campaigns.manage, OU droit d'appeler cette campagne (404 hors périmètre)
    R->>R: Filtres en liste blanche
    alt Agent
        R->>R: Filtre agent IMPOSÉ à lui-même (un autre agent demandé est ignoré)
    end
    A->>Qy: Période (fuseau de l'entreprise), agent, issue
    Qy->>DB: call_attempts + contact, client, agent, ORDER BY id DESC, curseur
    A-->>W: Une page (10, 20 ou 50) et le total : date, contact, issue, notes, durée, réponses
    W-->>U: Tableau paginé, PV PDF ou Excel par ligne
```

## 2. Rapport de pilotage (gestionnaire)

```mermaid
sequenceDiagram
    autonumber
    actor M as Gestionnaire
    participant W as Navigateur
    participant A as API
    participant Rp as CampaignReport
    participant DB as PostgreSQL

    M->>W: Résultats (filtres dans l'URL : du, au, agent, issue)
    W->>A: GET /campaigns/{id}/report?filtres
    A->>A: campaigns.manage (un agent : 403)
    A->>Rp: run()
    par Agrégats en SQL
        Rp->>DB: Appels et issues
    and
        Rp->>DB: Réponses par question : comptes par choix (jsonb protégé par CASE), moyenne des notes
    and
        Rp->>DB: Par agent : appels, aboutis, durée moyenne
    end
    A-->>W: Rapport
    W-->>M: Indicateurs, barres par question, tableau par agent
```

## 3. PV PDF d'un appel, ou recueil des appels filtrés

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent ou Gestionnaire
    participant W as Navigateur
    participant Wk as Web Worker pdfmake
    participant A as API
    participant DB as PostgreSQL

    alt PV d'un appel
        U->>W: Bouton PV d'une ligne (ou action après « Appel enregistré »)
        W->>A: GET /campaigns/{id}/calls/{appel}
        A->>A: Policy viewCall : gestionnaire, ou l'agent qui a passé l'appel (404 sinon)
        A-->>W: Appel + campagne + version EXACTE du questionnaire posée
        W->>A: POST /campaigns/{id}/calls/{appel}/pv
        A->>DB: Audit campaign.call-pv-generated
        W->>W: callPvDocument() : script, questions, réponses, issue, notes, agent, durée
    else Recueil (gestionnaire)
        U->>W: Recueil PDF (filtres courants, 200 appels au plus)
        W->>A: GET /campaigns/{id}/calls (pages par curseur)
        W->>A: GET détail du premier appel (campagne et questionnaire)
        par Chaque appel retenu
            W->>A: POST …/pv (chaque PV est tracé)
        end
        W->>W: callsBookDocument() : un appel par section
    end
    W->>Wk: postMessage {id, document} (données seules, jamais de fonction)
    Wk->>Wk: withPageFooter() : pied de page numéroté
    Wk-->>W: Octets du PDF (transférés)
    W->>W: saveBlob(pv-…pdf)
```

## 4. Tous les PV en un Excel

```mermaid
sequenceDiagram
    autonumber
    actor M as Agent ou Gestionnaire
    participant W as Navigateur
    participant A as API
    participant DB as PostgreSQL
    participant Q as File long
    participant X as CampaignExporter
    participant S as Stockage privé
    participant P as Planificateur

    M->>W: Tous les PV (Excel), mêmes filtres que l'écran
    W->>A: POST /campaigns/{id}/exports {filtres} (10 par minute)
    A->>A: Gestionnaire : campaigns.export, agent : ses appels seulement (filtre imposé)
    A->>DB: Demande (pending, expire dans 24 h, propriétaire = demandeur)
    A->>Q: GenerateCampaignExport (après commit)
    A-->>W: 202 {id}
    loop Toutes les 2 s jusqu'à ready ou failed
        W->>A: GET /campaigns/{id}/exports/{export}
        A-->>W: status
    end
    Q->>X: Disposition du fichier de référence, une colonne par question de la version posée
    X->>X: Cellules neutralisées contre l'injection de formules (= + - @)
    X->>S: Fichier .xlsx
    X->>DB: ready, row_count, audit campaign.results-exported
    W->>A: GET …/exports/{export}/download (fetch avec cookies)
    alt Pas le propriétaire / pas prêt / expiré
        A-->>W: 404 / 409 / 410
    else
        A->>DB: Audit campaign.results-downloaded
        A-->>W: Flux .xlsx
        W->>W: saveBlob(), téléchargé une seule fois même si l'écran se redessine
    end
    P->>DB: Chaque heure : purge des exports expirés
    P->>S: Supprime les fichiers
```

## 5. Statistiques des campagnes et des agents

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent ou Gestionnaire
    participant W as Navigateur
    participant A as API
    participant R as CampaignStatisticsRequest
    participant St as CampaignStatistics
    participant DB as PostgreSQL

    U->>W: Statistiques d'appels (période, campagne, équipe, agent dans l'URL)
    W->>A: GET /campaigns/statistics?from&to&campaign&agent&team (60 par minute)
    A->>R: viewAny (403 sinon), filtres en liste blanche (422)
    alt Agent
        R->>R: Filtre agent IMPOSÉ à lui-même
    end
    A->>St: run() sur la période (jours de l'entreprise)
    St->>DB: Appels par campagne, agent et issue (une agrégation)
    St->>DB: Appels et aboutis par jour local
    St->>DB: Campagnes et agents concernés
    opt Gestionnaire
        St->>DB: Avancement des listes, campagnes ouvertes sans appel
    end
    A-->>W: Totaux, issues, jours, campagnes, agents
    U->>W: Clic sur une campagne ou un agent
    W->>A: Même requête, filtrée
```

## 6. Export des statistiques (Excel et PDF)

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent ou Gestionnaire
    participant W as Navigateur
    participant Wk as Web Worker pdfmake
    participant A as API
    participant X as CampaignStatisticsExporter
    participant DB as PostgreSQL

    U->>W: Exporter (filtres de la page)
    alt Excel
        W->>A: GET /campaigns/statistics/export (10 par minute)
        A->>A: Gestionnaire : campaigns.export (403 sinon), agent : filtre imposé à lui-même
        A->>DB: Statistiques, audit campaign.statistics-exported (xlsx)
        A->>X: write() vers la réponse, cellules neutralisées
        X-->>W: Flux .xlsx
    else PDF
        W->>A: GET /campaigns/statistics
        A-->>W: Chiffres du périmètre
        W->>A: POST /campaigns/statistics/pdf
        A->>DB: Audit campaign.statistics-exported (pdf)
        A-->>W: 204 (si refus : aucun PDF)
        W->>Wk: statsDocument() : données seules
        Wk-->>W: Octets du PDF
    end
    W->>W: saveBlob()
```

## 7. PV Excel d'un appel

```mermaid
sequenceDiagram
    autonumber
    actor U as Agent ou Gestionnaire
    participant W as Navigateur
    participant A as API
    participant P as CallPv
    participant DB as PostgreSQL

    U->>W: Icône Excel d'une ligne de l'historique
    W->>A: GET /campaigns/{id}/calls/{appel}/pv/excel (60 par minute)
    A->>A: Policy viewCall : gestionnaire, ou l'agent qui a passé l'appel (404 sinon)
    A->>DB: Audit campaign.call-pv-generated (xlsx)
    A->>P: Version EXACTE du questionnaire, questions posées, réponses en clair
    P-->>W: Flux .xlsx, cellules neutralisées
```
