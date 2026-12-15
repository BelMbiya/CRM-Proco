<?php

/*
 * CORS — seul le front Next.js déclaré peut appeler l'API avec les cookies (OWASP A02 / API8).
 * Jamais de joker « * » : incompatible avec `supports_credentials` et dangereux.
 */

return [

    'paths' => ['v1/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', env('FRONTEND_URL', 'http://localhost:3000'))),
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => [
        'Accept',
        'Content-Type',
        'X-Requested-With',
        'X-XSRF-TOKEN',
        'If-Match',
        'Idempotency-Key',
        // Corrélation des logs front ↔ API (US-4.2).
        'X-Request-Id',
    ],

    'exposed_headers' => ['Retry-After', 'ETag', 'Content-Disposition', 'X-Request-Id'],

    'max_age' => 7200,

    'supports_credentials' => true,

];
