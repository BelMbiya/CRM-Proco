<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;

/**
 * Règles d'accès à la gestion des utilisateurs.
 * Principe hiérarchique : on n'agit jamais sur un compte ni n'attribue un rôle de rang supérieur au sien.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::UsersView->value);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersView->value);
    }

    public function viewActivity(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersView->value)
            && $actor->hasPermissionTo(Permission::AuditView->value);
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::UsersCreate->value);
    }

    public function assignRole(User $actor, Role $role): bool
    {
        return $actor->highestRoleRank() >= $role->rank();
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersUpdate->value)
            && $this->outranksOrEquals($actor, $target);
    }

    /**
     * Changer un rôle : jamais le sien, jamais vers un rang supérieur au sien.
     */
    public function changeRole(User $actor, User $target, Role $role): bool
    {
        return $this->update($actor, $target)
            && ! $actor->is($target)
            && $this->assignRole($actor, $role);
    }

    public function deactivate(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersDeactivate->value)
            && ! $actor->is($target)
            && $this->outranksOrEquals($actor, $target);
    }

    public function activate(User $actor, User $target): bool
    {
        return $this->deactivate($actor, $target);
    }

    /**
     * Fermer les sessions d'un autre compte (ses propres sessions : /v1/auth/sessions).
     */
    public function revokeSessions(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersSessionsRevoke->value)
            && ! $actor->is($target)
            && $this->outranksOrEquals($actor, $target);
    }

    /**
     * Émettre un mot de passe temporaire pour un autre compte (jamais le sien : il le change lui-même).
     */
    public function resetPassword(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersUpdate->value)
            && ! $actor->is($target)
            && $this->outranksOrEquals($actor, $target);
    }

    public function resendInvitation(User $actor, User $target): bool
    {
        return $actor->hasPermissionTo(Permission::UsersCreate->value)
            && $this->outranksOrEquals($actor, $target);
    }

    private function outranksOrEquals(User $actor, User $target): bool
    {
        return $actor->highestRoleRank() >= $target->highestRoleRank();
    }
}
