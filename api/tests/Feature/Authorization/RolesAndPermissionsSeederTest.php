<?php

/*
 * US-0.6 (socle) — Rôles initiaux et permissions.
 */

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;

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

it('limite le rôle qualité à la lecture, plus la gestion des référentiels (équipes, catégories)', function () {
    $names = Role::findByName(RoleEnum::Quality->value)->permissions()->pluck('name');
    $allowed = ['view', 'view-all', 'export'];

    expect($names)->not->toBeEmpty()->toContain('tickets.view-all')->toContain('tickets.export')
        ->not->toContain('audit.view')->not->toContain('roles.view');
    $names->reject(fn (string $name) => in_array($name, ['teams.manage', 'categories.manage', 'campaigns.manage'], true))
        ->each(fn (string $name) => expect(explode('.', $name)[1])->toBeIn($allowed));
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

it('ajoute les permissions d\'un nouveau module aux rôles qui les prévoient, sans écraser la matrice', function () {
    // Le Super Admin a retiré une permission existante à l'agent…
    Role::findByName('agent', 'web')->revokePermissionTo('customers.update');
    // …et une permission du module « tickets » n'existait pas encore.
    Permission::findByName('tickets.create', 'web')->delete();

    $this->seed(RolesAndPermissionsSeeder::class);

    $agent = Role::findByName('agent', 'web')->fresh();
    expect($agent->hasPermissionTo('tickets.create'))->toBeTrue()
        ->and($agent->hasPermissionTo('customers.update'))->toBeFalse();
});
