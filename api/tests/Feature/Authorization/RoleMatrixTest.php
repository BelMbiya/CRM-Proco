<?php

/*
 * US-0.6 — Matrice rôles × permissions.
 */

use App\Enums\Permission as PermissionEnum;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;

function signedInWithTwoFactor(string $role): User
{
    $user = userWithRole($role);
    enableTwoFactor($user);
    test()->actingAs($user, 'web');

    return $user;
}

// --- Consultation --------------------------------------------------------------

it('liste les permissions groupées par module, avec libellés', function () {
    signedInAdmin('super-admin');

    $response = $this->getJson('/v1/permissions')->assertOk();

    $response->assertJsonStructure(['data' => [['module', 'label', 'permissions' => [['name', 'label']]]]]);

    $all = collect($response->json('data'))->flatMap(fn ($group) => array_column($group['permissions'], 'name'));
    expect($all->sort()->values()->all())
        ->toBe(collect(PermissionEnum::cases())->map->value->sort()->values()->all());
});

it('liste les rôles avec leurs permissions et le nombre d\'utilisateurs', function () {
    signedInAdmin('super-admin');
    userWithRole('agent');
    userWithRole('agent');

    $response = $this->getJson('/v1/roles')->assertOk();

    $agent = collect($response->json('data'))->firstWhere('name', 'agent');
    $superAdmin = collect($response->json('data'))->firstWhere('name', 'super-admin');

    expect($agent)->toMatchArray(['label' => 'Agent', 'users_count' => 2, 'requires_two_factor' => false, 'editable' => true])
        ->and($superAdmin['editable'])->toBeFalse()
        ->and($superAdmin['permissions'])->toHaveCount(count(PermissionEnum::cases()));
});

it('🛡️ refuse la matrice au rôle qualité (décision du 2026-11-20)', function () {
    $this->actingAs(userWithRole('quality'), 'web');

    $this->getJson('/v1/roles')->assertForbidden();
    $this->getJson('/v1/permissions')->assertForbidden();
});

it('🛡️ refuse la consultation à un agent', function () {
    $this->actingAs(userWithRole('agent'), 'web');

    $this->getJson('/v1/roles')->assertForbidden();
    $this->getJson('/v1/permissions')->assertForbidden();
});

// --- Modification --------------------------------------------------------------

describe('modification', function () {
    it('remplace les permissions d\'un rôle et audite avant/après', function () {
        $superAdmin = signedInAdmin('super-admin');
        $before = Role::findByName('supervisor', 'web')->permissions->pluck('name')->sort()->values()->all();

        $this->putJson('/v1/roles/supervisor/permissions', ['permissions' => ['users.view', 'audit.view', 'settings.view']])
            ->assertOk()
            ->assertJsonPath('data.permissions', ['audit.view', 'settings.view', 'users.view']);

        $log = AuditLog::query()->where('action', 'role.permissions.updated')->sole();
        expect($log->actor_id)->toBe($superAdmin->id)
            ->and($log->target_id)->toBe('supervisor')
            ->and($log->changes)->toEqual([
                'before' => ['permissions' => $before],
                'after' => ['permissions' => ['audit.view', 'settings.view', 'users.view']],
            ]);
    });

    it('⚡ applique le changement immédiatement (cache des permissions invalidé)', function () {
        $supervisor = userWithRole('supervisor');
        enableTwoFactor($supervisor);

        $this->actingAs($supervisor, 'web')->getJson('/v1/users')->assertOk();

        $superAdmin = userWithRole('super-admin');
        enableTwoFactor($superAdmin);
        $this->switchUser($superAdmin)
            ->putJson('/v1/roles/supervisor/permissions', ['permissions' => ['audit.view']])
            ->assertOk();

        $this->switchUser($supervisor->fresh())->getJson('/v1/users')->assertForbidden();
    });

    it('🛡️ réserve la modification au super admin', function (string $role) {
        signedInWithTwoFactor($role);
        $before = Role::findByName('agent', 'web')->permissions->pluck('name')->sort()->values()->all();

        $this->putJson('/v1/roles/agent/permissions', ['permissions' => ['users.view']])->assertForbidden();

        expect(Role::findByName('agent', 'web')->fresh()->permissions->pluck('name')->sort()->values()->all())->toBe($before);
    })->with(['admin', 'supervisor', 'quality']);

    it('🛡️ interdit de modifier le rôle super admin (il a toujours tout)', function () {
        signedInAdmin('super-admin');

        $this->putJson('/v1/roles/super-admin/permissions', ['permissions' => []])->assertForbidden();

        expect(Role::findByName('super-admin', 'web')->permissions)->toHaveCount(count(PermissionEnum::cases()));
    });

    it('🛡️ refuse une permission inconnue ou un format inattendu', function (mixed $permissions) {
        signedInAdmin('super-admin');

        $this->putJson('/v1/roles/agent/permissions', ['permissions' => $permissions])->assertStatus(422);
    })->with([
        'inconnue' => [['users.view', 'tickets.delete-all']],
        'pas un tableau' => ['users.view'],
        'doublon' => [['users.view', 'users.view']],
    ]);

    it('accepte de vider les permissions d\'un rôle', function () {
        signedInAdmin('super-admin');

        $this->putJson('/v1/roles/supervisor/permissions', ['permissions' => []])
            ->assertOk()
            ->assertJsonPath('data.permissions', []);
    });

    it('renvoie 404 pour un rôle inconnu', function () {
        signedInAdmin('super-admin');

        $this->putJson('/v1/roles/dieu/permissions', ['permissions' => []])->assertNotFound();
    });
});
