# Diagrammes UML — CRM Proco&Cie

> Établis le 2026-11-24 **à partir du code** (routes `api/routes/api.php`, actions, services, politiques),
> pas d'une intention : chaque message correspond à un appel réel. Format Mermaid (rendu par GitHub,
> VS Code, et la plupart des outils Markdown).

## Sommaire

| Fichier | Contenu |
|---|---|
| [01-cas-utilisation.md](01-cas-utilisation.md) | Vue d'ensemble + un diagramme de cas d'utilisation par module |
| [10-authentification.md](10-authentification.md) | Connexion, 2FA (enrôlement, défi, codes de secours), mot de passe, sessions, déconnexion |
| [11-utilisateurs-roles.md](11-utilisateurs-roles.md) | Invitation, acceptation, modification, activation, révocation, rôles et permissions |
| [12-parametres-audit.md](12-parametres-audit.md) | Paramètres de l'entreprise (dont logo et langues), journal d'audit |
| [20-clients.md](20-clients.md) | Identification de l'appelant, création et modification de fiche, langue préférée |
| [21-tickets.md](21-tickets.md) | Création (idempotente), file, assignation, prise en charge, transitions, commentaires, pièces jointes |
| [22-referentiel.md](22-referentiel.md) | Catégories, équipes, membres, rattachements |
| [23-exports-pv-tickets.md](23-exports-pv-tickets.md) | Export Excel de la file, PV PDF d'un ticket |
| [30-sla-notifications-temps-reel.md](30-sla-notifications-temps-reel.md) | Escalade SLA planifiée, notifications, diffusion temps réel |
| [31-pilotage-tickets.md](31-pilotage-tickets.md) | Tableau de bord, activité des agents, vues sauvegardées |
| [40-questionnaires.md](40-questionnaires.md) | Conception, brouillon (verrou optimiste), publication figée, liaison à la fiche |
| [41-campagnes.md](41-campagnes.md) | Création, machine à états, accès au poste d'appel |
| [42-liste-appels.md](42-liste-appels.md) | Import CSV/Excel en file, ajout manuel, avancement |
| [43-poste-appel.md](43-poste-appel.md) | Appel suivant, saisie d'un numéro, fin d'appel, rendre, rappels |
| [44-resultats-pv-exports.md](44-resultats-pv-exports.md) | Historique, rapport, PV PDF, recueil, export Excel, statistiques |

## Acteurs

| Acteur | Rôle technique | Peut notamment |
|---|---|---|
| **Agent** | `agent` | Traiter ses tickets, identifier un appelant, passer les appels de ses campagnes, voir ses appels |
| **Superviseur** | `supervisor` | Tout ce que fait l'agent sur son équipe + assigner, piloter, concevoir questionnaires et campagnes |
| **Qualité** | `quality` | Consulter, concevoir les questionnaires, analyser les résultats |
| **Administrateur** | `admin` | Utilisateurs, référentiel, paramètres, audit |
| **Super administrateur** | `super-admin` | Tout, y compris rôles et permissions |
| **Invité** | non connecté | Se connecter, accepter une invitation |
| **Planificateur** | `schedule:work` | Escalade SLA (chaque minute), purges des exports (chaque heure) |
| **Worker de file** | `queue:work` | Imports, exports, e-mails, diffusion temps réel (après commit) |

## Participants des séquences

`Navigateur` (Next.js, React) · `API` (Laravel, `/v1`) · `Politique` (Policy / Gate) ·
`Service` (Action ou service métier) · `PostgreSQL` · `File` (jobs) · `Reverb` (WebSocket) ·
`Stockage` (disque privé).

## Conventions communes (vraies pour toutes les séquences)

- Toute requête passe par : session Sanctum (cookie HttpOnly) → CSRF → `account.active` → 2FA conforme
  au rôle → limite de débit → FormRequest (validation, liste blanche) → Policy. Elles ne sont pas
  redessinées à chaque fois.
- Hors périmètre : **404** (pas d'énumération). Erreurs : RFC 9457 (`application/problem+json`, `slug`).
- Écritures concurrentes : verrou optimiste `version` → **412** ; `SELECT … FOR UPDATE` sur la seule ligne.
- Effets lents (e-mail, diffusion, export) : **après commit**, en file. Audit en ajout seul.
