# Phase 0 — Socle : user stories et critères d'acceptation

> Statut : **validé** le 2026-11-19. Avancement (API, PostgreSQL 17) : **US-0.0 à US-0.11 livrées et testées**
> (321 tests) — pour US-0.10, seule la partie API (messages en français) ; l'interface Next.js reste à faire.
> Commandes : `crm:create-super-admin`, `crm:check-production`.
> Reporté en phase 1 (avec le module Équipes) : le champ « équipe » cité dans US-0.3 et US-0.5.
> Connexion par e-mail **ou** username (champ `login`).
> Chaque story liste ses critères (✅), ses scénarios d'abus (🛡️) et de concurrence (⚡),
> qui deviennent des tests Pest (API, `api/tests`) et Vitest (interface, `web/src`).
> Architecture : Next.js (`web/`) ↔ API Laravel `/v1` (`api/`), authentification Sanctum par cookie.

---

## US-0.0 — Contrat d'API et client typé
*En tant que développeur, je veux que l'interface et l'API partagent un contrat unique pour qu'aucune divergence n'atteigne la production.*

- ✅ Toutes les routes métier sont sous `/v1` ; la documentation OpenAPI est générée depuis le code (accessible en développement uniquement).
- ✅ Les types TypeScript du front sont générés depuis l'OpenAPI ; un champ renommé côté API fait échouer `tsc`.
- ✅ Toute erreur suit RFC 9457 (`application/problem+json`), y compris 401, 403, 404, 419, 422, 429, 500.
- ✅ Le client HTTP du front gère en un seul point : jeton XSRF, 401/419 → retour à la connexion, 422 → erreurs par champ.
- 🛡️ Origine non autorisée → requête CORS refusée.
- 🛡️ En production, aucune trace d'exception ni chemin de fichier dans une réponse d'erreur.
- 🛡️ Paramètre de filtre ou de tri inconnu → 400 (liste blanche).

## US-0.1 — Connexion sécurisée
*En tant qu'utilisateur, je veux me connecter avec mon e-mail et mon mot de passe pour accéder au CRM.*

- ✅ Le front récupère le cookie XSRF (`/sanctum/csrf-cookie`) puis appelle `POST /v1/auth/login`.
- ✅ Identifiants valides + compte actif → 204, session régénérée, cookie `HttpOnly`.
- ✅ `GET /v1/auth/me` renvoie l'utilisateur, son rôle et ses permissions (pour adapter l'UI ; le serveur reste seul juge).
- ✅ Aucun jeton n'est jamais stocké dans `localStorage` ni accessible au JavaScript.
- ✅ Identifiants invalides → message générique « Identifiants incorrects » (ne révèle pas si l'e-mail existe).
- ✅ Compte désactivé → refus avec le même message générique ; tentative journalisée.
- ✅ Connexion réussie et échouée enregistrées dans l'audit (IP, user-agent).
- 🛡️ 5 échecs/minute pour un couple e-mail + IP → HTTP 429 ; 20 échecs/heure → compte verrouillé 15 min.
- 🛡️ Fixation de session : l'identifiant de session change après connexion.
- 🛡️ Requête POST sans jeton CSRF → 419.

## US-0.2 — Double authentification (TOTP)
*En tant qu'Admin ou Superviseur, je dois activer la 2FA pour protéger les comptes à privilèges.*

- ✅ Admin/Superviseur sans 2FA → toute route métier répond 403 `two-factor-enrollment-required` ; seuls profil, déconnexion et enrôlement restent accessibles.
- ✅ Enrôlement : QR code + confirmation par un premier code valide + 8 codes de récupération affichés une seule fois.
- ✅ Connexion d'un compte 2FA : le mot de passe correct renvoie `two_factor_required` ; la session n'est ouverte qu'après un code TOTP ou un code de récupération valide (défi valable 5 min).
- ✅ Agent : 2FA facultative mais disponible ; désactivation possible avec le mot de passe. Interdite pour un rôle qui l'exige.
- ✅ Un code de récupération est à usage unique.
- 🛡️ 5 codes invalides → 429.
- 🛡️ Secret 2FA et codes de récupération stockés chiffrés.
- 🛡️ Accès direct à une URL protégée entre l'étape mot de passe et l'étape 2FA → refusé.
- 🛡️ Un code TOTP déjà utilisé ne peut pas être rejoué.
- ⚡ Le même code TOTP envoyé deux fois **en parallèle** n'est accepté qu'une fois (compare-and-set atomique).
- ⚡ Le même code de récupération consommé en parallèle n'est accepté qu'une fois (verrou de ligne).

## US-0.3 — Invitation d'utilisateur (pas d'inscription publique)
*En tant qu'Admin, je veux inviter un collaborateur pour qu'il définisse lui-même son mot de passe.*

- ✅ La route d'inscription publique n'existe pas (404).
- ✅ L'admin saisit nom, e-mail, rôle, équipe → e-mail d'invitation avec lien signé valable 48 h.
- ✅ Le lien permet de définir un mot de passe une seule fois, puis expire.
- ✅ L'admin peut renvoyer une invitation (l'ancien lien devient invalide).
- 🛡️ Lien modifié ou expiré → 403.
- 🛡️ E-mail déjà utilisé → refus, sans fuite d'information vers un non-admin.
- 🛡️ Un admin ne peut pas inviter avec un rôle supérieur au sien ; un agent ne peut pas inviter (403).
- ⚡ L'e-mail est envoyé **par la file d'attente, après validation de la transaction** : la réponse de l'API n'attend pas le serveur SMTP.
- ⚡ Le même lien soumis deux fois en parallèle n'active le compte qu'une fois.

