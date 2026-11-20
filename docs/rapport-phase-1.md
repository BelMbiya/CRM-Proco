# Rapport de fin de phase 1 — Tickets, clients, référentiel, export

> Périmètre : US-1.1 à US-1.10 (API + front). Branche `feat/phase-1-tickets`, non fusionnée.
> Contrôles au 2026-11-20 : **551 tests Pest** (PostgreSQL 17), **155 tests Vitest**, Larastan niveau 8
> sans erreur, TypeScript strict, ESLint et Prettier propres, `composer audit` et `npm audit` sans vulnérabilité.
> Vérification visuelle connectée : **à faire** (session de démonstration à ouvrir dans le navigateur intégré).

---

## 1. Fonctionnalités livrées

| Story | API `/v1` | Écran | Garanties clés |
|---|---|---|---|
| US-1.1 Clients | `customers`, `customers/lookup`, `customers/{id}` | `/clients`, `/clients/{id}` | Numéros normalisés E.164 (libphonenumber), aucun doublon (index unique + 409 désignant la fiche), numéro jamais dans l'URL |
| Appel entrant | — | `/tickets/nouveau` | Appelant connu → **sa fiche en « mode appel »** (plaintes en cours d'abord) ; inconnu → fiche puis ticket |
| US-1.2 Création | `tickets` | `/tickets/nouveau` | Référence atomique sans trou ni collision, `Idempotency-Key` (un double clic = un ticket) |
| US-1.3 File | `tickets` | `/tickets` | Visibilité équipe / créés / assignés (404 hors périmètre), filtres en liste blanche, curseur, rafraîchie toutes les 30 s |
| US-1.4 Assignation | `tickets/{id}/assign`, `claim` | Fiche ticket | Agent actif de l'équipe cible ; « prendre » concurrent → 409 au second |
| US-1.5 Statuts | `tickets/{id}/transitions` | Fiche ticket | Machine à états (pattern State), motif obligatoire selon la transition, durée par état, version → 412 |
| US-1.6 Commentaires | `tickets/{id}/comments` | Fiche ticket | Public / note interne, première réponse horodatée de façon atomique, texte jamais interprété en HTML |
| US-1.7 Pièces jointes | `tickets/{id}/attachments[/{id}]` | Fiche ticket | Type réel vérifié (PDF sans contenu actif, images décodées, Word/Excel sans macros, anti-bombe ZIP), 10 Mo, nom aléatoire, stockage privé, SHA-256, téléchargement forcé + `nosniff` + CSP `sandbox`, audit |
| US-1.8 Chronologie | `tickets/{id}/timeline` | Fiche ticket | Statuts, assignations, commentaires et pièces fusionnés ; ajout seul garanti par trigger |
| US-1.9 Référentiel | `admin/ticket-categories`, `admin/teams` | `/administration/categories`, `/administration/equipes` | Arbre à deux niveaux, nom unique par niveau, catégorie utilisée jamais supprimée, équipe avec tickets ouverts non désactivable |
| US-1.10 Export | `ticket-exports[/{id}[/download]]` | Bouton « Exporter » de la file | Mêmes filtres et même visibilité que l'écran, écriture en flux (OpenSpout), > 2 000 lignes en arrière-plan, lien privé 24 h, purge horaire, formules neutralisées, audit |

Correctif transverse : la palette Ctrl+K plantait sur les événements clavier sans `key` envoyés par le
remplissage automatique de Chrome (erreur « 1 Issue » signalée par Next.js).

---

## 2. Design patterns

| Pattern | Rôle | Fichiers |
|---|---|---|
| **State** | Circuit des statuts, gardes centralisées, transitions permises exposées à l'interface | `api/app/Domain/Ticket/States/*`, `TicketStateFactory.php` |
| **Template Method** | Séquence verrou → version → mutation → version + 1 ; socles de requêtes (création/modification) | `api/app/Services/Tickets/TicketWriter.php`, `Http/Requests/Tickets/TicketActionRequest.php`, `Customers/CustomerRequest.php`, `Administration/TeamRequest.php` |
| **Strategy** | Une règle d'inspection par famille de fichiers (PDF, image, OOXML) | `api/app/Services/Tickets/AttachmentInspector.php` |
| **Specification** | Une seule règle de visibilité pour listes, fiches, actions et exports | `api/app/Queries/Tickets/TicketVisibility.php` |
| **Builder / Query Object** | Filtres de la file réutilisés par l'écran ET l'export | `api/app/Queries/Tickets/TicketIndexQuery.php`, `Queries/Customers/CustomerIndexQuery.php` |
| **Composite** | Arbre catégories → sous-catégories | `api/app/Models/TicketCategory.php`, `Services/Tickets/CategoryManager.php` |
| **Command** | Une opération métier = une Action testable | `api/app/Actions/Tickets/*`, `Actions/Customers/*` |
| **Value Object** | Numéro de téléphone normalisé | `api/app/Domain/Shared/PhoneNumber.php` |
| **Repository (front)** | Accès API et clés de cache par module | `web/src/features/{tickets,customers,referential}/api.ts` |
| **Machine à états (front)** | Parcours d'appel en union discriminée + transition pure | `web/src/features/tickets/machines/new-ticket-machine.ts` |

---

## 3. Principes SOLID

| Principe | Application | Bénéfice |
|---|---|---|
| **S** | `AttachmentInspector` inspecte, `AddTicketAttachment` stocke et trace, le contrôleur orchestre ; `TicketExporter` écrit, le job planifie, la commande purge | Chaque règle se teste isolément (ex. 10 fichiers piégés testés sans HTTP) |
| **O** | Nouveau statut = nouvelle classe d'état ; nouveau type de pièce jointe = une entrée de stratégie | Ajouts sans modifier le code existant |
| **L** | `StoreTeamRequest` / `UpdateTeamRequest` substituables à `TeamRequest` ; `TicketDetailResource` étend `TicketResource` | Contrats d'API exacts sans duplication |
| **I** | Ressources minimales (`UserSummaryResource` : id, nom, identifiant) | Aucune donnée personnelle superflue exposée |
| **D** | Services injectés (`SettingsRepository`, `AuditLogger`, `TicketWriter`) | Tests sans infrastructure réelle, implémentations remplaçables |

---

## 4. Concurrence (rappel des garanties testées ⚡)

Référence, idempotence, prise simultanée, version (412), unicité téléphone/catégorie/équipe,
positions de catégories (verrou consultatif par niveau), première réponse (UPDATE conditionnel),
exports lourds hors requête (file `low`, après commit).

---

## 5. Écarts, dettes et points ouverts

- **Vérification visuelle connectée** non faite : la lecture du mot de passe de démonstration est refusée par les permissions de la session.
- **Limites d'envoi PHP locales** (2 Mo) < 10 Mo : signalé par `crm:check-production` ; à régler dans `php.ini` (et `client_max_body_size` côté Nginx).
- **Liste virtualisée** non utilisée (pagination 50 + « Charger plus ») : nécessiterait `@tanstack/react-virtual`, à valider.
- **Historique client** filtré par la visibilité des tickets : décision métier à confirmer.
- **Anciens formats Office** (.doc/.xls) refusés par sécurité (macros indétectables simplement).
- **Worker de files** nécessaire en production pour les gros exports (`php artisan queue:work --queue=high,default,low`) et **scheduler** pour la purge.
- Laravel Boost (demandé par `api/CLAUDE.md`) non installé, décision d'outillage en attente.
