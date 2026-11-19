<?php

/*
 * Base PostgreSQL : intégrité garantie par la base et performance (index réellement utilisés).
 */

use App\Models\User;
use App\Queries\Users\UserIndexQuery;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Exécute une instruction dans un point de sauvegarde : une erreur PostgreSQL n'invalide pas
 * la transaction englobante du test.
 */
function attempt(Closure $statement): void
{
    DB::transaction($statement);
}

/**
 * @return list<string>
 */
function explainPlan(string $sql, array $bindings = []): array
{
    DB::statement('SET LOCAL enable_seqscan = off');

    return array_map(fn ($row) => (string) array_values((array) $row)[0], DB::select('EXPLAIN '.$sql, $bindings));
}

// --- Garde-fous de session -----------------------------------------------------

it('⚡ applique les délais maximaux de requête, de verrou et de transaction inactive', function () {
    expect(DB::selectOne('SHOW statement_timeout')->statement_timeout)->toBe('15s')
        ->and(DB::selectOne('SHOW lock_timeout')->lock_timeout)->toBe('5s')
        ->and(DB::selectOne('SHOW idle_in_transaction_session_timeout')->idle_in_transaction_session_timeout)->toBe('30s');
});

it('force la session PostgreSQL en UTC, quel que soit le fuseau du serveur', function () {
    expect(DB::selectOne('SHOW TimeZone')->TimeZone)->toBe('UTC');
});

it('⚡ conserve exactement une échéance future (verrouillage) aller-retour en base', function () {
    $user = User::factory()->create();
    $until = now()->addMinutes(15)->startOfSecond();

    $user->forceFill(['locked_until' => $until])->save();

    expect($user->fresh()->locked_until->equalTo($until))->toBeTrue()
        ->and($user->fresh()->isLocked())->toBeTrue();
});

// --- Audit en ajout seul, garanti par la base ---------------------------------

describe('audit_logs (trigger)', function () {
    beforeEach(fn () => app(AuditLogger::class)->record('test.action'));

    it('🛡️ refuse UPDATE même en SQL brut', function () {
        expect(fn () => attempt(fn () => DB::table('audit_logs')->update(['action' => 'falsifié'])))
            ->toThrow(QueryException::class, 'ajout seul');
    });

    it('🛡️ refuse DELETE même en SQL brut', function () {
        expect(fn () => attempt(fn () => DB::table('audit_logs')->delete()))
            ->toThrow(QueryException::class, 'ajout seul');
    });

    it('🛡️ refuse TRUNCATE', function () {
        expect(fn () => attempt(fn () => DB::statement('TRUNCATE audit_logs')))
            ->toThrow(QueryException::class, 'ajout seul');
    });
});

// --- Contraintes CHECK ----------------------------------------------------------

it('🛡️ la base refuse un username mal formé, même hors application', function (string $username) {
    $user = User::factory()->create();

    expect(fn () => attempt(fn () => DB::table('users')->where('id', $user->id)->update(['username' => $username])))
        ->toThrow(QueryException::class, 'users_username_format');
})->with(['AB', 'Majuscule', '1chiffre', 'a b']);

it('🛡️ la base refuse un e-mail non normalisé', function () {
    $user = User::factory()->create();

    expect(fn () => attempt(fn () => DB::table('users')->where('id', $user->id)->update(['email' => 'Agent@Proco.test'])))
        ->toThrow(QueryException::class, 'users_email_lowercase');
});

it('🛡️ la base garantit au plus une invitation en attente par utilisateur', function () {
    $user = User::factory()->create(['password' => null]);
    $row = fn (string $hash) => ['user_id' => $user->id, 'token_hash' => str_pad($hash, 64, '0'), 'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now()];

    DB::table('user_invitations')->insert($row('a'));

    expect(fn () => attempt(fn () => DB::table('user_invitations')->insert($row('b'))))
        ->toThrow(QueryException::class, 'user_invitations_one_pending');
});

// --- Index effectivement utilisés ----------------------------------------------

it('⚡ la recherche utilise l\'index trigramme', function () {
    User::factory()->count(5)->create();

    $plan = explainPlan('SELECT id FROM users WHERE '.UserIndexQuery::SEARCH_EXPRESSION." ILIKE ? ESCAPE '\\'", ['%diallo%']);

    expect(implode("\n", $plan))->toContain('users_search_trgm');
});

it('⚡ la connexion par e-mail ou username utilise les index uniques', function () {
    $plan = implode("\n", explainPlan('SELECT id FROM users WHERE email = ? OR username = ?', ['a@b.c', 'abc']));

    expect($plan)->toContain('users_email_unique')->toContain('users_username_unique');
});

it('⚡ le journal d\'un utilisateur utilise l\'index (actor_id, id)', function () {
    $plan = implode("\n", explainPlan('SELECT id FROM audit_logs WHERE actor_id = ? ORDER BY id DESC LIMIT 25', [1]));

    expect($plan)->toContain('audit_logs_actor_id_id_index');
});

it('⚡ crée les index spécialisés PostgreSQL', function (string $index, string $method) {
    $definition = DB::selectOne('SELECT indexdef FROM pg_indexes WHERE indexname = ?', [$index]);

    expect($definition)->not->toBeNull()
        ->and($definition->indexdef)->toContain("USING {$method}");
})->with([
    'GIN trigramme (recherche)' => ['users_search_trgm', 'gin'],
    'BRIN (audit chronologique)' => ['audit_logs_created_at_brin', 'brin'],
    'unique partiel (invitation en attente)' => ['user_invitations_one_pending', 'btree'],
]);

it('⚡ indexe toutes les clés étrangères (PostgreSQL ne le fait pas automatiquement)', function () {
    $unindexed = DB::select(<<<'SQL'
        SELECT c.conrelid::regclass::text AS table_name, a.attname AS column_name
        FROM pg_constraint c
        JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
        WHERE c.contype = 'f'
          AND c.connamespace = 'public'::regnamespace
          AND NOT EXISTS (
              SELECT 1 FROM pg_index i
              WHERE i.indrelid = c.conrelid AND i.indkey[0] = c.conkey[1]
          )
    SQL);

    expect($unindexed)->toBe([]);
});
