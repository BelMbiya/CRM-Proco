<?php

namespace App\Queries\Tickets;

use App\Models\Team;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\User;
use App\Services\Tickets\CategoryAvailability;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Arbre des catégories actives proposé à la saisie d'un ticket (US-3.1, « choix filtré »).
 *
 * - Agent : uniquement les catégories utilisables par SON équipe. Une catégorie parente non
 *   utilisable reste affichée comme simple regroupement (`selectable: false`) si l'une de ses
 *   sous-catégories l'est.
 * - Qui peut orienter un ticket (superviseur…) : tout l'arbre ; `teams` permet à l'interface de
 *   filtrer selon l'équipe choisie (vide = ouverte à toutes).
 *
 * Deux requêtes au total (racines + enfants, rattachements préchargés) : pas de N+1.
 */
final class CategoryTree
{
    public function __construct(private readonly CategoryAvailability $availability) {}

    /**
     * @return list<array{id: string, name: string, selectable: bool, teams: list<string>, children: list<array{id: string, name: string, selectable: bool, teams: list<string>}>}>
     */
    public function for(User $actor): array
    {
        $routes = $actor->can('route', Ticket::class);
        $team = $routes ? null : Team::query()->whereKey($actor->team_id)->where('is_active', true)->first();

        $roots = TicketCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->with([
                'teams:id,ulid',
                'children' => fn (HasMany $children) => $children->where('is_active', true)->with('teams:id,ulid'),
            ])
            ->orderBy('position')
            ->orderBy('name')
            ->get();

        $tree = [];

        foreach ($roots as $root) {
            $children = [];
            foreach ($root->children as $child) {
                $child->setRelation('parent', $root);
                $allowed = $routes || $this->availability->allows($child, $team);
                if ($allowed) {
                    $children[] = $this->node($child, true);
                }
            }

            $selectable = $routes || $this->availability->allows($root, $team);
            if ($selectable || $children !== []) {
                $tree[] = [...$this->node($root, $selectable), 'children' => $children];
            }
        }

        return $tree;
    }

    /**
     * @return array{id: string, name: string, selectable: bool, teams: list<string>}
     */
    private function node(TicketCategory $category, bool $selectable): array
    {
        return [
            'id' => $category->ulid,
            'name' => $category->name,
            'selectable' => $selectable,
            'teams' => $this->availability->effectiveTeamUlids($category),
        ];
    }
}
