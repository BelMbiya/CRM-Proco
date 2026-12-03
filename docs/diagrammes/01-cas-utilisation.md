# Diagrammes de cas d'utilisation

> Les droits viennent de `api/app/Enums/Role.php` (matrice rôle → permissions) et des politiques.
> Un acteur hérite des cas des acteurs qu'il « étend » (flèche `-.->|hérite|`).
> Notation : acteur = rectangle arrondi, cas d'utilisation = ellipse (stade), `«include»` = toujours
> exécuté, `«extend»` = exécuté sous condition.

## 0. Acteurs et héritage des droits

```mermaid
flowchart BT
    agent["Agent<br/>clients, tickets de son équipe,<br/>appels de ses campagnes"]
    quality["Qualité<br/>lecture + conception questionnaires,<br/>exports, référentiel"]
    supervisor["Superviseur<br/>assignation, exports, référentiel,<br/>conception et pilotage des campagnes"]
    admin["Administrateur<br/>utilisateurs, paramètres, audit,<br/>toutes les permissions sauf rôles"]
    superadmin["Super administrateur<br/>toutes les permissions"]
    guest["Invité (non connecté)"]
    scheduler["Planificateur (système)"]
    worker["Worker de file (système)"]

    supervisor -.->|hérite| agent
    admin -.->|hérite| supervisor
    superadmin -.->|hérite| admin
```

## 1. Vue d'ensemble

```mermaid
flowchart LR
    guest["Invité"]
    agent["Agent"]
    supervisor["Superviseur"]
    quality["Qualité"]
    admin["Administrateur"]
    superadmin["Super admin"]
    system["Planificateur / Worker"]

    subgraph CRM["CRM Proco&Cie"]
        direction TB
        m0(["Accès et sécurité du compte"])
        m1(["Utilisateurs, rôles, audit, paramètres"])
        m2(["Clients"])
        m3(["Tickets"])
        m4(["Référentiel : catégories, équipes"])
        m5(["SLA, notifications, temps réel"])
        m6(["Pilotage : tableau de bord, activité, vues"])
        m7(["Questionnaires"])
        m8(["Campagnes et liste d'appels"])
        m9(["Poste d'appel"])
        m10(["Résultats, PV, exports"])
    end

    guest --- m0
    agent --- m0 & m2 & m3 & m5 & m6 & m9
    supervisor --- m4 & m7 & m8 & m10
    quality --- m4 & m7 & m8 & m10
    admin --- m1
    superadmin --- m1
    system --- m5 & m8 & m10
```

## 2. Accès et sécurité du compte

```mermaid
flowchart LR
    guest["Invité"]
    user["Utilisateur connecté<br/>(tous rôles)"]
    privileged["Rôle à privilèges<br/>(admin, super admin, superviseur)"]

    subgraph S["Accès et sécurité"]
        login(["Se connecter<br/>e-mail ou nom d'utilisateur"])
        challenge(["Répondre au défi 2FA<br/>TOTP ou code de secours"])
        accept(["Accepter une invitation<br/>et choisir son mot de passe"])
        enroll(["Activer la double authentification"])
        disable(["Désactiver la 2FA"])
        codes(["Régénérer les codes de secours"])
        password(["Changer son mot de passe"])
        sessions(["Voir ses sessions actives"])
        revoke(["Fermer une session / toutes les autres"])
        logout(["Se déconnecter"])
        hibp(["Refuser un mot de passe compromis<br/>HIBP, k-anonymat"])
        throttle(["Limiter les tentatives"])
        prefs(["Régler ses notifications"])
    end

    guest --- login & accept & first
    login -.->|"«extend» si 2FA active"| challenge
    login -.->|"«include»"| throttle
    accept -.->|"«include»"| hibp
    password -.->|"«include»"| hibp
    user --- enroll & disable & codes & password & sessions & revoke & logout & prefs
    privileged -.->|"doit enrôler la 2FA avant tout accès"| enroll
```

## 3. Administration : utilisateurs, rôles, paramètres, audit

