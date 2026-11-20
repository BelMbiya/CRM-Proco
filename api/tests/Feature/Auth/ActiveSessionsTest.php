<?php

/*
 * US-0.8 — Sessions actives (driver de session PostgreSQL).
 */

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const SAFARI_IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

beforeEach(function () {
    config(['session.driver' => 'database']);
    app('session')->forgetDrivers();
});

/**
 * Connexion réelle avec un cookie de session conservé entre les requêtes (comme un navigateur).
 */
function browserSignIn(User $user, string $userAgent = CHROME_WINDOWS): string
{
    $response = test()->withHeader('User-Agent', $userAgent)->postJson('/v1/auth/login', [
        'login' => $user->email,
        'password' => TEST_PASSWORD,
    ])->assertNoContent();

    $sessionId = $response->getCookie(config('session.cookie'))->getValue();
    // Requêtes JSON : le client de test n'envoie les cookies qu'avec withCredentials().
    test()->withCredentials()->withCookie(config('session.cookie'), $sessionId);

    return $sessionId;
}

function storedSession(User $user, string $userAgent = SAFARI_IPHONE, int $minutesAgo = 5, string $ip = '10.0.0.42'): string
{
    $id = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => $ip,
        'user_agent' => $userAgent,
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->subMinutes($minutesAgo)->getTimestamp(),
    ]);

    return $id;
}

function publicSessionId(string $rawId): string
{
    return substr(hash_hmac('sha256', $rawId, (string) config('app.key')), 0, 32);
}

// --- Liste ---------------------------------------------------------------------

it('liste ses sessions actives, la courante en premier, sans jamais exposer l\'identifiant brut', function () {
    $user = userWithRole('agent');
    $current = browserSignIn($user);
    $other = storedSession($user);
    storedSession(userWithRole('agent'));                      // session d'un autre utilisateur
    storedSession($user, minutesAgo: 31);                      // expirée (inactivité > 30 min)

    $response = $this->getJson('/v1/auth/sessions')->assertOk();

    expect($response->json('data'))->toHaveCount(2);
    $response->assertJsonPath('data.0.id', publicSessionId($current))
        ->assertJsonPath('data.0.is_current', true)
        ->assertJsonPath('data.0.browser', 'Chrome')
        ->assertJsonPath('data.0.platform', 'Windows')
        ->assertJsonPath('data.1.id', publicSessionId($other))
        ->assertJsonPath('data.1.is_current', false)
        ->assertJsonPath('data.1.browser', 'Safari')
        ->assertJsonPath('data.1.platform', 'iOS')
        ->assertJsonPath('data.1.ip_address', '10.0.0.42')
        ->assertJsonStructure(['data' => [['id', 'browser', 'platform', 'ip_address', 'last_active_at', 'is_current']]]);

    expect($response->getContent())->not->toContain($current)->not->toContain($other);
});

it('expire les sessions après 30 minutes d\'inactivité', function () {
    expect(config('session.lifetime'))->toBe(30)
        ->and(config('session.expire_on_close'))->toBeFalse();
});

// --- Révocation par l'utilisateur -------------------------------------------------

it('ferme une autre de ses sessions', function () {
    $user = userWithRole('agent');
    browserSignIn($user);
    $other = storedSession($user);

    $this->deleteJson('/v1/auth/sessions/'.publicSessionId($other))->assertNoContent();

    expect(DB::table('sessions')->where('id', $other)->exists())->toBeFalse();
    expect(AuditLog::query()->where('action', 'auth.session.revoked')->exists())->toBeTrue();
});

it('🛡️ ne permet pas de fermer la session d\'un autre utilisateur (404, pas d\'indice)', function () {
    $user = userWithRole('agent');
    browserSignIn($user);
    $foreign = storedSession(userWithRole('agent'));

    $this->deleteJson('/v1/auth/sessions/'.publicSessionId($foreign))->assertNotFound();
    expect(DB::table('sessions')->where('id', $foreign)->exists())->toBeTrue();
});

it('🛡️ refuse un identifiant brut ou inconnu (404)', function () {
    $user = userWithRole('agent');
    browserSignIn($user);
    $other = storedSession($user);

    $this->deleteJson("/v1/auth/sessions/{$other}")->assertNotFound();
    $this->deleteJson('/v1/auth/sessions/'.str_repeat('a', 32))->assertNotFound();
});

it('refuse de fermer la session courante par ce biais (409 : utiliser la déconnexion)', function () {
    $user = userWithRole('agent');
    $current = browserSignIn($user);

    $this->deleteJson('/v1/auth/sessions/'.publicSessionId($current))->assertStatus(409);
});

it('ferme toutes ses autres sessions avec son mot de passe', function () {
    $user = userWithRole('agent');
    $current = browserSignIn($user);
    storedSession($user);
    storedSession($user, CHROME_WINDOWS);
    $foreign = storedSession(userWithRole('agent'));

    $this->postJson('/v1/auth/sessions/revoke-others', ['password' => TEST_PASSWORD])->assertNoContent();

    expect(DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all())->toBe([$current])
        ->and(DB::table('sessions')->where('id', $foreign)->exists())->toBeTrue();
    expect(AuditLog::query()->where('action', 'auth.sessions.revoked_others')->sole()->metadata)->toBe(['count' => 2]);
});

it('🛡️ exige le mot de passe pour fermer toutes les autres sessions', function () {
    $user = userWithRole('agent');
    browserSignIn($user);
    storedSession($user);

    $this->postJson('/v1/auth/sessions/revoke-others', ['password' => 'mauvais'])->assertStatus(422);
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(2);
});

it('🛡️ refuse un mot de passe transmis dans l\'URL (il finirait dans les journaux d\'accès)', function () {
    $user = userWithRole('agent');
    browserSignIn($user);
    storedSession($user);

    $this->postJson('/v1/auth/sessions/revoke-others?password='.TEST_PASSWORD)
        ->assertStatus(400)
        ->assertJsonPath('type', config('crm.problem_base_uri').'/credentials-in-url');
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(2);
});

it('🛡️ l\'ancienne route DELETE n\'existe plus', function () {
    browserSignIn(userWithRole('agent'));

    $this->deleteJson('/v1/auth/sessions', ['password' => TEST_PASSWORD])->assertStatus(405);
});

// --- Révocation par un administrateur -------------------------------------------

describe('révocation administrateur', function () {
    it('ferme toutes les sessions d\'un utilisateur', function () {
        $agent = userWithRole('agent');
        storedSession($agent);
        storedSession($agent, CHROME_WINDOWS);
        $admin = signedInAdmin();

        $this->postJson("/v1/users/{$agent->ulid}/sessions/revoke")->assertNoContent();

        expect(DB::table('sessions')->where('user_id', $agent->id)->count())->toBe(0);
        $log = AuditLog::query()->where('action', 'user.sessions.revoked')->sole();
        expect($log->actor_id)->toBe($admin->id)->and($log->metadata)->toBe(['count' => 2]);
    });

    it('🛡️ refuse à un agent', function () {
        $target = userWithRole('agent');
        $this->actingAs(userWithRole('agent'), 'web');

        $this->postJson("/v1/users/{$target->ulid}/sessions/revoke")->assertForbidden();
    });

    it('🛡️ refuse sur un rang supérieur', function () {
        $superAdmin = userWithRole('super-admin');
        signedInAdmin();

        $this->postJson("/v1/users/{$superAdmin->ulid}/sessions/revoke")->assertForbidden();
    });
});
