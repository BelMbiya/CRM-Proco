<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ticket\TeamResource;
use App\Http\Resources\Ticket\TicketCategoryResource;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Données de référence des écrans tickets (lecture seule, deux requêtes chacune, sans N+1).
 */
class TicketReferenceDataController extends Controller
{
    /**
     * Arbre des catégories actives (création de ticket, filtres).
     */
    public function categories(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Ticket::class);

        $categories = TicketCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->with(['children' => fn (HasMany $children) => $children->where('is_active', true)])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        return TicketCategoryResource::collection($categories);
    }

    /**
     * Équipes actives et leurs membres actifs habilités à traiter des tickets (assignation, filtres).
     */
    public function teams(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Ticket::class);

        $teams = Team::query()
            ->where('is_active', true)
            ->with(['members' => fn (HasMany $members) => $members
                ->where('is_active', true)
                // Permission directe OU via un rôle — groupée pour ne pas élargir le filtre d'équipe.
                ->where(fn (Builder $can) => $can
                    ->whereHas('permissions', fn (Builder $q) => $q->where('name', Permission::TicketsTransition->value))
                    ->orWhereHas('roles.permissions', fn (Builder $q) => $q->where('name', Permission::TicketsTransition->value)))
                ->orderBy('name')])
            ->orderBy('name')
            ->get();

        return TeamResource::collection($teams);
    }
}
