# Guides vidéo du CRM

Vidéos courtes (30 à 60 s), une par opération importante, avec voix off et sous-titres « Étape n ».
Elles remplacent la lecture du PDF de présentation pour la prise en main.

**Dans le CRM** : menu **Aide → Guides vidéo** (`/guide`, aussi via Ctrl+K « aide », « tutoriel »). Chaque utilisateur
ne voit que les guides des opérations que son rôle permet ; chapitres cliquables et sous-titres français.

Fichiers : `web/public/videos/guide/{slug}.mp4` (vidéo), `.vtt` (sous-titres), `.jpg` (vignette) ;
`web/src/features/guide/guides.json` (durées, chapitres) est produit en même temps que les vidéos.

| # | Vidéo | Pour qui | Ce qu'on y apprend |
|---|---|---|---|
| 1 | [Se connecter et sécuriser son compte](../../web/public/videos/guide/01-se-connecter.mp4) | Tous | Connexion par identifiant ou e-mail, double authentification, mot de passe temporaire, codes de récupération, sessions |
| 2 | [Enregistrer une plainte pendant l'appel](../../web/public/videos/guide/02-enregistrer-une-plainte.mp4) | Agents | Numéro de l'appelant, client connu (fiche, plaintes en cours, éviter les doublons), numéro inconnu (création de la fiche), catégorie et sous-catégorie, canal, priorité, objet et description, référence, équipe et échéance — 14 étapes |
| 3 | [Traiter un ticket](../../web/public/videos/guide/03-traiter-un-ticket.mp4) | Agents, superviseurs | Onglets de la file, recherche et filtres, statuts, vues enregistrées, prise en charge, démarrage, échange client et note interne, chronologie, attente du client (délai suspendu), résolution, délai tenu, réouverture, PV, clôture — 19 étapes |
| 4 | [Trouver vite : Ctrl+K, recherche et notifications](../../web/public/videos/guide/04-trouver-vite.mp4) | Tous | Palette de commandes, recherche dans la file, cloche |
| 5 | [Consulter une fiche client](../../web/public/videos/guide/05-fiche-client.mp4) | Agents | Coordonnées, plaintes en cours, historique, nouveau ticket rattaché |
| 6 | [Passer les appels d'une campagne](../../web/public/videos/guide/06-poste-d-appel.mp4) | Agents de campagne | Ma base, appel suivant, accroche et questions, issue proposée, rappels, appels hors base (client du CRM ou numéro saisi), PV, enchaînement automatique — 14 étapes |
| 7 | [Piloter une campagne et suivre ses résultats](../../web/public/videos/guide/07-piloter-une-campagne.mp4) | Superviseurs | Liste d'appels et import, règles, test du questionnaire, statistiques et export |
| 8 | [Concevoir un questionnaire d'appel](../../web/public/videos/guide/08-concevoir-un-questionnaire.mp4) | Superviseurs, qualité | Rôles, création, brouillon enregistré, accroche et variables, types de réponse, effets des choix (fin, rappel, ticket, hors cible), ajout rapide, coller une liste, conditions d'affichage, consigne, modèles, aperçu agent, publication et versions — 17 étapes |
| 9 | [Suivre l'activité : le tableau de bord](../../web/public/videos/guide/09-tableau-de-bord.mp4) | Superviseurs | Période et filtres, indicateurs, respect des délais, activité quotidienne |
| 10 | [Créer un compte utilisateur](../../web/public/videos/guide/10-creer-un-utilisateur.mp4) | Administrateurs | Création, rôle, mot de passe temporaire |
| 11 | [Répartir la liste d'appels entre les agents](../../web/public/videos/guide/11-repartir-les-bases.mp4) | Superviseurs | Import avec attribution, bases de chaque agent, numéros non attribués, Répartir (parts égales) ou Équilibrer, aperçu — 9 étapes |
| 14 | [Résultats d'une campagne : le détail d'une question](../../web/public/videos/guide/14-detail-d-une-question.mp4) | Superviseurs, qualité | Filtres des résultats, détail d'une question (répartition, NPS, moyenne, médiane), navigation ← → |
| 15 | [Supervision : lire les données détaillées](../../web/public/videos/guide/15-donnees-detaillees.mp4) | Administrateurs | Période 24 h / 7 jours, fenêtre « Données détaillées » : total, moyenne, pic, tri, export CSV |

Format : MP4 (H.264 + AAC, « faststart » : lecture immédiate pendant le téléchargement), 1920 × 1080,
lisible partout (navigateur, Windows, téléphone).

⚠️ Fichiers statiques servis sans authentification (comme le logo) : les captures montrent des données de
**démonstration**. Ne jamais refaire ces vidéos à partir de données réelles de clients.

**Fabrication** : réalisées à partir des captures réelles du PDF de présentation
(`docs/presentation/presentation-crm-proco.pdf`), voix française de synthèse (Windows « Hortense »).
Les données personnelles visibles sur une capture sont floutées.

Guides 02, 03, 06, 08, 11, 14 et 15 : captures **réelles** de l'application (Edge piloté, 1920 × 1080, densité ×2, thème clair),
puis rendu par `docs/guides-video/fabrication/render.py` à partir d'un scénario
`docs/guides-video/fabrication/scenes/{slug}.json` (cible encadrée, légende « Étape n », voix off, sous-titres,
vignette, mise à jour de `guides.json`). Option `--essai` : rendu dans un dossier temporaire, sans toucher l'application.
Chaque nouveau guide doit aussi recevoir son public et sa permission dans `web/src/features/guide/model.ts`
(un test échoue sinon). Pour mettre à jour une vidéo après une
évolution de l'écran : nouvelle capture, puis nouveau rendu de la seule vidéo concernée.

**Voix off personnelle.** `python docs/guides-video/fabrication/record.py docs/guides-video/fabrication/scenes/{slug}.json`
enregistre la narration au micro, étape par étape (Entrée pour démarrer puis arrêter ; `r` refaire, `e` écouter,
`q` quitter ; reprise là où l'on s'est arrêté, `--etape N` pour refaire une étape, `--tout` pour tout refaire).
Les prises vont dans `docs/guides-video/voix/{slug}/` (non versionné) ; au rendu suivant, `render.py` les nettoie
(silences, volume homogène) et les utilise à la place de la voix de synthèse, étape par étape. `--synthese` force la voix
de synthèse. ffmpeg : variable `FFMPEG`, sinon le PATH, sinon `fabrication/.outils/ffmpeg.exe` (non versionné).
Chaque rendu inscrit une empreinte (`version`) dans `guides.json` : l'application l'ajoute à l'adresse des fichiers,
si bien qu'une vidéo refaite n'est jamais servie depuis le cache du navigateur.
