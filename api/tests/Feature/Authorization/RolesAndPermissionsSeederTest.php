<?php

/*
 * US-0.6 (socle) — Rôles initiaux et permissions.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('crée les cinq rôles initiaux', function () {
    expect(Role::query()->pluck('name')->sort()->values()->all())
        ->toBe(['admin', 'agent', 'quality', 'super-admin', 'supervisor']);
});

it('est idempotent', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::query()->count())->toBe(5)
        ->and(Permission::query()->count())->toBe(count(PermissionEnum::cases()));
});

it('donne toutes les permissions au super admin', function () {
    expect(Role::findByName(RoleEnum::SuperAdmin->value)->permissions()->count())
        ->toBe(count(PermissionEnum::cases()));
});

it('limite le rôle qualité à la lecture', function () {
    $names = Role::findByName(RoleEnum::Quality->value)->permissions()->pluck('name');

    expect($names)->not->toBeEmpty();
    $names->each(fn (string $name) => expect($name)->toEndWith('.view'));
});

it('ne donne à l\'agent aucune permission d\'administration', function () {
    $names = Role::findByName(RoleEnum::Agent->value)->permissions()->pluck('name')->all();

    expect($names)->not->toContain(PermissionEnum::UsersCreate->value)
        ->not->toContain(PermissionEnum::RolesManage->value)
        ->not->toContain(PermissionEnum::AuditView->value);
});

it('exige la 2FA pour les rôles à privilèges uniquement', function () {
    expect(RoleEnum::SuperAdmin->requiresTwoFactor())->toBeTrue()
        ->and(RoleEnum::Admin->requiresTwoFactor())->toBeTrue()
        ->and(RoleEnum::Supervisor->requiresTwoFactor())->toBeTrue()
        ->and(RoleEnum::Agent->requiresTwoFactor())->toBeFalse()
        ->and(RoleEnum::Quality->requiresTwoFactor())->toBeFalse();
});
