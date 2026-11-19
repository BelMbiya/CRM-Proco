# Rapport de fin de phase 0 — API

> Périmètre : US-0.0 à US-0.11 (partie API). 321 tests Pest sur PostgreSQL 17, Larastan niveau 8 sans erreur,
> Pint conforme, `composer audit` sans vulnérabilité. Interface Next.js : non commencée.

---

## 1. Fonctionnalités livrées

| Story | Points d'entrée `/v1` | Garanties clés |
|---|---|---|
| US-0.0 Contrat | toutes | Erreurs RFC 9457 partout (y compris hors `/v1`, aucune page HTML), CORS strict, OpenAPI généré |
| US-0.1 Connexion | `auth/login`, `auth/logout`, `auth/me` | E-mail ou username, anti force brute (IP + compte), anti énumération, session régénérée |
| US-0.2 2FA | `auth/two-factor[/confirm|/challenge]` | TOTP anti-rejeu (compare-and-set), codes de récupération sous verrou, obligatoire selon le rôle |
| US-0.3 Invitations | `users`, `users/{id}/invitation`, `invitations/accept` | Jeton haché, 48 h, usage unique, e-mail en file après commit |
| US-0.4 Mots de passe | `auth/password` | Argon2id, 12–128, HIBP k-anonymat (3 s puis repli journalisé), autres sessions révoquées |
| US-0.5 Utilisateurs | `users[/{id}]`, `activate`, `deactivate`, `activity` | Filtres en liste blanche, hiérarchie des rôles, dernier Super Admin protégé, pas de N+1 |
| US-0.6 Rôles | `roles`, `permissions`, `roles/{nom}/permissions` | Super Admin seul, cache des droits invalidé après commit |
| US-0.7 Audit | `audit-logs[/{id}]` | Lecture seule (405), filtres indexés, ajout seul garanti par trigger |
| US-0.8 Sessions | `auth/sessions[/{id}]`, `users/{id}/sessions/revoke` | Identifiant brut jamais exposé (HMAC), 30 min d'inactivité |
| US-0.9 Paramètres | `branding`, `settings`, `settings/logo` | Contraste WCAG AA, logo vérifié sur ses octets, SVG assaini, cache |
| US-0.10 (API) | — | Messages en français, complétude testée contre Laravel |
| US-0.11 Durcissement | — | Démarrage HTTP refusé en production si configuration dangereuse ; `crm:check-production` |

---

## 2. Design patterns

| Pattern | Rôle | Fichiers |
|---|---|---|
| **Command** | Une opération métier = un objet testable, réutilisable (HTTP, console, job) | `app/Actions/**` |
| **Observer** | L'authentification ne connaît pas l'audit | `app/Events/Auth/*`, `app/Listeners/Auth/RecordAuthenticationAudit.php` |
| **Decorator** | Cache transparent des paramètres | `app/Infrastructure/Settings/CachedSettingsRepository.php` |
| **Repository** (ciblé) | Abstraction du stockage des paramètres uniquement | `app/Contracts/SettingsRepository.php`, `app/Infrastructure/Settings/EloquentSettingsRepository.php` |
| **Builder** | Requêtes de liste construites depuis des filtres en liste blanche | `app/Queries/Users/UserIndexQuery.php`, `app/Queries/Audit/AuditLogQuery.php` |
| **Adapter** | Service tiers isolé (délai, repli) | `app/Infrastructure/Security/HibpPasswordVerifier.php` |
| **Template / Presenter** | Mise en forme API séparée du stockage | `app/Http/Resources/**`, `app/Http/Resources/Settings/SettingsPresenter.php` |
| **DTO** | Contrats typés entre couches | `app/Data/**` |
| **Value Object** (léger) | Résumé immuable d'un user-agent | `app/Support/UserAgentSummary.php` |
| **Policy** | Autorisation par ressource | `app/Policies/*` |
| **Compare-and-Set** | Anti-rejeu TOTP sans verrou long | `app/Services/Auth/TwoFactorAuthenticator.php` |
| **Guard** (invariant) | « Il reste un Super Admin actif » sous verrou | `app/Services/Users/LastSuperAdminGuard.php` |

---

## 3. Principes SOLID

| Principe | Application | Bénéfice |
|---|---|---|
| **S** — responsabilité unique | `AttemptLogin` vérifie, `SessionAuthenticator` ouvre la session, `LoginThrottle` limite ; contrôleurs sans logique métier | Chaque règle se teste et se modifie isolément |
| **O** — ouvert/fermé | Permissions, rôles et paramètres définis par des énumérations ; nouveaux types d'erreur via `ProblemException` | Ajouter une permission ou un paramètre ne modifie aucune classe existante |
| **L** — substitution | `CachedSettingsRepository` et `EloquentSettingsRepository` interchangeables derrière `SettingsRepository` | Le cache peut être retiré ou remplacé sans toucher aux appelants |
| **I** — interfaces ciblées | `SettingsRepository` limité à `all/get/put` | Aucune dépendance inutile |
| **D** — inversion des dépendances | Injection de `Hasher`, `RateLimiter`, `UncompromisedVerifier`, `SettingsRepository` ; composition dans `SettingsServiceProvider` | Tests sans réseau, implémentations remplaçables |

---

## 4. Écarts et dettes connues

- **TDD** : pour les traductions (US-0.10), l'implémentation a précédé le test ; le test de complétude est désormais en place.
- **Champ « équipe »** (US-0.3, US-0.5) : reporté en phase 1 avec le module Équipes.
- **Concurrence** : les courses sont testées par simulation (état périmé) ; une campagne de charge réelle est prévue en phase 3.
- **Logo SVG** : servi en statique par le serveur web ; ajouter en production l'en-tête `Content-Security-Policy: default-src 'none'` sur `/images/` (configuration Nginx, phase 3).
- **Sessions** : stockées dans PostgreSQL (écriture par requête) ; à surveiller sous charge, alternative Redis + index secondaire si nécessaire.
