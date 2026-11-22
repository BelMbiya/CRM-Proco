<?php

namespace App\Services\Tickets;

use App\Models\Team;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Rattachements équipes ↔ catégories (US-3.1), modifiables depuis les deux écrans.
 *
 * Chaque synchronisation remplace la liste COMPLÈTE, sous verrou de la ligne propriétaire
 * (deux administrateurs simultanés ne mélangent pas leurs listes), et trace ajouts / retraits.
 */
class CategoryTeamLinker
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  list<string>  $teamUlids
     */
    public function syncTeamsOfCategory(User $actor, TicketCategory $category, array $teamUlids): TicketCategory
    {
        return DB::transaction(function () use ($actor, $category, $teamUlids): TicketCategory {
            /** @var TicketCategory $locked */
            $locked = TicketCategory::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();
            $before = $locked->teams()->pluck('teams.ulid')->all();

            $locked->teams()->sync(Team::query()->whereIn('ulid', $teamUlids)->pluck('id')->all());

            $this->record($actor, 'category.teams-updated', $locked, $before, $teamUlids);

            return $locked;
        });
    }

    /**
     * @param  list<string>  $categoryUlids
     */
    public function syncCategoriesOfTeam(User $actor, Team $team, array $categoryUlids): Team
    {
        return DB::transaction(function () use ($actor, $team, $categoryUlids): Team {
            /** @var Team $locked */
            $locked = Team::query()->whereKey($team->getKey())->lockForUpdate()->firstOrFail();
            $before = $locked->categories()->pluck('ticket_categories.ulid')->all();

            $locked->categories()->sync(TicketCategory::query()->whereIn('ulid', $categoryUlids)->pluck('id')->all());

            $this->record($actor, 'team.categories-updated', $locked, $before, $categoryUlids);

            return $locked;
        });
    }

    /**
     * @param  array<int, string>  $before
     * @param  list<string>  $after
     */
    private function record(User $actor, string $action, TicketCategory|Team $target, array $before, array $after): void
    {
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        if ($added !== [] || $removed !== []) {
            $this->audit->record($action, target: $target, actor: $actor, metadata: ['added' => $added, 'removed' => $removed]);
        }
    }
}
