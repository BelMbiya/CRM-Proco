<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** Attribué à un agent, traitement non commencé. */
final class AssignedState extends TicketState
{
    protected const TRANSITIONS = [
        'start' => TicketStatus::InProgress,
        'cancel' => TicketStatus::Cancelled,
    ];

    public function status(): TicketStatus
    {
        return TicketStatus::Assigned;
    }
}
