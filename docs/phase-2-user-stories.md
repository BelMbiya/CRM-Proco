# Phase 2 — Pilotage : user stories (à valider avant implémentation)

> Périmètre prévu par l'architecture (§11) : SLA + escalade, temps réel, notifications,
> tableau de bord, vues sauvegardées. L'export Excel, initialement en phase 2, est déjà livré.
> Conformément au Master Prompt : **aucune implémentation avant validation** de ces stories et
> des réponses aux questions du §3.
> Légende : ✅ critère d'acceptation · 🛡️ abus / sécurité · ⚡ concurrence / charge.

---

## 1. User stories

### US-2.1 — Délais de traitement (SLA)
*En tant que responsable, je veux des délais cibles par priorité pour garantir un service mesurable.*
- ✅ Deux cibles par priorité : **première réponse** et **résolution**, exprimées en heures ouvrées.
- ✅ Calendrier ouvré paramétrable : jours et heures d'ouverture, jours fériés (RDC par défaut), fuseau de l'entreprise.
- ✅ Échéances calculées à la création et recalculées si la priorité change ; horloge **suspendue** en « attente client »
  (pas en « attente d'un tiers », qui reste de notre responsabilité).
- ✅ Fiche et file affichent le temps restant (vert / orange à 80 % / rouge dépassé).
- 🛡️ Seuls `settings.manage` modifient les cibles ; chaque modification est auditée.
- ⚡ Calcul pur et testé (jours fériés, week-ends, changement d'heure) ; aucun calcul lourd dans la requête.

### US-2.2 — Escalade
*En tant que superviseur, je veux être alerté avant qu'un délai soit dépassé.*
- ✅ À 80 % du délai : alerte à l'agent assigné ; au dépassement : alerte au superviseur de l'équipe + marqueur « hors délai ».
- ✅ L'escalade est tracée dans la chronologie du ticket.
- ⚡ Tâche planifiée chaque minute, `withoutOverlapping` + `onOneServer`, traitement par lots indexés
  (index partiel sur les échéances des tickets ouverts) ; une alerte n'est jamais envoyée deux fois (clé d'unicité).

### US-2.3 — Notifications dans l'application
*En tant qu'agent, je veux être prévenu de ce qui me concerne sans surveiller la file.*
- ✅ Événements : ticket assigné à moi, réponse ou note sur mon ticket, alerte SLA, ticket rouvert.
- ✅ Cloche avec compteur, liste paginée, « tout marquer comme lu », lien direct vers le ticket.
- ✅ Préférences par type (in-app toujours ; e-mail optionnel, voir question 4).
- 🛡️ Un utilisateur ne lit que ses notifications ; aucune donnée d'un ticket hors périmètre.
- ⚡ Diffusion par événements après commit, traitée en file (fanout), jamais dans la requête de l'action.

### US-2.4 — Temps réel
*En tant qu'agent, je veux voir la file et les fiches se mettre à jour sans recharger.*
- ✅ La file se met à jour en direct (nouveau ticket, changement de statut ou d'assignation).
- ✅ Sur une fiche ouverte : bandeau « Modifié par X » et rechargement des données (plus de 412 surprise).
- ✅ Notifications reçues instantanément.
- 🛡️ Canaux privés autorisés côté serveur (même règle de visibilité que l'API) ; aucun contenu sensible dans
  les messages diffusés (identifiant + type d'événement, la donnée est relue par l'API).
- ⚡ Laravel Reverb (boucle d'événements) ; repli automatique sur le rafraîchissement périodique si la connexion tombe.

### US-2.5 — Tableau de bord superviseur
*En tant que superviseur, je veux piloter mon équipe d'un coup d'œil.*
- ✅ Indicateurs : tickets ouverts par statut et priorité, entrants / résolus par jour, taux de respect des SLA,
  délais moyens de première réponse et de résolution, temps passé par statut (issu du tracking), charge par agent.
- ✅ Filtres : période, équipe, catégorie ; un agent ne voit que son équipe, la qualité voit tout.
- ✅ Export de chaque tableau (réutilise l'export Excel).
- ⚡ Agrégats précalculés (vues matérialisées rafraîchies en tâche planifiée, ou tables d'agrégats) : temps de
  réponse constant quel que soit l'historique.

### US-2.6 — Vues sauvegardées
*En tant qu'agent, je veux retrouver mes filtres habituels en un clic.*
- ✅ Enregistrer la combinaison de filtres courante sous un nom ; vues personnelles ou partagées à l'équipe (superviseur).
- ✅ Accès depuis la file et depuis Ctrl+K.
- 🛡️ Une vue partagée n'élargit jamais la visibilité de celui qui l'ouvre.

### US-2.7 — Productivité agent
*En tant qu'agent, je veux aller vite au clavier et ne jamais perdre une saisie.*
- ✅ Raccourcis : `N` nouveau ticket, `/` recherche, `J/K` naviguer dans la file, `R` répondre, `?` aide.
- ✅ Brouillons automatiques (réponse, description) conservés localement en cas de fermeture ou de coupure.
- 🛡️ Les brouillons ne contiennent jamais de mot de passe et sont effacés à la déconnexion.

### US-2.8 — Activité des agents (validée le 2026-11-20)
*En tant qu'agent, je veux voir ce que j'ai résolu et clos aujourd'hui et sur une période ; en tant que
superviseur, qualité ou administrateur, je veux voir ces compteurs par agent.*
- ✅ Bandeau « Aujourd'hui : X résolus · Y clos · Z en cours » en tête de « Nouveau ticket » (page par défaut inchangée).
- ✅ Page « Activité » : résolus, clos, créés, réponses au client, en cours, délai médian, part dans les délais ;
  périodes Aujourd'hui / Hier / 7 jours / Ce mois / Mois dernier / plage libre ; tendance jour par jour.
- ✅ Attribution à l'**auteur de l'action** (historique des statuts) ; un ticket rouvert puis re-résolu compte une fois par période.
- ✅ « Par agent » : superviseur → ses équipes ; qualité et administrateurs → tous ; tri, total, détail par agent.
- 🛡️ Un agent ne voit que lui-même (404 sur un autre) ; liste refusée (403) ; filtres validés ; aucun identifiant interne.

---

## 2. Choix techniques proposés

| Sujet | Proposition | Pourquoi |
|---|---|---|
| Calcul SLA | Service pur `BusinessCalendar` + échéances stockées sur le ticket | Requêtes d'échéance indexées, calcul testable unitairement |
| Escalade | Tâche planifiée + file `high` | Hors requête HTTP, idempotente |
| Temps réel | **Laravel Reverb** + Laravel Echo côté front | Natif Laravel, auto-hébergé, pas de service tiers |
| Notifications | Notifications Laravel (canal `database`, `broadcast`, `mail` en option) | Standard, auditables |
| Tableau de bord | Vues matérialisées PostgreSQL rafraîchies toutes les 5 min | Lecture instantanée sans nouvelle base |
| Nouvelles dépendances | `laravel/reverb`, `laravel-echo` + `pusher-js` (front) | **À valider** (règle : pas de techno sans accord) |

---

## 3. Questions à trancher

1. **Heures ouvrées** du call center (ex. lun.–ven. 8 h–17 h, sam. 8 h–12 h) et **jours fériés** à appliquer.
2. **Cibles SLA** par priorité (proposition : critique 1 h / 4 h, haute 2 h / 8 h, normale 4 h / 24 h, basse 8 h / 72 h —
   première réponse / résolution, en heures ouvrées).
3. L'« attente d'un tiers » suspend-elle l'horloge ? (proposition : **non**).
4. Notifications **par e-mail** en plus de l'application ? (proposition : alertes SLA seulement).
5. Validation des dépendances temps réel (Reverb, Echo) et d'un **Redis** en production (déjà prévu par l'architecture).
