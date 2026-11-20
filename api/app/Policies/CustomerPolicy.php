<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Customer;
use App\Models\User;

/**
 * Les clients sont partagés par tout le call center : la visibilité ne dépend pas de l'équipe,
 * seulement de la permission (un client appelle n'importe quelle file).
 */
class CustomerPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::CustomersView->value);
    }

    public function view(User $actor, Customer $customer): bool
    {
        return $actor->hasPermissionTo(Permission::CustomersView->value);
    }

    public function create(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::CustomersCreate->value);
    }

    public function update(User $actor, Customer $customer): bool
    {
        return $actor->hasPermissionTo(Permission::CustomersUpdate->value);
    }
}