```mermaid
flowchart LR
    admin["Administrateur"]
    superadmin["Super admin"]
    supervisor["Superviseur"]

    subgraph S["Administration"]
        listUsers(["Consulter les utilisateurs"])
        invite(["Créer un utilisateur<br/>mot de passe temporaire"])
        reset(["Réinitialiser un mot de passe"])
        first(["Choisir son mot de passe<br/>à la première connexion"])
        resend(["Renvoyer l'invitation"])
        editUser(["Modifier un utilisateur"])
        toggle(["Désactiver / réactiver un compte"])
        revokeAll(["Révoquer toutes ses sessions"])
        userActivity(["Voir l'historique d'un utilisateur"])
        roles(["Consulter les rôles et permissions"])
        editRoles(["Modifier les permissions d'un rôle"])
        settings(["Modifier les paramètres de l'entreprise<br/>nom, couleur, fuseau, préfixe, horaires,<br/>jours fériés, cibles SLA, langues"])
        logo(["Remplacer / retirer le logo"])
        audit(["Consulter le journal d'audit"])
        lastAdmin(["Protéger le dernier super admin"])
        mail(["Envoyer l'e-mail en file, après commit"])
    end

    supervisor --- listUsers
    admin --- listUsers & invite & reset & resend & editUser & toggle & revokeAll & userActivity & roles & settings & logo & audit
    superadmin --- editRoles
    invite -.->|"«include»"| mail
    resend -.->|"«include»"| mail
    toggle -.->|"«include»"| lastAdmin
    editRoles -.->|"«include»"| lastAdmin
```

## 4. Clients

```mermaid
flowchart LR
    agent["Agent"]

    subgraph S["Clients"]
        lookup(["Identifier l'appelant par son numéro<br/>tous formats, POST : jamais dans l'URL"])
        search(["Rechercher un client<br/>nom, e-mail, numéro"])
        view(["Consulter la fiche 360°<br/>coordonnées, langue, tickets"])
        create(["Créer une fiche"])
        update(["Modifier une fiche<br/>numéros, e-mail, notes, langue"])
        dedupe(["Refuser un numéro déjà attribué<br/>et proposer la fiche existante"])
        language(["Renseigner la langue préférée"])
    end

    agent --- lookup & search & view & create & update
    create -.->|"«include»"| dedupe
    update -.->|"«include»"| dedupe
    update -.->|"«extend»"| language
    lookup -.->|"«extend» si inconnu"| create
```

## 5. Tickets

```mermaid
flowchart LR
    agent["Agent"]
    supervisor["Superviseur"]
    system["Planificateur / Worker"]

    subgraph S["Tickets"]
        queue(["Consulter la file<br/>filtres dans l'URL, curseur"])
        create(["Créer un ticket<br/>idempotent"])
        view(["Consulter un ticket et sa chronologie"])
        claim(["Prendre un ticket libre"])
        assign(["Assigner / réorienter"])
        transition(["Faire évoluer le statut<br/>machine à états"])
        edit(["Modifier sujet, priorité, catégorie"])
        comment(["Commenter / note interne"])
        attach(["Joindre une pièce<br/>type et contenu vérifiés"])
        download(["Télécharger une pièce jointe"])
        pv(["Générer le PV du ticket<br/>PDF ou Excel"])
        export(["Exporter la file en Excel"])
        sla(["Calculer les échéances SLA"])
        notify(["Notifier et diffuser en temps réel"])
        ref(["Attribuer la référence atomique"])
    end

    agent --- queue & create & view & claim & transition & edit & comment & attach & download & pv
    supervisor --- assign & export
    create -.->|"«include»"| ref
    create -.->|"«include»"| sla
    transition -.->|"«include»"| sla
    assign -.->|"«include»"| notify
    comment -.->|"«include»"| notify
    transition -.->|"«include»"| notify
    system --- notify
```

## 6. Référentiel des tickets

```mermaid
flowchart LR
    supervisor["Superviseur / Qualité / Admin"]
    agent["Agent"]

    subgraph S["Référentiel"]
        cats(["Gérer les catégories<br/>arborescence, activation"])
        order(["Réordonner les catégories"])
        teams(["Gérer les équipes"])
        members(["Définir les membres d'une équipe"])
        link(["Rattacher catégories et équipes"])
        choose(["Choisir une catégorie<br/>filtrée par son équipe"])
    end

    supervisor --- cats & order & teams & members & link
    agent --- choose
    link -.->|"«include»"| choose
```

## 7. SLA, notifications et temps réel

```mermaid
flowchart LR
    agent["Agent / Superviseur"]
    scheduler["Planificateur"]
    worker["Worker de file"]

    subgraph S["SLA, notifications, temps réel"]
        escalate(["Escalader les tickets en retard<br/>chaque minute"])
        alert(["Alerter : échéance proche / dépassée"])
        inbox(["Consulter ses notifications"])
        read(["Marquer lu / tout lu"])
        seen(["Marquer un ticket vu"])
        prefs(["Choisir ses notifications"])
        live(["Voir les changements en direct"])
        broadcast(["Diffuser l'événement TicketChanged<br/>après commit, file high"])
    end

    scheduler --- escalate
    escalate -.->|"«include»"| alert
    worker --- broadcast
    agent --- inbox & read & seen & prefs & live
    broadcast -.->|"«include»"| live
```

## 8. Pilotage des tickets

