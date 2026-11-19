<?php

/*
 * US-0.2 — Double authentification (TOTP) + codes de récupération.
 */

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

function registerEnrollmentProbe(): void
{
    Route::middleware(['api', 'auth:sanctum', 'two-factor.enrolled'])
        ->get('v1/_probe/protected', fn () => response()->json(['ok' => true]));
}

// --- Enrôlement --------------------------------------------------------------

describe('enrôlement', function () {
    beforeEach(function () {
        $this->user = userWithRole('agent');
        $this->actingAs($this->user, 'web');
    });

    it('génère un secret, une URL otpauth et un QR code SVG', function () {
        $response = $this->postJson('/v1/auth/two-factor')->assertOk();

        expect($response->json('data.secret'))->toMatch('/^[A-Z2-7]{32}$/')
            ->and($response->json('data.otpauth_url'))->toStartWith('otpauth://totp/')->toContain(urlencode($this->user->email))
            ->and($response->json('data.qr_svg'))->toContain('<svg');

        $user = $this->user->fresh();
        expect($user->two_factor_secret)->toBe($response->json('data.secret'))
            ->and($user->two_factor_confirmed_at)->toBeNull();
    });

    it('🛡️ stocke le secret chiffré en base', function () {
        $secret = $this->postJson('/v1/auth/two-factor')->json('data.secret');

        $raw = DB::table('users')->where('id', $this->user->id)->value('two_factor_secret');

        expect($raw)->not->toBe($secret)->not->toContain($secret);
    });

    it('refuse un nouvel enrôlement si la 2FA est déjà active (409)', function () {
        enableTwoFactor($this->user);

        $this->postJson('/v1/auth/two-factor')->assertStatus(409);
    });

    it('confirme avec un code valide et renvoie 8 codes de récupération une seule fois', function () {
        $this->postJson('/v1/auth/two-factor');

        $response = $this->postJson('/v1/auth/two-factor/confirm', ['code' => totp($this->user)])->assertOk();

        $codes = $response->json('data.recovery_codes');
        expect($codes)->toHaveCount(8)
            ->and(array_unique($codes))->toHaveCount(8)
            ->each->toMatch('/^[a-z0-9]{5}-[a-z0-9]{5}$/');

        expect($this->user->fresh()->two_factor_confirmed_at)->not->toBeNull();
        expect(AuditLog::query()->where('action', 'auth.two_factor.enabled')->exists())->toBeTrue();

        $raw = DB::table('users')->where('id', $this->user->id)->value('two_factor_recovery_codes');
        expect($raw)->not->toContain($codes[0]);
    });

    it('refuse un code de confirmation invalide', function () {
        $this->postJson('/v1/auth/two-factor');

        $this->postJson('/v1/auth/two-factor/confirm', ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['code']]);
    });

    it('refuse une confirmation sans enrôlement en cours (409)', function () {
        $this->postJson('/v1/auth/two-factor/confirm', ['code' => '123456'])->assertStatus(409);
    });

    it('🛡️ limite les tentatives de confirmation (429)', function () {
        $this->postJson('/v1/auth/two-factor');

        foreach (range(1, 5) as $_) {
            $this->postJson('/v1/auth/two-factor/confirm', ['code' => '000000'])->assertStatus(422);
        }

        $this->postJson('/v1/auth/two-factor/confirm', ['code' => totp($this->user)])->assertStatus(429);
    });
});

// --- Connexion en deux étapes ------------------------------------------------

describe('connexion en deux étapes', function () {
    beforeEach(function () {
        $this->user = userWithRole('agent');
        $this->codes = enableTwoFactor($this->user);
    });

    it('ne crée pas la session après le seul mot de passe', function () {
        signIn($this->user)
            ->assertOk()
            ->assertJsonPath('two_factor_required', true);

        $this->assertGuest('web');
        $this->resetAuthState()->getJson('/v1/auth/me')->assertUnauthorized();
    });

    it('ouvre la session avec un code TOTP valide', function () {
        signIn($this->user);

        $this->postJson('/v1/auth/two-factor/challenge', ['code' => totp($this->user)])->assertNoContent();

        $this->assertAuthenticatedAs($this->user, 'web');
        expect(AuditLog::query()->where('action', 'auth.login.succeeded')->sole()->metadata)
            ->toBe(['method' => 'totp']);
    });

    it('ouvre la session avec un code de récupération, consommé', function () {
        signIn($this->user);

        $this->postJson('/v1/auth/two-factor/challenge', ['recovery_code' => $this->codes[0]])->assertNoContent();

        $this->assertAuthenticatedAs($this->user, 'web');
        expect($this->user->fresh()->two_factor_recovery_codes)->toHaveCount(7)->not->toContain($this->codes[0]);
        expect(AuditLog::query()->where('action', 'auth.two_factor.recovery_code_used')->exists())->toBeTrue();
    });

    it('refuse le défi sans étape mot de passe préalable (401)', function () {
        $this->postJson('/v1/auth/two-factor/challenge', ['code' => totp($this->user)])->assertUnauthorized();
    });

    it('refuse le défi après expiration (5 minutes)', function () {
        signIn($this->user);
        $this->travel(6)->minutes();

        $this->postJson('/v1/auth/two-factor/challenge', ['code' => totp($this->user)])->assertUnauthorized();
        $this->assertGuest('web');
    });

    it('refuse un code invalide', function () {
        signIn($this->user);

        $this->postJson('/v1/auth/two-factor/challenge', ['code' => '000000'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['code']]);

        $this->assertGuest('web');
    });

    it('🛡️ refuse des types et formats inattendus', function (array $payload) {
        signIn($this->user);

        $this->postJson('/v1/auth/two-factor/challenge', $payload)->assertStatus(422);
        $this->assertGuest('web');
    })->with([
        'aucun code' => [[]],
        'tableau' => [['code' => ['123456']]],
        'trop long' => [['code' => str_repeat('1', 50)]],
        'lettres' => [['code' => 'abcdef']],
        'injection' => [['recovery_code' => "' OR 1=1 --"]],
    ]);

    it('🛡️ bloque après 5 codes invalides (429)', function () {
        signIn($this->user);

        foreach (range(1, 5) as $_) {
            $this->postJson('/v1/auth/two-factor/challenge', ['code' => '000000'])->assertStatus(422);
        }

        $this->postJson('/v1/auth/two-factor/challenge', ['code' => totp($this->user)])->assertStatus(429);
        $this->assertGuest('web');
    });

    it('🛡️ refuse le rejeu d\'un code TOTP déjà utilisé', function () {
        signIn($this->user);
        $code = totp($this->user);
        $this->postJson('/v1/auth/two-factor/challenge', ['code' => $code])->assertNoContent();

        $this->postJson('/v1/auth/logout');
        $this->resetAuthState();
        signIn($this->user);

        $this->postJson('/v1/auth/two-factor/challenge', ['code' => $code])->assertStatus(422);
    });

    it('🛡️ refuse la réutilisation d\'un code de récupération', function () {
        signIn($this->user);
        $this->postJson('/v1/auth/two-factor/challenge', ['recovery_code' => $this->codes[1]]);
        $this->postJson('/v1/auth/logout');
        $this->resetAuthState();
        signIn($this->user);

        $this->postJson('/v1/auth/two-factor/challenge', ['recovery_code' => $this->codes[1]])->assertStatus(422);
    });
});

