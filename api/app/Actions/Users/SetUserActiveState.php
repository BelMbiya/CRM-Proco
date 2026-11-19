<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\SessionRevoker;
use App\Services\Users\LastSuperAdminGuard;
use Illuminate\Support\Facades\DB;

/**
 * Active ou désactive un compte. Pas de suppression physique : l'historique des tickets
 * et l'audit gardent leur auteur.
 *
 * Désactivation : sessions en base supprimées immédiatement ; en complément, le middleware
 * EnsureAccountIsActive rejette toute requête d'un compte désactivé, quel que soit le driver.
 */
class SetUserActiveState
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SessionRevoker $sessions,
        private readonly LastSuperAdminGuard $lastSuperAdmin,
    ) {}

    public function handle(User $actor, User $target, bool $active): void
    {
        DB::transaction(function () use ($actor, $target, $active): void {
            /** @var User $locked */
            $locked = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->is_active === $active) {
                return;
            }

            if (! $active && $locked->hasRole(Role::SuperAdmin->value)) {
                $this->lastSuperAdmin->ensureAnotherRemains($locked);
            }

            $locked->forceFill(['is_active' => $active])->save();

            $revoked = $active ? 0 : $this->sessions->revokeAll($locked);

            $this->audit->record(
                $active ? 'user.activated' : 'user.deactivated',
                target: $locked,
                metadata: $active ? [] : ['revoked_sessions' => $revoked],
                actor: $actor,
            );
        }, attempts: 3);
    }
}
