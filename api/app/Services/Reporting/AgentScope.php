<?php

namespace App\Services\Reporting;

use App\Enums\Permission;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Qui peut consulter l'activité de qui (anti-BOLA, règle unique pour la liste et le détail) :
 * - chacun : soi-même ;
 * - « voir tous les tickets » (qualité, administrateurs) : tout le monde ;
 * - « assigner » (superviseur) : les membres de son équipe et des équipes qu'il supervise.
 */
class AgentScope
{
    public function canListOthers(User $actor): bool
    {
        return $actor->hasPermissionTo(Permission::TicketsViewAll->value)
            || $actor->hasPermissionTo(Permission::TicketsAssign->value);
    }

    public function canView(User $actor, User $agent): bool
    {
        return $actor->is($agent)
            || ($this->canListOthers($actor) && $this->restrict(User::query(), $actor)->whereKey($agent->getKey())->exists());
    }

    /**
     * Agents listés : comptes actifs qui traitent des tickets, dans le périmètre de l'acteur.
     *
     * @return Builder<User>
     */
    public function visibleAgents(User $actor): Builder
    {
        return $this->restrict(User::query(), $actor)
            ->where('is_active', true)
            ->permission(Permission::TicketsTransition->value);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    private function restrict(Builder $query, User $actor): Builder
    {
        if ($actor->hasPermissionTo(Permission::TicketsViewAll->value)) {
            return $query;
        }

        $teams = Team::query()->where('supervisor_id', $actor->id)->pluck('id')
            ->when($actor->team_id !== null, fn ($ids) => $ids->push($actor->team_id))
            ->unique()->values()->all();

        return $query->where(fn (Builder $scoped) => $scoped
            ->whereKey($actor->getKey())
            ->orWhereIn('team_id', $teams));
    }
}
