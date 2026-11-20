<?php

namespace App\Domain\Ticket\States;

use App\Domain\Ticket\TicketStatus;

/** En attente d'une réponse ou d'un document du client. */
final class WaitingCustomerState extends TicketState
{
    protected const TRANSITIONS = [
        'resume' => TicketStatus::InProgress,
    ];

    public function status(): TicketStatus
    {
        return TicketStatus::WaitingCustomer;
    }
}
