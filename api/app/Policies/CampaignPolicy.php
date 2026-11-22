<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;

/**
 * Campagnes (US-3.3) — anti-BOLA :
 * - `campaigns.manage` (administrateur, superviseur, qualité) : toutes les campagnes ;
 * - `campaigns.view` seul (agent) : les campagnes LANCÉES affectées à son équipe ; toute autre → 404.
 */
class CampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo(Permission::CampaignsView->value)
            || $user->hasPermissionTo(Permission::CampaignsManage->value);
    }

    public function view(User $user, Campaign $campaign): Response
    {
        if ($user->hasPermissionTo(Permission::CampaignsManage->value)) {
            return Response::allow();
        }

        $visible = $user->hasPermissionTo(Permission::CampaignsView->value)
            && self::scope(Campaign::query(), $user)->whereKey($campaign->getKey())->exists();

        return $visible ? Response::allow() : Response::denyAsNotFound();
    }

    public function manage(User $user): bool
    {
        return $user->hasPermissionTo(Permission::CampaignsManage->value);
    }

    /**
     * Même règle pour la liste et le détail (une seule source de vérité).
     *
     * @param  Builder<Campaign>  $query
     * @return Builder<Campaign>
     */
    public static function scope(Builder $query, User $user): Builder
    {
        if ($user->hasPermissionTo(Permission::CampaignsManage->value)) {
            return $query;
        }

        return $query
            ->whereIn('status', ['active', 'paused'])
            ->whereHas('teams', fn (Builder $teams) => $teams->whereKey($user->team_id ?? 0));
    }
}
