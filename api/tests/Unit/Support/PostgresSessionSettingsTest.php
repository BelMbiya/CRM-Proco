<?php

use App\Infrastructure\Database\PostgresSessionSettings;

/*
 * Garde-fous PostgreSQL en connexion directe (paramètre libpq « options ») ou derrière PgBouncer.
 * PgBouncer en mode transaction refuse le paramètre « options » : les garde-fous sont alors posés par
 * PgBouncer lui-même (connect_query), une base logique par profil — jamais perdus, jamais mélangés.
 */

beforeEach(function () {
    config([
        'crm.database.web' => ['statement_timeout' => 15000, 'lock_timeout' => 5000, 'idle_in_transaction_session_timeout' => 30000],
        'crm.database.console' => ['statement_timeout' => 0, 'lock_timeout' => 30000, 'idle_in_transaction_session_timeout' => 0],
    ]);
});

it('connexion directe : garde-fous du profil dans le paquet de connexion, base inchangée', function () {
    $overrides = PostgresSessionSettings::connectionOverrides('web', pooler: null, consoleDatabase: null);

    expect($overrides)->toBe(['server_options' => [
        'TimeZone' => 'UTC', 'statement_timeout' => 15000, 'lock_timeout' => 5000, 'idle_in_transaction_session_timeout' => 30000,
    ]]);
});

it('PgBouncer, requêtes web : aucun paramètre « options », base logique web inchangée', function () {
    expect(PostgresSessionSettings::connectionOverrides('web', pooler: 'pgbouncer', consoleDatabase: 'crm_console'))
        ->toBe(['server_options' => []]);
});

it('PgBouncer, workers et commandes : base logique « console » (garde-fous longs)', function () {
    expect(PostgresSessionSettings::connectionOverrides('console', pooler: 'pgbouncer', consoleDatabase: 'crm_console'))
        ->toBe(['server_options' => [], 'database' => 'crm_console']);
});

it('🛡️ PgBouncer sans base console déclarée : refus explicite plutôt que des garde-fous web sur les traitements longs', function () {
    PostgresSessionSettings::connectionOverrides('console', pooler: 'pgbouncer', consoleDatabase: '');
})->throws(LogicException::class, 'DB_CONSOLE_DATABASE');

it('🛡️ pooler inconnu : refus explicite', function () {
    PostgresSessionSettings::connectionOverrides('web', pooler: 'pgpool', consoleDatabase: null);
})->throws(LogicException::class, 'DB_POOLER');
