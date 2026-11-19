<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Synchronise rôles et permissions depuis les enums (idempotent).
 * Les permissions par défaut ne sont attribuées qu'à la création du rôle :
 * une matrice modifiée ensuite par le Super Admin n'est pas écrasée.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionEnum::cases() as $permission) {
            Permission::findOrCreate($permission->value, 'web');
        }

        foreach (RoleEnum::cases() as $roleEnum) {
            $role = Role::query()->where('name', $roleEnum->value)->where('guard_name', 'web')->first();

            if ($role === null) {
                $role = Role::create(['name' => $roleEnum->value, 'guard_name' => 'web']);
                $role->syncPermissions(array_map(fn (PermissionEnum $p) => $p->value, $roleEnum->defaultPermissions()));
            }

            // Le Super Admin reçoit toujours toutes les permissions, y compris les nouvelles.
            if ($roleEnum === RoleEnum::SuperAdmin) {
                $role->syncPermissions(array_map(fn (PermissionEnum $p) => $p->value, PermissionEnum::cases()));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
