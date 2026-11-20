<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

class TeamPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::TeamsManage->value);
    }
}
