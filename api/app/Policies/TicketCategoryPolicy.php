<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;

/**
 * Administration de l'arbre des catégories (la LECTURE pour les écrans tickets passe par
 * TicketPolicy::viewAny, voir TicketReferenceDataController).
 */
class TicketCategoryPolicy
{
    public function manage(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::CategoriesManage->value);
    }
}
