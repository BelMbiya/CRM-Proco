<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;
use App\Domain\Ticket\TicketTransition;
use Illuminate\Support\Carbon;

/**
 * Résolu : le client peut encore contester pendant la fenêtre de réouverture (7 jours par défaut).
 * Au-delà, seule la clôture reste possible ; un problème qui revient fait l'objet d'un nouveau ticket.
 */
final class ResolvedState extends TicketState
{
    protected const TRANSITIONS = [
        'close' => TicketStatus::Closed,
        'reopen' => TicketStatus::InProgress,
    ];

    public function status(): TicketStatus
    {
        return TicketStatus::Resolved;
    }

    protected function guard(TicketTransition $transition, ?Carbon $resolvedAt): bool
    {
        if ($transition !== TicketTransition::Reopen) {
            return true;
        }

        $windowDays = (int) config('crm.tickets.reopen_window_days', 7);

        return $resolvedAt !== null && $resolvedAt->copy()->addDays($windowDays)->isFuture();
    }
}
