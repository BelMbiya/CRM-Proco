# Rapport de fin de phase 2 — SLA, temps réel, notifications, tableau de bord, productivité

> Périmètre : US-2.1 à US-2.7 (`docs/phase-2-user-stories.md`) + correctif des e-mails d'invitation.
> Branche `feat/phase-1-tickets`, non fusionnée, **non commitée** à la date du rapport.
> Contrôles au 2026-11-20 : **633 tests Pest** (PostgreSQL 17, 2 041 assertions), **209 tests Vitest**,
> Larastan niveau 8 sans erreur, Pint, TypeScript strict, ESLint et Prettier propres,
> `composer audit` et `npm audit` sans vulnérabilité.
> Vérification visuelle connectée : **à faire** (connexion dans le navigateur intégré).

---

## 0. Correctif — e-mails d'invitation

**Cause** : deux défauts cumulés en développement.
1. `MAIL_MAILER=log` : les e-mails étaient écrits dans `storage/logs`, jamais envoyés.
2. Aucun worker de file : la notification (`ShouldQueue`) restait dans la table `jobs`.

**Correctifs** :
- `composer dev` lance désormais le worker (`high,default,low`), le planificateur et Reverb.
- Suivi d'envoi persistant : `user_invitations.mail_status` (queued → sent | failed) + `mailed_at`,
  mis à jour par l'écouteur `MarkInvitationMailed` (NotificationSent) et `failed()` du job.
- L'écran Utilisateurs affiche « E-mail en file / envoyé / échec » : un échec n'est plus silencieux.
- `ProductionReadiness` refuse `MAIL_MAILER=log|array` en production.
- Anciens jobs sans identifiant d'invitation : traités sans erreur (test de non-régression).

**À faire de votre côté** : renseigner un vrai SMTP dans `api/.env` (`MAIL_MAILER=smtp`, `MAIL_HOST`,
`MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`), puis relancer `composer dev`.

---

## 1. Fonctionnalités livrées

| US | Livré | Points clés |
|---|---|---|
| 2.1 SLA | Échéances première réponse / résolution calculées en heures ouvrées | Lun.–ven. 08:00–17:00, sam. 08:00–12:00, jours fériés RDC ; pause sur « attente client » uniquement ; cibles et horaires paramétrables |
| 2.2 Escalade | `crm:sla-escalate` chaque minute | Alerte à 80 % et au dépassement, une seule fois (réservation atomique), journal `ticket_events` en ajout seul |
| 2.3 Notifications | Cloche, compteur, « tout marquer lu » | In-app + diffusion ; e-mail **uniquement** pour les alertes SLA, désactivable par l'agent |
| 2.4 Temps réel | Reverb + Echo | File et fiche rafraîchies sans rechargement ; bandeau « modifié par X » ; repli sur rafraîchissement périodique sans clés |
| 2.5 Tableau de bord | `/tableau-de-bord` | Volumes, respect SLA, délais médians, charge par agent ; palette validée (CVD) clair/sombre |
| 2.6 Vues sauvegardées | Menu « Vues » + palette Ctrl+K | 30 vues par utilisateur, partage d'équipe réservé aux superviseurs, paramètres en liste blanche |
| 2.7 Productivité | Raccourcis + brouillons | `N`, `/`, `J`/`K`, `Entrée`, `R`, `?` (aide) ; brouillons de réponse et de plainte |

---

## 2. Design patterns

