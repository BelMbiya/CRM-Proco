<?php

namespace App\Actions\Users;

use App\Data\Users\UpdateUserData;
use App\Enums\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Users\LastSuperAdminGuard;
use Illuminate\Support\Facades\DB;

/**
 * Modifie l'identité et/ou le rôle d'un utilisateur, avec audit avant/après.
 * La ligne cible est verrouillée pendant la transaction : deux administrateurs qui
 * modifient le même compte au même instant sont sérialisés (pas d'écrasement partiel).
 */
class UpdateUser
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LastSuperAdminGuard $lastSuperAdmin,
    ) {}

    public function handle(User $actor, User $target, UpdateUserData $data): User
    {
        return DB::transaction(function () use ($actor, $target, $data): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();

            $before = [];
            $after = [];

            foreach ($data->attributes() as $field => $value) {
                $locked->setAttribute($field, $value);

                if ($locked->isDirty($field)) {
                    $before[$field] = $locked->getOriginal($field);
                    $after[$field] = $locked->getAttribute($field);
                }
            }

            $locked->save();

            $currentRole = $locked->getRoleNames()->first();

            if ($data->role !== null && $data->role->value !== $currentRole) {
                if ($currentRole === Role::SuperAdmin->value) {
                    $this->lastSuperAdmin->ensureAnotherRemains($locked);
                }

                $locked->syncRoles([$data->role->value]);
                $before['role'] = $currentRole;
                $after['role'] = $data->role->value;
            }

            if ($after !== []) {
                $this->audit->record('user.updated', target: $locked, changes: ['before' => $before, 'after' => $after], actor: $actor);
            }

            return $locked->load(['roles', 'pendingInvitation']);
        }, attempts: 3);
    }
}
