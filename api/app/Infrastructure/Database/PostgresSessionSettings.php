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

    /**
     * Surcharges de la connexion `pgsql` selon le mode d'accès.
     *
     * - Connexion directe : garde-fous dans le paquet d'ouverture (`options`).
     * - PgBouncer (mode transaction) : il refuse le paramètre `options` ; les garde-fous sont posés
     *   par PgBouncer (`connect_query`) sur deux bases logiques, une par profil. Les workers et
     *   commandes utilisent la base logique « console », sans délai court sur les traitements longs.
     *
     * @param  'web'|'console'  $profile
     * @return array{server_options: array<string, int|string>, database?: string}
     */
    public static function connectionOverrides(string $profile, ?string $pooler, ?string $consoleDatabase): array
    {
        if ($pooler === null || $pooler === '') {
            return ['server_options' => self::serverOptions($profile)];
        }

        if ($pooler !== 'pgbouncer') {
            throw new \LogicException("DB_POOLER inconnu : « {$pooler} » (valeur acceptée : pgbouncer).");
        }

        if ($profile === 'web') {
            return ['server_options' => []];
        }

        if ($consoleDatabase === null || $consoleDatabase === '') {
            throw new \LogicException('DB_POOLER=pgbouncer exige DB_CONSOLE_DATABASE (base logique PgBouncer des workers et commandes).');
        }

        return ['server_options' => [], 'database' => $consoleDatabase];
    }
}
