<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Conception des questionnaires : administrateurs, superviseurs et qualité (`campaigns.manage`).
 * L'agent n'y accède jamais (il lit la version figée via la campagne, au moment de l'appel).
 */
class QuestionnairePolicy
{
    public function manage(User $user): bool
    {
        return $user->hasPermissionTo(Permission::CampaignsManage->value);
    }
}
