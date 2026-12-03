<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Synchronise rôles et permissions depuis les enums (idempotent).
 * Les permissions par défaut sont attribuées à la création du rôle, puis seules les permissions
 * NOUVELLES (nouveau module) sont ajoutées aux rôles qui les prévoient : une matrice modifiée
 * par le Super Admin n'est jamais écrasée.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Permissions apparues dans cette version (ex. nouveau module) : elles seront accordées
        // aux rôles qui les prévoient par défaut, sans toucher aux réglages existants de la matrice.
        $existing = Permission::query()->where('guard_name', 'web')->pluck('name')->all();
        $created = [];

        foreach (PermissionEnum::cases() as $permission) {
            if (! in_array($permission->value, $existing, true)) {
                Permission::create(['name' => $permission->value, 'guard_name' => 'web']);
                $created[] = $permission->value;
            }
        }

        foreach (RoleEnum::cases() as $roleEnum) {
            $role = Role::query()->where('name', $roleEnum->value)->where('guard_name', 'web')->first();
            $defaults = array_map(fn (PermissionEnum $p) => $p->value, $roleEnum->defaultPermissions());

            if ($role === null) {
                $role = Role::create(['name' => $roleEnum->value, 'guard_name' => 'web']);
                $role->syncPermissions($defaults);
            } else {
                $newDefaults = array_values(array_intersect($defaults, $created));

                if ($newDefaults !== []) {
                    $role->givePermissionTo($newDefaults);
                }
            }

            // Le Super Admin reçoit toujours toutes les permissions, y compris les nouvelles.
            if ($roleEnum === RoleEnum::SuperAdmin) {
                $role->syncPermissions(array_map(fn (PermissionEnum $p) => $p->value, PermissionEnum::cases()));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
