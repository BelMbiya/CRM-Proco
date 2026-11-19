<?php

namespace App\Actions\Authorization;

use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Remplace l'ensemble des permissions d'un rôle (opération idempotente), avec audit avant/après.
 *
 * Concurrence :
 *  - ligne du rôle verrouillée : deux modifications simultanées de la matrice sont sérialisées ;
 *  - cache des permissions vidé APRÈS le commit : sinon une requête concurrente pourrait relire
 *    l'ancien état (pas encore validé) et le remettre en cache jusqu'à la prochaine invalidation.
 */
class UpdateRolePermissions
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * @param  list<string>  $permissions
     */
    public function handle(User $actor, Role $role, array $permissions): Role
    {
        $updated = DB::transaction(function () use ($actor, $role, $permissions): Role {
            /** @var Role $locked */
            $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

            $before = $locked->permissions()->pluck('name')->sort()->values()->all();
            $after = collect($permissions)->sort()->values()->all();

            if ($before !== $after) {
                $locked->syncPermissions($after);

                $this->audit->record(
                    'role.permissions.updated',
                    target: $locked,
                    changes: ['before' => ['permissions' => $before], 'after' => ['permissions' => $after]],
                    actor: $actor,
                );
            }

            return $locked;
        }, attempts: 3);

        DB::afterCommit(fn () => $this->registrar->forgetCachedPermissions());
        $this->registrar->forgetCachedPermissions();

        return $updated->load('permissions');
    }
}
