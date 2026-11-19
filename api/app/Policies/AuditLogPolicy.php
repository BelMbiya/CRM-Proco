<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\User;

/**
 * Lecture seule : aucune méthode update/delete n'existe, et aucune route ne les expose.
 */
class AuditLogPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::AuditView->value);
    }

    public function view(User $actor, AuditLog $entry): bool
    {
        return $this->viewAny($actor);
    }
}
