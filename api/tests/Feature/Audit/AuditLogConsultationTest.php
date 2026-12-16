<?php

/*
 * US-0.7 — Consultation du journal d'audit.
 */

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

function auditEntry(string $action, ?User $actor = null, array $attributes = []): AuditLog
{
    return AuditLog::query()->create(array_merge(['action' => $action, 'actor_id' => $actor?->id], $attributes));
}

it('liste les entrées des plus récentes aux plus anciennes, avec l\'acteur', function () {
    $admin = signedInAdmin();
    $agent = userWithRole('agent', ['username' => 'a.konate', 'name' => 'Aminata Konaté']);
    auditEntry('first', $agent);
    auditEntry('second', $agent);

    $response = $this->getJson('/v1/audit-logs')->assertOk();

    expect(array_column($response->json('data'), 'action'))->toBe(['second', 'first']);
    $response->assertJsonPath('data.0.actor', ['id' => $agent->ulid, 'username' => 'a.konate', 'name' => 'Aminata Konaté'])
        ->assertJsonStructure(['data' => [['id', 'action', 'actor', 'target', 'changes', 'metadata', 'ip_address', 'user_agent', 'created_at']], 'meta' => ['next_cursor', 'per_page']]);
});

it('expose le type de cible sous un alias stable, jamais un nom de classe PHP', function () {
    signedInAdmin();
    $agent = userWithRole('agent');
    app(AuditLogger::class)->record('user.updated', target: $agent);

    $entry = collect($this->getJson('/v1/audit-logs?filter[action]=user.updated')->json('data'))->sole();

    expect($entry['target'])->toBe(['type' => 'user', 'id' => $agent->ulid]);
    expect(DB::table('audit_logs')->where('action', 'user.updated')->value('target_type'))->toBe('user');
});

