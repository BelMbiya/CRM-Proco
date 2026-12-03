<?php

/*
 * Paramètres techniques propres au CRM (les paramètres métier — marque, SLA… — sont en base).
 */

return [

    // Préfixe des URI `type` des erreurs RFC 9457.
    'problem_base_uri' => env('CRM_PROBLEM_BASE_URI', 'https://crm.local/problems'),

    // URL du front Next.js (CORS, liens d'invitation).
    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/'),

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

    'security' => [
        // Délai maximal de l'appel HIBP (mots de passe compromis). Au-delà : acceptation journalisée.
        'hibp_timeout' => (int) env('CRM_HIBP_TIMEOUT', 3),
    ],

];
