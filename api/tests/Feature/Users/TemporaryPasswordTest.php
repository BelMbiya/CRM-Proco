<?php

/*
 * US-0.10 — Création d'un compte avec mot de passe temporaire (sans e-mail) et changement
 * obligatoire à la première connexion ; réinitialisation par un administrateur.
 */

use App\Actions\Users\InviteUser;
use App\Data\Users\InviteUserData;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Users\TemporaryPasswordGenerator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

const NEW_PASSWORD = 'Une-Phrase-Tres-Solide-42';

function createAccount(array $overrides = []): TestResponse
{
    return test()->postJson('/v1/users', array_merge([
        'name' => 'Awa Diallo',
        'username' => 'awa.diallo',
        'email' => 'awa.diallo@proco.test',
        'role' => 'agent',
    ], $overrides));
}

function temporaryLogin(string $login, string $password): TestResponse
{
    auth('web')->logout();
    test()->flushSession();
    app('auth')->forgetGuards();

    return test()->postJson('/v1/auth/login', ['login' => $login, 'password' => $password]);
}

/** Requête suivante comme le navigateur : utilisateur relu en base (aucun modèle en mémoire réutilisé). */
function freshRequest(): void
{
    test()->resetAuthState();
}

/** Bascule vers un autre utilisateur connecté. */
function temporarySwitch(User $user): void
{
    test()->flushSession();
    app('auth')->forgetGuards();
    test()->actingAs($user, 'web');
}

