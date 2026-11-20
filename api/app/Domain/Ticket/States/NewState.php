<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** Ticket créé, pas encore attribué. Seule l'annulation est possible ; l'assignation le fait passer à « assigné ». */
final class NewState extends TicketState
{
    protected const TRANSITIONS = [
        'cancel' => TicketStatus::Cancelled,
    ];

    public function status(): TicketStatus
    {
        return TicketStatus::New;
    }

    public function statusAfterAssignment(): TicketStatus
    {
        return TicketStatus::Assigned;
    }
}
