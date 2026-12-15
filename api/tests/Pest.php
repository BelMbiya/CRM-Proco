<?php

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

const TEST_PASSWORD = 'Correct-Horse-Battery-9';

require_once __DIR__.'/Helpers/Campaigns.php';

/**
 * Crée un utilisateur actif avec le rôle donné (mot de passe : TEST_PASSWORD).
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(string $role, array $attributes = []): User
{
    $user = User::factory()->create(array_merge(['password' => TEST_PASSWORD], $attributes));
    $user->assignRole($role);

    return $user;
}

/**
 * Active la 2FA d'un utilisateur et renvoie ses codes de récupération.
 *
 * @return list<string>
 */
function enableTwoFactor(User $user): array
{
    $codes = ['aaaaa-11111', 'bbbbb-22222', 'ccccc-33333', 'ddddd-44444', 'eeeee-55555', 'fffff-66666', 'ggggg-77777', 'hhhhh-88888'];

    $user->forceFill([
        'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
        'two_factor_recovery_codes' => $codes,
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $codes;
}

/**
 * Code TOTP courant d'un utilisateur.
 */
function totp(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp((string) $user->fresh()?->two_factor_secret);
}

/**
 * Connexion réelle par l'API (session + Sanctum), sans étape 2FA.
 */
function signIn(User $user, string $password = TEST_PASSWORD): TestResponse
{
    return test()->postJson('/v1/auth/login', ['login' => $user->email, 'password' => $password]);
}

/**
 * Administrateur prêt à l'emploi : 2FA active, session ouverte.
 */
function signedInAdmin(string $role = 'admin'): User
{
    $admin = userWithRole($role);
    enableTwoFactor($admin);
    test()->actingAs($admin, 'web');

    return $admin;
}

/**
 * Utilisateur connecté (2FA active) rattaché à une équipe.
 */
function signedInMember(Team $team, string $role = 'agent'): User
{
    $user = signedInAdmin($role);
    $user->forceFill(['team_id' => $team->id])->save();

    return $user;
}
