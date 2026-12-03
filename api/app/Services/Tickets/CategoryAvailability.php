<?php

namespace App\Services\Tickets;

use App\Models\Team;
use App\Models\TicketCategory;
use Illuminate\Support\Collection;

/**
 * Quelles catégories une équipe peut-elle utiliser (US-3.1, décision « choix filtré ») ?
 *
 * Équipes EFFECTIVES d'une catégorie :
 * - ses rattachements propres s'il y en a ;
 * - sinon, pour une sous-catégorie, ceux de sa catégorie parente ;
 * - sinon aucune restriction : catégorie ouverte à toutes les équipes (compatibilité avec
 *   l'existant — aucune catégorie ne devient inutilisable au déploiement).
 *
 * Règle unique pour l'affichage (arbre filtré) ET la validation côté API (création, modification).
 */
class CategoryAvailability
{
    /**
     * @return list<int> identifiants internes des équipes ; vide = ouverte à toutes
     */
    public function effectiveTeamIds(TicketCategory $category): array
    {
        $own = $this->ownTeamIds($category);

        if ($own !== [] || $category->parent_id === null) {
            return $own;
        }

        $parent = $category->relationLoaded('parent') ? $category->parent : $category->parent()->first();

        return $parent === null ? [] : $this->ownTeamIds($parent);
    }

    public function allows(TicketCategory $category, ?Team $team): bool
    {
        $teams = $this->effectiveTeamIds($category);

        return $teams === [] || ($team !== null && in_array($team->id, $teams, true));
    }

    /**
     * ULID des équipes effectives (pour l'interface), à partir des rattachements préchargés.
     *
     * @return list<string>
     */
    public function effectiveTeamUlids(TicketCategory $category): array
    {
        $own = $this->ownTeams($category);

        if ($own->isEmpty() && $category->parent_id !== null && $category->parent !== null) {
            $own = $this->ownTeams($category->parent);
        }

        /** @var list<string> */
        return $own->pluck('ulid')->values()->all();
    }

    /**
     * @return list<int>
     */
    private function ownTeamIds(TicketCategory $category): array
    {
        /** @var list<int> */
        return $this->ownTeams($category)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * @return Collection<int, Team>
     */
    private function ownTeams(TicketCategory $category): Collection
    {
        return $category->relationLoaded('teams') ? $category->teams : $category->teams()->get();
    }
}
