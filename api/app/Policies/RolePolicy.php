<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role as RoleEnum;
use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::RolesView->value);
    }

    /**
     * Le rôle Super Admin possède toujours toutes les permissions : sa ligne de la matrice
     * n'est pas modifiable (impossible de se retirer l'accès à la gestion des droits).
     */
    public function updatePermissions(User $actor, Role $role): bool
    {
        return $actor->hasPermissionTo(Permission::RolesManage->value)
            && $role->definition() !== RoleEnum::SuperAdmin;
    }
}
