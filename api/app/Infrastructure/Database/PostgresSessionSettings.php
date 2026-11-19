<?php

namespace App\Infrastructure\Database;

/**
 * Garde-fous de session PostgreSQL (statement_timeout, lock_timeout,
 * idle_in_transaction_session_timeout).
 *
 * Transmis via `server_options` (paramètre libpq `options`) : appliqués dans le paquet
 * d'ouverture de connexion — aucun aller-retour supplémentaire, et la connexion reste paresseuse
 * (une requête qui ne touche pas la base n'ouvre pas de connexion).
 *
 * Objectif « non bloquant » : aucune requête ni aucun verrou ne retient un worker indéfiniment.
 */
final class PostgresSessionSettings
{
    private const SETTINGS = ['statement_timeout', 'lock_timeout', 'idle_in_transaction_session_timeout'];

    /**
     * @param  'web'|'console'  $profile
     * @return array<string, int|string>
     */
    public static function serverOptions(string $profile): array
    {
        // Session toujours en UTC, quel que soit le fuseau du serveur PostgreSQL :
        // l'application stocke et compare toutes ses dates en UTC.
        $options = ['TimeZone' => 'UTC'];

        foreach (self::SETTINGS as $setting) {
            $options[$setting] = max(0, (int) config("crm.database.{$profile}.{$setting}"));
        }

        return $options;
    }
}