describe('filtres', function () {
    beforeEach(function () {
        signedInAdmin();
        $this->agent = userWithRole('agent');
        $this->other = userWithRole('agent');
        auditEntry('auth.login.succeeded', $this->agent);
        auditEntry('auth.login.failed', null, ['metadata' => ['login' => 'x']]);
        auditEntry('user.updated', $this->other, ['target_type' => 'user', 'target_id' => $this->agent->ulid]);
    });

    it('filtre par action exacte', function () {
        $this->getJson('/v1/audit-logs?filter[action]=auth.login.failed')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'auth.login.failed');
    });

    it('filtre par préfixe d\'action (auth.*)', function () {
        $actions = array_column($this->getJson('/v1/audit-logs?filter[action]=auth.*')->json('data'), 'action');

        expect($actions)->toContain('auth.login.succeeded')->toContain('auth.login.failed')->not->toContain('user.updated');
    });

    it('🛡️ traite les jokers SQL du filtre d\'action comme du texte', function () {
        $this->getJson('/v1/audit-logs?filter[action]='.urlencode('%'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/v1/audit-logs?filter[action]='.urlencode('_uth.*'))->assertOk()->assertJsonCount(0, 'data');
    });

    it('filtre par acteur', function () {
        $this->getJson("/v1/audit-logs?filter[actor]={$this->other->ulid}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'user.updated');
    });

    it('renvoie une liste vide pour un acteur inconnu', function () {
        $this->getJson('/v1/audit-logs?filter[actor]=01JZZZZZZZZZZZZZZZZZZZZZZZ')->assertOk()->assertJsonCount(0, 'data');
    });

    it('filtre par cible', function () {
        $this->getJson("/v1/audit-logs?filter[target_type]=user&filter[target_id]={$this->agent->ulid}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'user.updated');
    });

    it('filtre par période', function () {
        $this->travel(2)->days();
        auditEntry('later.event');

        $from = now()->subDay()->toIso8601String();

        $this->getJson('/v1/audit-logs?filter[from]='.urlencode($from))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.action', 'later.event');

        $this->getJson('/v1/audit-logs?filter[to]='.urlencode($from))
            ->assertOk()->assertJsonMissingPath('data.3');
    });

    it('🛡️ refuse un filtre inconnu ou une valeur invalide (400)', function (string $query) {
        $this->getJson("/v1/audit-logs?{$query}")
            ->assertStatus(400)
            ->assertJsonPath('type', 'https://crm.local/problems/invalid-query-parameter');
    })->with([
        'filtre inconnu' => 'filter[ip_address]=1.2.3.4',
        'date invalide' => 'filter[from]=hier',
        'type de cible inconnu' => 'filter[target_type]=App%5CModels%5CUser',
        'action trop longue' => 'filter[action]='.str_repeat('a', 101),
    ]);
});

it('pagine par curseur', function () {
    signedInAdmin();
    foreach (range(1, 5) as $i) {
        auditEntry("event.{$i}");
    }

    $first = $this->getJson('/v1/audit-logs?per_page=2&filter[action]=event.*')->assertOk();
    $second = $this->getJson('/v1/audit-logs?per_page=2&filter[action]=event.*&cursor='.$first->json('meta.next_cursor'))->assertOk();

    expect(array_column($first->json('data'), 'action'))->toBe(['event.5', 'event.4'])
        ->and(array_column($second->json('data'), 'action'))->toBe(['event.3', 'event.2']);
});

it('🛡️ limite la taille de page à 100', function () {
    signedInAdmin();

    $this->getJson('/v1/audit-logs?per_page=101')->assertStatus(422);
});

it('affiche une entrée', function () {
    signedInAdmin();
    $entry = auditEntry('single.event');

    $this->getJson("/v1/audit-logs/{$entry->ulid}")->assertOk()->assertJsonPath('data.action', 'single.event');
});

it('⚡ exécute un nombre de requêtes constant (acteurs chargés en une fois)', function () {
    signedInAdmin();

    $measure = function (): int {
        $this->getJson('/v1/audit-logs')->assertOk();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/v1/audit-logs')->assertOk();

        return count(DB::getQueryLog());
    };

    auditEntry('a', userWithRole('agent'));
    $few = $measure();

    User::factory()->count(15)->create()->each(fn (User $u) => auditEntry('b', $u));
    $many = $measure();

    expect($many)->toBe($few);
});

it('⚡ le filtre par préfixe d\'action utilise un index', function () {
    // Volume réaliste et statistiques fraîches : sur une table presque vide, le planificateur peut
    // préférer (à raison) un parcours inverse de la clé primaire, et le résultat dépendrait alors
    // des statistiques laissées par les tests précédents. 5 000 entrées, dont 1 % « auth.* ».
    DB::statement(<<<'SQL'
        INSERT INTO audit_logs (ulid, action, created_at)
        SELECT lpad(i::text, 26, '0'), CASE WHEN i % 100 = 0 THEN 'auth.login' ELSE 'ticket.updated' END, now()
        FROM generate_series(1, 5000) AS i
        SQL);
    DB::statement('ANALYZE audit_logs');
    DB::statement('SET LOCAL enable_seqscan = off');
    $plan = implode("\n", array_map(
        fn ($row) => (string) array_values((array) $row)[0],
        DB::select("EXPLAIN SELECT id FROM audit_logs WHERE action LIKE 'auth.%' ORDER BY id DESC LIMIT 25"),
    ));

    expect($plan)->toContain('audit_logs_action_pattern_index');
});

it('🛡️ n’est plus consultable par les rôles qualité et superviseur (décision du 2026-11-20)', function (string $role) {
    $user = userWithRole($role);
    enableTwoFactor($user);
    $this->actingAs($user, 'web');

    $this->getJson('/v1/audit-logs')->assertForbidden();
})->with(['quality', 'supervisor']);

it('🛡️ refuse la consultation à un agent', function () {
    $this->actingAs(userWithRole('agent'), 'web');

    $this->getJson('/v1/audit-logs')->assertForbidden();
});

it('🛡️ n\'expose aucune route de modification ou de suppression', function (string $method) {
    signedInAdmin();
    $entry = auditEntry('immutable.event');

    $this->json($method, "/v1/audit-logs/{$entry->ulid}", ['action' => 'falsifié'])->assertStatus(405);

    expect(AuditLog::query()->where('action', 'immutable.event')->exists())->toBeTrue();
})->with(['PUT', 'PATCH', 'DELETE']);
