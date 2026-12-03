<?php

namespace App\Policies;

use App\Domain\Campaign\CampaignStatus;
use App\Enums\Permission;
use App\Models\CallAttempt;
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
     * Consulter un appel passé (et son PV) : le pilotage, ou l'agent qui l'a passé. Sinon 404.
     */
    public function viewCall(User $user, Campaign $campaign, CallAttempt $attempt): Response
    {
        if ($user->hasPermissionTo(Permission::CampaignsManage->value)) {
            return Response::allow();
        }

        return $attempt->agent_id === $user->id && $this->view($user, $campaign)->allowed()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Passer les appels : permission `campaigns.call` ET membre d'une équipe affectée.
     * Campagne invisible → 404 (pas d'énumération) ; visible sans droit d'appeler → 403.
     */
    public function call(User $user, Campaign $campaign): Response
    {
        $view = $this->view($user, $campaign);
        if ($view->denied()) {
            return $view;
        }

        return in_array(self::callBlocker($user, $campaign), [null, 'not_active'], true)
            ? Response::allow()
            : Response::deny('Vous ne passez pas les appels de cette campagne.');
    }

    /**
     * Pourquoi cet utilisateur n'a pas le poste d'appel de cette campagne (null = il l'a).
     * Même règle que `call()` (plus l'état de la campagne), exposée à l'interface pour expliquer
     * l'absence du poste d'appel plutôt que de le cacher sans un mot.
     *
     * @return 'not_active'|'no_permission'|'not_in_team'|null
     */
    public static function callBlocker(User $user, Campaign $campaign): ?string
    {
        if (! $user->hasPermissionTo(Permission::CampaignsCall->value)) {
            return 'no_permission';
        }
        if ($user->team_id === null || ! $campaign->teams()->whereKey($user->team_id)->exists()) {
            return 'not_in_team';
        }

        return $campaign->status === CampaignStatus::Active ? null : 'not_active';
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
