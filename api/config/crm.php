<?php

/*
 * Paramètres techniques propres au CRM (les paramètres métier — marque, SLA… — sont en base).
 */

return [

    // Préfixe des URI `type` des erreurs RFC 9457.
    // Version affichée par l'écran Supervision (posée par le script de déploiement : tag ou commit).
    'version' => (string) env('APP_VERSION', 'dev'),

    'problem_base_uri' => env('CRM_PROBLEM_BASE_URI', 'https://crm.local/problems'),

    // URL du front Next.js (CORS, liens d'invitation).
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),

    // Volumes contrôlés par « Espace disque » EN PLUS de celui de l'application : « libellé=chemin »,
    // séparés par des virgules. Seul le libellé est affiché (jamais le chemin du serveur).
    // Ex. pile WSL : « Disque D:=/mnt/d » (le disque virtuel d'Ubuntu est un fichier posé sur D:).
    'disk_check_paths' => (static function (string $raw): array {
        $volumes = [];
        foreach (array_filter(array_map('trim', explode(',', $raw))) as $entry) {
            [$label, $path] = str_contains($entry, '=') ? array_map('trim', explode('=', $entry, 2)) : ['', $entry];
            $volumes[$label !== '' ? $label : 'Volume '.(count($volumes) + 1)] = $path;
        }

        return $volumes;
    })((string) env('CRM_DISK_CHECK_PATHS', '')),

    // IP des reverse proxies de confiance, séparées par des virgules (vide = aucun).
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    'auth' => [
        // Tentatives de connexion par couple e-mail + IP, par minute.
        'max_attempts_per_minute' => (int) env('CRM_LOGIN_MAX_ATTEMPTS', 5),
        // Échecs par compte (toutes IP confondues) sur une heure avant verrouillage.
        'lockout_threshold' => (int) env('CRM_LOGIN_LOCKOUT_THRESHOLD', 20),
        'lockout_minutes' => (int) env('CRM_LOGIN_LOCKOUT_MINUTES', 15),
    ],

    'two_factor' => [
        // Nom affiché dans l'application d'authentification (Google Authenticator, Authy…).
        'issuer' => env('CRM_TWO_FACTOR_ISSUER', env('APP_NAME', 'CRM')),
        // Durée de validité de l'étape « code » après un mot de passe correct.
        'challenge_ttl_seconds' => (int) env('CRM_TWO_FACTOR_CHALLENGE_TTL', 300),
        'recovery_codes' => 8,
    ],

    'phone' => [
        // Pays appliqué aux numéros saisis au format national (ex. « 081… » → +243 81…). ISO 3166-1.
        'default_region' => strtoupper((string) env('CRM_PHONE_DEFAULT_REGION', 'CD')),
        // Nombre maximal de numéros par fiche client.
        'max_per_customer' => 5,
    ],

    'tickets' => [
        // Un ticket résolu peut être rouvert pendant ce délai ; au-delà, nouveau ticket lié.
        'reopen_window_days' => (int) env('CRM_TICKET_REOPEN_DAYS', 7),
        // Export Excel : au-delà de ce nombre de lignes, préparation en arrière-plan (file « low »).
        'export_sync_limit' => (int) env('CRM_TICKET_EXPORT_SYNC_LIMIT', 2000),
        // Durée de vie d'un fichier d'export (lien privé), en heures.
        'export_ttl_hours' => (int) env('CRM_TICKET_EXPORT_TTL_HOURS', 24),
    ],

    'invitations' => [
        'ttl_hours' => (int) env('CRM_INVITATION_TTL_HOURS', 48),
    ],

    /*
     * Garde-fous PostgreSQL appliqués à chaque connexion (en millisecondes, 0 = désactivé).
     *  - statement_timeout : une requête trop longue est interrompue au lieu de monopoliser un worker ;
     *  - lock_timeout : une requête qui attend un verrou échoue vite au lieu de bloquer en chaîne ;
     *  - idle_in_transaction_session_timeout : une transaction abandonnée libère ses verrous.
     * Profil « web » pour les requêtes HTTP, « console » pour workers, migrations et commandes.
     */
    'database' => [
        // PgBouncer (mode transaction) : garde-fous posés par PgBouncer, une base logique par profil.
        // Voir docs/exploitation/deploiement-serveur.md. Vide = connexion directe à PostgreSQL.
        'pooler' => env('DB_POOLER') ?: null,
        'console_database' => env('DB_CONSOLE_DATABASE') ?: null,
        'web' => [
            'statement_timeout' => (int) env('DB_WEB_STATEMENT_TIMEOUT_MS', 15000),
            'lock_timeout' => (int) env('DB_WEB_LOCK_TIMEOUT_MS', 5000),
            'idle_in_transaction_session_timeout' => (int) env('DB_WEB_IDLE_TX_TIMEOUT_MS', 30000),
        ],
        'console' => [
            'statement_timeout' => (int) env('DB_CONSOLE_STATEMENT_TIMEOUT_MS', 0),
            'lock_timeout' => (int) env('DB_CONSOLE_LOCK_TIMEOUT_MS', 30000),
            'idle_in_transaction_session_timeout' => (int) env('DB_CONSOLE_IDLE_TX_TIMEOUT_MS', 0),
        ],
    ],

    // Mot de passe des comptes de démonstration (DemoUsersSeeder, développement uniquement).
    'demo_users_password' => (string) env('DEMO_USERS_PASSWORD', ''),

    // Demandes en arrière-plan (exports, imports) : au-delà de ces délais, crm:reap-stalled-work les
    // met en échec avec un message clair (au lieu d'un « Préparation… » sans fin côté interface).
    'background' => [
        // Jamais prise en charge : aucun worker sur la file. Laisse passer une file chargée normale.
        'pending_timeout_minutes' => (int) env('CRM_BACKGROUND_PENDING_TIMEOUT', 30),
        // En cours trop longtemps : délai maximal d'un job long (15 min) + marge.
        'processing_timeout_minutes' => (int) env('CRM_BACKGROUND_PROCESSING_TIMEOUT', 20),
    ],

    // Restauration d'essai des sauvegardes (US-4.5) : rôle PostgreSQL DÉDIÉ, seul autorisé à créer
    // la base jetable (CREATEDB). Le compte de l'application n'a pas ce droit, et ne doit pas l'avoir.
    'backup' => [
        'verify_username' => env('BACKUP_VERIFY_DB_USERNAME'),
        'verify_password' => env('BACKUP_VERIFY_DB_PASSWORD'),
    ],

    // Logs structurés (US-4.1).
    'logging' => [
        // Une ligne par requête HTTP (route, statut, durée, utilisateur, identifiant).
        'requests' => (bool) env('CRM_LOG_REQUESTS', true),
        // Au-delà : ligne de requête en « warning ».
        'slow_request_ms' => (int) env('CRM_LOG_SLOW_REQUEST_MS', 1000),
        // Au-delà : requête SQL signalée (sans les valeurs liées).
        'slow_query_ms' => (int) env('CRM_LOG_SLOW_QUERY_MS', 500),
    ],

    'security' => [
        // Délai maximal de l'appel HIBP (mots de passe compromis). Au-delà : acceptation journalisée.
        'hibp_timeout' => (int) env('CRM_HIBP_TIMEOUT', 3),
    ],

];
