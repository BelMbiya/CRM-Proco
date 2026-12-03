<?php

/*
 * US-0.3 — Invitation d'utilisateur (aucune inscription publique).
 *
 * Depuis US-0.10, la création d'un compte ne passe plus par l'e-mail (mot de passe temporaire,
 * voir TemporaryPasswordTest). Les invitations déjà envoyées restent acceptables jusqu'à leur
 * expiration : ce fichier garde leurs garanties (créées ici par l'action d'invitation).
 */

use App\Actions\Users\InviteUser;
use App\Data\Users\InviteUserData;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\UserInvitationNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
});

function invite(array $overrides = []): TestResponse
{
    return test()->postJson('/v1/users', array_merge([
        'name' => 'Awa Diallo',
        'username' => 'awa.diallo',
        'email' => 'awa.diallo@proco.test',
        'role' => 'agent',
    ], $overrides));
}

/** Invitation « à l'ancienne » (compte sans mot de passe + e-mail), comme avant US-0.10. */
function legacyInvite(): User
{
    $actor = User::query()->role('admin')->firstOrFail();

    return app(InviteUser::class)->handle($actor, new InviteUserData('Awa Diallo', 'awa.diallo', 'awa.diallo@proco.test', Role::Agent));
}

function invitationTokenFor(User $user): string
{
    $token = null;

    Notification::assertSentTo($user, UserInvitationNotification::class, function (UserInvitationNotification $n) use (&$token) {
        $token = $n->token;

        return true;
    });

    return (string) $token;
}