| Pattern | Rôle | Fichiers |
|---|---|---|
| **Strategy / Value Object** | Calendrier ouvré pur et testable, sans base ni horloge globale | `api/app/Domain/Sla/BusinessCalendar.php`, `SlaSnapshot.php` |
| **Service (Domain Service)** | Planifier, suspendre, reprendre un SLA | `api/app/Services/Tickets/SlaPolicy.php` |
| **Command** | Escalade planifiée, idempotente | `api/app/Console/Commands/EscalateSla.php`, `Services/Tickets/SlaEscalator.php` |
| **Mediator** | Un seul point décide qui notifier et par quel canal | `api/app/Services/Tickets/TicketNotifier.php` |
| **Template Method** | Notifications de ticket : canaux communs, contenu spécialisé | `api/app/Notifications/Tickets/TicketNotification.php` (+ `TicketActivityNotification`, `SlaAlertNotification`) |
| **Observer** | Diffusion après commit ; suivi d'envoi des e-mails | `api/app/Events/TicketChanged.php`, `Listeners/Users/MarkInvitationMailed.php` |
| **Query Object** | Indicateurs du tableau de bord en SQL agrégé | `api/app/Queries/Dashboard/DashboardQuery.php` |
| **Facade (front)** | Connexion temps réel unique, coupée à la déconnexion | `web/src/lib/realtime/echo.ts` |
| **Repository (front)** | Accès API typés + clés de cache | `web/src/features/{notifications,dashboard}/api.ts`, `features/tickets/saved-views.ts` |
| **Command (front)** | Table de raccourcis déclarative, un écouteur par écran | `web/src/lib/keyboard/{shortcuts,use-shortcuts}.ts` |
| **Memento (front)** | Brouillons locaux restaurables | `web/src/lib/drafts.ts` |

---

## 3. Principes SOLID

- **SRP** : le calcul d'heures ouvrées (`BusinessCalendar`) ignore les tickets ; `SlaPolicy` ignore
  les notifications ; `SlaEscalator` ignore les canaux (délégués à `TicketNotifier`).
- **OCP** : un nouveau type de notification = une sous-classe de `TicketNotification`, sans toucher
  au Mediator ni au front (le message est composé par `NotificationResource`).
- **LSP** : toute `TicketNotification` est diffusable, stockable et sérialisable de la même façon.
- **ISP** : le front consomme des types générés par point d'accès, pas un modèle global.
- **DIP** : actions et commandes reçoivent `SlaPolicy`, `TicketNotifier`, l'horloge (`now()` de
  l'application liée en paramètre SQL) par injection : les tests figent le temps.

---

## 4. Concurrence et sécurité (garanties testées)

- ⚡ **Escalade** : `UPDATE … WHERE … RETURNING` sur lot `FOR UPDATE SKIP LOCKED` : deux planificateurs
  simultanés n'envoient jamais deux fois la même alerte.
- ⚡ **Notifications et diffusion après commit** : aucun événement pour une transaction annulée.
- 🛡️ Canaux privés autorisés par politique (utilisateur, équipe, superviseur) ; la charge diffusée ne
  contient que des identifiants publics, jamais de données client.
- 🛡️ Vues sauvegardées : paramètres en liste blanche, vue d'autrui → 404, partage refusé à un agent.
- 🛡️ Paramètres SLA validés (bornes, chevauchements, jours fériés) ; seuls les administrateurs modifient.
- 🛡️ Brouillons : texte libre uniquement, expirés après 7 jours, **effacés à la déconnexion**, valeur
  falsifiée ignorée ; une note interne restaurée ne peut pas redevenir une réponse publique.
- 🛡️ Raccourcis inactifs pendant la saisie, avec modificateurs ou quand une fenêtre est ouverte.

---

## 5. Écarts, dettes et points ouverts

- **Tableau de bord** : calcul en direct + cache de 60 s au lieu des vues matérialisées prévues.
  Suffisant au volume actuel (index partiels dédiés) ; à revoir si une requête dépasse 200 ms.
- **Limite de 30 vues** : contrôle « compter puis créer » (non atomique). Un double clic peut
  produire une 31ᵉ vue : sans conséquence de sécurité, l'unicité du nom reste garantie en base.
- **Temps réel** : nécessite des clés Reverb (voir §6). Sans elles, rafraîchissement périodique.
- **Tests parallèles** : `php artisan test --parallel` exige le droit `CREATEDB` pour le rôle de test ;
  il est volontairement absent. Lancer la suite en séquentiel (~3,5 min).
- Vérification visuelle connectée des écrans de la phase 2 : à faire.

---

## 6. Configuration à fournir (jamais dans le dépôt)

`api/.env` :

