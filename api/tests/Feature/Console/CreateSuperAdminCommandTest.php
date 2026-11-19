<?php

/*
 * Amorçage : création du premier Super Admin en ligne de commande (aucune inscription publique).
 */

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

const STRONG = 'Une-Phrase-Tres-Solide-42';

function runCreateSuperAdmin(string $username = 'chef.projet', string $password = STRONG, ?string $confirmation = null)
{
    return test()->artisan('crm:create-super-admin')
        ->expectsQuestion('Nom complet', 'Chef de Projet')
        ->expectsQuestion('Identifiant (username)', $username)
        ->expectsQuestion('Adresse e-mail', 'chef.projet@proco.test')
        ->expectsQuestion('Mot de passe', $password)
        ->expectsQuestion('Confirmez le mot de passe', $confirmation ?? $password);
}

it('crée le premier super admin', function () {
    runCreateSuperAdmin()->assertSuccessful();

    $user = User::query()->where('username', 'chef.projet')->sole();

    expect($user->hasRole('super-admin'))->toBeTrue()
        ->and(Hash::check(STRONG, (string) $user->password))->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->is_active)->toBeTrue();

    $log = AuditLog::query()->where('action', 'user.super_admin_bootstrapped')->sole();
    expect($log->actor_id)->toBeNull()->and($log->metadata)->toBe(['channel' => 'cli']);
});

it('🛡️ refuse s\'il existe déjà un super admin actif', function () {
    userWithRole('super-admin');

    $this->artisan('crm:create-super-admin')
        ->expectsOutputToContain('existe déjà')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
});

it('🛡️ applique la politique de mot de passe', function () {
    runCreateSuperAdmin(password: 'court')->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('🛡️ refuse une confirmation différente', function () {
    runCreateSuperAdmin(confirmation: 'Autre-Phrase-Tres-Solide-43')->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('🛡️ refuse un username réservé ou invalide', function (string $username) {
    runCreateSuperAdmin(username: $username)->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with(['admin', 'A B']);

it('🛡️ refuse le mode non interactif (le mot de passe ne passe jamais en argument)', function () {
    $this->artisan('crm:create-super-admin', ['--no-interaction' => true])->assertFailed();
});