function acceptInvitation(string $email, string $token, string $password = 'Une-Phrase-Tres-Solide-42'): TestResponse
{
    return test()->postJson('/v1/invitations/accept', [
        'email' => $email,
        'token' => $token,
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

// --- Pas d'inscription publique ----------------------------------------------

it('n\'expose aucune route d\'inscription publique', function (string $uri) {
    $this->postJson($uri, ['name' => 'x', 'email' => 'x@x.test', 'password' => 'x'])->assertNotFound();
})->with(['/v1/auth/register', '/v1/register', '/register']);

// --- Invitation --------------------------------------------------------------

it('une invitation à l\'ancienne crée un compte sans mot de passe et envoie le lien', function () {
    $admin = signedInAdmin();
    $user = legacyInvite();

    expect($user->password)->toBeNull();
    Notification::assertSentTo($user, UserInvitationNotification::class);
    $log = AuditLog::query()->where('action', 'user.invited')->sole();
    expect($log->actor_id)->toBe($admin->id)->and($log->target_id)->toBe($user->ulid);
    $this->getJson("/v1/users/{$user->ulid}")->assertJsonPath('data.invitation_pending', true);
});

it('⚡ envoie l\'invitation par la file, après validation de la transaction', function () {
    $notification = new UserInvitationNotification('token', now()->addHour());

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->afterCommit)->toBeTrue();
});

it('construit un lien vers le front avec le jeton dans le fragment (jamais envoyé aux serveurs)', function () {
    $notification = new UserInvitationNotification('jeton-secret', now()->addHours(48));
    $user = User::factory()->make(['email' => 'awa@proco.test']);

    $url = $notification->acceptUrl($user);

    expect($url)->toStartWith(config('crm.frontend_url').'/invitation#')
        ->toContain('token=jeton-secret')
        ->not->toContain('?');
});

it('🛡️ un utilisateur invité ne peut pas se connecter avant d\'avoir défini son mot de passe', function () {
    signedInAdmin();
    legacyInvite();
    $this->resetAuthState();
    auth('web')->logout();

    $this->postJson('/v1/auth/login', ['login' => 'awa.diallo@proco.test', 'password' => ''])->assertStatus(422);
    $this->postJson('/v1/auth/login', ['login' => 'awa.diallo@proco.test', 'password' => 'nimporte-quoi-123'])->assertStatus(422);
});

it('🛡️ ignore les champs injectés (mass assignment)', function () {
    signedInAdmin();

    invite([
        'password' => 'Mot-De-Passe-Impose-123',
        'is_active' => false,
        'roles' => ['super-admin'],
        'two_factor_confirmed_at' => now()->toIso8601String(),
        'id' => 1,
    ])->assertCreated();

    $user = User::query()->where('email', 'awa.diallo@proco.test')->sole();
    expect(Hash::check('Mot-De-Passe-Impose-123', (string) $user->password))->toBeFalse()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->two_factor_confirmed_at)->toBeNull()
        ->and($user->getRoleNames()->all())->toBe(['agent']);
});

it('🛡️ refuse des types inattendus', function () {
    signedInAdmin();

    invite(['email' => ['awa@proco.test']])->assertStatus(422);
    invite(['role' => ['admin']])->assertStatus(422);
    invite(['name' => str_repeat('a', 500)])->assertStatus(422);
});

it('enregistre le username normalisé', function () {
    signedInAdmin();

    invite(['username' => '  Awa.Diallo '])->assertCreated()->assertJsonPath('data.username', 'awa.diallo');
});

it('refuse un username mal formé', function (string $username) {
    signedInAdmin();

    invite(['username' => $username])->assertStatus(422)->assertJsonStructure(['errors' => ['username']]);
})->with([
    'trop court' => 'ab',
    'trop long' => str_repeat('a', 31),
    'commence par un chiffre' => '1awa',
    'espace' => 'awa diallo',
    'accent' => 'awà',
    'caractère interdit' => 'awa@diallo',
]);

it('refuse un username réservé', function (string $username) {
    signedInAdmin();

    invite(['username' => $username])->assertStatus(422)->assertJsonStructure(['errors' => ['username']]);
})->with(['admin', 'root', 'system', 'support', 'superadmin']);

it('refuse un username déjà utilisé, quelle que soit la casse', function () {
    signedInAdmin();
    User::factory()->create(['username' => 'awa.diallo']);

    invite(['username' => 'AWA.DIALLO', 'email' => 'autre@proco.test'])->assertStatus(422)->assertJsonStructure(['errors' => ['username']]);
});

it('refuse un e-mail déjà utilisé', function () {
    signedInAdmin();
    User::factory()->create(['email' => 'awa.diallo@proco.test']);

    invite()->assertStatus(422)->assertJsonStructure(['errors' => ['email']]);
});

it('refuse un e-mail déjà utilisé avec une autre casse', function () {
    signedInAdmin();
    User::factory()->create(['email' => 'awa.diallo@proco.test']);

    invite(['email' => 'AWA.Diallo@proco.test'])->assertStatus(422);
});

it('refuse un rôle inconnu', function () {
    signedInAdmin();

    invite(['role' => 'dieu'])->assertStatus(422)->assertJsonStructure(['errors' => ['role']]);
});

it('🛡️ refuse l\'invitation à un agent (403)', function () {
    $this->actingAs(userWithRole('agent'), 'web');

    invite()->assertForbidden();
    expect(User::query()->where('email', 'awa.diallo@proco.test')->exists())->toBeFalse();
});

it('🛡️ refuse à un admin d\'inviter un super admin (403)', function () {
    signedInAdmin('admin');

    invite(['role' => 'super-admin'])->assertForbidden();
});

it('permet au super admin d\'inviter un admin', function () {
    signedInAdmin('super-admin');

    invite(['role' => 'admin'])->assertCreated();
});

it('🛡️ refuse l\'invitation sans session (401)', function () {
    invite()->assertUnauthorized();
});

// --- Acceptation -------------------------------------------------------------

describe('acceptation', function () {
    beforeEach(function () {
        signedInAdmin();
        $this->invited = legacyInvite();
        $this->token = invitationTokenFor($this->invited);
        auth('web')->logout();
        $this->resetAuthState();
    });

    it('définit le mot de passe et permet ensuite la connexion', function () {
        acceptInvitation('awa.diallo@proco.test', $this->token)->assertNoContent();

        $fresh = $this->invited->fresh();
        expect($fresh->password)->not->toBeNull()
            ->and($fresh->email_verified_at)->not->toBeNull()
            ->and($fresh->password_changed_at)->not->toBeNull();

        expect(AuditLog::query()->where('action', 'user.invitation.accepted')->exists())->toBeTrue();

        $this->postJson('/v1/auth/login', ['login' => 'awa.diallo@proco.test', 'password' => 'Une-Phrase-Tres-Solide-42'])
            ->assertNoContent();
    });

    it('🛡️ n\'accepte le lien qu\'une seule fois', function () {
        acceptInvitation('awa.diallo@proco.test', $this->token)->assertNoContent();

        acceptInvitation('awa.diallo@proco.test', $this->token, 'Autre-Phrase-Tres-Solide-43')->assertForbidden();
    });

    it('🛡️ refuse un jeton modifié', function () {
        acceptInvitation('awa.diallo@proco.test', $this->token.'x')->assertForbidden();
        acceptInvitation('awa.diallo@proco.test', strrev($this->token))->assertForbidden();
    });

    it('🛡️ refuse un jeton valide présenté pour un autre e-mail', function () {
        User::factory()->create(['email' => 'autre@proco.test', 'password' => null]);

        acceptInvitation('autre@proco.test', $this->token)->assertForbidden();
    });

    it('🛡️ refuse un lien expiré (48 h)', function () {
        $this->travel(49)->hours();

        acceptInvitation('awa.diallo@proco.test', $this->token)->assertForbidden();
    });

    it('🛡️ répond pareil pour un e-mail inconnu (pas d\'énumération)', function () {
        $unknown = acceptInvitation('inconnu@proco.test', $this->token);
        $tampered = acceptInvitation('awa.diallo@proco.test', 'faux');

        expect($unknown->status())->toBe(403)
            ->and($unknown->json('detail'))->toBe($tampered->json('detail'));
    });

    it('applique la politique de mot de passe', function () {
        acceptInvitation('awa.diallo@proco.test', $this->token, 'court')
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['password']]);

        expect($this->invited->fresh()->password)->toBeNull();
    });

    it('🛡️ refuse un compte désactivé entre-temps', function () {
        $this->invited->update(['is_active' => false]);

        acceptInvitation('awa.diallo@proco.test', $this->token)->assertForbidden();
    });
});