function setInitialPassword(string $current, string $password = NEW_PASSWORD): TestResponse
{
    freshRequest();

    return test()->postJson('/v1/auth/password/initial', [
        'current_password' => $current,
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

beforeEach(function () {
    Notification::fake();
});

describe('création', function () {
    it('crée le compte avec un mot de passe temporaire montré une seule fois, sans e-mail', function () {
        $admin = signedInAdmin();
        $response = createAccount()->assertCreated()
            ->assertJsonPath('data.must_change_password', true)
            ->assertJsonPath('data.invitation_pending', false)
            ->assertJsonPath('data.is_active', true);

        $password = $response->json('meta.temporary_password');
        $user = User::query()->where('username', 'awa.diallo')->sole();

        expect($password)->toMatch('/^[A-HJ-NP-Za-km-z2-9]{4}(-[A-HJ-NP-Za-km-z2-9]{4}){3}$/')
            ->and(Hash::check($password, $user->password))->toBeTrue()
            ->and($user->must_change_password)->toBeTrue()
            ->and(abs($user->temporary_password_expires_at?->diffInSeconds(now()->addHours(72)) ?? 99))->toBeLessThan(5)
            ->and($response->json('meta.temporary_password_expires_at'))->not->toBeNull()
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
        Notification::assertNothingSent();

        $log = AuditLog::query()->where('action', 'user.created')->sole();
        expect($log->actor_id)->toBe($admin->id)
            ->and(json_encode($log->toArray()))->not->toContain($password);

        // Jamais relu ensuite.
        $this->getJson("/v1/users/{$user->ulid}")->assertOk()->assertJsonMissingPath('meta.temporary_password');
        expect(json_encode($this->getJson("/v1/users/{$user->ulid}")->json()))->not->toContain($password);
    });

    it('🛡️ génère des mots de passe imprévisibles, sans caractère ambigu', function () {
        $generator = app(TemporaryPasswordGenerator::class);
        $passwords = collect(range(1, 300))->map(fn () => $generator->generate());

        expect($passwords->unique())->toHaveCount(300)
            ->and($passwords->implode(''))->not->toMatch('/[0O1lI]/');
    });

    it('🛡️ ignore un mot de passe ou un état imposé par la requête (mass assignment)', function () {
        signedInAdmin();
        createAccount(['password' => 'Mot-De-Passe-Impose-123', 'must_change_password' => false, 'is_active' => false])->assertCreated();

        $user = User::query()->where('username', 'awa.diallo')->sole();
        expect(Hash::check('Mot-De-Passe-Impose-123', $user->password))->toBeFalse()
            ->and($user->must_change_password)->toBeTrue()
            ->and($user->is_active)->toBeTrue();
    });

    it('le compte apparaît « première connexion en attente » dans la liste', function () {
        signedInAdmin();
        createAccount()->assertCreated();

        $this->getJson('/v1/users?filter[status]=invited')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.username', 'awa.diallo');
        expect(collect($this->getJson('/v1/users?filter[status]=active')->json('data'))->pluck('username'))->not->toContain('awa.diallo');
    });
});

describe('première connexion', function () {
    beforeEach(function () {
        signedInAdmin();
        $this->temporary = createAccount()->json('meta.temporary_password');
        $this->user = User::query()->where('username', 'awa.diallo')->sole();
    });

    it('le mot de passe temporaire ouvre une session limitée au changement de mot de passe', function () {
        temporaryLogin('awa.diallo', $this->temporary)->assertNoContent();

        $this->getJson('/v1/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->getJson('/v1/tickets')->assertForbidden()
            ->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'password-change-required'));
        $this->postJson('/v1/auth/two-factor')->assertForbidden();
        $this->putJson('/v1/auth/password', ['current_password' => $this->temporary, 'password' => NEW_PASSWORD, 'password_confirmation' => NEW_PASSWORD])->assertForbidden();
        $this->postJson('/v1/auth/logout')->assertNoContent();
    });

    it('le nouveau mot de passe débloque l\'accès ; le temporaire ne sert plus', function () {
        temporaryLogin('awa.diallo', $this->temporary);
        setInitialPassword($this->temporary)->assertNoContent();
        freshRequest();

        $fresh = $this->user->fresh();
        expect($fresh->must_change_password)->toBeFalse()
            ->and($fresh->temporary_password_expires_at)->toBeNull()
            ->and($fresh->password_changed_at)->not->toBeNull();
        $this->getJson('/v1/auth/me')->assertJsonPath('data.must_change_password', false);
        $this->getJson('/v1/tickets')->assertOk();
        expect(AuditLog::query()->where('action', 'auth.password.initial-set')->sole()->actor_id)->toBe($this->user->id);

        temporaryLogin('awa.diallo', $this->temporary)->assertStatus(422);
        temporaryLogin('awa.diallo', NEW_PASSWORD)->assertNoContent();
    });

    it('🛡️ exige le mot de passe temporaire, un nouveau mot de passe différent et conforme à la politique', function () {
        temporaryLogin('awa.diallo', $this->temporary);

        setInitialPassword('mauvais-mot-de-passe')->assertUnprocessable()->assertJsonValidationErrors('current_password');
        setInitialPassword($this->temporary, $this->temporary)->assertUnprocessable()->assertJsonValidationErrors('password');
        setInitialPassword($this->temporary, 'court')->assertUnprocessable()->assertJsonValidationErrors('password');
        setInitialPassword($this->temporary, 'Awa Diallo 2026 solide')->assertUnprocessable()->assertJsonValidationErrors('password');
        expect($this->user->fresh()->must_change_password)->toBeTrue();
    });

    it('🛡️ le changement initial est refusé à un compte qui n\'en a pas besoin (409), et sans session (401)', function () {
        temporaryLogin('awa.diallo', $this->temporary);
        setInitialPassword($this->temporary)->assertNoContent();
        setInitialPassword(NEW_PASSWORD, 'Encore-Une-Phrase-Solide-77')->assertStatus(409);

        auth('web')->logout();
        $this->flushSession();
        app('auth')->forgetGuards();
        setInitialPassword(NEW_PASSWORD)->assertUnauthorized();
    });

    it('🛡️ un mot de passe temporaire expiré (72 h) ne permet plus de se connecter', function () {
        $this->travel(73)->hours();

        temporaryLogin('awa.diallo', $this->temporary)->assertUnprocessable()
            ->assertJsonPath('errors.login.0', fn (string $message) => str_contains($message, 'expiré'));
    });

    it('rôle à privilèges : mot de passe d\'abord, double authentification ensuite', function () {
        temporarySwitch(User::query()->role('admin')->firstOrFail());
        $temporary = createAccount(['username' => 'sup.one', 'email' => 'sup@proco.test', 'role' => 'supervisor'])->json('meta.temporary_password');

        temporaryLogin('sup.one', $temporary)->assertNoContent();
        $this->getJson('/v1/tickets')->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'password-change-required'));
        setInitialPassword($temporary)->assertNoContent();
        freshRequest();
        $this->getJson('/v1/tickets')->assertJsonPath('type', fn (string $type) => str_ends_with($type, 'two-factor-enrollment-required'));
        $this->postJson('/v1/auth/two-factor')->assertOk();
    });

    it('le changement initial révoque les autres sessions', function () {
        temporaryLogin('awa.diallo', $this->temporary);
        setInitialPassword($this->temporary)->assertNoContent();

        expect(AuditLog::query()->where('action', 'auth.password.initial-set')->sole()->metadata)->toHaveKey('revoked_sessions');
    });
});

