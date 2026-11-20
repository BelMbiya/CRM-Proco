<?php

namespace App\Queries\Tickets;

use App\Enums\Permission;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Règle UNIQUE de visibilité des tickets (Specification), appliquée à la fois aux listes
 * (requête SQL) et aux accès unitaires (Policy) : impossible qu'un écran montre un ticket
 * que l'API refuserait, ou l'inverse.
 *
 * Un utilisateur voit : tout (permission tickets.view-all), sinon la file de son équipe,
 * les tickets qu'il a créés et ceux qui lui sont assignés.
 */
final class TicketVisibility
{
    /**
     * @param  Builder<Ticket>  $query
     * @return Builder<Ticket>
     */
    public static function apply(Builder $query, User $user): Builder
    {
        if (self::seesEverything($user)) {
            return $query;
        }

        return $query->where(function (Builder $where) use ($user): void {
            $where->where('tickets.assignee_id', $user->id)
                ->orWhere('tickets.created_by', $user->id);

            if ($user->team_id !== null) {
                $where->orWhere('tickets.team_id', $user->team_id);
            }
        });
    }

    public static function allows(User $user, Ticket $ticket): bool
    {
        return self::seesEverything($user)
            || $ticket->assignee_id === $user->id
            || $ticket->created_by === $user->id
            || ($user->team_id !== null && $ticket->team_id === $user->team_id);
    }

    private static function seesEverything(User $user): bool
    {
        return $user->hasPermissionTo(Permission::TicketsViewAll->value);
    }
}
