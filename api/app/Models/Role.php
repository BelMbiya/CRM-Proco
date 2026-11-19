<?php

namespace App\Models;

use App\Enums\Role as RoleEnum;
use App\Models\Concerns\UsesTimestampTz;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Rôle applicatif : identifié publiquement par son nom (`/v1/roles/supervisor`),
 * jamais par son identifiant numérique.
 */
class Role extends SpatieRole
{
    use UsesTimestampTz;

    public function getRouteKeyName(): string
    {
        return 'name';
    }

    public function definition(): ?RoleEnum
    {
        return RoleEnum::tryFrom($this->name);
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        /** @var list<string> */
        return $this->permissions->pluck('name')->sort()->values()->all();
    }
}
