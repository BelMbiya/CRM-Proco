<?php

namespace App\Http\Controllers\Api\V1\Tickets;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ticket\TeamResource;
use App\Models\Team;
use App\Models\Ticket;
use App\Models\User;
use App\Queries\Tickets\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Données de référence des écrans tickets (lecture seule, deux requêtes chacune, sans N+1).
 */
class TicketReferenceDataController extends Controller
{
    /**
     * Arbre des catégories actives (création de ticket, filtres).
     *
     * Agent : catégories de son équipe seulement (`selectable: false` = simple regroupement).
     * Superviseur : tout l'arbre ; `teams` liste les équipes effectives (vide = toutes).
     *
     * @response array{data: list<array{id: string, name: string, selectable: bool, teams: list<string>, children: list<array{id: string, name: string, selectable: bool, teams: list<string>}>}>}
     */
    public function categories(Request $request, CategoryTree $tree): JsonResponse
    {
        Gate::authorize('viewAny', Ticket::class);

        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $tree->for($actor)]);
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