```
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=…   REVERB_APP_KEY=…   REVERB_APP_SECRET=…
REVERB_HOST=localhost   REVERB_PORT=8080   REVERB_SCHEME=http
MAIL_MAILER=smtp   MAIL_HOST=…   MAIL_PORT=587   MAIL_USERNAME=…   MAIL_PASSWORD=…   MAIL_FROM_ADDRESS=…
```

`web/.env.local` :

```
NEXT_PUBLIC_REVERB_APP_KEY=…   NEXT_PUBLIC_REVERB_HOST=localhost   NEXT_PUBLIC_REVERB_PORT=8080   NEXT_PUBLIC_REVERB_SCHEME=http
```

Puis, depuis `api/` : `composer dev` (serveur, worker, planificateur, Reverb).

---

## 7. Compléments du 2026-11-20 (après revue)

| Sujet | Livré | Garanties |
|---|---|---|
| Codes de récupération | `POST /v1/auth/two-factor/recovery-codes` + carte « Codes de récupération » (codes restants, régénération) | Mot de passe exigé, limite de débit ; **seul le dernier jeu est valable** ; verrou de ligne partagé avec la consommation ⚡ ; audit sans les codes |
| Rôles | Superviseur et Qualité : plus d'accès aux rôles/permissions ni à l'audit ; gestion des équipes et catégories | Migration `restrict_supervisor_and_quality_roles` pour les bases existantes ; 🛡️ hiérarchie : on ne déplace ni ne désigne un compte de rang supérieur au sien |
| Tickets non lus | Pastille sur « Tickets », point sur chaque ligne, retrait à l'ouverture | `POST /v1/tickets/{id}/seen` idempotent, limité à mes notifications, 404 hors périmètre ; index partiel `notifications_unread_by_ticket` |
| Messages | Notification distincte « a noté un échange client » / « a ajouté une note interne » | — |

Tests : **665 Pest** (2 165 assertions), **209 Vitest**.

---

## 8. US-2.8 — Activité des agents (2026-11-20)

**Endpoints** : `GET /v1/activity` (moi, ou `agent=` dans mon périmètre) et `GET /v1/activity/agents`
(`from`, `to`, `team`). « Aujourd'hui » est évalué par le serveur dans le fuseau de l'entreprise.

| Indicateur | Définition |
|---|---|
| Résolus / Clos | Tickets **distincts** passés à ce statut par l'agent pendant la période (auteur de la transition) |
| Créés | Tickets saisis par l'agent |
| Réponses | Commentaires publics (notes internes exclues) |
| En cours | Tickets ouverts qui lui sont assignés maintenant (indépendant de la période) |
| Délai médian | Création → dernière résolution par l'agent dans la période |
| Dans les délais | Part de ces résolutions avant l'échéance SLA de résolution |

| Pattern | Rôle | Fichiers |
|---|---|---|
| **Value Object** | Période en jours locaux → bornes UTC ; partagé avec le tableau de bord | `api/app/Domain/Reporting/ReportingPeriod.php` |
| **Policy / Specification** | Qui voit l'activité de qui (liste et détail, même règle) | `api/app/Services/Reporting/AgentScope.php` |
| **Query Object** | Quatre requêtes groupées, sans N+1 | `api/app/Queries/Reporting/AgentActivityQuery.php` |
| **Composant générique (front)** | Graphique à deux séries et tuile partagés | `web/src/components/charts/daily-bars-chart.tsx`, `web/src/components/data/stat-tile.tsx` |

SOLID : SRP (période, périmètre et calcul séparés) ; OCP (nouvel indicateur = une requête groupée de plus) ;
DIP (contrôleur injecté avec `AgentScope` et `SettingsRepository`).

Performance : index partiel `ticket_status_histories_actor_activity` (acteur, statut cible, date),
`ticket_comments_author_public_activity`, `tickets_creator_activity` ; aucun cache côté API (compteurs
du jour toujours exacts) ; invalidation côté front après chaque création, prise en charge, transition
ou événement temps réel.

Tests : **18 Pest** (dont 6 🛡️ et 1 ⚡), **13 Vitest** ; suite complète **683 Pest**, **222 Vitest**.
