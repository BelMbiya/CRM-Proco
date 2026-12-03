<?php

/*
 * US-0.1 — Connexion sécurisée (Sanctum SPA, cookie de session).
 */

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->user = User::factory()->create([
        'username' => 'a.diallo',
        'email' => 'agent@proco.test',
        'password' => 'Correct-Horse-Battery-9',
    ]);
});

function login(array $overrides = [], array $server = []): TestResponse
{
    return test()->withServerVariables($server)->postJson('/v1/auth/login', array_merge([
        'login' => 'agent@proco.test',
        'password' => 'Correct-Horse-Battery-9',
    ], $overrides));
}

// --- Cas nominaux ------------------------------------------------------------

it('fournit le cookie XSRF au front', function () {
    $this->get('/sanctum/csrf-cookie')
        ->assertNoContent()
        ->assertCookie('XSRF-TOKEN');
});

it('connecte un utilisateur actif avec des identifiants valides', function () {
    login()->assertNoContent();

    $this->assertAuthenticatedAs($this->user);
    expect($this->user->fresh()->last_login_at)->not->toBeNull();
});

it('normalise l\'e-mail (casse et espaces)', function () {
    login(['login' => '  AGENT@Proco.TEST '])->assertNoContent();

    $this->assertAuthenticatedAs($this->user);
});

it('accepte le username comme identifiant (insensible à la casse)', function () {
    login(['login' => 'A.Diallo'])->assertNoContent();

    $this->assertAuthenticatedAs($this->user);
});

it('renvoie le profil courant sans donnée sensible', function () {
    $this->user->assignRole('agent');
    login();

    $response = $this->getJson('/v1/auth/me')->assertOk();

    $response->assertJsonPath('data.id', $this->user->ulid)
        ->assertJsonPath('data.email', 'agent@proco.test')
        ->assertJsonPath('data.roles', ['agent'])
        ->assertJsonStructure(['data' => ['id', 'name', 'email', 'roles', 'permissions', 'two_factor' => ['enabled', 'required']]]);

    expect($response->json('data.id'))->not->toBeNumeric();
    // Seul l'indicateur « mot de passe temporaire » mentionne le mot de passe : ni valeur, ni empreinte.
    expect(str_replace('"must_change_password":false', '', (string) $response->getContent()))
        ->not->toContain('password')
        ->not->toMatch('/\$(argon2|2y)\$/')
        ->not->toContain('remember_token')
        ->not->toContain('two_factor_secret');
});

it('déconnecte et invalide la session', function () {
    login();

    $this->postJson('/v1/auth/logout')->assertNoContent();

    $this->assertGuest('web');
    app('auth')->forgetGuards(); // le garde sanctum met l'utilisateur en cache entre requêtes de test
    $this->getJson('/v1/auth/me')->assertUnauthorized();
});

it('régénère l\'identifiant de session à la connexion (anti-fixation)', function () {
    $cookieName = config('session.cookie');
    $initialId = $this->get('/sanctum/csrf-cookie')->getCookie($cookieName)->getValue();

    $response = $this->withCredentials()->withCookie($cookieName, $initialId)->postJson('/v1/auth/login', [
        'login' => 'agent@proco.test',
        'password' => 'Correct-Horse-Battery-9',
    ])->assertNoContent();

    $newId = $response->getCookie($cookieName)->getValue();

    expect($initialId)->toHaveLength(40);

    expect($newId)->not->toBe($initialId);
});

// --- Échecs génériques -------------------------------------------------------

it('refuse un mauvais mot de passe avec un message générique', function () {
    login(['password' => 'mauvais'])
        ->assertStatus(422)
        ->assertJsonPath('errors.login', ['Identifiants incorrects.']);

    $this->assertGuest();
});

it('répond exactement pareil pour un e-mail inconnu (pas d\'énumération)', function () {
    $wrongPassword = login(['password' => 'mauvais']);
    $unknownEmail = login(['login' => 'inconnu@proco.test']);

    expect($unknownEmail->status())->toBe($wrongPassword->status());
    expect($unknownEmail->json())->toBe($wrongPassword->json());
});

