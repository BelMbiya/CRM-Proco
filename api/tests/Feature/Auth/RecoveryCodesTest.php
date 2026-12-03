<?php

/*
 * Régénération des codes de récupération 2FA : autant de fois que nécessaire, seul le DERNIER
 * jeu généré est valable (les précédents, utilisés ou non, sont invalidés).
 */

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\TwoFactorAuthenticator;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->user = userWithRole('agent');
    $this->oldCodes = enableTwoFactor($this->user);
    $this->actingAs($this->user, 'web');
});

function regenerate(string $password = TEST_PASSWORD): TestResponse
{
    return test()->postJson('/v1/auth/two-factor/recovery-codes', ['password' => $password]);
}

it('génère un nouveau jeu de codes, affiché une seule fois', function () {
    $response = regenerate()->assertOk();

    $codes = $response->json('data.recovery_codes');
    expect($codes)->toHaveCount((int) config('crm.two_factor.recovery_codes'))
        ->and(collect($codes)->every(fn ($code) => preg_match('/^[a-z0-9]{5}-[a-z0-9]{5}$/', $code) === 1))->toBeTrue()
        ->and(array_intersect($codes, $this->oldCodes))->toBe([]);
});

it('invalide tous les anciens codes : seul le dernier jeu fonctionne', function () {
    $first = regenerate()->json('data.recovery_codes');
    $second = regenerate()->json('data.recovery_codes');

    $stored = $this->user->fresh()->two_factor_recovery_codes;
    expect($stored)->toBe($second)
        ->and(array_intersect($stored, $first))->toBe([])
        ->and(array_intersect($stored, $this->oldCodes))->toBe([]);
});

it('un ancien code est refusé à la connexion, un nouveau est accepté', function () {
    $codes = regenerate()->json('data.recovery_codes');
    $this->flushSession();
    app('auth')->forgetGuards();

    signIn($this->user)->assertOk()->assertJson(['two_factor_required' => true]);
    $this->postJson('/v1/auth/two-factor/challenge', ['recovery_code' => $this->oldCodes[0]])
        ->assertUnprocessable()->assertJsonValidationErrors('recovery_code');

    $this->postJson('/v1/auth/two-factor/challenge', ['recovery_code' => $codes[0]])->assertNoContent();
});

it('expose le nombre de codes restants sur /auth/me', function () {
    $this->getJson('/v1/auth/me')->assertOk()->assertJsonPath('data.two_factor.recovery_codes_remaining', 8);
});

it('trace la régénération dans le journal d’audit, sans les codes', function () {
    $codes = regenerate()->json('data.recovery_codes');

    $log = AuditLog::query()->where('action', 'auth.two_factor.recovery_codes_regenerated')->sole();
    $serialized = (string) json_encode($log->toArray());
    foreach ([...$codes, ...$this->oldCodes] as $code) {
        expect($serialized)->not->toContain($code);
    }
});

describe('🛡️ attaques', function () {
    it('exige le mot de passe actuel (session volée ≠ nouveaux codes)', function () {
        regenerate('mauvais-mot-de-passe')->assertUnprocessable()->assertJsonValidationErrors('password');
        expect($this->user->fresh()->two_factor_recovery_codes)->toBe($this->oldCodes);
    });

    it('refuse sans 2FA active (409)', function () {
        $other = userWithRole('agent');
        $this->actingAs($other, 'web');

        regenerate()->assertStatus(409);
        expect($other->fresh()->two_factor_recovery_codes)->toBeNull();
    });

    it('refuse un visiteur non connecté (401)', function () {
        $this->flushSession();
        app('auth')->forgetGuards();

        regenerate()->assertUnauthorized();
    });

    it('ne régénère jamais les codes d\'un autre utilisateur (aucun identifiant accepté)', function () {
        $victim = userWithRole('agent');
        $victimCodes = enableTwoFactor($victim);

        $this->postJson('/v1/auth/two-factor/recovery-codes', ['password' => TEST_PASSWORD, 'user_id' => $victim->ulid])->assertOk();

        expect($victim->fresh()->two_factor_recovery_codes)->toBe($victimCodes);
    });

    it('limite les tentatives (force brute sur le mot de passe)', function () {
        foreach (range(1, 10) as $_) {
            regenerate('mauvais-mot-de-passe');
        }

        regenerate()->assertTooManyRequests();
    });
});

it('⚡ un code consommé pendant une régénération ne ressuscite pas l\'ancien jeu', function () {
    // La consommation verrouille la ligne et relit les codes : après régénération, elle ne voit
    // que le nouveau jeu et ne peut pas réécrire l'ancien.
    $codes = regenerate()->json('data.recovery_codes');
    $stale = User::query()->whereKey($this->user->id)->first();

    expect(app(TwoFactorAuthenticator::class)->consumeRecoveryCode($stale, $this->oldCodes[1]))->toBeFalse()
        ->and($this->user->fresh()->two_factor_recovery_codes)->toBe($codes);
});