// --- Renvoi ------------------------------------------------------------------

describe('renvoi', function () {
    it('invalide l\'ancien lien et en émet un nouveau', function () {
        signedInAdmin();
        $invited = legacyInvite();
        $oldToken = invitationTokenFor($invited);

        Notification::fake();
        $this->postJson("/v1/users/{$invited->ulid}/invitation")->assertAccepted();
        $newToken = invitationTokenFor($invited);

        expect($newToken)->not->toBe($oldToken);

        auth('web')->logout();
        $this->resetAuthState();

        acceptInvitation('awa.diallo@proco.test', $oldToken)->assertForbidden();
        acceptInvitation('awa.diallo@proco.test', $newToken)->assertNoContent();
    });

    it('refuse le renvoi pour un compte déjà activé (409)', function () {
        signedInAdmin();
        $active = userWithRole('agent');

        $this->postJson("/v1/users/{$active->ulid}/invitation")->assertStatus(409);
    });

    it('🛡️ refuse le renvoi à un agent (403)', function () {
        $pending = User::factory()->create(['password' => null]);
        $this->actingAs(userWithRole('agent'), 'web');

        $this->postJson("/v1/users/{$pending->ulid}/invitation")->assertForbidden();
    });

    it('renvoie 404 pour un identifiant inconnu ou numérique', function () {
        signedInAdmin();
        $pending = User::factory()->create(['password' => null]);

        $this->postJson('/v1/users/01JZZZZZZZZZZZZZZZZZZZZZZZ/invitation')->assertNotFound();
        $this->postJson("/v1/users/{$pending->id}/invitation")->assertNotFound();
    });
});
