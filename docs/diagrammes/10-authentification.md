# Séquences — Authentification et sécurité du compte

Code : `SessionController`, `TwoFactorController`, `PasswordController`, `ActiveSessionController`,
actions `AttemptLogin`, `VerifyTwoFactorChallenge`, `StartTwoFactorEnrollment`,
`ConfirmTwoFactorEnrollment`, `ChangePassword`, services `LoginThrottle`, `SessionAuthenticator`,
`TwoFactorChallenge`, `SessionRevoker`.

## 1. Connexion (e-mail ou nom d'utilisateur), avec ou sans 2FA

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur (Next.js)
    participant A as API /v1
    participant T as LoginThrottle
    participant L as AttemptLogin
    participant C as TwoFactorChallenge
    participant DB as PostgreSQL

    U->>W: Saisit identifiant + mot de passe
    W->>A: GET /sanctum/csrf-cookie
    A-->>W: Cookie XSRF-TOKEN
    W->>A: POST /auth/login {login, password} + X-XSRF-TOKEN
    A->>L: handle(credentials normalisées)
    L->>T: ensureNotThrottled(identifiant, IP)
    alt Trop de tentatives
        T-->>A: 429 Too Many Requests (Retry-After)
        A-->>W: 429 problem+json
    else Autorisé
        L->>DB: Utilisateur par e-mail OU username (actif)
        L->>L: Hash::check Argon2id (temps constant)
        alt Identifiants invalides ou compte inactif
            L->>T: recordFailure()
            L-->>A: Événement LoginFailed (audit auth.login.failed) puis 422 générique
            A-->>W: 422 « Identifiants invalides » (pas d'énumération)
        else Valides
            L->>T: clear()
            alt 2FA activée
                A->>C: begin() : régénère la session, mémorise l'utilisateur en attente
                A-->>W: 200 {two_factor_required: true}
                W-->>U: Écran du code à 6 chiffres
            else Pas de 2FA
                A->>A: SessionAuthenticator.login() : régénère la session (anti-fixation), audit auth.login.succeeded
                A-->>W: 204 + cookie de session HttpOnly
                W->>A: GET /auth/me
                A-->>W: Profil, rôles, permissions
                opt Rôle à privilèges sans 2FA
                    W-->>U: Redirection forcée vers l'enrôlement 2FA
                end
            end
        end
    end
```

## 2. Défi 2FA (TOTP ou code de secours)

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur
    participant A as API
    participant C as TwoFactorChallenge
    participant V as VerifyTwoFactorChallenge
    participant DB as PostgreSQL
    participant Au as Audit

    U->>W: Saisit le code de l'application d'authentification
    W->>A: POST /auth/two-factor/challenge {code} ou {recovery_code}
    A->>C: pendingUser() (session, durée limitée)
    alt Aucun défi en cours ou expiré
        A-->>W: 422
    else Défi valide
        A->>V: handle(user, code)
        alt Code TOTP
            V->>V: Vérifie la fenêtre de temps
            V->>DB: verifyKeyNewer contre two_factor_last_timestep (anti-rejeu)
            alt Déjà utilisé ou faux
                V-->>A: 422 « Code invalide »
            else Valide
                V->>DB: UPDATE conditionnel du dernier pas (WHERE pas précédent inférieur)
            end
        else Code de secours
            V->>DB: Retire le code utilisé (usage unique, codes chiffrés en base)
            V->>Au: auth.two_factor.recovery_code_used (codes restants)
        end
        A->>A: SessionAuthenticator.login() + C.clear()
        A-->>W: 204 + session authentifiée
    end
```

## 3. Enrôlement 2FA (activer, confirmer, codes de secours)

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur
    participant A as API
    participant S as StartTwoFactorEnrollment
    participant F as ConfirmTwoFactorEnrollment
    participant DB as PostgreSQL

    U->>W: Ouvre Sécurité, Double authentification
    W->>A: POST /auth/two-factor
    A->>S: Génère un secret (chiffré en base, non confirmé)
    S->>DB: two_factor_secret
    A-->>W: URI otpauth + QR (SVG)
    U->>W: Scanne le QR, saisit le premier code
    W->>A: POST /auth/two-factor/confirm {code}
    A->>F: Vérifie le code contre le secret
    alt Code faux
        A-->>W: 422
    else Correct
        F->>DB: two_factor_confirmed_at, 8 codes de secours (chiffrés)
        F-->>A: Audit auth.two_factor.enabled
        A-->>W: 200 codes de secours (affichés UNE fois)
    end
    opt Plus tard
        U->>W: Régénérer les codes
        W->>A: POST /auth/two-factor/recovery-codes {password}
        A-->>W: Nouveaux codes, anciens invalidés (audit auth.two_factor.recovery_codes_regenerated)
        U->>W: Désactiver la 2FA
        W->>A: DELETE /auth/two-factor {password}
        A-->>W: 204, audit auth.two_factor.disabled (refusé si le rôle l'impose)
    end
```

## 4. Changer son mot de passe

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur
    participant A as API
    participant P as ChangePassword
    participant H as HIBP (k-anonymat)
    participant DB as PostgreSQL
    participant R as SessionRevoker

    U->>W: Mot de passe actuel + nouveau
    W->>A: PUT /auth/password (limité en débit)
    A->>A: Règles : longueur, actuel exact, différent
    A->>H: Préfixe SHA-1 sur 5 caractères seulement
    H-->>A: Suffixes compromis
    alt Mot de passe compromis ou règle non respectée
        A-->>W: 422 sous le champ concerné
    else Accepté
        A->>P: handle()
        P->>DB: Hash Argon2id
        P->>R: revokeOthers() : ferme les AUTRES sessions
        P-->>A: Audit auth.password.changed (sessions fermées)
        A-->>W: 204
    end
```

## 5. Sessions actives et déconnexion

```mermaid
sequenceDiagram
    autonumber
    actor U as Utilisateur
    participant W as Navigateur
    participant A as API
    participant DB as PostgreSQL (sessions)

    U->>W: Ouvre Mes sessions
    W->>A: GET /auth/sessions
    A->>DB: Sessions de l'utilisateur
    A-->>W: Appareil résumé, adresse IP, dernière activité, session courante
    alt Fermer une session
        W->>A: DELETE /auth/sessions/{id}
        A->>DB: Supprime si elle lui appartient (404 sinon), audit auth.session.revoked
    else Fermer toutes les autres
        W->>A: POST /auth/sessions/revoke-others {password}
        A->>DB: Supprime toutes sauf la courante, audit auth.sessions.revoked_others
    end
    A-->>W: 204
    U->>W: Se déconnecter
    W->>A: POST /auth/logout
    A->>A: Invalide la session, régénère le jeton CSRF, audit auth.logout
    W->>W: Efface les brouillons locaux (crm:draft:*)
    A-->>W: 204
    W-->>U: Page de connexion
```