describe('réinitialisation par un administrateur', function () {
    it('émet un nouveau mot de passe temporaire, ferme les sessions et exige un changement', function () {
        $admin = signedInAdmin();
        $agent = userWithRole('agent', ['username' => 'esther']);

        $response = $this->postJson("/v1/users/{$agent->ulid}/temporary-password")->assertOk()
            ->assertJsonPath('data.must_change_password', true);
        $temporary = $response->json('meta.temporary_password');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');

        $fresh = $agent->fresh();
        expect(Hash::check($temporary, $fresh->password))->toBeTrue()
            ->and($fresh->must_change_password)->toBeTrue();
        $log = AuditLog::query()->where('action', 'user.password.reset')->sole();
        expect($log->actor_id)->toBe($admin->id)
            ->and($log->metadata)->toHaveKey('revoked_sessions')
            ->and(json_encode($log->toArray()))->not->toContain($temporary);

        temporaryLogin('esther', TEST_PASSWORD)->assertStatus(422);
        temporaryLogin('esther', $temporary)->assertNoContent();
        $this->getJson('/v1/tickets')->assertForbidden();
    });

    it('remplace une invitation encore en attente (l\'ancien lien ne sert plus)', function () {
        $admin = signedInAdmin();
        $pending = app(InviteUser::class)->handle($admin, new InviteUserData('Laure Mbelo', 'laure', 'laure@proco.test', Role::Agent));

        $temporary = $this->postJson("/v1/users/{$pending->ulid}/temporary-password")->assertOk()->json('meta.temporary_password');

        expect($pending->invitations()->whereNull('accepted_at')->exists())->toBeFalse();
        $this->getJson("/v1/users/{$pending->ulid}")->assertJsonPath('data.invitation_pending', false);
        temporaryLogin('laure', $temporary)->assertNoContent();
    });

    it('🛡️ refusé à un agent, sur soi-même, ou sur un rang supérieur', function () {
        $agent = userWithRole('agent');
        $target = userWithRole('agent');
        temporarySwitch($agent);
        $this->postJson("/v1/users/{$target->ulid}/temporary-password")->assertForbidden();

        $admin = userWithRole('admin');
        enableTwoFactor($admin);
        temporarySwitch($admin);
        $this->postJson("/v1/users/{$admin->ulid}/temporary-password")->assertForbidden();
        $super = userWithRole('super-admin');
        $this->postJson("/v1/users/{$super->ulid}/temporary-password")->assertForbidden();
        $this->postJson('/v1/users/01JZZZZZZZZZZZZZZZZZZZZZZZ/temporary-password')->assertNotFound();
        expect(AuditLog::query()->where('action', 'user.password.reset')->exists())->toBeFalse();
    });

    it('🛡️ limite le débit des réinitialisations', function () {
        signedInAdmin();
        $target = userWithRole('agent');
        foreach (range(1, 10) as $ignored) {
            $this->postJson("/v1/users/{$target->ulid}/temporary-password")->assertOk();
        }
        $this->postJson("/v1/users/{$target->ulid}/temporary-password")->assertTooManyRequests();
    });
});

it('n\'affecte pas un compte existant : son mot de passe actuel reste valable, sans changement imposé', function () {
    $agent = userWithRole('agent', ['username' => 'mamie']);

    temporaryLogin('mamie', TEST_PASSWORD)->assertNoContent();
    $this->getJson('/v1/auth/me')->assertJsonPath('data.must_change_password', false);
    expect(Ticket::query()->count())->toBe(0)->and($agent->fresh()->must_change_password)->toBeFalse();
    $this->getJson('/v1/tickets')->assertOk();
});