it('refuse un compte désactivé avec le même message générique', function () {
    $this->user->update(['is_active' => false]);

    login()
        ->assertStatus(422)
        ->assertJsonPath('errors.login', ['Identifiants incorrects.']);

    $this->assertGuest();
});

// --- Audit -------------------------------------------------------------------

it('journalise une connexion réussie avec IP et user-agent', function () {
    $this->withHeader('User-Agent', 'PHPUnit-Browser/1.0');
    login(server: ['REMOTE_ADDR' => '10.0.0.7']);

    $log = AuditLog::query()->where('action', 'auth.login.succeeded')->sole();

    expect($log->actor_id)->toBe($this->user->id)
        ->and($log->ip_address)->toBe('10.0.0.7')
        ->and($log->user_agent)->toBe('PHPUnit-Browser/1.0');
});

it('journalise un échec avec son motif interne', function (callable $arrange, array $payload, string $reason) {
    $arrange($this->user);
    login($payload);

    $log = AuditLog::query()->where('action', 'auth.login.failed')->sole();

    expect($log->metadata['reason'])->toBe($reason)
        ->and($log->metadata['login'])->toBe($payload['login'] ?? 'agent@proco.test');
})->with([
    'mauvais mot de passe' => [fn () => null, ['password' => 'mauvais'], 'invalid_credentials'],
    'e-mail inconnu' => [fn () => null, ['login' => 'inconnu@proco.test'], 'invalid_credentials'],
    'compte désactivé' => [fn (User $u) => $u->update(['is_active' => false]), [], 'inactive'],
]);

it('journalise la déconnexion', function () {
    login();
    $this->postJson('/v1/auth/logout');

    expect(AuditLog::query()->where('action', 'auth.logout')->where('actor_id', $this->user->id)->exists())->toBeTrue();
});

// --- Tests d'attaque ---------------------------------------------------------

it('🛡️ limite à 5 tentatives par minute pour un couple e-mail + IP', function () {
    foreach (range(1, 5) as $_) {
        login(['password' => 'mauvais'])->assertStatus(422);
    }

    login()
        ->assertStatus(429)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertHeader('Retry-After');

    $this->assertGuest();
});

it('🛡️ verrouille le compte 15 minutes après 20 échecs en une heure, quelle que soit l\'IP', function () {
    foreach (range(1, 20) as $i) {
        login(['password' => 'mauvais'], ['REMOTE_ADDR' => "10.1.0.{$i}"]);
    }

    expect($this->user->fresh()->locked_until)->not->toBeNull();

    login(server: ['REMOTE_ADDR' => '10.2.0.1'])->assertStatus(429);
    $this->assertGuest();

    $this->travel(16)->minutes();
    RateLimiter::clear('login:agent@proco.test|10.2.0.1');

    login(server: ['REMOTE_ADDR' => '10.2.0.1'])->assertNoContent();
    expect($this->user->fresh()->locked_until)->toBeNull();
});

it('🛡️ alterner e-mail et username ne contourne pas le verrouillage du compte', function () {
    foreach (range(1, 20) as $i) {
        login(['login' => $i % 2 ? 'agent@proco.test' : 'a.diallo', 'password' => 'mauvais'], ['REMOTE_ADDR' => "10.3.0.{$i}"]);
    }

    expect($this->user->fresh()->locked_until)->not->toBeNull();
});

it('🛡️ refuse une connexion sans jeton CSRF (419)', function () {
    app()->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    login()
        ->assertStatus(419)
        ->assertHeader('Content-Type', 'application/problem+json');

    $this->assertGuest();
});

it('🛡️ ne renvoie aucun jeton dans le corps de la réponse de connexion', function () {
    expect(login()->getContent())->toBe('');
});

it('🛡️ n\'écrit jamais le mot de passe dans l\'audit', function () {
    login(['password' => 'Mot-De-Passe-Tente-123']);
    login();

    $dump = AuditLog::query()->get()->toJson();

    expect($dump)
        ->not->toContain('Mot-De-Passe-Tente-123')
        ->not->toContain('Correct-Horse-Battery-9');
});

it('🛡️ refuse les types inattendus dans le formulaire', function () {
    login(['login' => ['agent@proco.test'], 'password' => ['x']])->assertStatus(422);
    login(['login' => str_repeat('a', 300).'@proco.test'])->assertStatus(422);
});