// --- Concurrence -------------------------------------------------------------

describe('concurrence', function () {
    beforeEach(function () {
        $this->user = userWithRole('agent');
        $this->codes = enableTwoFactor($this->user);
        $this->service = app(TwoFactorAuthenticator::class);
    });

    it('⚡ n\'accepte un même code TOTP qu\'une fois, même lu par deux requêtes simultanées', function () {
        // Deux requêtes parallèles chargent le même état de l'utilisateur…
        $requestA = User::query()->findOrFail($this->user->id);
        $requestB = User::query()->findOrFail($this->user->id);
        $code = totp($this->user);

        // …la première consomme le code, la seconde arrive avec un état périmé.
        expect($this->service->verifyTotp($requestA, $code))->toBeTrue()
            ->and($this->service->verifyTotp($requestB, $code))->toBeFalse();
    });

    it('⚡ n\'accepte un même code de récupération qu\'une fois, même lu par deux requêtes simultanées', function () {
        $requestA = User::query()->findOrFail($this->user->id);
        $requestB = User::query()->findOrFail($this->user->id);

        expect($this->service->consumeRecoveryCode($requestA, $this->codes[2]))->toBeTrue()
            ->and($this->service->consumeRecoveryCode($requestB, $this->codes[2]))->toBeFalse();

        expect($this->user->fresh()->two_factor_recovery_codes)->toHaveCount(7);
    });
});

// --- Obligation selon le rôle -------------------------------------------------

describe('obligation selon le rôle', function () {
    it('bloque un administrateur sans 2FA sur toute route métier', function (string $role) {
        registerEnrollmentProbe();
        $admin = userWithRole($role);

        signIn($admin)->assertNoContent();

        $this->getJson('/v1/_probe/protected')
            ->assertForbidden()
            ->assertJsonPath('type', 'https://crm.local/problems/two-factor-enrollment-required');

        $this->getJson('/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.two_factor.required', true)
            ->assertJsonPath('data.two_factor.enabled', false);

        $this->postJson('/v1/auth/two-factor')->assertOk();
    })->with(['super-admin', 'admin', 'supervisor']);

    it('laisse passer un agent sans 2FA', function () {
        registerEnrollmentProbe();
        $this->actingAs(userWithRole('agent'), 'web');

        $this->getJson('/v1/_probe/protected')->assertOk();
    });

    it('laisse passer un administrateur avec 2FA active', function () {
        registerEnrollmentProbe();
        signedInAdmin();

        $this->getJson('/v1/_probe/protected')->assertOk();
    });
});

// --- Désactivation -----------------------------------------------------------

describe('désactivation', function () {
    it('permet à un agent de désactiver sa 2FA avec son mot de passe', function () {
        $agent = userWithRole('agent');
        enableTwoFactor($agent);
        $this->actingAs($agent, 'web');

        $this->deleteJson('/v1/auth/two-factor', ['password' => TEST_PASSWORD])->assertNoContent();

        $fresh = $agent->fresh();
        expect($fresh->two_factor_confirmed_at)->toBeNull()
            ->and($fresh->two_factor_secret)->toBeNull()
            ->and($fresh->two_factor_recovery_codes)->toBeNull();
        expect(AuditLog::query()->where('action', 'auth.two_factor.disabled')->exists())->toBeTrue();
    });

    it('🛡️ exige le mot de passe actuel', function () {
        $agent = userWithRole('agent');
        enableTwoFactor($agent);
        $this->actingAs($agent, 'web');

        $this->deleteJson('/v1/auth/two-factor', ['password' => 'mauvais'])->assertStatus(422);
        expect($agent->fresh()->two_factor_confirmed_at)->not->toBeNull();
    });

    it('🛡️ interdit la désactivation pour un rôle qui exige la 2FA', function () {
        $admin = signedInAdmin();

        $this->deleteJson('/v1/auth/two-factor', ['password' => TEST_PASSWORD])->assertForbidden();
        expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();
    });
});
