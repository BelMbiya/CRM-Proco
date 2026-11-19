<?php

namespace App\Services\Users;

use App\Enums\Role;
use App\Exceptions\Http\ProblemException;
use App\Models\User;

/**
 * Garantit qu'il reste toujours au moins un Super Admin actif.
 *
 * Concurrence : à appeler DANS la transaction de l'opération. Les lignes des Super Admins actifs
 * sont verrouillées (FOR UPDATE) : si deux Super Admins se rétrogradent mutuellement au même
 * instant, la seconde transaction attend la première, relit l'état, et échoue proprement.
 */
class LastSuperAdminGuard
{
    /**
     * @throws ProblemException si $target est le dernier Super Admin actif
     */
    public function ensureAnotherRemains(User $target): void
    {
        $activeSuperAdminIds = User::query()
            ->role(Role::SuperAdmin->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($activeSuperAdminIds->contains($target->getKey()) && $activeSuperAdminIds->count() <= 1) {
            throw ProblemException::lastSuperAdmin();
        }
    }
}