## US-0.4 — Politique de mot de passe
*En tant que responsable sécurité, je veux des mots de passe robustes.*

- ✅ Minimum 12 caractères, différent de l'e-mail et du nom.
- ✅ Refus des mots de passe connus comme compromis (vérification HIBP par k-anonymat : seuls les 5 premiers caractères du hash SHA-1 sont envoyés).
- ✅ Changement de mot de passe (avec le mot de passe actuel) → toutes les autres sessions de l'utilisateur sont révoquées ; la session courante reste ouverte.
- 🛡️ Mot de passe jamais journalisé, jamais renvoyé dans une réponse.
- 🛡️ Tentatives de mot de passe actuel limitées (anti-force brute sur une session volée).
- ⚡ Service HIBP lent ou indisponible : délai maximal de 3 s, puis acceptation contrôlée et journalisée (le service tiers ne bloque jamais la plateforme).

## US-0.5 — Gestion des utilisateurs
*En tant qu'Admin, je veux gérer les comptes et voir ce que chacun fait.*

- ✅ Liste paginée, recherche (nom, e-mail), filtres (rôle, équipe, statut).
- ✅ Modification du nom, rôle, équipe ; désactivation / réactivation.
- ✅ Désactivation → sessions de l'utilisateur révoquées immédiatement.
- ✅ Fiche utilisateur : journal de ses actions (depuis l'audit).
- ✅ Pas de suppression physique : désactivation (préserve l'historique des tickets).
- 🛡️ Un admin ne peut ni se désactiver ni retirer son propre rôle.
- 🛡️ Un admin ne peut pas attribuer un rôle supérieur au sien (Super Admin réservé au Super Admin).
- 🛡️ Un agent qui appelle les routes de gestion → 403, tentative journalisée.
- 🛡️ Mass assignment : champ `role` ou `is_active` injecté dans le formulaire de profil → ignoré.

## US-0.6 — Rôles et permissions
*En tant que Super Admin, je veux définir précisément qui peut faire quoi.*

- ✅ Rôles initiaux : Super Admin, Admin, Superviseur, Agent, Qualité (lecture seule).
- ✅ Écran matrice rôles × permissions (permissions groupées par module).
- ✅ Seul le Super Admin modifie la matrice ; chaque modification est auditée (avant/après).
- ✅ Le menu et les boutons reflètent les permissions ; **le serveur refuse indépendamment de l'UI**.
- 🛡️ Le rôle Super Admin ne peut pas perdre son dernier titulaire.

## US-0.7 — Journal d'audit
*En tant qu'Admin ou Qualité, je veux consulter l'historique des opérations sensibles.*

- ✅ Événements tracés : connexion / échec / déconnexion, création / modification / désactivation d'utilisateur, changement de rôle ou de permission, changement de paramètres.
- ✅ Chaque entrée : acteur, action, cible, valeurs avant/après, IP, user-agent, date.
- ✅ Écran de consultation filtrable (période, acteur, action).
- ✅ Aucune route ni méthode de modèle ne permet de modifier ou supprimer une entrée.
- 🛡️ Tentative `update()` / `delete()` sur un modèle d'audit → exception.
- 🛡️ Données sensibles (mot de passe, secret 2FA) jamais présentes dans avant/après.

## US-0.8 — Sessions actives
*En tant qu'utilisateur, je veux voir mes sessions ouvertes et en fermer une.*

- ✅ Liste : appareil / navigateur, IP, dernière activité, session courante signalée.
- ✅ Révocation d'une session ou de toutes les autres.
- ✅ Un Admin peut révoquer toutes les sessions d'un utilisateur.
- ✅ Expiration après 30 min d'inactivité (paramétrable).

## US-0.9 — Paramètres entreprise
*En tant qu'Admin, je veux adapter le CRM à l'entreprise sans toucher au code.*

- ✅ Nom, logo, couleur primaire, fuseau horaire, préfixe de référence ticket (`PRC`).
- ✅ Couleur primaire appliquée au design system avec contraste vérifié (AA) — refus si illisible.
- ✅ Logo : PNG/SVG/WebP ≤ 1 Mo ; SVG assaini (scripts retirés).
- 🛡️ Upload d'un fichier exécutable renommé en `.png` → refusé (MIME réel vérifié).

## US-0.10 — Shell applicatif et design system
*En tant qu'agent, je veux une interface rapide et lisible toute la journée.*

- ✅ Jetons (couleurs, typographie, espacements, rayons, ombres) en clair et sombre.
- ✅ Composants de base : Button, Input, Select, Badge, Table, Dialog, Toast, EmptyState, Skeleton.
- ✅ Barre latérale filtrée par permissions, palette `Ctrl+K` (navigation en phase 0, actions en phase 1).
- ✅ Navigation clavier complète, focus visible, contraste AA.
- ✅ Utilisable dès 1280 px (poste agent) et lisible sur tablette.

## US-0.11 — Durcissement
- ✅ En-têtes : CSP avec nonce, HSTS (prod), `X-Frame-Options: DENY`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`.
- ✅ Cookies `Secure` (prod), `HttpOnly`, `SameSite=Lax`.
- ✅ Démarrage en production refusé si `APP_DEBUG=true` ou `APP_KEY` absent.
- ✅ Pages d'erreur 403/404/419/429/500 sans détail technique.
- 🛡️ Test automatisé vérifiant la présence des en-têtes sur chaque type de réponse.

## US-0.10 — Création avec mot de passe temporaire (remplace l'invitation par e-mail, 2026-12-03)

*En tant qu'administrateur, je crée un compte et remets moi-même ses identifiants ; en tant que
collaborateur, je choisis mon mot de passe à la première connexion.*

- ✅ Création : mot de passe temporaire généré (4 × 4 caractères sans ambiguïté, ≈ 92 bits), montré **une seule
  fois** (copier), valable **72 h**, jamais stocké en clair ni journalisé ; aucun e-mail.
- ✅ Première connexion : seul le formulaire « Choisir mon mot de passe » est accessible (403
  `password-change-required` partout ailleurs, y compris l'enrôlement 2FA) ; nouveau mot de passe conforme à la
  politique et différent du temporaire ; autres sessions fermées ; puis 2FA si le rôle l'exige.
- ✅ Réinitialisation par un administrateur (fiche utilisateur) : nouveau temporaire, sessions fermées, invitation
  en attente supprimée ; jamais sur soi-même ni sur un rang supérieur ; 10 par minute.
- ✅ Compatibilité : comptes existants inchangés ; liens d'invitation déjà envoyés acceptés jusqu'à expiration.
- 🛡️ Tests : mot de passe imposé par la requête ignoré, temporaire expiré refusé à la connexion, aucun mot de passe
  dans l'audit ni dans les lectures suivantes, accès hors droit refusé.
