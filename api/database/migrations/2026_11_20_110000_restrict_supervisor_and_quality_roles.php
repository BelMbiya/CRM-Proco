<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/*
 * Décision du 2026-11-20 appliquée aux bases existantes (le seeder ne modifie pas les rôles déjà
 * créés) : superviseur et qualité perdent rôles + audit, gagnent équipes + catégories.
 * Sur une base neuve, les rôles n'existent pas encore : le seeder applique les nouveaux défauts.
 */
return new class extends Migration
{
    private const REVOKE = ['roles.view', 'roles.manage', 'audit.view'];

    private const GRANT = ['teams.manage', 'categories.manage'];

    public function up(): void
    {
        $this->apply(revoke: self::REVOKE, grant: self::GRANT);
    }

    public function down(): void
    {
        $this->apply(revoke: self::GRANT, grant: ['audit.view']);
    }

    /**
     * @param  list<string>  $revoke
     * @param  list<string>  $grant
     */
    private function apply(array $revoke, array $grant): void
    {
        $existing = Permission::query()->where('guard_name', 'web')->pluck('name')->all();

        foreach (['supervisor', 'quality'] as $name) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();
            if ($role === null) {
                continue;
            }

            foreach (array_intersect($revoke, $existing) as $permission) {
                $role->revokePermissionTo($permission);
            }
            $role->givePermissionTo(array_values(array_intersect($grant, $existing)));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
