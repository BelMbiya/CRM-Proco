<?php

namespace App\Http\Controllers\Api\V1\Administration;

use App\Domain\Ticket\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\StoreTeamRequest;
use App\Http\Requests\Administration\SyncTeamCategoriesRequest;
use App\Http\Requests\Administration\SyncTeamMembersRequest;
use App\Http\Requests\Administration\UpdateTeamRequest;
use App\Http\Resources\Administration\AdminTeamResource;
use App\Models\Team;
use App\Models\User;
use App\Services\Tickets\CategoryTeamLinker;
use App\Services\Tickets\TeamManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TeamController extends Controller
{
    /**
     * Toutes les équipes (actives et désactivées), superviseur, membres et tickets ouverts.
     */
    public function index(): AnonymousResourceCollection
    {
        Gate::authorize('manage', Team::class);

        return AdminTeamResource::collection(
            $this->withDetails(Team::query())->orderByDesc('is_active')->orderBy('name')->get(),
        );
    }

    /**
     * Créer une équipe (`supervisor_id` facultatif).
     */
    public function store(StoreTeamRequest $request, TeamManager $manager): JsonResponse
    {
        $team = $manager->create($this->actor($request), $request->changes());

        return $this->present($team)->response()->setStatusCode(201);
    }

    /**
     * Renommer, changer de superviseur, activer ou désactiver (409 s'il reste des tickets ouverts).
     */
    public function update(UpdateTeamRequest $request, Team $team, TeamManager $manager): AdminTeamResource
    {
        return $this->present($manager->update($this->actor($request), $team, $request->changes()));
    }

    /**
     * Remplacer la liste des membres.
     */
    public function syncMembers(SyncTeamMembersRequest $request, Team $team, TeamManager $manager): AdminTeamResource
    {
        return $this->present($manager->syncMembers($this->actor($request), $team, $request->userIds()));
    }

    /**
     * Remplacer la liste des catégories proposées aux agents de l'équipe (US-3.1).
     */
    public function syncCategories(SyncTeamCategoriesRequest $request, Team $team, CategoryTeamLinker $linker): AdminTeamResource
    {
        return $this->present($linker->syncCategoriesOfTeam($this->actor($request), $team, $request->categoryIds()));
    }

    private function present(Team $team): AdminTeamResource
    {
        return new AdminTeamResource($this->withDetails(Team::query()->whereKey($team->getKey()))->firstOrFail());
    }

    /**
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    private function withDetails(Builder $query): Builder
    {
        $open = array_map(fn (TicketStatus $s) => $s->value, TicketStatus::open());

        return $query
            ->with([
                'supervisor',
                'members' => fn (HasMany $members) => $members->orderBy('name'),
                'categories' => fn (BelongsToMany $categories) => $categories->orderBy('name'),
            ])
            ->withCount(['tickets as open_tickets_count' => fn (Builder $q) => $q->whereIn('status', $open)]);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