```mermaid
flowchart LR
    agent["Agent"]
    supervisor["Superviseur"]

    subgraph S["Pilotage"]
        dashboard(["Tableau de bord<br/>sur son périmètre"])
        mine(["Mon activité"])
        agents(["Activité des agents de mon périmètre"])
        views(["Enregistrer / partager une vue de la file"])
        shortcuts(["Raccourcis clavier, palette Ctrl+K"])
    end

    agent --- dashboard & mine & views & shortcuts
    supervisor --- agents
```

## 9. Questionnaires et campagnes (conception, pilotage)

```mermaid
flowchart LR
    designer["Superviseur / Qualité / Admin"]
    worker["Worker de file"]
    scheduler["Planificateur"]

    subgraph S["Questionnaires et campagnes"]
        qCreate(["Créer un questionnaire"])
        qCompose(["Composer le brouillon<br/>modèles, ajout express, liste collée"])
        qSave(["Enregistrer le brouillon<br/>auto, verrou optimiste"])
        qPublish(["Publier une version figée"])
        qLink(["Lier une question à la fiche client<br/>langue préférée"])
        qTest(["Tester le formulaire"])
        cCreate(["Créer une campagne<br/>dates, plage, relances, équipes"])
        cLife(["Activer / mettre en pause / reprendre /<br/>terminer / archiver"])
        cImport(["Importer la liste d'appels<br/>CSV ou Excel"])
        cAdd(["Ajouter un numéro"])
        cProgress(["Suivre l'avancement"])
        recognize(["Reconnaître les clients connus<br/>et reprendre leur identité"])
    end

    designer --- qCreate & qCompose & qSave & qPublish & qLink & qTest & cCreate & cLife & cImport & cAdd & cProgress
    qCompose -.->|"«extend»"| qLink
    cImport -.->|"«include»"| recognize
    cAdd -.->|"«include»"| recognize
    worker --- cImport
```

## 10. Poste d'appel (agent)

```mermaid
flowchart LR
    agent["Agent d'une équipe<br/>de la campagne"]
    phone["Téléphone de l'agent<br/>hors CRM"]

    subgraph S["Poste d'appel"]
        next(["Appel suivant<br/>numéro réservé à lui seul"])
        dial(["Saisir un numéro<br/>hors liste ou donné par le client"])
        recognize(["Reconnaître le client<br/>identité, langue, dernières plaintes"])
        script(["Lire le script aux variables remplies"])
        answer(["Répondre au questionnaire<br/>touches 1 à 9, conditions"])
        guide(["Être guidé vers la question manquante"])
        ticket(["Créer la fiche / un ticket pendant l'appel"])
        finish(["Terminer l'appel<br/>issue, notes, rappel"])
        language(["Enregistrer la langue préférée sur la fiche"])
        register(["Ajouter le numéro appelé aux clients<br/>en arrière-plan"])
        release(["Rendre sans appeler"])
        callbacks(["Voir mes rappels"])
        history(["Voir mes appels et leurs PV"])
        window(["Vérifier la fenêtre d'appel<br/>dates, heures, fuseau"])
    end

    agent --- next & dial & answer & finish & release & callbacks & history
    agent -.->|"compose le numéro"| phone
    next -.->|"«include»"| window
    dial -.->|"«include»"| window
    next -.->|"«include»"| recognize
    dial -.->|"«include»"| recognize
    recognize -.->|"«include»"| script
    answer -.->|"«extend»"| guide
    answer -.->|"«extend» préoccupation"| ticket
    finish -.->|"«extend» question liée"| language
    finish -.->|"«include» sauf faux numéro"| register
```

## 11. Résultats, PV et exports

```mermaid
flowchart LR
    agent["Agent"]
    manager["Superviseur / Qualité / Admin"]
    worker["Worker de file"]
    scheduler["Planificateur"]

    subgraph S["Résultats"]
        mine(["Historique de mes appels"])
        all(["Historique de tous les appels<br/>filtres période, agent, issue"])
        report(["Rapport : issues, réponses par question,<br/>productivité par agent"])
        stats(["Statistiques par campagne et par agent<br/>période, filtres croisés"])
        myStats(["Mes statistiques d'appels"])
        statsExport(["Exporter les statistiques<br/>Excel ou PDF"])
        pv(["PV d'un appel<br/>PDF ou Excel"])
        book(["Recueil PDF des appels filtrés"])
        excel(["Exporter tous les PV en un Excel<br/>agent : ses appels"])
        build(["Construire le fichier Excel"])
        purge(["Purger les exports expirés"])
        trace(["Tracer la génération dans l'audit"])
    end

    agent --- mine & myStats & pv & excel
    myStats -.->|"«extend»"| statsExport
    stats -.->|"«extend»"| statsExport
    manager --- all & report & stats & pv & book & excel
    pv -.->|"«include»"| trace
    book -.->|"«include»"| trace
    excel -.->|"«include»"| build
    worker --- build
    scheduler --- purge
```
